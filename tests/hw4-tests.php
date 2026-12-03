<?php
// HW4 automated tests: login checks, roles, Add Customer, and Redeem Gift Card.
//
// Runs against a throwaway in-memory SQLite database built from database/schema.sql and
// database/seed.sql, so database/rewards.db is never changed.
//
// Run from the project root:   php tests/hw4-tests.php
// Exit code 0 = all passed, 1 = a test failed or setup failed.

require_once __DIR__ . '/../includes/validation.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/authorization.php';
require_once __DIR__ . '/../includes/customers.php';
require_once __DIR__ . '/../includes/redemption.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this test file from the terminal: php tests/hw4-tests.php');
}

$passed = 0;
$failed = 0;

function check(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "PASS: $label" . PHP_EOL;
    } else {
        $failed++;
        echo "FAIL: $label" . PHP_EOL;
    }
}

// Fresh database with the real schema and seed data for each group of tests.
function freshDatabase(): PDO
{
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON;');
    $pdo->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));
    $pdo->exec(file_get_contents(__DIR__ . '/../database/seed.sql'));
    return $pdo;
}

function scalar(PDO $pdo, string $sql, array $params = [])
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

function pointsFor(PDO $pdo, int $accountId): int
{
    return (int)scalar($pdo, 'SELECT points FROM ACCOUNT WHERE accountId = ?', [$accountId]);
}

function validCustomer(array $overrides = []): array
{
    return array_merge([
        'user_name' => 'ttester',
        'password' => 'Str0ngPass!',
        'confirm_password' => 'Str0ngPass!',
        'first_name' => "Terry O'Neil",
        'last_name' => 'Tester',
        'account_type' => 'BIG Member',
        'starting_points' => '3000',
    ], $overrides);
}

