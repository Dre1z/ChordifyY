<?php
// Include database configuration
require_once '../../config/database.php';
require_once '../../utils/security.php';
require_once '../../utils/email.php';

// Set headers for JSON response
header('Content-Type: application/json');

// Check if request method is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// Get POST data
$data = json_decode(file_get_contents('php://input'), true);

// Check if this is a reset request or token verification
if (isset($data['email']) && !isset($data['token'])) {
    // This is a password reset request
    $email = sanitizeInput($data['email']);
    
    // Connect to database
    $conn = connectDB();
    
    // Check if user exists
    $stmt = $conn->prepare("SELECT id, name FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        // Don't reveal that the email doesn't exist for security
        echo json_encode(['success' => true, 'message' => 'If your email is registered, you will receive reset instructions']);
        $stmt->close();
        closeDB($conn);
        exit;
    }
    
    $user = $result->fetch_assoc();
    
    // Generate reset token
    $token = bin2hex(random_bytes(32));
    $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
    
    // Store token in database
    $stmt = $conn->prepare("INSERT INTO password_resets (user_id, token, expires_at) VALUES (?, ?, ?)");
    $stmt->bind_param("iss", $user['id'], $token, $expires);
    $stmt->execute();
    
    // Send email with reset link
    $resetLink = "https://yourwebsite.com/reset-password.html?token=" . $token;
    $subject = "Password Reset Request";
    $message = "Hello " . $user['name'] . ",\n\n";
    $message .= "You requested a password reset. Click the link below to reset your password:\n\n";
    $message .= $resetLink . "\n\n";
    $message .= "This link will expire in 1 hour.\n\n";
    $message .= "If you did not request this, please ignore this email.\n\n";
    $message .= "Regards,\nChordify Team";
    
    sendEmail($email, $subject, $message);
    
    echo json_encode(['success' => true, 'message' => 'If your email is registered, you will receive reset instructions']);
    
    $stmt->close();
    closeDB($conn);
} else if (isset($data['token']) && isset($data['password'])) {
    // This is a password update with token
    $token = sanitizeInput($data['token']);
    $password = $data['password'];
    
    // Validate password strength
    if (strlen($password) < 8) {
        echo json_encode(['success' => false, 'message' => 'Password must be at least 8 characters']);
        exit;
    }
    
    // Connect to database
    $conn = connectDB();
    
    // Check if token is valid and not expired
    $stmt = $conn->prepare("SELECT user_id FROM password_resets WHERE token = ? AND expires_at > NOW()");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid or expired token']);
        $stmt->close();
        closeDB($conn);
        exit;
    }
    
    $reset = $result->fetch_assoc();
    $userId = $reset['user_id'];
    
    // Hash new password
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
    
    // Update user password
    $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
    $stmt->bind_param("si", $hashedPassword, $userId);
    
    if ($stmt->execute()) {
        // Delete used token
        $stmt = $conn->prepare("DELETE FROM password_resets WHERE token = ?");
        $stmt->bind_param("s", $token);
        $stmt->execute();
        
        echo json_encode(['success' => true, 'message' => 'Password has been reset successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to reset password']);
    }
    
    $stmt->close();
    closeDB($conn);
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request parameters']);
}
?>
