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
        // Get user favorites
        $type = isset($_GET['type']) ? sanitizeInput($_GET['type']) : 'all';
        
        switch ($type) {
            case 'songs':
                $query = "
                    SELECT s.*, a.name as artist_name
                    FROM user_favorites uf
                    JOIN songs s ON uf.song_id = s.id
                    LEFT JOIN artists a ON s.artist_id = a.id
                    WHERE uf.user_id = ? AND uf.song_id IS NOT NULL
                    ORDER BY uf.created_at DESC
                ";
                break;
                
            case 'chords':
                $query = "
                    SELECT c.*
                    FROM user_favorites uf
                    JOIN chords c ON uf.chord_id = c.id
                    WHERE uf.user_id = ? AND uf.chord_id IS NOT NULL
                    ORDER BY uf.created_at DESC
                ";
                break;
                
            case 'lessons':
                $query = "
                    SELECT l.*
                    FROM user_favorites uf
                    JOIN lessons l ON uf.lesson_id = l.id
                    WHERE uf.user_id = ? AND uf.lesson_id IS NOT NULL
                    ORDER BY uf.created_at DESC
                ";
                break;
                
            default:
                // Get all favorites
                $songQuery = "
                    SELECT 'song' as type, s.id, s.title as name, a.name as artist_name, uf.created_at
                    FROM user_favorites uf
                    JOIN songs s ON uf.song_id = s.id
                    LEFT JOIN artists a ON s.artist_id = a.id
                    WHERE uf.user_id = ? AND uf.song_id IS NOT NULL
                ";
                
                $chordQuery = "
                    SELECT 'chord' as type, c.id, c.name, NULL as artist_name, uf.created_at
                    FROM user_favorites uf
                    JOIN chords c ON uf.chord_id = c.id
                    WHERE uf.user_id = ? AND uf.chord_id IS NOT NULL
                ";
                
                $lessonQuery = "
                    SELECT 'lesson' as type, l.id, l.title as name, NULL as artist_name, uf.created_at
                    FROM user_favorites uf
                    JOIN lessons l ON uf.lesson_id = l.id
                    WHERE uf.user_id = ? AND uf.lesson_id IS NOT NULL
                ";
                
                $query = "
                    ($songQuery) UNION ($chordQuery) UNION ($lessonQuery)
                    ORDER BY created_at DESC
                ";
                break;
        }
        
        $stmt = $conn->prepare($query);
        
        if ($type === 'all') {
            $stmt->bind_param("iii", $user['id'], $user['id'], $user['id']);
        } else {
            $stmt->bind_param("i", $user['id']);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        $favorites = [];
        while ($row = $result->fetch_assoc()) {
            $favorites[] = $row;
        }
        
        echo json_encode(['success' => true, 'data' => $favorites]);
        break;
        
    case 'POST':
        // Add to favorites
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($data['type']) || !isset($data['id'])) {
            echo json_encode(['success' => false, 'message' => 'Type and ID are required']);
            break;
        }
        
        $type = sanitizeInput($data['type']);
        $id = (int)$data['id'];
        
        // Determine which field to update based on type
        $field = null;
        switch ($type) {
            case 'song':
                $field = 'song_id';
                break;
                
            case 'chord':
                $field = 'chord_id';
                break;
                
            case 'lesson':
                $field = 'lesson_id';
                break;
                
            default:
                echo json_encode(['success' => false, 'message' => 'Invalid type']);
                break 2; // Break out of both switch and case
        }
        
        // Check if already in favorites
        $checkQuery = "SELECT id FROM user_favorites WHERE user_id = ? AND $field = ?";
        $checkStmt = $conn->prepare($checkQuery);
        $checkStmt->bind_param("ii", $user['id'], $id);
        $checkStmt->execute();
        
        if ($checkStmt->get_result()->num_rows > 0) {
            echo json_encode(['success' => false, 'message' => 'Already in favorites']);
            $checkStmt->close();
            break;
        }
        
        $checkStmt->close();
        
        // Add to favorites
        $query = "INSERT INTO user_favorites (user_id, $field, created_at) VALUES (?, ?, NOW())";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ii", $user['id'], $id);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Added to favorites']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to add to favorites']);
        }
        break;
        
    case 'DELETE':
        // Remove from favorites
        if (!isset($_GET['type']) || !isset($_GET['id'])) {
            echo json_encode(['success' => false, 'message' => 'Type and ID are required']);
            break;
        }
        
        $type = sanitizeInput($_GET['type']);
        $id = (int)$_GET['id'];
        
        // Determine which field to update based on type
        $field = null;
        switch ($type) {
            case 'song':
                $field = 'song_id';
                break;
                
            case 'chord':
                $field = 'chord_id';
                break;
                
            case 'lesson':
                $field = 'lesson_id';
                break;
                
            default:
                echo json_encode(['success' => false, 'message' => 'Invalid type']);
                break 2; // Break out of both switch and case
        }
        
        // Remove from favorites
        $query = "DELETE FROM user_favorites WHERE user_id = ? AND $field = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ii", $user['id'], $id);
        
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            echo json_encode(['success' => true, 'message' => 'Removed from favorites']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Not found in favorites']);
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
}

$stmt->close();
closeDB($conn);
?>
