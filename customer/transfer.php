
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

                if (
                    str_contains(
                        $e->getMessage(),
                        'Insufficient balance'
                    )
                ) {

                    $error = 'Insufficient balance. Please check your available funds.';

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
</head>

<body>

    <?php require_once __DIR__ . '/../components/customer_nav.php'; ?>

    <h1>Transfer Money</h1>

    <p>
        Available Balance:
        ₦<?= number_format(
            (int) $senderAccount['balance'] / 100,
            2
        ) ?>
    </p>

    <?php if ($error !== ''): ?>

        <p>
            <?= htmlspecialchars(
                $error,
                ENT_QUOTES,
                'UTF-8'
            ) ?>
        </p>

    <?php endif; ?>

    <?php if ($success !== ''): ?>

        <p>
            <?= htmlspecialchars(
                $success,
                ENT_QUOTES,
                'UTF-8'
            ) ?>
        </p>

    <?php endif; ?>

    <form method="POST" action="">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars(
                $_SESSION['csrf_token'],
                ENT_QUOTES,
                'UTF-8'
            ) ?>"
        >

        <div>

            <label for="account_number">
                Recipient Account Number
            </label>

            <input
                type="text"
                id="account_number"
                name="account_number"
                maxlength="10"
                inputmode="numeric"
                required
                value="<?= htmlspecialchars(
                    $recipientAccountNumber,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
            >

        </div>

        <br>

        <div>

            <label for="amount">
                Amount (₦)
            </label>

            <input
                type="text"
                id="amount"
                name="amount"
                inputmode="decimal"
                placeholder="e.g. 1500.50"
                required
                value="<?= htmlspecialchars(
                    $amountInput,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
            >

        </div>

        <br>

        <div>

            <label for="narration">
                Narration (Optional)
            </label>

            <textarea
                id="narration"
                name="narration"
                maxlength="255"
            ><?= htmlspecialchars(
                $narration,
                ENT_QUOTES,
                'UTF-8'
            ) ?></textarea>

        </div>

        <br>

        <button type="submit">
            Transfer Money
        </button>

    </form>

</body>

</html>
