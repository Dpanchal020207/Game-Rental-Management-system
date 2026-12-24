<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$conn = getDbConnection();
$action = (string)($_GET['action'] ?? 'list');
$metaMap = getCategoryMetaMap();

function fetchCategoriesWithCounts(mysqli $conn, array $metaMap): array {
    $res = mysqli_query(
        $conn,
        'SELECT c.id, c.name, COUNT(g.id) AS product_count
         FROM categories c
         LEFT JOIN gadgets g ON c.id = g.category_id
         GROUP BY c.id
         ORDER BY c.id ASC'
    );
    $items = [];
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $name = (string)$row['name'];
            $meta = $metaMap[$name] ?? ['icon' => 'cube-outline', 'label' => ucwords($name)];
            $items[] = [
                'id' => (int)$row['id'],
                'name' => $name,
                'label' => $meta['label'],
                'icon' => $meta['icon'],
                'product_count' => (int)$row['product_count'],
            ];
        }
    }
    return $items;
}

function fetchGalleryMap(mysqli $conn): array {
    $map = [];
    $res = mysqli_query($conn, 'SELECT id, gadget_id, image FROM gadget_images ORDER BY id ASC');
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $gid = (int)$row['gadget_id'];
            $map[$gid][] = [
                'id' => (int)$row['id'],
                'filename' => $row['image'],
                'url' => buildUploadUrl($row['image']),
            ];
        }
    }
    return $map;
}

function formatGadgetRow(array $row, array $galleryMap, array $metaMap): array {
    $gid = (int)$row['id'];
    $primaryUrl = buildUploadUrl($row['image'] ?? null);
    $galleryUrls = [];
    if ($primaryUrl) {
        $galleryUrls[] = $primaryUrl;
    }
    foreach ($galleryMap[$gid] ?? [] as $gImg) {
        if ($gImg['url'] && !in_array($gImg['url'], $galleryUrls, true)) {
            $galleryUrls[] = $gImg['url'];
        }
    }
    $catName = (string)($row['cat_name'] ?? '');
    $meta = $metaMap[$catName] ?? ['icon' => 'cube-outline', 'label' => ucwords($catName)];

    return [
        'id' => $gid,
        'title' => (string)$row['title'],
        'description' => (string)($row['description'] ?? ''),
        'daily_price' => (float)$row['daily_price'],
        'category_id' => (int)$row['category_id'],
        'category_name' => $catName,
        'category_label' => $meta['label'],
        'image' => $row['image'] ?? null,
        'image_url' => $primaryUrl,
        'gallery_urls' => $galleryUrls,
        'gallery_items' => $galleryMap[$gid] ?? [],
        'available_count' => (int)($row['available_count'] ?? 0),
        'rented_count' => (int)($row['rented_count'] ?? 0),
        'maintenance_count' => (int)($row['maintenance_count'] ?? 0),
        'total_units' => (int)($row['available_count'] ?? 0) + (int)($row['rented_count'] ?? 0) + (int)($row['maintenance_count'] ?? 0),
    ];
}

