<?php
// Use case 7: Add a customer (Admin only).
// GET shows the form. POST validates, creates USER + ACCOUNT, then redirects to
// cust-add.php?created=<userId>, which shows the new customer's information.
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/validation.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/authorization.php';
require_once __DIR__ . '/includes/customers.php';

$pdo = getDbConnection();
$currentUser = requireLogin($pdo);
requireRole($currentUser, ROLES_ADD_CUSTOMER);

$errors = [];
// The password fields are never refilled, so a plain text password is never sent back to the browser.
$formValues = [
    'user_name' => '',
    'first_name' => '',
    'last_name' => '',
    'account_type' => '',
    'starting_points' => '0',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken($_POST);

    foreach (array_keys($formValues) as $field) {
        $formValues[$field] = inputString($_POST, $field);
    }

    $result = validateCustomerData($_POST);
    $errors = $result['errors'];

    if ($result['valid'] && userNameExists($pdo, $result['data']['userName'])) {
        $errors[] = 'That username is already in use. Please choose a different username.';
    }

    if (empty($errors)) {
        try {
            $newUserId = createCustomer($pdo, $result['data']);
            header('Location: cust-add.php?created=' . $newUserId, true, 303);
            exit();
        } catch (PDOException $e) {
            // A UNIQUE violation here means another request took the username a moment ago.
            if (strpos($e->getMessage(), 'UNIQUE') !== false) {
                $errors[] = 'That username is already in use. Please choose a different username.';
            } else {
                error_log($e->getMessage());
                $errors[] = 'The customer could not be saved. Please try again.';
            }
        }
    }
}

// Confirmation after a successful submission: show the saved user information.
$createdUser = null;
$createdAccounts = [];
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['created'])) {
    $createdId = validateCardId($_GET['created']);
    if ($createdId !== null) {
        $createdUser = findUserById($pdo, $createdId);
        if ($createdUser !== null && $createdUser['role'] === ROLE_CUSTOMER) {
            $createdAccounts = findAccountsByUserId($pdo, $createdId);
        } else {
            $createdUser = null;
        }
    }
}

$pageTitle = 'Add Customer - AirAsia Rewards';
require_once __DIR__ . '/includes/header.php';
?>

<?php if ($createdUser !== null): ?>
    <div class="alert alert-success" role="status">
        <strong>New customer added successfully.</strong>
    </div>

    <section class="card-panel">
        <h2>Customer Information</h2>
        <div class="info-row"><span class="info-label">User ID:</span> <?= (int)$createdUser['userId'] ?></div>
        <div class="info-row"><span class="info-label">Username:</span> <?= htmlspecialchars($createdUser['userName'], ENT_QUOTES, 'UTF-8') ?></div>
        <div class="info-row"><span class="info-label">First Name:</span> <?= htmlspecialchars($createdUser['firstName'], ENT_QUOTES, 'UTF-8') ?></div>
        <div class="info-row"><span class="info-label">Last Name:</span> <?= htmlspecialchars($createdUser['lastName'], ENT_QUOTES, 'UTF-8') ?></div>
        <div class="info-row"><span class="info-label">Role:</span> <?= htmlspecialchars($createdUser['role'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php foreach ($createdAccounts as $account): ?>
            <div class="info-row"><span class="info-label">Account ID:</span> <?= (int)$account['accountId'] ?></div>
            <div class="info-row"><span class="info-label">Account Type:</span> <?= htmlspecialchars($account['accountType'], ENT_QUOTES, 'UTF-8') ?></div>
            <div class="info-row"><span class="info-label">Points:</span> <?= number_format((int)$account['points']) ?></div>
        <?php endforeach; ?>

        <div class="action-buttons">
            <a href="cust-add.php" class="btn btn-primary">Add Another Customer</a>
            <a href="card-list.php" class="btn btn-secondary">Return to Gift Card List</a>
        </div>
    </section>
<?php else: ?>
    <section class="card-panel">
        <h2>Add New Customer</h2>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error" role="alert">
                <strong>Please correct the following errors:</strong>
                <ul style="margin: 0.5rem 0 0 1.25rem;">
                    <?php foreach ($errors as $error): ?>
                        <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form action="cust-add.php" method="post" novalidate>
            <?= csrfField() ?>

            <div class="form-row">
                <div class="form-group">
                    <label for="first_name">First Name</label>
                    <input type="text" id="first_name" name="first_name" class="form-control" maxlength="100"
                           value="<?= htmlspecialchars($formValues['first_name'], ENT_QUOTES, 'UTF-8') ?>" required>
                </div>
                <div class="form-group">
                    <label for="last_name">Last Name</label>
                    <input type="text" id="last_name" name="last_name" class="form-control" maxlength="100"
                           value="<?= htmlspecialchars($formValues['last_name'], ENT_QUOTES, 'UTF-8') ?>" required>
                </div>
            </div>

            <div class="form-group">
                <label for="user_name">Username</label>
                <input type="text" id="user_name" name="user_name" class="form-control" maxlength="100"
                       autocomplete="off"
                       value="<?= htmlspecialchars($formValues['user_name'], ENT_QUOTES, 'UTF-8') ?>"
                       placeholder="Letters, numbers, . _ or -" required>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" class="form-control"
                           autocomplete="new-password" placeholder="At least 8 characters" required>
                </div>
                <div class="form-group">
                    <label for="confirm_password">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control"
                           autocomplete="new-password" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="account_type">Account Type</label>
                    <select id="account_type" name="account_type" class="form-control" required>
                        <option value="">Select Type...</option>
                        <?php foreach (ALLOWED_ACCOUNT_TYPES as $type): ?>
                            <option value="<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>"
                                <?= ($formValues['account_type'] === $type) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="starting_points">Starting Points</label>
                    <input type="number" id="starting_points" name="starting_points" class="form-control"
                           min="0" step="1"
                           value="<?= htmlspecialchars($formValues['starting_points'], ENT_QUOTES, 'UTF-8') ?>" required>
                </div>
            </div>

            <p class="form-note">Note: The new user is created with the Customer role, and a rewards account is created for them.</p>

            <div class="action-buttons">
                <button type="submit" class="btn btn-primary">Add Customer</button>
                <a href="card-list.php" class="btn btn-secondary">Cancel</a>
            </div>
        </form>
    </section>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
