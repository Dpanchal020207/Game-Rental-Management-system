<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Kolkata');

$host = getenv('DB_HOST') ?: 'localhost';
$dbname = getenv('DB_NAME') ?: 'gamerental';
$username = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : '';
$port = getenv('DB_PORT') ? (int)getenv('DB_PORT') : 3307;
$useSsl = filter_var(getenv('DB_SSL') ?: 'false', FILTER_VALIDATE_BOOLEAN);

if ($useSsl) {
    $conn = mysqli_init();
    if ($conn) {
        mysqli_ssl_set($conn, null, null, null, null, null);
        $ok = @mysqli_real_connect($conn, $host, $username, $password, $dbname, $port, null, MYSQLI_CLIENT_SSL);
        if (!$ok) {
            $conn = false;
        }
    }
} else {
    $conn = @mysqli_connect($host, $username, $password, $dbname, $port);
}

if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error() . ". Please ensure you have created a database named '$dbname' and imported schema.sql");
}

mysqli_set_charset($conn, 'utf8mb4');
// Match MariaDB/XAMPP compatibility on TiDB Cloud / MySQL 8+
@mysqli_query($conn, "SET SESSION sql_mode = (SELECT REPLACE(@@sql_mode, 'ONLY_FULL_GROUP_BY', ''))");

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
