<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Kolkata');

// Always return clean JSON for API requests
header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit();
}

// Keep errors out of JSON output
error_reporting(E_ALL);
ini_set('display_errors', '0');

const API_TOKEN_TTL_DAYS = 30;
const API_OTP_EXPIRATION_SECONDS = 300;
const API_OTP_COOLDOWN_SECONDS = 30;

function jsonResponse(array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit();
}

function jsonError(string $message, int $status = 400, array $extra = []): void {
    jsonResponse(array_merge(['success' => false, 'message' => $message], $extra), $status);
}

function getJsonBody(): array {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }
    return $_POST;
}

function getRequestParam(array $body, string $key, mixed $default = null): mixed {
    if (array_key_exists($key, $body)) {
        return $body[$key];
    }
    if (array_key_exists($key, $_GET)) {
        return $_GET[$key];
    }
    return $default;
}

function getDbConnection(): mysqli {
    static $conn = null;
    if ($conn instanceof mysqli) {
        return $conn;
    }

    mysqli_report(MYSQLI_REPORT_OFF);

    // Optional hosting override file (create api/env.php on InfinityFree / Hostinger / cPanel)
    $envFile = __DIR__ . '/env.php';
    $env = file_exists($envFile) ? (require $envFile) : [];
    if (!is_array($env)) {
        $env = [];
    }

    $host = (string)($env['DB_HOST'] ?? getenv('DB_HOST') ?: 'localhost');
    $dbname = (string)($env['DB_NAME'] ?? getenv('DB_NAME') ?: 'gamerental');
    $username = (string)($env['DB_USER'] ?? getenv('DB_USER') ?: 'root');
    $password = (string)($env['DB_PASS'] ?? (getenv('DB_PASS') !== false ? getenv('DB_PASS') : ''));
    $preferredPort = (int)($env['DB_PORT'] ?? (getenv('DB_PORT') ?: 3307));
    $useSsl = filter_var($env['DB_SSL'] ?? getenv('DB_SSL') ?: 'false', FILTER_VALIDATE_BOOLEAN);

    if ($useSsl) {
        $conn = mysqli_init();
        if ($conn) {
            mysqli_ssl_set($conn, null, null, null, null, null);
            $connected = @mysqli_real_connect($conn, $host, $username, $password, $dbname, $preferredPort, null, MYSQLI_CLIENT_SSL);
            if (!$connected) {
                $conn = false;
            }
        }
    } else {
        $conn = @mysqli_connect($host, $username, $password, $dbname, $preferredPort);
        if (!$conn && $preferredPort === 3307) {
            $conn = @mysqli_connect($host, $username, $password, $dbname, 3306);
        }
    }

    if (!$conn) {
        jsonError('Database connection failed. Ensure MySQL is running and gamerental schema is imported.', 500);
    }

    mysqli_set_charset($conn, 'utf8mb4');
    // Disable ONLY_FULL_GROUP_BY so standard MariaDB queries also run cleanly on TiDB / MySQL 8+
    @mysqli_query($conn, "SET SESSION sql_mode = (SELECT REPLACE(@@sql_mode, 'ONLY_FULL_GROUP_BY', ''))");
    ensureApiSchema($conn);
    return $conn;
}

