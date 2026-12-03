<?php
require_once __DIR__ . '/includes/auth.php';

// A user who is already logged in goes straight to the gift card list.
resumeExistingSession();
if (isLoggedIn()) {
    header('Location: card-list.php');
    exit();
}

// General message only: it never says whether the username or the password was wrong.
$errorMessage = isset($_GET['error']) ? 'Invalid username or password.' : '';

$noticeMessage = '';
if (isset($_GET['logged_out'])) {
    $noticeMessage = 'You have been logged out.';
} elseif (isset($_GET['expired'])) {
    $noticeMessage = 'Your session expired. Please log in again.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AirAsia Rewards - Login</title>
    <link rel="stylesheet" href="css/styles.css">
</head>
<body>
    <header>
        <h1>AirAsia Rewards</h1>
    </header>
    <main>
        <section class="card-panel login-panel">
            <h2>User Login</h2>

            <?php if ($errorMessage !== ''): ?>
                <div class="alert alert-error" role="alert">
                    <?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <?php if ($noticeMessage !== ''): ?>
                <div class="alert alert-success" role="status">
                    <?= htmlspecialchars($noticeMessage, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <form action="authenticate.php" method="post">
                <div class="form-group">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" class="form-control"
                           required autocomplete="username" placeholder="Enter your username">
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" class="form-control"
                           required autocomplete="current-password" placeholder="Enter your password">
                </div>
                <button type="submit" class="btn btn-primary" style="width: 100%;">Login</button>
            </form>
        </section>
    </main>
</body>
</html>
