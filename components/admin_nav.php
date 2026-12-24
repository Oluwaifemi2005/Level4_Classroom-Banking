<?php
/**
 * Shared Admin Navigation Sidebar & Topbar Layout Wrapper.
 * Opens .cb-shell -> .cb-sidebar + .cb-main -> .cb-topbar + <main class="cb-content">.
 * Close with components/layout_footer.php before </body>.
 */
$cbCurrentScript = basename($_SERVER['PHP_SELF'] ?? '');
$cbActivePage = $activePage ?? $cbCurrentScript;
$cbPageTitle = $pageTitle ?? 'Admin Portal';
$cbPageSubtitle = $pageSubtitle ?? 'Classroom Bank Administration';
$cbAdminFirst = $admin['first_name'] ?? 'Admin';
$cbAdminLast = $admin['last_name'] ?? '';
$cbAdminFullName = trim($cbAdminFirst . ' ' . $cbAdminLast);
$cbAdminEmail = $admin['email'] ?? '';
$cbInitials = strtoupper(
    mb_substr($cbAdminFirst, 0, 1) . mb_substr($cbAdminLast !== '' ? $cbAdminLast : $cbAdminFirst, 0, 1)
);
$cbIsCustomerSection = in_array($cbActivePage, ['customers.php', 'view-customer.php', 'edit-customer.php'], true);
?>
<div class="cb-shell">
    <div class="cb-sidebar-backdrop" id="cbSidebarBackdrop" aria-hidden="true"></div>

    <aside class="cb-sidebar" id="cbSidebar" aria-label="Administrator Navigation">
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
                    <span class="cb-brand-tag">Admin Portal</span>
                </span>
            </a>

            <button type="button" class="cb-sidebar-close" id="cbSidebarClose" aria-label="Close navigation menu">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 6 6 18"/>
                    <path d="m6 6 12 12"/>
                </svg>
            </button>
        </div>

        <nav class="cb-sidebar-nav" aria-label="Administration">
            <div class="cb-nav-section-label">Administration</div>
            <ul class="cb-nav-list">
                <li>
                    <a href="dashboard.php" class="cb-nav-link<?= $cbActivePage === 'dashboard.php' ? ' is-active' : '' ?>"<?= $cbActivePage === 'dashboard.php' ? ' aria-current="page"' : '' ?>>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect width="7" height="9" x="3" y="3" rx="1"/>
                            <rect width="7" height="5" x="14" y="3" rx="1"/>
                            <rect width="7" height="9" x="14" y="12" rx="1"/>
                            <rect width="7" height="5" x="3" y="16" rx="1"/>
                        </svg>
                        <span>Admin Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="customers.php" class="cb-nav-link<?= $cbIsCustomerSection ? ' is-active' : '' ?>"<?= $cbActivePage === 'customers.php' ? ' aria-current="page"' : '' ?>>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                            <circle cx="9" cy="7" r="4"/>
                            <path d="M22 21v-2a4 4 0 0 0-3-3.87"/>
                            <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                        </svg>
                        <span>Manage Customers</span>
                    </a>
                </li>
            </ul>
        </nav>

        <div class="cb-sidebar-footer">
            <?php if ($cbAdminEmail !== ''): ?>
                <div class="cb-sidebar-card">
                    <p class="cb-sidebar-card-title"><?= htmlspecialchars($cbAdminFullName, ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="cb-sidebar-card-text"><?= htmlspecialchars($cbAdminEmail, ENT_QUOTES, 'UTF-8') ?></p>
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

            <div class="cb-topbar-user">
                <span class="cb-topbar-user-meta">
                    <span class="cb-topbar-user-name"><?= htmlspecialchars($cbAdminFullName, ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="cb-topbar-user-role">Administrator</span>
                </span>
                <span class="cb-avatar-initials" aria-hidden="true"><?= htmlspecialchars($cbInitials, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </header>

        <main class="cb-content">
