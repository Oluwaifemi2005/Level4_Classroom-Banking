
<?php

require_once __DIR__ . '/../includes/auth.php';

// Only authenticated customers can access this page.
$user = requireAuth('customer');

// Retrieve the customer's bank account.
$stmt = $conn->prepare(
    "SELECT id, account_number, balance
     FROM accounts
     WHERE user_id = ?
     LIMIT 1"
);

$stmt->bind_param("i", $user['id']);
$stmt->execute();

$result = $stmt->get_result();
$account = $result->fetch_assoc();

$stmt->close();

// Handle a missing bank account.
if (!$account) {
    exit('Bank account not found.');
}

// Get the customer's internal account ID.
$accountId = (int) $account['id'];

// Convert balance from kobo to naira.
$balanceKobo = (int) $account['balance'];

$balanceNaira = number_format(
    intdiv($balanceKobo, 100)
) . '.' . str_pad(
    (string) ($balanceKobo % 100),
    2,
    '0',
    STR_PAD_LEFT
);

// Retrieve the five most recent transactions.
$stmt = $conn->prepare(
    "SELECT
        id,
        reference,
        type,
        amount,
        status,
        narration,
        created_at,
        source_account_id,
        destination_account_id
     FROM transactions
     WHERE source_account_id = ?
        OR destination_account_id = ?
     ORDER BY created_at DESC, id DESC
     LIMIT 5"
);

$stmt->bind_param("ii", $accountId, $accountId);
$stmt->execute();

$transactions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Dashboard | Classroom Bank</title>
</head>

<body>
    <?php require_once __DIR__ . '/../components/customer_nav.php'; ?>

    <h1>
        Welcome,
        <?= htmlspecialchars($user['first_name'], ENT_QUOTES, 'UTF-8') ?>!
    </h1>

    <p>
        Account Holder:
        <?= htmlspecialchars(
            $user['first_name'] . ' ' . $user['last_name'],
            ENT_QUOTES,
            'UTF-8'
        ) ?>
    </p>

    <h2>Account Information</h2>

    <p>
        Account Number:
        <?= htmlspecialchars($account['account_number'], ENT_QUOTES, 'UTF-8') ?>
    </p>

    <h2>Available Balance</h2>

    <h1>₦<?= $balanceNaira ?></h1>


    <h2>Recent Transactions</h2>

    <?php if (empty($transactions)): ?>

        <p>You haven't made any transactions yet.</p>

    <?php else: ?>

        <table border="1" cellpadding="10">

            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Type</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Date</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($transactions as $transaction): ?>

                    <?php

                    // Determine transaction direction.
                    $direction = (
                        (int) $transaction['destination_account_id'] === $accountId
                    ) ? 'Received' : 'Sent';

                    // Determine transaction label.
                    $transactionType = $transaction['type'] === 'deposit'
                        ? 'Deposit'
                        : $direction;

                    // Convert transaction amount from kobo to naira.
                    $amountKobo = (int) $transaction['amount'];

                    $amountNaira = number_format(
                        intdiv($amountKobo, 100)
                    ) . '.' . str_pad(
                        (string) ($amountKobo % 100),
                        2,
                        '0',
                        STR_PAD_LEFT
                    );

                    ?>

                    <tr>

                        <td>
                            <?= htmlspecialchars(
                                $transaction['reference'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $transactionType,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </td>

                        <td>
                            ₦<?= $amountNaira ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $transaction['status'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $transaction['created_at'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

    <?php endif; ?>


    <h2>Account Actions</h2>

    <p>More banking features will be added here.</p>


    <form action="../logout.php" method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars(
                $_SESSION['csrf_token'],
                ENT_QUOTES,
                'UTF-8'
            ) ?>"
        >

        <button type="submit">Logout</button>

    </form>

</body>

</html>
