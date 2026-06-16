<?php
/**
 * Hunger Relief — Main API Router
 *
 * GET  actions: stats, donations, users, activity, profile
 * POST actions: donate, accept_donation, update_status,
 *               cancel_donation, toggle_user, update_profile
 */

require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {
    // ── GET endpoints ─────────────────────────
    case 'stats':            getStats();           break;
    case 'donations':        getDonations();       break;
    case 'users':            getUsers();           break;
    case 'activity':         getActivity();        break;
    case 'profile':          getProfile();         break;

    // ── POST endpoints ────────────────────────
    case 'donate':           createDonation();     break;
    case 'accept_donation':  acceptDonation();     break;
    case 'update_status':    updateStatus();       break;
    case 'cancel_donation':  cancelDonation();     break;
    case 'toggle_user':      toggleUser();         break;
    case 'update_profile':   updateProfile();      break;

    default:
        jsonResponse(false, 'Unknown API action.', null, 400);
}

/* ================================================================
   GET  /api.php?action=stats
   Public stats + role-specific stats when authenticated
   ================================================================ */
function getStats(): void
{
    $db = getDB();

    // Platform-wide counts
    $donors     = $db->query("SELECT COUNT(*) FROM users WHERE role = 'donor' AND is_active = 1")->fetchColumn();
    $volunteers = $db->query("SELECT COUNT(*) FROM users WHERE role = 'volunteer' AND is_active = 1")->fetchColumn();

    $statusCounts = [];
    $stmt = $db->query("SELECT status, COUNT(*) AS cnt FROM donations GROUP BY status");
    while ($row = $stmt->fetch()) {
        $statusCounts[$row['status']] = (int) $row['cnt'];
    }

    $totalDonations = array_sum($statusCounts);
    $delivered      = $statusCounts['delivered'] ?? 0;

    $data = [
        'total_donors'      => (int) $donors,
        'total_volunteers'  => (int) $volunteers,
        'total_donations'   => $totalDonations,
        'pending_donations' => $statusCounts['pending']   ?? 0,
        'active_donations'  => ($statusCounts['accepted'] ?? 0) + ($statusCounts['picked_up'] ?? 0),
        'delivered'         => $delivered,
        'food_saved'        => $delivered * 10, // rough kg estimate
        'status_breakdown'  => $statusCounts,
    ];

    // Role-specific stats when logged in
    if (isLoggedIn()) {
        $uid  = $_SESSION['user_id'];
        $role = $_SESSION['user_role'];

        if ($role === 'donor') {
            $s = $db->prepare("SELECT COUNT(*) FROM donations WHERE donor_id = :uid");
            $s->execute([':uid' => $uid]);
            $data['my_donations'] = (int) $s->fetchColumn();

            $s = $db->prepare("SELECT COUNT(*) FROM donations WHERE donor_id = :uid AND status = 'delivered'");
            $s->execute([':uid' => $uid]);
            $data['my_delivered'] = (int) $s->fetchColumn();
        }

        if ($role === 'volunteer') {
            $s = $db->prepare("SELECT COUNT(*) FROM donations WHERE volunteer_id = :uid");
            $s->execute([':uid' => $uid]);
            $data['my_pickups'] = (int) $s->fetchColumn();

            $s = $db->prepare("SELECT COUNT(*) FROM donations WHERE volunteer_id = :uid AND status = 'delivered'");
            $s->execute([':uid' => $uid]);
            $data['my_deliveries'] = (int) $s->fetchColumn();
        }
    }

    jsonResponse(true, 'Stats fetched.', $data);
}

/* ================================================================
   GET  /api.php?action=donations[&status=pending]
   ================================================================ */
