-- Optional: Add additional columns to your existing login table
-- Run this only if you want to enhance your current table

USE login;

-- Add role column if it doesn't exist
ALTER TABLE login 
ADD COLUMN IF NOT EXISTS role ENUM('user', 'admin') DEFAULT 'user' AFTER confirmcode;

-- Add timestamps if they don't exist
ALTER TABLE login 
ADD COLUMN IF NOT EXISTS created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP AFTER role;

ALTER TABLE login 
ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at;

-- Add is_active column for account status
ALTER TABLE login 
ADD COLUMN IF NOT EXISTS is_active BOOLEAN DEFAULT 1 AFTER updated_at;

-- Create an admin user (password: admin123)
INSERT IGNORE INTO login (name, email, username, password, role, is_active) 
VALUES ('Admin User', 'admin@chordify.com', 'admin', MD5('admin123'), 'admin', 1);

-- Show updated table structure
DESCRIBE login;
