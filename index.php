
<?php

require_once __DIR__ . '/includes/init.php';

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = normalizeEmail($_POST['email'] ?? '');

    if (!isValidEmail($email)) {

        $message = 'Please enter a valid email address.';

    } else {

        $sql = "SELECT id, first_name, last_name, email
                FROM users
                WHERE email = ?";

        $stmt = $conn->prepare($sql);

        $stmt->bind_param("s", $email);

        $stmt->execute();

        $result = $stmt->get_result();

        $user = $result->fetch_assoc();

        if ($user) {

            $message = "Customer found: "
                . htmlspecialchars($user['first_name'])
                . " "
                . htmlspecialchars($user['last_name']);

        } else {

            $message = "No customer found with that email.";

        }

        $stmt->close();
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Lookup</title>
</head>
<body>

    <h2>Customer Lookup Test</h2>

    <?php if ($message !== ''): ?>
        <p><?= $message ?></p>
    <?php endif; ?>

    <form method="POST">

        <label for="email">Customer Email:</label>

        <input
            type="email"
            name="email"
            id="email"
            required
        >

        <button type="submit">Search Customer</button>

    </form>

</body>
</html>
