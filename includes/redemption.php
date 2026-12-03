<?php
// Gift card redemption functions used by redeem.php and process-redemption.php.
// Each function receives the PDO connection so tests can use a separate database.

const REDEEM_SUCCESS = 'success';
const REDEEM_CARD_NOT_FOUND = 'card_not_found';
const REDEEM_ACCOUNT_NOT_FOUND = 'account_not_found';
const REDEEM_INSUFFICIENT_POINTS = 'insufficient_points';

function findGiftCardById(PDO $pdo, int $cardId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT cardId, cardName, cardType, cardValue, points
         FROM GIFTCARD
         WHERE cardId = :cardId'
    );
    $stmt->execute([':cardId' => $cardId]);
    $card = $stmt->fetch();

    return ($card === false) ? null : $card;
}

// Returns the account only if it belongs to $userId. The ownership rule is part of the
// query, so a changed account_id for someone else's account finds nothing.
function findAccountForUser(PDO $pdo, int $accountId, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT accountId, userId, accountType, points
         FROM ACCOUNT
         WHERE accountId = :accountId AND userId = :userId'
    );
    $stmt->execute([':accountId' => $accountId, ':userId' => $userId]);
    $account = $stmt->fetch();

    return ($account === false) ? null : $account;
}

// Redeems one gift card from one of the user's accounts.
//
// In a single PDO transaction it:
//   1. confirms the gift card exists,
//   2. confirms the account belongs to the logged-in user,
//   3. confirms the account has enough points,
//   4. deducts the card's points from ACCOUNT, and
//   5. inserts the REDEMPTION row.
// Both writes are committed together. Any failure rolls back, so points are never
// deducted without a REDEMPTION record (and the reverse).
//
// Returns ['status' => one of the REDEEM_* constants, plus details for the result page].
// Database errors are rethrown after the rollback.
function redeemGiftCard(PDO $pdo, int $userId, int $accountId, int $cardId): array
{
    $pdo->beginTransaction();
    try {
        $card = findGiftCardById($pdo, $cardId);
        if ($card === null) {
            $pdo->rollBack();
            return ['status' => REDEEM_CARD_NOT_FOUND];
        }

        $account = findAccountForUser($pdo, $accountId, $userId);
        if ($account === null) {
            $pdo->rollBack();
            return ['status' => REDEEM_ACCOUNT_NOT_FOUND, 'card' => $card];
        }

        $cost = (int)$card['points'];
        $balance = (int)$account['points'];

        if ($balance < $cost) {
            $pdo->rollBack();
            return [
                'status' => REDEEM_INSUFFICIENT_POINTS,
                'card' => $card,
                'account' => $account,
                'pointsNeeded' => $cost - $balance,
            ];
        }

        // The balance condition is repeated in the UPDATE so two redemptions submitted
        // at the same moment cannot both spend the same points.
        $deductStmt = $pdo->prepare(
            'UPDATE ACCOUNT
             SET points = points - :cost
             WHERE accountId = :accountId AND userId = :userId AND points >= :cost'
        );
        $deductStmt->execute([':cost' => $cost, ':accountId' => $accountId, ':userId' => $userId]);

        if ($deductStmt->rowCount() !== 1) {
            $pdo->rollBack();
            return [
                'status' => REDEEM_INSUFFICIENT_POINTS,
                'card' => $card,
                'account' => $account,
                'pointsNeeded' => $cost - $balance,
            ];
        }

        $insertStmt = $pdo->prepare(
            'INSERT INTO REDEMPTION (date, accountId, cardId, pointsRedeemed)
             VALUES (:date, :accountId, :cardId, :pointsRedeemed)'
        );
        $insertStmt->execute([
            ':date' => gmdate('Y-m-d H:i:s'),  // stored as text, UTC
            ':accountId' => $accountId,
            ':cardId' => $cardId,
            ':pointsRedeemed' => $cost,
        ]);
        $redeemId = (int)$pdo->lastInsertId();

        $pdo->commit();

        return [
            'status' => REDEEM_SUCCESS,
            'redeemId' => $redeemId,
            'card' => $card,
            'pointsBefore' => $balance,
            'pointsAfter' => $balance - $cost,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

// Receipt for one redemption, only if it belongs to $userId.
// Includes the account's current points balance.
function findRedemptionReceipt(PDO $pdo, int $redeemId, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT r.redeemId, r.date, r.pointsRedeemed,
                a.accountId, a.accountType, a.points AS currentPoints,
                g.cardId, g.cardName, g.cardType, g.cardValue
         FROM REDEMPTION r
         JOIN ACCOUNT a ON a.accountId = r.accountId
         JOIN GIFTCARD g ON g.cardId = r.cardId
         WHERE r.redeemId = :redeemId AND a.userId = :userId'
    );
    $stmt->execute([':redeemId' => $redeemId, ':userId' => $userId]);
    $receipt = $stmt->fetch();

    return ($receipt === false) ? null : $receipt;
}
