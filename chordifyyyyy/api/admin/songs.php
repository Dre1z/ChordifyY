<?php
// Include database configuration
require_once '../../config/database.php';
require_once '../../utils/security.php';

// Set headers for JSON response
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Connect to database
// Use chordify_db instead of login database
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, 'chordify_db');

// Check connection
if ($conn->connect_error) {
    die(json_encode([
        'success' => false,
        'message' => 'Connection failed: ' . $conn->connect_error
    ]));
}

// Set charset to handle special characters
$conn->set_charset("utf8");

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Log request data for debugging
$requestData = file_get_contents('php://input');
file_put_contents('../../logs/admin_songs_debug.log', date('Y-m-d H:i:s') . ' - Request: ' . $requestData . PHP_EOL, FILE_APPEND);

// Handle different request methods
switch ($_SERVER['REQUEST_METHOD']) {
    case 'POST':
        // Create new song - no authentication required for admin API
        $data = json_decode($requestData, true);
        
        // Log decoded data
        file_put_contents('../../logs/admin_songs_debug.log', date('Y-m-d H:i:s') . ' - Decoded: ' . print_r($data, true) . PHP_EOL, FILE_APPEND);
        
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
            echo json_encode(['success' => false, 'message' => 'Failed to create song: ' . $conn->error]);
        }
        break;
        
    case 'DELETE':
        // Delete song - no authentication required for admin API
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
$conn->close();
?>