<?php
// Include database configuration
require_once '../../config/database.php';
require_once '../../utils/security.php';
require_once '../../utils/auth.php';

// Set headers for JSON response
header('Content-Type: application/json');

// Connect to database
$conn = connectDB();

// All playlist operations require authentication
$user = authenticateUser();

if (!$user) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    closeDB($conn);
    exit;
}

// Handle different request methods
switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        // Get playlists list or single playlist
        if (isset($_GET['id'])) {
            // Get single playlist
            $id = sanitizeInput($_GET['id']);
            
            // Check if user owns this playlist or is admin
            $stmt = $conn->prepare("
                SELECT p.* 
                FROM playlists p
                WHERE p.id = ? AND (p.user_id = ? OR p.is_public = 1 OR ? = 'admin')
            ");
            $stmt->bind_param("iis", $id, $user['id'], $user['role']);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                echo json_encode(['success' => false, 'message' => 'Playlist not found or access denied']);
                break;
            }
            
            $playlist = $result->fetch_assoc();
            
            // Get songs in this playlist
            $songStmt = $conn->prepare("
                SELECT s.*, a.name as artist_name 
                FROM playlist_songs ps
                JOIN songs s ON ps.song_id = s.id
                LEFT JOIN artists a ON s.artist_id = a.id
                WHERE ps.playlist_id = ?
                ORDER BY ps.position
            ");
            $songStmt->bind_param("i", $id);
            $songStmt->execute();
            $songResult = $songStmt->get_result();
            
            $songs = [];
            while ($song = $songResult->fetch_assoc()) {
                $songs[] = $song;
            }
            
            $playlist['songs'] = $songs;
            
            echo json_encode(['success' => true, 'data' => $playlist]);
            $songStmt->close();
        } else {
            // Get all playlists for the user
            $stmt = $conn->prepare("
                SELECT p.*, u.name as creator_name, COUNT(ps.song_id) as song_count
                FROM playlists p
                LEFT JOIN users u ON p.user_id = u.id
                LEFT JOIN playlist_songs ps ON p.id = ps.playlist_id
                WHERE p.user_id = ? OR p.is_public = 1
                GROUP BY p.id
                ORDER BY p.created_at DESC
            ");
            $stmt->bind_param("i", $user['id']);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $playlists = [];
            while ($playlist = $result->fetch_assoc()) {
                $playlists[] = $playlist;
            }
            
            echo json_encode(['success' => true, 'data' => $playlists]);
        }
        break;
        
    case 'POST':
        // Create new playlist
        $data = json_decode(file_get_contents('php://input'), true);
        
        // Validate required fields
        if (!isset($data['name'])) {
            echo json_encode(['success' => false, 'message' => 'Playlist name is required']);
            break;
        }
        
        $name = sanitizeInput($data['name']);
        $description = isset($data['description']) ? sanitizeInput($data['description']) : null;
        $isPublic = isset($data['is_public']) ? (int)$data['is_public'] : 0;
        
        // Insert playlist
        $stmt = $conn->prepare("
            INSERT INTO playlists (name, description, user_id, is_public, created_at, updated_at) 
            VALUES (?, ?, ?, ?, NOW(), NOW())
        ");
        $stmt->bind_param("ssii", $name, $description, $user['id'], $isPublic);
        
        if ($stmt->execute()) {
            $playlistId = $conn->insert_id;
            
            // Add songs if provided
            if (isset($data['songs']) && is_array($data['songs'])) {
                $songStmt = $conn->prepare("
                    INSERT INTO playlist_songs (playlist_id, song_id, position) 
                    VALUES (?, ?, ?)
                ");
                
                foreach ($data['songs'] as $index => $songId) {
                    $position = $index + 1;
                    $songStmt->bind_param("iii", $playlistId, $songId, $position);
                    $songStmt->execute();
                }
                
                $songStmt->close();
            }
            
            echo json_encode([
                'success' => true, 
                'message' => 'Playlist created successfully',
                'data' => ['id' => $playlistId]
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to create playlist']);
        }
        break;
        
    case 'PUT':
        // Update playlist
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($data['id'])) {
            echo json_encode(['success' => false, 'message' => 'Playlist ID is required']);
            break;
        }
        
        $id = (int)$data['id'];
        
        // Check if user owns this playlist
        $checkStmt = $conn->prepare("SELECT user_id FROM playlists WHERE id = ?");
        $checkStmt->bind_param("i", $id);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        
        if ($checkResult->num_rows === 0) {
            echo json_encode(['success' => false, 'message' => 'Playlist not found']);
            $checkStmt->close();
            break;
        }
        
        $playlist = $checkResult->fetch_assoc();
        
        if ($playlist['user_id'] !== $user['id'] && $user['role'] !== 'admin') {
            echo json_encode(['success' => false, 'message' => 'You do not have permission to update this playlist']);
            $checkStmt->close();
            break;
        }
        
        $checkStmt->close();
        
        // Build update query
        $updateFields = [];
        $params = [];
        $types = "";
        
        if (isset($data['name'])) {
            $updateFields[] = "name = ?";
            $params[] = sanitizeInput($data['name']);
            $types .= "s";
        }
        
        if (isset($data['description'])) {
            $updateFields[] = "description = ?";
            $params[] = sanitizeInput($data['description']);
            $types .= "s";
        }
        
        if (isset($data['is_public'])) {
            $updateFields[] = "is_public = ?";
            $params[] = (int)$data['is_public'];
            $types .= "i";
        }
        
        $updateFields[] = "updated_at = NOW()";
        
        if (empty($updateFields)) {
            echo json_encode(['success' => false, 'message' => 'No fields to update']);
            break;
        }
        
        // Update playlist
        $query = "UPDATE playlists SET " . implode(", ", $updateFields) . " WHERE id = ?";
        $stmt = $conn->prepare($query);
        
        $types .= "i";
        $params[] = $id;
        $stmt->bind_param($types, ...$params);
        
        if ($stmt->execute()) {
            // Update songs if provided
            if (isset($data['songs']) && is_array($data['songs'])) {
                // Delete existing song associations
                $deleteStmt = $conn->prepare("DELETE FROM playlist_songs WHERE playlist_id = ?");
                $deleteStmt->bind_param("i", $id);
                $deleteStmt->execute();
                $deleteStmt->close();
                
                // Add new song associations
                $songStmt = $conn->prepare("
                    INSERT INTO playlist_songs (playlist_id, song_id, position) 
                    VALUES (?, ?, ?)
                ");
                
                foreach ($data['songs'] as $index => $songId) {
                    $position = $index + 1;
                    $songStmt->bind_param("iii", $id, $songId, $position);
                    $songStmt->execute();
                }
                
                $songStmt->close();
            }
            
            echo json_encode(['success' => true, 'message' => 'Playlist updated successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update playlist']);
        }
        break;
        
    case 'DELETE':
        // Delete playlist
        if (!isset($_GET['id'])) {
            echo json_encode(['success' => false, 'message' => 'Playlist ID is required']);
            break;
        }
        
        $id = (int)$_GET['id'];
        
        // Check if user owns this playlist
        $checkStmt = $conn->prepare("SELECT user_id FROM playlists WHERE id = ?");
        $checkStmt->bind_param("i", $id);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        
        if ($checkResult->num_rows === 0) {
            echo json_encode(['success' => false, 'message' => 'Playlist not found']);
            $checkStmt->close();
            break;
        }
        
        $playlist = $checkResult->fetch_assoc();
        
        if ($playlist['user_id'] !== $user['id'] && $user['role'] !== 'admin') {
            echo json_encode(['success' => false, 'message' => 'You do not have permission to delete this playlist']);
            $checkStmt->close();
            break;
        }
        
        $checkStmt->close();
        
        // Delete song associations first
        $songStmt = $conn->prepare("DELETE FROM playlist_songs WHERE playlist_id = ?");
        $songStmt->bind_param("i", $id);
        $songStmt->execute();
        $songStmt->close();
        
        // Delete playlist
        $stmt = $conn->prepare("DELETE FROM playlists WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            echo json_encode(['success' => true, 'message' => 'Playlist deleted successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Playlist could not be deleted']);
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
}

$stmt->close();
closeDB($conn);
?>
