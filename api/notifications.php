<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$conn = getDbConnection();
$user = requireAuth($conn);
$body = getJsonBody();
$action = (string)($_GET['action'] ?? $body['action'] ?? 'register');

switch ($action) {
    case 'register':
        $token = trim((string)getRequestParam($body, 'token', ''));
        $platform = mb_substr(trim((string)getRequestParam($body, 'platform', 'android')), 0, 20);
        if ($token === '' || !str_starts_with($token, 'ExponentPushToken[')) {
            jsonError('Invalid Expo push token.', 422);
        }
        $uid = (int)$user['id'];
        $stmt = mysqli_prepare(
            $conn,
            'INSERT INTO push_tokens (user_id, expo_push_token, platform) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), platform = VALUES(platform), updated_at = CURRENT_TIMESTAMP'
        );
        mysqli_stmt_bind_param($stmt, 'iss', $uid, $token, $platform);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        jsonResponse(['success' => true, 'message' => 'Push notifications enabled!']);
        break;

    case 'unregister':
        $token = trim((string)getRequestParam($body, 'token', ''));
        $uid = (int)$user['id'];
        if ($token !== '') {
            $stmt = mysqli_prepare($conn, 'DELETE FROM push_tokens WHERE user_id = ? AND expo_push_token = ?');
            mysqli_stmt_bind_param($stmt, 'is', $uid, $token);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        jsonResponse(['success' => true, 'message' => 'Push token removed.']);
        break;

    case 'test':
        $res = sendExpoPushToUsers(
            $conn,
            [(int)$user['id']],
            'ONYXPLAY Alerts Active!',
            'You will receive live booking & dispatch updates right here.',
            ['screen' => 'Bookings']
        );
        jsonResponse([
            'success' => $res['sent'] > 0 && $res['ok'],
            'sent' => $res['sent'],
            'message' => $res['sent'] > 0
                ? 'Test notification sent! Check your phone notification shade.'
                : 'No registered push token found for this device yet. Restart the app on a physical phone and allow notifications.',
        ]);
        break;

    default:
        jsonError('Unknown notifications action.', 404);
}
