<?php
// Include database configuration
require_once '../../config/database.php';

// Set headers for JSON response
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

// Check if request method is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// Get POST data (handle both JSON and form data)
$input = file_get_contents('php://input');
if (!empty($input)) {
    $data = json_decode($input, true);
} else {
    $data = $_POST;
}

// Validate required fields
if (!isset($data['name']) || !isset($data['username']) || !isset($data['password'])) {
    echo json_encode(['success' => false, 'message' => 'Name, username and password are required']);
    exit;
}

$name = trim($data['name']);
$username = trim($data['username']);
$password = $data['password'];

// Validate name
if (empty($name) || strlen($name) < 2) {
    echo json_encode(['success' => false, 'message' => 'Name must be at least 2 characters long']);
    exit;
}

// Validate username
if (empty($username) || strlen($username) < 3) {
    echo json_encode(['success' => false, 'message' => 'Username must be at least 3 characters long']);
    exit;
}

// Validate password strength
if (strlen($password) < 6) {
    echo json_encode(['success' => false, 'message' => 'Password must be at least 6 characters']);
    exit;
}

// Connect to database
$conn = connectDB();

// Check if username already exists
$stmt = $conn->prepare("SELECT id FROM login WHERE username = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    echo json_encode(['success' => false, 'message' => 'Username already exists']);
    $stmt->close();
    closeDB($conn);
    exit;
}

// Hash password with MD5 (to match your varchar(32) field)
$hashedPassword = md5($password);

// Generate a placeholder email (since the table requires it)
$placeholderEmail = $username . '@chordify.local';

// Generate confirmation code
$confirmCode = bin2hex(random_bytes(16));

// Insert new user into your existing login table
$stmt = $conn->prepare("INSERT INTO login (name, email, username, password, confirmcode, role, is_active) VALUES (?, ?, ?, ?, ?, 'user', 1)");
$stmt->bind_param("sssss", $name, $placeholderEmail, $username, $hashedPassword, $confirmCode);

if ($stmt->execute()) {
    $userId = $conn->insert_id;
    
    // Return success response with user data
    echo json_encode([
        'success' => true, 
        'message' => 'Registration successful', 
        'user' => [
            'id' => $userId,
            'name' => $name,
            'username' => $username,
            'role' => 'user'
        ]
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'Registration failed: ' . $conn->error]);
}

$stmt->close();
closeDB($conn);
?>
