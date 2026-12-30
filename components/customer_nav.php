<?php
/**
 * Shared Customer Navigation Sidebar & Topbar Layout Wrapper.
 * Opens .cb-shell -> .cb-sidebar + .cb-main -> .cb-topbar + <main class="cb-content">.
 * Close with components/layout_footer.php before </body>.
 */
$cbCurrentScript = basename($_SERVER['PHP_SELF'] ?? '');
$cbActivePage = $activePage ?? $cbCurrentScript;
$cbPageTitle = $pageTitle ?? 'Customer Portal';
$cbPageSubtitle = $pageSubtitle ?? 'Classroom Bank';
$cbUserFirstName = $user['first_name'] ?? 'Customer';
$cbUserLastName = $user['last_name'] ?? '';
$cbUserFullName = trim($cbUserFirstName . ' ' . $cbUserLastName);
$cbUserEmail = $user['email'] ?? '';
$cbUserPhoto = !empty($user['photo'])
    ? '../uploads/' . $user['photo']
    : '../assets/default-avatar.svg';
?>
<div class="cb-shell">
    <div class="cb-sidebar-backdrop" id="cbSidebarBackdrop" aria-hidden="true"></div>

    <aside class="cb-sidebar" id="cbSidebar" aria-label="Customer Navigation">
        <div class="cb-sidebar-header">
            <a href="dashboard.php" class="cb-brand">
                <span class="cb-brand-mark" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 21h18"/>
                        <path d="M5 21V10"/>
                        <path d="M19 21V10"/>
                        <path d="M9 21V10"/>
                        <path d="M15 21V10"/>
                        <path d="M2 10l10-7 10 7"/>
                    </svg>
                </span>
                <span class="cb-brand-text">
                    <span class="cb-brand-name">Classroom Bank</span>
                    <span class="cb-brand-tag">Personal Banking</span>
                </span>
            </a>

            <button type="button" class="cb-sidebar-close" id="cbSidebarClose" aria-label="Close navigation menu">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 6 6 18"/>
                    <path d="m6 6 12 12"/>
                </svg>
            </button>
        </div>

        <nav class="cb-sidebar-nav" aria-label="Primary">
            <div class="cb-nav-section-label">Banking</div>
            <ul class="cb-nav-list">
                <li>
                    <a href="dashboard.php" class="cb-nav-link<?= $cbActivePage === 'dashboard.php' ? ' is-active' : '' ?>"<?= $cbActivePage === 'dashboard.php' ? ' aria-current="page"' : '' ?>>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect width="7" height="9" x="3" y="3" rx="1"/>
                            <rect width="7" height="5" x="14" y="3" rx="1"/>
                            <rect width="7" height="9" x="14" y="12" rx="1"/>
                            <rect width="7" height="5" x="3" y="16" rx="1"/>
                        </svg>
                        <span>Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="fund.php" class="cb-nav-link<?= $cbActivePage === 'fund.php' ? ' is-active' : '' ?>"<?= $cbActivePage === 'fund.php' ? ' aria-current="page"' : '' ?>>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/>
                            <path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>
                        </svg>
                        <span>Fund Account</span>
                    </a>
                </li>
                <li>
                    <a href="transfer.php" class="cb-nav-link<?= $cbActivePage === 'transfer.php' ? ' is-active' : '' ?>"<?= $cbActivePage === 'transfer.php' ? ' aria-current="page"' : '' ?>>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m17 2 4 4-4 4"/>
                            <path d="M3 11v-1a4 4 0 0 1 4-4h14"/>
                            <path d="m7 22-4-4 4-4"/>
                            <path d="M21 13v1a4 4 0 0 1-4 4H3"/>
                        </svg>
                        <span>Transfer</span>
                    </a>
                </li>


                <li>
                    <a href="savings.php" class="cb-nav-link<?= $cbActivePage === 'savings.php' ? ' is-active' : '' ?>"<?= $cbActivePage === 'savings.php' ? ' aria-current="page"' : '' ?>>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 2v20"/>
                            <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
                        </svg>
                        <span>Savings Vaults</span>
                    </a>
                </li>


                <li>
                    <a href="transactions.php" class="cb-nav-link<?= $cbActivePage === 'transactions.php' ? ' is-active' : '' ?>"<?= $cbActivePage === 'transactions.php' ? ' aria-current="page"' : '' ?>>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/>
                            <path d="M8 7h8"/>
                            <path d="M8 11h8"/>
                            <path d="M8 15h5"/>
                        </svg>
                        <span>Transactions</span>
                    </a>
                </li>
                <li>
                    <a href="pending-deposits.php" class="cb-nav-link<?= ($cbActivePage === 'pending-deposits.php' || $cbActivePage === 'verify-payment.php') ? ' is-active' : '' ?>"<?= $cbActivePage === 'pending-deposits.php' ? ' aria-current="page"' : '' ?>>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"/>
                            <polyline points="12 6 12 12 16 14"/>
                        </svg>
                        <span>Pending Deposits</span>
                    </a>
                </li>
                <li>
                    <a href="profile.php" class="cb-nav-link<?= $cbActivePage === 'profile.php' ? ' is-active' : '' ?>"<?= $cbActivePage === 'profile.php' ? ' aria-current="page"' : '' ?>>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/>
                            <circle cx="12" cy="7" r="4"/>
                        </svg>
                        <span>Profile</span>
                    </a>
                </li>
            </ul>
        </nav>

        <div class="cb-sidebar-footer">
            <?php if ($cbUserEmail !== ''): ?>
                <div class="cb-sidebar-card">
                    <p class="cb-sidebar-card-title"><?= htmlspecialchars($cbUserFullName, ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="cb-sidebar-card-text"><?= htmlspecialchars($cbUserEmail, ENT_QUOTES, 'UTF-8') ?></p>
                </div>
            <?php endif; ?>

            <form action="../logout.php" method="POST">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                >
                <button type="submit" class="cb-logout-btn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                        <polyline points="16 17 21 12 16 7"/>
                        <line x1="21" x2="9" y1="12" y2="12"/>
                    </svg>
                    <span>Logout</span>
                </button>
            </form>
        </div>
    </aside>

    <div class="cb-main">
        <header class="cb-topbar">
            <div class="cb-topbar-left">
                <button
                    type="button"
                    class="cb-menu-toggle"
                    id="cbSidebarOpen"
                    aria-label="Open navigation menu"
                    aria-controls="cbSidebar"
                    aria-expanded="false"
                >
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="4" x2="20" y1="6" y2="6"/>
                        <line x1="4" x2="20" y1="12" y2="12"/>
                        <line x1="4" x2="20" y1="18" y2="18"/>
                    </svg>
                </button>
                <div class="cb-topbar-heading">
                    <h1 class="cb-page-title"><?= htmlspecialchars($cbPageTitle, ENT_QUOTES, 'UTF-8') ?></h1>
                    <?php if ($cbPageSubtitle !== ''): ?>
                        <p class="cb-page-subtitle"><?= htmlspecialchars($cbPageSubtitle, ENT_QUOTES, 'UTF-8') ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <a href="profile.php" class="cb-topbar-user" aria-label="View profile">
                <span class="cb-topbar-user-meta">
                    <span class="cb-topbar-user-name"><?= htmlspecialchars($cbUserFullName, ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="cb-topbar-user-role">Customer Account</span>
                </span>
                <img
                    src="<?= htmlspecialchars($cbUserPhoto, ENT_QUOTES, 'UTF-8') ?>"
                    alt="<?= htmlspecialchars($cbUserFullName, ENT_QUOTES, 'UTF-8') ?>"
                    class="cb-avatar"
                >
            </a>
        </header>

        <main class="cb-content">
