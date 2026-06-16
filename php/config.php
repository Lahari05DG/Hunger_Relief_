<?php
/**
 * Hunger Relief — Centralized Configuration
 *
 * Provides:
 *  - Database constants & PDO factory
 *  - Secure session start
 *  - CSRF token helpers
 *  - JSON response helper
 */

// ──────────────────────────────────────────────
// 1. Database constants
// ──────────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_NAME', 'hunger_relief');
define('DB_USER', 'root');
define('DB_PASS', '');           // Reset to empty
define('DB_CHARSET', 'utf8mb4');

/**
 * Return a shared PDO instance (singleton per request).
 */
function getDB(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_NAME,
            DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_PERSISTENT         => true,
        ];

        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    }

    return $pdo;
}

// ──────────────────────────────────────────────
// 2. Secure session start
// ──────────────────────────────────────────────
function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isSecure,
        'httponly'  => true,
        'samesite'  => 'Strict',
    ]);

    session_start();
}

// Start session on every include
startSecureSession();

// ──────────────────────────────────────────────
// 3. CSRF helpers
// ──────────────────────────────────────────────

/**
 * Generate (or return existing) CSRF token for the current session.
 */
function generateCSRFToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validate the CSRF token sent with a POST request.
 * Accepts the token from $_POST['csrf_token'] or the X-CSRF-Token header.
 *
 * @return bool  True when valid.
 */
function validateCSRFToken(): bool
{
    $token = $_POST['csrf_token']
        ?? $_SERVER['HTTP_X_CSRF_TOKEN']
        ?? '';

    if (empty($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $token);
}

// ──────────────────────────────────────────────
// 4. JSON response helper
// ──────────────────────────────────────────────

/**
 * Send a JSON response and terminate.
 *
 * @param bool        $success
 * @param string      $message
 * @param mixed|null  $data
 * @param int         $httpCode
 */
function jsonResponse(bool $success, string $message, $data = null, int $httpCode = 200): void
{
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data'    => $data,
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

// ──────────────────────────────────────────────
// 5. Auth guard helpers
// ──────────────────────────────────────────────

/**
 * Check if the current session belongs to an authenticated user.
 */
function isLoggedIn(): bool
{
    return !empty($_SESSION['user_id']);
}

/**
 * Require authentication — send 401 JSON if not logged in.
 */
function requireAuth(): void
{
    if (!isLoggedIn()) {
        jsonResponse(false, 'Authentication required.', null, 401);
    }
}

/**
 * Require a specific role — send 403 JSON if role mismatch.
 *
 * @param string|array $roles  Allowed role(s).
 */
function requireRole($roles): void
{
    requireAuth();
    $roles = (array) $roles;
    if (!in_array($_SESSION['user_role'], $roles, true)) {
        jsonResponse(false, 'Access denied.', null, 403);
    }
}
