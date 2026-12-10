
<?php

require_once __DIR__ . '/../includes/auth.php';

// Only administrators can access this page.
$admin = requireAuth('admin');

// Get the customer ID from the URL.
$customerId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$customerId || $customerId < 1) {
    http_response_code(400);
    exit('Invalid customer ID.');
}

// Retrieve the customer and their account information.
$stmt = $conn->prepare(
    "SELECT
        users.id,
        users.first_name,
        users.last_name,
        users.email,
        users.photo,
        users.created_at,
        accounts.account_number,
        accounts.balance
     FROM users
     LEFT JOIN accounts
        ON users.id = accounts.user_id
     WHERE users.id = ?
       AND users.role = 'customer'
     LIMIT 1"
);

$stmt->bind_param("i", $customerId);
$stmt->execute();

$result = $stmt->get_result();

$customer = $result->fetch_assoc();

$stmt->close();

// Ensure the customer exists.
if (!$customer) {
    http_response_code(404);
    exit('Customer not found.');
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Details | Classroom Bank</title>
</head>
<body>

    <h1>Customer Details</h1>

    <p>
        Administrator:
        <?= htmlspecialchars($admin['first_name'], ENT_QUOTES, 'UTF-8'); ?>
    </p>

    <a href="customers.php">Back to Customers</a>

    |

    <a href="edit-customer.php?id=<?= (int) $customer['id']; ?>">
        Edit Customer Information
    </a>

    <hr>

    <?php if (!empty($customer['photo'])): ?>

        <img
            src="../uploads/<?= htmlspecialchars($customer['photo'], ENT_QUOTES, 'UTF-8'); ?>"
            alt="Customer profile photo"
            width="120"
        >

    <?php else: ?>

        <img
            src="../assets/default-avatar.svg"
            alt="Default profile photo"
            width="120"
        >

    <?php endif; ?>

    <h2>
        <?= htmlspecialchars(
            $customer['first_name'] . ' ' . $customer['last_name'],
            ENT_QUOTES,
            'UTF-8'
        ); ?>
    </h2>

    <p>
        <strong>Customer ID:</strong>
        <?= (int) $customer['id']; ?>
    </p>

    <p>
        <strong>Email:</strong>
        <?= htmlspecialchars($customer['email'], ENT_QUOTES, 'UTF-8'); ?>
    </p>

    <p>
        <strong>Account Number:</strong>
        <?= htmlspecialchars($customer['account_number'] ?? 'No account', ENT_QUOTES, 'UTF-8'); ?>
    </p>

    <p>
        <strong>Account Balance:</strong>
        ₦<?= number_format((float) $customer['balance'] / 100, 2); ?>
    </p>

    <p>
        <strong>Date Registered:</strong>
        <?= htmlspecialchars($customer['created_at'], ENT_QUOTES, 'UTF-8'); ?>
    </p>

</body>
</html>
