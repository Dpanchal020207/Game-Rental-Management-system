<?php
session_start();
date_default_timezone_set('Asia/Kolkata');

$host = 'localhost';
$dbname = 'gamerental';
$username = 'root';
$password = '';
$port = 3307;

$conn = mysqli_connect($host, $username, $password, $dbname, $port);

if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error() . ". Please ensure you have created a database named '$dbname' and imported schema.sql");
}

// Ensure soft-delete columns exist on users table (runs once per session)
if (empty($_SESSION['_users_soft_delete_ready'])) {
    $col_check = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'is_deleted'");
    if ($col_check && mysqli_num_rows($col_check) === 0) {
        @mysqli_query($conn, "ALTER TABLE users ADD COLUMN is_deleted TINYINT(1) NOT NULL DEFAULT 0 AFTER is_verified, ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL AFTER is_deleted");
    }
    $_SESSION['_users_soft_delete_ready'] = true;
}

if (!function_exists('isLoggedIn')) {
    function isLoggedIn() {
        return isset($_SESSION['user_id']);
    }
}

// Track user activity and block deactivated (soft-deleted) accounts
if (isLoggedIn()) {
    $uid = (int)$_SESSION['user_id'];
    $active_user_res = mysqli_query($conn, "SELECT is_deleted FROM users WHERE id = $uid LIMIT 1");
    $active_user_row = $active_user_res ? mysqli_fetch_assoc($active_user_res) : null;
    if (!$active_user_row || !empty($active_user_row['is_deleted'])) {
        session_unset();
        session_destroy();
        session_start();
    } else {
        mysqli_query($conn, "UPDATE users SET last_activity = CURRENT_TIMESTAMP WHERE id = $uid");
    }
}

if (!function_exists('isAdmin')) {
    function isAdmin() {
        return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
    }
}

if (!function_exists('redirect')) {
    function redirect($url) {
        header("Location: $url");
        exit();
    }
}
?>
