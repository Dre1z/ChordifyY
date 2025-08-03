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
        // Get songs list or single song
        if (isset($_GET['id'])) {
            // Get single song
            $id = sanitizeInput($_GET['id']);
            
            $stmt = $conn->prepare("
                SELECT s.*, a.name as artist_name 
                FROM songs s
                LEFT JOIN artists a ON s.artist_id = a.id
                WHERE s.id = ?
            ");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                echo json_encode(['success' => false, 'message' => 'Song not found']);
                break;
            }
            
            $song = $result->fetch_assoc();
            
            // Get chords for this song
            $chordStmt = $conn->prepare("
                SELECT c.* 
                FROM song_chords sc
                JOIN chords c ON sc.chord_id = c.id
                WHERE sc.song_id = ?
                ORDER BY sc.position
            ");
            $chordStmt->bind_param("i", $id);
            $chordStmt->execute();
            $chordResult = $chordStmt->get_result();
            
            $chords = [];
            while ($chord = $chordResult->fetch_assoc()) {
                $chords[] = $chord;
            }
            
            $song['chords'] = $chords;
            
            echo json_encode(['success' => true, 'data' => $song]);
            $chordStmt->close();
        } else {
            // Get all songs with pagination
            $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
            $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
            $offset = ($page - 1) * $limit;
            
            // Add search and filter functionality
            $where = "1=1";
            $params = [];
            $types = "";
            
            if (isset($_GET['search']) && !empty($_GET['search'])) {
                $search = "%" . sanitizeInput($_GET['search']) . "%";
                $where .= " AND (s.title LIKE ? OR a.name LIKE ?)";
                $params[] = $search;
                $params[] = $search;
                $types .= "ss";
            }
            
            if (isset($_GET['difficulty']) && !empty($_GET['difficulty'])) {
                $difficulty = sanitizeInput($_GET['difficulty']);
                $where .= " AND s.difficulty = ?";
                $params[] = $difficulty;
                $types .= "s";
            }
            
            if (isset($_GET['genre']) && !empty($_GET['genre'])) {
                $genre = sanitizeInput($_GET['genre']);
                $where .= " AND s.genre = ?";
                $params[] = $genre;
                $types .= "s";
            }
            
            // Count total records for pagination
            $countQuery = "
                SELECT COUNT(*) as total 
                FROM songs s
                LEFT JOIN artists a ON s.artist_id = a.id
                WHERE $where
            ";
            
            $countStmt = $conn->prepare($countQuery);
            if (!empty($types)) {
                $countStmt->bind_param($types, ...$params);
            }
            $countStmt->execute();
            $countResult = $countStmt->get_result();
            $totalRecords = $countResult->fetch_assoc()['total'];
            $totalPages = ceil($totalRecords / $limit);
            
            // Get songs
            $query = "
                SELECT s.*, a.name as artist_name 
                FROM songs s
                LEFT JOIN artists a ON s.artist_id = a.id
                WHERE $where
                ORDER BY s.created_at DESC
                LIMIT ? OFFSET ?
            ";
            
            $stmt = $conn->prepare($query);
            $types .= "ii";
            $params[] = $limit;
            $params[] = $offset;
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $songs = [];
            while ($song = $result->fetch_assoc()) {
                $songs[] = $song;
            }
            
            echo json_encode([
                'success' => true, 
                'data' => $songs,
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
        // Create new song - requires authentication
        $user = authenticateUser();
        
        if (!$user || $user['role'] !== 'admin') {
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            break;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        
        // Validate required fields
        if (!isset($data['title'])) {
            echo json_encode(['success' => false, 'message' => 'Title is required']);
            break;
        }
        
        $title = sanitizeInput($data['title']);
        $artistId = isset($data['artist_id']) ? (int)$data['artist_id'] : 0;
        $genre = isset($data['genre']) ? sanitizeInput($data['genre']) : null;
        $difficulty = isset($data['difficulty']) ? sanitizeInput($data['difficulty']) : 'intermediate';
        $content = isset($data['content']) ? sanitizeInput($data['content']) : null;
        
        // If we have an artist name but no valid artist_id, try to find or create the artist
        if ((!$artistId || $artistId === 0) && isset($data['artist']) && !empty($data['artist'])) {
            $artistName = sanitizeInput($data['artist']);
            
            // Check if artist exists
            $artistStmt = $conn->prepare("SELECT id FROM artists WHERE name = ?");
            $artistStmt->bind_param("s", $artistName);
            $artistStmt->execute();
            $artistResult = $artistStmt->get_result();
            
            if ($artistResult && $artistResult->num_rows > 0) {
                // Artist exists, use the existing ID
                $artistId = $artistResult->fetch_assoc()['id'];
            } else {
                // Artist doesn't exist, create a new one
                $createArtistStmt = $conn->prepare("INSERT INTO artists (name, created_at) VALUES (?, NOW())");
                $createArtistStmt->bind_param("s", $artistName);
                
                if ($createArtistStmt->execute()) {
                    $artistId = $conn->insert_id;
                }
                
                $createArtistStmt->close();
            }
            
            $artistStmt->close();
        }
        
        // Insert song
        $stmt = $conn->prepare("
            INSERT INTO songs (title, artist_id, genre, difficulty, content, created_at, updated_at) 
            VALUES (?, ?, ?, ?, ?, NOW(), NOW())
        ");
        $stmt->bind_param("sisss", $title, $artistId, $genre, $difficulty, $content);
        
        if ($stmt->execute()) {
            $songId = $conn->insert_id;
            
            // Add chords if provided
            if (isset($data['chords']) && is_array($data['chords'])) {
                $chordStmt = $conn->prepare("
                    INSERT INTO song_chords (song_id, chord_id, position) 
                    VALUES (?, ?, ?)
                ");
                
                foreach ($data['chords'] as $index => $chordId) {
                    $position = $index + 1;
                    $chordStmt->bind_param("iii", $songId, $chordId, $position);
                    $chordStmt->execute();
                }
                
                $chordStmt->close();
            }
            
            echo json_encode([
                'success' => true, 
                'message' => 'Song created successfully',
                'data' => ['id' => $songId]
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to create song']);
        }
        break;
        
    case 'PUT':
        // Update song - requires authentication
        $user = authenticateUser();
        
        if (!$user || $user['role'] !== 'admin') {
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            break;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($data['id'])) {
            echo json_encode(['success' => false, 'message' => 'Song ID is required']);
            break;
        }
        
        $id = (int)$data['id'];
        
        // Check if song exists
        $checkStmt = $conn->prepare("SELECT id FROM songs WHERE id = ?");
        $checkStmt->bind_param("i", $id);
        $checkStmt->execute();
        
        if ($checkStmt->get_result()->num_rows === 0) {
            echo json_encode(['success' => false, 'message' => 'Song not found']);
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
        
        if (isset($data['artist_id'])) {
            $updateFields[] = "artist_id = ?";
            $params[] = (int)$data['artist_id'];
            $types .= "i";
        }
        
        if (isset($data['genre'])) {
            $updateFields[] = "genre = ?";
            $params[] = sanitizeInput($data['genre']);
            $types .= "s";
        }
        
        if (isset($data['difficulty'])) {
            $updateFields[] = "difficulty = ?";
            $params[] = sanitizeInput($data['difficulty']);
            $types .= "s";
        }
        
        if (isset($data['content'])) {
            $updateFields[] = "content = ?";
            $params[] = sanitizeInput($data['content']);
            $types .= "s";
        }
        
        $updateFields[] = "updated_at = NOW()";
        
        if (empty($updateFields)) {
            echo json_encode(['success' => false, 'message' => 'No fields to update']);
            break;
        }
        
        // Update song
        $query = "UPDATE songs SET " . implode(", ", $updateFields) . " WHERE id = ?";
        $stmt = $conn->prepare($query);
        
        $types .= "i";
        $params[] = $id;
        $stmt->bind_param($types, ...$params);
        
        if ($stmt->execute()) {
            // Update chords if provided
            if (isset($data['chords']) && is_array($data['chords'])) {
                // Delete existing chord associations
                $deleteStmt = $conn->prepare("DELETE FROM song_chords WHERE song_id = ?");
                $deleteStmt->bind_param("i", $id);
                $deleteStmt->execute();
                $deleteStmt->close();
                
                // Add new chord associations
                $chordStmt = $conn->prepare("
                    INSERT INTO song_chords (song_id, chord_id, position) 
                    VALUES (?, ?, ?)
                ");
                
                foreach ($data['chords'] as $index => $chordId) {
                    $position = $index + 1;
                    $chordStmt->bind_param("iii", $id, $chordId, $position);
                    $chordStmt->execute();
                }
                
                $chordStmt->close();
            }
            
            echo json_encode(['success' => true, 'message' => 'Song updated successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update song']);
        }
        break;
        
    case 'DELETE':
        // Delete song - requires authentication
        $user = authenticateUser();
        
        if (!$user || $user['role'] !== 'admin') {
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            break;
        }
        
        if (!isset($_GET['id'])) {
            echo json_encode(['success' => false, 'message' => 'Song ID is required']);
            break;
        }
        
        $id = (int)$_GET['id'];
        
        // Delete chord associations first
        $chordStmt = $conn->prepare("DELETE FROM song_chords WHERE song_id = ?");
        $chordStmt->bind_param("i", $id);
        $chordStmt->execute();
        $chordStmt->close();
        
        // Delete song
        $stmt = $conn->prepare("DELETE FROM songs WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            echo json_encode(['success' => true, 'message' => 'Song deleted successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Song not found or could not be deleted']);
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
}

$stmt->close();
closeDB($conn);
?>
