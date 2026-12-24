
<?php

require_once __DIR__ . '/../includes/auth.php';

// Only authenticated administrators can access this page.
$admin = requireAuth('admin');

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Classroom Bank</title>
    <?php
    $assetPrefix = '../';
    require_once __DIR__ . '/../components/layout_head.php';
    ?>
</head>
<body>
    <?php
    $pageTitle = 'Administrator Dashboard';
    $pageSubtitle = 'Classroom Bank Administration Portal';
    $activePage = 'dashboard.php';
    require_once __DIR__ . '/../components/admin_nav.php';
    ?>

    <section class="cb-hero-dark mb-4">
        <div class="row align-items-center g-4">
            <div class="col-lg-8">
                <div class="cb-hero-eyebrow">Administrator Access</div>
                <h2 class="fw-bold mb-2" style="font-size: clamp(1.45rem, 2.5vw, 1.9rem); letter-spacing: -0.025em;">
                    Welcome, <?= htmlspecialchars($admin['first_name'], ENT_QUOTES, 'UTF-8'); ?>!
                </h2>
                <p class="mb-0" style="color: rgba(255, 255, 255, 0.8); max-width: 560px;">
                    You are logged in as an administrator. Review registered customer accounts, view account details and update customer profile records.
                </p>
            </div>
            <div class="col-lg-4 text-lg-end">
                <a href="customers.php" class="cb-btn cb-btn-accent cb-btn-lg">
                    <span>Manage Customers</span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="5" x2="19" y1="12" y2="12"/>
                        <polyline points="12 5 19 12 12 19"/>
                    </svg>
                </a>
            </div>
        </div>
    </section>

    <div class="row g-4">
        <div class="col-md-6">
            <section class="cb-card h-100 d-flex flex-column justify-content-between">
                <div>
                    <div class="cb-action-icon is-accent mb-3" aria-hidden="true">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                            <circle cx="9" cy="7" r="4"/>
                            <path d="M22 21v-2a4 4 0 0 0-3-3.87"/>
                            <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                        </svg>
                    </div>
                    <h3 class="cb-card-title mb-2">Customer Directory</h3>
                    <p style="color: var(--cb-text-muted); font-size: 0.9rem;" class="mb-4">
                        View all registered customers, inspect account numbers and balances, and edit customer contact information.
                    </p>
                </div>
                <div>
                    <a href="customers.php" class="cb-btn cb-btn-primary">
                        <span>Open Customer List</span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="5" x2="19" y1="12" y2="12"/>
                            <polyline points="12 5 19 12 12 19"/>
                        </svg>
                    </a>
                </div>
            </section>
        </div>

        <div class="col-md-6">
            <section class="cb-card h-100">
                <h3 class="cb-card-title mb-3">Administrator Session</h3>
                <div class="cb-kv-list">
                    <div class="cb-kv-row">
                        <span class="cb-kv-label">Signed In As</span>
                        <span class="cb-kv-value">
                            <?= htmlspecialchars(trim($admin['first_name'] . ' ' . $admin['last_name']), ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </div>
                    <div class="cb-kv-row">
                        <span class="cb-kv-label">Email Address</span>
                        <span class="cb-kv-value">
                            <?= htmlspecialchars($admin['email'], ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </div>
                    <div class="cb-kv-row">
                        <span class="cb-kv-label">Role</span>
                        <span class="cb-kv-value">
                            <span class="cb-badge cb-badge-success">Administrator</span>
                        </span>
                    </div>
                </div>
            </section>
        </div>
    </div>

    <?php require_once __DIR__ . '/../components/layout_footer.php'; ?>
</body>
</html>