switch ($action) {
    case 'categories':
        jsonResponse([
            'success' => true,
            'categories' => fetchCategoriesWithCounts($conn, $metaMap),
        ]);
        break;

    case 'home':
        $categories = fetchCategoriesWithCounts($conn, $metaMap);
        $galleryMap = fetchGalleryMap($conn);

        $featuredRes = mysqli_query(
            $conn,
            "SELECT g.*, c.name AS cat_name,
                    SUM(CASE WHEN h.status = 'Available' THEN 1 ELSE 0 END) AS available_count,
                    SUM(CASE WHEN h.status = 'Rented' THEN 1 ELSE 0 END) AS rented_count,
                    SUM(CASE WHEN h.status = 'Under Maintenance' THEN 1 ELSE 0 END) AS maintenance_count
             FROM gadgets g
             LEFT JOIN categories c ON g.category_id = c.id
             LEFT JOIN hardware_units h ON g.id = h.gadget_id
             GROUP BY g.id, c.name
             ORDER BY available_count DESC, g.id DESC
             LIMIT 10"
        );
        $featured = [];
        if ($featuredRes) {
            while ($row = mysqli_fetch_assoc($featuredRes)) {
                $featured[] = formatGadgetRow($row, $galleryMap, $metaMap);
            }
        }

        $statsRes = mysqli_query(
            $conn,
            "SELECT
                (SELECT COUNT(*) FROM gadgets) AS total_gadgets,
                (SELECT COUNT(*) FROM hardware_units WHERE status = 'Available') AS available_units,
                (SELECT COUNT(*) FROM categories) AS total_categories,
                (SELECT COUNT(*) FROM bookings WHERE status != 'Cancelled') AS total_bookings"
        );
        $statsRow = $statsRes ? mysqli_fetch_assoc($statsRes) : [];

        jsonResponse([
            'success' => true,
            'brand' => [
                'name' => 'ONYXPLAY',
                'tagline' => 'Next-Gen Gaming Gear & Console Rentals',
                'banner_url' => getBaseUrl() . '/img/onyxplay-banner.jpg',
                'logo_url' => getBaseUrl() . '/img/onyxplay-logo.png',
                'icon_url' => getBaseUrl() . '/img/onyxplay-icon.png',
            ],
            'stats' => [
                'total_gadgets' => (int)($statsRow['total_gadgets'] ?? 0),
                'available_units' => (int)($statsRow['available_units'] ?? 0),
                'total_categories' => (int)($statsRow['total_categories'] ?? 0),
                'total_bookings' => (int)($statsRow['total_bookings'] ?? 0),
            ],
            'categories' => $categories,
            'featured' => $featured,
        ]);
        break;

    case 'list':
        $search = trim((string)($_GET['search'] ?? ''));
        $categoryId = (int)($_GET['category'] ?? 0);
        $galleryMap = fetchGalleryMap($conn);

        $sql = "SELECT g.*, c.name AS cat_name,
                       SUM(CASE WHEN h.status = 'Available' THEN 1 ELSE 0 END) AS available_count,
                       SUM(CASE WHEN h.status = 'Rented' THEN 1 ELSE 0 END) AS rented_count,
                       SUM(CASE WHEN h.status = 'Under Maintenance' THEN 1 ELSE 0 END) AS maintenance_count
                FROM gadgets g
                LEFT JOIN categories c ON g.category_id = c.id
                LEFT JOIN hardware_units h ON g.id = h.gadget_id
                WHERE 1=1";

        $params = [];
        $types = '';
        if ($search !== '') {
            $like = '%' . $search . '%';
            $sql .= ' AND (g.title LIKE ? OR g.description LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $types .= 'ss';
        }
        if ($categoryId > 0) {
            $sql .= ' AND g.category_id = ?';
            $params[] = $categoryId;
            $types .= 'i';
        }
        $sql .= ' GROUP BY g.id, c.name ORDER BY g.id ASC';

        $stmt = mysqli_prepare($conn, $sql);
        if ($types !== '') {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $gadgets = [];
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $gadgets[] = formatGadgetRow($row, $galleryMap, $metaMap);
            }
        }
        mysqli_stmt_close($stmt);

        jsonResponse([
            'success' => true,
            'gadgets' => $gadgets,
            'count' => count($gadgets),
        ]);
        break;

    case 'detail':
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) {
            jsonError('Valid gadget ID is required.', 422);
        }
        $galleryMap = fetchGalleryMap($conn);

        $sql = "SELECT g.*, c.name AS cat_name,
                       SUM(CASE WHEN h.status = 'Available' THEN 1 ELSE 0 END) AS available_count,
                       SUM(CASE WHEN h.status = 'Rented' THEN 1 ELSE 0 END) AS rented_count,
                       SUM(CASE WHEN h.status = 'Under Maintenance' THEN 1 ELSE 0 END) AS maintenance_count
                FROM gadgets g
                LEFT JOIN categories c ON g.category_id = c.id
                LEFT JOIN hardware_units h ON g.id = h.gadget_id
                WHERE g.id = ?
                GROUP BY g.id, c.name
                LIMIT 1";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);

        if (!$row) {
            jsonError('Gadget not found.', 404);
        }

        // Fetch related gadgets in same category
        $catId = (int)$row['category_id'];
        $relStmt = mysqli_prepare(
            $conn,
            "SELECT g.*, c.name AS cat_name,
                    SUM(CASE WHEN h.status = 'Available' THEN 1 ELSE 0 END) AS available_count,
                    SUM(CASE WHEN h.status = 'Rented' THEN 1 ELSE 0 END) AS rented_count,
                    SUM(CASE WHEN h.status = 'Under Maintenance' THEN 1 ELSE 0 END) AS maintenance_count
             FROM gadgets g
             LEFT JOIN categories c ON g.category_id = c.id
             LEFT JOIN hardware_units h ON g.id = h.gadget_id
             WHERE g.category_id = ? AND g.id != ?
             GROUP BY g.id, c.name
             LIMIT 4"
        );
        mysqli_stmt_bind_param($relStmt, 'ii', $catId, $id);
        mysqli_stmt_execute($relStmt);
        $relRes = mysqli_stmt_get_result($relStmt);
        $related = [];
        if ($relRes) {
            while ($r = mysqli_fetch_assoc($relRes)) {
                $related[] = formatGadgetRow($r, $galleryMap, $metaMap);
            }
        }
        mysqli_stmt_close($relStmt);

        jsonResponse([
            'success' => true,
            'gadget' => formatGadgetRow($row, $galleryMap, $metaMap),
            'related' => $related,
        ]);
        break;

    default:
        jsonError('Unknown gadgets action.', 404);
}
