
<?php

require_once __DIR__ . '/../includes/auth.php';

// Only authenticated customers can access this page.
$user = requireAuth('customer');

// Load Paystack configuration.
$paystackConfig = require __DIR__ . '/../config/paystack.php';

$error = '';
$message = '';

// STEP 1: Retrieve the customer's bank account.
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


// STEP 2: Retrieve the transaction reference.

// Paystack returns the customer using GET.
// Manual rechecks use POST.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validate the CSRF token for manual rechecks.
    if (
        !isset($_POST['csrf_token']) ||
        !isset($_SESSION['csrf_token']) ||
        !hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token']
        )
    ) {
        exit('Invalid request. Please try again.');
    }

    $reference = trim($_POST['reference'] ?? '');

} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {

    // Retrieve the reference from Paystack's callback.
    $reference = trim($_GET['reference'] ?? '');

} else {

    http_response_code(405);
    exit('Method not allowed.');

}

if ($reference === '') {
    exit('Transaction reference is missing.');
}


// STEP 3: Find the customer's deposit in our database.
$stmt = $conn->prepare(
    "SELECT id, reference, amount, status
     FROM transactions
     WHERE reference = ?
     AND destination_account_id = ?
     AND type = 'deposit'
     LIMIT 1"
);

$stmt->bind_param("si", $reference, $account['id']);
$stmt->execute();

$result = $stmt->get_result();
$transaction = $result->fetch_assoc();

$stmt->close();

if (!$transaction) {
    exit('Transaction not found or access denied.');
}

