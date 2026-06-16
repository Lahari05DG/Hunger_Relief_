<?php
/**
 * Hunger Relief — Donation Page Handler
 *
 * Secured endpoint for donors to submit food donations via a
 * traditional HTML form (non-AJAX). Redirects back to the
 * donor dashboard on success.
 */

require_once __DIR__ . '/config.php';

// ── Auth guard: must be a logged-in donor ──
if (!isLoggedIn() || $_SESSION['user_role'] !== 'donor') {
    header('Location: ../login.html');
    exit;
}

// Only process POST submissions
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../donor-dashboard.html');
    exit;
}

// ── CSRF validation ──
if (!validateCSRFToken()) {
    $_SESSION['flash_error'] = 'Security token expired. Please try again.';
    header('Location: ../donor-dashboard.html');
    exit;
}

// ── Collect & validate inputs ──
$foodType      = trim(filter_input(INPUT_POST, 'food_type',      FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
$quantity       = trim(filter_input(INPUT_POST, 'quantity',       FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
$pickupAddress  = trim(filter_input(INPUT_POST, 'pickup_address', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
$pickupDate     = trim(filter_input(INPUT_POST, 'pickup_date',    FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
$pickupTime     = trim(filter_input(INPUT_POST, 'pickup_time',    FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
$expiryDate     = trim(filter_input(INPUT_POST, 'expiry_date',    FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
$description    = trim(filter_input(INPUT_POST, 'description',    FILTER_SANITIZE_SPECIAL_CHARS) ?? '');

$errors = [];

if ($foodType === '') {
    $errors[] = 'Food type is required.';
}
if ($quantity === '') {
    $errors[] = 'Quantity is required.';
}
if ($pickupAddress === '') {
    $errors[] = 'Pickup address is required.';
}
if (!empty($pickupDate) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $pickupDate)) {
    $errors[] = 'Invalid pickup date format (expected YYYY-MM-DD).';
}
if (!empty($pickupTime) && !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $pickupTime)) {
    $errors[] = 'Invalid pickup time format (expected HH:MM).';
}
if (!empty($expiryDate) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiryDate)) {
    $errors[] = 'Invalid expiry date format (expected YYYY-MM-DD).';
}

if (!empty($errors)) {
    $_SESSION['flash_error'] = implode(' ', $errors);
    header('Location: ../donor-dashboard.html');
    exit;
}

// ── Insert donation with prepared statement ──
try {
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
        ':pdate' => $pickupDate  ?: null,
        ':ptime' => $pickupTime  ?: null,
        ':edate' => $expiryDate  ?: null,
    ]);

    $donationId = (int) $db->lastInsertId();

    // Increment donor's donation count
    $db->prepare('UPDATE users SET total_donations = total_donations + 1 WHERE id = :uid')
       ->execute([':uid' => $uid]);

    // Log activity
    $db->prepare(
        'INSERT INTO activity_log (user_id, action, details) VALUES (:uid, :action, :details)'
    )->execute([
        ':uid'     => $uid,
        ':action'  => 'donation_created',
        ':details' => "Created donation #{$donationId}: {$foodType} ({$quantity})",
    ]);

    $_SESSION['flash_success'] = 'Donation submitted successfully!';
} catch (PDOException $e) {
    error_log('Donation insert failed: ' . $e->getMessage());
    $_SESSION['flash_error'] = 'Something went wrong. Please try again.';
}

header('Location: ../donor-dashboard.html');
exit;
