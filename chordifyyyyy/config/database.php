<?php
// Database configuration for your existing login database
define('DB_HOST', '127.0.0.1');
define('DB_USER', 'root');        // Your MySQL username
define('DB_PASS', '');            // Your MySQL password (if any)
define('DB_NAME', 'login');       // Your existing database name with login table

// Create database connection
function connectDB() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    // Check connection
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }
    
    // Set charset to handle special characters
    $conn->set_charset("utf8");
    
    return $conn;
}

// Close database connection
function closeDB($conn) {
    $conn->close();
}
?>
