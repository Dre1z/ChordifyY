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
$conn = connectDB();

// Handle different request methods
switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        // Get all users or a specific user
        try {
            if (isset($_GET['id'])) {
                // Get specific user
                $id = sanitizeInput($_GET['id']);
                $userQuery = "SELECT id, name, username, email, role, created_at, updated_at, is_active FROM login WHERE id = ?";
                $stmt = $conn->prepare($userQuery);
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows === 0) {
                    echo json_encode(['success' => false, 'message' => 'User not found']);
                    break;
                }
                
                $user = $result->fetch_assoc();
                echo json_encode(['success' => true, 'user' => $user]);
            } else {
                // Get all users
                $usersQuery = "
                    SELECT 
                        id, 
                        name, 
                        username, 
                        email, 
                        role, 
                        created_at, 
                        updated_at,
                        is_active
                    FROM login 
                    ORDER BY created_at DESC
                ";
                
                $usersResult = $conn->query($usersQuery);
                
                $users = [];
                while ($row = $usersResult->fetch_assoc()) {
                    // Format dates
                    $row['created_at'] = date('Y-m-d H:i:s', strtotime($row['created_at']));
                    $row['updated_at'] = $row['updated_at'] ? date('Y-m-d H:i:s', strtotime($row['updated_at'])) : null;
                    
                    // Ensure role is set
                    if (!$row['role']) {
                        $row['role'] = 'user';
                    }
                    
                    // Ensure is_active is set
                    if (!isset($row['is_active'])) {
                        $row['is_active'] = 1;
                    }
                    
                    $users[] = $row;
                }
                
                echo json_encode([
                    'success' => true,
                    'users' => $users,
                    'total' => count($users)
                ]);
            }
        } catch (Exception $e) {
            echo json_encode([
                'success' => false,
                'message' => 'Error loading users: ' . $e->getMessage()
            ]);
        }
        break;
        
    case 'POST':
        // Add a new user
        try {
            // Get JSON data from request body
            $data = json_decode(file_get_contents('php://input'), true);
            
            // Validate required fields
            if (!isset($data['name']) || !isset($data['email']) || !isset($data['username']) || !isset($data['password'])) {
                echo json_encode(['success' => false, 'message' => 'Missing required fields']);
                break;
            }
            
            // Sanitize inputs
            $name = sanitizeInput($data['name']);
            $email = sanitizeInput($data['email']);
            $username = sanitizeInput($data['username']);
            $password = md5(sanitizeInput($data['password'])); // Using MD5 for compatibility with existing system
            $role = isset($data['role']) ? sanitizeInput($data['role']) : 'user';
            
            // Check if username or email already exists
            $checkQuery = "SELECT id FROM login WHERE username = ? OR email = ?";
            $checkStmt = $conn->prepare($checkQuery);
            $checkStmt->bind_param("ss", $username, $email);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();
            
            if ($checkResult->num_rows > 0) {
                echo json_encode(['success' => false, 'message' => 'Username or email already exists']);
                break;
            }
            
            // Insert new user
            $insertQuery = "INSERT INTO login (name, email, username, password, role, created_at, is_active) VALUES (?, ?, ?, ?, ?, NOW(), 1)";
            $insertStmt = $conn->prepare($insertQuery);
            $insertStmt->bind_param("sssss", $name, $email, $username, $password, $role);
            
            if ($insertStmt->execute()) {
                $userId = $insertStmt->insert_id;
                echo json_encode(['success' => true, 'message' => 'User added successfully', 'user_id' => $userId]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Error adding user: ' . $insertStmt->error]);
            }
            
            $insertStmt->close();
            $checkStmt->close();
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Error adding user: ' . $e->getMessage()]);
        }
        break;
        
    case 'PUT':
        // Update user
        try {
            // Get JSON data from request body
            $data = json_decode(file_get_contents('php://input'), true);
            
            // Validate required fields
            if (!isset($data['id'])) {
                echo json_encode(['success' => false, 'message' => 'Missing user ID']);
                break;
            }
            
            $id = sanitizeInput($data['id']);
            
            // Build update query based on provided fields
            $updateFields = [];
            $params = [];
            $types = "";
            
            if (isset($data['name'])) {
                $updateFields[] = "name = ?";
                $params[] = sanitizeInput($data['name']);
                $types .= "s";
            }
            
            if (isset($data['email'])) {
                $updateFields[] = "email = ?";
                $params[] = sanitizeInput($data['email']);
                $types .= "s";
            }
            
            if (isset($data['username'])) {
                $updateFields[] = "username = ?";
                $params[] = sanitizeInput($data['username']);
                $types .= "s";
            }
            
            if (isset($data['password'])) {
                $updateFields[] = "password = ?";
                $params[] = md5(sanitizeInput($data['password']));
                $types .= "s";
            }
            
            if (isset($data['role'])) {
                $updateFields[] = "role = ?";
                $params[] = sanitizeInput($data['role']);
                $types .= "s";
            }
            
            if (isset($data['is_active'])) {
                $updateFields[] = "is_active = ?";
                $params[] = (int)$data['is_active'];
                $types .= "i";
            }
            
            // Add updated_at timestamp
            $updateFields[] = "updated_at = NOW()";
            
            // If no fields to update, return error
            if (empty($updateFields)) {
                echo json_encode(['success' => false, 'message' => 'No fields to update']);
                break;
            }
            
            // Build and execute query
            $updateQuery = "UPDATE login SET " . implode(", ", $updateFields) . " WHERE id = ?";
            $params[] = $id;
            $types .= "i";
            
            $updateStmt = $conn->prepare($updateQuery);
            $updateStmt->bind_param($types, ...$params);
            
            if ($updateStmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'User updated successfully']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Error updating user: ' . $updateStmt->error]);
            }
            
            $updateStmt->close();
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Error updating user: ' . $e->getMessage()]);
        }
        break;
        
    case 'DELETE':
        // Delete user
        try {
            // Validate required fields
            if (!isset($_GET['id'])) {
                echo json_encode(['success' => false, 'message' => 'Missing user ID']);
                break;
            }
            
            $id = sanitizeInput($_GET['id']);
            
            // Delete user
            $deleteQuery = "DELETE FROM login WHERE id = ?";
            $deleteStmt = $conn->prepare($deleteQuery);
            $deleteStmt->bind_param("i", $id);
            
            if ($deleteStmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'User deleted successfully']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Error deleting user: ' . $deleteStmt->error]);
            }
            
            $deleteStmt->close();
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Error deleting user: ' . $e->getMessage()]);
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Unsupported request method']);
        break;
}

closeDB($conn);
?>