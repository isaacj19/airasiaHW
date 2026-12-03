<?php
// Navigation shows only the links the logged-in role may use.
// The pages themselves still enforce the same rules with requireRole().
require_once __DIR__ . '/authorization.php';
?>
<nav>
    <a href="card-list.php">Gift Card List</a>
    <?php if (hasRole($currentUser, ROLES_MANAGE_CARDS)): ?>
        <a href="card-add.php">Add Gift Card</a>
    <?php endif; ?>
    <?php if (hasRole($currentUser, ROLES_ADD_CUSTOMER)): ?>
        <a href="cust-add.php">Add Customer</a>
    <?php endif; ?>
    <?php if (hasRole($currentUser, ROLES_REDEEM)): ?>
        <a href="redeem.php">Redeem Gift Card</a>
    <?php endif; ?>
    <?php if (hasRole($currentUser, ROLES_VIEW_PROFILE)): ?>
        <a href="customer-profile.php">My Profile</a>
    <?php endif; ?>
    <span class="nav-user">
        Signed in as <?= htmlspecialchars($currentUser['userName'], ENT_QUOTES, 'UTF-8') ?>
        (<?= htmlspecialchars($currentUser['role'], ENT_QUOTES, 'UTF-8') ?>)
    </span>
    <a href="logout.php">Logout</a>
</nav>