try {
    // ------------------------------------------------------------------
    echo PHP_EOL . "== Setup ==" . PHP_EOL;
    $pdo = freshDatabase();
    check((int)scalar($pdo, 'SELECT COUNT(*) FROM USER') === 5, 'Seed creates 5 USER rows');
    check((int)scalar($pdo, 'SELECT COUNT(*) FROM ACCOUNT') === 5, 'Seed keeps the 5 HW3 ACCOUNT rows');
    check((int)scalar($pdo, 'SELECT COUNT(*) FROM GIFTCARD') === 20, 'Seed keeps the 20 HW3 GIFTCARD rows');
    check((int)scalar($pdo, 'SELECT COUNT(*) FROM REDEMPTION') === 0, 'REDEMPTION starts empty');
    check(count($pdo->query('PRAGMA foreign_key_check')->fetchAll()) === 0, 'Seed data has no foreign key violations');
    $hashes = $pdo->query('SELECT password FROM USER')->fetchAll(PDO::FETCH_COLUMN);
    check(!in_array('mysecret', $hashes, true) && !in_array('acrobat', $hashes, true),
        'No seeded password is stored as plain text');

    // ------------------------------------------------------------------
    echo PHP_EOL . "== T09-T11: Login (authenticateUser) ==" . PHP_EOL;
    $admin = authenticateUser($pdo, 'bsmith', 'mysecret');
    check($admin !== null && $admin['role'] === ROLE_ADMIN && (int)$admin['userId'] === 1,
        'T09 bsmith / mysecret authenticates as Admin');
    $customer = authenticateUser($pdo, 'pjones', 'acrobat');
    check($customer !== null && $customer['role'] === ROLE_CUSTOMER && (int)$customer['userId'] === 2,
        'T10 pjones / acrobat authenticates as Customer');
    check(authenticateUser($pdo, 'pjones', 'wrongpass') === null, 'T11 Wrong password is rejected');
    check(authenticateUser($pdo, 'nobody', 'acrobat') === null, 'T11 Unknown username is rejected');
    check(authenticateUser($pdo, 'bsmith', 'acrobat') === null, "T11 Another user's password is rejected");
    check(authenticateUser($pdo, "' OR '1'='1", "' OR '1'='1") === null, 'T11 SQL injection text is rejected');
    check(authenticateUser($pdo, 'PJones', 'acrobat') !== null, 'Username match ignores letter case');
    check(authenticateUser($pdo, 'pjones', 'ACROBAT') === null, 'Password match is case-sensitive');
    check(findUserById($pdo, 2) !== null && !array_key_exists('password', findUserById($pdo, 2)),
        'findUserById never returns the password hash');

    // ------------------------------------------------------------------
    echo PHP_EOL . "== T13: Role permissions (authorization.php) ==" . PHP_EOL;
    $a = ['role' => ROLE_ADMIN];
    $c = ['role' => ROLE_CUSTOMER];
    check(hasRole($a, ROLES_VIEW_CARDS) && hasRole($c, ROLES_VIEW_CARDS), 'Admin and Customer can view gift cards');
    check(hasRole($a, ROLES_MANAGE_CARDS) && !hasRole($c, ROLES_MANAGE_CARDS), 'Only Admin can add, update, and delete gift cards');
    check(hasRole($a, ROLES_ADD_CUSTOMER) && !hasRole($c, ROLES_ADD_CUSTOMER), 'Only Admin can add customers');
    check(hasRole($c, ROLES_VIEW_PROFILE) && !hasRole($a, ROLES_VIEW_PROFILE), 'Only Customer can view the customer profile');
    check(hasRole($c, ROLES_REDEEM) && hasRole($a, ROLES_REDEEM), 'Customer and Admin can redeem (requirements document use case 8)');
    check(!hasRole(['role' => 'admin'], ROLES_MANAGE_CARDS), 'Role check is exact (lowercase "admin" is not Admin)');
    check(!hasRole([], ROLES_VIEW_CARDS), 'A user with no role is denied');

    // ------------------------------------------------------------------
    echo PHP_EOL . "== T14: Add Customer validation ==" . PHP_EOL;
    check(validateCustomerData(validCustomer())['valid'], 'Valid customer data passes');
    check(!validateCustomerData(validCustomer(['user_name' => '']))['valid'], 'Blank username is rejected');
    check(!validateCustomerData(validCustomer(['user_name' => 'ab']))['valid'], 'Username shorter than 3 characters is rejected');
    check(!validateCustomerData(validCustomer(['user_name' => 'bad name']))['valid'], 'Username with a space is rejected');
    check(!validateCustomerData(validCustomer(['user_name' => str_repeat('a', 101)]))['valid'], 'Username over 100 characters is rejected');
    check(!validateCustomerData(validCustomer(['password' => 'short', 'confirm_password' => 'short']))['valid'], 'Password under 8 characters is rejected');
    check(!validateCustomerData(validCustomer(['confirm_password' => 'Different1!']))['valid'], 'Mismatched passwords are rejected');
    check(!validateCustomerData(validCustomer(['password' => str_repeat('x', 73), 'confirm_password' => str_repeat('x', 73)]))['valid'], 'Password over 72 bytes is rejected');
    check(!validateCustomerData(validCustomer(['first_name' => '  ']))['valid'], 'Blank first name is rejected');
    check(!validateCustomerData(validCustomer(['last_name' => '']))['valid'], 'Blank last name is rejected');
    check(!validateCustomerData(validCustomer(['account_type' => 'BIG Diamond']))['valid'], 'Account type outside the list is rejected');
    check(!validateCustomerData(validCustomer(['starting_points' => '-1']))['valid'], 'Negative starting points are rejected');
    check(!validateCustomerData(validCustomer(['starting_points' => '10.5']))['valid'], 'Decimal starting points are rejected');
    check(validateCustomerData(validCustomer(['starting_points' => '0']))['valid'], 'Zero starting points are allowed');
    check(!validateCustomerData(validCustomer(['user_name' => ['x']]))['valid'], 'Array instead of text is rejected');
    check(!array_key_exists('confirmPassword', validateCustomerData(validCustomer())['data']), 'Confirmation password is not returned in the data');
    check(!validateGiftCardData(['card_name' => ['x'], 'card_type' => 'Travel', 'card_value' => '5', 'points_required' => '500'])['valid'],
        'Regression (HW3 defect fixed in HW4): gift card name sent as an array is rejected');

    echo PHP_EOL . "== T14: Add Customer database insert ==" . PHP_EOL;
    $pdo = freshDatabase();
    $data = validateCustomerData(validCustomer())['data'];
    check(userNameExists($pdo, 'pjones') && userNameExists($pdo, 'PJONES'), 'Existing username is detected (any letter case)');
    check(!userNameExists($pdo, 'ttester'), 'New username is not yet in use');
    $newId = createCustomer($pdo, $data);
    $row = $pdo->query("SELECT * FROM USER WHERE userId = $newId")->fetch();
    check($row !== false && $row['userName'] === 'ttester' && $row['firstName'] === "Terry O'Neil", 'New USER row saved with the submitted values (quote preserved)');
    check($row['role'] === ROLE_CUSTOMER, 'New user has the Customer role');
    check($row['password'] !== 'Str0ngPass!' && strpos($row['password'], '$2y$') === 0, 'Stored password is a bcrypt hash, not plain text');
    check(password_verify('Str0ngPass!', $row['password']), 'Stored hash verifies with password_verify()');
    check(authenticateUser($pdo, 'ttester', 'Str0ngPass!') !== null, 'New customer can log in');
    $accounts = findAccountsByUserId($pdo, $newId);
    check(count($accounts) === 1 && $accounts[0]['accountType'] === 'BIG Member' && (int)$accounts[0]['points'] === 3000,
        'Related ACCOUNT row created with the chosen type and starting points');
    check((int)scalar($pdo, 'SELECT COUNT(*) FROM USER') === 6 && (int)scalar($pdo, 'SELECT COUNT(*) FROM ACCOUNT') === 6,
        'Exactly one USER and one ACCOUNT were added');

    $threw = false;
    try {
        createCustomer($pdo, validateCustomerData(validCustomer(['user_name' => 'TTester']))['data']);
    } catch (PDOException $e) {
        $threw = true;
    }
    check($threw, 'Duplicate username (different case) is blocked by the database');
    check((int)scalar($pdo, 'SELECT COUNT(*) FROM USER') === 6 && (int)scalar($pdo, 'SELECT COUNT(*) FROM ACCOUNT') === 6,
        'Failed duplicate insert left no partial USER or ACCOUNT row');

    // Force the ACCOUNT insert to fail: the USER insert must be rolled back too.
    $pdo->exec("CREATE TEMP TRIGGER fail_account BEFORE INSERT ON ACCOUNT BEGIN SELECT RAISE(ABORT, 'forced failure'); END;");
    $threw = false;
    try {
        createCustomer($pdo, validateCustomerData(validCustomer(['user_name' => 'rollbackuser']))['data']);
    } catch (PDOException $e) {
        $threw = true;
    }
    $pdo->exec('DROP TRIGGER fail_account');
    check($threw && !userNameExists($pdo, 'rollbackuser'), 'If the ACCOUNT insert fails, the USER insert is rolled back');

    // ------------------------------------------------------------------
    echo PHP_EOL . "== T15: Successful redemption ==" . PHP_EOL;
    $pdo = freshDatabase();
    // pjones: userId 2, accountId 2, 60,000 points. Card 1: AirAsia $100 Flight Voucher, 10,000 points.
    $result = redeemGiftCard($pdo, 2, 2, 1);
    check($result['status'] === REDEEM_SUCCESS, 'pjones redeems card 1 successfully');
    check(pointsFor($pdo, 2) === 50000, 'Account 2 points decrease from 60,000 to 50,000');
    $redemption = $pdo->query('SELECT * FROM REDEMPTION')->fetchAll();
    check(count($redemption) === 1, 'Exactly one REDEMPTION row is inserted');
    check((int)$redemption[0]['accountId'] === 2 && (int)$redemption[0]['cardId'] === 1 && (int)$redemption[0]['pointsRedeemed'] === 10000,
        'REDEMPTION row has the correct accountId, cardId, and pointsRedeemed');
    check((bool)preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $redemption[0]['date']), 'REDEMPTION date is stored as YYYY-MM-DD HH:MM:SS');
    check((int)$redemption[0]['redeemId'] === $result['redeemId'], 'Returned redeemId matches the inserted row');
    check($result['pointsBefore'] === 60000 && $result['pointsAfter'] === 50000, 'Result reports the balance before and after');
    check(pointsFor($pdo, 1) === 25000 && pointsFor($pdo, 3) === 4500 && pointsFor($pdo, 4) === 15000 && pointsFor($pdo, 5) === 8200,
        'Other accounts are unchanged');
    $receipt = findRedemptionReceipt($pdo, $result['redeemId'], 2);
    check($receipt !== null && (int)$receipt['currentPoints'] === 50000 && $receipt['cardName'] === 'AirAsia $100 Flight Voucher',
        'Receipt shows the redeemed card and updated balance');
    check(findRedemptionReceipt($pdo, $result['redeemId'], 3) === null, "Another user cannot open pjones's receipt");
    check(count(findRedemptionsByUserId($pdo, 2)) === 1 && count(findRedemptionsByUserId($pdo, 3)) === 0,
        'Redemption history is limited to the owner');

    // Exact balance: kwong (accountId 3, 4,500 points) redeems card 13
    // (Inflight Wi-Fi Full Flight Pass, 1,500 points) three times: 4,500 -> 0 exactly.
    for ($i = 0; $i < 3; $i++) {
        redeemGiftCard($pdo, 3, 3, 13);
    }
    check(pointsFor($pdo, 3) === 0, 'Redeeming down to exactly 0 points is allowed');

    // Admin redemption (requirements document lists Admin for use case 8): bsmith account 1, 25,000 points.
    $adminResult = redeemGiftCard($pdo, 1, 1, 2); // Plaza Premium Lounge Pass, 5,000 points
    check($adminResult['status'] === REDEEM_SUCCESS && pointsFor($pdo, 1) === 20000, 'Admin can redeem from their own account');

    // ------------------------------------------------------------------
    echo PHP_EOL . "== T16: Insufficient points ==" . PHP_EOL;
    $pdo = freshDatabase();
    // kwong: userId 3, accountId 3, 4,500 points. Card 1 costs 10,000.
    $result = redeemGiftCard($pdo, 3, 3, 1);
    check($result['status'] === REDEEM_INSUFFICIENT_POINTS, 'kwong cannot redeem a 10,000-point card with 4,500 points');
    check($result['pointsNeeded'] === 5500, 'Result reports 5,500 more points needed');
    check(pointsFor($pdo, 3) === 4500, 'Points are unchanged after the failed redemption');
    check((int)scalar($pdo, 'SELECT COUNT(*) FROM REDEMPTION') === 0, 'No REDEMPTION row is created');
    // One point short: card 5 costs 5,000.
    $pdo->exec('UPDATE ACCOUNT SET points = 4999 WHERE accountId = 3');
    check(redeemGiftCard($pdo, 3, 3, 5)['status'] === REDEEM_INSUFFICIENT_POINTS && pointsFor($pdo, 3) === 4999,
        'One point short is still rejected with no change');

    // ------------------------------------------------------------------
    echo PHP_EOL . "== Redemption security and rollback ==" . PHP_EOL;
    $pdo = freshDatabase();
    $result = redeemGiftCard($pdo, 2, 3, 13); // pjones tries to spend kwong's account 3
    check($result['status'] === REDEEM_ACCOUNT_NOT_FOUND, "A customer cannot redeem from another customer's account");
    check(pointsFor($pdo, 3) === 4500 && pointsFor($pdo, 2) === 60000, 'Neither account changed');
    check(redeemGiftCard($pdo, 2, 999, 1)['status'] === REDEEM_ACCOUNT_NOT_FOUND, 'Nonexistent account is rejected');
    check(redeemGiftCard($pdo, 2, 2, 999)['status'] === REDEEM_CARD_NOT_FOUND && pointsFor($pdo, 2) === 60000,
        'Nonexistent gift card is rejected with no change');
    check((int)scalar($pdo, 'SELECT COUNT(*) FROM REDEMPTION') === 0, 'No REDEMPTION rows after rejected attempts');

    // Force the REDEMPTION insert to fail AFTER the points were deducted: everything must roll back.
    $pdo->exec("CREATE TEMP TRIGGER fail_redemption BEFORE INSERT ON REDEMPTION BEGIN SELECT RAISE(ABORT, 'forced failure'); END;");
    $threw = false;
    try {
        redeemGiftCard($pdo, 2, 2, 1);
    } catch (PDOException $e) {
        $threw = true;
    }
    $pdo->exec('DROP TRIGGER fail_redemption');
    check($threw, 'A failed REDEMPTION insert raises an error');
    check(pointsFor($pdo, 2) === 60000, 'Points deduction is rolled back when the REDEMPTION insert fails');
    check((int)scalar($pdo, 'SELECT COUNT(*) FROM REDEMPTION') === 0, 'No REDEMPTION row remains after the rollback');
    check(!$pdo->inTransaction(), 'No transaction is left open');
    check(redeemGiftCard($pdo, 2, 2, 1)['status'] === REDEEM_SUCCESS && pointsFor($pdo, 2) === 50000,
        'Redemption works normally after a rolled-back attempt');

    // A gift card with redemptions cannot be deleted (REDEMPTION.cardId foreign key).
    $threw = false;
    try {
        $pdo->exec('DELETE FROM GIFTCARD WHERE cardId = 1');
    } catch (PDOException $e) {
        $threw = true;
    }
    check($threw && findGiftCardById($pdo, 1) !== null, 'Database blocks deleting a gift card that has redemptions');
} catch (Throwable $e) {
    $failed++;
    echo 'FAIL: Test setup or execution error: ' . $e->getMessage() . PHP_EOL;
}

echo PHP_EOL . "Results: $passed passed, $failed failed" . PHP_EOL;
exit($failed > 0 ? 1 : 0);
