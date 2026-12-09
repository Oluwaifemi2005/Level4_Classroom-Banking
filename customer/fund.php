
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
</head>

<body>

    <?php require_once __DIR__ . '/../components/customer_nav.php'; ?>

    <h1>Fund Your Account</h1>

    <p>
        Account Number:
        <?= htmlspecialchars($account['account_number'], ENT_QUOTES, 'UTF-8') ?>
    </p>

    <p>Enter the amount you want to deposit.</p>

    <?php if ($error !== ''): ?>
        <p><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <?php if ($success !== ''): ?>
        <p>
            <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
        </p>
    <?php endif; ?>

    <form action="" method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
        >

        <div>
            <label for="amount">Amount (₦)</label>

            <input
                type="number"
                id="amount"
                name="amount"
                min="0.01"
                step="0.01"
                placeholder="Enter amount"
                required
            >
        </div>

        <button type="submit">Continue to Payment</button>

    </form>

</body>

</html>
