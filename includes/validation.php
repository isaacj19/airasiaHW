<?php
const ALLOWED_CARD_TYPES = ['Travel', 'Dining', 'Entertainment', 'Lifestyle'];
const MAX_CARD_NAME_LENGTH = 100;

// Reads one submitted field as text. Anything that is not plain text (for example an array
// sent by a tampered form, such as card_name[]=x) is treated as empty instead of becoming "Array".
function inputString(array $input, string $key, bool $trim = true): string
{
    $value = $input[$key] ?? '';
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        return '';
    }

    return $trim ? trim((string)$value) : (string)$value;
}

function validateCardId($rawId): ?int
{
    if ($rawId === null || $rawId === '' || is_array($rawId)) {
        return null;
    }

    $id = filter_var($rawId, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1]
    ]);

    return ($id === false) ? null : (int)$id;
}

function validateGiftCardData(array $input): array
{
    $errors = [];

    $cardName = inputString($input, 'card_name');
    $cardType = inputString($input, 'card_type');
    $rawValue = inputString($input, 'card_value');
    $rawPoints = inputString($input, 'points_required');

    // 1. Card Name: present and <= 100 chars (per VARCHAR(100) in schema)
    if ($cardName === '') {
        $errors[] = 'Card Name is required.';
    } elseif (mb_strlen($cardName) > MAX_CARD_NAME_LENGTH) {
        $errors[] = 'Card Name must not exceed ' . MAX_CARD_NAME_LENGTH . ' characters.';
    }

    // 2. Card Type: must be in allowed list
    if (!in_array($cardType, ALLOWED_CARD_TYPES, true)) {
        $errors[] = 'Card Type must be one of: ' . implode(', ', ALLOWED_CARD_TYPES) . '.';
    }

    // 3. Card Value: must be a positive number (> 0)
    if ($rawValue === '' || !is_numeric($rawValue) || (float)$rawValue <= 0) {
        $errors[] = 'Card Value must be a positive number greater than 0.';
    }

    // 4. Points Required: must be a positive whole number (integer > 0)
    $pointsInt = filter_var($rawPoints, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1]
    ]);
    if ($pointsInt === false) {
        $errors[] = 'Points Required must be a positive whole number.';
    }

    return [
        'valid' => empty($errors),
        'errors' => $errors,
        'data' => [
            'cardName' => $cardName,
            'cardType' => $cardType,
            'cardValue' => empty($errors) ? round((float)$rawValue, 2) : $rawValue,
            'points' => ($pointsInt !== false) ? (int)$pointsInt : $rawPoints,
        ],
    ];
}

// ---------------------------------------------------------------------------
// HW4: customer validation (cust-add.php)
// ---------------------------------------------------------------------------

const ALLOWED_ACCOUNT_TYPES = ['BIG Member', 'BIG Gold', 'BIG Platinum'];
const MAX_USER_FIELD_LENGTH = 100;     // VARCHAR(100) in the USER table
const MIN_USERNAME_LENGTH = 3;
const MIN_PASSWORD_LENGTH = 8;
const MAX_PASSWORD_BYTES = 72;         // password_hash() (bcrypt) ignores bytes after 72
const MAX_STARTING_POINTS = 10000000;

// Same check as validateCardId(): a positive whole number, or null.
function validateAccountId($rawId): ?int
{
    return validateCardId($rawId);
}

// Validates the Add Customer form. The returned data never includes the confirmation password.
function validateCustomerData(array $input): array
{
    $errors = [];

    $userName = inputString($input, 'user_name');
    $password = inputString($input, 'password', false);            // not trimmed: spaces may be intentional
    $confirmPassword = inputString($input, 'confirm_password', false);
    $firstName = inputString($input, 'first_name');
    $lastName = inputString($input, 'last_name');
    $accountType = inputString($input, 'account_type');
    $rawPoints = inputString($input, 'starting_points');

    // 1. Username: required, 3-100 characters, letters, numbers, period, underscore, or hyphen
    if ($userName === '') {
        $errors[] = 'Username is required.';
    } elseif (mb_strlen($userName) < MIN_USERNAME_LENGTH || mb_strlen($userName) > MAX_USER_FIELD_LENGTH) {
        $errors[] = 'Username must be between ' . MIN_USERNAME_LENGTH . ' and ' . MAX_USER_FIELD_LENGTH . ' characters.';
    } elseif (!preg_match('/^[A-Za-z0-9._-]+$/', $userName)) {
        $errors[] = 'Username may contain only letters, numbers, periods, underscores, and hyphens.';
    }

    // 2. Password: required, 8-72 bytes, and must match the confirmation
    if ($password === '') {
        $errors[] = 'Password is required.';
    } elseif (strlen($password) < MIN_PASSWORD_LENGTH) {
        $errors[] = 'Password must be at least ' . MIN_PASSWORD_LENGTH . ' characters.';
    } elseif (strlen($password) > MAX_PASSWORD_BYTES) {
        $errors[] = 'Password must not exceed ' . MAX_PASSWORD_BYTES . ' characters.';
    } elseif (!hash_equals($password, $confirmPassword)) {
        $errors[] = 'Password and Confirm Password must match.';
    }

    // 3. First and last name: required, up to 100 characters
    if ($firstName === '') {
        $errors[] = 'First Name is required.';
    } elseif (mb_strlen($firstName) > MAX_USER_FIELD_LENGTH) {
        $errors[] = 'First Name must not exceed ' . MAX_USER_FIELD_LENGTH . ' characters.';
    }
    if ($lastName === '') {
        $errors[] = 'Last Name is required.';
    } elseif (mb_strlen($lastName) > MAX_USER_FIELD_LENGTH) {
        $errors[] = 'Last Name must not exceed ' . MAX_USER_FIELD_LENGTH . ' characters.';
    }

    // 4. Account Type: must be in the allowed list
    if (!in_array($accountType, ALLOWED_ACCOUNT_TYPES, true)) {
        $errors[] = 'Account Type must be one of: ' . implode(', ', ALLOWED_ACCOUNT_TYPES) . '.';
    }

    // 5. Starting Points: whole number from 0 to 10,000,000
    $pointsInt = filter_var($rawPoints, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0, 'max_range' => MAX_STARTING_POINTS]
    ]);
    if ($pointsInt === false) {
        $errors[] = 'Starting Points must be a whole number from 0 to ' . number_format(MAX_STARTING_POINTS) . '.';
    }

    return [
        'valid' => empty($errors),
        'errors' => $errors,
        'data' => [
            'userName' => $userName,
            'password' => $password,
            'firstName' => $firstName,
            'lastName' => $lastName,
            'accountType' => $accountType,
            'points' => ($pointsInt !== false) ? (int)$pointsInt : $rawPoints,
        ],
    ];
}
