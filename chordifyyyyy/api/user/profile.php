<?php
// Include database configuration
require_once '../../config/database.php';
require_once '../../utils/security.php';

// Set headers for JSON response
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, PUT, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

// Get user from session (simplified for our current system)
function getCurrentUser() {
    // For now, we'll get user from localStorage data
    // In a real system, you'd use proper session management
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);
    
    if (isset($data['user_id'])) {
        return ['id' => $data['user_id']];
    }
    
    return false;
}

$user = getCurrentUser();

if (!$user) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Connect to database
$conn = connectDB();

// Handle different request methods
switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        // Get user profile from login table
        $stmt = $conn->prepare("
            SELECT id, name, email, username, role, created_at, updated_at
            FROM login
            WHERE id = ?
        ");
        $stmt->bind_param("i", $user['id']);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            echo json_encode(['success' => false, 'message' => 'User not found']);
            break;
        }
        
        $profile = $result->fetch_assoc();
        
        // Get user stats (simplified for now)
        $stats = [
            'playlist_count' => 0,
            'favorites_count' => 0,
            'completed_count' => 0
        ];
        
        $profile['stats'] = $stats;
        
        echo json_encode(['success' => true, 'data' => $profile]);
        break;
        
    case 'PUT':
        // Update user profile
        $data = json_decode(file_get_contents('php://input'), true);
        
        // Build update query
        $updateFields = [];
        $params = [];
        $types = "";
        
        if (isset($data['name'])) {
            $updateFields[] = "name = ?";
            $params[] = sanitizeInput($data['name']);
            $types .= "s";
        }
        
        if (isset($data['username'])) {
            // Check if username is already in use by another user
            $usernameStmt = $conn->prepare("SELECT id FROM login WHERE username = ? AND id != ?");
            $username = sanitizeInput($data['username']);
            $usernameStmt->bind_param("si", $username, $user['id']);
            $usernameStmt->execute();
            $usernameResult = $usernameStmt->get_result();
            
            if ($usernameResult->num_rows > 0) {
                echo json_encode(['success' => false, 'message' => 'Username already in use']);
                $usernameStmt->close();
                break;
            }
            
            $usernameStmt->close();
            
            $updateFields[] = "username = ?";
            $params[] = $username;
            $types .= "s";
        }
        
        if (isset($data['password']) && isset($data['current_password'])) {
            // Verify current password
            $pwdStmt = $conn->prepare("SELECT password FROM login WHERE id = ?");
            $pwdStmt->bind_param("i", $user['id']);
            $pwdStmt->execute();
            $pwdResult = $pwdStmt->get_result();
            $currentHash = $pwdResult->fetch_assoc()['password'];
            $pwdStmt->close();
            
            // Check if current password matches (using MD5 for compatibility)
            if (md5($data['current_password']) !== $currentHash) {
                echo json_encode(['success' => false, 'message' => 'Current password is incorrect']);
                break;
            }
            
            // Validate new password
            if (strlen($data['password']) < 6) {
                echo json_encode(['success' => false, 'message' => 'Password must be at least 6 characters']);
                break;
            }
            
            $updateFields[] = "password = ?";
            $params[] = md5($data['password']); // Using MD5 for compatibility
            $types .= "s";
        }
        
        $updateFields[] = "updated_at = NOW()";
        
        if (empty($updateFields)) {
            echo json_encode(['success' => false, 'message' => 'No fields to update']);
            break;
        }
        
        // Update user
        $query = "UPDATE login SET " . implode(", ", $updateFields) . " WHERE id = ?";
        $stmt = $conn->prepare($query);
        
        $types .= "i";
        $params[] = $user['id'];
        $stmt->bind_param($types, ...$params);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Profile updated successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update profile']);
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
}

$stmt->close();
closeDB($conn);
?>