function getDonations(): void
{
    requireAuth();

    $db   = getDB();
    $uid  = $_SESSION['user_id'];
    $role = $_SESSION['user_role'];

    $statusFilter = filter_input(INPUT_GET, 'status', FILTER_SANITIZE_SPECIAL_CHARS);

    $params = [];
    $where  = [];

    // Role-based scoping
    if ($role === 'donor') {
        $where[]            = 'd.donor_id = :uid';
        $params[':uid']     = $uid;
    } elseif ($role === 'volunteer') {
        // Show pending donations (available) + ones they accepted
        $where[]            = "(d.status = 'pending' OR d.volunteer_id = :uid)";
        $params[':uid']     = $uid;
    }
    // Admin sees all — no extra WHERE

    if ($statusFilter && in_array($statusFilter, ['pending','accepted','picked_up','delivered','cancelled'], true)) {
        $where[]                = 'd.status = :status';
        $params[':status']      = $statusFilter;
    }

    $sql = "SELECT d.*,
                   u_donor.name      AS donor_name,
                   u_donor.email     AS donor_email,
                   u_donor.phone     AS donor_phone,
                   u_vol.name        AS volunteer_name,
                   u_vol.phone       AS volunteer_phone
            FROM donations d
            JOIN users u_donor ON d.donor_id = u_donor.id
            LEFT JOIN users u_vol ON d.volunteer_id = u_vol.id";

    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= ' ORDER BY d.created_at DESC';

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $donations = $stmt->fetchAll();

    // Escape output fields
    foreach ($donations as &$d) {
        $d['food_type']       = htmlspecialchars($d['food_type'], ENT_QUOTES, 'UTF-8');
        $d['description']     = htmlspecialchars($d['description'] ?? '', ENT_QUOTES, 'UTF-8');
        $d['pickup_address']  = htmlspecialchars($d['pickup_address'], ENT_QUOTES, 'UTF-8');
        $d['donor_name']      = htmlspecialchars($d['donor_name'], ENT_QUOTES, 'UTF-8');
        $d['volunteer_name']  = htmlspecialchars($d['volunteer_name'] ?? '', ENT_QUOTES, 'UTF-8');
    }
    unset($d);

    jsonResponse(true, 'Donations fetched.', $donations);
}

/* ================================================================
   POST /api.php?action=donate  (donor only)
   ================================================================ */
