
<?php

require_once __DIR__ . '/../includes/auth.php';

// Only authenticated customers can access this page.
$user = requireAuth('customer');

$error = '';

// Retrieve a previous success message after redirect.
$success = $_SESSION['transfer_success'] ?? '';

unset($_SESSION['transfer_success']);

$recipientAccountNumber = '';
$amountInput = '';
$narration = '';
$recipientName = '';
$transactionPin = $_POST['transaction_pin'] ?? '';

// STEP 1: Retrieve the sender's bank account.
$stmt = $conn->prepare(
    "SELECT id, account_number, balance
     FROM accounts
     WHERE user_id = ?
     LIMIT 1"
);

$stmt->bind_param("i", $user['id']);
$stmt->execute();

$result = $stmt->get_result();
$senderAccount = $result->fetch_assoc();

$stmt->close();

if (!$senderAccount) {
    exit('Your bank account could not be found.');
}

// STEP 2: Process the transfer form.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validate the CSRF token.
    if (
        !isset($_POST['csrf_token']) ||
        !isset($_SESSION['csrf_token']) ||
        !hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token']
        )
    ) {

        $error = 'Invalid request. Please try again.';

    } else {

        // Retrieve submitted values.
        $recipientAccountNumber = trim(
            $_POST['account_number'] ?? ''
        );

        $amountInput = trim($_POST['amount'] ?? '');

        $narration = trim($_POST['narration'] ?? '');

        // STEP 3: Validate recipient account number.
        if (!preg_match('/^\d{10}$/D', $recipientAccountNumber)) {

            $error = 'Please enter a valid 10-digit account number.';

        } else {

            // Find the recipient's account.
            $stmt = $conn->prepare(
                "SELECT
                    accounts.id,
                    accounts.account_number,
                    users.first_name,
                    users.last_name
                 FROM accounts
                 INNER JOIN users
                    ON accounts.user_id = users.id
                 WHERE accounts.account_number = ?
                 LIMIT 1"
            );

            $stmt->bind_param("s", $recipientAccountNumber);
            $stmt->execute();

            $result = $stmt->get_result();
            $recipientAccount = $result->fetch_assoc();

            $stmt->close();

            if (!$recipientAccount) {

                $error = 'The recipient account number does not exist.';

            } elseif (
                (int) $recipientAccount['id'] ===
                (int) $senderAccount['id']
            ) {

                $error = 'You cannot transfer money to your own account.';

            } else {

                $recipientName = $recipientAccount['first_name']
                    . ' '
                    . $recipientAccount['last_name'];
            }
        }

        // STEP 4: Validate the amount.
        if ($error === '') {

            if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $amountInput)) {

                $error = 'Enter a valid amount with no more than two decimal places.';

            } else {

                $parts = explode('.', $amountInput, 2);

                $wholeNaira = $parts[0];

                $fractionalNaira = $parts[1] ?? '';

                $fractionalNaira = str_pad(
                    $fractionalNaira,
                    2,
                    '0'
                );

                if (
                    strlen($wholeNaira) > 15 ||
                    (int) $wholeNaira > intdiv(PHP_INT_MAX, 100)
                ) {

                    $error = 'The transfer amount is too large.';

                } else {

                    // Convert naira into kobo.
                    $amountKobo = (
                        (int) $wholeNaira * 100
                    ) + (int) $fractionalNaira;

                    if ($amountKobo <= 0) {

                        $error = 'The transfer amount must be greater than zero.';

                    } elseif (
                        $amountKobo > (int) $senderAccount['balance']
                    ) {

                        $error = 'Insufficient account balance.';
                    }
                }
            }
        }

        // Validate the transaction PIN format.
        if (
            $error === '' &&
            (
                !is_string($transactionPin) ||
                !preg_match('/\A[0-9]{4}\z/', $transactionPin)
            )
        ) {
            $error = 'Please enter a valid 4-digit transaction PIN.';
        }

        // STEP 5: Validate narration.
        if (
            $error === '' &&
            mb_strlen($narration) > 255
        ) {

            $error = 'Narration cannot exceed 255 characters.';
        }

        // STEP 6: Execute the actual transfer.
        if ($error === '') {

            try {

                // Get the account IDs.
                $senderAccountId = (int) $senderAccount['id'];

                $recipientAccountId = (int) $recipientAccount['id'];

                // Start a database transaction.
                $conn->begin_transaction();

                // Lock the customer's user row.
                $userLockStmt = $conn->prepare(
                    "SELECT id, daily_limit
                    FROM users
                    WHERE id = ?
                    FOR UPDATE"
                );

                $userLockStmt->bind_param("i", $user['id']);
                $userLockStmt->execute();

                $lockedUser = $userLockStmt->get_result()->fetch_assoc();

                $userLockStmt->close();

                if (!$lockedUser) {
                    throw new RuntimeException('Customer account could not be found.');
                }

                // Check whether the customer has exceeded the PIN attempt limit.
                $pinLimit = checkPinRateLimit(
                    (int) $user['id'],
                    getClientIpAddress()
                );

                if (!$pinLimit['allowed']) {
                    throw new RuntimeException($pinLimit['message']);
                }

                // Verify the customer's transaction PIN.
                $isPinValid = verifyTransactionPin(
                    $conn,
                    (int) $user['id'],
                    $transactionPin
                );

                if (!$isPinValid) {

                    // Record the failed PIN attempt in Redis.
                    $pinAttempt = recordFailedPinAttempt(
                        (int) $user['id'],
                        getClientIpAddress()
                    );

                    if ($pinAttempt['blocked']) {
                        throw new RuntimeException($pinAttempt['message']);
                    }

                    throw new RuntimeException('Invalid transaction PIN.');
                }



                // Calculate the current day's boundaries in Lagos time.
                $lagosTimezone = new DateTimeZone('Africa/Lagos');
                $utcTimezone = new DateTimeZone('UTC');

                $startOfDay = new DateTimeImmutable('today', $lagosTimezone);
                $startOfNextDay = $startOfDay->modify('+1 day');

                // Convert the boundaries to UTC for the MySQL connection.
                $startOfDayUtc = $startOfDay
                    ->setTimezone($utcTimezone)
                    ->format('Y-m-d H:i:s');

                $startOfNextDayUtc = $startOfNextDay
                    ->setTimezone($utcTimezone)
                    ->format('Y-m-d H:i:s');

                // Calculate the customer's successful outgoing transfers today.
                $dailyTransferStmt = $conn->prepare(
                    "SELECT COALESCE(SUM(t.amount), 0) AS total_transferred
                    FROM transactions AS t
                    INNER JOIN accounts AS a
                        ON a.id = t.source_account_id
                    WHERE a.user_id = ?
                    AND t.type = 'transfer'
                    AND t.status = 'successful'
                    AND t.created_at >= ?
                    AND t.created_at < ?"
                );

                $dailyTransferStmt->bind_param(
                    "iss",
                    $user['id'],
                    $startOfDayUtc,
                    $startOfNextDayUtc
                );

                $dailyTransferStmt->execute();

                $dailyTransferResult = $dailyTransferStmt
                    ->get_result()
                    ->fetch_assoc();

                $dailyTransferStmt->close();

                $todayTransferred = (int) $dailyTransferResult['total_transferred'];
                $dailyLimit = (int) $lockedUser['daily_limit'];

                // Check whether this transfer would exceed the daily limit.
                if (($todayTransferred + $amountKobo) > $dailyLimit) {
                    throw new RuntimeException('Daily transfer limit exceeded.');
                }



                // Lock both accounts in a consistent order.
                $firstAccountId = min(
                    $senderAccountId,
                    $recipientAccountId
                );

                $secondAccountId = max(
                    $senderAccountId,
                    $recipientAccountId
                );

                $lockStmt = $conn->prepare(
                    "SELECT id, balance
                     FROM accounts
                     WHERE id IN (?, ?)
                     ORDER BY id
                     FOR UPDATE"
                );

                $lockStmt->bind_param(
                    "ii",
                    $firstAccountId,
                    $secondAccountId
                );

                $lockStmt->execute();

                $result = $lockStmt->get_result();

                $lockedAccounts = [];

                while ($row = $result->fetch_assoc()) {

                    $lockedAccounts[(int) $row['id']] = $row;
                }

                $lockStmt->close();

                // Confirm both accounts still exist.
                if (
                    !isset($lockedAccounts[$senderAccountId]) ||
                    !isset($lockedAccounts[$recipientAccountId])
                ) {

                    throw new RuntimeException(
                        'One of the bank accounts could not be found.'
                    );
                }

                // STEP 7: Recheck the sender's latest balance.
                $currentBalance = (int) $lockedAccounts[
                    $senderAccountId
                ]['balance'];

                if ($currentBalance < $amountKobo) {

                    throw new RuntimeException(
                        'Insufficient balance for this transfer.'
                    );
                }

                // STEP 8: Debit the sender.
                $debitStmt = $conn->prepare(
                    "UPDATE accounts
                     SET balance = balance - ?
                     WHERE id = ?
                     AND balance >= ?"
                );

                $debitStmt->bind_param(
                    "iii",
                    $amountKobo,
                    $senderAccountId,
                    $amountKobo
                );

                $debitStmt->execute();

                if ($debitStmt->affected_rows !== 1) {

                    throw new RuntimeException(
                        'Unable to debit the sender account.'
                    );
                }

                $debitStmt->close();

                // STEP 9: Credit the recipient.
                $creditStmt = $conn->prepare(
                    "UPDATE accounts
                     SET balance = balance + ?
                     WHERE id = ?"
                );

                $creditStmt->bind_param(
                    "ii",
                    $amountKobo,
                    $recipientAccountId
                );

                $creditStmt->execute();

                if ($creditStmt->affected_rows !== 1) {

                    throw new RuntimeException(
                        'Unable to credit the recipient account.'
                    );
                }

                $creditStmt->close();

                // STEP 10: Create a unique transfer reference.
                $reference = 'CBANK-TRF-'
                    . bin2hex(random_bytes(12));

                $type = 'transfer';

                $status = 'successful';

                $transferNarration = $narration !== ''
                    ? $narration
                    : null;

                // STEP 11: Save the transfer record.
                $transactionStmt = $conn->prepare(
                    "INSERT INTO transactions
                    (
                        reference,
                        type,
                        amount,
                        source_account_id,
                        destination_account_id,
                        status,
                        narration
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?)"
                );

                $transactionStmt->bind_param(
                    "ssiiiss",
                    $reference,
                    $type,
                    $amountKobo,
                    $senderAccountId,
                    $recipientAccountId,
                    $status,
                    $transferNarration
                );

                $transactionStmt->execute();

                $transactionStmt->close();

                // STEP 12: Commit all three operations.
                $conn->commit();

                // Clear the customer's PIN attempt counter after a successful transfer.
                clearPinRateLimit((int) $user['id']);

                // Invalidate transaction caches for both sender and recipient after commit.
                invalidateAccountTransactionCaches($senderAccountId);
                invalidateAccountTransactionCaches($recipientAccountId);

                // Save a success message for the redirected page.
                $_SESSION['transfer_success'] =
                    'Transfer completed successfully! Reference: '
                    . $reference;

                // Prevent form resubmission on refresh.
                header('Location: transfer.php');
                exit;

            } catch (Throwable $e) {

                // Undo all changes if anything failed.
                try {

                    $conn->rollback();

                } catch (Throwable $rollbackError) {

                    error_log(
                        'Transfer rollback error: '
                        . $rollbackError->getMessage()
                    );
                }

                error_log(
                    'Transfer processing error: '
                    . $e->getMessage()
                );

                if ($e->getMessage() === 'Invalid transaction PIN.') {

                    $error = 'Incorrect transaction PIN. Please try again.';

                } elseif (
                    str_starts_with(
                        $e->getMessage(),
                        'Too many incorrect transaction PIN attempts.'
                    )
                ) {

                    $error = $e->getMessage();

                } elseif (
                    $e->getMessage() === 'Transaction verification is temporarily unavailable. Please try again later.'
                ) {

                    $error = $e->getMessage();

                } elseif (
                    str_contains(
                        $e->getMessage(),
                        'Insufficient balance'
                    )
                ) {

                    $error = 'Insufficient balance. Please check your available funds.';

                } elseif ($e->getMessage() === 'Daily transfer limit exceeded.') {
                    $error = 'You have exceeded your daily transfer limit. Please try a smaller amount or try again tomorrow.';
                } else {

                    $error = 'Your transfer could not be completed. Please try again.';
                }
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transfer Money | Classroom Bank</title>
    <?php
    $assetPrefix = '../';
    require_once __DIR__ . '/../components/layout_head.php';
    ?>
</head>

<body>
    <?php
    $pageTitle = 'Transfer Money';
    $pageSubtitle = 'Send funds securely to another Classroom Bank account';
    $activePage = 'transfer.php';
    require_once __DIR__ . '/../components/customer_nav.php';
    ?>

    <div class="row g-4">
        <div class="col-lg-7">
            <section class="cb-card">
                <div class="cb-card-header">
                    <div>
                        <h2 class="cb-card-title">Transfer Details</h2>
                        <p class="cb-card-subtitle">Enter the recipient's 10-digit account number and transfer amount.</p>
                    </div>
                </div>

                <?php if ($error !== ''): ?>
                    <div class="cb-alert cb-alert-danger" role="alert">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"/>
                            <line x1="12" x2="12" y1="8" y2="12"/>
                            <line x1="12" x2="12.01" y1="16" y2="16"/>
                        </svg>
                        <div><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                <?php endif; ?>

                <?php if ($success !== ''): ?>
                    <div class="cb-alert cb-alert-success" role="status">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                            <polyline points="22 4 12 14.01 9 11.01"/>
                        </svg>
                        <div>
                            <div class="fw-semibold mb-1">Transfer Completed</div>
                            <div><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" class="d-flex flex-column gap-3">
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                    >

                    <div>
                        <label for="account_number" class="cb-form-label">Recipient Account Number</label>
                        <input
                            type="text"
                            id="account_number"
                            name="account_number"
                            class="cb-form-control cb-mono"
                            maxlength="10"
                            inputmode="numeric"
                            placeholder="10-digit account number"
                            required
                            value="<?= htmlspecialchars($recipientAccountNumber, ENT_QUOTES, 'UTF-8') ?>"
                        >
                        <div class="cb-form-hint">Must be an active 10-digit Classroom Bank account number.</div>
                    </div>

                    <div>
                        <label for="amount" class="cb-form-label">Amount (₦)</label>
                        <div class="cb-input-group">
                            <span class="cb-input-prefix" aria-hidden="true">₦</span>
                            <input
                                type="text"
                                id="amount"
                                name="amount"
                                class="cb-form-control cb-tabular"
                                inputmode="decimal"
                                placeholder="e.g. 1500.50"
                                required
                                value="<?= htmlspecialchars($amountInput, ENT_QUOTES, 'UTF-8') ?>"
                            >
                        </div>
                        <div class="cb-form-hint">Enter a positive amount up to your available balance.</div>
                    </div>

                    <div>
                        <label for="narration" class="cb-form-label">Narration <span style="color: var(--cb-text-muted); font-weight: 400;">(Optional)</span></label>
                        <textarea
                            id="narration"
                            name="narration"
                            class="cb-form-control"
                            rows="3"
                            maxlength="255"
                            placeholder="Add a brief note for this transfer"
                        ><?= htmlspecialchars($narration, ENT_QUOTES, 'UTF-8') ?></textarea>
                        <div class="cb-form-hint">Maximum 255 characters.</div>
                    </div>

                    <div>
                        <label for="transaction_pin" class="cb-form-label">
                            Transaction PIN
                        </label>

                        <input
                            type="password"
                            id="transaction_pin"
                            name="transaction_pin"
                            class="cb-form-control"
                            placeholder="Enter your 4-digit PIN"
                            inputmode="numeric"
                            pattern="[0-9]{4}"
                            maxlength="4"
                            autocomplete="off"
                            required
                        >

                        <div class="cb-form-hint">
                            Enter your transaction PIN to authorize this transfer.
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-3 mt-2">
                        <button type="submit" class="cb-btn cb-btn-primary cb-btn-lg">
                            <span>Confirm &amp; Transfer Money</span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <line x1="5" x2="19" y1="12" y2="12"/>
                                <polyline points="12 5 19 12 12 19"/>
                            </svg>
                        </button>
                        <a href="dashboard.php" class="cb-btn cb-btn-outline">Cancel</a>
                    </div>
                </form>
            </section>
        </div>

        <div class="col-lg-5">
            <div class="d-flex flex-column gap-4">
                <section class="cb-balance-card">
                    <div class="cb-balance-label">Available Balance</div>
                    <p class="cb-balance-amount" style="font-size: 1.85rem;">
                        ₦<?= number_format((int) $senderAccount['balance'] / 100, 2) ?>
                    </p>
                    <div class="cb-account-pill">
                        <span>From Account:</span>
                        <strong><?= htmlspecialchars($senderAccount['account_number'], ENT_QUOTES, 'UTF-8') ?></strong>
                    </div>
                </section>

                <section class="cb-card" aria-label="Transfer Confirmation Summary">
                    <h2 class="cb-card-title mb-1">Transfer Confirmation Summary</h2>
                    <p class="cb-card-subtitle mb-3">Review your details carefully before submitting.</p>

                    <div class="cb-kv-list mb-3">
                        <div class="cb-kv-row">
                            <span class="cb-kv-label">Sender Account</span>
                            <span class="cb-kv-value cb-mono"><?= htmlspecialchars($senderAccount['account_number'], ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="cb-kv-row">
                            <span class="cb-kv-label">Recipient Account</span>
                            <span class="cb-kv-value cb-mono" id="cbSummaryAccount">
                                <?= $recipientAccountNumber !== '' ? htmlspecialchars($recipientAccountNumber, ENT_QUOTES, 'UTF-8') : 'Not entered yet' ?>
                            </span>
                        </div>
                        <div class="cb-kv-row">
                            <span class="cb-kv-label">Amount</span>
                            <span class="cb-kv-value cb-tabular" id="cbSummaryAmount">₦0.00</span>
                        </div>
                        <div class="cb-kv-row">
                            <span class="cb-kv-label">Narration</span>
                            <span class="cb-kv-value" id="cbSummaryNarration">
                                <?= $narration !== '' ? htmlspecialchars($narration, ENT_QUOTES, 'UTF-8') : '—' ?>
                            </span>
                        </div>
                    </div>

                    <div class="cb-alert cb-alert-warning mb-0">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/>
                            <line x1="12" x2="12" y1="9" y2="13"/>
                            <line x1="12" x2="12.01" y1="17" y2="17"/>
                        </svg>
                        <div style="font-size: 0.83rem;">
                            Please verify the recipient's 10-digit account number and transfer amount. Completed transfers take effect immediately.
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>

    <?php require_once __DIR__ . '/../components/layout_footer.php'; ?>
</body>

</html>
