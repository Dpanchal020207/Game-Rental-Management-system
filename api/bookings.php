<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$conn = getDbConnection();
$user = requireAuth($conn);
$body = getJsonBody();
$action = (string)($_GET['action'] ?? $body['action'] ?? 'list');

function fetchBookingItems(mysqli $conn, int $bookingDbId): array {
    $sql = "SELECT bi.id, bi.price_per_day, h.id AS hardware_unit_id, h.serial_number,
                   g.id AS gadget_id, g.title, g.image, c.name AS category_name
            FROM booking_items bi
            INNER JOIN hardware_units h ON h.id = bi.hardware_unit_id
            INNER JOIN gadgets g ON g.id = h.gadget_id
            LEFT JOIN categories c ON c.id = g.category_id
            WHERE bi.booking_id = ?
            ORDER BY bi.id ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $bookingDbId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $items = [];
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $items[] = [
                'id' => (int)$row['id'],
                'gadget_id' => (int)$row['gadget_id'],
                'hardware_unit_id' => (int)$row['hardware_unit_id'],
                'title' => (string)$row['title'],
                'category_name' => (string)($row['category_name'] ?? ''),
                'serial_number' => (string)$row['serial_number'],
                'price_per_day' => (float)$row['price_per_day'],
                'image_url' => buildUploadUrl($row['image'] ?? null),
            ];
        }
    }
    mysqli_stmt_close($stmt);
    return $items;
}

function trySendOrderEmail(int $bookingDbId, mysqli $conn, ?string $statusUpdate = null): array {
    $helper = dirname(__DIR__) . '/order_email_helper.php';
    if (!file_exists($helper)) {
        return ['success' => false, 'message' => 'Email helper unavailable'];
    }
    try {
        ob_start();
        require_once $helper;
        if ($statusUpdate !== null && function_exists('sendOrderStatusUpdateEmail')) {
            $res = sendOrderStatusUpdateEmail($bookingDbId, $statusUpdate, $conn);
            ob_end_clean();
            return is_array($res) ? $res : ['success' => (bool)$res];
        }
        if (function_exists('sendOrderConfirmationEmail')) {
            $res = sendOrderConfirmationEmail($bookingDbId, $conn);
            ob_end_clean();
            return is_array($res) ? $res : ['success' => (bool)$res];
        }
        ob_end_clean();
    } catch (Throwable $e) {
        if (ob_get_level() > 0) ob_end_clean();
        return ['success' => false, 'message' => $e->getMessage()];
    }
    return ['success' => false];
}

