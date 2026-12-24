
<?php

require_once __DIR__ . '/../includes/auth.php';

// Only authenticated administrators can access this page.
$admin = requireAuth('admin');

$error = '';
$success = '';

// Get and validate the customer ID from the URL.
$customerId = filter_var(
    $_GET['id'] ?? '',
    FILTER_VALIDATE_INT
);

if (!$customerId || $customerId < 1) {
    die('Invalid customer ID.');
}

// Fetch the customer. Admin accounts cannot be edited here.
$stmt = $conn->prepare("
    SELECT id, first_name, last_name, email
    FROM users
    WHERE id = ? AND role = 'customer'
    LIMIT 1
");

$stmt->bind_param("i", $customerId);
$stmt->execute();

$result = $stmt->get_result();
$customer = $result->fetch_assoc();

$stmt->close();

if (!$customer) {
    die('Customer not found.');
}

// Handle the edit form submission.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validate the CSRF token.
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION['csrf_token'], $submittedToken)
    ) {
        $error = 'Invalid request. Please refresh the page and try again.';
    } else {

        // Confirm that submitted values are strings.
        $firstNameInput = $_POST['first_name'] ?? '';
        $lastNameInput = $_POST['last_name'] ?? '';
        $emailInput = $_POST['email'] ?? '';

        if (
            !is_string($firstNameInput) ||
            !is_string($lastNameInput) ||
            !is_string($emailInput)
        ) {
            $error = 'Invalid form data.';
        } else {

            // Clean and normalize the submitted values.
            $firstName = cleanName($firstNameInput);
            $lastName = cleanName($lastNameInput);
            $email = normalizeEmail($emailInput);

            // Validate the submitted information.
            if (
                !isValidName($firstName) ||
                !isValidName($lastName) ||
                mb_strlen($firstName) > 100 ||
                mb_strlen($lastName) > 100
            ) {
                $error = 'Names must be between 3 and 100 characters.';
            } elseif (
                !isValidEmail($email) ||
                mb_strlen($email) > 255
            ) {
                $error = 'Please enter a valid email address.';
            } else {

                // Check whether another user already owns this email.
                $stmt = $conn->prepare("
                    SELECT id
                    FROM users
                    WHERE email = ? AND id != ?
                    LIMIT 1
                ");

                $stmt->bind_param("si", $email, $customerId);
                $stmt->execute();

                $emailExists = $stmt->get_result()->num_rows > 0;

                $stmt->close();

                if ($emailExists) {
                    $error = 'This email address is already in use.';
                } else {

                    try {

                        // Update only the customer's personal information.
                        $stmt = $conn->prepare("
                            UPDATE users
                            SET first_name = ?, last_name = ?, email = ?
                            WHERE id = ? AND role = 'customer'
                        ");

                        $stmt->bind_param(
                            "sssi",
                            $firstName,
                            $lastName,
                            $email,
                            $customerId
                        );

                        $stmt->execute();
                        $stmt->close();

                        $success = 'Customer information updated successfully.';

                        // Update the displayed customer details.
                        $customer['first_name'] = $firstName;
                        $customer['last_name'] = $lastName;
                        $customer['email'] = $email;

                    } catch (mysqli_sql_exception $exception) {

                        // Do not expose database errors to the browser.
                        error_log($exception->getMessage());

                        $error = 'Unable to update customer information. Please try again.';
                    }
                }
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Customer | Classroom Bank</title>
    <?php
    $assetPrefix = '../';
    require_once __DIR__ . '/../components/layout_head.php';
    ?>
</head>
<body>
    <?php
    $pageTitle = 'Edit Customer';
    $pageSubtitle = 'Update personal information for customer #' . (int) $customerId;
    $activePage = 'edit-customer.php';
    require_once __DIR__ . '/../components/admin_nav.php';
    ?>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <a href="customers.php" class="cb-btn cb-btn-outline cb-btn-sm">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <line x1="19" x2="5" y1="12" y2="12"/>
                <polyline points="12 19 5 12 12 5"/>
            </svg>
            <span>Back to Customers</span>
        </a>

        <a href="view-customer.php?id=<?= (int) $customerId ?>" class="cb-btn cb-btn-soft cb-btn-sm">
            <span>View Customer Profile</span>
        </a>
    </div>

    <div class="row justify-content-center">
        <div class="col-lg-8">
            <section class="cb-card">
                <div class="cb-card-header">
                    <div>
                        <h2 class="cb-card-title">Customer Information</h2>
                        <p class="cb-card-subtitle">Modify the customer's first name, last name or email address.</p>
                    </div>
                    <span class="cb-badge cb-badge-neutral cb-mono">ID #<?= (int) $customerId ?></span>
                </div>

                <?php if ($error): ?>
                    <div class="cb-alert cb-alert-danger" role="alert">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"/>
                            <line x1="12" x2="12" y1="8" y2="12"/>
                            <line x1="12" x2="12.01" y1="16" y2="16"/>
                        </svg>
                        <div><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="cb-alert cb-alert-success" role="status">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                            <polyline points="22 4 12 14.01 9 11.01"/>
                        </svg>
                        <div><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                <?php endif; ?>

                <form method="POST" class="d-flex flex-column gap-3">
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
                                maxlength="100"
                                value="<?= htmlspecialchars($customer['first_name'], ENT_QUOTES, 'UTF-8') ?>"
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
                                maxlength="100"
                                value="<?= htmlspecialchars($customer['last_name'], ENT_QUOTES, 'UTF-8') ?>"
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
                            maxlength="255"
                            value="<?= htmlspecialchars($customer['email'], ENT_QUOTES, 'UTF-8') ?>"
                            required
                        >
                        <div class="cb-form-hint">Must be a valid, unique email address.</div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-3 mt-2">
                        <button type="submit" class="cb-btn cb-btn-primary cb-btn-lg">
                            Save Changes
                        </button>
                        <a href="view-customer.php?id=<?= (int) $customerId ?>" class="cb-btn cb-btn-outline">
                            Cancel
                        </a>
                    </div>
                </form>
            </section>
        </div>
    </div>

    <?php require_once __DIR__ . '/../components/layout_footer.php'; ?>
</body>
</html>
