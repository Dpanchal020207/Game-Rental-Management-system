<?php
require_once 'db.php';
if (!isAdmin()) redirect('index.php');

// 1. Overall Status Breakdown & Net Revenue
$status_sql = "SELECT 
    SUM(CASE WHEN status IN ('Delivered', 'Returned') THEN total_amount ELSE 0 END) as realized_revenue,
    COUNT(CASE WHEN status IN ('Delivered', 'Returned') THEN 1 END) as realized_count,
    SUM(CASE WHEN status IN ('Confirmed', 'Dispatched') THEN total_amount ELSE 0 END) as inprogress_revenue,
    COUNT(CASE WHEN status IN ('Confirmed', 'Dispatched') THEN 1 END) as inprogress_count,
    SUM(CASE WHEN status = 'Pending' THEN total_amount ELSE 0 END) as pending_revenue,
    COUNT(CASE WHEN status = 'Pending' THEN 1 END) as pending_count,
    SUM(CASE WHEN status = 'Cancelled' THEN total_amount ELSE 0 END) as cancelled_revenue,
    COUNT(CASE WHEN status = 'Cancelled' THEN 1 END) as cancelled_count,
    SUM(CASE WHEN status != 'Cancelled' THEN total_amount ELSE 0 END) as total_net_revenue,
    COUNT(CASE WHEN status != 'Cancelled' THEN 1 END) as total_valid_orders,
    SUM(total_amount) as gross_volume,
    COUNT(*) as total_all_orders,
    COUNT(CASE WHEN status = 'Confirmed' THEN 1 END) as confirmed_count,
    COUNT(CASE WHEN status = 'Dispatched' THEN 1 END) as dispatched_count,
    COUNT(CASE WHEN status = 'Delivered' THEN 1 END) as delivered_count,
    COUNT(CASE WHEN status = 'Returned' THEN 1 END) as returned_count
FROM bookings";
$status_res = mysqli_query($conn, $status_sql);
$sb = $status_res ? mysqli_fetch_assoc($status_res) : [];

$realized_rev = (float)($sb['realized_revenue'] ?? 0);
$realized_cnt = (int)($sb['realized_count'] ?? 0);
$inprogress_rev = (float)($sb['inprogress_revenue'] ?? 0);
$inprogress_cnt = (int)($sb['inprogress_count'] ?? 0);
$pending_rev = (float)($sb['pending_revenue'] ?? 0);
$pending_cnt = (int)($sb['pending_count'] ?? 0);
$cancelled_rev = (float)($sb['cancelled_revenue'] ?? 0);
$cancelled_cnt = (int)($sb['cancelled_count'] ?? 0);
$total_net_rev = (float)($sb['total_net_revenue'] ?? 0);
$total_valid_orders = (int)($sb['total_valid_orders'] ?? 0);
$gross_volume = (float)($sb['gross_volume'] ?? 0);
$total_all_orders = (int)($sb['total_all_orders'] ?? 0);

$status_counts = [
    'All' => $total_all_orders,
    'Pending' => $pending_cnt,
    'Confirmed' => (int)($sb['confirmed_count'] ?? 0),
    'Dispatched' => (int)($sb['dispatched_count'] ?? 0),
    'Delivered' => (int)($sb['delivered_count'] ?? 0),
    'Returned' => (int)($sb['returned_count'] ?? 0),
    'Cancelled' => $cancelled_cnt,
];

$aov = $total_valid_orders > 0 ? ($total_net_rev / $total_valid_orders) : 0;

// Percentage calculations for distribution bar
$pct_realized = $gross_volume > 0 ? round(($realized_rev / $gross_volume) * 100, 1) : 0;
$pct_inprogress = $gross_volume > 0 ? round(($inprogress_rev / $gross_volume) * 100, 1) : 0;
$pct_pending = $gross_volume > 0 ? round(($pending_rev / $gross_volume) * 100, 1) : 0;
$pct_cancelled = $gross_volume > 0 ? round(($cancelled_rev / $gross_volume) * 100, 1) : 0;

// 2. Time Periods Revenue
$time_sql = "SELECT
    SUM(CASE WHEN DATE(created_at) = CURDATE() AND status != 'Cancelled' THEN total_amount ELSE 0 END) as today_revenue,
    COUNT(CASE WHEN DATE(created_at) = CURDATE() AND status != 'Cancelled' THEN 1 END) as today_orders,
    SUM(CASE WHEN YEARWEEK(created_at, 1) = YEARWEEK(CURDATE(), 1) AND status != 'Cancelled' THEN total_amount ELSE 0 END) as week_revenue,
    COUNT(CASE WHEN YEARWEEK(created_at, 1) = YEARWEEK(CURDATE(), 1) AND status != 'Cancelled' THEN 1 END) as week_orders,
    SUM(CASE WHEN YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE()) AND status != 'Cancelled' THEN total_amount ELSE 0 END) as month_revenue,
    COUNT(CASE WHEN YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE()) AND status != 'Cancelled' THEN 1 END) as month_orders
FROM bookings";
$time_res = mysqli_query($conn, $time_sql);
$tb = $time_res ? mysqli_fetch_assoc($time_res) : [];

$today_rev = (float)($tb['today_revenue'] ?? 0);
$today_orders = (int)($tb['today_orders'] ?? 0);
$week_rev = (float)($tb['week_revenue'] ?? 0);
$week_orders = (int)($tb['week_orders'] ?? 0);
$month_rev = (float)($tb['month_revenue'] ?? 0);
$month_orders = (int)($tb['month_orders'] ?? 0);

// 3. Total Items Rented + Hardware Fleet + Catalog + Customers Snapshot
$items_res = mysqli_query($conn, "SELECT COUNT(*) as total_items FROM booking_items bi JOIN bookings b ON bi.booking_id = b.id WHERE b.status != 'Cancelled'");
$items_row = $items_res ? mysqli_fetch_assoc($items_res) : [];
$total_items = (int)($items_row['total_items'] ?? 0);

