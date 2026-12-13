document.addEventListener('DOMContentLoaded', () => {
    // Sidebar mobile drawer
    const sidebar = document.getElementById('appSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const mobileBtn = document.getElementById('mobileMenuBtn');

    if (mobileBtn && sidebar && backdrop) {
        const closeSidebar = () => {
            sidebar.classList.remove('open');
            backdrop.classList.remove('open');
        };
        mobileBtn.addEventListener('click', () => {
            sidebar.classList.toggle('open');
            backdrop.classList.toggle('open');
        });
        backdrop.addEventListener('click', closeSidebar);
    }

    // Notification dropdown
    const notifBtn = document.getElementById('notifToggleBtn');
    const notifDropdown = document.getElementById('notifDropdown');
    if (notifBtn && notifDropdown) {
        notifBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            notifDropdown.classList.toggle('open');
        });
        document.addEventListener('click', (e) => {
            if (!notifDropdown.contains(e.target) && e.target !== notifBtn) {
                notifDropdown.classList.remove('open');
            }
        });
    }

    // Generic modal open/close
    document.querySelectorAll('[data-open-modal]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const modal = document.getElementById(btn.getAttribute('data-open-modal'));
            if (modal) modal.classList.add('open');
        });
    });

    document.querySelectorAll('[data-close-modal]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const modal = btn.closest('.modal-overlay');
            if (modal) modal.classList.remove('open');
        });
    });

    document.querySelectorAll('.modal-overlay').forEach((overlay) => {
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) overlay.classList.remove('open');
        });
    });

    // Global confirmation modal for links and forms
    const confirmModal = document.getElementById('confirmModal');
    const confirmMsg = document.getElementById('confirmModalMessage');
    const confirmProceed = document.getElementById('confirmModalProceed');
    let pendingAction = null;

    if (confirmModal && confirmMsg && confirmProceed) {
        document.addEventListener('click', (e) => {
            const trigger = e.target.closest('[data-confirm]');
            if (!trigger) return;

            if (trigger.tagName === 'A') {
                e.preventDefault();
                pendingAction = () => { window.location.href = trigger.href; };
            } else if (trigger.closest('form')) {
                e.preventDefault();
                const form = trigger.closest('form');
                pendingAction = () => form.submit();
            } else {
                return;
            }

            confirmMsg.textContent = trigger.getAttribute('data-confirm');
            confirmModal.classList.add('open');
        });

        confirmProceed.addEventListener('click', () => {
            confirmModal.classList.remove('open');
            if (typeof pendingAction === 'function') {
                const fn = pendingAction;
                pendingAction = null;
                fn();
            }
        });
    }

    // Password visibility toggle
    document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = document.getElementById(btn.getAttribute('data-toggle-password'));
            if (!target) return;
            const isHidden = target.type === 'password';
            target.type = isHidden ? 'text' : 'password';
            btn.textContent = isHidden ? 'Sembunyikan' : 'Lihat';
        });
    });
});
