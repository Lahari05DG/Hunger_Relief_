<?php
/**
 * Hunger Relief — Authentication Endpoint
 *
 * POST actions: register, login, logout
 * GET  actions: check (session status), csrf (get token)
 */

require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

// Determine requested action
$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {
    case 'register':
        handleRegister();
        break;
    case 'login':
        handleLogin();
        break;
    case 'logout':
        handleLogout();
        break;
    case 'check':
        handleCheck();
        break;
    case 'csrf':
        handleCsrf();
        break;
    default:
        jsonResponse(false, 'Invalid authentication action.', null, 400);
}

// ──────────────────────────────────────────────
// Register
// ──────────────────────────────────────────────
function handleRegister(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(false, 'Method not allowed.', null, 405);
    }

    if (!validateCSRFToken()) {
        jsonResponse(false, 'Invalid CSRF token.', null, 403);
    }

    // Collect & sanitise inputs
    $name             = trim(filter_input(INPUT_POST, 'name', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
    $email            = trim(filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL) ?? '');
    $phone            = trim(filter_input(INPUT_POST, 'phone', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');
    $password         = $_POST['password'] ?? '';
    $confirmPassword  = $_POST['confirm_password'] ?? '';
    $role             = trim(filter_input(INPUT_POST, 'role', FILTER_SANITIZE_SPECIAL_CHARS) ?? '');

    // --- Validation ---
    $errors = [];

    if ($name === '') {
        $errors[] = 'Name is required.';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email is required.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }
    if (!in_array($role, ['donor', 'volunteer'], true)) {
        $errors[] = 'Role must be donor or volunteer.';
    }

    if (!empty($errors)) {
        jsonResponse(false, implode(' ', $errors), null, 422);
    }

    $db = getDB();

    // Check email uniqueness
    $stmt = $db->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);

    if ($stmt->fetch()) {
        jsonResponse(false, 'Email is already registered.', null, 409);
    }

    // Hash password
    $passwordHash = password_hash($password, PASSWORD_BCRYPT);

    // Random avatar colour
    $colours = ['#10B981', '#3B82F6', '#8B5CF6', '#EF4444', '#F59E0B', '#EC4899'];
    $avatarColor = $colours[array_rand($colours)];

    // Insert user
    $stmt = $db->prepare(
        'INSERT INTO users (name, email, phone, password_hash, role, avatar_color)
         VALUES (:name, :email, :phone, :hash, :role, :color)'
    );
    $stmt->execute([
        ':name'  => $name,
        ':email' => $email,
        ':phone' => $phone,
        ':hash'  => $passwordHash,
        ':role'  => $role,
        ':color' => $avatarColor,
    ]);

    $userId = (int) $db->lastInsertId();

    // Log activity
    $log = $db->prepare(
        'INSERT INTO activity_log (user_id, action, details) VALUES (:uid, :action, :details)'
    );
    $log->execute([
        ':uid'     => $userId,
        ':action'  => 'register',
        ':details' => "New {$role} registered: {$name}",
    ]);

    jsonResponse(true, 'Registration successful! Please log in.', [
        'user_id' => $userId,
    ]);
}

// ──────────────────────────────────────────────
// Login
// ──────────────────────────────────────────────
function handleLogin(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(false, 'Method not allowed.', null, 405);
    }

    if (!validateCSRFToken()) {
        jsonResponse(false, 'Invalid CSRF token.', null, 403);
    }

    $email    = trim(filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL) ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        jsonResponse(false, 'Email and password are required.', null, 422);
    }

    $db   = getDB();
    $stmt = $db->prepare(
        'SELECT id, name, email, password_hash, role, is_active, avatar_color
         FROM users WHERE email = :email LIMIT 1'
    );
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        jsonResponse(false, 'Invalid email or password.', null, 401);
    }

    if (!$user['is_active']) {
        jsonResponse(false, 'Your account has been deactivated. Contact admin.', null, 403);
    }

    // Regenerate session ID to prevent fixation
    session_regenerate_id(true);

    $_SESSION['user_id']    = (int) $user['id'];
    $_SESSION['user_name']  = $user['name'];
    $_SESSION['user_role']  = $user['role'];
    $_SESSION['user_email'] = $user['email'];

    // Determine redirect URL based on role
    $redirectMap = [
        'donor'     => 'donor-dashboard.html',
        'volunteer' => 'volunteer-dashboard.html',
        'admin'     => 'admin-dashboard.html',
    ];
    $redirect = $redirectMap[$user['role']] ?? 'index.html';

    // Log activity
    $log = $db->prepare(
        'INSERT INTO activity_log (user_id, action, details) VALUES (:uid, :action, :details)'
    );
    $log->execute([
        ':uid'     => $user['id'],
        ':action'  => 'login',
        ':details' => 'User logged in.',
    ]);

    jsonResponse(true, 'Login successful!', [
        'user'     => [
            'id'           => (int) $user['id'],
            'name'         => $user['name'],
            'email'        => $user['email'],
            'role'         => $user['role'],
            'avatar_color' => $user['avatar_color'],
        ],
        'redirect' => $redirect,
    ]);
}

// ──────────────────────────────────────────────
// Logout
// ──────────────────────────────────────────────
function handleLogout(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $p['path'],
            $p['domain'],
            $p['secure'],
            $p['httponly']
        );
    }

    session_destroy();
    jsonResponse(true, 'Logged out successfully.');
}

// ──────────────────────────────────────────────
// Session check
// ──────────────────────────────────────────────
function handleCheck(): void
{
    if (isLoggedIn()) {
        jsonResponse(true, 'Authenticated.', [
            'user' => [
                'id'    => $_SESSION['user_id'],
                'name'  => $_SESSION['user_name'],
                'role'  => $_SESSION['user_role'],
                'email' => $_SESSION['user_email'],
            ],
            'csrf_token' => generateCSRFToken(),
        ]);
    }

    jsonResponse(false, 'Not authenticated.', [
        'csrf_token' => generateCSRFToken(),
    ], 401);
}

// ──────────────────────────────────────────────
// Return CSRF token (for JS to embed in AJAX)
// ──────────────────────────────────────────────
function handleCsrf(): void
{
    jsonResponse(true, 'CSRF token generated.', [
        'csrf_token' => generateCSRFToken(),
    ]);
}