$inv_res = mysqli_query($conn, "SELECT 
    COUNT(*) as total_units,
    SUM(CASE WHEN status = 'Available' THEN 1 ELSE 0 END) as available_units,
    SUM(CASE WHEN status = 'Rented' THEN 1 ELSE 0 END) as rented_units,
    SUM(CASE WHEN status = 'Under Maintenance' THEN 1 ELSE 0 END) as maintenance_units
FROM hardware_units");
$inv = $inv_res ? mysqli_fetch_assoc($inv_res) : [];
$total_units = (int)($inv['total_units'] ?? 0);
$available_units = (int)($inv['available_units'] ?? 0);
$rented_units = (int)($inv['rented_units'] ?? 0);
$maintenance_units = (int)($inv['maintenance_units'] ?? 0);
$utilization_pct = $total_units > 0 ? round(($rented_units / $total_units) * 100, 1) : 0;

$gadget_cnt_res = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM gadgets");
$total_gadgets = ($gadget_cnt_res && ($gr = mysqli_fetch_assoc($gadget_cnt_res))) ? (int)$gr['cnt'] : 0;

$user_cnt_res = mysqli_query($conn, "SELECT 
    COUNT(*) as total_customers,
    SUM(CASE WHEN is_verified = 1 THEN 1 ELSE 0 END) as verified_customers,
    SUM(CASE WHEN is_verified = 0 THEN 1 ELSE 0 END) as pending_customers
FROM users WHERE role = 'customer' AND is_deleted = 0");
$uc = $user_cnt_res ? mysqli_fetch_assoc($user_cnt_res) : [];
$total_customers = (int)($uc['total_customers'] ?? 0);
$verified_customers = (int)($uc['verified_customers'] ?? 0);
$pending_customers = (int)($uc['pending_customers'] ?? 0);

// 4. Category Revenue Breakdown (exclude cancelled bookings from both count & revenue)
$cat_sql = "SELECT 
    c.id as category_id,
    c.name as category_name,
    COUNT(DISTINCT CASE WHEN b.id IS NOT NULL THEN bi.id END) as units_rented,
    COALESCE(SUM(CASE WHEN b.id IS NOT NULL THEN bi.price_per_day * b.total_days ELSE 0 END), 0) as category_revenue
FROM categories c
LEFT JOIN gadgets g ON g.category_id = c.id
LEFT JOIN hardware_units hu ON hu.gadget_id = g.id
LEFT JOIN booking_items bi ON bi.hardware_unit_id = hu.id
LEFT JOIN bookings b ON bi.booking_id = b.id AND b.status != 'Cancelled'
GROUP BY c.id, c.name
ORDER BY category_revenue DESC, units_rented DESC";
$cat_res = mysqli_query($conn, $cat_sql);
$categories_rev = [];
$total_cat_rev = 0;
if ($cat_res) {
    while ($crow = mysqli_fetch_assoc($cat_res)) {
        $categories_rev[] = $crow;
        $total_cat_rev += (float)$crow['category_revenue'];
    }
}

// 5. Top Rented Gadgets (Top 5 by revenue)
$top_gadgets_sql = "SELECT 
    g.id,
    g.title,
    c.name as category_name,
    g.daily_price,
    COUNT(DISTINCT CASE WHEN b.id IS NOT NULL THEN bi.id END) as rental_count,
    COALESCE(SUM(CASE WHEN b.id IS NOT NULL THEN bi.price_per_day * b.total_days ELSE 0 END), 0) as total_revenue
FROM gadgets g
LEFT JOIN categories c ON g.category_id = c.id
LEFT JOIN hardware_units hu ON hu.gadget_id = g.id
LEFT JOIN booking_items bi ON bi.hardware_unit_id = hu.id
LEFT JOIN bookings b ON bi.booking_id = b.id AND b.status != 'Cancelled'
GROUP BY g.id, g.title, c.name, g.daily_price
HAVING rental_count > 0
ORDER BY total_revenue DESC, rental_count DESC
LIMIT 5";
$top_gadgets_res = mysqli_query($conn, $top_gadgets_sql);
$top_gadgets = [];
if ($top_gadgets_res) {
    while ($tg = mysqli_fetch_assoc($top_gadgets_res)) {
        $top_gadgets[] = $tg;
    }
}

// 6. Monthly Revenue History Breakdown
$history_res = mysqli_query($conn, "SELECT 
                                        DATE_FORMAT(created_at, '%M %Y') as month_name,
                                        DATE_FORMAT(created_at, '%b %y') as short_label,
                                        YEAR(created_at) as yr,
                                        MONTH(created_at) as mo,
                                        COUNT(*) as total_orders,
                                        SUM(CASE WHEN status != 'Cancelled' THEN total_amount ELSE 0 END) as net_revenue,
                                        SUM(CASE WHEN status != 'Cancelled' THEN 1 ELSE 0 END) as active_orders,
                                        SUM(CASE WHEN status = 'Cancelled' THEN 1 ELSE 0 END) as cancelled_count
                                    FROM bookings 
                                    GROUP BY YEAR(created_at), MONTH(created_at) 
                                    ORDER BY YEAR(created_at) DESC, MONTH(created_at) DESC");
$revenue_history = [];
if ($history_res) {
    while ($row = mysqli_fetch_assoc($history_res)) {
        $revenue_history[] = $row;
    }
}

// Prepare chronological chart series (up to latest 8 months, oldest -> newest)
$chart_months = array_reverse(array_slice($revenue_history, 0, 8));
$max_month_rev = 0;
foreach ($chart_months as $cm) {
    if ((float)$cm['net_revenue'] > $max_month_rev) {
        $max_month_rev = (float)$cm['net_revenue'];
    }
}

// 7. Booked items grouped by booking_id (single query, avoids N+1)
$booking_items_map = [];
$bi_sql = "SELECT bi.booking_id, bi.price_per_day, hu.serial_number, g.id as gadget_id, g.title as gadget_title, c.name as category_name
           FROM booking_items bi
           JOIN hardware_units hu ON bi.hardware_unit_id = hu.id
           JOIN gadgets g ON hu.gadget_id = g.id
           LEFT JOIN categories c ON g.category_id = c.id
           ORDER BY bi.id ASC";
$bi_res = mysqli_query($conn, $bi_sql);
if ($bi_res) {
    while ($bi = mysqli_fetch_assoc($bi_res)) {
        $bid_key = (int)$bi['booking_id'];
        if (!isset($booking_items_map[$bid_key])) {
            $booking_items_map[$bid_key] = [];
        }
        $booking_items_map[$bid_key][] = $bi;
    }
}

// 8. All Customer Bookings & Orders
$res = mysqli_query($conn, "SELECT b.*, u.name as user_name, u.email as user_email, u.phone as user_phone 
                            FROM bookings b 
                            JOIN users u ON b.user_id = u.id 
                            ORDER BY b.created_at DESC");
$bookings = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $bookings[] = $row;
    }
}

require 'header.php';
?>

<style>
/* Scoped Admin Dashboard Styles (Light & Dark Theme Compatible) */
.adm-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 24px;
    padding-bottom: 18px;
    border-bottom: 1px solid var(--border-color);
}
.adm-header-title h2 {
    margin: 0 0 6px;
}
.adm-subtitle {
    margin: 0;
    color: var(--text-muted);
    font-size: 0.92rem;
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
}
.adm-alert-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 3px 10px;
    border-radius: 999px;
    font-size: 0.78rem;
    font-weight: 700;
    background: rgba(245, 158, 11, 0.14);
    color: #f59e0b;
    border: 1px solid rgba(245, 158, 11, 0.35);
    text-decoration: none;
}
.adm-quick-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
}
.adm-action-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 9px 14px;
    border-radius: 10px;
    font-size: 0.84rem;
    font-weight: 700;
    text-decoration: none;
    background: var(--input-bg);
    color: var(--text-color);
    border: 1px solid var(--border-color);
    cursor: pointer;
    transition: all 0.2s ease;
}
.adm-action-btn:hover {
    border-color: var(--border-hover);
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(0, 210, 255, 0.15);
}
.adm-action-btn.primary {
    background: var(--btn-primary);
    color: #fff;
    border-color: transparent;
}

/* Top KPI Cards */
.adm-kpi-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}
.adm-kpi-card {
    background: var(--card-bg);
    border: 1px solid var(--border-color);
    border-radius: 14px;
    padding: 20px;
    box-shadow: var(--card-shadow);
    position: relative;
    overflow: hidden;
    transition: transform 0.22s ease, border-color 0.22s ease;
}
.adm-kpi-card:hover {
    transform: translateY(-3px);
    border-color: var(--border-hover);
}
.adm-kpi-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 10px;
}
.adm-kpi-label {
    font-size: 0.78rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    font-weight: 700;
    color: var(--text-muted);
}
.adm-kpi-icon {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.05rem;
}
.adm-kpi-value {
    font-family: 'Rajdhani', sans-serif;
    font-size: 2rem;
    font-weight: 700;
    line-height: 1.1;
    margin-bottom: 8px;
    color: var(--text-color);
}
.adm-kpi-meta {
    font-size: 0.8rem;
    color: var(--text-muted);
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
}
.adm-mini-progress {
    width: 100%;
    height: 6px;
    background: var(--input-bg);
    border-radius: 999px;
    overflow: hidden;
    margin: 8px 0 6px;
}
.adm-mini-progress-fill {
    height: 100%;
    border-radius: 999px;
    background: linear-gradient(90deg, #00d2ff, #8b5cf6);
}

/* Dashboard Two-Column Panels */
.adm-two-col {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
    margin-bottom: 24px;
}
.adm-panel {
    background: var(--card-bg);
    border: 1px solid var(--border-color);
    border-radius: 16px;
    padding: 22px;
    box-shadow: var(--card-shadow);
    min-width: 0;
}
.adm-panel-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 16px;
}
.adm-panel-head h3 {
    margin: 0;
    font-size: 1.25rem;
    display: flex;
    align-items: center;
    gap: 8px;
}
.adm-panel-sub {
    font-size: 0.82rem;
    color: var(--text-muted);
}

/* Status Mini Grid inside Panel */
.adm-status-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 16px;
}
.adm-status-box {
    background: var(--input-bg);
    border: 1px solid var(--border-color);
    border-radius: 12px;
    padding: 13px 14px;
}
.adm-status-box-title {
    font-size: 0.76rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    margin-bottom: 4px;
}
.adm-status-box-val {
    font-family: 'Rajdhani', sans-serif;
    font-size: 1.45rem;
    font-weight: 700;
    line-height: 1.15;
}
.adm-status-box-meta {
    font-size: 0.78rem;
    color: var(--text-muted);
    margin-top: 4px;
}

