
<?php

require_once __DIR__ . '/../includes/auth.php';

// Only administrators can access this page.
$admin = requireAuth('admin');

// Get the customer ID from the URL.
$customerId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$customerId || $customerId < 1) {
    http_response_code(400);
    exit('Invalid customer ID.');
}

// Retrieve the customer and their account information.
$stmt = $conn->prepare(
    "SELECT
        users.id,
        users.first_name,
        users.last_name,
        users.email,
        users.photo,
        users.created_at,
        accounts.account_number,
        accounts.balance
     FROM users
     LEFT JOIN accounts
        ON users.id = accounts.user_id
     WHERE users.id = ?
       AND users.role = 'customer'
     LIMIT 1"
);

$stmt->bind_param("i", $customerId);
$stmt->execute();

$result = $stmt->get_result();

$customer = $result->fetch_assoc();

$stmt->close();

// Ensure the customer exists.
if (!$customer) {
    http_response_code(404);
    exit('Customer not found.');
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Details | Classroom Bank</title>
    <?php
    $assetPrefix = '../';
    require_once __DIR__ . '/../components/layout_head.php';
    ?>
</head>
<body>
    <?php
    $pageTitle = 'Customer Details';
    $pageSubtitle = 'Inspect customer profile and account summary';
    $activePage = 'view-customer.php';
    require_once __DIR__ . '/../components/admin_nav.php';
    ?>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <a href="customers.php" class="cb-btn cb-btn-outline cb-btn-sm">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <line x1="19" x2="5" y1="12" y2="12"/>
                <polyline points="12 19 5 12 12 5"/>
            </svg>
            <span>Back to Customers</span>
        </a>

        <a href="edit-customer.php?id=<?= (int) $customer['id']; ?>" class="cb-btn cb-btn-primary cb-btn-sm">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/>
            </svg>
            <span>Edit Customer Information</span>
        </a>
    </div>

    <div class="row g-4">
        <div class="col-lg-5">
            <section class="cb-card text-center h-100 d-flex flex-column align-items-center justify-content-center">
                <?php if (!empty($customer['photo'])): ?>
                    <img
                        src="../uploads/<?= htmlspecialchars($customer['photo'], ENT_QUOTES, 'UTF-8'); ?>"
                        alt="Customer profile photo"
                        class="cb-avatar-xl mb-3"
                    >
                <?php else: ?>
                    <img
                        src="../assets/default-avatar.svg"
                        alt="Default profile photo"
                        class="cb-avatar-xl mb-3"
                    >
                <?php endif; ?>

                <h2 class="fw-bold mb-1" style="font-size: 1.35rem; letter-spacing: -0.02em;">
                    <?= htmlspecialchars(
                        $customer['first_name'] . ' ' . $customer['last_name'],
                        ENT_QUOTES,
                        'UTF-8'
                    ); ?>
                </h2>
                <p class="mb-3" style="color: var(--cb-text-muted); font-size: 0.9rem;">
                    <?= htmlspecialchars($customer['email'], ENT_QUOTES, 'UTF-8'); ?>
                </p>
                <span class="cb-badge cb-badge-neutral cb-mono">Customer ID #<?= (int) $customer['id']; ?></span>
            </section>
        </div>

        <div class="col-lg-7">
            <div class="d-flex flex-column gap-4">
                <section class="cb-balance-card">
                    <div class="cb-balance-label">Account Balance</div>
                    <p class="cb-balance-amount" style="font-size: 2rem;">
                        ₦<?= number_format((float) $customer['balance'] / 100, 2); ?>
                    </p>
                    <div class="cb-account-pill">
                        <span>Account Number:</span>
                        <strong><?= htmlspecialchars($customer['account_number'] ?? 'No account', ENT_QUOTES, 'UTF-8'); ?></strong>
                    </div>
                </section>

                <section class="cb-card">
                    <h3 class="cb-card-title mb-3">Customer Information</h3>
                    <div class="cb-kv-list">
                        <div class="cb-kv-row">
                            <span class="cb-kv-label">Customer ID</span>
                            <span class="cb-kv-value cb-mono">#<?= (int) $customer['id']; ?></span>
                        </div>
                        <div class="cb-kv-row">
                            <span class="cb-kv-label">Full Name</span>
                            <span class="cb-kv-value">
                                <?= htmlspecialchars(
                                    $customer['first_name'] . ' ' . $customer['last_name'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>
                            </span>
                        </div>
                        <div class="cb-kv-row">
                            <span class="cb-kv-label">Email Address</span>
                            <span class="cb-kv-value">
                                <?= htmlspecialchars($customer['email'], ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </div>
                        <div class="cb-kv-row">
                            <span class="cb-kv-label">Account Number</span>
                            <span class="cb-kv-value cb-mono">
                                <?= htmlspecialchars($customer['account_number'] ?? 'No account', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </div>
                        <div class="cb-kv-row">
                            <span class="cb-kv-label">Date Registered</span>
                            <span class="cb-kv-value">
                                <?= htmlspecialchars($customer['created_at'], ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>

    <?php require_once __DIR__ . '/../components/layout_footer.php'; ?>
</body>
</html>
