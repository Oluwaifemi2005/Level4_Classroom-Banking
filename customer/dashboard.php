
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

// Retrieve the five most recent transactions (60-second cache-aside, MySQL fallback).
$recentTxCacheKey = dashboardRecentTransactionsCacheKey($accountId);
$cachedTransactions = redisCacheGetJson($recentTxCacheKey);

if ($cachedTransactions !== null) {
    $transactions = $cachedTransactions;
} else {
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

    redisCacheSetJson($recentTxCacheKey, $transactions, REDIS_TRANSACTION_CACHE_TTL);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Dashboard | Classroom Bank</title>
    <?php
    $assetPrefix = '../';
    require_once __DIR__ . '/../components/layout_head.php';
    require_once __DIR__ . '/../components/ui_helpers.php';
    ?>
</head>

<body>
    <?php
    $pageTitle = 'Dashboard Overview';
    $pageSubtitle = 'Welcome back, ' . $user['first_name'] . '!';
    $activePage = 'dashboard.php';
    require_once __DIR__ . '/../components/customer_nav.php';
    ?>

    <div class="row g-4 mb-4">
        <div class="col-lg-8">
            <section class="cb-balance-card h-100 d-flex flex-column justify-content-between" aria-label="Account Balance">
                <div class="d-flex flex-column flex-md-row align-items-md-start justify-content-between gap-3">
                    <div>
                        <div class="cb-balance-label">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/>
                                <path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>
                            </svg>
                            <span>Available Balance</span>
                        </div>
                        <p class="cb-balance-amount">₦<?= $balanceNaira ?></p>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <a href="fund.php" class="cb-btn cb-btn-accent">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <line x1="12" x2="12" y1="5" y2="19"/>
                                <line x1="5" x2="19" y1="12" y2="12"/>
                            </svg>
                            <span>Fund Account</span>
                        </a>
                        <a href="transfer.php" class="cb-btn cb-btn-primary">
                            <span>Transfer Money</span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <line x1="5" x2="19" y1="12" y2="12"/>
                                <polyline points="12 5 19 12 12 19"/>
                            </svg>
                        </a>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-4 pt-3" style="border-top: 1px solid rgba(6, 78, 59, 0.1);">
                    <div class="cb-account-pill mt-0">
                        <span>Account Number:</span>
                        <strong><?= htmlspecialchars($account['account_number'], ENT_QUOTES, 'UTF-8') ?></strong>
                        <button
                            type="button"
                            class="cb-copy-btn"
                            data-copy-text="<?= htmlspecialchars($account['account_number'], ENT_QUOTES, 'UTF-8') ?>"
                            aria-label="Copy account number"
                        >
                            Copy
                        </button>
                    </div>

                    <div style="font-size: 0.85rem; color: var(--cb-text-secondary);">
                        Account Holder:
                        <strong style="color: var(--cb-text);">
                            <?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name'], ENT_QUOTES, 'UTF-8') ?>
                        </strong>
                    </div>
                </div>
            </section>
        </div>

        <div class="col-lg-4">
            <section class="cb-card h-100 d-flex flex-column justify-content-between" aria-label="Quick Actions">
                <div>
                    <h2 class="cb-card-title mb-1">Quick Actions</h2>
                    <p class="cb-card-subtitle mb-3">Access common account tasks</p>

                    <div class="d-flex flex-column gap-2">
                        <a href="fund.php" class="cb-action-tile">
                            <span class="cb-action-icon is-accent" aria-hidden="true">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <line x1="12" x2="12" y1="5" y2="19"/>
                                    <line x1="5" x2="19" y1="12" y2="12"/>
                                </svg>
                            </span>
                            <div>
                                <div class="fw-semibold" style="font-size: 0.92rem;">Fund Account</div>
                                <div style="font-size: 0.78rem; color: var(--cb-text-muted);">Deposit funds via Paystack</div>
                            </div>
                        </a>

                        <a href="transfer.php" class="cb-action-tile">
                            <span class="cb-action-icon" aria-hidden="true">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="m17 2 4 4-4 4"/>
                                    <path d="M3 11v-1a4 4 0 0 1 4-4h14"/>
                                    <path d="m7 22-4-4 4-4"/>
                                    <path d="M21 13v1a4 4 0 0 1-4 4H3"/>
                                </svg>
                            </span>
                            <div>
                                <div class="fw-semibold" style="font-size: 0.92rem;">Send Transfer</div>
                                <div style="font-size: 0.78rem; color: var(--cb-text-muted);">Transfer to a 10-digit account</div>
                            </div>
                        </a>

                        <a href="pending-deposits.php" class="cb-action-tile">
                            <span class="cb-action-icon" aria-hidden="true">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="10"/>
                                    <polyline points="12 6 12 12 16 14"/>
                                </svg>
                            </span>
                            <div>
                                <div class="fw-semibold" style="font-size: 0.92rem;">Pending Deposits</div>
                                <div style="font-size: 0.78rem; color: var(--cb-text-muted);">Recheck unconfirmed payments</div>
                            </div>
                        </a>
                    </div>
                </div>
            </section>
        </div>
    </div>

    <section class="cb-card" aria-label="Recent Transactions">
        <div class="cb-card-header">
            <div>
                <h2 class="cb-card-title">Recent Transactions</h2>
                <p class="cb-card-subtitle">Your 5 most recent account activities</p>
            </div>
            <a href="transactions.php" class="cb-btn cb-btn-soft cb-btn-sm">
                <span>View All Transactions</span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="5" x2="19" y1="12" y2="12"/>
                    <polyline points="12 5 19 12 12 19"/>
                </svg>
            </a>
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
                <h3 class="cb-empty-title">No transactions yet</h3>
                <p class="cb-empty-text">
                    You haven't made any transactions yet. Fund your account to get started.
                </p>
                <a href="fund.php" class="cb-btn cb-btn-primary">Fund Account</a>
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

                            $isIncoming = ($transactionType === 'Deposit' || $transactionType === 'Received');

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
                                    <span class="cb-mono"><?= htmlspecialchars($transaction['reference'], ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td>
                                    <?= cbRenderDirectionBadge($transactionType, $isIncoming) ?>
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
                                    <?= htmlspecialchars($transaction['created_at'], ENT_QUOTES, 'UTF-8') ?>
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