/* Time Period Strip */
.adm-period-strip {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
    margin-top: 14px;
    padding-top: 14px;
    border-top: 1px solid var(--border-color);
}
.adm-period-item {
    background: var(--input-bg);
    border-radius: 10px;
    padding: 10px 12px;
    border: 1px solid var(--border-color);
}
.adm-period-label {
    font-size: 0.72rem;
    font-weight: 700;
    color: var(--text-muted);
    text-transform: uppercase;
}
.adm-period-val {
    font-family: 'Rajdhani', sans-serif;
    font-size: 1.2rem;
    font-weight: 700;
    color: var(--text-color);
    margin: 2px 0;
}
.adm-period-orders {
    font-size: 0.74rem;
    color: var(--text-muted);
}

/* View Switcher (Chart / Table) */
.adm-seg-tabs {
    display: inline-flex;
    background: var(--input-bg);
    border: 1px solid var(--border-color);
    border-radius: 9px;
    padding: 3px;
    gap: 2px;
}
.adm-seg-btn {
    border: none;
    background: transparent;
    color: var(--text-muted);
    padding: 5px 11px;
    border-radius: 7px;
    font-size: 0.78rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.18s ease;
}
.adm-seg-btn.active {
    background: var(--btn-primary);
    color: #fff;
}

/* Monthly Bar Chart */
.adm-chart-wrap {
    display: flex;
    align-items: flex-end;
    gap: 10px;
    height: 215px;
    padding: 20px 8px 8px;
    background: var(--input-bg);
    border: 1px solid var(--border-color);
    border-radius: 12px;
}
.adm-chart-col {
    flex: 1;
    min-width: 0;
    height: 100%;
    display: flex;
    flex-direction: column;
    justify-content: flex-end;
    align-items: center;
    gap: 6px;
    position: relative;
}
.adm-chart-val {
    font-size: 0.72rem;
    font-weight: 700;
    color: var(--text-muted);
    white-space: nowrap;
}
.adm-chart-bar-track {
    width: 100%;
    max-width: 42px;
    flex: 1;
    display: flex;
    align-items: flex-end;
    justify-content: center;
}
.adm-chart-bar {
    width: 100%;
    min-height: 6px;
    border-radius: 8px 8px 4px 4px;
    background: linear-gradient(180deg, #00f0ff 0%, #8b5cf6 100%);
    transition: transform 0.2s ease, filter 0.2s ease;
    cursor: pointer;
}
.adm-chart-col:hover .adm-chart-bar {
    filter: brightness(1.15);
    transform: scaleY(1.03);
}
.adm-chart-label {
    font-size: 0.74rem;
    font-weight: 700;
    color: var(--text-muted);
    text-align: center;
    white-space: nowrap;
}
.adm-chart-orders {
    font-size: 0.68rem;
    color: var(--text-muted);
}

/* Fleet & Top Gadgets */
.adm-fleet-pills {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 10px;
    margin-bottom: 18px;
}
.adm-fleet-pill {
    background: var(--input-bg);
    border: 1px solid var(--border-color);
    border-radius: 10px;
    padding: 12px;
    text-align: center;
}
.adm-fleet-num {
    font-family: 'Rajdhani', sans-serif;
    font-size: 1.55rem;
    font-weight: 700;
    line-height: 1.1;
}
.adm-fleet-lbl {
    font-size: 0.76rem;
    font-weight: 700;
    color: var(--text-muted);
    text-transform: uppercase;
    margin-top: 3px;
}
.adm-top-list {
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.adm-top-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 10px 12px;
    background: var(--input-bg);
    border: 1px solid var(--border-color);
    border-radius: 10px;
}
.adm-top-rank {
    width: 24px;
    height: 24px;
    border-radius: 7px;
    background: rgba(0, 210, 255, 0.14);
    color: #00d2ff;
    font-weight: 800;
    font-size: 0.78rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

/* Responsive Tables */
.table-responsive {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    border-radius: 14px;
}
.adm-compact-table {
    margin-top: 0 !important;
    font-size: 0.86rem;
}
.adm-compact-table th,
.adm-compact-table td {
    padding: 11px 12px;
}

/* Orders Section Toolbar & Filter Tabs */
.adm-orders-panel {
    background: var(--card-bg);
    border: 1px solid var(--border-color);
    border-radius: 16px;
    padding: 22px;
    box-shadow: var(--card-shadow);
}
.adm-status-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 16px;
}
.adm-tab-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 13px;
    border-radius: 999px;
    border: 1px solid var(--border-color);
    background: var(--input-bg);
    color: var(--text-muted);
    font-size: 0.82rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.18s ease;
}
.adm-tab-btn:hover {
    border-color: var(--border-hover);
    color: var(--text-color);
}
.adm-tab-btn.active {
    background: var(--btn-primary);
    color: #fff;
    border-color: transparent;
}
.adm-tab-count {
    padding: 1px 7px;
    border-radius: 999px;
    font-size: 0.74rem;
    background: rgba(255, 255, 255, 0.16);
}
.adm-tab-btn:not(.active) .adm-tab-count {
    background: var(--card-bg);
    color: var(--text-color);
}
.adm-orders-toolbar {
    display: grid;
    grid-template-columns: 2fr 1fr auto auto;
    gap: 10px;
    align-items: center;
    margin-bottom: 14px;
}
.adm-orders-toolbar input,
.adm-orders-toolbar select {
    margin: 0 !important;
    padding: 9px 12px;
    border-radius: 10px;
    font-size: 0.86rem;
    width: 100%;
}
.adm-orders-meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 12px;
    font-size: 0.85rem;
    color: var(--text-muted);
}

/* Orders Table Polish */
#adminOrdersTable {
    margin-top: 0 !important;
    font-size: 0.84rem;
    min-width: 980px;
}
#adminOrdersTable th,
#adminOrdersTable td {
    padding: 12px 10px;
    vertical-align: top;
}
.adm-gear-chip {
    display: inline-block;
    padding: 3px 8px;
    margin: 2px 3px 2px 0;
    border-radius: 6px;
    font-size: 0.75rem;
    font-weight: 600;
    background: var(--input-bg);
    border: 1px solid var(--border-color);
    color: var(--text-color);
}
.adm-city-pill {
    display: inline-block;
    margin-top: 4px;
    padding: 2px 8px;
    background: rgba(0, 210, 255, 0.12);
    border: 1px solid rgba(0, 210, 255, 0.3);
    border-radius: 5px;
    font-size: 0.74rem;
    font-weight: 700;
    color: #0284c7;
}
[data-theme="dark"] .adm-city-pill {
    color: #00f0ff;
}
.adm-status-select {
    padding: 6px 8px !important;
    margin: 0 !important;
    min-width: 124px;
    font-size: 0.8rem !important;
    border-radius: 8px !important;
}
.adm-detail-btn {
    margin-top: 6px;
    width: 100%;
    padding: 5px 8px;
    border-radius: 8px;
    border: 1px solid var(--border-color);
    background: var(--input-bg);
    color: var(--text-color);
    font-size: 0.76rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.18s ease;
}
.adm-detail-btn:hover {
    border-color: var(--border-hover);
    color: #00d2ff;
}

/* Status Badges */
.badge-confirmed {
    background: rgba(0, 210, 255, 0.14);
    color: #0284c7;
    border: 1px solid rgba(0, 210, 255, 0.35);
}
[data-theme="dark"] .badge-confirmed {
    color: #00f0ff;
}
.badge-delivered {
    background: rgba(16, 185, 129, 0.15);
    color: #10b981;
    border: 1px solid rgba(16, 185, 129, 0.35);
}
.badge-dispatched {
    background: rgba(139, 92, 246, 0.15);
    color: #8b5cf6;
    border: 1px solid rgba(139, 92, 246, 0.35);
}

/* Toast Notification */
.adm-toast {
    position: fixed;
    right: 22px;
    bottom: 22px;
    z-index: 10050;
    padding: 12px 18px;
    border-radius: 12px;
    font-size: 0.88rem;
    font-weight: 700;
    background: var(--card-bg);
    color: var(--text-color);
    border: 1px solid #10b981;
    box-shadow: 0 14px 32px rgba(0, 0, 0, 0.35);
    display: none;
    align-items: center;
    gap: 10px;
}
.adm-toast.show {
    display: flex;
}
.adm-toast.error {
    border-color: #ef4444;
    color: #ef4444;
}

