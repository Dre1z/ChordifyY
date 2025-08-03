<?php
// Include database configuration
require_once '../../config/database.php';
require_once '../../utils/security.php';
require_once '../../utils/auth.php';

// Set headers for JSON response
header('Content-Type: application/json');

// Authentication required
$user = authenticateUser();

if (!$user) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Connect to database
$conn = connectDB();

// Handle different request methods
switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        // Get user progress
        $type = isset($_GET['type']) ? sanitizeInput($_GET['type']) : 'all';
        
        switch ($type) {
            case 'songs':
                $query = "
                    SELECT up.*, s.title, s.difficulty, a.name as artist_name
                    FROM user_progress up
                    JOIN songs s ON up.song_id = s.id
                    LEFT JOIN artists a ON s.artist_id = a.id
                    WHERE up.user_id = ? AND up.song_id IS NOT NULL
                    ORDER BY up.last_accessed DESC
                ";
                break;
                
            case 'lessons':
                $query = "
                    SELECT up.*, l.title, l.difficulty, l.category
                    FROM user_progress up
                    JOIN lessons l ON up.lesson_id = l.id
                    WHERE up.user_id = ? AND up.lesson_id IS NOT NULL
                    ORDER BY up.last_accessed DESC
                ";
                break;
                
            default:
                // Get all progress
                $songQuery = "
                    SELECT 'song' as type, up.progress_percent, up.completed, up.last_accessed,
                           s.id, s.title as name, s.difficulty
                    FROM user_progress up
                    JOIN songs s ON up.song_id = s.id
                    WHERE up.user_id = ? AND up.song_id IS NOT NULL
                ";
                
                $lessonQuery = "
                    SELECT 'lesson' as type, up.progress_percent, up.completed, up.last_accessed,
                           l.id, l.title as name, l.difficulty
                    FROM user_progress up
                    JOIN lessons l ON up.lesson_id = l.id
                    WHERE up.user_id = ? AND up.lesson_id IS NOT NULL
                ";
                
                $query = "
                    ($songQuery) UNION ($lessonQuery)
                    ORDER BY last_accessed DESC
                ";
                break;
        }
        
        $stmt = $conn->prepare($query);
        
        if ($type === 'all') {
            $stmt->bind_param("ii", $user['id'], $user['id']);
        } else {
            $stmt->bind_param("i", $user['id']);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        $progress = [];
        while ($row = $result->fetch_assoc()) {
            $progress[] = $row;
        }
        
        echo json_encode(['success' => true, 'data' => $progress]);
        break;
        
    case 'POST':
    case 'PUT':
        // Update progress
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($data['type']) || !isset($data['id']) || !isset($data['progress'])) {
            echo json_encode(['success' => false, 'message' => 'Type, ID and progress are required']);
            break;
        }
        
        $type = sanitizeInput($data['type']);
        $id = (int)$data['id'];
        $progress = min(100, max(0, (int)$data['progress']));
        $completed = $progress === 100 ? 1 : (isset($data['completed']) ? (int)$data['completed'] : 0);
        
        // Determine which field to update based on type
        $field = null;
        switch ($type) {
            case 'song':
                $field = 'song_id';
                break;
                
            case 'lesson':
                $field = 'lesson_id';
                break;
                
            default:
                echo json_encode(['success' => false, 'message' => 'Invalid type']);
                break 2; // Break out of both switch and case
        }
        
        // Check if progress entry exists
        $checkQuery = "SELECT id FROM user_progress WHERE user_id = ? AND $field = ?";
        $checkStmt = $conn->prepare($checkQuery);
        $checkStmt->bind_param("ii", $user['id'], $id);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        
        if ($checkResult->num_rows > 0) {
            // Update existing progress
            $query = "
                UPDATE user_progress 
                SET progress_percent = ?, completed = ?, last_accessed = NOW()
                WHERE user_id = ? AND $field = ?
            ";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("iiii", $progress, $completed, $user['id'], $id);
        } else {
            // Create new progress entry
            $query = "
                INSERT INTO user_progress (user_id, $field, progress_percent, completed, last_accessed)
                VALUES (?, ?, ?, ?, NOW())
            ";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("iiii", $user['id'], $id, $progress, $completed);
        }
        
        $checkStmt->close();
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Progress updated']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update progress']);
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
}

$stmt->close();
closeDB($conn);
?>