function ensureApiSchema(mysqli $conn): void {
    // Run DDL/SHOW checks only once per container lifecycle instead of every request
    $markerFile = sys_get_temp_dir() . '/onyxplay_api_schema_v2.ok';
    if (file_exists($markerFile)) {
        return;
    }

    // Token table for stateless Bearer authentication
    @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `api_tokens` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `user_id` int(11) NOT NULL,
        `token_hash` char(64) NOT NULL,
        `device_name` varchar(120) DEFAULT 'mobile-app',
        `expires_at` datetime NOT NULL,
        `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `last_used_at` timestamp NULL DEFAULT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_token_hash` (`token_hash`),
        KEY `idx_user_id` (`user_id`),
        CONSTRAINT `fk_api_tokens_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Push notification device tokens (Expo Push Service)
    @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `push_tokens` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `user_id` int(11) NOT NULL,
        `expo_push_token` varchar(191) NOT NULL,
        `platform` varchar(20) DEFAULT 'android',
        `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_expo_push_token` (`expo_push_token`),
        KEY `idx_push_user_id` (`user_id`),
        CONSTRAINT `fk_push_tokens_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Ensure optional columns used by the existing web app exist
    $checkSoftDelete = @mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'is_deleted'");
    if ($checkSoftDelete && mysqli_num_rows($checkSoftDelete) === 0) {
        @mysqli_query($conn, "ALTER TABLE users ADD COLUMN is_deleted TINYINT(1) NOT NULL DEFAULT 0 AFTER is_verified, ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL AFTER is_deleted");
    }

    $checkPayMethod = @mysqli_query($conn, "SHOW COLUMNS FROM bookings LIKE 'payment_method'");
    if ($checkPayMethod && mysqli_num_rows($checkPayMethod) === 0) {
        @mysqli_query($conn, "ALTER TABLE bookings ADD COLUMN payment_method VARCHAR(32) NOT NULL DEFAULT 'razorpay' AFTER status");
    }

    $checkPayId = @mysqli_query($conn, "SHOW COLUMNS FROM bookings LIKE 'payment_id'");
    if ($checkPayId && mysqli_num_rows($checkPayId) === 0) {
        @mysqli_query($conn, "ALTER TABLE bookings ADD COLUMN payment_id VARCHAR(120) DEFAULT NULL AFTER payment_method");
    }

    @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `deleted_users` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `original_user_id` int(11) NOT NULL,
        `name` varchar(100) NOT NULL,
        `email` varchar(100) NOT NULL,
        `phone` varchar(20) NOT NULL,
        `is_verified` tinyint(1) DEFAULT 0,
        `total_bookings` int(11) NOT NULL DEFAULT 0,
        `action_type` enum('deactivated','deleted') NOT NULL DEFAULT 'deactivated',
        `last_activity` timestamp NULL DEFAULT NULL,
        `archived_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_original_user_id` (`original_user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    @file_put_contents($markerFile, (string)time());
}

function getBaseUrl(): string {
    $forwardedProto = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    $cfVisitor = (string)($_SERVER['HTTP_CF_VISITOR'] ?? '');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || $forwardedProto === 'https'
        || stripos($cfVisitor, '"https"') !== false;
    $scheme = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/gamerental/api/index.php');
    $basePath = preg_replace('#/api/.*$#', '', $scriptName);
    return $scheme . '://' . $host . rtrim((string)$basePath, '/');
}

function buildUploadUrl(?string $filename): ?string {
    $filename = trim((string)$filename);
    if ($filename === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $filename)) {
        return $filename;
    }
    $path = dirname(__DIR__) . '/uploads/' . $filename;
    $ver = file_exists($path) ? (string)@filemtime($path) : '1';
    return getBaseUrl() . '/uploads/' . rawurlencode($filename) . '?v=' . $ver;
}

function getBearerToken(): ?string {
    $headers = [];
    if (function_exists('getallheaders')) {
        $rawHeaders = getallheaders();
        if (is_array($rawHeaders)) {
            foreach ($rawHeaders as $k => $v) {
                $headers[strtolower($k)] = $v;
            }
        }
    }
    $auth = $headers['authorization']
        ?? $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? '';
    if (preg_match('/^\s*Bearer\s+(.+)\s*$/i', $auth, $matches)) {
        return trim($matches[1]);
    }
    return null;
}

function issueApiToken(mysqli $conn, int $userId, string $deviceName = 'mobile-app'): string {
    $rawToken = bin2hex(random_bytes(32));
    $hash = hash('sha256', $rawToken);
    $expiresAt = date('Y-m-d H:i:s', time() + (API_TOKEN_TTL_DAYS * 86400));
    $device = mb_substr(trim($deviceName) ?: 'mobile-app', 0, 120);

    $stmt = mysqli_prepare($conn, 'INSERT INTO api_tokens (user_id, token_hash, device_name, expires_at) VALUES (?, ?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'isss', $userId, $hash, $device, $expiresAt);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $rawToken;
}

function revokeApiToken(mysqli $conn, ?string $rawToken): void {
    if (!$rawToken) {
        return;
    }
    $hash = hash('sha256', $rawToken);
    $stmt = mysqli_prepare($conn, 'DELETE FROM api_tokens WHERE token_hash = ?');
    mysqli_stmt_bind_param($stmt, 's', $hash);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

function getAuthenticatedUser(mysqli $conn): ?array {
    $rawToken = getBearerToken();
    if (!$rawToken) {
        return null;
    }
    $hash = hash('sha256', $rawToken);

    $sql = "SELECT u.id, u.role, u.name, u.email, u.phone, u.is_verified, u.is_deleted, u.last_activity, t.id AS token_id
            FROM api_tokens t
            INNER JOIN users u ON u.id = t.user_id
            WHERE t.token_hash = ? AND t.expires_at > NOW()
            LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $hash);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $user = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);

    if (!$user || !empty($user['is_deleted'])) {
        return null;
    }

    $uid = (int)$user['id'];
    $tid = (int)$user['token_id'];
    // Throttle activity updates (write at most once per minute per user) for lower latency
    $lastActTs = !empty($user['last_activity']) ? strtotime((string)$user['last_activity']) : 0;
    if ((time() - $lastActTs) > 60) {
        @mysqli_query($conn, "UPDATE api_tokens SET last_used_at = CURRENT_TIMESTAMP WHERE id = $tid");
        @mysqli_query($conn, "UPDATE users SET last_activity = CURRENT_TIMESTAMP WHERE id = $uid");
    }

    return [
        'id' => $uid,
        'role' => $user['role'],
        'name' => $user['name'],
        'email' => $user['email'],
        'phone' => $user['phone'],
        'is_verified' => (int)$user['is_verified'] === 1,
        'last_activity' => $user['last_activity'],
    ];
}

function requireAuth(mysqli $conn): array {
    $user = getAuthenticatedUser($conn);
    if (!$user) {
        jsonError('Authentication required. Please log in again.', 401);
    }
    return $user;
}

function requireAdmin(mysqli $conn): array {
    $user = requireAuth($conn);
    if ($user['role'] !== 'admin') {
        jsonError('Admin access required.', 403);
    }
    return $user;
}

function verifyPasswordCompatible(string $input, string $stored): bool {
    if ($stored === '') {
        return false;
    }
    $info = password_get_info($stored);
    if (!empty($info['algo'])) {
        return password_verify($input, $stored);
    }
    return hash_equals($stored, $input);
}

function isValidEmailDomain(string $email): bool {
    $regex = '/^[a-zA-Z0-9._%+-]+@(gmail\.com|yahoo\.com|ymail\.com|hotmail\.com|outlook\.com|icloud\.com|aol\.com|protonmail\.com|zoho\.com|utu\.ac\.in|([a-zA-Z0-9.-]+\.)?utu\.ac\.in)$/i';
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false && preg_match($regex, $email) === 1;
}

function getCategoryMetaMap(): array {
    return [
        'game' => ['icon' => 'game-controller-outline', 'label' => 'Games'],
        'console' => ['icon' => 'hardware-chip-outline', 'label' => 'Consoles'],
        'accessories' => ['icon' => 'headset-outline', 'label' => 'Accessories'],
        'digital account' => ['icon' => 'key-outline', 'label' => 'Digital Accounts'],
        'subscription' => ['icon' => 'flash-outline', 'label' => 'Subscriptions'],
        'VR Headsets' => ['icon' => 'glasses-outline', 'label' => 'VR Headsets'],
        'Controllers' => ['icon' => 'game-controller', 'label' => 'Controllers'],
        'Racing Wheels' => ['icon' => 'speedometer-outline', 'label' => 'Racing Wheels'],
    ];
}

function sendExpoPushToUsers(mysqli $conn, array $userIds, string $title, string $body, array $data = []): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), fn($v) => $v > 0)));
    if (empty($ids)) {
        return ['sent' => 0, 'ok' => true];
    }
    $inList = implode(',', $ids);
    $res = @mysqli_query($conn, "SELECT DISTINCT expo_push_token FROM push_tokens WHERE user_id IN ($inList)");
    $tokens = [];
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $t = trim((string)($row['expo_push_token'] ?? ''));
            if ($t !== '' && str_starts_with($t, 'ExponentPushToken[')) {
                $tokens[] = $t;
            }
        }
    }
    if (empty($tokens)) {
        return ['sent' => 0, 'ok' => true];
    }

    $messages = [];
    foreach ($tokens as $tok) {
        $messages[] = [
            'to' => $tok,
            'sound' => 'default',
            'title' => $title,
            'body' => $body,
            'data' => $data,
            'channelId' => 'onyxplay-orders',
        ];
    }

    $payload = json_encode($messages);
    $ok = false;
    if (function_exists('curl_init')) {
        $ch = curl_init('https://exp.host/--/api/v2/push/send');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'Accept-Encoding: gzip, deflate',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $ok = ($resp !== false && $code >= 200 && $code < 300);
    }
    return ['sent' => count($messages), 'ok' => $ok];
}

function sendExpoPushToAdmins(mysqli $conn, string $title, string $body, array $data = []): array {
    $res = @mysqli_query($conn, "SELECT id FROM users WHERE role = 'admin' AND is_deleted = 0");
    $adminIds = [];
    if ($res) {
        while ($r = mysqli_fetch_assoc($res)) {
            $adminIds[] = (int)$r['id'];
        }
    }
    return sendExpoPushToUsers($conn, $adminIds, $title, $body, $data);
}
