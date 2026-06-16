<?php
/**
 * Hunger Relief — Volunteer Handler
 *
 * Secured endpoint for volunteers to:
 *  - Accept pending donations
 *  - Update donation status (accepted → picked_up → delivered)
 *
 * Supports both form-based (redirect) and AJAX (JSON) responses.
 */

require_once __DIR__ . '/config.php';

// ── Auth guard: must be a logged-in volunteer ──
if (!isLoggedIn() || $_SESSION['user_role'] !== 'volunteer') {
    if (isAjax()) {
        jsonResponse(false, 'Access denied. Volunteer role required.', null, 403);
    }
    header('Location: ../login.html');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (isAjax()) {
        jsonResponse(false, 'Method not allowed.', null, 405);
    }
    header('Location: ../volunteer-dashboard.html');
    exit;
}

// ── CSRF validation ──
if (!validateCSRFToken()) {
    if (isAjax()) {
        jsonResponse(false, 'Invalid CSRF token.', null, 403);
    }
    $_SESSION['flash_error'] = 'Security token expired. Please try again.';
    header('Location: ../volunteer-dashboard.html');
    exit;
}

$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';

switch ($action) {
    case 'accept':
        handleAccept();
        break;
    case 'update_status':
        handleUpdateStatus();
        break;
    default:
        if (isAjax()) {
            jsonResponse(false, 'Invalid action.', null, 400);
        }
        $_SESSION['flash_error'] = 'Invalid action.';
        header('Location: ../volunteer-dashboard.html');
        exit;
}

// ─────────────────────────────────────────────────────
// Accept a pending donation
// ─────────────────────────────────────────────────────
function handleAccept(): void
{
    $donationId = (int) filter_input(INPUT_POST, 'donation_id', FILTER_VALIDATE_INT);
    if ($donationId <= 0) {
        respond(false, 'Valid donation ID is required.');
        return;
    }

    $db  = getDB();
    $uid = $_SESSION['user_id'];

    // Verify donation exists and is pending
    $stmt = $db->prepare('SELECT id, status, food_type FROM donations WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $donationId]);
    $donation = $stmt->fetch();

    if (!$donation) {
        respond(false, 'Donation not found.');
        return;
    }
    if ($donation['status'] !== 'pending') {
        respond(false, 'This donation is no longer available.');
        return;
    }

    // Accept: set volunteer_id and status
    $stmt = $db->prepare(
        "UPDATE donations SET status = 'accepted', volunteer_id = :vol
         WHERE id = :id AND status = 'pending'"
    );
    $stmt->execute([':vol' => $uid, ':id' => $donationId]);

    if ($stmt->rowCount() === 0) {
        respond(false, 'Could not accept — already taken by another volunteer.');
        return;
    }

    // Log
    $db->prepare(
        'INSERT INTO activity_log (user_id, action, details) VALUES (:uid, :action, :details)'
    )->execute([
        ':uid'     => $uid,
        ':action'  => 'donation_accepted',
        ':details' => "Accepted donation #{$donationId}: {$donation['food_type']}",
    ]);

    respond(true, 'Donation accepted successfully!');
}

// ─────────────────────────────────────────────────────
// Update donation status (accepted→picked_up→delivered)
// ─────────────────────────────────────────────────────
function handleUpdateStatus(): void
{
    $donationId = (int) filter_input(INPUT_POST, 'donation_id', FILTER_VALIDATE_INT);
    $newStatus  = trim(filter_input(INPUT_POST, 'status', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');

    if ($donationId <= 0) {
        respond(false, 'Valid donation ID is required.');
        return;
    }

    $allowedTransitions = [
        'accepted'  => 'picked_up',
        'picked_up' => 'delivered',
    ];

    $db  = getDB();
    $uid = $_SESSION['user_id'];

    $stmt = $db->prepare(
        'SELECT id, status, volunteer_id FROM donations WHERE id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $donationId]);
    $donation = $stmt->fetch();

    if (!$donation) {
        respond(false, 'Donation not found.');
        return;
    }

    // Only the assigned volunteer can update
    if ((int) $donation['volunteer_id'] !== $uid) {
        respond(false, 'Access denied — you are not assigned to this donation.');
        return;
    }

    // Validate transition
    $expected = $allowedTransitions[$donation['status']] ?? null;
    if ($expected === null || $newStatus !== $expected) {
        respond(false, "Cannot transition from '{$donation['status']}' to '{$newStatus}'.");
        return;
    }

    $db->prepare('UPDATE donations SET status = :status WHERE id = :id')
       ->execute([':status' => $newStatus, ':id' => $donationId]);

    // If delivered, bump counter
    if ($newStatus === 'delivered') {
        $db->prepare('UPDATE users SET total_deliveries = total_deliveries + 1 WHERE id = :uid')
           ->execute([':uid' => $uid]);
    }

    // Log
    $db->prepare(
        'INSERT INTO activity_log (user_id, action, details) VALUES (:uid, :action, :details)'
    )->execute([
        ':uid'     => $uid,
        ':action'  => 'status_updated',
        ':details' => "Donation #{$donationId} status → {$newStatus}",
    ]);

    respond(true, "Status updated to {$newStatus}.");
}

// ─────────────────────────────────────────────────────
// Helpers
// ─────────────────────────────────────────────────────

/**
 * Detect AJAX request.
 */
function isAjax(): bool
{
    return !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
        && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

/**
 * Respond via JSON (AJAX) or redirect (form).
 */
function respond(bool $success, string $message): void
{
    if (isAjax()) {
        jsonResponse($success, $message, null, $success ? 200 : 422);
    }

    $key = $success ? 'flash_success' : 'flash_error';
    $_SESSION[$key] = $message;
    header('Location: ../volunteer-dashboard.html');
    exit;
}