/* Order Details Modal */
.adm-modal-overlay {
    position: fixed;
    inset: 0;
    z-index: 10040;
    background: rgba(0, 0, 0, 0.65);
    backdrop-filter: blur(5px);
    display: none;
    align-items: center;
    justify-content: center;
    padding: 16px;
}
.adm-modal-overlay.open {
    display: flex;
}
.adm-modal-box {
    background: var(--container-bg);
    border: 1px solid var(--border-color);
    border-radius: 18px;
    max-width: 680px;
    width: 100%;
    max-height: 88vh;
    overflow-y: auto;
    padding: 24px;
    box-shadow: 0 25px 60px rgba(0, 0, 0, 0.55);
    position: relative;
}
.adm-modal-close {
    position: absolute;
    top: 14px;
    right: 16px;
    background: var(--input-bg);
    border: 1px solid var(--border-color);
    color: var(--text-color);
    width: 32px;
    height: 32px;
    border-radius: 8px;
    font-size: 1.2rem;
    cursor: pointer;
    line-height: 1;
}
.adm-modal-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    margin: 14px 0;
}
.adm-modal-card {
    background: var(--input-bg);
    border: 1px solid var(--border-color);
    border-radius: 10px;
    padding: 12px 14px;
    font-size: 0.85rem;
}
.adm-modal-card h4 {
    margin: 0 0 6px;
    font-size: 0.76rem;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-muted);
}

@media (max-width: 1120px) {
    .adm-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .adm-two-col {
        grid-template-columns: 1fr;
    }
}
@media (max-width: 768px) {
    .adm-kpi-grid,
    .adm-period-strip,
    .adm-orders-toolbar,
    .adm-modal-grid {
        grid-template-columns: 1fr;
    }
    .adm-status-grid {
        grid-template-columns: 1fr;
    }
    .adm-chart-wrap {
        overflow-x: auto;
    }
    .adm-chart-col {
        min-width: 44px;
    }
}
</style>

<!-- TOP HEADER & QUICK NAVIGATION -->
<div class="adm-header">
    <div class="adm-header-title">
        <h2>Admin Dashboard & Analytics</h2>
        <p class="adm-subtitle">
            <span>Live store performance, hardware fleet utilization & order fulfillment</span>
            <?php if ($pending_cnt > 0): ?>
                <a href="#orders-section" class="adm-alert-pill" onclick="window.__admFilterStatus && window.__admFilterStatus('Pending')">
                    ⏳ <?php echo $pending_cnt; ?> Pending Order<?php echo $pending_cnt > 1 ? 's' : ''; ?> Need Attention
                </a>
            <?php endif; ?>
        </p>
    </div>
    <div class="adm-quick-actions">
        <a href="admin_gadgets.php" class="adm-action-btn primary">🕹️ Manage Gadgets</a>
        <a href="admin_hardware.php" class="adm-action-btn">🔧 Hardware Stock</a>
        <a href="admin_users.php" class="adm-action-btn">👥 Customers (<?php echo $total_customers; ?>)</a>
        <a href="#orders-section" class="adm-action-btn">📦 Orders (<?php echo $total_all_orders; ?>)</a>
    </div>
</div>

<!-- EXECUTIVE KPI SUMMARY ROW -->
<div class="adm-kpi-grid">
    <div class="adm-kpi-card" style="border-left: 4px solid #10b981;">
        <div class="adm-kpi-top">
            <span class="adm-kpi-label">Lifetime Net Revenue</span>
            <span class="adm-kpi-icon" style="background: rgba(16, 185, 129, 0.14); color: #10b981;">💰</span>
        </div>
        <div class="adm-kpi-value" style="color: #10b981;">₹<?php echo number_format($total_net_rev, 2); ?></div>
        <div class="adm-kpi-meta">
            <span><?php echo $total_valid_orders; ?> valid orders</span>
            <span>•</span>
            <span>AOV: <strong>₹<?php echo number_format($aov, 0); ?></strong></span>
        </div>
    </div>

    <div class="adm-kpi-card" style="border-left: 4px solid #00d2ff;">
        <div class="adm-kpi-top">
            <span class="adm-kpi-label">This Month</span>
            <span class="adm-kpi-icon" style="background: rgba(0, 210, 255, 0.14); color: #00d2ff;">🗓️</span>
        </div>
        <div class="adm-kpi-value" style="color: #00d2ff;">₹<?php echo number_format($month_rev, 2); ?></div>
        <div class="adm-kpi-meta">
            <span><?php echo $month_orders; ?> orders in <?php echo date('M Y'); ?></span>
            <span>•</span>
            <span>Today: <strong>₹<?php echo number_format($today_rev, 0); ?></strong></span>
        </div>
    </div>

    <div class="adm-kpi-card" style="border-left: 4px solid #8b5cf6;">
        <div class="adm-kpi-top">
            <span class="adm-kpi-label">Fleet Utilization</span>
            <span class="adm-kpi-icon" style="background: rgba(139, 92, 246, 0.14); color: #8b5cf6;">🎮</span>
        </div>
        <div class="adm-kpi-value" style="color: #8b5cf6;"><?php echo $rented_units; ?> / <?php echo $total_units; ?></div>
        <div class="adm-mini-progress">
            <div class="adm-mini-progress-fill" style="width: <?php echo min(100, $utilization_pct); ?>%;"></div>
        </div>
        <div class="adm-kpi-meta">
            <span><?php echo $utilization_pct; ?>% rented</span>
            <span>•</span>
            <span><?php echo $available_units; ?> ready</span>
            <?php if ($maintenance_units > 0): ?>
                <span>• <strong style="color:#f59e0b;"><?php echo $maintenance_units; ?> maint.</strong></span>
            <?php endif; ?>
        </div>
    </div>

    <div class="adm-kpi-card" style="border-left: 4px solid #3b82f6;">
        <div class="adm-kpi-top">
            <span class="adm-kpi-label">Storefront & Customers</span>
            <span class="adm-kpi-icon" style="background: rgba(59, 130, 246, 0.14); color: #3b82f6;">👥</span>
        </div>
        <div class="adm-kpi-value" style="color: #3b82f6;"><?php echo $total_customers; ?></div>
        <div class="adm-kpi-meta">
            <span><?php echo $verified_customers; ?> verified</span>
            <?php if ($pending_customers > 0): ?>
                <span>• <a href="admin_users.php" style="color:#f59e0b; font-weight:700; text-decoration:none;"><?php echo $pending_customers; ?> unverified</a></span>
            <?php endif; ?>
            <span>•</span>
            <span><?php echo $total_gadgets; ?> catalog items</span>
        </div>
    </div>
</div>

