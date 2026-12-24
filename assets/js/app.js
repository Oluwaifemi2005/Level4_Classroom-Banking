/**
 * Classroom Bank — Lightweight UI Interactions
 * Pure presentation helpers; never interferes with form submission or backend logic.
 */
(function () {
    'use strict';

    // 1. Responsive Sidebar Drawer Toggle
    var sidebar = document.getElementById('cbSidebar');
    var backdrop = document.getElementById('cbSidebarBackdrop');
    var openBtn = document.getElementById('cbSidebarOpen');
    var closeBtn = document.getElementById('cbSidebarClose');

    function setSidebarOpen(isOpen) {
        if (!sidebar || !backdrop) {
            return;
        }
        sidebar.classList.toggle('is-open', isOpen);
        backdrop.classList.toggle('is-open', isOpen);
        if (openBtn) {
            openBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        }
        document.body.style.overflow = isOpen ? 'hidden' : '';
    }

    if (openBtn) {
        openBtn.addEventListener('click', function () {
            setSidebarOpen(true);
        });
    }

    if (closeBtn) {
        closeBtn.addEventListener('click', function () {
            setSidebarOpen(false);
        });
    }

    if (backdrop) {
        backdrop.addEventListener('click', function () {
            setSidebarOpen(false);
        });
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && sidebar && sidebar.classList.contains('is-open')) {
            setSidebarOpen(false);
            if (openBtn) {
                openBtn.focus();
            }
        }
    });

    // 2. Copy Account Number Helper
    var copyButtons = document.querySelectorAll('[data-copy-text]');
    copyButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var text = btn.getAttribute('data-copy-text') || '';
            if (!text) {
                return;
            }
            var originalLabel = btn.getAttribute('data-original-label') || btn.textContent;
            btn.setAttribute('data-original-label', originalLabel);

            function showCopied() {
                btn.textContent = 'Copied';
                window.setTimeout(function () {
                    btn.textContent = originalLabel;
                }, 1800);
            }

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(showCopied).catch(function () {});
            } else {
                var helper = document.createElement('textarea');
                helper.value = text;
                helper.style.position = 'fixed';
                helper.style.opacity = '0';
                document.body.appendChild(helper);
                helper.select();
                try {
                    document.execCommand('copy');
                    showCopied();
                } catch (err) {
                    // Ignore fallback failure
                }
                document.body.removeChild(helper);
            }
        });
    });

    // 3. Live Transfer Summary Preview (Read-only display mirror; does not alter form submission)
    var transferAccountInput = document.getElementById('account_number');
    var transferAmountInput = document.getElementById('amount');
    var transferNarrationInput = document.getElementById('narration');
    var summaryAccount = document.getElementById('cbSummaryAccount');
    var summaryAmount = document.getElementById('cbSummaryAmount');
    var summaryNarration = document.getElementById('cbSummaryNarration');

    function updateTransferSummary() {
        if (summaryAccount && transferAccountInput) {
            var acct = transferAccountInput.value.trim();
            summaryAccount.textContent = acct !== '' ? acct : 'Not entered yet';
        }
        if (summaryAmount && transferAmountInput) {
            var rawAmt = transferAmountInput.value.trim();
            var parsed = Number(rawAmt);
            if (rawAmt !== '' && !Number.isNaN(parsed) && parsed > 0) {
                summaryAmount.textContent = '₦' + parsed.toLocaleString('en-NG', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
            } else {
                summaryAmount.textContent = '₦0.00';
            }
        }
        if (summaryNarration && transferNarrationInput) {
            var note = transferNarrationInput.value.trim();
            summaryNarration.textContent = note !== '' ? note : '—';
        }
    }

    if (summaryAccount || summaryAmount || summaryNarration) {
        if (transferAccountInput) {
            transferAccountInput.addEventListener('input', updateTransferSummary);
        }
        if (transferAmountInput) {
            transferAmountInput.addEventListener('input', updateTransferSummary);
        }
        if (transferNarrationInput) {
            transferNarrationInput.addEventListener('input', updateTransferSummary);
        }
        updateTransferSummary();
    }

    // 4. Selected Photo Filename Indicator on Profile Page
    var photoInput = document.getElementById('photo');
    var photoFilenameLabel = document.getElementById('cbPhotoFilename');
    if (photoInput && photoFilenameLabel) {
        photoInput.addEventListener('change', function () {
            if (photoInput.files && photoInput.files.length > 0) {
                photoFilenameLabel.textContent = 'Selected file: ' + photoInput.files[0].name;
            } else {
                photoFilenameLabel.textContent = 'PNG or JPEG up to 2 MB.';
            }
        });
    }

    // 5. Independent Show/Hide Password Toggles
    var passwordToggleButtons = document.querySelectorAll('[data-password-toggle]');
    passwordToggleButtons.forEach(function (btn) {
        var targetId = btn.getAttribute('data-password-toggle');
        var input = targetId ? document.getElementById(targetId) : null;
        if (!input) {
            return;
        }

        var showIcon = btn.querySelector('.cb-eye-show');
        var hideIcon = btn.querySelector('.cb-eye-hide');
        var showLabel = btn.getAttribute('data-label-show') || 'Show password';
        var hideLabel = btn.getAttribute('data-label-hide') || 'Hide password';

        btn.addEventListener('click', function () {
            var isCurrentlyHidden = input.type === 'password';
            input.type = isCurrentlyHidden ? 'text' : 'password';

            btn.setAttribute('aria-pressed', isCurrentlyHidden ? 'true' : 'false');
            btn.setAttribute('aria-label', isCurrentlyHidden ? hideLabel : showLabel);

            if (showIcon && hideIcon) {
                showIcon.classList.toggle('d-none', isCurrentlyHidden);
                hideIcon.classList.toggle('d-none', !isCurrentlyHidden);
            }
        });
    });
})();
