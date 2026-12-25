<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$conn = getDbConnection();
$user = requireAuth($conn);
$body = getJsonBody();
$action = (string)($_GET['action'] ?? $body['action'] ?? 'config');

// Prefer environment variables (Render/cloud), fallback to local razorpay_config.php (XAMPP)
$envKeyId = trim((string)(getenv('RAZORPAY_KEY_ID') ?: ''));
$envKeySecret = trim((string)(getenv('RAZORPAY_KEY_SECRET') ?: ''));

if ($envKeyId === '' || $envKeySecret === '') {
    $rzpFile = dirname(__DIR__) . '/razorpay_config.php';
    if (file_exists($rzpFile)) {
        require_once $rzpFile;
        if ($envKeyId === '' && defined('RAZORPAY_KEY_ID')) {
            $envKeyId = trim((string)RAZORPAY_KEY_ID);
        }
        if ($envKeySecret === '' && defined('RAZORPAY_KEY_SECRET')) {
            $envKeySecret = trim((string)RAZORPAY_KEY_SECRET);
        }
    }
}

$isPlaceholder = ($envKeyId === '' || $envKeySecret === '' || str_contains($envKeyId, 'YOUR_') || str_contains($envKeyId, 'sandbox'));
$isRealKey = !$isPlaceholder && (str_starts_with($envKeyId, 'rzp_live_') || str_starts_with($envKeyId, 'rzp_test_'));
$mode = $isRealKey ? (str_starts_with($envKeyId, 'rzp_live_') ? 'live' : 'test') : 'sandbox';
$keyId = $isRealKey ? $envKeyId : 'rzp_test_sandbox';

function createRazorpayServerOrder(float $amountRupees, string $receipt, string $keyId, string $keySecret): array {
    $amountPaise = (int)round($amountRupees * 100);
    if (!function_exists('curl_init')) {
        return ['success' => false, 'message' => 'cURL unavailable'];
    }
    $ch = curl_init('https://api.razorpay.com/v1/orders');
    curl_setopt_array($ch, [
        CURLOPT_USERPWD => $keyId . ':' . $keySecret,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode([
            'amount' => $amountPaise,
            'currency' => 'INR',
            'receipt' => $receipt,
        ]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
    ]);
    $resp = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($resp === false || $err !== '' || $code < 200 || $code >= 300) {
        return ['success' => false, 'message' => $err ?: "Razorpay HTTP $code"];
    }
    $decoded = json_decode($resp, true);
    if (!is_array($decoded) || empty($decoded['id'])) {
        return ['success' => false, 'message' => 'Invalid Razorpay order response'];
    }
    return ['success' => true, 'order_id' => (string)$decoded['id'], 'amount_paise' => $amountPaise];
}

switch ($action) {
    case 'config':
        jsonResponse([
            'success' => true,
            'is_live' => $mode === 'live',
            'checkout_enabled' => $isRealKey,
            'mode' => $mode,
            'key_id' => $keyId,
            'currency' => 'INR',
        ]);
        break;

    case 'create_order':
        $amount = (float)getRequestParam($body, 'amount', 0);
        if ($amount <= 0) {
            jsonError('Amount must be greater than zero.', 422);
        }
        $receipt = 'ORD-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));

        if ($isRealKey) {
            $orderRes = createRazorpayServerOrder($amount, $receipt, $envKeyId, $envKeySecret);
            if (!empty($orderRes['success'])) {
                jsonResponse([
                    'success' => true,
                    'mode' => $mode,
                    'checkout_enabled' => true,
                    'key_id' => $envKeyId,
                    'order_id' => $orderRes['order_id'],
                    'amount_paise' => $orderRes['amount_paise'],
                    'currency' => 'INR',
                    'receipt' => $receipt,
                    'prefill' => [
                        'name' => $user['name'],
                        'email' => $user['email'],
                        'contact' => $user['phone'],
                    ],
                ]);
            }
            jsonError($orderRes['message'] ?? 'Failed to create Razorpay order.', 502);
        }

        // Sandbox fallback when RAZORPAY_KEY_ID / SECRET are not set yet
        jsonResponse([
            'success' => true,
            'mode' => 'sandbox',
            'checkout_enabled' => false,
            'key_id' => $keyId,
            'order_id' => $receipt,
            'amount_paise' => (int)round($amount * 100),
            'currency' => 'INR',
            'receipt' => $receipt,
            'prefill' => [
                'name' => $user['name'],
                'email' => $user['email'],
                'contact' => $user['phone'],
            ],
        ]);
        break;

    case 'verify':
        $orderId = trim((string)getRequestParam($body, 'razorpay_order_id', ''));
        $paymentId = trim((string)getRequestParam($body, 'razorpay_payment_id', ''));
        $signature = trim((string)getRequestParam($body, 'razorpay_signature', ''));

        if ($orderId === '' || $paymentId === '' || $signature === '') {
            jsonError('Missing Razorpay payment verification parameters.', 422);
        }
        if (!$isRealKey) {
            jsonResponse(['success' => true, 'verified' => true, 'mode' => 'sandbox']);
        }
        $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $envKeySecret);
        if (!hash_equals($expected, $signature)) {
            jsonError('Razorpay payment signature verification failed.', 400);
        }
        jsonResponse([
            'success' => true,
            'verified' => true,
            'mode' => $mode,
            'payment_id' => $paymentId,
        ]);
        break;

    default:
        jsonError('Unknown razorpay action.', 404);
}
