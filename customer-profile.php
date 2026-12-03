<?php
// Customer profile and account points (Customer only, read only).
// The customer is identified only from the session. This page reads no user or
// account ID from the URL, so changing a URL parameter cannot show another customer.
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/authorization.php';
require_once __DIR__ . '/includes/customers.php';

$pdo = getDbConnection();
$currentUser = requireLogin($pdo);
requireRole($currentUser, ROLES_VIEW_PROFILE);

$userId = (int)$currentUser['userId'];
$accounts = findAccountsByUserId($pdo, $userId);       // USER 1 --< ACCOUNT
$redemptions = findRedemptionsByUserId($pdo, $userId); // ACCOUNT 1 --< REDEMPTION

$pageTitle = 'My Profile - AirAsia Rewards';
require_once __DIR__ . '/includes/header.php';
?>

<section class="card-panel">
    <h2>My Profile</h2>
    <div class="info-row"><span class="info-label">Username:</span> <?= htmlspecialchars($currentUser['userName'], ENT_QUOTES, 'UTF-8') ?></div>
    <div class="info-row"><span class="info-label">First Name:</span> <?= htmlspecialchars($currentUser['firstName'], ENT_QUOTES, 'UTF-8') ?></div>
    <div class="info-row"><span class="info-label">Last Name:</span> <?= htmlspecialchars($currentUser['lastName'], ENT_QUOTES, 'UTF-8') ?></div>
    <div class="info-row"><span class="info-label">Role:</span> <?= htmlspecialchars($currentUser['role'], ENT_QUOTES, 'UTF-8') ?></div>
</section>

<section class="card-panel" style="margin-top: 1.5rem;">
    <h2>Rewards Account<?= count($accounts) === 1 ? '' : 's' ?></h2>
    <?php if (empty($accounts)): ?>
        <p>No rewards account is linked to your profile.</p>
    <?php else: ?>
        <table class="data-table">
            <tr>
                <th>Account ID</th>
                <th>Account Type</th>
                <th>Available Points</th>
            </tr>
            <?php foreach ($accounts as $account): ?>
                <tr>
                    <td><?= (int)$account['accountId'] ?></td>
                    <td><?= htmlspecialchars($account['accountType'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="points-cell"><?= number_format((int)$account['points']) ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <div class="action-buttons">
            <a href="redeem.php" class="btn btn-primary">Redeem a Gift Card</a>
        </div>
    <?php endif; ?>
</section>

<section class="card-panel" style="margin-top: 1.5rem;">
    <h2>Redemption History</h2>
    <?php if (empty($redemptions)): ?>
        <p>You have not redeemed any gift cards yet.</p>
    <?php else: ?>
        <table class="data-table">
            <tr>
                <th>Date (UTC)</th>
                <th>Gift Card</th>
                <th>Account</th>
                <th>Points Redeemed</th>
            </tr>
            <?php foreach ($redemptions as $redemption): ?>
                <tr>
                    <td><?= htmlspecialchars($redemption['date'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($redemption['cardName'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($redemption['accountType'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= number_format((int)$redemption['pointsRedeemed']) ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
