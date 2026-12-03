<?php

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
// Pages such as login.php use this so visiting them does not create an empty session.
function resumeExistingSession(): void
{
    if (isset($_COOKIE[session_name()])) {
        startSecureSession();
    }
}

// Finds one user by userName with a prepared statement. Returns the row or null.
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

    // Store only what later pages need to identify the user and check the role.
    // The password hash is never stored in the session.
    $_SESSION = [
        'userId' => (int)$user['userId'],
        'userName' => $user['userName'],
        'role' => $user['role'],
    ];
}

// True when the current session belongs to a logged-in user.
function isLoggedIn(): bool
{
    return isset($_SESSION['userId']);
}