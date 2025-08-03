<?php
// Include database configuration
require_once '../../config/database.php';
require_once '../../utils/security.php';
require_once '../../utils/auth.php';

// Set headers for JSON response
header('Content-Type: application/json');

// Connect to database
$conn = connectDB();

// Handle different request methods
switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        // Get lessons list or single lesson
        if (isset($_GET['id'])) {
            // Get single lesson
            $id = sanitizeInput($_GET['id']);
            
            $stmt = $conn->prepare("SELECT * FROM lessons WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                echo json_encode(['success' => false, 'message' => 'Lesson not found']);
                break;
            }
            
            $lesson = $result->fetch_assoc();
            
            // Get chords for this lesson
            $chordStmt = $conn->prepare("
                SELECT c.* 
                FROM lesson_chords lc
                JOIN chords c ON lc.chord_id = c.id
                WHERE lc.lesson_id = ?
                ORDER BY lc.position
            ");
            $chordStmt->bind_param("i", $id);
            $chordStmt->execute();
            $chordResult = $chordStmt->get_result();
            
            $chords = [];
            while ($chord = $chordResult->fetch_assoc()) {
                $chords[] = $chord;
            }
            
            $lesson['chords'] = $chords;
            
            echo json_encode(['success' => true, 'data' => $lesson]);
            $chordStmt->close();
        } else {
            // Get all lessons with pagination
            $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
            $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
            $offset = ($page - 1) * $limit;
            
            // Add search and filter functionality
            $where = "1=1";
            $params = [];
            $types = "";
            
            if (isset($_GET['search']) && !empty($_GET['search'])) {
                $search = "%" . sanitizeInput($_GET['search']) . "%";
                $where .= " AND (title LIKE ? OR description LIKE ?)";
                $params[] = $search;
                $params[] = $search;
                $types .= "ss";
            }
            
            if (isset($_GET['difficulty']) && !empty($_GET['difficulty'])) {
                $difficulty = sanitizeInput($_GET['difficulty']);
                $where .= " AND difficulty = ?";
                $params[] = $difficulty;
                $types .= "s";
            }
            
            if (isset($_GET['category']) && !empty($_GET['category'])) {
                $category = sanitizeInput($_GET['category']);
                $where .= " AND category = ?";
                $params[] = $category;
                $types .= "s";
            }
            
            // Count total records for pagination
            $countQuery = "SELECT COUNT(*) as total FROM lessons WHERE $where";
            $countStmt = $conn->prepare($countQuery);
            if (!empty($types)) {
                $countStmt->bind_param($types, ...$params);
            }
            $countStmt->execute();
            $countResult = $countStmt->get_result();
            $totalRecords = $countResult->fetch_assoc()['total'];
            $totalPages = ceil($totalRecords / $limit);
            
            // Get lessons
            $query = "
                SELECT * FROM lessons 
                WHERE $where
                ORDER BY created_at DESC
                LIMIT ? OFFSET ?
            ";
            
            $stmt = $conn->prepare($query);
            $types .= "ii";
            $params[] = $limit;
            $params[] = $offset;
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $lessons = [];
            while ($lesson = $result->fetch_assoc()) {
                $lessons[] = $lesson;
            }
            
            echo json_encode([
                'success' => true, 
                'data' => $lessons,
                'pagination' => [
                    'total' => $totalRecords,
                    'per_page' => $limit,
                    'current_page' => $page,
                    'last_page' => $totalPages
                ]
            ]);
            
            $countStmt->close();
        }
        break;
        
    case 'POST':
        // Create new lesson - requires admin authentication
        $user = authenticateUser();
        
        if (!$user || $user['role'] !== 'admin') {
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            break;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        
        // Validate required fields
        if (!isset($data['title']) || !isset($data['content'])) {
            echo json_encode(['success' => false, 'message' => 'Title and content are required']);
            break;
        }
        
        $title = sanitizeInput($data['title']);
        $content = sanitizeInput($data['content']);
        $description = isset($data['description']) ? sanitizeInput($data['description']) : null;
        $difficulty = isset($data['difficulty']) ? sanitizeInput($data['difficulty']) : 'intermediate';
        $category = isset($data['category']) ? sanitizeInput($data['category']) : 'general';
        $videoUrl = isset($data['video_url']) ? sanitizeInput($data['video_url']) : null;
        $thumbnailUrl = isset($data['thumbnail_url']) ? sanitizeInput($data['thumbnail_url']) : null;
        
        // Insert lesson
        $stmt = $conn->prepare("
            INSERT INTO lessons (title, description, content, difficulty, category, video_url, thumbnail_url, created_at, updated_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
        ");
        $stmt->bind_param("sssssss", $title, $description, $content, $difficulty, $category, $videoUrl, $thumbnailUrl);
        
        if ($stmt->execute()) {
            $lessonId = $conn->insert_id;
            
            // Add chords if provided
            if (isset($data['chords']) && is_array($data['chords'])) {
                $chordStmt = $conn->prepare("
                    INSERT INTO lesson_chords (lesson_id, chord_id, position) 
                    VALUES (?, ?, ?)
                ");
                
                foreach ($data['chords'] as $index => $chordId) {
                    $position = $index + 1;
                    $chordStmt->bind_param("iii", $lessonId, $chordId, $position);
                    $chordStmt->execute();
                }
                
                $chordStmt->close();
            }
            
            echo json_encode([
                'success' => true, 
                'message' => 'Lesson created successfully',
                'data' => ['id' => $lessonId]
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to create lesson']);
        }
        break;
        
    case 'PUT':
        // Update lesson - requires admin authentication
        $user = authenticateUser();
        
        if (!$user || $user['role'] !== 'admin') {
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            break;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($data['id'])) {
            echo json_encode(['success' => false, 'message' => 'Lesson ID is required']);
            break;
        }
        
        $id = (int)$data['id'];
        
        // Check if lesson exists
        $checkStmt = $conn->prepare("SELECT id FROM lessons WHERE id = ?");
        $checkStmt->bind_param("i", $id);
        $checkStmt->execute();
        
        if ($checkStmt->get_result()->num_rows === 0) {
            echo json_encode(['success' => false, 'message' => 'Lesson not found']);
            $checkStmt->close();
            break;
        }
        
        $checkStmt->close();
        
        // Build update query
        $updateFields = [];
        $params = [];
        $types = "";
        
        if (isset($data['title'])) {
            $updateFields[] = "title = ?";
            $params[] = sanitizeInput($data['title']);
            $types .= "s";
        }
        
        if (isset($data['description'])) {
            $updateFields[] = "description = ?";
            $params[] = sanitizeInput($data['description']);
            $types .= "s";
        }
        
        if (isset($data['content'])) {
            $updateFields[] = "content = ?";
            $params[] = sanitizeInput($data['content']);
            $types .= "s";
        }
        
        if (isset($data['difficulty'])) {
            $updateFields[] = "difficulty = ?";
            $params[] = sanitizeInput($data['difficulty']);
            $types .= "s";
        }
        
        if (isset($data['category'])) {
            $updateFields[] = "category = ?";
            $params[] = sanitizeInput($data['category']);
            $types .= "s";
        }
        
        if (isset($data['video_url'])) {
            $updateFields[] = "video_url = ?";
            $params[] = sanitizeInput($data['video_url']);
            $types .= "s";
        }
        
        if (isset($data['thumbnail_url'])) {
            $updateFields[] = "thumbnail_url = ?";
            $params[] = sanitizeInput($data['thumbnail_url']);
            $types .= "s";
        }
        
        $updateFields[] = "updated_at = NOW()";
        
        if (empty($updateFields)) {
            echo json_encode(['success' => false, 'message' => 'No fields to update']);
            break;
        }
        
        // Update lesson
        $query = "UPDATE lessons SET " . implode(", ", $updateFields) . " WHERE id = ?";
        $stmt = $conn->prepare($query);
        
        $types .= "i";
        $params[] = $id;
        $stmt->bind_param($types, ...$params);
        
        if ($stmt->execute()) {
            // Update chords if provided
            if (isset($data['chords']) && is_array($data['chords'])) {
                // Delete existing chord associations
                $deleteStmt = $conn->prepare("DELETE FROM lesson_chords WHERE lesson_id = ?");
                $deleteStmt->bind_param("i", $id);
                $deleteStmt->execute();
                $deleteStmt->close();
                
                // Add new chord associations
                $chordStmt = $conn->prepare("
                    INSERT INTO lesson_chords (lesson_id, chord_id, position) 
                    VALUES (?, ?, ?)
                ");
                
                foreach ($data['chords'] as $index => $chordId) {
                    $position = $index + 1;
                    $chordStmt->bind_param("iii", $id, $chordId, $position);
                    $chordStmt->execute();
                }
                
                $chordStmt->close();
            }
            
            echo json_encode(['success' => true, 'message' => 'Lesson updated successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update lesson']);
        }
        break;
        
    case 'DELETE':
        // Delete lesson - requires admin authentication
        $user = authenticateUser();
        
        if (!$user || $user['role'] !== 'admin') {
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            break;
        }
        
        if (!isset($_GET['id'])) {
            echo json_encode(['success' => false, 'message' => 'Lesson ID is required']);
            break;
        }
        
        $id = (int)$_GET['id'];
        
        // Delete chord associations first
        $chordStmt = $conn->prepare("DELETE FROM lesson_chords WHERE lesson_id = ?");
        $chordStmt->bind_param("i", $id);
        $chordStmt->execute();
        $chordStmt->close();
        
        // Delete lesson
        $stmt = $conn->prepare("DELETE FROM lessons WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            echo json_encode(['success' => true, 'message' => 'Lesson deleted successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Lesson not found or could not be deleted']);
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
}

$stmt->close();
closeDB($conn);
?>
