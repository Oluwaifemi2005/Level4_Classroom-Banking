
<?php

require_once __DIR__ . '/../includes/auth.php';

// Only administrators can access this page.
$admin = requireAuth('admin');

// Retrieve all customers and their account information.
$stmt = $conn->prepare(
    "SELECT
        users.id,
        users.first_name,
        users.last_name,
        users.email,
        users.created_at,
        accounts.account_number,
        accounts.balance
     FROM users
     LEFT JOIN accounts
        ON users.id = accounts.user_id
     WHERE users.role = 'customer'
     ORDER BY users.created_at DESC"
);

$stmt->execute();

$result = $stmt->get_result();

$customers = $result->fetch_all(MYSQLI_ASSOC);

$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Customers | Classroom Bank</title>
    <?php
    $assetPrefix = '../';
    require_once __DIR__ . '/../components/layout_head.php';
    ?>
</head>
<body>
    <?php
    $pageTitle = 'Manage Customers';
    $pageSubtitle = 'View and manage registered Classroom Bank customers';
    $activePage = 'customers.php';
    require_once __DIR__ . '/../components/admin_nav.php';
    ?>

    <section class="cb-card">
        <div class="cb-card-header">
            <div>
                <h2 class="cb-card-title">Registered Customers</h2>
                <p class="cb-card-subtitle">
                    Showing <?= count($customers); ?> registered <?= count($customers) === 1 ? 'customer' : 'customers'; ?>
                </p>
            </div>
            <a href="dashboard.php" class="cb-btn cb-btn-outline cb-btn-sm">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="19" x2="5" y1="12" y2="12"/>
                    <polyline points="12 19 5 12 12 5"/>
                </svg>
                <span>Back to Dashboard</span>
            </a>
        </div>

        <?php if (empty($customers)): ?>
            <div class="cb-empty-state">
                <div class="cb-empty-icon" aria-hidden="true">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                        <circle cx="9" cy="7" r="4"/>
                        <path d="M22 21v-2a4 4 0 0 0-3-3.87"/>
                        <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                    </svg>
                </div>
                <h3 class="cb-empty-title">No registered customers</h3>
                <p class="cb-empty-text">No customers have registered yet.</p>
            </div>
        <?php else: ?>
            <div class="cb-table-wrap">
                <table class="cb-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Customer Name</th>
                            <th>Email</th>
                            <th>Account Number</th>
                            <th>Balance</th>
                            <th>Registration Date</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($customers as $customer): ?>
                            <?php
                            $custInitials = strtoupper(
                                mb_substr($customer['first_name'], 0, 1) . mb_substr($customer['last_name'], 0, 1)
                            );
                            ?>
                            <tr>
                                <td class="cb-mono" style="color: var(--cb-text-muted);">
                                    #<?= (int) $customer['id']; ?>
                                </td>

                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="cb-avatar-initials" style="width: 34px; height: 34px; font-size: 0.76rem; background: var(--cb-primary-soft); color: var(--cb-primary);" aria-hidden="true">
                                            <?= htmlspecialchars($custInitials, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                        <span class="fw-semibold">
                                            <?= htmlspecialchars(
                                                $customer['first_name'] . ' ' . $customer['last_name'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ); ?>
                                        </span>
                                    </div>
                                </td>

                                <td style="color: var(--cb-text-secondary);">
                                    <?= htmlspecialchars($customer['email'], ENT_QUOTES, 'UTF-8'); ?>
                                </td>

                                <td>
                                    <?php if (!empty($customer['account_number'])): ?>
                                        <span class="cb-mono fw-semibold">
                                            <?= htmlspecialchars($customer['account_number'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="cb-badge cb-badge-neutral">No account</span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <span class="cb-amount-neutral">
                                        ₦<?= number_format((float) $customer['balance'] / 100, 2); ?>
                                    </span>
                                </td>

                                <td style="color: var(--cb-text-secondary); white-space: nowrap;">
                                    <?= htmlspecialchars($customer['created_at'], ENT_QUOTES, 'UTF-8'); ?>
                                </td>

                                <td class="text-end" style="white-space: nowrap;">
                                    <div class="d-inline-flex gap-2">
                                        <a href="view-customer.php?id=<?= (int) $customer['id']; ?>" class="cb-btn cb-btn-soft cb-btn-sm">
                                            View Details
                                        </a>
                                        <a href="edit-customer.php?id=<?= (int) $customer['id']; ?>" class="cb-btn cb-btn-outline cb-btn-sm">
                                            Edit
                                        </a>
                                    </div>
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
