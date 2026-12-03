<?php
// Customer database functions used by cust-add.php and customer-profile.php.
// Each function receives the PDO connection so tests can use a separate database.

const NEW_CUSTOMER_ROLE = 'Customer';

// True if any USER already has this userName (comparison ignores letter case).
function userNameExists(PDO $pdo, string $userName): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM USER WHERE userName = :userName');
    $stmt->execute([':userName' => $userName]);

    return $stmt->fetchColumn() !== false;
}

// Creates a Customer USER and the related ACCOUNT in one transaction.
// $data comes from validateCustomerData(). Returns the new userId.
// Throws an exception (after rolling back) if either insert fails, so a USER is
// never left without its ACCOUNT.
function createCustomer(PDO $pdo, array $data): int
{
    $passwordHash = password_hash($data['password'], PASSWORD_DEFAULT);

    $pdo->beginTransaction();
    try {
        $userStmt = $pdo->prepare(
            'INSERT INTO USER (userName, password, firstName, lastName, role)
             VALUES (:userName, :password, :firstName, :lastName, :role)'
        );
        $userStmt->execute([
            ':userName' => strtolower($data['userName']),
            ':password' => $passwordHash,
            ':firstName' => $data['firstName'],
            ':lastName' => $data['lastName'],
            ':role' => NEW_CUSTOMER_ROLE,
        ]);
        $userId = (int)$pdo->lastInsertId();

        $accountStmt = $pdo->prepare(
            'INSERT INTO ACCOUNT (userId, accountType, points)
             VALUES (:userId, :accountType, :points)'
        );
        $accountStmt->execute([
            ':userId' => $userId,
            ':accountType' => $data['accountType'],
            ':points' => $data['points'],
        ]);

        $pdo->commit();
        return $userId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

// All rewards accounts that belong to one user (USER 1 --< ACCOUNT).
function findAccountsByUserId(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT accountId, accountType, points
         FROM ACCOUNT
         WHERE userId = :userId
         ORDER BY accountId'
    );
    $stmt->execute([':userId' => $userId]);

    return $stmt->fetchAll();
}

// Redemption history for one user, newest first, through ACCOUNT and GIFTCARD.
function findRedemptionsByUserId(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT r.redeemId, r.date, r.pointsRedeemed, a.accountType, g.cardName
         FROM REDEMPTION r
         JOIN ACCOUNT a ON a.accountId = r.accountId
         JOIN GIFTCARD g ON g.cardId = r.cardId
         WHERE a.userId = :userId
         ORDER BY r.redeemId DESC'
    );
    $stmt->execute([':userId' => $userId]);

    return $stmt->fetchAll();
}
