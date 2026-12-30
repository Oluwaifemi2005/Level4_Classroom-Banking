<?php

require_once __DIR__ . '/../includes/auth.php';

$user = requireAuth('customer');

// Page information.
$pageTitle = 'Savings Vaults';
$pageSubtitle = 'Create and manage your savings goals';
$activePage = 'savings.php';

// Messages.
$errorMessage = '';
$successMessage = '';

// Retrieve and clear a previous success message.
if (isset($_SESSION['savings_success'])) {
    $successMessage = $_SESSION['savings_success'];
    unset($_SESSION['savings_success']);
}

// Goal creation form values.
$goalName = '';
$targetAmount = '';
$unlockDate = '';

$action = $_POST['action'] ?? '';


// =====================================================
// CREATE SAVINGS GOAL
// =====================================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    $action === 'create_goal'
) {
    $goalName = trim($_POST['goal_name'] ?? '');
    $targetAmount = trim($_POST['target_amount'] ?? '');
    $unlockDate = trim($_POST['unlock_date'] ?? '');

    try {

        // 1. Verify CSRF token.
        $submittedToken = $_POST['csrf_token'] ?? '';
        $sessionToken = $_SESSION['csrf_token'] ?? '';

        if (
            !is_string($submittedToken) ||
            !is_string($sessionToken) ||
            $sessionToken === '' ||
            !hash_equals($sessionToken, $submittedToken)
        ) {
            throw new RuntimeException(
                'Invalid request. Please refresh the page and try again.'
            );
        }

        // 2. Validate goal name.
        if ($goalName === '') {
            throw new RuntimeException('Please enter a savings goal name.');
        }

        if (strlen($goalName) > 100) {
            throw new RuntimeException(
                'Goal name cannot exceed 100 characters.'
            );
        }

        // 3. Validate target amount.
        if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $targetAmount)) {
            throw new RuntimeException(
                'Please enter a valid target amount.'
            );
        }

        [$wholeNaira, $decimalNaira] = array_pad(
            explode('.', $targetAmount, 2),
            2,
            ''
        );

        $decimalNaira = str_pad($decimalNaira, 2, '0');

        if (
            strlen($wholeNaira) > 15 ||
            (int) $wholeNaira > intdiv(PHP_INT_MAX, 100)
        ) {
            throw new RuntimeException('Target amount is too large.');
        }

        $targetAmountKobo =
            ((int) $wholeNaira * 100) + (int) $decimalNaira;

        if ($targetAmountKobo <= 0) {
            throw new RuntimeException(
                'Target amount must be greater than zero.'
            );
        }

        // 4. Validate unlock date using Lagos time.
        $lagosTimezone = new DateTimeZone('Africa/Lagos');

        $unlockDateObject = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $unlockDate,
            $lagosTimezone
        );

        $dateErrors = DateTimeImmutable::getLastErrors();

        if (
            !$unlockDateObject ||
            (
                $dateErrors !== false &&
                (
                    $dateErrors['warning_count'] > 0 ||
                    $dateErrors['error_count'] > 0
                )
            ) ||
            $unlockDateObject->format('Y-m-d') !== $unlockDate
        ) {
            throw new RuntimeException(
                'Please select a valid unlock date.'
            );
        }

        $today = new DateTimeImmutable('today', $lagosTimezone);

        if ($unlockDateObject <= $today) {
            throw new RuntimeException(
                'Unlock date must be a future date.'
            );
        }

        // 5. Create the savings goal.
        $userId = (int) $user['id'];

        $stmt = $conn->prepare(
            "INSERT INTO savings_goals
                (user_id, goal_name, target_amount, current_amount, unlock_date)
             VALUES (?, ?, ?, 0, ?)"
        );

        $stmt->bind_param(
            'isis',
            $userId,
            $goalName,
            $targetAmountKobo,
            $unlockDate
        );

        $stmt->execute();
        $stmt->close();

        // 6. Redirect after successful creation.
        $_SESSION['savings_success'] =
            'Your savings goal was created successfully!';

        header('Location: savings.php');
        exit;

    } catch (RuntimeException $e) {

        $errorMessage = $e->getMessage();

    } catch (Throwable $e) {

        error_log('Savings goal creation error: ' . $e->getMessage());

        $errorMessage =
            'Something went wrong while creating your savings goal. Please try again.';
    }
}


