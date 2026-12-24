<?php
/**
 * Pure presentation helpers for Classroom Bank UI badges.
 * Contains no business logic or database operations.
 */

if (!function_exists('cbRenderStatusBadge')) {
    function cbRenderStatusBadge(string $status): string
    {
        $normalized = strtolower(trim($status));

        if ($normalized === 'successful') {
            $class = 'cb-badge cb-badge-success';
            $label = 'Successful';
            $icon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';
        } elseif ($normalized === 'pending') {
            $class = 'cb-badge cb-badge-warning';
            $label = 'Pending';
            $icon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/></svg>';
        } elseif ($normalized === 'failed') {
            $class = 'cb-badge cb-badge-danger';
            $label = 'Failed';
            $icon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><line x1="15" x2="9" y1="9" y2="15"/><line x1="9" x2="15" y1="9" y2="15"/></svg>';
        } else {
            $class = 'cb-badge cb-badge-neutral';
            $label = htmlspecialchars(ucfirst($status), ENT_QUOTES, 'UTF-8');
            $icon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/></svg>';
        }

        return '<span class="' . $class . '">' . $icon . '<span>' . $label . '</span></span>';
    }
}

if (!function_exists('cbRenderDirectionBadge')) {
    function cbRenderDirectionBadge(string $label, bool $isIncoming): string
    {
        $dirClass = $isIncoming ? 'cb-dir cb-dir-in' : 'cb-dir cb-dir-out';
        $icon = $isIncoming
            ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="17" x2="7" y1="7" y2="17"/><polyline points="17 17 7 17 7 7"/></svg>'
            : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="7" x2="17" y1="17" y2="7"/><polyline points="7 7 17 7 17 17"/></svg>';
        $safeLabel = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');

        return '<span class="' . $dirClass . '"><span class="cb-dir-icon">' . $icon . '</span><span>' . $safeLabel . '</span></span>';
    }
}
