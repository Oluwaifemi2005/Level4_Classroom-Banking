
<?php

require_once __DIR__ . '/../includes/auth.php';

// Only authenticated customers can access this page.
$user = requireAuth('customer');
$paystackConfig = require __DIR__ . '/../config/paystack.php';

$error = '';
$success = '';
$amountKobo = 0;

// STEP 1: Retrieve the customer's account FIRST.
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

if (!$account) {
    exit('Bank account not found.');
}

// STEP 2: Process the submitted deposit form.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validate the CSRF token.
    if (
        !isset($_POST['csrf_token']) ||
        !isset($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = 'Invalid request. Please try again.';
    } else {

        $amountInput = trim($_POST['amount'] ?? '');

        // Validate the amount.
        if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $amountInput)) {
            $error = 'Please enter a valid amount with no more than two decimal places.';
        } else {

            // Split the amount into naira and kobo.
            $parts = explode('.', $amountInput, 2);

            $wholeNaira = $parts[0];
            $fractionalNaira = $parts[1] ?? '';

            $fractionalNaira = str_pad($fractionalNaira, 2, '0');

            if (
                strlen($wholeNaira) > 15 ||
                (int) $wholeNaira > intdiv(PHP_INT_MAX, 100)
            ) {
                $error = 'The amount entered is too large.';
            } else {

                // Convert naira to kobo.
                $amountKobo = ((int) $wholeNaira * 100)
                    + (int) $fractionalNaira;

                if ($amountKobo <= 0) {
                    $error = 'Amount must be greater than zero.';
                }
            }
        }
    }

    // STEP 3: Save the pending deposit if validation succeeds.
    if ($error === '') {

        // Generate a unique transaction reference.
        $reference = 'CBANK-' . bin2hex(random_bytes(12));

        $type = 'deposit';
        $status = 'pending';
        $narration = 'Account funding';

        // Get the destination account ID.
        $destinationAccountId = (int) $account['id'];

        // Prepare the SQL query.
        $stmt = $conn->prepare(
            "INSERT INTO transactions
            (reference, type, amount, source_account_id,
             destination_account_id, status, narration)
            VALUES (?, ?, ?, NULL, ?, ?, ?)"
        );

        $stmt->bind_param(
            "ssiiss",
            $reference,
            $type,
            $amountKobo,
            $destinationAccountId,
            $status,
            $narration
        );

        $stmt->execute();
        $stmt->close();

        // Invalidate the customer's transaction caches after saving the pending deposit.
        invalidateAccountTransactionCaches($destinationAccountId);




        
// Load our Paystack secret key.
$secretKey = $paystackConfig['secret_key'];

// Prepare the information Paystack needs.
$paymentData = [
    'email' => $user['email'],
    'amount' => $amountKobo,
    'currency' => 'NGN',
    'reference' => $reference,
    'callback_url' => 'http://localhost/oct-2026/bank-app/customer/verify-payment.php'
];

// Convert the PHP array into JSON.
$jsonData = json_encode($paymentData);

// Create a cURL session.
$ch = curl_init('https://api.paystack.co/transaction/initialize');

// Configure the request.
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $jsonData,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $secretKey,
        'Content-Type: application/json'
    ],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT => 30
]);

// Send the request and receive Paystack's response.
$response = curl_exec($ch);

// Check for cURL errors.
if ($response === false) {

    error_log('Paystack cURL error: ' . curl_error($ch));

    $error = 'Unable to connect to Paystack. Please try again.';

} else {

    // Get the HTTP response status.
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    // Convert Paystack's JSON response into a PHP array.
    $result = json_decode($response, true);

    if (
        $httpCode === 200 &&
        isset($result['status']) &&
        $result['status'] === true &&
        !empty($result['data']['authorization_url'])
    ) {

        // Redirect the customer to Paystack checkout.
        $authorizationUrl = $result['data']['authorization_url'];

        curl_close($ch);

        header('Location: ' . $authorizationUrl);
        exit;

    } else {

        $error = 'Paystack could not initialize your payment. Please try again.';
    }
}

// Close the cURL session.
curl_close($ch);

    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fund Account | Classroom Bank</title>
    <?php
    $assetPrefix = '../';
    require_once __DIR__ . '/../components/layout_head.php';
    ?>
</head>

<body>
    <?php
    $pageTitle = 'Fund Account';
    $pageSubtitle = 'Add money to your Classroom Bank balance using Paystack';
    $activePage = 'fund.php';
    require_once __DIR__ . '/../components/customer_nav.php';

    $currentBalanceKobo = (int) $account['balance'];
    $currentBalanceNaira = number_format(intdiv($currentBalanceKobo, 100)) . '.' . str_pad((string) ($currentBalanceKobo % 100), 2, '0', STR_PAD_LEFT);
    ?>

    <div class="row g-4">
        <div class="col-lg-7">
            <section class="cb-card">
                <div class="cb-card-header">
                    <div>
                        <h2 class="cb-card-title">Deposit Details</h2>
                        <p class="cb-card-subtitle">Enter the amount you want to deposit into your account.</p>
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
                        <div><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                <?php endif; ?>

                <form action="" method="POST" class="d-flex flex-column gap-4">
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                    >

                    <div>
                        <label for="amount" class="cb-form-label">Amount (₦)</label>
                        <div class="cb-input-group">
                            <span class="cb-input-prefix" aria-hidden="true">₦</span>
                            <input
                                type="number"
                                id="amount"
                                name="amount"
                                class="cb-form-control cb-tabular"
                                min="0.01"
                                step="0.01"
                                placeholder="e.g. 5000.00"
                                required
                            >
                        </div>
                        <div class="cb-form-hint">
                            Enter an amount greater than zero with up to two decimal places (NGN).
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <button type="submit" class="cb-btn cb-btn-accent cb-btn-lg">
                            <span>Continue to Payment</span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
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
                    <div class="cb-balance-label">Destination Account</div>
                    <p class="cb-balance-amount" style="font-size: 1.75rem;">₦<?= $currentBalanceNaira ?></p>
                    <div class="cb-account-pill">
                        <span>Account Number:</span>
                        <strong><?= htmlspecialchars($account['account_number'], ENT_QUOTES, 'UTF-8') ?></strong>
                    </div>
                </section>

                <section class="cb-card">
                    <h2 class="cb-card-title mb-3">How Account Funding Works</h2>
                    <ol class="cb-steps">
                        <li>
                            <span class="cb-step-num">1</span>
                            <span>Enter your desired deposit amount in Naira and click <strong>Continue to Payment</strong>.</span>
                        </li>
                        <li>
                            <span class="cb-step-num">2</span>
                            <span>You will be redirected to Paystack's secure checkout page to authorize the payment.</span>
                        </li>
                        <li>
                            <span class="cb-step-num">3</span>
                            <span>After checkout, Classroom Bank verifies your payment with Paystack before crediting your account.</span>
                        </li>
                    </ol>

                    <div class="mt-4 pt-3" style="border-top: 1px solid var(--cb-border); font-size: 0.84rem; color: var(--cb-text-muted);">
                        Interrupted during checkout?
                        <a href="pending-deposits.php" class="fw-semibold" style="color: var(--cb-primary);">View Pending Deposits</a>
                        to recheck a payment status.
                    </div>
                </section>
            </div>
        </div>
    </div>

    <?php require_once __DIR__ . '/../components/layout_footer.php'; ?>
</body>

</html>
