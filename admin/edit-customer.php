
<?php

require_once __DIR__ . '/../includes/auth.php';

// Only authenticated administrators can access this page.
requireAuth('admin');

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
    <title>Edit Customer | Admin</title>
</head>
<body>

    <h1>Edit Customer</h1>

    <p>
        <a href="customers.php">Back to Customers</a>
        |
        <a href="view-customer.php?id=<?= (int) $customerId ?>">
            View Customer
        </a>
    </p>

    <?php if ($error): ?>
        <p style="color: red;">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </p>
    <?php endif; ?>

    <?php if ($success): ?>
        <p style="color: green;">
            <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
        </p>
    <?php endif; ?>

    <form method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
        >

        <div>
            <label for="first_name">First Name</label>
            <br>
            <input
                type="text"
                id="first_name"
                name="first_name"
                maxlength="100"
                value="<?= htmlspecialchars($customer['first_name'], ENT_QUOTES, 'UTF-8') ?>"
                required
            >
        </div>

        <br>

        <div>
            <label for="last_name">Last Name</label>
            <br>
            <input
                type="text"
                id="last_name"
                name="last_name"
                maxlength="100"
                value="<?= htmlspecialchars($customer['last_name'], ENT_QUOTES, 'UTF-8') ?>"
                required
            >
        </div>

        <br>

        <div>
            <label for="email">Email Address</label>
            <br>
            <input
                type="email"
                id="email"
                name="email"
                maxlength="255"
                value="<?= htmlspecialchars($customer['email'], ENT_QUOTES, 'UTF-8') ?>"
                required
            >
        </div>

        <br>

        <button type="submit">Save Changes</button>

    </form>

</body>
</html>
