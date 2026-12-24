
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
    <?php
    $assetPrefix = '../';
    require_once __DIR__ . '/../components/layout_head.php';
    require_once __DIR__ . '/../components/ui_helpers.php';
    ?>
</head>

<body>
    <?php
    $pageTitle = 'Pending Deposits';
    $pageSubtitle = 'Recheck deposits that have not yet been confirmed with Paystack';
    $activePage = 'pending-deposits.php';
    require_once __DIR__ . '/../components/customer_nav.php';
    ?>

    <section class="cb-card">
        <div class="cb-card-header">
            <div>
                <h2 class="cb-card-title">Unconfirmed Deposits</h2>
                <p class="cb-card-subtitle">
                    These are deposits that have not yet been confirmed as successful. You can recheck their payment status with Paystack.
                </p>
            </div>
            <a href="fund.php" class="cb-btn cb-btn-accent cb-btn-sm">
                <span>New Deposit</span>
            </a>
        </div>

        <?php if (empty($pendingDeposits)): ?>
            <div class="cb-empty-state">
                <div class="cb-empty-icon" aria-hidden="true">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                        <polyline points="22 4 12 14.01 9 11.01"/>
                    </svg>
                </div>
                <h3 class="cb-empty-title">No pending deposits</h3>
                <p class="cb-empty-text">You have no pending deposits awaiting confirmation.</p>
                <a href="dashboard.php" class="cb-btn cb-btn-outline">Return to Dashboard</a>
            </div>
        <?php else: ?>
            <div class="cb-table-wrap">
                <table class="cb-table">
                    <thead>
                        <tr>
                            <th>Reference</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($pendingDeposits as $deposit): ?>
                            <tr>
                                <td>
                                    <span class="cb-mono"><?= htmlspecialchars($deposit['reference'], ENT_QUOTES, 'UTF-8') ?></span>
                                </td>

                                <td>
                                    <span class="cb-amount-neutral">
                                        ₦<?= number_format((int) $deposit['amount'] / 100, 2) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= cbRenderStatusBadge('pending') ?>
                                </td>

                                <td style="color: var(--cb-text-secondary); white-space: nowrap;">
                                    <?= htmlspecialchars($deposit['created_at'], ENT_QUOTES, 'UTF-8') ?>
                                </td>

                                <td class="text-end">
                                    <form action="verify-payment.php" method="POST" class="d-inline">
                                        <input
                                            type="hidden"
                                            name="reference"
                                            value="<?= htmlspecialchars($deposit['reference'], ENT_QUOTES, 'UTF-8') ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                                        >

                                        <button type="submit" class="cb-btn cb-btn-primary cb-btn-sm">
                                            Recheck Payment
                                        </button>
                                    </form>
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
