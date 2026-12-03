<?php
// Processes the login form from login.php. No HTML is displayed here.
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';

// Login only accepts POST so the password is never placed in the URL.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: login.php');
    exit();
}

// Non-text values (such as arrays from a tampered form) are treated as blank.
$userName = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
$password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

$user = null;
if ($userName !== '' && $password !== '') {
    $user = authenticateUser(getDbConnection(), $userName, $password);
}

if ($user === null) {
    // Same general message for a blank field, unknown username, or wrong password.
    // No session is created for a failed login.
    header('Location: login.php?error=1', true, 303);
    exit();
}

// Successful login: create the session, then go to the gift card list.
logInUser($user);

header('Location: card-list.php', true, 303);
exit();
