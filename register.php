
<?php
require_once __DIR__ . '/includes/init.php';

$errors = [];
$successMessage = '';

// Generate CSRF token if one doesn't exist.
// if (empty($_SESSION['csrf_token'])) {
//     $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
// }

$firstName = '';
$lastName = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. Verify CSRF token.
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION['csrf_token'], $submittedToken)
    ) {
        die('Invalid request. Please refresh the page and try again.');
    }

    // 2. Retrieve submitted information safely.
    $firstNameInput = $_POST['first_name'] ?? '';
    $lastNameInput = $_POST['last_name'] ?? '';
    $emailInput = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    // Reject unexpected input types.
    if (
        !is_string($firstNameInput) ||
        !is_string($lastNameInput) ||
        !is_string($emailInput) ||
        !is_string($password) ||
        !is_string($confirmPassword)
    ) {
        die('Invalid form data.');
    }

    // 3. Normalize names and email.
    $firstName = cleanName($firstNameInput);
    $lastName = cleanName($lastNameInput);
    $email = normalizeEmail($emailInput);

    // 4. Validate first name.
    if (!isValidName($firstName)) {
        $errors[] = 'First name must contain at least 3 characters.';
    }

    // 5. Validate last name.
    if ($lastName === '') {
        $errors[] = 'Last name is required.';
    }

    // 6. Validate email.
    if (!isValidEmail($email)) {
        $errors[] = 'Please enter a valid email address.';
    }

    // 7. Validate password strength.
    if (!isStrongPassword($password)) {
        $errors[] = 'Password must contain at least 8 characters, including uppercase, lowercase, a number and a special character.';
    }

    // 8. Confirm passwords match.
    if (!passwordsMatch($password, $confirmPassword)) {
        $errors[] = 'Passwords do not match.';
    }

    // 9. Check whether email already exists.
    if (empty($errors)) {
        $stmt = $conn->prepare(
            "SELECT id FROM users WHERE email = ? LIMIT 1"
        );

        $stmt->bind_param("s", $email);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $errors[] = 'An account with this email already exists.';
        }

        $stmt->close();
    }


$successMessage = '';

if (empty($errors)) {

    // Hash the customer's password.
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    // Generate a unique account number.
    $accountNumber = generateUniqueAccountNumber($conn);

    try {
        // Start a database transaction.
        $conn->begin_transaction();

        // 1. Create the customer.
        $stmt = $conn->prepare(
            "INSERT INTO users
            (first_name, last_name, email, password_hash, role)
            VALUES (?, ?, ?, ?, 'customer')"
        );

        $stmt->bind_param(
            "ssss",
            $firstName,
            $lastName,
            $email,
            $passwordHash
        );

        $stmt->execute();

        // Get the newly created customer's ID.
        $userId = $conn->insert_id;

        $stmt->close();

        // 2. Create the customer's bank account.
        $stmt = $conn->prepare(
            "INSERT INTO accounts
            (user_id, account_number, balance)
            VALUES (?, ?, 0)"
        );

        $stmt->bind_param("is", $userId, $accountNumber);

        $stmt->execute();

        $stmt->close();

        // Both operations succeeded.
        $conn->commit();

        $successMessage = 'Registration successful! Your account number is '
            . $accountNumber . '.';

        // Generate a fresh CSRF token.
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        // Clear password values from the form.
        $password = '';
        $confirmPassword = '';

    } catch (mysqli_sql_exception $e) {

        // Undo any database changes.
        $conn->rollback();

        // Record the technical error in the server log.
        error_log($e->getMessage());

        $errors[] = 'Registration could not be completed. Please try again.';
    }
}

}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account | Classroom Bank</title>
</head>
<body>

    <h1>Create Your Bank Account</h1>

    <?php if (!empty($errors)): ?>
        <div>
            <?php foreach ($errors as $error): ?>
                <p><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($successMessage !== ''): ?>
    <p>
        <?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?>
    </p>
    <?php endif; ?>



    <?php if ($successMessage === ''): ?>

    <!-- Keep your existing registration form here. -->
    <form action="" method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
        >

        <div>
            <label for="first_name">First Name</label>
            <input
                type="text"
                id="first_name"
                name="first_name"
                value="<?= htmlspecialchars($firstName, ENT_QUOTES, 'UTF-8') ?>"
                required
            >
        </div>

        <div>
            <label for="last_name">Last Name</label>
            <input
                type="text"
                id="last_name"
                name="last_name"
                value="<?= htmlspecialchars($lastName, ENT_QUOTES, 'UTF-8') ?>"
                required
            >
        </div>

        <div>
            <label for="email">Email Address</label>
            <input
                type="email"
                id="email"
                name="email"
                value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                required
            >
        </div>

        <div>
            <label for="password">Password</label>
            <input
                type="password"
                id="password"
                name="password"
                required
            >
        </div>

        <div>
            <label for="confirm_password">Confirm Password</label>
            <input
                type="password"
                id="confirm_password"
                name="confirm_password"
                required
            >
        </div>

        <button type="submit">Create Account</button>

    </form>

    <?php endif; ?>


    <p>Already have an account? <a href="login.php">Login</a></p>

</body>
</html>
