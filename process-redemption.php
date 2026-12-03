<?php
// Use case 8: Redeem gift cards, steps 2 to 4.
//   POST                         -> checks points and runs the redemption transaction
//                                   success:  redirects to ?redeem_id=N (so a refresh cannot redeem twice)
//                                   failure:  shows the unsuccessful page; nothing is changed
//   GET ?redeem_id=N             -> success page for one of the logged-in user's redemptions
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/validation.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/authorization.php';
require_once __DIR__ . '/includes/redemption.php';

$pdo = getDbConnection();
$currentUser = requireLogin($pdo);
requireRole($currentUser, ROLES_REDEEM);

$userId = (int)$currentUser['userId']; // the customer always comes from the session, never the form

$receipt = null;
$failure = null; // ['title' => ..., 'message' => ..., 'card' => ..., 'account' => ...]

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken($_POST);

    $cardId = validateCardId($_POST['card_id'] ?? null);
    $accountId = validateAccountId($_POST['account_id'] ?? null);

    if ($cardId === null || $accountId === null) {
        http_response_code(400);
        $failure = [
            'title' => 'Redemption Unsuccessful',
            'message' => 'The redemption request was incomplete. Please select a gift card and try again.',
        ];
    } else {
        try {
            $result = redeemGiftCard($pdo, $userId, $accountId, $cardId);
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $result = ['status' => 'error'];
        }

        switch ($result['status']) {
            case REDEEM_SUCCESS:
                header('Location: process-redemption.php?redeem_id=' . $result['redeemId'], true, 303);
                exit();

            case REDEEM_INSUFFICIENT_POINTS:
                $failure = [
                    'title' => 'Redemption Unsuccessful',
                    'message' => 'You do not have enough points to redeem this gift card. You need '
                        . number_format($result['pointsNeeded']) . ' more points. No points were deducted.',
                    'card' => $result['card'],
                    'account' => $result['account'],
                ];
                break;

            case REDEEM_CARD_NOT_FOUND:
                http_response_code(404);
                $failure = [
                    'title' => 'Redemption Unsuccessful',
                    'message' => 'The selected gift card could not be found. No points were deducted.',
                ];
                break;

            case REDEEM_ACCOUNT_NOT_FOUND:
                // Same response whether the account does not exist or belongs to someone else.
                http_response_code(404);
                $failure = [
                    'title' => 'Redemption Unsuccessful',
                    'message' => 'The selected rewards account could not be found. No points were deducted.',
                ];
                break;

            default:
                http_response_code(500);
                $failure = [
                    'title' => 'Redemption Unsuccessful',
                    'message' => 'The redemption could not be completed. No points were deducted. Please try again.',
                ];
        }
    }
} else {
    $redeemId = validateCardId($_GET['redeem_id'] ?? null);
    if ($redeemId === null) {
        redirectTo('redeem.php');
    }

    $receipt = findRedemptionReceipt($pdo, $redeemId, $userId);
    if ($receipt === null) {
        http_response_code(404);
        $failure = [
            'title' => 'Redemption Not Found',
            'message' => 'That redemption could not be found.',
        ];
    }
}

$pageTitle = 'Redemption Result - AirAsia Rewards';
require_once __DIR__ . '/includes/header.php';
?>

<?php if ($receipt !== null): ?>
    <div class="alert alert-success" role="status">
        <strong>Redemption successful!</strong> Your gift card has been redeemed.
    </div>

    <section class="card-panel">
        <h2>Redemption Confirmation</h2>
        <div class="details-container">
            <div class="details-image">
                <img src="images/gift-card.png" alt="<?= htmlspecialchars($receipt['cardName'], ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="details-info">
                <h3><?= htmlspecialchars($receipt['cardName'], ENT_QUOTES, 'UTF-8') ?></h3>
                <div class="info-row"><span class="info-label">Redemption ID:</span> <?= (int)$receipt['redeemId'] ?></div>
                <div class="info-row"><span class="info-label">Date (UTC):</span> <?= htmlspecialchars($receipt['date'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="info-row"><span class="info-label">Card Value:</span> $<?= number_format((float)$receipt['cardValue'], 2) ?></div>
                <div class="info-row"><span class="info-label">Points Redeemed:</span> <?= number_format((int)$receipt['pointsRedeemed']) ?></div>
                <div class="info-row">
                    <span class="info-label">Updated Point Balance:</span>
                    <?= number_format((int)$receipt['currentPoints']) ?>
                    (<?= htmlspecialchars($receipt['accountType'], ENT_QUOTES, 'UTF-8') ?>)
                </div>

                <div class="action-buttons">
                    <a href="redeem.php" class="btn btn-primary">Redeem Another Gift Card</a>
                    <?php if (hasRole($currentUser, ROLES_VIEW_PROFILE)): ?>
                        <a href="customer-profile.php" class="btn btn-secondary">View My Profile</a>
                    <?php endif; ?>
                    <a href="card-list.php" class="btn btn-secondary">Return to Gift Card List</a>
                </div>
            </div>
        </div>
    </section>

<?php else: ?>
    <section class="card-panel">
        <h2><?= htmlspecialchars($failure['title'], ENT_QUOTES, 'UTF-8') ?></h2>
        <div class="alert alert-error" role="alert">
            <?= htmlspecialchars($failure['message'], ENT_QUOTES, 'UTF-8') ?>
        </div>

        <?php if (!empty($failure['card']) && !empty($failure['account'])): ?>
            <div class="info-row"><span class="info-label">Gift Card:</span> <?= htmlspecialchars($failure['card']['cardName'], ENT_QUOTES, 'UTF-8') ?></div>
            <div class="info-row"><span class="info-label">Points Required:</span> <?= number_format((int)$failure['card']['points']) ?></div>
            <div class="info-row"><span class="info-label">Your Points:</span> <?= number_format((int)$failure['account']['points']) ?></div>
        <?php endif; ?>

        <div class="action-buttons">
            <a href="redeem.php" class="btn btn-primary">Choose Another Gift Card</a>
            <a href="card-list.php" class="btn btn-secondary">Return to Gift Card List</a>
        </div>
    </section>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
