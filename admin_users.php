<?php
require 'db.php';
if (!isAdmin()) redirect('index.php');

$is_ajax = isset($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest' && $_SERVER['REQUEST_METHOD'] === 'POST');

function ensureDeletedUsersTable($conn) {
    $sql = "CREATE TABLE IF NOT EXISTS `deleted_users` (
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
    )";
    mysqli_query($conn, $sql);
}

function archiveUserRecord($conn, $user_id, $action_type, $total_bookings) {
    $user_id = (int)$user_id;
    $total_bookings = (int)$total_bookings;
    $action_type = ($action_type === 'deleted') ? 'deleted' : 'deactivated';

    $u_res = mysqli_query($conn, "SELECT id, name, email, phone, is_verified, last_activity FROM users WHERE id = $user_id AND role = 'customer' LIMIT 1");
    if (!$u_res || !($u = mysqli_fetch_assoc($u_res))) {
        return false;
    }

    $name = mysqli_real_escape_string($conn, $u['name']);
    $email = mysqli_real_escape_string($conn, $u['email']);
    $phone = mysqli_real_escape_string($conn, $u['phone']);
    $is_verified = (int)($u['is_verified'] ?? 0);
    $last_act_sql = !empty($u['last_activity']) ? ("'" . mysqli_real_escape_string($conn, $u['last_activity']) . "'") : "NULL";

    // Keep one up-to-date archive row per original_user_id
    $chk = mysqli_query($conn, "SELECT id FROM deleted_users WHERE original_user_id = $user_id LIMIT 1");
    if ($chk && ($existing = mysqli_fetch_assoc($chk))) {
        $arch_id = (int)$existing['id'];
        return mysqli_query($conn, "UPDATE deleted_users SET
            name = '$name',
            email = '$email',
            phone = '$phone',
            is_verified = $is_verified,
            total_bookings = $total_bookings,
            action_type = '$action_type',
            last_activity = $last_act_sql,
            archived_at = CURRENT_TIMESTAMP
            WHERE id = $arch_id");
    }

    return mysqli_query($conn, "INSERT INTO deleted_users
        (original_user_id, name, email, phone, is_verified, total_bookings, action_type, last_activity)
        VALUES ($user_id, '$name', '$email', '$phone', $is_verified, $total_bookings, '$action_type', $last_act_sql)");
}

function resetUsersAutoIncrement($conn) {
    $max_q = mysqli_query($conn, "SELECT COALESCE(MAX(id), 0) + 1 AS next_id FROM users");
    if ($max_q && ($mr = mysqli_fetch_assoc($max_q))) {
        $next_id = max(1, (int)$mr['next_id']);
        @mysqli_query($conn, "ALTER TABLE users AUTO_INCREMENT = $next_id");
    }
}

ensureDeletedUsersTable($conn);

// Handle Manual Verification POST (active users only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['manual_verify_user'])) {
    $verify_id = (int)$_POST['verify_user_id'];
    $ok = mysqli_query($conn, "UPDATE users SET is_verified = 1, otp_code = NULL, otp_expires_at = NULL WHERE id = $verify_id AND is_deleted = 0");
    $msg = "User has been manually verified.";
    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['status' => $ok ? 'success' : 'error', 'message' => $ok ? $msg : 'Failed to verify user.']);
        exit();
    }
    $_SESSION['admin_flash_success'] = $msg;
    redirect('admin_users.php');
}

// Handle Reactivate User POST (restores deactivated/archived user in main users table)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reactivate_user'])) {
    $react_id = (int)$_POST['reactivate_user_id'];
    $ok = mysqli_query($conn, "UPDATE users SET is_deleted = 0, deleted_at = NULL WHERE id = $react_id AND role = 'customer' AND is_deleted > 0");
    $affected = $ok && mysqli_affected_rows($conn) > 0;
    if ($affected) {
        mysqli_query($conn, "DELETE FROM deleted_users WHERE original_user_id = $react_id");
    }
    $msg = $affected ? "User account reactivated successfully." : "User is already active or cannot be restored.";
    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['status' => $affected ? 'success' : 'error', 'message' => $msg, 'user_id' => $react_id]);
        exit();
    }
    $_SESSION[$affected ? 'admin_flash_success' : 'admin_flash_error'] = $msg;
    redirect('admin_users.php');
}