// STEP 4: Check whether this deposit was already processed.
if ($transaction['status'] === 'successful') {

    $message = 'This deposit has already been successfully processed.';

} elseif ($transaction['status'] !== 'pending') {

    $message = 'This transaction is no longer pending.';

} else {

    // STEP 5: Ask Paystack to verify the transaction.
    $secretKey = $paystackConfig['secret_key'];

    $verifyUrl = 'https://api.paystack.co/transaction/verify/'
        . rawurlencode($reference);

    $ch = curl_init($verifyUrl);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $secretKey
        ],
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30
    ]);

    $response = curl_exec($ch);

    if ($response === false) {

        error_log('Paystack verification error: ' . curl_error($ch));

        $error = 'Unable to contact Paystack. Please try again later.';

    } else {

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        $paystackResult = json_decode($response, true);

        if (
            $httpCode !== 200 ||
            !is_array($paystackResult) ||
            ($paystackResult['status'] ?? false) !== true ||
            !isset($paystackResult['data']) ||
            !is_array($paystackResult['data'])
        ) {

            $error = 'Unable to verify this payment with Paystack.';

        } else {

            $payment = $paystackResult['data'];

            // STEP 6: Validate the payment details.

            $referenceMatches =
                ($payment['reference'] ?? '') === $transaction['reference'];

            $amountMatches =
                isset($payment['amount']) &&
                $payment['amount'] === (int) $transaction['amount'];

            $currencyMatches =
                ($payment['currency'] ?? '') === 'NGN';

            $paymentSuccessful =
                ($payment['status'] ?? '') === 'success';

            // STEP 7: Credit the account only if every check passes.
            if (
                $referenceMatches &&
                $amountMatches &&
                $currencyMatches &&
                $paymentSuccessful
            ) {

                try {

                    // Start a database transaction.
                    $conn->begin_transaction();

                    // Lock the deposit record.
                    $lockStmt = $conn->prepare(
                        "SELECT id, status
                         FROM transactions
                         WHERE id = ?
                         FOR UPDATE"
                    );

                    $lockStmt->bind_param("i", $transaction['id']);
                    $lockStmt->execute();

                    $lockedTransaction = $lockStmt
                        ->get_result()
                        ->fetch_assoc();

                    $lockStmt->close();

                    if (!$lockedTransaction) {
                        throw new RuntimeException(
                            'Transaction record not found.'
                        );
                    }

                    // Prevent the same deposit from being credited twice.
                    if ($lockedTransaction['status'] === 'successful') {

                        $conn->commit();

                        $message = 'This deposit has already been credited.';

                    } elseif ($lockedTransaction['status'] !== 'pending') {

                        $conn->rollback();

                        $message = 'This deposit is no longer pending.';

                    } else {

                        // Lock the customer's bank account.
                        $accountLockStmt = $conn->prepare(
                            "SELECT id
                             FROM accounts
                             WHERE id = ?
                             FOR UPDATE"
                        );

                        $accountLockStmt->bind_param(
                            "i",
                            $account['id']
                        );

                        $accountLockStmt->execute();

                        $lockedAccount = $accountLockStmt
                            ->get_result()
                            ->fetch_assoc();

                        $accountLockStmt->close();

                        if (!$lockedAccount) {
                            throw new RuntimeException(
                                'Bank account not found.'
                            );
                        }

                        // Add the deposit amount to the account balance.
                        $depositAmount = (int) $transaction['amount'];
                        $accountId = (int) $account['id'];

                        $creditStmt = $conn->prepare(
                            "UPDATE accounts
                             SET balance = balance + ?
                             WHERE id = ?"
                        );

                        $creditStmt->bind_param(
                            "ii",
                            $depositAmount,
                            $accountId
                        );

                        $creditStmt->execute();

                        if ($creditStmt->affected_rows !== 1) {
                            throw new RuntimeException(
                                'Account credit failed.'
                            );
                        }

                        $creditStmt->close();

                        // Mark the deposit as successful.
                        $updateStmt = $conn->prepare(
                            "UPDATE transactions
                             SET status = 'successful'
                             WHERE id = ?
                             AND status = 'pending'"
                        );

                        $updateStmt->bind_param(
                            "i",
                            $transaction['id']
                        );

                        $updateStmt->execute();

                        if ($updateStmt->affected_rows !== 1) {
                            throw new RuntimeException(
                                'Transaction status update failed.'
                            );
                        }

                        $updateStmt->close();

                        // Commit both database changes together.
                        $conn->commit();

                        $message = 'Payment verified and your account has been credited successfully!';
                    }

                } catch (Throwable $e) {

                    // Roll back database changes if something goes wrong.
                    try {
                        $conn->rollback();
                    } catch (Throwable $rollbackError) {
                        error_log(
                            'Deposit rollback error: '
                            . $rollbackError->getMessage()
                        );
                    }

                    error_log(
                        'Deposit processing error: '
                        . $e->getMessage()
                    );

                    $error = 'We could not complete your deposit. Please try again.';
                }

            } elseif (
                !$referenceMatches ||
                !$amountMatches ||
                !$currencyMatches
            ) {

                $error = 'Payment details do not match our records. Your balance has not been changed.';

            } else {

                $paymentStatus = htmlspecialchars(
                    $payment['status'] ?? 'unknown',
                    ENT_QUOTES,
                    'UTF-8'
                );

                $message = 'Payment is not yet successful. Current status: '
                    . $paymentStatus;
            }
        }
    }

    curl_close($ch);
}


// Refresh the transaction status before displaying it.
$statusStmt = $conn->prepare(
    "SELECT status
     FROM transactions
     WHERE id = ?
     AND reference = ?
     AND destination_account_id = ?
     LIMIT 1"
);

$statusStmt->bind_param(
    "isi",
    $transaction['id'],
    $reference,
    $account['id']
);

$statusStmt->execute();

$latestTransaction = $statusStmt->get_result()->fetch_assoc();

$statusStmt->close();

if ($latestTransaction) {
    $transaction['status'] = $latestTransaction['status'];
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Payment Verification | Classroom Bank</title>
</head>

<body>

    <?php require_once __DIR__ . '/../components/customer_nav.php'; ?>

    <h1>Payment Verification</h1>

    <?php if ($error !== ''): ?>
        <p>
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </p>
    <?php endif; ?>

    <?php if ($message !== ''): ?>
        <p>
            <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
        </p>
    <?php endif; ?>

    <p>
        Transaction Reference:
        <?= htmlspecialchars($reference, ENT_QUOTES, 'UTF-8') ?>
    </p>

    <p>
        Deposit Amount:
        ₦<?= number_format((int) $transaction['amount'] / 100, 2) ?>
    </p>

    <p>
        Current Transaction Status:
        <?= htmlspecialchars($transaction['status'], ENT_QUOTES, 'UTF-8') ?>
    </p>

    <p>
        <a href="dashboard.php">Return to Dashboard</a>
    </p>

</body>

</html>
