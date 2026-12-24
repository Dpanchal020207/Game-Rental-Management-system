<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$conn = getDbConnection();
$baseUrl = getBaseUrl();

jsonResponse([
    'success' => true,
    'name' => 'ONYXPLAY Game Rental REST API',
    'version' => '1.0.0',
    'base_url' => $baseUrl . '/api',
    'endpoints' => [
        'auth' => [
            'POST /api/auth.php?action=login',
            'POST /api/auth.php?action=verify_otp',
            'POST /api/auth.php?action=resend_otp',
            'POST /api/auth.php?action=register',
            'POST /api/auth.php?action=forgot_password',
            'GET  /api/auth.php?action=me',
            'POST /api/auth.php?action=update_profile',
            'POST /api/auth.php?action=logout',
        ],
        'gadgets' => [
            'GET /api/gadgets.php?action=home',
            'GET /api/gadgets.php?action=categories',
            'GET /api/gadgets.php?action=list&category=&search=',
            'GET /api/gadgets.php?action=detail&id=',
        ],
        'bookings' => [
            'GET  /api/bookings.php?action=list',
            'GET  /api/bookings.php?action=detail&id=',
            'POST /api/bookings.php?action=create',
            'POST /api/bookings.php?action=cancel',
            'POST /api/bookings.php?action=resend_email',
        ],
        'razorpay' => [
            'GET  /api/razorpay.php?action=config',
            'POST /api/razorpay.php?action=create_order',
        ],
        'faq' => [
            'GET /api/faq.php',
        ],
        'admin' => [
            'GET  /api/admin.php?action=dashboard',
            'GET  /api/admin.php?action=orders&status=&search=',
            'POST /api/admin.php?action=update_order_status',
            'GET  /api/admin.php?action=gadgets',
            'POST /api/admin.php?action=add_gadget',
            'POST /api/admin.php?action=update_gadget',
            'POST /api/admin.php?action=delete_gadget',
            'GET  /api/admin.php?action=hardware&gadget_id=&status=',
            'POST /api/admin.php?action=add_hardware',
            'POST /api/admin.php?action=update_hardware_status',
            'POST /api/admin.php?action=delete_hardware',
            'GET  /api/admin.php?action=users&filter=&search=',
            'POST /api/admin.php?action=verify_user',
            'POST /api/admin.php?action=deactivate_user',
            'POST /api/admin.php?action=reactivate_user',
        ],
    ],
    'server_time' => date('c'),
    'db_connected' => (bool)$conn,
]);