switch ($action) {
    case 'list':
        $uid = (int)$user['id'];
        $stmt = mysqli_prepare($conn, 'SELECT * FROM bookings WHERE user_id = ? ORDER BY created_at DESC');
        mysqli_stmt_bind_param($stmt, 'i', $uid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $bookings = [];
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $dbId = (int)$row['id'];
                $bookings[] = [
                    'id' => $dbId,
                    'booking_id' => (string)$row['booking_id'],
                    'delivery_date' => (string)$row['delivery_date'],
                    'return_date' => (string)$row['return_date'],
                    'total_days' => (int)$row['total_days'],
                    'total_amount' => (float)$row['total_amount'],
                    'delivery_address' => (string)$row['delivery_address'],
                    'city' => (string)$row['city'],
                    'status' => (string)$row['status'],
                    'payment_method' => (string)($row['payment_method'] ?? 'razorpay'),
                    'payment_id' => $row['payment_id'] ?? null,
                    'created_at' => (string)$row['created_at'],
                    'items' => fetchBookingItems($conn, $dbId),
                ];
            }
        }
        mysqli_stmt_close($stmt);

        jsonResponse(['success' => true, 'bookings' => $bookings]);
        break;

    case 'detail':
        $id = (int)($_GET['id'] ?? $body['id'] ?? 0);
        if ($id <= 0) {
            jsonError('Valid booking ID is required.', 422);
        }
        $uid = (int)$user['id'];
        $isAdmin = $user['role'] === 'admin';
        $sql = $isAdmin
            ? 'SELECT * FROM bookings WHERE id = ? LIMIT 1'
            : 'SELECT * FROM bookings WHERE id = ? AND user_id = ? LIMIT 1';
        $stmt = mysqli_prepare($conn, $sql);
        if ($isAdmin) {
            mysqli_stmt_bind_param($stmt, 'i', $id);
        } else {
            mysqli_stmt_bind_param($stmt, 'ii', $id, $uid);
        }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);

        if (!$row) {
            jsonError('Booking not found.', 404);
        }

        jsonResponse([
            'success' => true,
            'booking' => [
                'id' => (int)$row['id'],
                'booking_id' => (string)$row['booking_id'],
                'delivery_date' => (string)$row['delivery_date'],
                'return_date' => (string)$row['return_date'],
                'total_days' => (int)$row['total_days'],
                'total_amount' => (float)$row['total_amount'],
                'delivery_address' => (string)$row['delivery_address'],
                'city' => (string)$row['city'],
                'status' => (string)$row['status'],
                'payment_method' => (string)($row['payment_method'] ?? 'razorpay'),
                'payment_id' => $row['payment_id'] ?? null,
                'created_at' => (string)$row['created_at'],
                'items' => fetchBookingItems($conn, (int)$row['id']),
            ],
        ]);
        break;

    case 'create':
        if ($user['role'] === 'admin') {
            jsonError('Please use a customer account to place rental bookings.', 403);
        }

        $items = getRequestParam($body, 'items', []);
        if (!is_array($items) || count($items) === 0) {
            jsonError('Your cart is empty.', 422);
        }

        $city = trim((string)getRequestParam($body, 'city', ''));
        $houseNo = trim((string)getRequestParam($body, 'house_no', ''));
        $streetAddress = trim((string)getRequestParam($body, 'street_address', ''));
        $landmark = trim((string)getRequestParam($body, 'landmark', ''));
        $state = trim((string)getRequestParam($body, 'state', ''));
        $pincode = trim((string)getRequestParam($body, 'pincode', ''));
        $deliveryPhone = trim((string)getRequestParam($body, 'delivery_phone', ''));
        $deliveryNotes = trim((string)getRequestParam($body, 'delivery_notes', ''));
        $rawAddress = trim((string)getRequestParam($body, 'delivery_address', ''));

        if ($houseNo !== '' || $streetAddress !== '') {
            $parts = [];
            if ($houseNo !== '') $parts[] = $houseNo;
            if ($streetAddress !== '') $parts[] = $streetAddress;
            if ($landmark !== '') $parts[] = 'Landmark: ' . $landmark;
            $statePin = trim($state . ($pincode !== '' ? ' - ' . $pincode : ''));
            if ($statePin !== '') $parts[] = $statePin;
            if ($deliveryPhone !== '') $parts[] = 'Phone: ' . $deliveryPhone;
            if ($deliveryNotes !== '') $parts[] = 'Note: ' . $deliveryNotes;
            $deliveryAddress = implode(', ', $parts);
        } else {
            $deliveryAddress = $rawAddress;
        }

        if ($deliveryAddress === '' || $city === '') {
            jsonError('Delivery address and city are required.', 422);
        }

        $today = date('Y-m-d');
        $firstDelivery = trim((string)($items[0]['delivery_date'] ?? ''));
        $firstReturn = trim((string)($items[0]['return_date'] ?? ''));
        if ($firstDelivery === '' || $firstReturn === '') {
            jsonError('Delivery and return dates are required for every item.', 422);
        }
        if ($firstDelivery < $today) {
            jsonError('Delivery date cannot be in the past.', 422);
        }
        if ($firstDelivery >= $firstReturn) {
            jsonError('Return date must be strictly after delivery date.', 422);
        }

        $d1 = new DateTime($firstDelivery);
        $d2 = new DateTime($firstReturn);
        $totalDays = max(1, (int)$d2->diff($d1)->days);

        $paymentMethod = trim((string)getRequestParam($body, 'payment_method', 'razorpay'));
        if (!in_array($paymentMethod, ['razorpay', 'upi'], true)) {
            $paymentMethod = 'razorpay';
        }
        $paymentId = trim((string)getRequestParam($body, 'payment_id', ''));
        if ($paymentId === '') {
            $paymentId = 'pay_' . strtoupper(substr(uniqid(), 5));
        }

        $bookingCode = 'BKG-' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));
        $bookingStatus = ($paymentMethod === 'razorpay' && $paymentId !== '') ? 'Confirmed' : 'Pending';
        $uid = (int)$user['id'];

        mysqli_begin_transaction($conn);
        try {
            $computedTotal = 0.0;
            $allocated = [];

            foreach ($items as $item) {
                $gadgetId = (int)($item['gadget_id'] ?? 0);
                $iDel = trim((string)($item['delivery_date'] ?? $firstDelivery));
                $iRet = trim((string)($item['return_date'] ?? $firstReturn));

                if ($gadgetId <= 0 || $iDel < $today || $iDel >= $iRet) {
                    throw new RuntimeException('Invalid item or rental date range in cart.');
                }

                $itemDays = max(1, (int)(new DateTime($iRet))->diff(new DateTime($iDel))->days);

                // Fetch authoritative price from database
                $gStmt = mysqli_prepare($conn, 'SELECT id, title, daily_price FROM gadgets WHERE id = ? LIMIT 1');
                mysqli_stmt_bind_param($gStmt, 'i', $gadgetId);
                mysqli_stmt_execute($gStmt);
                $gRes = mysqli_stmt_get_result($gStmt);
                $gadget = $gRes ? mysqli_fetch_assoc($gRes) : null;
                mysqli_stmt_close($gStmt);

                if (!$gadget) {
                    throw new RuntimeException('One of the gadgets in your cart is no longer available.');
                }

                // Allocate an available unit using row lock
                $uStmt = mysqli_prepare($conn, "SELECT id FROM hardware_units WHERE gadget_id = ? AND status = 'Available' LIMIT 1 FOR UPDATE");
                mysqli_stmt_bind_param($uStmt, 'i', $gadgetId);
                mysqli_stmt_execute($uStmt);
                $uRes = mysqli_stmt_get_result($uStmt);
                $unit = $uRes ? mysqli_fetch_assoc($uRes) : null;
                mysqli_stmt_close($uStmt);

                if (!$unit) {
                    throw new RuntimeException("'{$gadget['title']}' is currently out of stock.");
                }

                $unitId = (int)$unit['id'];
                $dailyPrice = (float)$gadget['daily_price'];
                $computedTotal += $dailyPrice * $itemDays;

                $updUnit = mysqli_prepare($conn, "UPDATE hardware_units SET status = 'Rented' WHERE id = ?");
                mysqli_stmt_bind_param($updUnit, 'i', $unitId);
                mysqli_stmt_execute($updUnit);
                mysqli_stmt_close($updUnit);

                $allocated[] = [
                    'unit_id' => $unitId,
                    'price_per_day' => $dailyPrice,
                ];
            }

            $insB = mysqli_prepare(
                $conn,
                'INSERT INTO bookings (booking_id, user_id, delivery_date, return_date, total_days, total_amount, delivery_address, city, status, payment_method, payment_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            mysqli_stmt_bind_param(
                $insB,
                'sissidsssss',
                $bookingCode,
                $uid,
                $firstDelivery,
                $firstReturn,
                $totalDays,
                $computedTotal,
                $deliveryAddress,
                $city,
                $bookingStatus,
                $paymentMethod,
                $paymentId
            );
            if (!mysqli_stmt_execute($insB)) {
                mysqli_stmt_close($insB);
                throw new RuntimeException('Failed to save booking.');
            }
            $bookingDbId = (int)mysqli_insert_id($conn);
            mysqli_stmt_close($insB);

            $insItem = mysqli_prepare($conn, 'INSERT INTO booking_items (booking_id, hardware_unit_id, price_per_day) VALUES (?, ?, ?)');
            foreach ($allocated as $row) {
                mysqli_stmt_bind_param($insItem, 'iid', $bookingDbId, $row['unit_id'], $row['price_per_day']);
                mysqli_stmt_execute($insItem);
            }
            mysqli_stmt_close($insItem);

            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            jsonError($e->getMessage(), 409);
        }

        $mailResult = trySendOrderEmail($bookingDbId, $conn);

        // Push notifications: confirm to customer & alert admins
        sendExpoPushToUsers(
            $conn,
            [$uid],
            "Booking Confirmed: $bookingCode",
            "Total ₹" . number_format($computedTotal, 0) . " • Delivery: $firstDelivery",
            ['screen' => 'Bookings', 'booking_id' => $bookingDbId]
        );
        sendExpoPushToAdmins(
            $conn,
            "New Rental Order: $bookingCode",
            "{$user['name']} booked for ₹" . number_format($computedTotal, 0) . " ($city)",
            ['screen' => 'AdminOrders', 'booking_id' => $bookingDbId]
        );

        jsonResponse([
            'success' => true,
            'message' => 'Booking placed successfully!',
            'booking' => [
                'id' => $bookingDbId,
                'booking_id' => $bookingCode,
                'delivery_date' => $firstDelivery,
                'return_date' => $firstReturn,
                'total_days' => $totalDays,
                'total_amount' => $computedTotal,
                'status' => $bookingStatus,
                'payment_method' => $paymentMethod,
                'payment_id' => $paymentId,
                'items' => fetchBookingItems($conn, $bookingDbId),
            ],
            'email_sent' => !empty($mailResult['success']),
        ], 201);
        break;

    case 'cancel':
        $bookingDbId = (int)getRequestParam($body, 'booking_id', 0);
        if ($bookingDbId <= 0) {
            jsonError('Valid booking ID is required.', 422);
        }
        $uid = (int)$user['id'];

        $stmt = mysqli_prepare($conn, 'SELECT status FROM bookings WHERE id = ? AND user_id = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 'ii', $bookingDbId, $uid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $booking = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);

        if (!$booking) {
            jsonError('Booking not found.', 404);
        }
        if (!in_array($booking['status'], ['Pending', 'Confirmed'], true)) {
            jsonError('Only Pending or Confirmed bookings can be cancelled.', 409);
        }

        mysqli_begin_transaction($conn);
        try {
            $updB = mysqli_prepare($conn, "UPDATE bookings SET status = 'Cancelled' WHERE id = ?");
            mysqli_stmt_bind_param($updB, 'i', $bookingDbId);
            mysqli_stmt_execute($updB);
            mysqli_stmt_close($updB);

            $itRes = mysqli_query($conn, "SELECT hardware_unit_id FROM booking_items WHERE booking_id = $bookingDbId");
            if ($itRes) {
                while ($it = mysqli_fetch_assoc($itRes)) {
                    $hid = (int)$it['hardware_unit_id'];
                    mysqli_query($conn, "UPDATE hardware_units SET status = 'Available' WHERE id = $hid");
                }
            }
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            jsonError('Failed to cancel booking.', 500);
        }

        trySendOrderEmail($bookingDbId, $conn, 'Cancelled');
        sendExpoPushToAdmins(
            $conn,
            'Order Cancelled',
            "{$user['name']} cancelled booking #$bookingDbId.",
            ['screen' => 'AdminOrders', 'booking_id' => $bookingDbId]
        );
        jsonResponse(['success' => true, 'message' => 'Booking cancelled and hardware units released.']);
        break;

    case 'resend_email':
        $bookingDbId = (int)getRequestParam($body, 'booking_id', 0);
        if ($bookingDbId <= 0) {
            jsonError('Valid booking ID is required.', 422);
        }
        $uid = (int)$user['id'];
        $stmt = mysqli_prepare($conn, 'SELECT id FROM bookings WHERE id = ? AND user_id = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 'ii', $bookingDbId, $uid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $exists = $res && mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if (!$exists) {
            jsonError('Booking not found.', 404);
        }

        $mailResult = trySendOrderEmail($bookingDbId, $conn);
        jsonResponse([
            'success' => !empty($mailResult['success']),
            'message' => !empty($mailResult['success'])
                ? 'Order confirmation receipt sent to your email.'
                : ($mailResult['message'] ?? 'Could not send email right now. Check SMTP configuration.'),
        ]);
        break;

    default:
        jsonError('Unknown bookings action.', 404);
}
