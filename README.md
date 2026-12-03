# AirAsia Rewards Redemption (HW4)

A PHP, PDO, and SQLite web application for the AirAsia mileage rewards redemption program. Customers browse gift cards and redeem them with their reward points. Admins manage the gift card catalog and add customers.

HW4 adds login, session protection, logout, role-based authorization (Admin and Customer), Add Customer, Customer Profile, and gift card redemption to the HW3 Gift Card CRUD application.

## Run the application

From the project root (in GitHub Codespaces):

```bash
php -S 0.0.0.0:8000
```

Open port 8000 in the browser. Every page except `login.php` and `authenticate.php` requires login.

### Test accounts

| Role | Username | Password |
| :--- | :--- | :--- |
| Admin | `bsmith` | `mysecret` |
| Customer | `pjones` | `acrobat` |
| Customer | `kwong`, `mtan`, `rlee` | `rewards` |

Passwords are stored only as `password_hash()` values. `kwong` has 4,500 points, which is useful for testing an unsuccessful (insufficient points) redemption.

### Rebuild the database

`database/schema.sql` creates the tables and `database/seed.sql` loads the test data. To reset `database/rewards.db`:

```bash
rm -f database/rewards.db && php -r '$p=new PDO("sqlite:database/rewards.db");$p->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$p->exec(file_get_contents("database/schema.sql"));$p->exec(file_get_contents("database/seed.sql"));echo "Done\n";'
```

### Run the tests

```bash
php tests/validation-tests.php   # HW3 validation tests
php tests/hw4-tests.php          # HW4 login, roles, Add Customer, redemption (in-memory database)
bash tests/e2e-tests.sh          # HW4 end-to-end HTTP tests (uses a temporary copy of the project)
```

None of the test files change `database/rewards.db`.

## Database

Table and column names follow the AirAsia Requirements Document:

| Table | Columns | Relationship |
| :--- | :--- | :--- |
| `USER` | `userId`, `userName`, `password`, `firstName`, `lastName`, `role` | One USER has many ACCOUNTs |
| `ACCOUNT` | `accountId`, `userId`, `accountType`, `points` | One ACCOUNT has many REDEMPTIONs |
| `REDEMPTION` | `redeemId`, `date`, `accountId`, `cardId`, `pointsRedeemed` | Each REDEMPTION is for one GIFTCARD |
| `GIFTCARD` | `cardId`, `cardName`, `cardType`, `cardValue`, `points` | One GIFTCARD has many REDEMPTIONs |

Foreign keys enforce the relationships. `userName` is unique (letter case is ignored), `role` must be `Admin` or `Customer`, and `points` cannot go below 0.

## Role permissions

Enforced on the server by `requireRole()` in `includes/authorization.php`. The navigation shows only the links for the logged-in role.

| Function | Admin | Customer | Pages |
| :--- | :---: | :---: | :--- |
| View Gift Card List and Gift Card Details | Yes | Yes | `card-list.php`, `card-details.php` |
| Add, Update, and Delete Gift Cards | Yes | No | `card-add.php`, `card-update.php`, `card-delete.php` |
| Add Customers | Yes | No | `cust-add.php` |
| View own profile and account points | No | Yes | `customer-profile.php` |
| Redeem Gift Cards | Yes | Yes | `redeem.php`, `process-redemption.php` |

The Requirements Document lists both Customer and Admin as roles for use case 8, "Redeem gift cards", so Admin may also redeem from their own account. It lists no profile use case, so the profile is Customer only. Both rules are set in one place, `includes/authorization.php`.

## Project structure

| File | Purpose |
| :--- | :--- |
| `login.php` | Login form (POST to `authenticate.php`) |
| `authenticate.php` | Verifies the username and password and starts the session |
| `logout.php` | Ends the session and returns to the login page |
| `card-list.php`, `card-details.php` | View gift cards |
| `card-add.php`, `card-update.php`, `card-delete.php` | Manage gift cards (Admin) |
| `cust-add.php` | Add a customer with a rewards account (Admin) |
| `customer-profile.php` | Logged-in customer's profile, points, and redemption history |
| `redeem.php` | Choose a gift card and confirm the redemption |
| `process-redemption.php` | Points check, redemption transaction, and result page |
| `includes/auth.php` | Sessions, login, `requireLogin()`, logout, CSRF tokens |
| `includes/authorization.php` | Roles, permission lists, `requireRole()` |
| `includes/validation.php` | Server-side validation for gift cards and customers |
| `includes/customers.php` | Customer and account queries, `createCustomer()` transaction |
| `includes/redemption.php` | Gift card lookup and the `redeemGiftCard()` transaction |
| `includes/db.php`, `header.php`, `nav.php`, `footer.php` | Database connection and shared layout |

