<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$conn = getDbConnection();
$admin = requireAdmin($conn);
$body = getJsonBody();
$action = (string)($_GET['action'] ?? $body['action'] ?? 'dashboard');

function adminTrySendStatusEmail(int $bookingDbId, string $status, mysqli $conn): bool {
    $helper = dirname(__DIR__) . '/order_email_helper.php';
    if (!file_exists($helper)) {
        return false;
    }
    try {
        ob_start();
        require_once $helper;
        if (function_exists('sendOrderStatusUpdateEmail')) {
            $res = sendOrderStatusUpdateEmail($bookingDbId, $status, $conn);
            ob_end_clean();
            return is_array($res) ? !empty($res['success']) : (bool)$res;
        }
        ob_end_clean();
    } catch (Throwable $e) {
        if (ob_get_level() > 0) ob_end_clean();
        return false;
    }
    return false;
}

function handleSingleImageUpload(string $fieldName): ?string {
    if (empty($_FILES[$fieldName]) || ($_FILES[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    $allowed = ['jpg', 'jpeg', 'png', 'webp', 'avif', 'gif'];
    $origName = basename((string)$_FILES[$fieldName]['name']);
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true)) {
        jsonError('Invalid image format. Allowed: jpg, jpeg, png, webp, avif, gif.', 422);
    }
    $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '', $origName);
    $filename = time() . '_' . ($safeName ?: ('upload.' . $ext));
    $destDir = dirname(__DIR__) . '/uploads';
    if (!is_dir($destDir)) {
        @mkdir($destDir, 0775, true);
    }
    if (!move_uploaded_file($_FILES[$fieldName]['tmp_name'], $destDir . '/' . $filename)) {
        jsonError('Failed to save uploaded image.', 500);
    }
    return $filename;
}

function fetchAdminBookingItems(mysqli $conn, int $bookingDbId): array {
    $sql = "SELECT bi.id, bi.price_per_day, h.serial_number, g.title, g.image
            FROM booking_items bi
            INNER JOIN hardware_units h ON h.id = bi.hardware_unit_id
            INNER JOIN gadgets g ON g.id = h.gadget_id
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
                'title' => (string)$row['title'],
                'serial_number' => (string)$row['serial_number'],
                'price_per_day' => (float)$row['price_per_day'],
                'image_url' => buildUploadUrl($row['image'] ?? null),
            ];
        }
    }
    mysqli_stmt_close($stmt);
    return $items;
}

