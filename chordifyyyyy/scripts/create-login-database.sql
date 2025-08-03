-- Create the login database if it doesn't exist
CREATE DATABASE IF NOT EXISTS login;
USE login;

-- Create the login table if it doesn't exist
CREATE TABLE IF NOT EXISTS login (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(32) NOT NULL,  -- MD5 hash is 32 characters
    confirmcode VARCHAR(100),
    role ENUM('user', 'admin') DEFAULT 'user',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    is_active BOOLEAN DEFAULT 1,
    UNIQUE INDEX idx_username (username),
    INDEX idx_email (email)
);

-- Create a default admin user (password: admin123)
INSERT IGNORE INTO login (name, email, username, password, role, is_active) 
VALUES ('Admin User', 'admin@chordify.com', 'admin', MD5('admin123'), 'admin', 1);

-- Show the table structure
DESCRIBE login;