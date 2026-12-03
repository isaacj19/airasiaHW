<?php
// Authentication helpers: session setup, login, session protection, logout, and CSRF tokens.
// Every protected page calls requireLogin() before it sends any HTML.

const SESSION_TIMEOUT_SECONDS = 1200; // 20 minutes of inactivity ends the session

// Sends a redirect and stops the script so no protected content is displayed afterward.
function redirectTo(string $location, int $statusCode = 302): void
{
    header('Location: ' . $location, true, $statusCode);
    exit();
}

// Starts the PHP session with safer cookie settings.
// Cookie settings must be applied before session_start().
function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    session_set_cookie_params([
        'lifetime' => 0,          // cookie ends when the browser closes
        'path' => '/',
        'secure' => $https,       // send only over HTTPS when the site uses HTTPS (Codespaces does)
        'httponly' => true,       // JavaScript cannot read the session cookie
        'samesite' => 'Lax',      // limits sending the cookie on cross-site requests
    ]);

    session_start();
}

// Resumes a session only if the browser already has a session cookie.
// This way, visiting login.php or failing a login does not create an empty session.
function resumeExistingSession(): void
{
    if (isset($_COOKIE[session_name()])) {
        startSecureSession();
    }
}

// Finds one user by userName with a prepared statement. Returns the row (including the
// password hash, for verification only) or null.
function findUserByUserName(PDO $pdo, string $userName): ?array
{
    $stmt = $pdo->prepare(
        'SELECT userId, userName, password, firstName, lastName, role
         FROM USER
         WHERE userName = :userName'
    );
    $stmt->execute([':userName' => $userName]);
    $user = $stmt->fetch();

    return ($user === false) ? null : $user;
}

// Finds one user by userId. Never returns the password hash.
function findUserById(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT userId, userName, firstName, lastName, role
         FROM USER
         WHERE userId = :userId'
    );
    $stmt->execute([':userId' => $userId]);
    $user = $stmt->fetch();

    return ($user === false) ? null : $user;
}

// Checks a username and password. Returns the user row on success, or null on any failure.
// The caller cannot tell whether the username or the password was wrong.
function authenticateUser(PDO $pdo, string $userName, string $password): ?array
{
    $user = findUserByUserName($pdo, $userName);

    if ($user === null) {
        // Run password_verify against a throwaway hash so a missing username takes
        // about as long as a wrong password. This avoids revealing which usernames exist.
        password_verify($password, '$2y$10$Cbe15cP6.vifVq19wkNASuY3yLGaOiyObVn2yN4T0Ns8cKlHQTWFm');
        return null;
    }

    if (!password_verify($password, $user['password'])) {
        return null;
    }

    return $user;
}

// Starts the authenticated session. Call only after authenticateUser() succeeds.
function logInUser(array $user): void
{
    startSecureSession();

    // New session ID after login prevents session fixation.
    session_regenerate_id(true);

    // Store only what later pages need to identify the user and check the role,
    // plus the time of the last request for the inactivity timeout.
    // The password hash is never stored in the session.
    $_SESSION = [
        'userId' => (int)$user['userId'],
        'userName' => $user['userName'],
        'role' => $user['role'],
        'lastActivity' => time(),
    ];
}

// True when the current session belongs to a logged-in user.
function isLoggedIn(): bool
{
    return isset($_SESSION['userId']);
}

// Session protection for every page except login.php and authenticate.php.
// Redirects to login.php (and stops the script) if the user is not logged in,
// the session has been idle too long, or the account no longer exists.
// Returns the current user, reloaded from the database so the role is trusted data.
function requireLogin(PDO $pdo): array
{
    resumeExistingSession();

    if (!isLoggedIn()) {
        redirectTo('login.php');
    }

    $lastActivity = (int)($_SESSION['lastActivity'] ?? 0);
    if (time() - $lastActivity > SESSION_TIMEOUT_SECONDS) {
        logOutUser();
        redirectTo('login.php?expired=1');
    }

    $user = findUserById($pdo, (int)$_SESSION['userId']);
    if ($user === null) {
        logOutUser();
        redirectTo('login.php');
    }

    // Refresh the session with current database values.
    $_SESSION['lastActivity'] = time();
    $_SESSION['userName'] = $user['userName'];
    $_SESSION['role'] = $user['role'];

    return $user;
}

// Ends the session completely: clears the values, expires the cookie, destroys the session.
function logOutUser(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }

    session_destroy();
}

// Returns this session's CSRF token, creating it on first use.
// Every form that changes data includes it as a hidden field.
function csrfToken(): string
{
    if (empty($_SESSION['csrfToken'])) {
        $_SESSION['csrfToken'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrfToken'];
}

// Hidden form field containing the CSRF token.
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="'
        . htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') . '">';
}

// Stops the request if the submitted CSRF token is missing or does not match the session.
function verifyCsrfToken(array $input): void
{
    $submitted = $input['csrf_token'] ?? '';
    $expected = $_SESSION['csrfToken'] ?? '';

    if (!is_string($submitted) || $expected === '' || !hash_equals($expected, $submitted)) {
        http_response_code(400);
        exit('This form has expired or is invalid. Please go back, reload the page, and try again.');
    }
}