<!-- ANALYTICS ROW: REVENUE STATUS + MONTHLY TREND -->
<div class="adm-two-col">
    <!-- Left: Revenue by Order Status & Time Periods -->
    <div class="adm-panel" id="status-revenue">
        <div class="adm-panel-head">
            <h3><span>🏷️</span> Revenue Breakdown</h3>
            <span class="adm-panel-sub">Gross volume: ₹<?php echo number_format($gross_volume, 2); ?></span>
        </div>

        <div class="adm-status-grid">
            <div class="adm-status-box" style="border-left: 3px solid #10b981;">
                <div class="adm-status-box-title" style="color: #10b981;">✅ Realized Revenue</div>
                <div class="adm-status-box-val" style="color: #10b981;">₹<?php echo number_format($realized_rev, 2); ?></div>
                <div class="adm-status-box-meta"><?php echo $realized_cnt; ?> orders (Delivered & Returned)</div>
            </div>
            <div class="adm-status-box" style="border-left: 3px solid #3b82f6;">
                <div class="adm-status-box-title" style="color: #3b82f6;">🚚 Active / In-Progress</div>
                <div class="adm-status-box-val" style="color: #3b82f6;">₹<?php echo number_format($inprogress_rev, 2); ?></div>
                <div class="adm-status-box-meta"><?php echo $inprogress_cnt; ?> orders (Confirmed & Dispatched)</div>
            </div>
            <div class="adm-status-box" style="border-left: 3px solid #f59e0b;">
                <div class="adm-status-box-title" style="color: #f59e0b;">⏳ Pending Verification</div>
                <div class="adm-status-box-val" style="color: #f59e0b;">₹<?php echo number_format($pending_rev, 2); ?></div>
                <div class="adm-status-box-meta"><?php echo $pending_cnt; ?> orders awaiting confirmation</div>
            </div>
            <div class="adm-status-box" style="border-left: 3px solid #ef4444;">
                <div class="adm-status-box-title" style="color: #ef4444;">❌ Cancelled / Lost</div>
                <div class="adm-status-box-val" style="color: #ef4444;">₹<?php echo number_format($cancelled_rev, 2); ?></div>
                <div class="adm-status-box-meta"><?php echo $cancelled_cnt; ?> cancelled orders</div>
            </div>
        </div>

        <div class="revenue-bar-track" style="margin-bottom: 10px;">
            <?php if ($gross_volume > 0): ?>
                <?php if ($pct_realized > 0): ?><div class="revenue-bar-segment" style="width: <?php echo $pct_realized; ?>%; background: #10b981;" title="Realized: <?php echo $pct_realized; ?>%"></div><?php endif; ?>
                <?php if ($pct_inprogress > 0): ?><div class="revenue-bar-segment" style="width: <?php echo $pct_inprogress; ?>%; background: #3b82f6;" title="In-Progress: <?php echo $pct_inprogress; ?>%"></div><?php endif; ?>
                <?php if ($pct_pending > 0): ?><div class="revenue-bar-segment" style="width: <?php echo $pct_pending; ?>%; background: #f59e0b;" title="Pending: <?php echo $pct_pending; ?>%"></div><?php endif; ?>
                <?php if ($pct_cancelled > 0): ?><div class="revenue-bar-segment" style="width: <?php echo $pct_cancelled; ?>%; background: #ef4444;" title="Cancelled: <?php echo $pct_cancelled; ?>%"></div><?php endif; ?>
            <?php else: ?>
                <div class="revenue-bar-segment" style="width: 100%; background: rgba(148, 163, 184, 0.3);"></div>
            <?php endif; ?>
        </div>
        <div class="revenue-bar-legend">
            <span class="legend-item"><span class="legend-dot" style="background: #10b981;"></span> Realized (<?php echo $pct_realized; ?>%)</span>
            <span class="legend-item"><span class="legend-dot" style="background: #3b82f6;"></span> In-Progress (<?php echo $pct_inprogress; ?>%)</span>
            <span class="legend-item"><span class="legend-dot" style="background: #f59e0b;"></span> Pending (<?php echo $pct_pending; ?>%)</span>
            <span class="legend-item"><span class="legend-dot" style="background: #ef4444;"></span> Cancelled (<?php echo $pct_cancelled; ?>%)</span>
        </div>

        <div class="adm-period-strip" id="time-revenue">
            <div class="adm-period-item">
                <div class="adm-period-label">Today</div>
                <div class="adm-period-val">₹<?php echo number_format($today_rev, 0); ?></div>
                <div class="adm-period-orders"><?php echo $today_orders; ?> orders</div>
            </div>
            <div class="adm-period-item">
                <div class="adm-period-label">This Week</div>
                <div class="adm-period-val">₹<?php echo number_format($week_rev, 0); ?></div>
                <div class="adm-period-orders"><?php echo $week_orders; ?> orders</div>
            </div>
            <div class="adm-period-item">
                <div class="adm-period-label">This Month</div>
                <div class="adm-period-val" style="color: #00d2ff;">₹<?php echo number_format($month_rev, 0); ?></div>
                <div class="adm-period-orders"><?php echo $month_orders; ?> orders</div>
            </div>
            <div class="adm-period-item">
                <div class="adm-period-label">All-Time Net</div>
                <div class="adm-period-val" style="color: #10b981;">₹<?php echo number_format($total_net_rev, 0); ?></div>
                <div class="adm-period-orders"><?php echo $total_items; ?> units</div>
            </div>
        </div>
    </div>

    <!-- Right: Monthly Revenue Trend (Chart + Table Toggle) -->
    <div class="adm-panel" id="monthly-history">
        <div class="adm-panel-head">
            <h3><span>📈</span> Monthly Performance</h3>
            <div class="adm-seg-tabs" role="tablist">
                <button type="button" class="adm-seg-btn active" data-monthly-view="chart">Chart</button>
                <button type="button" class="adm-seg-btn" data-monthly-view="table">Table</button>
            </div>
        </div>

        <?php if (empty($revenue_history)): ?>
            <p style="color: var(--text-muted); text-align: center; padding: 40px 10px;">
                No revenue history recorded yet. Monthly analytics will appear once bookings are placed.
            </p>
        <?php else: ?>
            <div id="monthlyChartPane">
                <div class="adm-chart-wrap">
                    <?php foreach ($chart_months as $cm):
                        $m_rev = (float)$cm['net_revenue'];
                        $bar_pct = $max_month_rev > 0 ? max(5, round(($m_rev / $max_month_rev) * 100, 1)) : 5;
                        $short_amt = $m_rev >= 1000 ? '₹' . number_format($m_rev / 1000, 1) . 'k' : '₹' . number_format($m_rev, 0);
                    ?>
                    <div class="adm-chart-col" title="<?php echo htmlspecialchars($cm['month_name']); ?>: ₹<?php echo number_format($m_rev, 2); ?> (<?php echo (int)$cm['active_orders']; ?> active, <?php echo (int)$cm['cancelled_count']; ?> cancelled)">
                        <span class="adm-chart-val"><?php echo $short_amt; ?></span>
                        <div class="adm-chart-bar-track">
                            <div class="adm-chart-bar" style="height: <?php echo $bar_pct; ?>%;"></div>
                        </div>
                        <span class="adm-chart-label"><?php echo htmlspecialchars($cm['short_label']); ?></span>
                        <span class="adm-chart-orders"><?php echo (int)$cm['active_orders']; ?> ord</span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <p class="adm-panel-sub" style="margin: 10px 0 0;">
                    Showing up to last <?php echo count($chart_months); ?> months (net revenue excluding cancelled orders).
                </p>
            </div>

            <div id="monthlyTablePane" style="display: none;">
                <div class="table-responsive" style="max-height: 265px; overflow-y: auto;">
                    <table class="adm-compact-table">
                        <thead>
                            <tr>
                                <th>Month</th>
                                <th>Orders</th>
                                <th>Active</th>
                                <th>Cancelled</th>
                                <th>Net Revenue</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($revenue_history as $rh): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($rh['month_name']); ?></strong></td>
                                <td><?php echo (int)$rh['total_orders']; ?></td>
                                <td><span class="badge badge-success"><?php echo (int)$rh['active_orders']; ?></span></td>
                                <td>
                                    <?php if ((int)$rh['cancelled_count'] > 0): ?>
                                        <span class="badge badge-danger"><?php echo (int)$rh['cancelled_count']; ?></span>
                                    <?php else: ?>
                                        <span style="color: var(--text-muted);">0</span>
                                    <?php endif; ?>
                                </td>
                                <td><strong style="color: #10b981;">₹<?php echo number_format((float)$rh['net_revenue'], 2); ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- OPERATIONS ROW: CATEGORY REVENUE + TOP GEAR & FLEET HEALTH -->
<div class="adm-two-col">
    <!-- Category Breakdown -->
    <div class="adm-panel" id="category-revenue">
        <div class="adm-panel-head">
            <h3><span>🎮</span> Revenue by Category</h3>
            <span class="adm-panel-sub"><?php echo count($categories_rev); ?> categories</span>
        </div>

        <div class="table-responsive">
            <table class="adm-compact-table">
                <thead>
                    <tr>
                        <th>Category</th>
                        <th>Units</th>
                        <th>Revenue</th>
                        <th>Share</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $share_base = $total_cat_rev > 0 ? $total_cat_rev : $total_net_rev;
                foreach ($categories_rev as $cat):
                    $cat_amount = (float)$cat['category_revenue'];
                    $cat_share = $share_base > 0 ? min(100, round(($cat_amount / $share_base) * 100, 1)) : 0;
                ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars(ucwords($cat['category_name'])); ?></strong></td>
                        <td><span class="badge badge-secondary"><?php echo (int)$cat['units_rented']; ?></span></td>
                        <td><strong style="color: #10b981;">₹<?php echo number_format($cat_amount, 2); ?></strong></td>
                        <td style="min-width: 130px;">
                            <div class="cat-progress-track" style="max-width: 85px;">
                                <div class="cat-progress-fill" style="width: <?php echo $cat_share; ?>%;"></div>
                            </div>
                            <span style="font-size: 0.8rem; font-weight: 700;"><?php echo $cat_share; ?>%</span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Fleet Health & Top Performing Gear -->
    <div class="adm-panel">
        <div class="adm-panel-head">
            <h3><span>🏆</span> Hardware Fleet & Top Gear</h3>
            <a href="admin_hardware.php" style="font-size: 0.82rem; font-weight: 700; color: #00d2ff; text-decoration: none;">Manage Units &rarr;</a>
        </div>

        <div class="adm-fleet-pills">
            <div class="adm-fleet-pill">
                <div class="adm-fleet-num" style="color: #10b981;"><?php echo $available_units; ?></div>
                <div class="adm-fleet-lbl">Available</div>
            </div>
            <div class="adm-fleet-pill">
                <div class="adm-fleet-num" style="color: #3b82f6;"><?php echo $rented_units; ?></div>
                <div class="adm-fleet-lbl">Rented Out</div>
            </div>
            <div class="adm-fleet-pill">
                <div class="adm-fleet-num" style="color: #f59e0b;"><?php echo $maintenance_units; ?></div>
                <div class="adm-fleet-lbl">Maintenance</div>
            </div>
        </div>

        <?php if (empty($top_gadgets)): ?>
            <p style="color: var(--text-muted); font-size: 0.88rem; text-align: center; padding: 18px 0;">
                No completed or active gadget rentals recorded yet.
            </p>
        <?php else: ?>
            <div class="adm-top-list">
                <?php foreach ($top_gadgets as $idx => $tg): ?>
                <div class="adm-top-item">
                    <div style="display: flex; align-items: center; gap: 10px; min-width: 0;">
                        <span class="adm-top-rank">#<?php echo $idx + 1; ?></span>
                        <div style="min-width: 0;">
                            <a href="gadget_details.php?id=<?php echo (int)$tg['id']; ?>" target="_blank" style="color: var(--text-color); font-weight: 700; font-size: 0.88rem; text-decoration: none; display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                <?php echo htmlspecialchars($tg['title']); ?>
                            </a>
                            <span style="font-size: 0.76rem; color: var(--text-muted);">
                                <?php echo htmlspecialchars(ucwords($tg['category_name'] ?? 'Gear')); ?> • <?php echo (int)$tg['rental_count']; ?> rental<?php echo (int)$tg['rental_count'] !== 1 ? 's' : ''; ?>
                            </span>
                        </div>
                    </div>
                    <strong style="color: #10b981; font-size: 0.92rem; white-space: nowrap;">₹<?php echo number_format((float)$tg['total_revenue'], 0); ?></strong>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- CUSTOMER BOOKINGS & ORDER MANAGEMENT -->
