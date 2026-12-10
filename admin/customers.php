
<?php

require_once __DIR__ . '/../includes/auth.php';

// Only administrators can access this page.
$admin = requireAuth('admin');

// Retrieve all customers and their account information.
$stmt = $conn->prepare(
    "SELECT
        users.id,
        users.first_name,
        users.last_name,
        users.email,
        users.created_at,
        accounts.account_number,
        accounts.balance
     FROM users
     LEFT JOIN accounts
        ON users.id = accounts.user_id
     WHERE users.role = 'customer'
     ORDER BY users.created_at DESC"
);

$stmt->execute();

$result = $stmt->get_result();

$customers = $result->fetch_all(MYSQLI_ASSOC);

$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Customers | Classroom Bank</title>
</head>
<body>

    <h1>Registered Customers</h1>

    <p>
        Welcome,
        <?= htmlspecialchars($admin['first_name'], ENT_QUOTES, 'UTF-8'); ?>
    </p>

    <a href="dashboard.php">Back to Dashboard</a>

    <hr>

    <?php if (empty($customers)): ?>

        <p>No customers have registered yet.</p>

    <?php else: ?>

        <table border="1" cellpadding="10">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Account Number</th>
                    <th>Balance</th>
                    <th>Registration Date</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($customers as $customer): ?>

                    <tr>
                        <td>
                            <?= (int) $customer['id']; ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $customer['first_name'] . ' ' . $customer['last_name'],
                                ENT_QUOTES,
                                'UTF-8'
                            ); ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($customer['email'], ENT_QUOTES, 'UTF-8'); ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $customer['account_number'] ?? 'No account',
                                ENT_QUOTES,
                                'UTF-8'
                            ); ?>
                        </td>

                        <td>
                            ₦<?= number_format((float) $customer['balance'] / 100, 2); ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($customer['created_at'], ENT_QUOTES, 'UTF-8'); ?>
                        </td>
                        <td>
                            <a href="view-customer.php?id=<?= (int) $customer['id']; ?>">
                                View Details
                            </a>

                            |

                            <a href="edit-customer.php?id=<?= (int) $customer['id']; ?>">
                                Edit Customer
                            </a>
                        </td>
                    </tr>

                <?php endforeach; ?>

            </tbody>
        </table>

    <?php endif; ?>

</body>
</html>
