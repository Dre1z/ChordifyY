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
        // Get chords list or single chord
        if (isset($_GET['id'])) {
            // Get single chord
            $id = sanitizeInput($_GET['id']);
            
            $stmt = $conn->prepare("SELECT * FROM chords WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                echo json_encode(['success' => false, 'message' => 'Chord not found']);
                break;
            }
            
            $chord = $result->fetch_assoc();
            echo json_encode(['success' => true, 'data' => $chord]);
        } else {
            // Get all chords
            $query = "SELECT * FROM chords ORDER BY name";
            $result = $conn->query($query);
            
            $chords = [];
            while ($chord = $result->fetch_assoc()) {
                $chords[] = $chord;
            }
            
            echo json_encode(['success' => true, 'data' => $chords]);
        }
        break;
        
    case 'POST':
        // Create new chord - requires admin authentication
        $user = authenticateUser();
        
        if (!$user || $user['role'] !== 'admin') {
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            break;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        
        // Validate required fields
        if (!isset($data['name']) || !isset($data['finger_positions'])) {
            echo json_encode(['success' => false, 'message' => 'Name and finger positions are required']);
            break;
        }
        
        $name = sanitizeInput($data['name']);
        $fingerPositions = sanitizeInput($data['finger_positions']);
        $description = isset($data['description']) ? sanitizeInput($data['description']) : null;
        $difficulty = isset($data['difficulty']) ? sanitizeInput($data['difficulty']) : 'intermediate';
        
        // Insert chord
        $stmt = $conn->prepare("
            INSERT INTO chords (name, finger_positions, description, difficulty, created_at) 
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->bind_param("ssss", $name, $fingerPositions, $description, $difficulty);
        
        if ($stmt->execute()) {
            $chordId = $conn->insert_id;
            echo json_encode([
                'success' => true, 
                'message' => 'Chord created successfully',
                'data' => ['id' => $chordId]
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to create chord']);
        }
        break;
        
    case 'PUT':
        // Update chord - requires admin authentication
        $user = authenticateUser();
        
        if (!$user || $user['role'] !== 'admin') {
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            break;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($data['id'])) {
            echo json_encode(['success' => false, 'message' => 'Chord ID is required']);
            break;
        }
        
        $id = (int)$data['id'];
        
        // Check if chord exists
        $checkStmt = $conn->prepare("SELECT id FROM chords WHERE id = ?");
        $checkStmt->bind_param("i", $id);
        $checkStmt->execute();
        
        if ($checkStmt->get_result()->num_rows === 0) {
            echo json_encode(['success' => false, 'message' => 'Chord not found']);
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
        
        if (isset($data['finger_positions'])) {
            $updateFields[] = "finger_positions = ?";
            $params[] = sanitizeInput($data['finger_positions']);
            $types .= "s";
        }
        
        if (isset($data['description'])) {
            $updateFields[] = "description = ?";
            $params[] = sanitizeInput($data['description']);
            $types .= "s";
        }
        
        if (isset($data['difficulty'])) {
            $updateFields[] = "difficulty = ?";
            $params[] = sanitizeInput($data['difficulty']);
            $types .= "s";
        }
        
        if (empty($updateFields)) {
            echo json_encode(['success' => false, 'message' => 'No fields to update']);
            break;
        }
        
        // Update chord
        $query = "UPDATE chords SET " . implode(", ", $updateFields) . " WHERE id = ?";
        $stmt = $conn->prepare($query);
        
        $types .= "i";
        $params[] = $id;
        $stmt->bind_param($types, ...$params);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Chord updated successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update chord']);
        }
        break;
        
    case 'DELETE':
        // Delete chord - requires admin authentication
        $user = authenticateUser();
        
        if (!$user || $user['role'] !== 'admin') {
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            break;
        }
        
        if (!isset($_GET['id'])) {
            echo json_encode(['success' => false, 'message' => 'Chord ID is required']);
            break;
        }
        
        $id = (int)$_GET['id'];
        
        // Check if chord is used in any songs
        $checkStmt = $conn->prepare("SELECT COUNT(*) as count FROM song_chords WHERE chord_id = ?");
        $checkStmt->bind_param("i", $id);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        $usageCount = $checkResult->fetch_assoc()['count'];
        $checkStmt->close();
        
        if ($usageCount > 0) {
            echo json_encode([
                'success' => false, 
                'message' => 'Cannot delete chord as it is used in ' . $usageCount . ' songs'
            ]);
            break;
        }
        
        // Delete chord
        $stmt = $conn->prepare("DELETE FROM chords WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            echo json_encode(['success' => true, 'message' => 'Chord deleted successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Chord not found or could not be deleted']);
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
}

$stmt->close();
closeDB($conn);
?>