// Handle User Soft Delete / Deactivation POST (stays in main users table + saved in deleted_users)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['soft_delete_user']) || isset($_POST['delete_user']))) {
    $del_id = (int)($_POST['soft_delete_user_id'] ?? $_POST['delete_user_id'] ?? 0);

    $bkg_check = mysqli_query($conn, "SELECT
        COUNT(*) as total_bookings,
        SUM(CASE WHEN status IN ('Pending', 'Confirmed', 'Dispatched') THEN 1 ELSE 0 END) as active_bookings
    FROM bookings WHERE user_id = $del_id");
    $bkg_row = $bkg_check ? mysqli_fetch_assoc($bkg_check) : ['total_bookings' => 0, 'active_bookings' => 0];
    $active_bkg = (int)($bkg_row['active_bookings'] ?? 0);
    $total_bkg = (int)($bkg_row['total_bookings'] ?? 0);

    $res_status = 'error';
    $res_message = '';
    $deleted_at_val = '';

    if ($active_bkg > 0) {
        $res_message = "Cannot deactivate user: This user currently has $active_bkg active booking(s). Please complete or cancel them first.";
    } else {
        mysqli_begin_transaction($conn);
        try {
            archiveUserRecord($conn, $del_id, 'deactivated', $total_bkg);
            $soft_res = mysqli_query($conn, "UPDATE users SET is_deleted = 1, deleted_at = CURRENT_TIMESTAMP, otp_code = NULL, otp_expires_at = NULL WHERE id = $del_id AND role = 'customer' AND is_deleted = 0");
            if ($soft_res && mysqli_affected_rows($conn) > 0) {
                mysqli_commit($conn);
                $res_status = 'success';
                $res_message = "User deactivated and saved in deleted_users table (all main table data preserved).";
                $dt_q = mysqli_query($conn, "SELECT deleted_at FROM users WHERE id = $del_id LIMIT 1");
                if ($dt_q && ($dt_r = mysqli_fetch_assoc($dt_q))) {
                    $deleted_at_val = $dt_r['deleted_at'] ?? date('Y-m-d H:i:s');
                }
            } else {
                mysqli_rollback($conn);
                $res_message = "User is already deactivated or not found.";
            }
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $res_message = "Failed to deactivate user.";
        }
    }

    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode([
            'status' => $res_status,
            'message' => $res_message,
            'user_id' => $del_id,
            'deleted_at' => $deleted_at_val
        ]);
        exit();
    }

    $_SESSION[$res_status === 'success' ? 'admin_flash_success' : 'admin_flash_error'] = $res_message;
    redirect('admin_users.php');
}

// Handle Delete POST: always saves snapshot into deleted_users AND preserves main table booking data
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['permanent_delete_user'])) {
    $del_id = (int)($_POST['permanent_delete_user_id'] ?? 0);

    $bkg_check = mysqli_query($conn, "SELECT
        COUNT(*) as total_bookings,
        SUM(CASE WHEN status IN ('Pending', 'Confirmed', 'Dispatched') THEN 1 ELSE 0 END) as active_bookings
    FROM bookings WHERE user_id = $del_id");
    $bkg_row = $bkg_check ? mysqli_fetch_assoc($bkg_check) : ['total_bookings' => 0, 'active_bookings' => 0];
    $active_bkg = (int)($bkg_row['active_bookings'] ?? 0);
    $total_bkg = (int)($bkg_row['total_bookings'] ?? 0);

    $res_status = 'error';
    $res_message = '';

    if ($active_bkg > 0) {
        $res_message = "Cannot delete this user: they currently have $active_bkg active booking(s) (Pending/Confirmed/Dispatched). Complete or cancel those orders first.";
    } else {
        mysqli_begin_transaction($conn);
        try {
            $archived = archiveUserRecord($conn, $del_id, 'deleted', $total_bkg);
            if (!$archived) {
                throw new Exception("User not found.");
            }

            if ($total_bkg === 0) {
                // No bookings exist, so deleting row from users loses zero main-table booking data
                $del_res = mysqli_query($conn, "DELETE FROM users WHERE id = $del_id AND role = 'customer'");
                if ($del_res && mysqli_affected_rows($conn) > 0) {
                    mysqli_commit($conn);
                    resetUsersAutoIncrement($conn);
                    $res_status = 'success';
                    $res_message = "User moved to deleted_users table and removed from users (ID sequence synced).";
                } else {
                    mysqli_rollback($conn);
                    $res_message = "User could not be deleted or was already removed.";
                }
            } else {
                // User has past bookings: keep row in main users table (is_deleted = 2) so bookings/revenue stay 100% intact,
                // while removing user from active list & logging them in deleted_users.
                $arch_res = mysqli_query($conn, "UPDATE users SET is_deleted = 2, deleted_at = CURRENT_TIMESTAMP, otp_code = NULL, otp_expires_at = NULL WHERE id = $del_id AND role = 'customer'");
                if ($arch_res) {
                    mysqli_commit($conn);
                    $res_status = 'success';
                    $res_message = "User saved in deleted_users table and removed from customer list. All $total_bkg booking(s) remain safely saved in main tables.";
                } else {
                    mysqli_rollback($conn);
                    $res_message = "Failed to archive user.";
                }
            }
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $res_message = "User could not be deleted: " . $e->getMessage();
        }
    }

    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode([
            'status' => $res_status,
            'message' => $res_message,
            'user_id' => $del_id
        ]);
        exit();
    }

    $_SESSION[$res_status === 'success' ? 'admin_flash_success' : 'admin_flash_error'] = $res_message;
    redirect('admin_users.php');
}

