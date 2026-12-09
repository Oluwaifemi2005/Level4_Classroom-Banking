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

// Stop if the customer has no bank account.
if (!$account) {
    http_response_code(404);
    exit('Bank account not found.');
}

$accountId = (int) $account['id'];


$filter = $_GET['filter'] ?? 'all';

if (!in_array($filter, ['all', '7days'], true)) {
    $filter = 'all';
}


if ($filter === '7days') {
    $stmt = $conn->prepare(
        "SELECT *
         FROM transactions
         WHERE (
             source_account_id = ?
             OR destination_account_id = ?
         )
         AND created_at >= DATE_SUB(
             NOW(),
             INTERVAL 7 DAY
         )
         ORDER BY created_at DESC"
    );
} else {
    $stmt = $conn->prepare(
        "SELECT *
         FROM transactions
         WHERE source_account_id = ?
            OR destination_account_id = ?
         ORDER BY created_at DESC"
    );
}

$stmt->bind_param("ii", $accountId, $accountId);
$stmt->execute();

$result = $stmt->get_result();

$transactions = [];

while ($row = $result->fetch_assoc()) {
    $transactions[] = $row;
}

$stmt->close();

?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transaction History</title>
</head>
<body>

    <?php require_once __DIR__ . '/../components/customer_nav.php'; ?>

    <h1>Transaction History</h1>

    <p>Account Number:
        <?= htmlspecialchars($account['account_number']) ?>
    </p>

    <!-- Transaction filters -->
    <a href="transactions.php?filter=all">All Transactions</a> |
    <a href="transactions.php?filter=7days">Last 7 Days</a>

    <hr>

    <?php if (empty($transactions)): ?>

        <p>No transactions found.</p>

    <?php else: ?>

        <table border="1" cellpadding="10" cellspacing="0">

            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Type</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Date</th>
                    <th>Narration</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($transactions as $transaction): ?>

                    <?php
                    if ($transaction['type'] === 'deposit') {
                        $direction = 'Deposit';
                    } elseif (
                        (int) $transaction['source_account_id'] === $accountId
                    ) {
                        $direction = 'Sent';
                    } else {
                        $direction = 'Received';
                    }

                    $amountNaira = number_format(
                        $transaction['amount'] / 100,
                        2
                    );

                    $date = new DateTime($transaction['created_at']);
                    $date->setTimezone(
                        new DateTimeZone('Africa/Lagos')
                    );
                    ?>

                    <tr>
                        <td>
                            <?= htmlspecialchars($transaction['reference']) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($direction) ?>
                        </td>

                        <td>
                            ₦<?= $amountNaira ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($transaction['status']) ?>
                        </td>

                        <td>
                            <?= $date->format('d M Y, h:i A') ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($transaction['narration'] ?? '—') ?>
                        </td>
                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

    <?php endif; ?>

</body>
</html>