## Security controls

- Passwords are hashed with `password_hash()` and checked with `password_verify()`. Login queries use prepared statements.
- Failed logins show one general message and create no session. Successful logins call `session_regenerate_id(true)`.
- The session stores only `userId`, `userName`, `role`, and the last activity time. Sessions end after 20 minutes of inactivity.
- The session cookie is HttpOnly and SameSite=Lax, and Secure when the site uses HTTPS.
- Every protected page calls `requireLogin()` before any output, which reloads the user from the database. Role-limited pages also call `requireRole()`, so typing an Admin URL as a Customer returns 403 Access Denied.
- Every form that changes data includes a CSRF token that is checked on the server.
- Customers are identified only from the session. Account and redemption queries include the logged-in `userId`, so changing a URL or form value cannot reach another customer's data.
- Redemption runs in a PDO transaction: the points deduction and the REDEMPTION insert are committed together or rolled back together.
- All output is escaped with `htmlspecialchars()`.

## Use Case Traceability

Use case names in quotation marks are taken from the AirAsia Requirements Document. Test IDs refer to `test-report.md`.

| Use case | PHP page or pages | Database table or tables | Test evidence |
| :--- | :--- | :--- | :--- |
| "Login" (use case 1) | `login.php`, `authenticate.php`, `includes/auth.php` | `USER` | T09 and T10: `bsmith` / `mysecret` and `pjones` / `acrobat` log in and are forwarded to `card-list.php`. T11: wrong password, unknown username, and blank fields show one general error and create no session. |
| Log out of the system | `logout.php`, `includes/auth.php` | Session only | T17: user is returned to `login.php`, the session is destroyed, and the old session cannot reopen a protected page. |
| Session protection for all pages | `includes/auth.php` (`requireLogin()`) on every page except `login.php` and `authenticate.php` | `USER` | T12: all 11 protected pages redirect to `login.php` without showing content. T23: an idle session expires. |
| Role-based authorization | `includes/authorization.php` (`requireRole()`), `includes/nav.php` | `USER` | T13: a Customer gets 403 Access Denied on every Admin page by GET and POST, and no data changes. Navigation shows only the role's links. |
| "View a list of gift cards" (use case 2) | `card-list.php` | `GIFTCARD` | T02, T24: all 20 gift cards display with image, name, points, and detail links. Admin sees the Add Gift Card and Add Customer links at the top. |
| "View details of one gift card" (use case 3) | `card-details.php` | `GIFTCARD` | T03, T24: all card attributes display. Update and Delete links appear for Admin only. |
| "Add data for a new gift card" (use case 4) | `card-add.php` | `GIFTCARD` | T04, T24: Admin adds a card. T13: Customer is denied. |
| "Update data for one gift card" (use case 5) | `card-update.php`, `card-details.php` | `GIFTCARD` | T05, T24: Admin updates a card. T13: Customer is denied. |
| "Delete a card" (use case 6) | `card-delete.php`, `card-list.php` | `GIFTCARD`, `REDEMPTION` | T06, T24: Admin deletes an unredeemed card. T21: a redeemed card is kept. T13: Customer is denied. |
| "Add a customer" (use case 7) | `cust-add.php`, `includes/customers.php`, `includes/validation.php` | `USER`, `ACCOUNT` | T14: Admin creates a customer with a hashed password and a linked ACCOUNT, and the new user information is shown. Duplicate usernames and invalid data are rejected. |
| View customer profile and points | `customer-profile.php`, `includes/customers.php` | `USER`, `ACCOUNT`, `REDEMPTION`, `GIFTCARD` | T18: Customer sees only their own information and points. URL parameters are ignored. |
| "Redeem gift cards" (use case 8) | `redeem.php`, `process-redemption.php`, `includes/redemption.php` | `ACCOUNT`, `GIFTCARD`, `REDEMPTION` | T15: a successful redemption inserts one REDEMPTION row and reduces the points by the card's points. T16: insufficient points show the unsuccessful page with no REDEMPTION row and no change in points. T20: tampered IDs are rejected. T22: a failed insert rolls back the deduction. |