// Fetch booking counts per user
$booking_stats = [];
$bs_res = mysqli_query($conn, "SELECT user_id,
    COUNT(*) as total_bookings,
    SUM(CASE WHEN status IN ('Pending', 'Confirmed', 'Dispatched') THEN 1 ELSE 0 END) as active_bookings
FROM bookings GROUP BY user_id");
if ($bs_res) {
    while ($bs = mysqli_fetch_assoc($bs_res)) {
        $booking_stats[(int)$bs['user_id']] = [
            'total' => (int)$bs['total_bookings'],
            'active' => (int)$bs['active_bookings']
        ];
    }
}

// Main table list: active (0) and deactivated (1); deleted-with-bookings (2) are shown in deleted_users archive tab
$res = mysqli_query($conn, "SELECT * FROM users WHERE role = 'customer' AND is_deleted IN (0, 1) ORDER BY is_deleted ASC, id DESC");
$users = [];
$stats_total = 0;
$stats_active = 0;
$stats_verified = 0;
$stats_deactivated = 0;
$stats_online = 0;

if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $uid = (int)$row['id'];
        $row['active_bookings'] = $booking_stats[$uid]['active'] ?? 0;
        $row['total_bookings'] = $booking_stats[$uid]['total'] ?? 0;

        $is_del = ((int)$row['is_deleted'] === 1);
        $is_online = false;
        if (!$is_del && !empty($row['last_activity'])) {
            if (time() - strtotime($row['last_activity']) < 300) {
                $is_online = true;
            }
        }
        $row['_is_online'] = $is_online;

        $stats_total++;
        if ($is_del) {
            $stats_deactivated++;
        } else {
            $stats_active++;
            if (!empty($row['is_verified'])) $stats_verified++;
            if ($is_online) $stats_online++;
        }

        $users[] = $row;
    }
}

// Fetch separate deleted_users archive table records
$archived_users = [];
$arch_res = mysqli_query($conn, "SELECT du.*, (u.id IS NOT NULL) as exists_in_main_users
    FROM deleted_users du
    LEFT JOIN users u ON u.id = du.original_user_id
    ORDER BY du.archived_at DESC, du.id DESC");
if ($arch_res) {
    while ($arow = mysqli_fetch_assoc($arch_res)) {
        $archived_users[] = $arow;
    }
}

$flash_success = $_SESSION['admin_flash_success'] ?? '';
$flash_error = $_SESSION['admin_flash_error'] ?? '';
unset($_SESSION['admin_flash_success'], $_SESSION['admin_flash_error']);

require 'header.php';
?>

<style>
.usr-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    flex-wrap: wrap;
    gap: 14px;
    margin-bottom: 22px;
    padding-bottom: 16px;
    border-bottom: 1px solid var(--border-color);
}
.usr-header h2 {
    margin: 0 0 4px;
}
.usr-header-sub {
    margin: 0;
    color: var(--text-muted);
    font-size: 0.9rem;
}
.usr-back-btn {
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
    transition: all 0.2s ease;
}
.usr-back-btn:hover {
    border-color: var(--border-hover);
    transform: translateY(-1px);
}
.usr-kpi-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 20px;
}
.usr-kpi-card {
    background: var(--card-bg);
    border: 1px solid var(--border-color);
    border-radius: 12px;
    padding: 16px 18px;
    box-shadow: var(--card-shadow);
}
.usr-kpi-lbl {
    font-size: 0.75rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-muted);
}
.usr-kpi-val {
    font-family: 'Rajdhani', sans-serif;
    font-size: 1.85rem;
    font-weight: 700;
    line-height: 1.15;
    margin-top: 4px;
}
.usr-view-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 16px;
}
.usr-view-tab {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 16px;
    border-radius: 10px;
    border: 1px solid var(--border-color);
    background: var(--input-bg);
    color: var(--text-muted);
    font-size: 0.85rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s ease;
}
.usr-view-tab.active {
    background: var(--btn-primary);
    color: #fff;
    border-color: transparent;
}
.usr-view-count {
    padding: 1px 8px;
    border-radius: 999px;
    font-size: 0.75rem;
    background: rgba(255, 255, 255, 0.18);
}
.usr-view-tab:not(.active) .usr-view-count {
    background: var(--card-bg);
    color: var(--text-color);
}
.user-filter-bar {
    background: var(--input-bg);
    border: 1px solid var(--border-color);
    border-radius: 14px;
    padding: 16px;
    margin-bottom: 16px;
    display: grid;
    grid-template-columns: 2fr 1fr 1fr 1fr 1fr auto;
    gap: 12px;
    align-items: end;
}
.user-filter-group label {
    display: block;
    font-size: 0.76rem;
    font-weight: 700;
    color: var(--text-muted);
    margin-bottom: 6px;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}
