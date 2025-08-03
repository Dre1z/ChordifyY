<?php
// Include database configuration
require_once '../../config/database.php';

// Set headers for JSON response
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

// Connect to database
$conn = connectDB();

try {
    // Get total users
    $userResult = $conn->query("SELECT COUNT(*) as total_users FROM login");
    $totalUsers = $userResult->fetch_assoc()['total_users'];

    // Get active users (users who logged in within last 30 days)
    $activeResult = $conn->query("SELECT COUNT(*) as active_users FROM login WHERE last_login >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
    $activeUsers = $activeResult->fetch_assoc()['active_users'];

    // Get total songs (placeholder for now)
    $totalSongs = 0;

    // Get total lessons (placeholder for now)
    $totalLessons = 0;

    // Get recent registrations
    $recentUsersResult = $conn->query("
        SELECT name, username, created_at 
        FROM login 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        ORDER BY created_at DESC 
        LIMIT 5
    ");

    $recentUsers = [];
    while ($row = $recentUsersResult->fetch_assoc()) {
        $recentUsers[] = $row;
    }

    // Prepare response
    $stats = [
        'total_users' => $totalUsers,
        'active_users' => $activeUsers,
        'total_songs' => $totalSongs,
        'total_lessons' => $totalLessons,
        'recent_users' => $recentUsers
    ];

    echo json_encode([
        'success' => true,
        'stats' => $stats
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error loading statistics: ' . $e->getMessage()
    ]);
}

closeDB($conn);
?>
