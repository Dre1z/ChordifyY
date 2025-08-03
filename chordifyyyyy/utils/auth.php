<?php
// Authentication utility functions

/**
 * Authenticate user based on token
 * 
 * @return array|bool User data if authenticated, false otherwise
 */
function authenticateUser() {
    // Check for token in headers
    $headers = getallheaders();
    $authHeader = isset($headers['Authorization']) ? $headers['Authorization'] : '';
    
    // Check for token in query string (fallback)
    if (empty($authHeader) && isset($_GET['token'])) {
        $authHeader = 'Bearer ' . $_GET['token'];
    }
    
    // Extract token from Authorization header
    if (!empty($authHeader) && preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
        $token = $matches[1];
        
        // Connect to database
        $conn = connectDB();
        
        // Check if token exists and is valid
        $stmt = $conn->prepare("
            SELECT u.id, u.name, u.email, u.role
            FROM user_sessions s
            JOIN users u ON s.user_id = u.id
            WHERE s.token = ? AND s.expires_at > NOW()
        ");
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            $stmt->close();
            closeDB($conn);
            return $user;
        }
        
        $stmt->close();
        closeDB($conn);
    }
    
    return false;
}

/**
 * Check if user has admin role
 * 
 * @param array $user User data
 * @return bool Whether user is admin
 */
function isAdmin($user) {
    return isset($user['role']) && $user['role'] === 'admin';
}

/**
 * Logout user by invalidating token
 * 
 * @param string $token The token to invalidate
 * @return bool Whether logout was successful
 */
function logoutUser($token) {
    $conn = connectDB();
    
    $stmt = $conn->prepare("DELETE FROM user_sessions WHERE token = ?");
    $stmt->bind_param("s", $token);
    $result = $stmt->execute();
    
    $stmt->close();
    closeDB($conn);
    
    return $result;
}
?>