.user-filter-group input,
.user-filter-group select {
    width: 100%;
    margin: 0 !important;
    padding: 8px 10px;
    border-radius: 10px;
    font-size: 0.85rem;
}
.usr-table-wrap {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    border-radius: 14px;
}
#adminUsersTable,
#adminArchivedTable {
    width: 100%;
    min-width: 920px;
    margin-top: 0 !important;
    font-size: 0.85rem;
}
#adminUsersTable th,
#adminUsersTable td,
#adminArchivedTable th,
#adminArchivedTable td {
    padding: 12px 10px;
    vertical-align: middle;
}
.usr-sr-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 28px;
    height: 28px;
    padding: 0 8px;
    border-radius: 8px;
    font-weight: 800;
    font-size: 0.82rem;
    background: rgba(0, 210, 255, 0.12);
    color: #0284c7;
    border: 1px solid rgba(0, 210, 255, 0.25);
}
[data-theme="dark"] .usr-sr-pill {
    color: #00f0ff;
}
.usr-name-wrap {
    display: flex;
    align-items: center;
    gap: 10px;
}
.usr-avatar {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    background: linear-gradient(135deg, rgba(0, 210, 255, 0.22), rgba(139, 92, 246, 0.24));
    border: 1px solid rgba(0, 210, 255, 0.35);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-weight: 800;
    font-size: 0.85rem;
    color: var(--text-color);
    flex-shrink: 0;
}
.usr-uid-tag {
    display: inline-block;
    font-size: 0.71rem;
    font-family: monospace;
    color: var(--text-muted);
}
.user-results-meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 12px;
    font-size: 0.86rem;
    color: var(--text-muted);
}
.user-row-deactivated {
    opacity: 0.68;
}
.badge-deactivated {
    display: inline-block;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 0.75rem;
    font-weight: 700;
    background: rgba(245, 158, 11, 0.14);
    color: #f59e0b;
    border: 1px solid rgba(245, 158, 11, 0.35);
}
.badge-deleted-arch {
    display: inline-block;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 0.75rem;
    font-weight: 700;
    background: rgba(239, 68, 68, 0.14);
    color: #ef4444;
    border: 1px solid rgba(239, 68, 68, 0.35);
}
.badge-active-acc {
    display: inline-block;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 0.75rem;
    font-weight: 700;
    background: rgba(16, 185, 129, 0.14);
    color: #10b981;
    border: 1px solid rgba(16, 185, 129, 0.35);
}
.usr-action-group {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
    align-items: center;
}
.usr-btn-sm {
    padding: 5px 10px !important;
    font-size: 0.76rem !important;
    border-radius: 8px !important;
    margin: 0 !important;
}
@media (max-width: 1100px) {
    .usr-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .user-filter-bar {
        grid-template-columns: 1fr 1fr 1fr;
    }
}
@media (max-width: 680px) {
    .usr-kpi-grid,
    .user-filter-bar {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="usr-header">
    <div>
        <h2>Registered Users (Customer Profiles)</h2>
        <p class="usr-header-sub">Manage customers, archive deactivated/deleted users in <code>deleted_users</code>, and preserve all main booking records</p>
    </div>
    <a href="admin_dashboard.php" class="usr-back-btn">📊 Back to Admin Dashboard</a>
</div>

<div class="usr-kpi-grid">
    <div class="usr-kpi-card" style="border-left: 4px solid #00d2ff;">
        <div class="usr-kpi-lbl">Customer List</div>
        <div class="usr-kpi-val" style="color: #00d2ff;"><?php echo $stats_total; ?></div>
    </div>
    <div class="usr-kpi-card" style="border-left: 4px solid #10b981;">
        <div class="usr-kpi-lbl">Active / Verified</div>
        <div class="usr-kpi-val" style="color: #10b981;"><?php echo $stats_active; ?> <small style="font-size:0.85rem; color:var(--text-muted); font-weight:600;">(<?php echo $stats_verified; ?> verified)</small></div>
    </div>
    <div class="usr-kpi-card" style="border-left: 4px solid #8b5cf6;">
        <div class="usr-kpi-lbl">Online Now</div>
        <div class="usr-kpi-val" style="color: #8b5cf6;"><?php echo $stats_online; ?></div>
    </div>
    <div class="usr-kpi-card" style="border-left: 4px solid #f59e0b;">
        <div class="usr-kpi-lbl">Archived (`deleted_users`)</div>
        <div class="usr-kpi-val" style="color: #f59e0b;"><?php echo count($archived_users); ?></div>
    </div>
</div>

<div id="userAjaxAlert" style="display:none; padding: 12px 16px; border-radius: 10px; margin-bottom: 18px; font-weight: 600;"></div>

<?php if ($flash_success): ?>
    <div style="background: rgba(16, 185, 129, 0.15); border: 1px solid #10b981; color: #10b981; padding: 12px 16px; border-radius: 10px; margin-bottom: 20px; font-weight: 600;">
        ✓ <?php echo htmlspecialchars($flash_success); ?>
    </div>
<?php endif; ?>

<?php if ($flash_error): ?>
    <div style="background: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #ef4444; padding: 12px 16px; border-radius: 10px; margin-bottom: 20px; font-weight: 600;">
        ⚠️ <?php echo htmlspecialchars($flash_error); ?>
    </div>
<?php endif; ?>

<!-- View Tabs: Main Customers vs Separate deleted_users Archive Table -->
<div class="usr-view-tabs" id="usrViewTabs">
    <button type="button" class="usr-view-tab active" data-usr-pane="main">
        <span>👥 Main Users Table (`users`)</span>
        <span class="usr-view-count"><?php echo count($users); ?></span>
    </button>
    <button type="button" class="usr-view-tab" data-usr-pane="archive">
        <span>🗄️ Deleted / Deactivated Archive (`deleted_users`)</span>
        <span class="usr-view-count"><?php echo count($archived_users); ?></span>
    </button>
</div>

<!-- MAIN CUSTOMERS PANE -->
<div id="usrMainPane">
    <div class="user-filter-bar">
        <div class="user-filter-group">
            <label for="userSearchInput">Search User</label>
            <input type="text" id="userSearchInput" placeholder="Search by name, email, phone, or UID..." value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
        </div>
        <div class="user-filter-group">
            <label for="filterAccountStatus">Account Status</label>
            <select id="filterAccountStatus">
                <option value="all">All Accounts</option>
                <option value="active">Active Only</option>
                <option value="deactivated">Deactivated Only</option>
            </select>
        </div>
        <div class="user-filter-group">
            <label for="filterVerifyStatus">Verification</label>
            <select id="filterVerifyStatus">
                <option value="all">All Verification</option>
                <option value="verified">Verified</option>
                <option value="pending">Pending OTP</option>
            </select>
        </div>
        <div class="user-filter-group">
            <label for="filterOnlineStatus">Activity</label>
            <select id="filterOnlineStatus">
                <option value="all">All Activity</option>
                <option value="online">Online</option>
                <option value="offline">Offline</option>
            </select>
        </div>
        <div class="user-filter-group">
            <label for="filterBookings">Active Bookings</label>
            <select id="filterBookings">
                <option value="all">All Bookings</option>
                <option value="has_bookings">Has Bookings</option>
                <option value="no_bookings">No Bookings</option>
            </select>
        </div>
        <div>
            <button type="button" id="resetUserFiltersBtn" class="btn" style="background: var(--card-bg); color: var(--text-color); border: 1px solid var(--border-color); box-shadow: none; padding: 10px 14px; font-size: 0.86rem;">
                Reset
            </button>
        </div>
    </div>

    <div class="user-results-meta">
        <span id="userResultsCount">Showing <strong><?php echo count($users); ?></strong> of <strong><?php echo count($users); ?></strong> users</span>
        <span style="font-size: 0.8rem;">Both <strong>Deactivate</strong> &amp; <strong>Delete</strong> save the user in <code>deleted_users</code> while preserving all booking data in main tables.</span>
    </div>

    <div class="usr-table-wrap">
        <table id="adminUsersTable">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Customer</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Account</th>
                    <th>Verification</th>
                    <th>Bookings</th>
                    <th>Activity</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $index => $u):
                $sr_no = $index + 1;
                $is_deleted = ((int)$u['is_deleted'] === 1);
                $is_online = $u['_is_online'];
                $initial = strtoupper(substr(trim($u['name']), 0, 1) ?: 'U');
                $search_blob = strtolower($sr_no . ' ' . $u['id'] . ' ' . $u['name'] . ' ' . $u['email'] . ' ' . $u['phone']);
            ?>
            <tr id="userRow-<?php echo (int)$u['id']; ?>"
                class="user-data-row <?php echo $is_deleted ? 'user-row-deactivated' : ''; ?>"
                data-uid="<?php echo (int)$u['id']; ?>"
                data-search="<?php echo htmlspecialchars($search_blob); ?>"
                data-account="<?php echo $is_deleted ? 'deactivated' : 'active'; ?>"
                data-verified="<?php echo $u['is_verified'] ? 'verified' : 'pending'; ?>"
                data-online="<?php echo $is_online ? 'online' : 'offline'; ?>"
                data-bookings="<?php echo $u['active_bookings'] > 0 ? 'has_bookings' : 'no_bookings'; ?>"
                data-total-bookings="<?php echo (int)$u['total_bookings']; ?>">
                <td class="cell-sr-no">
                    <span class="usr-sr-pill"><?php echo $sr_no; ?></span>
                </td>
                <td>
                    <div class="usr-name-wrap">
                        <span class="usr-avatar"><?php echo htmlspecialchars($initial); ?></span>
                        <div>
                            <strong style="display: block; line-height: 1.2;"><?php echo htmlspecialchars($u['name']); ?></strong>
                            <span class="usr-uid-tag" title="Internal Database ID">UID #<?php echo (int)$u['id']; ?></span>
                        </div>
                    </div>
                </td>
                <td><?php echo htmlspecialchars($u['email']); ?></td>
                <td><?php echo htmlspecialchars($u['phone']); ?></td>
                <td class="cell-account-status">
                    <?php if ($is_deleted): ?>
                        <span class="badge-deactivated">Deactivated</span>
                        <?php if (!empty($u['deleted_at'])): ?>
                            <br><small style="color: var(--text-muted); font-size: 0.72rem;"><?php echo htmlspecialchars($u['deleted_at']); ?></small>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="badge-active-acc">Active</span>
                    <?php endif; ?>
                </td>
                <td class="cell-verify-status">
                    <?php if ($u['is_verified']): ?>
                        <span style="color: #10b981; font-weight: 700;">Verified</span>
                    <?php else: ?>
                        <span style="color: #f59e0b; font-weight: 700;">Pending OTP</span>
                    <?php endif; ?>
                </td>
                <td>
                    <strong><?php echo (int)$u['active_bookings']; ?></strong> active
                    <?php if ($u['total_bookings'] > 0): ?>
                        <br><small style="color: var(--text-muted);"><?php echo (int)$u['total_bookings']; ?> total</small>
                    <?php endif; ?>
                </td>
                <td class="cell-online-status">
                    <?php if ($is_online): ?>
                        <span style="color:#10b981; font-weight:700;">● Online</span>
                    <?php else: ?>
                        <span style="color:var(--text-muted);">Offline</span><br>
                        <small style="color:var(--text-muted);"><?php echo $u['last_activity'] ? htmlspecialchars($u['last_activity']) : 'Never'; ?></small>
                    <?php endif; ?>
                </td>
                <td class="cell-actions">
                    <div class="usr-action-group">
                        <?php if (!$is_deleted): ?>
                            <?php if (!$u['is_verified']): ?>
                                <form action="admin_users.php" method="POST" class="user-verify-form" style="margin:0;">
                                    <input type="hidden" name="verify_user_id" value="<?php echo (int)$u['id']; ?>">
                                    <button type="submit" name="manual_verify_user" class="btn usr-btn-sm" style="background: #10b981;" title="Manually verify this user without OTP">Verify</button>
                                </form>
                            <?php endif; ?>
                            <form action="admin_users.php" method="POST" class="user-deactivate-form" style="margin:0;">
                                <input type="hidden" name="soft_delete_user_id" value="<?php echo (int)$u['id']; ?>">
                                <button type="submit" name="soft_delete_user" class="btn btn-danger usr-btn-sm" title="Deactivate user (saves in deleted_users & keeps all data)">Deactivate</button>
                            </form>
                        <?php else: ?>
                            <form action="admin_users.php" method="POST" class="user-reactivate-form" style="margin:0;">
                                <input type="hidden" name="reactivate_user_id" value="<?php echo (int)$u['id']; ?>">
                                <button type="submit" name="reactivate_user" class="btn usr-btn-sm" style="background: #0284c7;" title="Reactivate this customer account">Reactivate</button>
                            </form>
                        <?php endif; ?>

                        <form action="admin_users.php" method="POST" class="user-perm-delete-form" style="margin:0;">
                            <input type="hidden" name="permanent_delete_user_id" value="<?php echo (int)$u['id']; ?>">
                            <button type="submit" name="permanent_delete_user" class="btn usr-btn-sm" style="background: transparent; color: #ef4444; border: 1px solid rgba(239,68,68,0.45); box-shadow: none;" title="Move to deleted_users table while preserving main booking data">Delete</button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            <tr id="noUsersMatchRow" style="display: none;">
                <td colspan="9" style="text-align: center; padding: 28px; color: var(--text-muted);">
                    No matching users found. Try clearing or changing your filters.
                </td>
            </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- SEPARATE ARCHIVE TABLE PANE (deleted_users) -->
<div id="usrArchivePane" style="display: none;">
    <div class="user-results-meta">
        <span>Showing <strong><?php echo count($archived_users); ?></strong> archived record(s) from separate <code>deleted_users</code> table</span>
        <span style="font-size: 0.8rem;">All bookings &amp; order history remain safely preserved in the main <code>bookings</code> table.</span>
    </div>

    <?php if (empty($archived_users)): ?>
        <div style="background: var(--input-bg); border: 1px solid var(--border-color); border-radius: 14px; padding: 36px; text-align: center; color: var(--text-muted);">
            No deactivated or deleted users in <code>deleted_users</code> yet.
        </div>
    <?php else: ?>
        <div class="usr-table-wrap">
            <table id="adminArchivedTable">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Original UID</th>
                        <th>Customer</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Action Type</th>
                        <th>Saved Bookings</th>
                        <th>Archived At</th>
                        <th>Restore</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($archived_users as $a_idx => $au):
                    $is_del_act = ($au['action_type'] === 'deleted');
                    $can_restore = !empty($au['exists_in_main_users']);
                ?>
                    <tr>
                        <td><span class="usr-sr-pill"><?php echo $a_idx + 1; ?></span></td>
                        <td><span class="usr-uid-tag">UID #<?php echo (int)$au['original_user_id']; ?></span></td>
                        <td><strong><?php echo htmlspecialchars($au['name']); ?></strong></td>
                        <td><?php echo htmlspecialchars($au['email']); ?></td>
                        <td><?php echo htmlspecialchars($au['phone']); ?></td>
                        <td>
                            <?php if ($is_del_act): ?>
                                <span class="badge-deleted-arch">Deleted</span>
                            <?php else: ?>
                                <span class="badge-deactivated">Deactivated</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <strong><?php echo (int)$au['total_bookings']; ?></strong>
                            <?php if ((int)$au['total_bookings'] > 0): ?>
                                <small style="color:#10b981; font-weight:700;"> (Preserved)</small>
                            <?php endif; ?>
                        </td>
                        <td><small style="color: var(--text-muted);"><?php echo htmlspecialchars($au['archived_at']); ?></small></td>
                        <td>
                            <?php if ($can_restore): ?>
                                <form action="admin_users.php" method="POST" class="user-reactivate-form" style="margin:0;">
                                    <input type="hidden" name="reactivate_user_id" value="<?php echo (int)$au['original_user_id']; ?>">
                                    <button type="submit" name="reactivate_user" class="btn usr-btn-sm" style="background: #0284c7;">Restore</button>
                                </form>
                            <?php else: ?>
                                <span style="color: var(--text-muted); font-size: 0.78rem;">0 bookings (Removed from users)</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
(function() {
    window.__usrActivePane = window.__usrActivePane || 'main';

    const viewTabs = document.querySelectorAll('#usrViewTabs .usr-view-tab');
    const mainPane = document.getElementById('usrMainPane');
    const archivePane = document.getElementById('usrArchivePane');

    function switchPane(paneName) {
        window.__usrActivePane = paneName === 'archive' ? 'archive' : 'main';
        viewTabs.forEach(t => {
            t.classList.toggle('active', t.getAttribute('data-usr-pane') === window.__usrActivePane);
        });
        if (mainPane && archivePane) {
            mainPane.style.display = window.__usrActivePane === 'main' ? 'block' : 'none';
            archivePane.style.display = window.__usrActivePane === 'archive' ? 'block' : 'none';
        }
    }

    viewTabs.forEach(tab => {
        tab.addEventListener('click', function() {
            switchPane(this.getAttribute('data-usr-pane'));
        });
    });
    switchPane(window.__usrActivePane);

    const searchInput = document.getElementById('userSearchInput');
    const accountSelect = document.getElementById('filterAccountStatus');
    const verifySelect = document.getElementById('filterVerifyStatus');
    const onlineSelect = document.getElementById('filterOnlineStatus');
    const bookingsSelect = document.getElementById('filterBookings');
    const resetBtn = document.getElementById('resetUserFiltersBtn');
    const countEl = document.getElementById('userResultsCount');
    const noMatchRow = document.getElementById('noUsersMatchRow');
    const alertBox = document.getElementById('userAjaxAlert');

    function showAlert(type, message) {
        if (!alertBox) return;
        alertBox.style.display = 'block';
        if (type === 'success') {
            alertBox.style.background = 'rgba(16, 185, 129, 0.15)';
            alertBox.style.border = '1px solid #10b981';
            alertBox.style.color = '#10b981';
            alertBox.textContent = '✓ ' + message;
        } else {
            alertBox.style.background = 'rgba(239, 68, 68, 0.15)';
            alertBox.style.border = '1px solid #ef4444';
            alertBox.style.color = '#ef4444';
            alertBox.textContent = '⚠️ ' + message;
        }
    }

    function applyUserFilters() {
        const q = (searchInput?.value || '').trim().toLowerCase();
        const acc = accountSelect?.value || 'all';
        const ver = verifySelect?.value || 'all';
        const onl = onlineSelect?.value || 'all';
        const bkg = bookingsSelect?.value || 'all';

        const rows = document.querySelectorAll('#adminUsersTable tbody tr.user-data-row');
        let visibleCount = 0;

        rows.forEach(row => {
            const matchesSearch = !q || (row.dataset.search || '').includes(q);
            const matchesAccount = (acc === 'all') || (row.dataset.account === acc);
            const matchesVerify = (ver === 'all') || (row.dataset.verified === ver);
            const matchesOnline = (onl === 'all') || (row.dataset.online === onl);
            const matchesBookings = (bkg === 'all') || (row.dataset.bookings === bkg);

            if (matchesSearch && matchesAccount && matchesVerify && matchesOnline && matchesBookings) {
                row.style.display = '';
                visibleCount++;
                const srPill = row.querySelector('.usr-sr-pill');
                if (srPill) srPill.textContent = visibleCount;
            } else {
                row.style.display = 'none';
            }
        });

        if (noMatchRow) {
            noMatchRow.style.display = visibleCount === 0 ? '' : 'none';
        }
        if (countEl) {
            countEl.innerHTML = 'Showing <strong>' + visibleCount + '</strong> of <strong>' + rows.length + '</strong> users';
        }
    }

    [searchInput, accountSelect, verifySelect, onlineSelect, bookingsSelect].forEach(el => {
        if (!el) return;
        const evt = el.tagName === 'INPUT' ? 'input' : 'change';
        el.addEventListener(evt, applyUserFilters);
    });

    if (resetBtn) {
        resetBtn.addEventListener('click', function() {
            if (searchInput) searchInput.value = '';
            if (accountSelect) accountSelect.value = 'all';
            if (verifySelect) verifySelect.value = 'all';
            if (onlineSelect) onlineSelect.value = 'all';
            if (bookingsSelect) bookingsSelect.value = 'all';
            applyUserFilters();
        });
    }

    async function refreshUsersContainer(successMsg) {
        try {
            const resp = await fetch('admin_users.php', { credentials: 'same-origin' });
            if (!resp.ok) throw new Error('Reload failed');
            const html = await resp.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const newContainer = doc.getElementById('spaContainer');
            const curContainer = document.getElementById('spaContainer');
            if (!newContainer || !curContainer) {
                window.location.reload();
                return;
            }
            curContainer.innerHTML = newContainer.innerHTML;
            const scripts = Array.from(curContainer.querySelectorAll('script'));
            for (const oldScript of scripts) {
                const s = document.createElement('script');
                s.textContent = oldScript.textContent;
                oldScript.parentNode.replaceChild(s, oldScript);
            }
            const freshAlert = document.getElementById('userAjaxAlert');
            if (freshAlert && successMsg) {
                freshAlert.style.display = 'block';
                freshAlert.style.background = 'rgba(16, 185, 129, 0.15)';
                freshAlert.style.border = '1px solid #10b981';
                freshAlert.style.color = '#10b981';
                freshAlert.textContent = '✓ ' + successMsg;
            }
        } catch (err) {
            window.location.reload();
        }
    }

    function bindActionForms(containerEl) {
        if (!containerEl) return;
        containerEl.addEventListener('submit', function(e) {
            const form = e.target;
            let actionKey = null;
            let confirmMsg = null;

            if (form.classList.contains('user-deactivate-form')) {
                actionKey = 'soft_delete_user';
                confirmMsg = 'Deactivate this user? They will be saved in deleted_users and cannot log in, while all their booking records stay safe.';
            } else if (form.classList.contains('user-reactivate-form')) {
                actionKey = 'reactivate_user';
            } else if (form.classList.contains('user-verify-form')) {
                actionKey = 'manual_verify_user';
            } else if (form.classList.contains('user-perm-delete-form')) {
                actionKey = 'permanent_delete_user';
                const row = form.closest('tr');
                const totalBkg = parseInt(row?.dataset.totalBookings || '0', 10);
                confirmMsg = totalBkg > 0
                    ? 'Delete this user from the active list? Their profile will be saved in deleted_users and all ' + totalBkg + ' booking(s) will remain safely preserved in the main tables.'
                    : 'Delete this user? Their profile will be archived in the deleted_users table and removed from users.';
            }

            if (!actionKey) return;
            e.preventDefault();
            if (confirmMsg && !confirm(confirmMsg)) return;

            const btn = form.querySelector('button');
            const origText = btn ? btn.textContent : '';
            if (btn) {
                btn.disabled = true;
                btn.textContent = '...';
            }

            const fd = new FormData(form);
            fd.append(actionKey, '1');
            fd.append('ajax', '1');

            fetch('admin_users.php', {
                method: 'POST',
                body: fd,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    refreshUsersContainer(data.message);
                } else {
                    showAlert('error', data.message || 'Action failed.');
                    if (btn) {
                        btn.disabled = false;
                        btn.textContent = origText;
                    }
                }
            })
            .catch(() => form.submit());
        });
    }

    bindActionForms(document.querySelector('#adminUsersTable tbody'));
    bindActionForms(document.querySelector('#adminArchivedTable tbody'));

    applyUserFilters();
})();
</script>

<?php require 'footer.php'; ?>
