<?php

function cleanName(string $name): string
{
    return trim($name);
}

function isValidName(string $name): bool
{
    return mb_strlen($name) >= 3;
}

function normalizeEmail(string $email): string
{
    return strtolower(trim($email));
}

function isValidEmail(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function isStrongPassword(string $password): bool
{
    return strlen($password) >= 8
        && preg_match('/[A-Z]/', $password)
        && preg_match('/[a-z]/', $password)
        && preg_match('/[0-9]/', $password)
        && preg_match('/[^A-Za-z0-9]/', $password);
}

function passwordsMatch(string $password, string $confirmation): bool
{
    return $password === $confirmation;
}




function generateUniqueAccountNumber(mysqli $conn): string
{
    do {
        $accountNumber = '';

        // Generate exactly 10 random digits.
        for ($i = 0; $i < 10; $i++) {
            $accountNumber .= (string) random_int(0, 9);
        }

        // Check whether the number already exists.
        $stmt = $conn->prepare(
            "SELECT id FROM accounts WHERE account_number = ? LIMIT 1"
        );

        $stmt->bind_param("s", $accountNumber);
        $stmt->execute();

        $result = $stmt->get_result();
        $exists = $result->num_rows > 0;

        $stmt->close();

    } while ($exists);

    return $accountNumber;
}


function verifyTransactionPin(
    mysqli $conn,
    int $userId,
    string $submittedPin
): bool {

    // Ensure the submitted PIN contains exactly 4 digits.
    if (!preg_match('/\A[0-9]{4}\z/', $submittedPin)) {
        return false;
    }

    // Retrieve the customer's stored PIN hash.
    $stmt = $conn->prepare(
        "SELECT transaction_pin_hash
            FROM users
            WHERE id = ?
            LIMIT 1
            FOR UPDATE"
    );

    $stmt->bind_param("i", $userId);
    $stmt->execute();

    $result = $stmt->get_result();
    $user = $result->fetch_assoc();

    $stmt->close();

    // Reject users who don't have a transaction PIN.
    if (!$user || empty($user['transaction_pin_hash'])) {
        return false;
    }

    // Compare the submitted PIN against the stored hash.
    return password_verify(
        $submittedPin,
        $user['transaction_pin_hash']
    );
}