<div class="adm-orders-panel" id="orders-section">
    <div class="adm-panel-head">
        <div>
            <h3><span>📦</span> Customer Bookings & Orders</h3>
            <span class="adm-panel-sub">Filter, inspect rented gear, and update live dispatch statuses</span>
        </div>
        <button type="button" id="admExportCsvBtn" class="adm-action-btn" style="padding: 7px 12px; font-size: 0.8rem;">
            ⬇️ Export Filtered CSV
        </button>
    </div>

    <!-- Status Tabs -->
    <div class="adm-status-tabs" id="admStatusTabs">
        <?php foreach ($status_counts as $s_name => $s_cnt): ?>
            <button type="button" class="adm-tab-btn <?php echo $s_name === 'All' ? 'active' : ''; ?>" data-status-filter="<?php echo htmlspecialchars($s_name); ?>">
                <span><?php echo htmlspecialchars($s_name); ?></span>
                <span class="adm-tab-count"><?php echo $s_cnt; ?></span>
            </button>
        <?php endforeach; ?>
    </div>

    <!-- Search & Payment Filters -->
    <div class="adm-orders-toolbar">
        <input type="text" id="admOrderSearch" placeholder="Search by Booking ID, customer name, email, phone, city, or gadget...">
        <select id="admPaymentFilter">
            <option value="all">All Payment Methods</option>
            <option value="razorpay">Razorpay</option>
            <option value="upi">UPI</option>
        </select>
        <button type="button" id="admResetOrdersBtn" class="adm-action-btn" style="justify-content: center;">Reset</button>
    </div>

    <div class="adm-orders-meta">
        <span id="admOrderCountMeta">Showing <strong><?php echo count($bookings); ?></strong> of <strong><?php echo count($bookings); ?></strong> bookings</span>
        <span style="font-size: 0.8rem;">Tip: Setting status to <strong>Returned</strong> or <strong>Cancelled</strong> automatically frees assigned hardware units.</span>
    </div>

    <?php if (empty($bookings)): ?>
        <p style="color: var(--text-muted); text-align: center; padding: 30px 0;">No bookings found.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table id="adminOrdersTable">
                <thead>
                    <tr>
                        <th>Booking</th>
                        <th>Customer</th>
                        <th>Rented Gear</th>
                        <th>Delivery & City</th>
                        <th>Rental Dates</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($bookings as $b):
                    $b_pk = (int)$b['id'];
                    $st = $b['status'];
                    $badge_class = 'badge-pending';
                    if ($st === 'Confirmed') $badge_class = 'badge-confirmed';
                    elseif ($st === 'Delivered') $badge_class = 'badge-delivered';
                    elseif ($st === 'Cancelled') $badge_class = 'badge-cancelled';
                    elseif ($st === 'Dispatched') $badge_class = 'badge-dispatched';
                    elseif ($st === 'Returned') $badge_class = 'badge-returned';

                    $items = $booking_items_map[$b_pk] ?? [];
                    $gear_names = [];
                    foreach ($items as $it) {
                        $gear_names[] = $it['gadget_title'] . ' (' . $it['serial_number'] . ')';
                    }
                    $pay_method_raw = strtolower($b['payment_method'] ?? 'razorpay');
                    $pay_method_key = ($pay_method_raw === 'razorpay') ? 'razorpay' : 'upi';

                    $search_blob = strtolower(
                        $b['booking_id'] . ' ' .
                        $b['user_name'] . ' ' .
                        $b['user_email'] . ' ' .
                        ($b['user_phone'] ?? '') . ' ' .
                        $b['city'] . ' ' .
                        $b['delivery_address'] . ' ' .
                        implode(' ', $gear_names)
                    );

                    $modal_payload = [
                        'id' => $b_pk,
                        'booking_id' => $b['booking_id'],
                        'created_at' => date('d M Y, h:i A', strtotime($b['created_at'])),
                        'user_name' => $b['user_name'],
                        'user_email' => $b['user_email'],
                        'user_phone' => $b['user_phone'] ?? '',
                        'delivery_address' => $b['delivery_address'],
                        'city' => $b['city'],
                        'delivery_date' => $b['delivery_date'],
                        'return_date' => $b['return_date'],
                        'total_days' => (int)($b['total_days'] ?? 0),
                        'total_amount' => number_format((float)$b['total_amount'], 2),
                        'payment_method' => $pay_method_key === 'razorpay' ? 'Razorpay' : 'UPI',
                        'payment_id' => $b['payment_id'] ?? '',
                        'status' => $st,
                        'items' => array_map(function($it) {
                            return [
                                'title' => $it['gadget_title'],
                                'serial' => $it['serial_number'],
                                'category' => ucwords($it['category_name'] ?? 'Gear'),
                                'price_per_day' => number_format((float)$it['price_per_day'], 2),
                            ];
                        }, $items),
                    ];
                ?>
                    <tr class="adm-order-row"
                        data-status="<?php echo htmlspecialchars($st); ?>"
                        data-payment="<?php echo htmlspecialchars($pay_method_key); ?>"
                        data-search="<?php echo htmlspecialchars($search_blob); ?>"
                        data-csv-id="<?php echo htmlspecialchars($b['booking_id']); ?>"
                        data-csv-date="<?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($b['created_at']))); ?>"
                        data-csv-customer="<?php echo htmlspecialchars($b['user_name']); ?>"
                        data-csv-email="<?php echo htmlspecialchars($b['user_email']); ?>"
                        data-csv-city="<?php echo htmlspecialchars($b['city']); ?>"
                        data-csv-amount="<?php echo htmlspecialchars((string)$b['total_amount']); ?>"
                        data-csv-status="<?php echo htmlspecialchars($st); ?>"
                        data-detail="<?php echo htmlspecialchars(json_encode($modal_payload), ENT_QUOTES, 'UTF-8'); ?>">
                        <td>
                            <strong style="font-family: monospace; color: #00d2ff;"><?php echo htmlspecialchars($b['booking_id']); ?></strong><br>
                            <small style="color: var(--text-muted);"><?php echo date('d M Y, h:i A', strtotime($b['created_at'])); ?></small>
                        </td>
                        <td>
                            <strong><?php echo htmlspecialchars($b['user_name']); ?></strong><br>
                            <small style="color: var(--text-muted);"><?php echo htmlspecialchars($b['user_email']); ?></small>
                            <?php if (!empty($b['user_phone'])): ?>
                                <br><small style="color: var(--text-muted);">📞 <?php echo htmlspecialchars($b['user_phone']); ?></small>
                            <?php endif; ?>
                        </td>
                        <td style="min-width: 170px;">
                            <?php if (empty($items)): ?>
                                <span style="color: var(--text-muted); font-size: 0.8rem;">—</span>
                            <?php else: ?>
                                <?php foreach ($items as $it): ?>
                                    <span class="adm-gear-chip" title="Serial: <?php echo htmlspecialchars($it['serial_number']); ?>">
                                        <?php echo htmlspecialchars($it['gadget_title']); ?>
                                    </span>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="max-width: 220px; font-size: 0.8rem; line-height: 1.4;">
                                <span title="<?php echo htmlspecialchars($b['delivery_address']); ?>">
                                    <?php
                                    $addr = $b['delivery_address'];
                                    echo htmlspecialchars(strlen($addr) > 65 ? substr($addr, 0, 65) . '...' : $addr);
                                    ?>
                                </span><br>
                                <span class="adm-city-pill">📍 <?php echo htmlspecialchars($b['city']); ?></span>
                            </div>
                        </td>
                        <td style="white-space: nowrap;">
                            <?php echo htmlspecialchars($b['delivery_date']); ?><br>
                            <small style="color: var(--text-muted);">to <?php echo htmlspecialchars($b['return_date']); ?></small>
                            <?php if (!empty($b['total_days'])): ?>
                                <br><small style="color: var(--text-muted);">(<?php echo (int)$b['total_days']; ?> days)</small>
                            <?php endif; ?>
                        </td>
                        <td style="white-space: nowrap;">
                            <strong style="color: var(--text-color);">₹<?php echo number_format((float)$b['total_amount'], 2); ?></strong><br>
                            <small style="color: #10b981; font-weight: 700;">💳 <?php echo $pay_method_key === 'razorpay' ? 'Razorpay' : 'UPI'; ?></small>
                            <?php if (!empty($b['payment_id'])): ?>
                                <br><span style="font-size: 0.72rem; font-family: monospace; color: var(--text-muted);"><?php echo htmlspecialchars($b['payment_id']); ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge <?php echo $badge_class; ?>"><?php echo htmlspecialchars($st); ?></span>
                        </td>
                        <td>
                            <form action="admin_update_order.php" method="POST" class="adm-order-status-form" data-booking-code="<?php echo htmlspecialchars($b['booking_id']); ?>" style="margin: 0;">
                                <input type="hidden" name="booking_id" value="<?php echo $b_pk; ?>">
                                <select name="status" class="adm-status-select" aria-label="Update status for <?php echo htmlspecialchars($b['booking_id']); ?>">
                                    <option value="Pending" <?php echo $st === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="Confirmed" <?php echo $st === 'Confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                                    <option value="Dispatched" <?php echo $st === 'Dispatched' ? 'selected' : ''; ?>>Dispatched</option>
                                    <option value="Delivered" <?php echo $st === 'Delivered' ? 'selected' : ''; ?>>Delivered</option>
                                    <option value="Returned" <?php echo $st === 'Returned' ? 'selected' : ''; ?>>Returned</option>
                                    <option value="Cancelled" <?php echo $st === 'Cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                </select>
                            </form>
                            <button type="button" class="adm-detail-btn" onclick="window.__admOpenOrderModal(this)">View Details</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr id="admNoOrdersRow" style="display: none;">
                    <td colspan="8" style="text-align: center; padding: 28px; color: var(--text-muted);">
                        No matching bookings found. Try adjusting your status tab or search query.
                    </td>
                </tr>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- ORDER DETAILS MODAL -->
