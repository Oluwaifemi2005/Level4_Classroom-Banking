
<?php

require_once __DIR__ . '/../includes/auth.php';

// Only authenticated customers can access this page.
$user = requireAuth('customer');

$error = '';
$pendingDeposits = [];

// Retrieve the customer's bank account.
$stmt = $conn->prepare(
    "SELECT id
     FROM accounts
     WHERE user_id = ?
     LIMIT 1"
);

$stmt->bind_param("i", $user['id']);
$stmt->execute();

$result = $stmt->get_result();
$account = $result->fetch_assoc();

$stmt->close();

if (!$account) {
    exit('Bank account not found.');
}

// Retrieve all pending deposits belonging to this customer.
$stmt = $conn->prepare(
    "SELECT id, reference, amount, created_at
     FROM transactions
     WHERE destination_account_id = ?
     AND type = 'deposit'
     AND status = 'pending'
     ORDER BY created_at DESC"
);

$stmt->bind_param("i", $account['id']);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $pendingDeposits[] = $row;
}

$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pending Deposits | Classroom Bank</title>
</head>

<body>

    <?php require_once __DIR__ . '/../components/customer_nav.php'; ?>

    <h1>Pending Deposits</h1>

    <p>
        These are deposits that have not yet been confirmed as successful.
        You can recheck their payment status with Paystack.
    </p>

    <?php if (empty($pendingDeposits)): ?>

        <p>You have no pending deposits.</p>

    <?php else: ?>

        <table border="1" cellpadding="10">

            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Amount</th>
                    <th>Date</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($pendingDeposits as $deposit): ?>

                    <tr>

                        <td>
                            <?= htmlspecialchars(
                                $deposit['reference'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </td>

                        <td>
                            ₦<?= number_format(
                                (int) $deposit['amount'] / 100,
                                2
                            ) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $deposit['created_at'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </td>

                        <td>

                            <form
                                action="verify-payment.php"
                                method="POST"
                            >

                                <input
                                    type="hidden"
                                    name="reference"
                                    value="<?= htmlspecialchars(
                                        $deposit['reference'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= htmlspecialchars(
                                        $_SESSION['csrf_token'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>"
                                >

                                <button type="submit">
                                    Recheck Payment
                                </button>

                            </form>

                        </td>

                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

    <?php endif; ?>

</body>

</html>
