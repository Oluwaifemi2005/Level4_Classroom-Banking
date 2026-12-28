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
    $transactionPin = $_POST['transaction_pin'] ?? '';
    $confirmTransactionPin = $_POST['confirm_transaction_pin'] ?? '';

    // Reject unexpected input types.
    if (
        !is_string($firstNameInput) ||
        !is_string($lastNameInput) ||
        !is_string($emailInput) ||
        !is_string($password) ||
        !is_string($confirmPassword) ||
        !is_string($transactionPin) ||
        !is_string($confirmTransactionPin)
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

    // 9. Validate transaction PIN.
    if (!preg_match('/\A[0-9]{4}\z/', $transactionPin)) {
        $errors[] = 'Transaction PIN must contain exactly 4 digits.';
    }

    // 10. Confirm transaction PIN matches.
    if ($transactionPin !== $confirmTransactionPin) {
        $errors[] = 'Transaction PINs do not match.';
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

    // Hash the customer's transaction PIN.
    $transactionPinHash = password_hash($transactionPin, PASSWORD_DEFAULT);

    // Generate a unique account number.
    $accountNumber = generateUniqueAccountNumber($conn);

    try {
        // Start a database transaction.
        $conn->begin_transaction();

        // 1. Create the customer.
        $stmt = $conn->prepare(
            "INSERT INTO users
            (first_name, last_name, email, password_hash, transaction_pin_hash, role)
            VALUES (?, ?, ?, ?, ?, 'customer')"
        );

        $stmt->bind_param(
            "sssss",
            $firstName,
            $lastName,
            $email,
            $passwordHash,
            $transactionPinHash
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

        // Clear transaction PIN values from memory.
        $transactionPin = '';
        $confirmTransactionPin = '';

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
    <?php
    $assetPrefix = '';
    require_once __DIR__ . '/components/layout_head.php';
    ?>
</head>
<body>

    <div class="cb-auth-shell">
        <aside class="cb-auth-aside">
            <a href="login.php" class="cb-brand">
                <span class="cb-brand-mark" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 21h18"/>
                        <path d="M5 21V10"/>
                        <path d="M19 21V10"/>
                        <path d="M9 21V10"/>
                        <path d="M15 21V10"/>
                        <path d="M2 10l10-7 10 7"/>
                    </svg>
                </span>
                <span class="cb-brand-text">
                    <span class="cb-brand-name">Classroom Bank</span>
                    <span class="cb-brand-tag">Digital Banking</span>
                </span>
            </a>

            <div class="cb-auth-aside-content">
                <h2 class="cb-auth-headline">Open your Classroom Bank account in seconds.</h2>
                <p class="cb-auth-lead">
                    Receive your unique 10-digit account number immediately upon registration and start managing your balance online.
                </p>

                <ul class="cb-auth-features">
                    <li>
                        <span class="cb-auth-feature-dot" aria-hidden="true">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        </span>
                        <span>Automatic 10-digit account number generation</span>
                    </li>
                    <li>
                        <span class="cb-auth-feature-dot" aria-hidden="true">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        </span>
                        <span>Strong password encryption &amp; CSRF protection</span>
                    </li>
                    <li>
                        <span class="cb-auth-feature-dot" aria-hidden="true">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        </span>
                        <span>Fund your wallet &amp; transfer to other accounts</span>
                    </li>
                </ul>
            </div>

            <div class="cb-auth-footer-note">
                Classroom Bank &middot; Customer Account Onboarding
            </div>
        </aside>

        <main class="cb-auth-main">
            <div class="cb-auth-card" style="max-width: 500px;">
                <div class="cb-auth-mobile-brand align-items-center gap-2">
                    <span class="cb-brand-mark" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 21h18"/>
                            <path d="M5 21V10"/>
                            <path d="M19 21V10"/>
                            <path d="M9 21V10"/>
                            <path d="M15 21V10"/>
                            <path d="M2 10l10-7 10 7"/>
                        </svg>
                    </span>
                    <span class="fw-bold fs-5" style="color: var(--cb-primary);">Classroom Bank</span>
                </div>

                <h1 class="cb-auth-title">Create Your Bank Account</h1>
                <p class="cb-auth-subtitle">Fill in your details below to register a new customer account.</p>

                <?php if (!empty($errors)): ?>
                    <div class="cb-alert cb-alert-danger" role="alert">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"/>
                            <line x1="12" x2="12" y1="8" y2="12"/>
                            <line x1="12" x2="12.01" y1="16" y2="16"/>
                        </svg>
                        <div>
                            <strong>Please review the following:</strong>
                            <ul>
                                <?php foreach ($errors as $error): ?>
                                    <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($successMessage !== ''): ?>
                    <div class="cb-alert cb-alert-success" role="status">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                            <polyline points="22 4 12 14.01 9 11.01"/>
                        </svg>
                        <div>
                            <div class="fw-semibold mb-1">Account Created</div>
                            <div><?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    </div>

                    <a href="login.php" class="cb-btn cb-btn-primary cb-btn-lg w-100 mt-2">
                        <span>Proceed to Login</span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="5" x2="19" y1="12" y2="12"/>
                            <polyline points="12 5 19 12 12 19"/>
                        </svg>
                    </a>
                <?php endif; ?>

                <?php if ($successMessage === ''): ?>
                    <form action="" method="POST" class="d-flex flex-column gap-3">
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                        >

                        <div class="row g-3">
                            <div class="col-sm-6">
                                <label for="first_name" class="cb-form-label">First Name</label>
                                <input
                                    type="text"
                                    id="first_name"
                                    name="first_name"
                                    class="cb-form-control"
                                    placeholder="First name"
                                    autocomplete="given-name"
                                    value="<?= htmlspecialchars($firstName, ENT_QUOTES, 'UTF-8') ?>"
                                    required
                                >
                            </div>

                            <div class="col-sm-6">
                                <label for="last_name" class="cb-form-label">Last Name</label>
                                <input
                                    type="text"
                                    id="last_name"
                                    name="last_name"
                                    class="cb-form-control"
                                    placeholder="Last name"
                                    autocomplete="family-name"
                                    value="<?= htmlspecialchars($lastName, ENT_QUOTES, 'UTF-8') ?>"
                                    required
                                >
                            </div>
                        </div>

                        <div>
                            <label for="email" class="cb-form-label">Email Address</label>
                            <input
                                type="email"
                                id="email"
                                name="email"
                                class="cb-form-control"
                                placeholder="you@example.com"
                                autocomplete="email"
                                value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                                required
                            >
                        </div>

                        <div>
                            <label for="password" class="cb-form-label">Password</label>
                            <div class="cb-password-field">
                                <input
                                    type="password"
                                    id="password"
                                    name="password"
                                    class="cb-form-control cb-password-input"
                                    placeholder="Create a strong password"
                                    autocomplete="new-password"
                                    required
                                >
                                <button
                                    type="button"
                                    class="cb-password-toggle"
                                    data-password-toggle="password"
                                    data-label-show="Show password"
                                    data-label-hide="Hide password"
                                    aria-label="Show password"
                                    aria-controls="password"
                                    aria-pressed="false"
                                >
                                    <svg class="cb-eye-show" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                    </svg>
                                    <svg class="cb-eye-hide d-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/>
                                        <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c6.5 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/>
                                        <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/>
                                        <line x1="2" x2="22" y1="2" y2="22"/>
                                    </svg>
                                </button>
                            </div>
                            <div class="cb-form-hint">
                                At least 8 characters with uppercase, lowercase, a number and a special character.
                            </div>
                        </div>

                        <div>
                            <label for="confirm_password" class="cb-form-label">Confirm Password</label>
                            <div class="cb-password-field">
                                <input
                                    type="password"
                                    id="confirm_password"
                                    name="confirm_password"
                                    class="cb-form-control cb-password-input"
                                    placeholder="Re-enter your password"
                                    autocomplete="new-password"
                                    required
                                >
                                <button
                                    type="button"
                                    class="cb-password-toggle"
                                    data-password-toggle="confirm_password"
                                    data-label-show="Show confirm password"
                                    data-label-hide="Hide confirm password"
                                    aria-label="Show confirm password"
                                    aria-controls="confirm_password"
                                    aria-pressed="false"
                                >
                                    <svg class="cb-eye-show" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                    </svg>
                                    <svg class="cb-eye-hide d-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/>
                                        <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c6.5 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/>
                                        <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/>
                                        <line x1="2" x2="22" y1="2" y2="22"/>
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <div>
                            <label for="transaction_pin" class="cb-form-label">
                                Transaction PIN
                            </label>
                            <input
                                type="password"
                                id="transaction_pin"
                                name="transaction_pin"
                                class="cb-form-control"
                                placeholder="Enter 4-digit PIN"
                                inputmode="numeric"
                                pattern="[0-9]{4}"
                                maxlength="4"
                                autocomplete="off"
                                required
                            >
                            <div class="cb-form-hint">
                                Create a 4-digit PIN to authorize transfers and withdrawals.
                            </div>
                        </div>

                        <div>
                            <label for="confirm_transaction_pin" class="cb-form-label">
                                Confirm Transaction PIN
                            </label>
                            <input
                                type="password"
                                id="confirm_transaction_pin"
                                name="confirm_transaction_pin"
                                class="cb-form-control"
                                placeholder="Re-enter your 4-digit PIN"
                                inputmode="numeric"
                                pattern="[0-9]{4}"
                                maxlength="4"
                                autocomplete="off"
                                required
                            >
                        </div>

                        <button type="submit" class="cb-btn cb-btn-primary cb-btn-lg w-100 mt-1">
                            <span>Create Account</span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <line x1="5" x2="19" y1="12" y2="12"/>
                                <polyline points="12 5 19 12 12 19"/>
                            </svg>
                        </button>
                    </form>
                <?php endif; ?>

                <p class="text-center mt-4 mb-0" style="font-size: 0.9rem; color: var(--cb-text-muted);">
                    Already have an account?
                    <a href="login.php" class="fw-semibold" style="color: var(--cb-primary);">Login</a>
                </p>
            </div>
        </main>
    </div>

    <script src="assets/js/app.js"></script>
</body>
</html>