// =====================================================
// HANDLE SAVINGS CONTRIBUTIONS
// =====================================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    $action === 'contribute'
) {
    try {

        // 1. Verify CSRF token.
        $submittedToken = $_POST['csrf_token'] ?? '';
        $sessionToken = $_SESSION['csrf_token'] ?? '';

        if (
            !is_string($submittedToken) ||
            !is_string($sessionToken) ||
            $sessionToken === '' ||
            !hash_equals($sessionToken, $submittedToken)
        ) {
            throw new RuntimeException(
                'Invalid request. Please refresh the page and try again.'
            );
        }

        // 2. Validate idempotency key.
        $idempotencyKey = $_POST['idempotency_key'] ?? '';

        if (
            !is_string($idempotencyKey) ||
            !preg_match('/\A[a-f0-9]{64}\z/', $idempotencyKey)
        ) {
            throw new RuntimeException(
                'Invalid contribution request. Please refresh the page and try again.'
            );
        }

        // 3. Validate savings goal ID.
        $goalIdInput = $_POST['goal_id'] ?? '';

        if (
            !is_string($goalIdInput) ||
            !ctype_digit($goalIdInput) ||
            (int) $goalIdInput <= 0
        ) {
            throw new RuntimeException('Invalid savings goal.');
        }

        $goalId = (int) $goalIdInput;

        // 4. Validate contribution amount.
        $contributionAmount = $_POST['contribution_amount'] ?? '';

        if (
            !is_string($contributionAmount) ||
            !preg_match('/^\d+(?:\.\d{1,2})?$/D', $contributionAmount)
        ) {
            throw new RuntimeException(
                'Please enter a valid contribution amount.'
            );
        }

        [$wholeNaira, $decimalNaira] = array_pad(
            explode('.', $contributionAmount, 2),
            2,
            ''
        );

        $decimalNaira = str_pad($decimalNaira, 2, '0');

        if (
            strlen($wholeNaira) > 15 ||
            (int) $wholeNaira > intdiv(PHP_INT_MAX - 99, 100)
        ) {
            throw new RuntimeException(
                'Contribution amount is too large.'
            );
        }

        $contributionAmountKobo =
            ((int) $wholeNaira * 100) + (int) $decimalNaira;

        if ($contributionAmountKobo <= 0) {
            throw new RuntimeException(
                'Contribution amount must be greater than zero.'
            );
        }

        // 5. Validate transaction PIN.
        $transactionPin = $_POST['transaction_pin'] ?? '';

        if (
            !is_string($transactionPin) ||
            !preg_match('/\A[0-9]{4}\z/', $transactionPin)
        ) {
            throw new RuntimeException(
                'Please enter your valid 4-digit transaction PIN.'
            );
        }

        // 6. Begin database transaction.
        $conn->begin_transaction();

        try {

            $userId = (int) $user['id'];

            // Lock the customer's user record.
            $stmt = $conn->prepare(
                "SELECT id
                 FROM users
                 WHERE id = ?
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->bind_param('i', $userId);
            $stmt->execute();

            $lockedUser = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$lockedUser) {
                throw new RuntimeException(
                    'Your account could not be verified.'
                );
            }

            // 7. Check whether this exact request was already processed.
            $stmt = $conn->prepare(
                "SELECT
                    st.id,
                    st.savings_goal_id,
                    st.amount,
                    st.type
                 FROM savings_transactions AS st
                 INNER JOIN savings_goals AS sg
                    ON sg.id = st.savings_goal_id
                 WHERE st.idempotency_key = ?
                 AND sg.user_id = ?
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->bind_param(
                'si',
                $idempotencyKey,
                $userId
            );

            $stmt->execute();

            $existingTransaction = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if ($existingTransaction) {

                // The key must represent the same original operation.
                $sameRequest =
                    (int) $existingTransaction['savings_goal_id'] === $goalId &&
                    (int) $existingTransaction['amount'] === $contributionAmountKobo &&
                    $existingTransaction['type'] === 'contribution';

                if (!$sameRequest) {
                    throw new RuntimeException(
                        'This request key has already been used for another operation.'
                    );
                }

                // This contribution was already completed.
                $conn->commit();

                $_SESSION['savings_success'] =
                    'Your savings contribution was already processed successfully.';

                header('Location: savings.php');
                exit;
            }

            // 8. Check Redis PIN attempt limit.
            $clientIp = getClientIpAddress();

            $pinLimit = checkPinRateLimit($userId, $clientIp);

            if (!$pinLimit['allowed']) {
                throw new RuntimeException(
                    formatPinCooldownMessage($pinLimit['retry_after'])
                );
            }

            // 9. Verify transaction PIN.
            if (!verifyTransactionPin($conn, $userId, $transactionPin)) {

                recordFailedPinAttempt($userId, $clientIp);

                throw new RuntimeException(
                    'Incorrect transaction PIN.'
                );
            }

            // 10. Lock the customer's main account.
            $stmt = $conn->prepare(
                "SELECT id, balance
                 FROM accounts
                 WHERE user_id = ?
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->bind_param('i', $userId);
            $stmt->execute();

            $account = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$account) {
                throw new RuntimeException(
                    'Your bank account could not be found.'
                );
            }

            $accountId = (int) $account['id'];

            // 11. Lock the savings goal and verify ownership.
            $stmt = $conn->prepare(
                "SELECT id, current_amount, unlock_date, status
                 FROM savings_goals
                 WHERE id = ?
                 AND user_id = ?
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->bind_param('ii', $goalId, $userId);
            $stmt->execute();

            $goal = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$goal) {
                throw new RuntimeException('Savings goal not found.');
            }

            // 12. Confirm goal is active.
            if ($goal['status'] !== 'active') {
                throw new RuntimeException(
                    'This savings goal is no longer active.'
                );
            }

            // 13. Check unlock date using Lagos time.
            $today = new DateTimeImmutable(
                'today',
                new DateTimeZone('Africa/Lagos')
            );

            if ($goal['unlock_date'] <= $today->format('Y-m-d')) {
                throw new RuntimeException(
                    'This savings vault has reached its unlock date. Contributions are no longer allowed.'
                );
            }

            // 14. Check main account balance.
            $accountBalance = (int) $account['balance'];

            if ($contributionAmountKobo > $accountBalance) {
                throw new RuntimeException(
                    'Insufficient funds in your main account.'
                );
            }

            // 15. Prevent savings balance integer overflow.
            $currentSavings = (int) $goal['current_amount'];

            if (
                $currentSavings >
                PHP_INT_MAX - $contributionAmountKobo
            ) {
                throw new RuntimeException(
                    'This contribution would exceed the supported savings balance.'
                );
            }

            // 16. Debit the main account.
            $stmt = $conn->prepare(
                "UPDATE accounts
                 SET balance = balance - ?
                 WHERE id = ?
                 AND balance >= ?"
            );

            $stmt->bind_param(
                'iii',
                $contributionAmountKobo,
                $accountId,
                $contributionAmountKobo
            );

            $stmt->execute();

            if ($stmt->affected_rows !== 1) {
                $stmt->close();

                throw new RuntimeException(
                    'Unable to debit your main account. Please try again.'
                );
            }

            $stmt->close();

            // 17. Increase savings vault balance.
            $stmt = $conn->prepare(
                "UPDATE savings_goals
                 SET current_amount = current_amount + ?
                 WHERE id = ?
                 AND user_id = ?
                 AND status = 'active'"
            );

            $stmt->bind_param(
                'iii',
                $contributionAmountKobo,
                $goalId,
                $userId
            );

            $stmt->execute();

            if ($stmt->affected_rows !== 1) {
                $stmt->close();

                throw new RuntimeException(
                    'Unable to update your savings vault. Please try again.'
                );
            }

            $stmt->close();

            // 18. Generate contribution reference.
            $reference = 'SAVE-CON-' . bin2hex(random_bytes(12));

            $transactionType = 'contribution';

            // 19. Record contribution and idempotency key.
            $stmt = $conn->prepare(
                "INSERT INTO savings_transactions
                    (
                        reference,
                        savings_goal_id,
                        account_id,
                        type,
                        amount,
                        idempotency_key
                    )
                 VALUES (?, ?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                'siisis',
                $reference,
                $goalId,
                $accountId,
                $transactionType,
                $contributionAmountKobo,
                $idempotencyKey
            );

            $stmt->execute();
            $stmt->close();

            // 20. Commit all database changes.
            $conn->commit();

        } catch (Throwable $e) {

            // Undo all database changes if anything fails.
            $conn->rollback();

            throw $e;
        }

        // 21. Clear failed PIN counter after successful contribution.
        try {
            clearPinRateLimit($userId);
        } catch (Throwable $e) {
            error_log(
                'Savings PIN counter cleanup error: ' . $e->getMessage()
            );
        }

        // 22. Invalidate cached account transaction data.
        try {
            invalidateAccountTransactionCaches($accountId);
        } catch (Throwable $e) {
            error_log(
                'Savings cache invalidation error: ' . $e->getMessage()
            );
        }

        // 23. Redirect after successful contribution.
        $_SESSION['savings_success'] =
            'Your savings contribution was successful!';

        header('Location: savings.php');
        exit;

    } catch (RuntimeException $e) {

        $errorMessage = $e->getMessage();

    } catch (Throwable $e) {

        error_log(
            'Savings contribution error: ' . $e->getMessage()
        );

        $errorMessage =
            'Something went wrong. Please try your contribution again.';
    }
}



// =====================================================
// HANDLE SAVINGS WITHDRAWALS
// =====================================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    $action === 'withdraw'
) {
    try {

        // 1. Verify CSRF token.
        $submittedToken = $_POST['csrf_token'] ?? '';
        $sessionToken = $_SESSION['csrf_token'] ?? '';

        if (
            !is_string($submittedToken) ||
            !is_string($sessionToken) ||
            $sessionToken === '' ||
            !hash_equals($sessionToken, $submittedToken)
        ) {
            throw new RuntimeException(
                'Invalid request. Please refresh the page and try again.'
            );
        }

        // 2. Validate idempotency key.
        $idempotencyKey = $_POST['idempotency_key'] ?? '';

        if (
            !is_string($idempotencyKey) ||
            !preg_match('/\A[a-f0-9]{64}\z/', $idempotencyKey)
        ) {
            throw new RuntimeException(
                'Invalid withdrawal request. Please refresh the page and try again.'
            );
        }

        // 3. Validate savings goal ID.
        $goalIdInput = $_POST['goal_id'] ?? '';

        if (
            !is_string($goalIdInput) ||
            !ctype_digit($goalIdInput) ||
            (int) $goalIdInput <= 0
        ) {
            throw new RuntimeException('Invalid savings goal.');
        }

        $goalId = (int) $goalIdInput;

        // 4. Validate transaction PIN.
        $transactionPin = $_POST['transaction_pin'] ?? '';

        if (
            !is_string($transactionPin) ||
            !preg_match('/\A[0-9]{4}\z/', $transactionPin)
        ) {
            throw new RuntimeException(
                'Please enter your valid 4-digit transaction PIN.'
            );
        }

        // 5. Begin database transaction.
        $conn->begin_transaction();

        try {

            $userId = (int) $user['id'];

            // Lock the customer's user record.
            $stmt = $conn->prepare(
                "SELECT id
                 FROM users
                 WHERE id = ?
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->bind_param('i', $userId);
            $stmt->execute();

            $lockedUser = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$lockedUser) {
                throw new RuntimeException(
                    'Your account could not be verified.'
                );
            }

            // 6. Check whether this withdrawal was already processed.
            $stmt = $conn->prepare(
                "SELECT
                    st.id,
                    st.savings_goal_id,
                    st.type
                 FROM savings_transactions AS st
                 INNER JOIN savings_goals AS sg
                    ON sg.id = st.savings_goal_id
                 WHERE st.idempotency_key = ?
                 AND sg.user_id = ?
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->bind_param(
                'si',
                $idempotencyKey,
                $userId
            );

            $stmt->execute();

            $existingTransaction = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if ($existingTransaction) {

                $sameRequest =
                    (int) $existingTransaction['savings_goal_id'] === $goalId &&
                    $existingTransaction['type'] === 'withdrawal';

                if (!$sameRequest) {
                    throw new RuntimeException(
                        'This request key has already been used for another operation.'
                    );
                }

                // The original withdrawal has already succeeded.
                $conn->commit();

                $_SESSION['savings_success'] =
                    'Your savings withdrawal was already processed successfully.';

                header('Location: savings.php');
                exit;
            }

            // 7. Check Redis PIN attempt limit.
            $clientIp = getClientIpAddress();

            $pinLimit = checkPinRateLimit($userId, $clientIp);

            if (!$pinLimit['allowed']) {
                throw new RuntimeException(
                    formatPinCooldownMessage($pinLimit['retry_after'])
                );
            }

            // 8. Verify transaction PIN.
            if (!verifyTransactionPin($conn, $userId, $transactionPin)) {

                recordFailedPinAttempt($userId, $clientIp);

                throw new RuntimeException(
                    'Incorrect transaction PIN.'
                );
            }

            // 9. Lock the customer's main account.
            $stmt = $conn->prepare(
                "SELECT id, balance
                 FROM accounts
                 WHERE user_id = ?
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->bind_param('i', $userId);
            $stmt->execute();

            $account = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$account) {
                throw new RuntimeException(
                    'Your bank account could not be found.'
                );
            }

            $accountId = (int) $account['id'];

            // 10. Lock the savings goal and verify ownership.
            $stmt = $conn->prepare(
                "SELECT id, current_amount, unlock_date, status
                 FROM savings_goals
                 WHERE id = ?
                 AND user_id = ?
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->bind_param('ii', $goalId, $userId);
            $stmt->execute();

            $goal = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$goal) {
                throw new RuntimeException('Savings goal not found.');
            }

            // 11. Confirm the goal is still active.
            if ($goal['status'] !== 'active') {
                throw new RuntimeException(
                    'This savings vault has already been withdrawn or is no longer active.'
                );
            }

            // 12. Confirm the unlock date has arrived.
            $today = new DateTimeImmutable(
                'today',
                new DateTimeZone('Africa/Lagos')
            );

            if ($goal['unlock_date'] > $today->format('Y-m-d')) {
                throw new RuntimeException(
                    'Your savings vault is still locked. You can withdraw after the unlock date.'
                );
            }

            // 13. Get the full savings balance from the database.
            $withdrawalAmount = (int) $goal['current_amount'];

            if ($withdrawalAmount <= 0) {
                throw new RuntimeException(
                    'There is no money available to withdraw from this savings vault.'
                );
            }

            // 14. Prevent main account balance overflow.
            $accountBalance = (int) $account['balance'];

            if ($accountBalance > PHP_INT_MAX - $withdrawalAmount) {
                throw new RuntimeException(
                    'This withdrawal exceeds the supported account balance.'
                );
            }

            // 15. Credit the customer's main account.
            $stmt = $conn->prepare(
                "UPDATE accounts
                 SET balance = balance + ?
                 WHERE id = ?"
            );

            $stmt->bind_param(
                'ii',
                $withdrawalAmount,
                $accountId
            );

            $stmt->execute();

            if ($stmt->affected_rows !== 1) {
                $stmt->close();

                throw new RuntimeException(
                    'Unable to credit your main account. Please try again.'
                );
            }

            $stmt->close();

            // 16. Mark the savings goal as withdrawn.
            $stmt = $conn->prepare(
                "UPDATE savings_goals
                 SET current_amount = 0,
                     status = 'withdrawn',
                     withdrawn_at = NOW()
                 WHERE id = ?
                 AND user_id = ?
                 AND status = 'active'
                 AND current_amount = ?"
            );

            $stmt->bind_param(
                'iii',
                $goalId,
                $userId,
                $withdrawalAmount
            );

            $stmt->execute();

            if ($stmt->affected_rows !== 1) {
                $stmt->close();

                throw new RuntimeException(
                    'Unable to update your savings vault. Please try again.'
                );
            }

            $stmt->close();

            // 17. Generate withdrawal reference.
            $reference = 'SAVE-WDR-' . bin2hex(random_bytes(12));

            $transactionType = 'withdrawal';

            // 18. Record the withdrawal and idempotency key.
            $stmt = $conn->prepare(
                "INSERT INTO savings_transactions
                    (
                        reference,
                        savings_goal_id,
                        account_id,
                        type,
                        amount,
                        idempotency_key
                    )
                 VALUES (?, ?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                'siisis',
                $reference,
                $goalId,
                $accountId,
                $transactionType,
                $withdrawalAmount,
                $idempotencyKey
            );

            $stmt->execute();
            $stmt->close();

            // 19. Commit all changes together.
            $conn->commit();

        } catch (Throwable $e) {

            $conn->rollback();

            throw $e;
        }

        // 20. Clear failed PIN counter after successful withdrawal.
        try {
            clearPinRateLimit($userId);
        } catch (Throwable $e) {
            error_log(
                'Savings withdrawal PIN counter cleanup error: ' .
                $e->getMessage()
            );
        }

        // 21. Invalidate cached account transaction data.
        try {
            invalidateAccountTransactionCaches($accountId);
        } catch (Throwable $e) {
            error_log(
                'Savings withdrawal cache invalidation error: ' .
                $e->getMessage()
            );
        }

        // 22. Redirect after successful withdrawal.
        $_SESSION['savings_success'] =
            'Your savings withdrawal was successful! The full amount has been returned to your main account.';

        header('Location: savings.php');
        exit;

    } catch (RuntimeException $e) {

        $errorMessage = $e->getMessage();

    } catch (Throwable $e) {

        error_log(
            'Savings withdrawal error: ' . $e->getMessage()
        );

        $errorMessage =
            'Something went wrong. Please try your withdrawal again.';
    }
}


// =====================================================
// RETRIEVE CUSTOMER SAVINGS GOALS
// =====================================================

$stmt = $conn->prepare(
    "SELECT
        id,
        goal_name,
        target_amount,
        current_amount,
        unlock_date,
        status,
        created_at
     FROM savings_goals
     WHERE user_id = ?
     ORDER BY created_at DESC"
);

$userId = (int) $user['id'];

$stmt->bind_param('i', $userId);
$stmt->execute();

$savingsGoals = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();



// =====================================================
// RETRIEVE CUSTOMER SAVINGS HISTORY
// =====================================================

$stmt = $conn->prepare(
    "SELECT
        st.reference,
        st.type,
        st.amount,
        st.created_at,
        sg.goal_name
     FROM savings_transactions AS st
     INNER JOIN savings_goals AS sg
        ON sg.id = st.savings_goal_id
     WHERE sg.user_id = ?
     ORDER BY st.created_at DESC, st.id DESC
     LIMIT 50"
);

$stmt->bind_param('i', $userId);
$stmt->execute();

$savingsHistory = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();


// Generate a unique key for each active savings goal form.
$contributionKeys = [];

foreach ($savingsGoals as $goal) {
    if ($goal['status'] === 'active') {
        $contributionKeys[$goal['id']] = bin2hex(random_bytes(32));
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Savings Vaults | Classroom Bank</title>

    <?php
    $assetPrefix = '../';
    require_once __DIR__ . '/../components/layout_head.php';
    ?>
</head>

<body>

    <?php
    require_once __DIR__ . '/../components/customer_nav.php';
    ?>

    <div class="row g-4">

        <div class="col-lg-12">

            <section class="cb-card">

                <div class="cb-card-header">
                    <div>
                        <h2 class="cb-card-title">My Savings Vaults</h2>

                        <p class="cb-card-subtitle">
                            Create savings goals and work towards your financial targets.
                        </p>
                    </div>
                </div>

                <div class="row g-4">

                    <div class="col-lg-7">

                        <section class="cb-card">

                            <div class="cb-card-header">
                                <div>
                                    <h2 class="cb-card-title">
                                        Create a Savings Goal
                                    </h2>

                                    <p class="cb-card-subtitle">
                                        Set a target and choose when you want your savings to unlock.
                                    </p>
                                </div>
                            </div>

                            <?php if ($errorMessage !== ''): ?>
                                <div class="cb-alert cb-alert-danger" role="alert">
                                    <?= htmlspecialchars(
                                        $errorMessage,
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($successMessage !== ''): ?>
                                <div class="cb-alert cb-alert-success" role="status">
                                    <?= htmlspecialchars(
                                        $successMessage,
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </div>
                            <?php endif; ?>

                            <form
                                action=""
                                method="POST"
                                class="d-flex flex-column gap-4"
                            >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="create_goal"
                                >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= htmlspecialchars(
                                        $_SESSION['csrf_token'] ?? '',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>"
                                >

                                <div>
                                    <label for="goal_name" class="cb-form-label">
                                        Savings Goal Name
                                    </label>

                                    <input
                                        type="text"
                                        id="goal_name"
                                        name="goal_name"
                                        class="cb-form-control"
                                        placeholder="e.g. New Laptop"
                                        maxlength="100"
                                        value="<?= htmlspecialchars(
                                            $goalName,
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>"
                                        required
                                    >
                                </div>

                                <div>
                                    <label for="target_amount" class="cb-form-label">
                                        Target Amount (₦)
                                    </label>

                                    <div class="cb-input-group">
                                        <span class="cb-input-prefix" aria-hidden="true">
                                            ₦
                                        </span>

                                        <input
                                            type="number"
                                            id="target_amount"
                                            name="target_amount"
                                            class="cb-form-control cb-tabular"
                                            min="0.01"
                                            step="0.01"
                                            placeholder="e.g. 500000.00"
                                            value="<?= htmlspecialchars(
                                                $targetAmount,
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>"
                                            required
                                        >
                                    </div>

                                    <div class="cb-form-hint">
                                        Enter your savings target in Naira.
                                    </div>
                                </div>

                                <div>
                                    <label for="unlock_date" class="cb-form-label">
                                        Unlock Date
                                    </label>

                                    <input
                                        type="date"
                                        id="unlock_date"
                                        name="unlock_date"
                                        class="cb-form-control"
                                        min="<?= htmlspecialchars(
                                            (new DateTimeImmutable(
                                                'tomorrow',
                                                new DateTimeZone('Africa/Lagos')
                                            ))->format('Y-m-d'),
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>"
                                        value="<?= htmlspecialchars(
                                            $unlockDate,
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>"
                                        required
                                    >

                                    <div class="cb-form-hint">
                                        Your savings will remain locked until this date.
                                    </div>
                                </div>

                                <button
                                    type="submit"
                                    class="cb-btn cb-btn-accent cb-btn-lg"
                                >
                                    Create Savings Goal
                                </button>

                            </form>

                        </section>

                    </div>

                    <div class="col-lg-5">

                        <section class="cb-card">

                            <h2 class="cb-card-title mb-3">
                                How Savings Vaults Work
                            </h2>

                            <ol class="cb-steps">

                                <li>
                                    <span class="cb-step-num">1</span>
                                    <span>
                                        Create a goal and choose your target amount.
                                    </span>
                                </li>

                                <li>
                                    <span class="cb-step-num">2</span>
                                    <span>Choose your unlock date.</span>
                                </li>

                                <li>
                                    <span class="cb-step-num">3</span>
                                    <span>
                                        Move money from your main account into your savings vault.
                                    </span>
                                </li>

                                <li>
                                    <span class="cb-step-num">4</span>
                                    <span>
                                        Withdraw your full savings after the unlock date.
                                    </span>
                                </li>

                            </ol>

                            <div class="cb-form-hint mt-4">
                                Reaching your target early does not unlock your savings.
                                Your chosen unlock date determines when withdrawals become available.
                            </div>

                        </section>

                    </div>

                </div>

            </section>

        </div>

    </div>


    <!-- ============================================= -->
    <!-- CUSTOMER SAVINGS GOALS                       -->
    <!-- ============================================= -->

    <section class="cb-card mt-4">

        <div class="cb-card-header">
            <div>
                <h2 class="cb-card-title">Your Savings Goals</h2>

                <p class="cb-card-subtitle">
                    Track your savings progress and unlock dates.
                </p>
            </div>
        </div>

        <?php if (empty($savingsGoals)): ?>

            <p class="text-muted mb-0">
                You haven't created any savings goals yet.
            </p>

        <?php else: ?>

            <div class="row g-4">

                <?php foreach ($savingsGoals as $goal): ?>

                    <?php

                    $targetNaira = number_format(
                        $goal['target_amount'] / 100,
                        2
                    );

                    $currentNaira = number_format(
                        $goal['current_amount'] / 100,
                        2
                    );

                    $progress = $goal['target_amount'] > 0
                        ? min(
                            100,
                            ($goal['current_amount'] / $goal['target_amount']) * 100
                        )
                        : 0;

                    $isUnlocked = $goal['unlock_date'] <=
                        (new DateTimeImmutable(
                            'today',
                            new DateTimeZone('Africa/Lagos')
                        ))->format('Y-m-d');

                    ?>

                    <div class="col-md-6">

                        <div class="cb-card h-100">

                            <h3 class="cb-card-title">
                                <?= htmlspecialchars(
                                    $goal['goal_name'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </h3>

                            <div class="mt-3 mb-2">

                                <div class="d-flex justify-content-between">
                                    <span class="text-muted">Saved</span>

                                    <strong>₦<?= $currentNaira ?></strong>
                                </div>

                                <div class="d-flex justify-content-between mt-2">
                                    <span class="text-muted">Target</span>

                                    <strong>₦<?= $targetNaira ?></strong>
                                </div>

                            </div>

                            <div class="progress mt-3" style="height: 8px;">

                                <div
                                    class="progress-bar"
                                    role="progressbar"
                                    style="width: <?= $progress ?>%;"
                                    aria-valuenow="<?= round($progress, 2) ?>"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                ></div>

                            </div>

                            <p class="cb-form-hint mt-2">
                                <?= number_format($progress, 1) ?>% completed
                            </p>

                            <div class="mt-3">

                                <span class="text-muted">Unlock date:</span>

                                <strong>
                                    <?= htmlspecialchars(
                                        date(
                                            'd M Y',
                                            strtotime($goal['unlock_date'])
                                        ),
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </strong>

                            </div>

                            <div class="mt-3">

                                <?php if ($goal['status'] === 'withdrawn'): ?>

                                    <span class="badge bg-secondary">
                                        Withdrawn
                                    </span>

                                <?php elseif ($isUnlocked): ?>

                                    <span class="badge bg-success">
                                        Unlocked
                                    </span>

                                <?php else: ?>

                                    <span class="badge bg-warning text-dark">
                                        Locked
                                    </span>

                                <?php endif; ?>

                            </div>


                            <!-- CONTRIBUTION FORM -->

                            <?php if (
                                $goal['status'] === 'active' &&
                                !$isUnlocked
                            ): ?>

                                <hr class="my-4">

                                <h4 class="cb-card-title mb-3">
                                    Add to Savings
                                </h4>

                                <form
                                    action=""
                                    method="POST"
                                    class="d-flex flex-column gap-3"
                                >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="contribute"
                                    >

                                    <input
                                        type="hidden"
                                        name="goal_id"
                                        value="<?= (int) $goal['id'] ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= htmlspecialchars(
                                            $_SESSION['csrf_token'] ?? '',
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="idempotency_key"
                                        value="<?= htmlspecialchars(
                                            $contributionKeys[$goal['id']],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>"
                                    >

                                    <div>

                                        <label
                                            for="contribution_amount_<?= (int) $goal['id'] ?>"
                                            class="cb-form-label"
                                        >
                                            Contribution Amount (₦)
                                        </label>

                                        <input
                                            type="number"
                                            id="contribution_amount_<?= (int) $goal['id'] ?>"
                                            name="contribution_amount"
                                            class="cb-form-control"
                                            min="0.01"
                                            step="0.01"
                                            placeholder="Enter amount"
                                            required
                                        >

                                    </div>

                                    <div>

                                        <label
                                            for="transaction_pin_<?= (int) $goal['id'] ?>"
                                            class="cb-form-label"
                                        >
                                            Transaction PIN
                                        </label>

                                        <input
                                            type="password"
                                            id="transaction_pin_<?= (int) $goal['id'] ?>"
                                            name="transaction_pin"
                                            class="cb-form-control"
                                            inputmode="numeric"
                                            pattern="[0-9]{4}"
                                            maxlength="4"
                                            placeholder="Enter your 4-digit PIN"
                                            autocomplete="off"
                                            required
                                        >

                                    </div>

                                    <button
                                        type="submit"
                                        class="cb-btn cb-btn-accent"
                                    >
                                        Contribute to Savings
                                    </button>

                                </form>

                            <?php endif; ?>




                            <!-- WITHDRAWAL FORM -->

                            <?php if (
                                $goal['status'] === 'active' &&
                                $isUnlocked &&
                                (int) $goal['current_amount'] > 0
                            ): ?>

                                <hr class="my-4">

                                <h4 class="cb-card-title mb-3">
                                    Withdraw Savings
                                </h4>

                                <p class="cb-form-hint">
                                    Your vault is unlocked! You can now withdraw your entire savings balance.
                                </p>

                                <p class="mb-3">
                                    <strong>Amount to receive:</strong>

                                    <strong>
                                        ₦<?= $currentNaira ?>
                                    </strong>
                                </p>

                                <form
                                    action=""
                                    method="POST"
                                    class="d-flex flex-column gap-3"
                                    onsubmit="return confirm('Are you sure you want to withdraw your entire savings balance? This action cannot be undone.');"
                                >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="withdraw"
                                    >

                                    <input
                                        type="hidden"
                                        name="goal_id"
                                        value="<?= (int) $goal['id'] ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= htmlspecialchars(
                                            $_SESSION['csrf_token'] ?? '',
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="idempotency_key"
                                        value="<?= bin2hex(random_bytes(32)) ?>"
                                    >

                                    <div>

                                        <label
                                            for="withdraw_pin_<?= (int) $goal['id'] ?>"
                                            class="cb-form-label"
                                        >
                                            Transaction PIN
                                        </label>

                                        <input
                                            type="password"
                                            id="withdraw_pin_<?= (int) $goal['id'] ?>"
                                            name="transaction_pin"
                                            class="cb-form-control"
                                            inputmode="numeric"
                                            pattern="[0-9]{4}"
                                            maxlength="4"
                                            placeholder="Enter your 4-digit PIN"
                                            autocomplete="off"
                                            required
                                        >

                                    </div>

                                    <button
                                        type="submit"
                                        class="cb-btn cb-btn-accent"
                                    >
                                        Withdraw Full Savings
                                    </button>

                                </form>

                            <?php endif; ?>



                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>




    <!-- ============================================= -->
    <!-- SAVINGS TRANSACTION HISTORY                  -->
    <!-- ============================================= -->

    <section class="cb-card mt-4">

        <div class="cb-card-header">
            <div>
                <h2 class="cb-card-title">Savings History</h2>

                <p class="cb-card-subtitle">
                    View your recent savings contributions and withdrawals.
                </p>
            </div>
        </div>

        <?php if (empty($savingsHistory)): ?>

            <p class="text-muted mb-0">
                You don't have any savings transactions yet.
            </p>

        <?php else: ?>

            <div class="table-responsive">

                <table class="table align-middle">

                    <thead>
                        <tr>
                            <th>Reference</th>
                            <th>Savings Goal</th>
                            <th>Type</th>
                            <th>Amount</th>
                            <th>Date</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($savingsHistory as $transaction): ?>

                            <tr>

                                <td>
                                    <span class="cb-tabular">
                                        <?= htmlspecialchars(
                                            $transaction['reference'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= htmlspecialchars(
                                        $transaction['goal_name'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </td>

                                <td>

                                    <?php if ($transaction['type'] === 'contribution'): ?>

                                        <span class="badge bg-primary">
                                            Contribution
                                        </span>

                                    <?php else: ?>

                                        <span class="badge bg-success">
                                            Withdrawal
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>
                                    <strong class="cb-tabular">
                                        ₦<?= number_format(
                                            $transaction['amount'] / 100,
                                            2
                                        ) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= htmlspecialchars(
                                        date(
                                            'd M Y, h:i A',
                                            strtotime($transaction['created_at'])
                                        ),
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <p class="cb-form-hint mt-2 mb-0">
                Showing your 50 most recent savings transactions.
            </p>

        <?php endif; ?>

    </section>


    <?php require_once __DIR__ . '/../components/layout_footer.php'; ?>

</body>
</html>