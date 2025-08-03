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
if (!isset($data['login']) || !isset($data['password'])) {
    echo json_encode(['success' => false, 'message' => 'Email/username and password are required']);
    exit;
}

$login = trim($data['login']);
$password = $data['password'];

// Connect to database
$conn = connectDB();

// Check if user exists (can login with email or username)
$stmt = $conn->prepare("SELECT id, name, email, username, password, role FROM login WHERE email = ? OR username = ?");
$stmt->bind_param("ss", $login, $login);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid email/username or password']);
    $stmt->close();
    closeDB($conn);
    exit;
}

// Get user data
$user = $result->fetch_assoc();

// Verify password (using MD5 hash to match your database)
$hashedPassword = md5($password);
if ($hashedPassword !== $user['password']) {
    echo json_encode(['success' => false, 'message' => 'Invalid email/username or password']);
    $stmt->close();
    closeDB($conn);
    exit;
}

// Generate session token
$token = bin2hex(random_bytes(32));

// Prepare user data for response (exclude password)
unset($user['password']);
$user['token'] = $token;
// Use the role from database or default to 'user' if not set
if (!isset($user['role']) || empty($user['role'])) {
    $user['role'] = 'user';
}

// Return success response
echo json_encode([
    'success' => true, 
    'message' => 'Login successful', 
    'user' => $user
]);

$stmt->close();
closeDB($conn);
?>