switch ($action) {
    case 'dashboard':
        $statusSql = "SELECT
            SUM(CASE WHEN status IN ('Delivered', 'Returned') THEN total_amount ELSE 0 END) AS realized_revenue,
            COUNT(CASE WHEN status IN ('Delivered', 'Returned') THEN 1 END) AS realized_count,
            SUM(CASE WHEN status IN ('Confirmed', 'Dispatched') THEN total_amount ELSE 0 END) AS inprogress_revenue,
            COUNT(CASE WHEN status IN ('Confirmed', 'Dispatched') THEN 1 END) AS inprogress_count,
            SUM(CASE WHEN status = 'Pending' THEN total_amount ELSE 0 END) AS pending_revenue,
            COUNT(CASE WHEN status = 'Pending' THEN 1 END) AS pending_count,
            SUM(CASE WHEN status = 'Cancelled' THEN total_amount ELSE 0 END) AS cancelled_revenue,
            COUNT(CASE WHEN status = 'Cancelled' THEN 1 END) AS cancelled_count,
            SUM(CASE WHEN status != 'Cancelled' THEN total_amount ELSE 0 END) AS total_net_revenue,
            COUNT(CASE WHEN status != 'Cancelled' THEN 1 END) AS total_valid_orders,
            SUM(total_amount) AS gross_volume,
            COUNT(*) AS total_all_orders,
            COUNT(CASE WHEN status = 'Confirmed' THEN 1 END) AS confirmed_count,
            COUNT(CASE WHEN status = 'Dispatched' THEN 1 END) AS dispatched_count,
            COUNT(CASE WHEN status = 'Delivered' THEN 1 END) AS delivered_count,
            COUNT(CASE WHEN status = 'Returned' THEN 1 END) AS returned_count
        FROM bookings";
        $sb = mysqli_fetch_assoc(mysqli_query($conn, $statusSql)) ?: [];

        $timeSql = "SELECT
            SUM(CASE WHEN DATE(created_at) = CURDATE() AND status != 'Cancelled' THEN total_amount ELSE 0 END) AS today_revenue,
            COUNT(CASE WHEN DATE(created_at) = CURDATE() AND status != 'Cancelled' THEN 1 END) AS today_orders,
            SUM(CASE WHEN YEARWEEK(created_at, 1) = YEARWEEK(CURDATE(), 1) AND status != 'Cancelled' THEN total_amount ELSE 0 END) AS week_revenue,
            COUNT(CASE WHEN YEARWEEK(created_at, 1) = YEARWEEK(CURDATE(), 1) AND status != 'Cancelled' THEN 1 END) AS week_orders,
            SUM(CASE WHEN YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE()) AND status != 'Cancelled' THEN total_amount ELSE 0 END) AS month_revenue,
            COUNT(CASE WHEN YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE()) AND status != 'Cancelled' THEN 1 END) AS month_orders
        FROM bookings";
        $tb = mysqli_fetch_assoc(mysqli_query($conn, $timeSql)) ?: [];

        $inv = mysqli_fetch_assoc(mysqli_query($conn, "SELECT
            COUNT(*) AS total_units,
            SUM(CASE WHEN status = 'Available' THEN 1 ELSE 0 END) AS available_units,
            SUM(CASE WHEN status = 'Rented' THEN 1 ELSE 0 END) AS rented_units,
            SUM(CASE WHEN status = 'Under Maintenance' THEN 1 ELSE 0 END) AS maintenance_units
        FROM hardware_units")) ?: [];

        $usr = mysqli_fetch_assoc(mysqli_query($conn, "SELECT
            COUNT(*) AS total_customers,
            SUM(CASE WHEN is_verified = 1 THEN 1 ELSE 0 END) AS verified_customers
        FROM users WHERE role = 'customer' AND is_deleted = 0")) ?: [];

        $gRow = mysqli_fetch_assoc(mysqli_query($conn, 'SELECT COUNT(*) AS cnt FROM gadgets')) ?: [];

        $totalUnits = (int)($inv['total_units'] ?? 0);
        $rentedUnits = (int)($inv['rented_units'] ?? 0);
        $netRev = (float)($sb['total_net_revenue'] ?? 0);
        $validOrders = (int)($sb['total_valid_orders'] ?? 0);

        $recentRes = mysqli_query(
            $conn,
            "SELECT b.*, u.name AS customer_name, u.email AS customer_email
             FROM bookings b
             INNER JOIN users u ON u.id = b.user_id
             ORDER BY b.created_at DESC
             LIMIT 6"
        );
        $recent = [];
        if ($recentRes) {
            while ($r = mysqli_fetch_assoc($recentRes)) {
                $recent[] = [
                    'id' => (int)$r['id'],
                    'booking_id' => (string)$r['booking_id'],
                    'customer_name' => (string)$r['customer_name'],
                    'customer_email' => (string)$r['customer_email'],
                    'total_amount' => (float)$r['total_amount'],
                    'status' => (string)$r['status'],
                    'delivery_date' => (string)$r['delivery_date'],
                    'return_date' => (string)$r['return_date'],
                    'created_at' => (string)$r['created_at'],
                ];
            }
        }

        jsonResponse([
            'success' => true,
            'metrics' => [
                'net_revenue' => $netRev,
                'gross_volume' => (float)($sb['gross_volume'] ?? 0),
                'realized_revenue' => (float)($sb['realized_revenue'] ?? 0),
                'inprogress_revenue' => (float)($sb['inprogress_revenue'] ?? 0),
                'pending_revenue' => (float)($sb['pending_revenue'] ?? 0),
                'cancelled_revenue' => (float)($sb['cancelled_revenue'] ?? 0),
                'avg_order_value' => $validOrders > 0 ? round($netRev / $validOrders, 2) : 0.0,
                'today_revenue' => (float)($tb['today_revenue'] ?? 0),
                'today_orders' => (int)($tb['today_orders'] ?? 0),
                'week_revenue' => (float)($tb['week_revenue'] ?? 0),
                'week_orders' => (int)($tb['week_orders'] ?? 0),
                'month_revenue' => (float)($tb['month_revenue'] ?? 0),
                'month_orders' => (int)($tb['month_orders'] ?? 0),
                'total_orders' => (int)($sb['total_all_orders'] ?? 0),
                'total_gadgets' => (int)($gRow['cnt'] ?? 0),
                'total_units' => $totalUnits,
                'available_units' => (int)($inv['available_units'] ?? 0),
                'rented_units' => $rentedUnits,
                'maintenance_units' => (int)($inv['maintenance_units'] ?? 0),
                'utilization_pct' => $totalUnits > 0 ? round(($rentedUnits / $totalUnits) * 100, 1) : 0.0,
                'total_customers' => (int)($usr['total_customers'] ?? 0),
                'verified_customers' => (int)($usr['verified_customers'] ?? 0),
            ],
            'status_counts' => [
                'All' => (int)($sb['total_all_orders'] ?? 0),
                'Pending' => (int)($sb['pending_count'] ?? 0),
                'Confirmed' => (int)($sb['confirmed_count'] ?? 0),
                'Dispatched' => (int)($sb['dispatched_count'] ?? 0),
                'Delivered' => (int)($sb['delivered_count'] ?? 0),
                'Returned' => (int)($sb['returned_count'] ?? 0),
                'Cancelled' => (int)($sb['cancelled_count'] ?? 0),
            ],
            'recent_orders' => $recent,
        ]);
        break;

    case 'orders':
        $statusFilter = trim((string)($_GET['status'] ?? ''));
        $search = trim((string)($_GET['search'] ?? ''));
        $sql = "SELECT b.*, u.name AS customer_name, u.email AS customer_email, u.phone AS customer_phone
                FROM bookings b
                INNER JOIN users u ON u.id = b.user_id
                WHERE 1=1";
        $params = [];
        $types = '';
        if ($statusFilter !== '' && $statusFilter !== 'All') {
            $sql .= ' AND b.status = ?';
            $params[] = $statusFilter;
            $types .= 's';
        }
        if ($search !== '') {
            $like = '%' . $search . '%';
            $sql .= ' AND (b.booking_id LIKE ? OR u.name LIKE ? OR u.email LIKE ? OR b.city LIKE ?)';
            array_push($params, $like, $like, $like, $like);
            $types .= 'ssss';
        }
        $sql .= ' ORDER BY b.created_at DESC';

        $stmt = mysqli_prepare($conn, $sql);
        if ($types !== '') {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $orders = [];
        if ($res) {
            while ($r = mysqli_fetch_assoc($res)) {
                $dbId = (int)$r['id'];
                $orders[] = [
                    'id' => $dbId,
                    'booking_id' => (string)$r['booking_id'],
                    'customer_name' => (string)$r['customer_name'],
                    'customer_email' => (string)$r['customer_email'],
                    'customer_phone' => (string)$r['customer_phone'],
                    'delivery_date' => (string)$r['delivery_date'],
                    'return_date' => (string)$r['return_date'],
                    'total_days' => (int)$r['total_days'],
                    'total_amount' => (float)$r['total_amount'],
                    'delivery_address' => (string)$r['delivery_address'],
                    'city' => (string)$r['city'],
                    'status' => (string)$r['status'],
                    'payment_method' => (string)($r['payment_method'] ?? 'razorpay'),
                    'payment_id' => $r['payment_id'] ?? null,
                    'created_at' => (string)$r['created_at'],
                    'items' => fetchAdminBookingItems($conn, $dbId),
                ];
            }
        }
        mysqli_stmt_close($stmt);

        jsonResponse(['success' => true, 'orders' => $orders]);
        break;

    case 'update_order_status':
        $bookingDbId = (int)getRequestParam($body, 'booking_id', 0);
        $newStatus = trim((string)getRequestParam($body, 'status', ''));
        $allowed = ['Pending', 'Confirmed', 'Dispatched', 'Delivered', 'Returned', 'Cancelled'];
        if ($bookingDbId <= 0 || !in_array($newStatus, $allowed, true)) {
            jsonError('Valid booking_id and status are required.', 422);
        }

        mysqli_begin_transaction($conn);
        try {
            $stmt = mysqli_prepare($conn, 'UPDATE bookings SET status = ? WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'si', $newStatus, $bookingDbId);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            if ($newStatus === 'Returned' || $newStatus === 'Cancelled') {
                $itRes = mysqli_query($conn, "SELECT hardware_unit_id FROM booking_items WHERE booking_id = $bookingDbId");
                if ($itRes) {
                    while ($it = mysqli_fetch_assoc($itRes)) {
                        $hid = (int)$it['hardware_unit_id'];
                        mysqli_query($conn, "UPDATE hardware_units SET status = 'Available' WHERE id = $hid");
                    }
                }
            }
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            jsonError('Failed to update order status.', 500);
        }

        $emailSent = adminTrySendStatusEmail($bookingDbId, $newStatus, $conn);

        // Notify the customer via Expo Push Notification
        $bOwnerRes = @mysqli_query($conn, "SELECT user_id, booking_id FROM bookings WHERE id = $bookingDbId LIMIT 1");
        if ($bOwnerRes && ($bOwner = mysqli_fetch_assoc($bOwnerRes))) {
            sendExpoPushToUsers(
                $conn,
                [(int)$bOwner['user_id']],
                "Order {$bOwner['booking_id']}: $newStatus",
                "Your ONYXPLAY rental status is now $newStatus.",
                ['screen' => 'Bookings', 'booking_id' => $bookingDbId]
            );
        }

        jsonResponse([
            'success' => true,
            'message' => "Order status updated to $newStatus.",
            'email_sent' => $emailSent,
        ]);
        break;

    case 'gadgets':
        $res = mysqli_query(
            $conn,
            "SELECT g.*, c.name AS cat_name,
                    SUM(CASE WHEN h.status = 'Available' THEN 1 ELSE 0 END) AS available_count,
                    SUM(CASE WHEN h.status = 'Rented' THEN 1 ELSE 0 END) AS rented_count,
                    SUM(CASE WHEN h.status = 'Under Maintenance' THEN 1 ELSE 0 END) AS maintenance_count
             FROM gadgets g
             LEFT JOIN categories c ON g.category_id = c.id
             LEFT JOIN hardware_units h ON g.id = h.gadget_id
             GROUP BY g.id, c.name
             ORDER BY g.id DESC"
        );
        $gadgets = [];
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $gadgets[] = [
                    'id' => (int)$row['id'],
                    'title' => (string)$row['title'],
                    'description' => (string)($row['description'] ?? ''),
                    'daily_price' => (float)$row['daily_price'],
                    'category_id' => (int)$row['category_id'],
                    'category_name' => (string)($row['cat_name'] ?? ''),
                    'image_url' => buildUploadUrl($row['image'] ?? null),
                    'available_count' => (int)($row['available_count'] ?? 0),
                    'rented_count' => (int)($row['rented_count'] ?? 0),
                    'maintenance_count' => (int)($row['maintenance_count'] ?? 0),
                ];
            }
        }
        $catRes = mysqli_query($conn, 'SELECT id, name FROM categories ORDER BY id ASC');
        $categories = [];
        if ($catRes) {
            while ($c = mysqli_fetch_assoc($catRes)) {
                $categories[] = ['id' => (int)$c['id'], 'name' => (string)$c['name']];
            }
        }
        jsonResponse(['success' => true, 'gadgets' => $gadgets, 'categories' => $categories]);
        break;

    case 'add_gadget':
        $title = trim((string)getRequestParam($body, 'title', ''));
        $description = trim((string)getRequestParam($body, 'description', ''));
        $dailyPrice = (float)getRequestParam($body, 'daily_price', 0);
        $categoryId = (int)getRequestParam($body, 'category_id', 0);
        if ($title === '' || $dailyPrice <= 0 || $categoryId <= 0) {
            jsonError('Title, positive daily price, and category are required.', 422);
        }
        $image = handleSingleImageUpload('image') ?? '';
        $stmt = mysqli_prepare($conn, 'INSERT INTO gadgets (title, description, daily_price, category_id, image) VALUES (?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'ssdis', $title, $description, $dailyPrice, $categoryId, $image);
        if (!mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            jsonError('Failed to add gadget.', 500);
        }
        $newId = (int)mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);

        jsonResponse([
            'success' => true,
            'message' => 'Gadget added successfully!',
            'gadget_id' => $newId,
        ], 201);
        break;

    case 'update_gadget':
        $id = (int)getRequestParam($body, 'id', 0);
        $title = trim((string)getRequestParam($body, 'title', ''));
        $description = trim((string)getRequestParam($body, 'description', ''));
        $dailyPrice = (float)getRequestParam($body, 'daily_price', 0);
        $categoryId = (int)getRequestParam($body, 'category_id', 0);
        if ($id <= 0 || $title === '' || $dailyPrice <= 0 || $categoryId <= 0) {
            jsonError('Valid id, title, price, and category are required.', 422);
        }
        $newImage = handleSingleImageUpload('image');
        if ($newImage !== null) {
            $stmt = mysqli_prepare($conn, 'UPDATE gadgets SET title = ?, description = ?, daily_price = ?, category_id = ?, image = ? WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'ssdisi', $title, $description, $dailyPrice, $categoryId, $newImage, $id);
        } else {
            $stmt = mysqli_prepare($conn, 'UPDATE gadgets SET title = ?, description = ?, daily_price = ?, category_id = ? WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'ssdii', $title, $description, $dailyPrice, $categoryId, $id);
        }
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        jsonResponse(['success' => true, 'message' => 'Gadget updated successfully!']);
        break;

    case 'delete_gadget':
        $id = (int)getRequestParam($body, 'gadget_id', getRequestParam($body, 'id', 0));
        if ($id <= 0) {
            jsonError('Valid gadget ID is required.', 422);
        }
        $stmt = mysqli_prepare($conn, 'DELETE FROM gadgets WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $id);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        if (!$ok) {
            jsonError('Cannot delete gadget because one or more units are referenced by existing bookings.', 409);
        }
        jsonResponse(['success' => true, 'message' => 'Gadget deleted successfully.']);
        break;

    case 'hardware':
        $gadgetFilter = (int)($_GET['gadget_id'] ?? 0);
        $statusFilter = trim((string)($_GET['status'] ?? ''));
        $sql = 'SELECT h.id, h.gadget_id, h.serial_number, h.status, g.title AS gadget_title
                FROM hardware_units h
                INNER JOIN gadgets g ON g.id = h.gadget_id
                WHERE 1=1';
        $params = [];
        $types = '';
        if ($gadgetFilter > 0) {
            $sql .= ' AND h.gadget_id = ?';
            $params[] = $gadgetFilter;
            $types .= 'i';
        }
        if ($statusFilter !== '' && $statusFilter !== 'All') {
            $sql .= ' AND h.status = ?';
            $params[] = $statusFilter;
            $types .= 's';
        }
        $sql .= ' ORDER BY h.id DESC';

        $stmt = mysqli_prepare($conn, $sql);
        if ($types !== '') {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $units = [];
        if ($res) {
            while ($u = mysqli_fetch_assoc($res)) {
                $units[] = [
                    'id' => (int)$u['id'],
                    'gadget_id' => (int)$u['gadget_id'],
                    'gadget_title' => (string)$u['gadget_title'],
                    'serial_number' => (string)$u['serial_number'],
                    'status' => (string)$u['status'],
                ];
            }
        }
        mysqli_stmt_close($stmt);

        $gRes = mysqli_query($conn, 'SELECT id, title FROM gadgets ORDER BY title ASC');
        $gadgetsList = [];
        if ($gRes) {
            while ($g = mysqli_fetch_assoc($gRes)) {
                $gadgetsList[] = ['id' => (int)$g['id'], 'title' => (string)$g['title']];
            }
        }
        jsonResponse(['success' => true, 'units' => $units, 'gadgets' => $gadgetsList]);
        break;

    case 'add_hardware':
        $gadgetId = (int)getRequestParam($body, 'gadget_id', 0);
        $serial = trim((string)getRequestParam($body, 'serial_number', ''));
        if ($gadgetId <= 0 || $serial === '') {
            jsonError('Gadget and serial number are required.', 422);
        }
        $stmt = mysqli_prepare($conn, "INSERT INTO hardware_units (gadget_id, serial_number, status) VALUES (?, ?, 'Available')");
        mysqli_stmt_bind_param($stmt, 'is', $gadgetId, $serial);
        if (!mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            jsonError('Failed to add unit. Serial number must be unique.', 409);
        }
        $unitId = (int)mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);
        jsonResponse(['success' => true, 'message' => 'Hardware unit added!', 'unit_id' => $unitId], 201);
        break;

    case 'update_hardware_status':
        $unitId = (int)getRequestParam($body, 'unit_id', 0);
        $status = trim((string)getRequestParam($body, 'status', ''));
        if ($unitId <= 0 || !in_array($status, ['Available', 'Rented', 'Under Maintenance'], true)) {
            jsonError('Valid unit_id and status are required.', 422);
        }
        $stmt = mysqli_prepare($conn, 'UPDATE hardware_units SET status = ? WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'si', $status, $unitId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        jsonResponse(['success' => true, 'message' => "Unit status updated to $status."]);
        break;

    case 'delete_hardware':
        $unitId = (int)getRequestParam($body, 'unit_id', 0);
        if ($unitId <= 0) {
            jsonError('Valid unit_id is required.', 422);
        }
        $stmt = mysqli_prepare($conn, 'DELETE FROM hardware_units WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $unitId);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        if (!$ok) {
            jsonError('Cannot delete hardware unit because it is linked to existing bookings.', 409);
        }
        jsonResponse(['success' => true, 'message' => 'Hardware unit deleted.']);
        break;

    case 'users':
        $filter = trim((string)($_GET['filter'] ?? 'active'));
        $search = trim((string)($_GET['search'] ?? ''));

        $sql = "SELECT u.id, u.name, u.email, u.phone, u.is_verified, u.is_deleted, u.deleted_at, u.last_activity,
                       COUNT(b.id) AS total_bookings,
                       COALESCE(SUM(CASE WHEN b.status != 'Cancelled' THEN b.total_amount ELSE 0 END), 0) AS total_spent
                FROM users u
                LEFT JOIN bookings b ON b.user_id = u.id
                WHERE u.role = 'customer'";

        if ($filter === 'active') {
            $sql .= ' AND u.is_deleted = 0';
        } elseif ($filter === 'deactivated') {
            $sql .= ' AND u.is_deleted > 0';
        }

        $params = [];
        $types = '';
        if ($search !== '') {
            $like = '%' . $search . '%';
            $sql .= ' AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
            array_push($params, $like, $like, $like);
            $types .= 'sss';
        }

        $sql .= ' GROUP BY u.id ORDER BY u.id DESC';
        $stmt = mysqli_prepare($conn, $sql);
        if ($types !== '') {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $users = [];
        if ($res) {
            while ($u = mysqli_fetch_assoc($res)) {
                $users[] = [
                    'id' => (int)$u['id'],
                    'name' => (string)$u['name'],
                    'email' => (string)$u['email'],
                    'phone' => (string)$u['phone'],
                    'is_verified' => (int)$u['is_verified'] === 1,
                    'is_deleted' => (int)$u['is_deleted'] > 0,
                    'deleted_at' => $u['deleted_at'],
                    'last_activity' => $u['last_activity'],
                    'total_bookings' => (int)$u['total_bookings'],
                    'total_spent' => (float)$u['total_spent'],
                ];
            }
        }
        mysqli_stmt_close($stmt);
        jsonResponse(['success' => true, 'users' => $users]);
        break;

    case 'verify_user':
        $uid = (int)getRequestParam($body, 'user_id', 0);
        if ($uid <= 0) {
            jsonError('Valid user_id is required.', 422);
        }
        $stmt = mysqli_prepare($conn, 'UPDATE users SET is_verified = 1, otp_code = NULL, otp_expires_at = NULL WHERE id = ? AND is_deleted = 0');
        mysqli_stmt_bind_param($stmt, 'i', $uid);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        jsonResponse(['success' => true, 'message' => 'User manually verified.']);
        break;

    case 'deactivate_user':
        $uid = (int)getRequestParam($body, 'user_id', 0);
        if ($uid <= 0) {
            jsonError('Valid user_id is required.', 422);
        }
        $stmt = mysqli_prepare($conn, "SELECT id, name, email, phone, is_verified, last_activity FROM users WHERE id = ? AND role = 'customer' LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $uid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $u = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);

        if (!$u) {
            jsonError('Customer not found.', 404);
        }

        $bCntRow = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM bookings WHERE user_id = $uid")) ?: [];
        $totalBookings = (int)($bCntRow['cnt'] ?? 0);

        mysqli_query($conn, "UPDATE users SET is_deleted = 1, deleted_at = CURRENT_TIMESTAMP WHERE id = $uid");
        mysqli_query($conn, "DELETE FROM api_tokens WHERE user_id = $uid");

        $chk = mysqli_query($conn, "SELECT id FROM deleted_users WHERE original_user_id = $uid LIMIT 1");
        $isVer = (int)($u['is_verified'] ?? 0);
        if ($chk && ($ex = mysqli_fetch_assoc($chk))) {
            $aid = (int)$ex['id'];
            $upArch = mysqli_prepare($conn, "UPDATE deleted_users SET name=?, email=?, phone=?, is_verified=?, total_bookings=?, action_type='deactivated', last_activity=?, archived_at=CURRENT_TIMESTAMP WHERE id=?");
            mysqli_stmt_bind_param($upArch, 'sssiisi', $u['name'], $u['email'], $u['phone'], $isVer, $totalBookings, $u['last_activity'], $aid);
            mysqli_stmt_execute($upArch);
            mysqli_stmt_close($upArch);
        } else {
            $inArch = mysqli_prepare($conn, "INSERT INTO deleted_users (original_user_id, name, email, phone, is_verified, total_bookings, action_type, last_activity) VALUES (?, ?, ?, ?, ?, ?, 'deactivated', ?)");
            mysqli_stmt_bind_param($inArch, 'isssiis', $uid, $u['name'], $u['email'], $u['phone'], $isVer, $totalBookings, $u['last_activity']);
            mysqli_stmt_execute($inArch);
            mysqli_stmt_close($inArch);
        }

        jsonResponse(['success' => true, 'message' => 'User account deactivated and archived.']);
        break;

    case 'reactivate_user':
        $uid = (int)getRequestParam($body, 'user_id', 0);
        if ($uid <= 0) {
            jsonError('Valid user_id is required.', 422);
        }
        mysqli_query($conn, "UPDATE users SET is_deleted = 0, deleted_at = NULL WHERE id = $uid AND role = 'customer'");
        mysqli_query($conn, "DELETE FROM deleted_users WHERE original_user_id = $uid");
        jsonResponse(['success' => true, 'message' => 'User account reactivated successfully.']);
        break;

    default:
        jsonError('Unknown admin action.', 404);
}