function createDonation(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(false, 'Method not allowed.', null, 405);
    }
    if (!validateCSRFToken()) {
        jsonResponse(false, 'Invalid CSRF token.', null, 403);
    }
    requireRole('donor');

    $foodType      = trim(filter_input(INPUT_POST, 'food_type',       FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
    $quantity       = trim(filter_input(INPUT_POST, 'quantity',        FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
    $pickupAddress  = trim(filter_input(INPUT_POST, 'pickup_address',  FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
    $pickupDate     = trim(filter_input(INPUT_POST, 'pickup_date',     FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
    $pickupTime     = trim(filter_input(INPUT_POST, 'pickup_time',     FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
    $expiryDate     = trim(filter_input(INPUT_POST, 'expiry_date',     FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
    $description    = trim(filter_input(INPUT_POST, 'description',     FILTER_SANITIZE_SPECIAL_CHARS) ?? '');

    // Validation
    $errors = [];
    if ($foodType === '')      $errors[] = 'Food type is required.';
    if ($quantity === '')      $errors[] = 'Quantity is required.';
    if ($pickupAddress === '') $errors[] = 'Pickup address is required.';

    if (!empty($pickupDate) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $pickupDate)) {
        $errors[] = 'Invalid pickup date format.';
    }
    if (!empty($pickupTime) && !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $pickupTime)) {
        $errors[] = 'Invalid pickup time format.';
    }
    if (!empty($expiryDate) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiryDate)) {
        $errors[] = 'Invalid expiry date format.';
    }

    if ($errors) {
        jsonResponse(false, implode(' ', $errors), null, 422);
    }

    $db  = getDB();
    $uid = $_SESSION['user_id'];

    $stmt = $db->prepare(
        'INSERT INTO donations
            (donor_id, food_type, quantity, description, pickup_address, pickup_date, pickup_time, expiry_date)
         VALUES
            (:donor, :food, :qty, :desc, :addr, :pdate, :ptime, :edate)'
    );
    $stmt->execute([
        ':donor' => $uid,
        ':food'  => $foodType,
        ':qty'   => $quantity,
        ':desc'  => $description,
        ':addr'  => $pickupAddress,
        ':pdate' => $pickupDate ?: null,
        ':ptime' => $pickupTime ?: null,
        ':edate' => $expiryDate ?: null,
    ]);

    $donationId = (int) $db->lastInsertId();

    // Increment donor counter
    $db->prepare('UPDATE users SET total_donations = total_donations + 1 WHERE id = :uid')
       ->execute([':uid' => $uid]);

    // Log activity
    logActivity($uid, 'donation_created', "Created donation #{$donationId}: {$foodType} ({$quantity})");

    jsonResponse(true, 'Donation created successfully!', ['donation_id' => $donationId]);
}

/* ================================================================
   POST /api.php?action=accept_donation  (volunteer only)
   ================================================================ */
function acceptDonation(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(false, 'Method not allowed.', null, 405);
    }
    if (!validateCSRFToken()) {
        jsonResponse(false, 'Invalid CSRF token.', null, 403);
    }
    requireRole('volunteer');

    $donationId = (int) filter_input(INPUT_POST, 'donation_id', FILTER_VALIDATE_INT);
    if ($donationId <= 0) {
        jsonResponse(false, 'Valid donation ID is required.', null, 422);
    }

    $db   = getDB();
    $uid  = $_SESSION['user_id'];

    // Verify donation is still pending
    $stmt = $db->prepare('SELECT id, status, food_type FROM donations WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $donationId]);
    $donation = $stmt->fetch();

    if (!$donation) {
        jsonResponse(false, 'Donation not found.', null, 404);
    }
    if ($donation['status'] !== 'pending') {
        jsonResponse(false, 'This donation is no longer available.', null, 409);
    }

    // Accept
    $stmt = $db->prepare(
        "UPDATE donations SET status = 'accepted', volunteer_id = :vol WHERE id = :id AND status = 'pending'"
    );
    $stmt->execute([':vol' => $uid, ':id' => $donationId]);

    if ($stmt->rowCount() === 0) {
        jsonResponse(false, 'Could not accept donation — it may have already been taken.', null, 409);
    }

    logActivity($uid, 'donation_accepted', "Accepted donation #{$donationId}: {$donation['food_type']}");

    jsonResponse(true, 'Donation accepted!');
}

/* ================================================================
   POST /api.php?action=update_status
   Allowed transitions: accepted → picked_up → delivered
   ================================================================ */
function updateStatus(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(false, 'Method not allowed.', null, 405);
    }
    if (!validateCSRFToken()) {
        jsonResponse(false, 'Invalid CSRF token.', null, 403);
    }
    requireAuth();

    $donationId = (int) filter_input(INPUT_POST, 'donation_id', FILTER_VALIDATE_INT);
    $newStatus  = trim(filter_input(INPUT_POST, 'status', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');

    if ($donationId <= 0) {
        jsonResponse(false, 'Valid donation ID is required.', null, 422);
    }

    $allowedTransitions = [
        'accepted'  => 'picked_up',
        'picked_up' => 'delivered',
    ];

    $db = getDB();
    $stmt = $db->prepare('SELECT id, status, volunteer_id, donor_id FROM donations WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $donationId]);
    $donation = $stmt->fetch();

    if (!$donation) {
        jsonResponse(false, 'Donation not found.', null, 404);
    }

    // Permission: assigned volunteer or admin
    $uid  = $_SESSION['user_id'];
    $role = $_SESSION['user_role'];
    if ($role !== 'admin' && (int) $donation['volunteer_id'] !== $uid) {
        jsonResponse(false, 'Access denied.', null, 403);
    }

    // Validate transition
    $expected = $allowedTransitions[$donation['status']] ?? null;
    if ($expected === null || $newStatus !== $expected) {
        jsonResponse(false, "Cannot transition from '{$donation['status']}' to '{$newStatus}'.", null, 422);
    }

    $stmt = $db->prepare('UPDATE donations SET status = :status WHERE id = :id');
    $stmt->execute([':status' => $newStatus, ':id' => $donationId]);

    // If delivered, increment volunteer's delivery counter
    if ($newStatus === 'delivered' && $donation['volunteer_id']) {
        $db->prepare('UPDATE users SET total_deliveries = total_deliveries + 1 WHERE id = :uid')
           ->execute([':uid' => $donation['volunteer_id']]);
    }

    logActivity($uid, 'status_updated', "Donation #{$donationId} status → {$newStatus}");

    jsonResponse(true, "Status updated to {$newStatus}.");
}

/* ================================================================
   POST /api.php?action=cancel_donation
   Donor (if pending) or admin can cancel.
   ================================================================ */
function cancelDonation(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(false, 'Method not allowed.', null, 405);
    }
    if (!validateCSRFToken()) {
        jsonResponse(false, 'Invalid CSRF token.', null, 403);
    }
    requireAuth();

    $donationId = (int) filter_input(INPUT_POST, 'donation_id', FILTER_VALIDATE_INT);
    if ($donationId <= 0) {
        jsonResponse(false, 'Valid donation ID is required.', null, 422);
    }

    $db   = getDB();
    $uid  = $_SESSION['user_id'];
    $role = $_SESSION['user_role'];

    $stmt = $db->prepare('SELECT id, status, donor_id FROM donations WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $donationId]);
    $donation = $stmt->fetch();

    if (!$donation) {
        jsonResponse(false, 'Donation not found.', null, 404);
    }

    // Permission check
    if ($role === 'admin') {
        // Admin can cancel anything not already delivered/cancelled
        if (in_array($donation['status'], ['delivered', 'cancelled'], true)) {
            jsonResponse(false, "Cannot cancel a {$donation['status']} donation.", null, 422);
        }
    } elseif ((int) $donation['donor_id'] === $uid) {
        if ($donation['status'] !== 'pending') {
            jsonResponse(false, 'You can only cancel pending donations.', null, 422);
        }
    } else {
        jsonResponse(false, 'Access denied.', null, 403);
    }

    $stmt = $db->prepare("UPDATE donations SET status = 'cancelled' WHERE id = :id");
    $stmt->execute([':id' => $donationId]);

    // Decrement donor counter
    $db->prepare('UPDATE users SET total_donations = GREATEST(total_donations - 1, 0) WHERE id = :uid')
       ->execute([':uid' => $donation['donor_id']]);

    logActivity($uid, 'donation_cancelled', "Cancelled donation #{$donationId}");

    jsonResponse(true, 'Donation cancelled.');
}

/* ================================================================
   GET  /api.php?action=users[&role=donor]  (admin only)
   ================================================================ */
function getUsers(): void
{
    requireRole('admin');

    $db         = getDB();
    $roleFilter = filter_input(INPUT_GET, 'role', FILTER_SANITIZE_SPECIAL_CHARS);

    $params = [];
    $sql    = 'SELECT id, name, email, phone, role, address, avatar_color,
                      is_active, total_donations, total_deliveries, created_at
               FROM users';

    if ($roleFilter && in_array($roleFilter, ['donor', 'volunteer', 'admin'], true)) {
        $sql .= ' WHERE role = :role';
        $params[':role'] = $roleFilter;
    }

    $sql .= ' ORDER BY created_at DESC';

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll();

    // Escape output
    foreach ($users as &$u) {
        $u['name']    = htmlspecialchars($u['name'], ENT_QUOTES, 'UTF-8');
        $u['email']   = htmlspecialchars($u['email'], ENT_QUOTES, 'UTF-8');
        $u['phone']   = htmlspecialchars($u['phone'] ?? '', ENT_QUOTES, 'UTF-8');
        $u['address'] = htmlspecialchars($u['address'] ?? '', ENT_QUOTES, 'UTF-8');
    }
    unset($u);

    jsonResponse(true, 'Users fetched.', $users);
}

/* ================================================================
   POST /api.php?action=toggle_user  (admin only)
   ================================================================ */
function toggleUser(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(false, 'Method not allowed.', null, 405);
    }
    if (!validateCSRFToken()) {
        jsonResponse(false, 'Invalid CSRF token.', null, 403);
    }
    requireRole('admin');

    $targetId = (int) filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
    if ($targetId <= 0) {
        jsonResponse(false, 'Valid user ID is required.', null, 422);
    }

    $db = getDB();

    // Don't let admin deactivate themselves
    if ($targetId === $_SESSION['user_id']) {
        jsonResponse(false, 'You cannot deactivate your own account.', null, 422);
    }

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
    logActivity($_SESSION['user_id'], 'user_toggled', "User #{$targetId} ({$user['name']}) {$label}");

    jsonResponse(true, "User {$label} successfully.", ['is_active' => (bool) $newStatus]);
}

/* ================================================================
   GET  /api.php?action=activity
   ================================================================ */
function getActivity(): void
{
    requireAuth();

    $db   = getDB();
    $uid  = $_SESSION['user_id'];
    $role = $_SESSION['user_role'];

    if ($role === 'admin') {
        $stmt = $db->prepare(
            'SELECT a.*, u.name AS user_name
             FROM activity_log a
             JOIN users u ON a.user_id = u.id
             ORDER BY a.created_at DESC
             LIMIT 50'
        );
        $stmt->execute();
    } else {
        $stmt = $db->prepare(
            'SELECT a.*, u.name AS user_name
             FROM activity_log a
             JOIN users u ON a.user_id = u.id
             WHERE a.user_id = :uid
             ORDER BY a.created_at DESC
             LIMIT 30'
        );
        $stmt->execute([':uid' => $uid]);
    }

    $activities = $stmt->fetchAll();

    // Escape
    foreach ($activities as &$a) {
        $a['action']    = htmlspecialchars($a['action'], ENT_QUOTES, 'UTF-8');
        $a['details']   = htmlspecialchars($a['details'] ?? '', ENT_QUOTES, 'UTF-8');
        $a['user_name'] = htmlspecialchars($a['user_name'], ENT_QUOTES, 'UTF-8');
    }
    unset($a);

    jsonResponse(true, 'Activity fetched.', $activities);
}

/* ================================================================
   GET  /api.php?action=profile
   ================================================================ */
function getProfile(): void
{
    requireAuth();

    $db   = getDB();
    $stmt = $db->prepare(
        'SELECT id, name, email, phone, role, address, avatar_color,
                total_donations, total_deliveries, created_at
         FROM users WHERE id = :uid LIMIT 1'
    );
    $stmt->execute([':uid' => $_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user) {
        jsonResponse(false, 'User not found.', null, 404);
    }

    // Escape
    $user['name']    = htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8');
    $user['email']   = htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8');
    $user['phone']   = htmlspecialchars($user['phone'] ?? '', ENT_QUOTES, 'UTF-8');
    $user['address'] = htmlspecialchars($user['address'] ?? '', ENT_QUOTES, 'UTF-8');

    jsonResponse(true, 'Profile fetched.', $user);
}

/* ================================================================
   POST /api.php?action=update_profile
   ================================================================ */
function updateProfile(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(false, 'Method not allowed.', null, 405);
    }
    if (!validateCSRFToken()) {
        jsonResponse(false, 'Invalid CSRF token.', null, 403);
    }
    requireAuth();

    $name    = trim(filter_input(INPUT_POST, 'name',    FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
    $phone   = trim(filter_input(INPUT_POST, 'phone',   FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
    $address = trim(filter_input(INPUT_POST, 'address', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');

    if ($name === '') {
        jsonResponse(false, 'Name is required.', null, 422);
    }

    $db = getDB();
    $stmt = $db->prepare(
        'UPDATE users SET name = :name, phone = :phone, address = :addr WHERE id = :uid'
    );
    $stmt->execute([
        ':name' => $name,
        ':phone' => $phone,
        ':addr'  => $address,
        ':uid'   => $_SESSION['user_id'],
    ]);

    // Update session name
    $_SESSION['user_name'] = $name;

    logActivity($_SESSION['user_id'], 'profile_updated', 'Profile information updated.');

    jsonResponse(true, 'Profile updated successfully.');
}

/* ================================================================
   Helper: log activity
   ================================================================ */
function logActivity(int $userId, string $action, string $details): void
{
    $db = getDB();
    $stmt = $db->prepare(
        'INSERT INTO activity_log (user_id, action, details) VALUES (:uid, :action, :details)'
    );
    $stmt->execute([
        ':uid'     => $userId,
        ':action'  => $action,
        ':details' => $details,
    ]);
}