<div class="adm-modal-overlay" id="admOrderModal" role="dialog" aria-modal="true" aria-labelledby="admModalTitle">
    <div class="adm-modal-box">
        <button type="button" class="adm-modal-close" id="admModalCloseBtn" aria-label="Close modal">&times;</button>
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding-right: 36px;">
            <h3 id="admModalTitle" style="margin: 0; font-family: monospace; color: #00d2ff;">Booking</h3>
            <span id="admModalStatusBadge" class="badge"></span>
        </div>
        <p id="admModalDate" style="margin: 4px 0 0; font-size: 0.82rem; color: var(--text-muted);"></p>

        <div class="adm-modal-grid">
            <div class="adm-modal-card">
                <h4>Customer</h4>
                <div id="admModalCustomer"></div>
            </div>
            <div class="adm-modal-card">
                <h4>Delivery & Rental Window</h4>
                <div id="admModalDelivery"></div>
            </div>
        </div>

        <div class="adm-modal-card" style="margin-bottom: 14px;">
            <h4>Rented Hardware Items</h4>
            <div id="admModalItems"></div>
        </div>

        <div class="adm-modal-card" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 14px;">
            <div id="admModalPayment"></div>
            <div style="font-family: 'Rajdhani', sans-serif; font-size: 1.5rem; font-weight: 700; color: #10b981;" id="admModalTotal"></div>
        </div>

        <form action="admin_update_order.php" method="POST" id="admModalStatusForm" class="adm-modal-card" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin: 0;">
            <input type="hidden" name="booking_id" id="admModalBookingId" value="">
            <div style="font-weight: 700; font-size: 0.85rem;">Quick Status Update</div>
            <div style="display: flex; gap: 8px; align-items: center;">
                <select name="status" id="admModalStatusSelect" class="adm-status-select" style="min-width: 150px;">
                    <option value="Pending">Pending</option>
                    <option value="Confirmed">Confirmed</option>
                    <option value="Dispatched">Dispatched</option>
                    <option value="Delivered">Delivered</option>
                    <option value="Returned">Returned</option>
                    <option value="Cancelled">Cancelled</option>
                </select>
                <button type="submit" class="adm-action-btn primary" style="padding: 7px 14px;">Update</button>
            </div>
        </form>
    </div>
</div>

<!-- TOAST NOTIFICATION -->
<div class="adm-toast" id="admToast"></div>

