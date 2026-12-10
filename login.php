
<?php
require_once __DIR__ . '/includes/init.php';

$error = '';
$email = '';

// if (empty($_SESSION['csrf_token'])) {
//     $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
// }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. Verify CSRF token.
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION['csrf_token'], $submittedToken)
    ) {
        die('Invalid request. Please refresh the page and try again.');
    }

    // 2. Retrieve submitted values.
    $emailInput = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';

    if (!is_string($emailInput) || !is_string($password)) {
        die('Invalid form data.');
    }

    // 3. Normalize email.
    $email = normalizeEmail($emailInput);

    // 4. Look up the customer.
    $stmt = $conn->prepare(
        "SELECT id, password_hash, role
         FROM users
         WHERE email = ?
         LIMIT 1"
    );

    $stmt->bind_param("s", $email);
    $stmt->execute();

    $result = $stmt->get_result();
    $user = $result->fetch_assoc();

    $stmt->close();

    // 5. Verify credentials.
    if ($user && password_verify($password, $user['password_hash'])) {

        // Prevent session fixation.
        session_regenerate_id(true);

        // Store the authenticated user's ID.
        $_SESSION['user_id'] = (int) $user['id'];

        // Track activity for session expiry.
        $_SESSION['last_activity'] = time();

        // Generate a fresh CSRF token.
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        // Redirect according to the database role.
        if ($user['role'] === 'admin') {
            header('Location: admin/dashboard.php');
            exit;
        }

        header('Location: customer/dashboard.php');
        exit;

    } else {
        // Same message whether email or password is incorrect.
        $error = 'Invalid email or password.';
    }
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Classroom Bank</title>
</head>
<body>

    <h1>Welcome Back</h1>
    <p>Login to access your bank account.</p>

    <?php if ($error !== ''): ?>
        <p><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <form action="" method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
        >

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

        <button type="submit">Login</button>

    </form>

    <p>Don't have an account? <a href="register.php">Register</a></p>

</body>
</html>
