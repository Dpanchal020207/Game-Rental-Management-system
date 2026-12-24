<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$conn = getDbConnection();
$user = requireAuth($conn);
$body = getJsonBody();
$action = (string)($_GET['action'] ?? $body['action'] ?? 'config');

$rzpFile = dirname(__DIR__) . '/razorpay_config.php';
$hasConfig = false;
if (file_exists($rzpFile)) {
    require_once $rzpFile;
    $hasConfig = function_exists('isRazorpayLiveKeyConfigured');
}

$isLive = $hasConfig ? (bool)isRazorpayLiveKeyConfigured() : false;
$keyId = ($hasConfig && defined('RAZORPAY_KEY_ID')) ? (string)RAZORPAY_KEY_ID : 'rzp_test_sandbox';

switch ($action) {
    case 'config':
        jsonResponse([
            'success' => true,
            'is_live' => $isLive,
            'mode' => $isLive ? 'live' : 'sandbox',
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

        if ($isLive && function_exists('createRazorpayOrder')) {
            $result = createRazorpayOrder($amount, $receipt);
            if (!empty($result['success'])) {
                jsonResponse([
                    'success' => true,
                    'mode' => 'live',
                    'key_id' => $keyId,
                    'order_id' => $result['order_id'],
                    'amount_paise' => (int)round($amount * 100),
                    'currency' => 'INR',
                    'receipt' => $receipt,
                    'prefill' => [
                        'name' => $user['name'],
                        'email' => $user['email'],
                        'contact' => $user['phone'],
                    ],
                ]);
            }
        }

        // Sandbox fallback matching payment.php simulator
        jsonResponse([
            'success' => true,
            'mode' => 'sandbox',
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

    default:
        jsonError('Unknown razorpay action.', 404);
}
