<?php
// Use case 8: Redeem gift cards, steps 1 and 2.
//   redeem.php               -> lists available gift cards with a Select button
//   redeem.php?card_id=N     -> shows the card's name, value, and points, plus the
//                               user's balance, and a Confirm Redemption form
// The form posts to process-redemption.php, which does the points check and the transaction.
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/validation.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/authorization.php';
require_once __DIR__ . '/includes/customers.php';
require_once __DIR__ . '/includes/redemption.php';

$pdo = getDbConnection();
$currentUser = requireLogin($pdo);
requireRole($currentUser, ROLES_REDEEM);

$accounts = findAccountsByUserId($pdo, (int)$currentUser['userId']);

$selectedCard = null;
$errorMessage = '';
$cards = [];

if (isset($_GET['card_id'])) {
    $cardId = validateCardId($_GET['card_id']);
    $selectedCard = ($cardId === null) ? null : findGiftCardById($pdo, $cardId);
    if ($selectedCard === null) {
        http_response_code(404);
        $errorMessage = 'The requested Gift Card could not be found.';
    }
} else {
    $cards = $pdo->query(
        'SELECT cardId, cardName, cardType, cardValue, points FROM GIFTCARD ORDER BY points ASC, cardName ASC'
    )->fetchAll();
}

// Pre-select the first account that can afford the card, if any.
$defaultAccountId = empty($accounts) ? 0 : (int)$accounts[0]['accountId'];
if ($selectedCard !== null) {
    foreach ($accounts as $account) {
        if ((int)$account['points'] >= (int)$selectedCard['points']) {
            $defaultAccountId = (int)$account['accountId'];
            break;
        }
    }
}

$pageTitle = 'Redeem Gift Card - AirAsia Rewards';
require_once __DIR__ . '/includes/header.php';
?>

<?php if ($errorMessage !== ''): ?>
    <section class="card-panel">
        <h2>Gift Card Not Available</h2>
        <p><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p>
        <div class="action-buttons">
            <a href="redeem.php" class="btn btn-secondary">Choose Another Gift Card</a>
        </div>
    </section>

<?php elseif (empty($accounts)): ?>
    <section class="card-panel">
        <h2>Redeem a Gift Card</h2>
        <p>No rewards account is linked to your login, so there are no points to redeem.</p>
        <div class="action-buttons">
            <a href="card-list.php" class="btn btn-secondary">Return to Gift Card List</a>
        </div>
    </section>

<?php elseif ($selectedCard !== null): ?>
    <section class="card-panel">
        <h2>Confirm Redemption</h2>
        <div class="details-container">
            <div class="details-image">
                <img src="images/gift-card.png" alt="<?= htmlspecialchars($selectedCard['cardName'], ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="details-info">
                <h3><?= htmlspecialchars($selectedCard['cardName'], ENT_QUOTES, 'UTF-8') ?></h3>
                <div class="info-row"><span class="info-label">Card Type:</span> <?= htmlspecialchars($selectedCard['cardType'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="info-row"><span class="info-label">Card Value:</span> $<?= number_format((float)$selectedCard['cardValue'], 2) ?></div>
                <div class="info-row"><span class="info-label">Points Required:</span> <?= number_format((int)$selectedCard['points']) ?> Points</div>

                <form action="process-redemption.php" method="post">
                    <?= csrfField() ?>
                    <input type="hidden" name="card_id" value="<?= (int)$selectedCard['cardId'] ?>">

                    <?php if (count($accounts) === 1): ?>
                        <?php $account = $accounts[0]; ?>
                        <input type="hidden" name="account_id" value="<?= (int)$account['accountId'] ?>">
                        <div class="info-row">
                            <span class="info-label">Your Points:</span>
                            <?= number_format((int)$account['points']) ?>
                            (<?= htmlspecialchars($account['accountType'], ENT_QUOTES, 'UTF-8') ?>)
                        </div>
                    <?php else: ?>
                        <fieldset class="form-group">
                            <legend class="info-label">Redeem from account:</legend>
                            <?php foreach ($accounts as $account): ?>
                                <label style="display: block;">
                                    <input type="radio" name="account_id" value="<?= (int)$account['accountId'] ?>"
                                        <?= ((int)$account['accountId'] === $defaultAccountId) ? 'checked' : '' ?>>
                                    <?= htmlspecialchars($account['accountType'], ENT_QUOTES, 'UTF-8') ?>
                                    (#<?= (int)$account['accountId'] ?>):
                                    <?= number_format((int)$account['points']) ?> points
                                </label>
                            <?php endforeach; ?>
                        </fieldset>
                    <?php endif; ?>

                    <p class="form-note">Confirming deducts <?= number_format((int)$selectedCard['points']) ?> points from your account.</p>

                    <div class="action-buttons">
                        <button type="submit" class="btn btn-primary">Confirm Redemption</button>
                        <a href="redeem.php" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </section>

<?php else: ?>
    <section class="card-panel">
        <h2>Redeem a Gift Card</h2>
        <p>
            Your available points:
            <?php foreach ($accounts as $i => $account): ?>
                <?= $i > 0 ? ' | ' : '' ?>
                <strong><?= number_format((int)$account['points']) ?></strong>
                (<?= htmlspecialchars($account['accountType'], ENT_QUOTES, 'UTF-8') ?>)
            <?php endforeach; ?>
        </p>

        <?php if (empty($cards)): ?>
            <p>No gift cards are currently available.</p>
        <?php else: ?>
            <table class="data-table">
                <tr>
                    <th>Gift Card</th>
                    <th>Type</th>
                    <th>Value</th>
                    <th>Points Required</th>
                    <th></th>
                </tr>
                <?php foreach ($cards as $card): ?>
                    <tr>
                        <td><?= htmlspecialchars($card['cardName'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($card['cardType'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td>$<?= number_format((float)$card['cardValue'], 2) ?></td>
                        <td><?= number_format((int)$card['points']) ?></td>
                        <td><a href="redeem.php?card_id=<?= (int)$card['cardId'] ?>" class="btn btn-primary btn-small">Select</a></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
