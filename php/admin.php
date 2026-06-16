<?php
/**
 * Hunger Relief — Admin Handler
 *
 * Secured endpoint for admin-only operations:
 *  - User management  (list, toggle active, view)
 *  - Donation management (list all, cancel, force-update status)
 *  - Dashboard stats
 *
 * Supports both form-based (redirect) and AJAX (JSON) responses.
 */

require_once __DIR__ . '/config.php';

// ── Auth guard: must be a logged-in admin ──
if (!isLoggedIn() || $_SESSION['user_role'] !== 'admin') {
    if (isAdminAjax()) {
        jsonResponse(false, 'Access denied. Admin role required.', null, 403);
    }
    header('Location: ../login.html');
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {
    // ── GET actions ──
    case 'dashboard_stats':   adminDashboardStats();  break;
    case 'list_users':        adminListUsers();       break;
    case 'list_donations':    adminListDonations();   break;
    case 'view_user':         adminViewUser();        break;

    // ── POST actions ──
    case 'toggle_user':       adminToggleUser();      break;
    case 'cancel_donation':   adminCancelDonation();  break;
    case 'force_status':      adminForceStatus();     break;

    default:
        if (isAdminAjax()) {
            jsonResponse(false, 'Unknown admin action.', null, 400);
        }
        header('Location: ../admin-dashboard.html');
        exit;
}

/* ================================================================
   Dashboard Stats
   ================================================================ */
function adminDashboardStats(): void
{
    $db = getDB();

    $totalUsers  = (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $totalDonors = (int) $db->query("SELECT COUNT(*) FROM users WHERE role = 'donor'")->fetchColumn();
    $totalVols   = (int) $db->query("SELECT COUNT(*) FROM users WHERE role = 'volunteer'")->fetchColumn();
    $activeUsers = (int) $db->query('SELECT COUNT(*) FROM users WHERE is_active = 1')->fetchColumn();

    $totalDonations = (int) $db->query('SELECT COUNT(*) FROM donations')->fetchColumn();

    $statusRows = $db->query("SELECT status, COUNT(*) AS cnt FROM donations GROUP BY status")->fetchAll();
    $breakdown  = [];
    foreach ($statusRows as $row) {
        $breakdown[$row['status']] = (int) $row['cnt'];
    }

    // Recent sign-ups (last 7 days)
    $recentUsers = (int) $db->query(
        "SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
    )->fetchColumn();

    // Recent donations (last 7 days)
    $recentDonations = (int) $db->query(
        "SELECT COUNT(*) FROM donations WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
    )->fetchColumn();

    jsonResponse(true, 'Admin stats fetched.', [
        'total_users'       => $totalUsers,
        'total_donors'      => $totalDonors,
        'total_volunteers'  => $totalVols,
        'active_users'      => $activeUsers,
        'total_donations'   => $totalDonations,
        'status_breakdown'  => $breakdown,
        'recent_users'      => $recentUsers,
        'recent_donations'  => $recentDonations,
    ]);
}

/* ================================================================
   List Users (with optional role filter)
   ================================================================ */
function adminListUsers(): void
{
    $db         = getDB();
    $roleFilter = filter_input(INPUT_GET, 'role', FILTER_SANITIZE_SPECIAL_CHARS);

    $sql    = 'SELECT id, name, email, phone, role, address, avatar_color,
                      is_active, total_donations, total_deliveries, created_at
               FROM users';
    $params = [];

    if ($roleFilter && in_array($roleFilter, ['donor', 'volunteer', 'admin'], true)) {
        $sql .= ' WHERE role = :role';
        $params[':role'] = $roleFilter;
    }

    $sql .= ' ORDER BY created_at DESC';

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll();

    foreach ($users as &$u) {
        $u['name']    = htmlspecialchars($u['name'],  ENT_QUOTES, 'UTF-8');
        $u['email']   = htmlspecialchars($u['email'], ENT_QUOTES, 'UTF-8');
        $u['phone']   = htmlspecialchars($u['phone']   ?? '', ENT_QUOTES, 'UTF-8');
        $u['address'] = htmlspecialchars($u['address'] ?? '', ENT_QUOTES, 'UTF-8');
    }
    unset($u);

    jsonResponse(true, 'Users fetched.', $users);
}

/* ================================================================
   View single user with donation stats
   ================================================================ */
function adminViewUser(): void
{
    $userId = (int) filter_input(INPUT_GET, 'user_id', FILTER_VALIDATE_INT);
    if ($userId <= 0) {
        jsonResponse(false, 'Valid user ID is required.', null, 422);
    }

    $db   = getDB();
    $stmt = $db->prepare(
        'SELECT id, name, email, phone, role, address, avatar_color,
                is_active, total_donations, total_deliveries, created_at
         FROM users WHERE id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $userId]);
    $user = $stmt->fetch();

    if (!$user) {
        jsonResponse(false, 'User not found.', null, 404);
    }

    // Get user's recent activity
    $actStmt = $db->prepare(
        'SELECT action, details, created_at FROM activity_log
         WHERE user_id = :uid ORDER BY created_at DESC LIMIT 20'
    );
    $actStmt->execute([':uid' => $userId]);
    $activities = $actStmt->fetchAll();

    foreach ($activities as &$a) {
        $a['action']  = htmlspecialchars($a['action'],  ENT_QUOTES, 'UTF-8');
        $a['details'] = htmlspecialchars($a['details'] ?? '', ENT_QUOTES, 'UTF-8');
    }
    unset($a);

    $user['name']    = htmlspecialchars($user['name'],  ENT_QUOTES, 'UTF-8');
    $user['email']   = htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8');
    $user['phone']   = htmlspecialchars($user['phone']   ?? '', ENT_QUOTES, 'UTF-8');
    $user['address'] = htmlspecialchars($user['address'] ?? '', ENT_QUOTES, 'UTF-8');

    jsonResponse(true, 'User details fetched.', [
        'user'       => $user,
        'activities' => $activities,
    ]);
}

/* ================================================================
   List All Donations (with optional status filter)
   ================================================================ */
function adminListDonations(): void
{
    $db           = getDB();
    $statusFilter = filter_input(INPUT_GET, 'status', FILTER_SANITIZE_SPECIAL_CHARS);

    $sql    = "SELECT d.*,
                      u_d.name  AS donor_name,
                      u_d.email AS donor_email,
                      u_d.phone AS donor_phone,
                      u_v.name  AS volunteer_name,
                      u_v.phone AS volunteer_phone
               FROM donations d
               JOIN users u_d ON d.donor_id = u_d.id
               LEFT JOIN users u_v ON d.volunteer_id = u_v.id";
    $params = [];

    if ($statusFilter && in_array($statusFilter, ['pending','accepted','picked_up','delivered','cancelled'], true)) {
        $sql .= ' WHERE d.status = :status';
        $params[':status'] = $statusFilter;
    }

    $sql .= ' ORDER BY d.created_at DESC';

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $donations = $stmt->fetchAll();

    foreach ($donations as &$d) {
        $d['food_type']       = htmlspecialchars($d['food_type'],      ENT_QUOTES, 'UTF-8');
        $d['description']     = htmlspecialchars($d['description'] ?? '', ENT_QUOTES, 'UTF-8');
        $d['pickup_address']  = htmlspecialchars($d['pickup_address'], ENT_QUOTES, 'UTF-8');
        $d['donor_name']      = htmlspecialchars($d['donor_name'],     ENT_QUOTES, 'UTF-8');
        $d['volunteer_name']  = htmlspecialchars($d['volunteer_name'] ?? '', ENT_QUOTES, 'UTF-8');
    }
    unset($d);

    jsonResponse(true, 'All donations fetched.', $donations);
}

/* ================================================================
   Toggle User Active Status
   ================================================================ */
function adminToggleUser(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(false, 'Method not allowed.', null, 405);
    }
    if (!validateCSRFToken()) {
        jsonResponse(false, 'Invalid CSRF token.', null, 403);
    }

    $targetId = (int) filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
    if ($targetId <= 0) {
        jsonResponse(false, 'Valid user ID is required.', null, 422);
    }

    // Prevent self-deactivation
    if ($targetId === $_SESSION['user_id']) {
        jsonResponse(false, 'You cannot deactivate your own account.', null, 422);
    }

    $db   = getDB();
    $stmt = $db->prepare('SELECT id, is_active, name FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $targetId]);
    $user = $stmt->fetch();

    if (!$user) {
        jsonResponse(false, 'User not found.', null, 404);
    }

    $newStatus = $user['is_active'] ? 0 : 1;
    $db->prepare('UPDATE users SET is_active = :active WHERE id = :id')
       ->execute([':active' => $newStatus, ':id' => $targetId]);

    $label = $newStatus ? 'activated' : 'deactivated';

    // Log
    $db->prepare(
        'INSERT INTO activity_log (user_id, action, details) VALUES (:uid, :action, :details)'
    )->execute([
        ':uid'     => $_SESSION['user_id'],
        ':action'  => 'user_toggled',
        ':details' => "Admin {$label} user #{$targetId} ({$user['name']})",
    ]);

    adminRespond(true, "User {$label} successfully.", ['is_active' => (bool) $newStatus]);
}

/* ================================================================
   Admin Cancel Donation
   ================================================================ */
function adminCancelDonation(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(false, 'Method not allowed.', null, 405);
    }
    if (!validateCSRFToken()) {
        jsonResponse(false, 'Invalid CSRF token.', null, 403);
    }

    $donationId = (int) filter_input(INPUT_POST, 'donation_id', FILTER_VALIDATE_INT);
    if ($donationId <= 0) {
        jsonResponse(false, 'Valid donation ID is required.', null, 422);
    }

    $db   = getDB();
    $stmt = $db->prepare('SELECT id, status, donor_id FROM donations WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $donationId]);
    $donation = $stmt->fetch();

    if (!$donation) {
        jsonResponse(false, 'Donation not found.', null, 404);
    }

    if (in_array($donation['status'], ['delivered', 'cancelled'], true)) {
        jsonResponse(false, "Cannot cancel a {$donation['status']} donation.", null, 422);
    }

    $db->prepare("UPDATE donations SET status = 'cancelled' WHERE id = :id")
       ->execute([':id' => $donationId]);

    // Adjust donor counter
    $db->prepare('UPDATE users SET total_donations = GREATEST(total_donations - 1, 0) WHERE id = :uid')
       ->execute([':uid' => $donation['donor_id']]);

    // Log
    $db->prepare(
        'INSERT INTO activity_log (user_id, action, details) VALUES (:uid, :action, :details)'
    )->execute([
        ':uid'     => $_SESSION['user_id'],
        ':action'  => 'donation_cancelled',
        ':details' => "Admin cancelled donation #{$donationId}",
    ]);

    adminRespond(true, 'Donation cancelled.');
}

/* ================================================================
   Admin Force Status Update (override normal transitions)
   ================================================================ */
function adminForceStatus(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(false, 'Method not allowed.', null, 405);
    }
    if (!validateCSRFToken()) {
        jsonResponse(false, 'Invalid CSRF token.', null, 403);
    }

    $donationId = (int) filter_input(INPUT_POST, 'donation_id', FILTER_VALIDATE_INT);
    $newStatus  = trim(filter_input(INPUT_POST, 'status', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');

    if ($donationId <= 0) {
        jsonResponse(false, 'Valid donation ID is required.', null, 422);
    }

    $validStatuses = ['pending', 'accepted', 'picked_up', 'delivered', 'cancelled'];
    if (!in_array($newStatus, $validStatuses, true)) {
        jsonResponse(false, 'Invalid status value.', null, 422);
    }

    $db   = getDB();
    $stmt = $db->prepare('SELECT id, status FROM donations WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $donationId]);
    $donation = $stmt->fetch();

    if (!$donation) {
        jsonResponse(false, 'Donation not found.', null, 404);
    }

    $db->prepare('UPDATE donations SET status = :status WHERE id = :id')
       ->execute([':status' => $newStatus, ':id' => $donationId]);

    // Log
    $db->prepare(
        'INSERT INTO activity_log (user_id, action, details) VALUES (:uid, :action, :details)'
    )->execute([
        ':uid'     => $_SESSION['user_id'],
        ':action'  => 'admin_force_status',
        ':details' => "Admin forced donation #{$donationId} from '{$donation['status']}' to '{$newStatus}'",
    ]);

    adminRespond(true, "Donation status forced to {$newStatus}.");
}

/* ================================================================
   Helpers
   ================================================================ */

function isAdminAjax(): bool
{
    return !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
        && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

function adminRespond(bool $success, string $message, $data = null): void
{
    if (isAdminAjax()) {
        jsonResponse($success, $message, $data, $success ? 200 : 422);
    }

    $key = $success ? 'flash_success' : 'flash_error';
    $_SESSION[$key] = $message;
    header('Location: ../admin-dashboard.html');
    exit;
}