<script>
(function() {
    // Persistent filter/toast state across AJAX updates
    window.__admState = window.__admState || {
        statusFilter: 'All',
        searchQuery: '',
        paymentFilter: 'all',
        pendingToast: null
    };

    const segBtns = document.querySelectorAll('[data-monthly-view]');
    const chartPane = document.getElementById('monthlyChartPane');
    const tablePane = document.getElementById('monthlyTablePane');

    segBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            const view = this.getAttribute('data-monthly-view');
            segBtns.forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            if (chartPane && tablePane) {
                chartPane.style.display = view === 'chart' ? 'block' : 'none';
                tablePane.style.display = view === 'table' ? 'block' : 'none';
            }
        });
    });

    const tabBtns = document.querySelectorAll('#admStatusTabs .adm-tab-btn');
    const searchInput = document.getElementById('admOrderSearch');
    const paymentSelect = document.getElementById('admPaymentFilter');
    const resetBtn = document.getElementById('admResetOrdersBtn');
    const exportBtn = document.getElementById('admExportCsvBtn');
    const orderRows = document.querySelectorAll('.adm-order-row');
    const noOrdersRow = document.getElementById('admNoOrdersRow');
    const countMeta = document.getElementById('admOrderCountMeta');
    const toastEl = document.getElementById('admToast');

    function showToast(msg, isError) {
        if (!toastEl) return;
        toastEl.textContent = (isError ? '⚠️ ' : '✓ ') + msg;
        toastEl.classList.toggle('error', !!isError);
        toastEl.classList.add('show');
        clearTimeout(window.__admToastTimer);
        window.__admToastTimer = setTimeout(() => {
            toastEl.classList.remove('show');
        }, 3500);
    }

    if (window.__admState.pendingToast) {
        showToast(window.__admState.pendingToast.msg, window.__admState.pendingToast.isError);
        window.__admState.pendingToast = null;
    }

    function applyOrderFilters() {
        const st = window.__admState.statusFilter || 'All';
        const q = (window.__admState.searchQuery || '').trim().toLowerCase();
        const pay = window.__admState.paymentFilter || 'all';
        let visible = 0;

        orderRows.forEach(row => {
            const rStatus = row.getAttribute('data-status') || '';
            const rPay = row.getAttribute('data-payment') || '';
            const rSearch = row.getAttribute('data-search') || '';

            const matchStatus = (st === 'All' || rStatus === st);
            const matchPay = (pay === 'all' || rPay === pay);
            const matchQuery = (!q || rSearch.includes(q));

            if (matchStatus && matchPay && matchQuery) {
                row.style.display = '';
                visible++;
            } else {
                row.style.display = 'none';
            }
        });

        if (noOrdersRow) {
            noOrdersRow.style.display = (orderRows.length > 0 && visible === 0) ? '' : 'none';
        }
        if (countMeta) {
            countMeta.innerHTML = 'Showing <strong>' + visible + '</strong> of <strong>' + orderRows.length + '</strong> bookings';
        }
    }

    window.__admFilterStatus = function(statusName) {
        window.__admState.statusFilter = statusName || 'All';
        tabBtns.forEach(b => {
            b.classList.toggle('active', b.getAttribute('data-status-filter') === window.__admState.statusFilter);
        });
        applyOrderFilters();
    };

    // Restore saved filters after reload/AJAX refresh
    if (searchInput) searchInput.value = window.__admState.searchQuery || '';
    if (paymentSelect) paymentSelect.value = window.__admState.paymentFilter || 'all';
    tabBtns.forEach(b => {
        b.classList.toggle('active', b.getAttribute('data-status-filter') === window.__admState.statusFilter);
        b.addEventListener('click', function() {
            window.__admFilterStatus(this.getAttribute('data-status-filter'));
        });
    });
    applyOrderFilters();

    if (searchInput) {
        searchInput.addEventListener('input', function() {
            window.__admState.searchQuery = this.value;
            applyOrderFilters();
        });
    }
    if (paymentSelect) {
        paymentSelect.addEventListener('change', function() {
            window.__admState.paymentFilter = this.value;
            applyOrderFilters();
        });
    }
    if (resetBtn) {
        resetBtn.addEventListener('click', function() {
            window.__admState.statusFilter = 'All';
            window.__admState.searchQuery = '';
            window.__admState.paymentFilter = 'all';
            if (searchInput) searchInput.value = '';
            if (paymentSelect) paymentSelect.value = 'all';
            window.__admFilterStatus('All');
        });
    }

    // Export currently visible orders to CSV
    if (exportBtn) {
        exportBtn.addEventListener('click', function() {
            const lines = [['Booking ID', 'Order Date', 'Customer', 'Email', 'City', 'Amount (INR)', 'Status'].join(',')];
            orderRows.forEach(row => {
                if (row.style.display === 'none') return;
                const vals = [
                    row.getAttribute('data-csv-id') || '',
                    row.getAttribute('data-csv-date') || '',
                    row.getAttribute('data-csv-customer') || '',
                    row.getAttribute('data-csv-email') || '',
                    row.getAttribute('data-csv-city') || '',
                    row.getAttribute('data-csv-amount') || '',
                    row.getAttribute('data-csv-status') || ''
                ].map(v => '"' + String(v).replace(/"/g, '""') + '"');
                lines.push(vals.join(','));
            });
            const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'onyxplay_bookings_' + new Date().toISOString().slice(0, 10) + '.csv';
            document.body.appendChild(a);
            a.click();
            a.remove();
            URL.revokeObjectURL(url);
            showToast('Exported visible bookings to CSV');
        });
    }

    // Smooth AJAX status update helper (keeps scroll & active filters; falls back to normal POST)
    async function submitOrderStatusForm(form, bCode, newStatus, controlToDisable) {
        if (!form || !newStatus) return;
        if (controlToDisable) controlToDisable.disabled = true;
        const formData = new FormData(form);
        formData.set('status', newStatus);

        try {
            const resp = await fetch(form.getAttribute('action'), {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            });
            if (!resp.ok) throw new Error('Request failed');

            const html = await resp.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const newContainer = doc.getElementById('spaContainer');
            const curContainer = document.getElementById('spaContainer');

            if (!newContainer || !curContainer) {
                window.location.reload();
                return;
            }

            const scrollY = window.scrollY;
            window.__admState.pendingToast = {
                msg: bCode + ' updated to ' + newStatus,
                isError: false
            };
            curContainer.innerHTML = newContainer.innerHTML;

            const scripts = Array.from(curContainer.querySelectorAll('script'));
            for (const oldScript of scripts) {
                const s = document.createElement('script');
                s.textContent = oldScript.textContent;
                oldScript.parentNode.replaceChild(s, oldScript);
            }
            window.scrollTo(0, scrollY);
        } catch (err) {
            if (controlToDisable) controlToDisable.disabled = false;
            form.submit();
        }
    }

    document.querySelectorAll('.adm-order-status-form select[name="status"]').forEach(select => {
        select.addEventListener('change', function() {
            const form = this.closest('form');
            const bCode = form.getAttribute('data-booking-code') || 'Order';
            submitOrderStatusForm(form, bCode, this.value, this);
        });
    });

    // Order Details Modal
    const modal = document.getElementById('admOrderModal');
    const modalCloseBtn = document.getElementById('admModalCloseBtn');
    const modalStatusForm = document.getElementById('admModalStatusForm');

    if (modalStatusForm) {
        modalStatusForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const sel = document.getElementById('admModalStatusSelect');
            const bCode = document.getElementById('admModalTitle')?.textContent || 'Order';
            const submitBtn = this.querySelector('button[type="submit"]');
            if (modal) modal.classList.remove('open');
            submitOrderStatusForm(this, bCode, sel ? sel.value : '', submitBtn);
        });
    }

    function closeOrderModal() {
        if (modal) modal.classList.remove('open');
    }

    if (modalCloseBtn) modalCloseBtn.addEventListener('click', closeOrderModal);
    if (modal) {
        modal.addEventListener('click', function(e) {
            if (e.target === modal) closeOrderModal();
        });
    }
    if (!window.__admModalKeyBound) {
        window.__admModalKeyBound = true;
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const m = document.getElementById('admOrderModal');
                if (m) m.classList.remove('open');
            }
        });
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    window.__admOpenOrderModal = function(btn) {
        const row = btn.closest('tr');
        if (!row || !modal) return;
        let data;
        try {
            data = JSON.parse(row.getAttribute('data-detail') || '{}');
        } catch (e) {
            return;
        }

        document.getElementById('admModalTitle').textContent = data.booking_id || 'Booking';
        document.getElementById('admModalDate').textContent = 'Placed on ' + (data.created_at || '');

        const st = data.status || 'Pending';
        const badge = document.getElementById('admModalStatusBadge');
        badge.textContent = st;
        badge.className = 'badge badge-' + st.toLowerCase();

        document.getElementById('admModalCustomer').innerHTML =
            '<strong>' + escapeHtml(data.user_name) + '</strong><br>' +
            '<span>' + escapeHtml(data.user_email) + '</span>' +
            (data.user_phone ? '<br><span>📞 ' + escapeHtml(data.user_phone) + '</span>' : '');

        document.getElementById('admModalDelivery').innerHTML =
            '<strong>📍 ' + escapeHtml(data.city) + '</strong><br>' +
            '<span>' + escapeHtml(data.delivery_address) + '</span><br>' +
            '<span style="color: var(--text-muted);">📅 ' + escapeHtml(data.delivery_date) + ' → ' + escapeHtml(data.return_date) +
            ' (' + escapeHtml(data.total_days) + ' days)</span>';

        const items = Array.isArray(data.items) ? data.items : [];
        const itemsEl = document.getElementById('admModalItems');
        if (items.length === 0) {
            itemsEl.innerHTML = '<span style="color: var(--text-muted);">No hardware items linked.</span>';
        } else {
            itemsEl.innerHTML = items.map(it =>
                '<div style="display:flex; justify-content:space-between; gap:10px; padding:6px 0; border-bottom:1px solid var(--border-color);">' +
                    '<div><strong>' + escapeHtml(it.title) + '</strong> <small style="color:var(--text-muted);">(' + escapeHtml(it.category) + ' • SN: ' + escapeHtml(it.serial) + ')</small></div>' +
                    '<div style="white-space:nowrap;">₹' + escapeHtml(it.price_per_day) + '/day</div>' +
                '</div>'
            ).join('');
        }

        document.getElementById('admModalPayment').innerHTML =
            '<strong>💳 ' + escapeHtml(data.payment_method) + '</strong>' +
            (data.payment_id ? '<br><small style="font-family:monospace; color:var(--text-muted);">' + escapeHtml(data.payment_id) + '</small>' : '');
        document.getElementById('admModalTotal').textContent = '₹' + (data.total_amount || '0.00');

        const modalBidInput = document.getElementById('admModalBookingId');
        const modalStatusSelect = document.getElementById('admModalStatusSelect');
        if (modalBidInput) modalBidInput.value = data.id || '';
        if (modalStatusSelect) modalStatusSelect.value = st;

        modal.classList.add('open');
    };
})();
</script>

<?php require 'footer.php'; ?>
