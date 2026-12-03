<?php
// Role-based authorization. Call requireRole() after requireLogin() on every role-limited page.
// Hiding a navigation link is not enough: these checks run on the server for every request.

const ROLE_ADMIN = 'Admin';
const ROLE_CUSTOMER = 'Customer';

// Who may do what. Page files use these lists so each rule is defined in one place.
const ROLES_VIEW_CARDS = [ROLE_ADMIN, ROLE_CUSTOMER];   // card-list, card-details
const ROLES_MANAGE_CARDS = [ROLE_ADMIN];                // card-add, card-update, card-delete
const ROLES_ADD_CUSTOMER = [ROLE_ADMIN];                // cust-add
const ROLES_VIEW_PROFILE = [ROLE_CUSTOMER];             // customer-profile
// The AirAsia Requirements Document lists both Customer and Admin for use case 8
// "Redeem gift cards", and the HW4 instructions defer to that document.
const ROLES_REDEEM = [ROLE_ADMIN, ROLE_CUSTOMER];       // redeem, process-redemption

function hasRole(array $user, array $allowedRoles): bool
{
    return in_array($user['role'] ?? '', $allowedRoles, true);
}

// Stops the request with a 403 Access Denied page if the user's role is not allowed.
function requireRole(array $user, array $allowedRoles): void
{
    if (!hasRole($user, $allowedRoles)) {
        denyAccess($user);
    }
}

// Shows the Access Denied page and stops the script.
function denyAccess(array $user): void
{
    http_response_code(403);

    $currentUser = $user;
    $pageTitle = 'Access Denied - AirAsia Rewards';
    require __DIR__ . '/header.php';
    ?>
    <section class="card-panel">
        <h2>Access Denied</h2>
        <p>Your account does not have permission to open this page.</p>
        <div class="action-buttons">
            <a href="card-list.php" class="btn btn-secondary">Return to Gift Card List</a>
        </div>
    </section>
    <?php
    require __DIR__ . '/footer.php';
    exit();
}
