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


$historyCacheKey = transactionHistoryCacheKey($accountId, $filter);
$cachedTransactions = redisCacheGetJson($historyCacheKey);

if ($cachedTransactions !== null) {
    $transactions = $cachedTransactions;
} else {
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

    redisCacheSetJson($historyCacheKey, $transactions, REDIS_TRANSACTION_CACHE_TTL);
}

?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transaction History | Classroom Bank</title>
    <?php
    $assetPrefix = '../';
    require_once __DIR__ . '/../components/layout_head.php';
    require_once __DIR__ . '/../components/ui_helpers.php';
    ?>
</head>
<body>
    <?php
    $pageTitle = 'Transaction History';
    $pageSubtitle = 'Review all incoming deposits and transfers on your account';
    $activePage = 'transactions.php';
    require_once __DIR__ . '/../components/customer_nav.php';
    ?>

    <section class="cb-card">
        <div class="cb-card-header">
            <div>
                <h2 class="cb-card-title">Account Transactions</h2>
                <div class="cb-account-pill mt-2">
                    <span>Account Number:</span>
                    <strong><?= htmlspecialchars($account['account_number'], ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
            </div>

            <div class="cb-filter-group" role="group" aria-label="Filter transactions by date">
                <a
                    href="transactions.php?filter=all"
                    class="cb-filter-link<?= $filter === 'all' ? ' is-active' : '' ?>"
                    <?= $filter === 'all' ? 'aria-current="true"' : '' ?>
                >
                    All Transactions
                </a>
                <a
                    href="transactions.php?filter=7days"
                    class="cb-filter-link<?= $filter === '7days' ? ' is-active' : '' ?>"
                    <?= $filter === '7days' ? 'aria-current="true"' : '' ?>
                >
                    Last 7 Days
                </a>
            </div>
        </div>

        <?php if (empty($transactions)): ?>
            <div class="cb-empty-state">
                <div class="cb-empty-icon" aria-hidden="true">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/>
                        <path d="M8 7h8"/>
                        <path d="M8 11h8"/>
                        <path d="M8 15h5"/>
                    </svg>
                </div>
                <h3 class="cb-empty-title">No transactions found</h3>
                <p class="cb-empty-text">
                    <?= $filter === '7days'
                        ? 'There are no transactions recorded in the last 7 days.'
                        : 'You do not have any transactions recorded yet.' ?>
                </p>
                <div class="d-flex justify-content-center gap-2 flex-wrap">
                    <?php if ($filter === '7days'): ?>
                        <a href="transactions.php?filter=all" class="cb-btn cb-btn-outline">View All Transactions</a>
                    <?php endif; ?>
                    <a href="fund.php" class="cb-btn cb-btn-primary">Fund Account</a>
                </div>
            </div>
        <?php else: ?>
            <div class="cb-table-wrap">
                <table class="cb-table">
                    <thead>
                        <tr>
                            <th>Reference</th>
                            <th>Type</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Date &amp; Time</th>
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

                            $isIncoming = ($direction === 'Deposit' || $direction === 'Received');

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
                                    <span class="cb-mono"><?= htmlspecialchars($transaction['reference'], ENT_QUOTES, 'UTF-8') ?></span>
                                </td>

                                <td>
                                    <?= cbRenderDirectionBadge($direction, $isIncoming) ?>
                                </td>

                                <td>
                                    <span class="<?= $isIncoming ? 'cb-amount-in' : 'cb-amount-out' ?>">
                                        <?= $isIncoming ? '+' : '-' ?>₦<?= $amountNaira ?>
                                    </span>
                                </td>

                                <td>
                                    <?= cbRenderStatusBadge($transaction['status']) ?>
                                </td>

                                <td style="color: var(--cb-text-secondary); white-space: nowrap;">
                                    <?= $date->format('d M Y, h:i A') ?>
                                </td>

                                <td style="color: var(--cb-text-secondary); max-width: 260px;">
                                    <?= htmlspecialchars($transaction['narration'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php require_once __DIR__ . '/../components/layout_footer.php'; ?>
</body>
</html>
