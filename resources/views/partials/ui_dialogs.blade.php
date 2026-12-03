@php
    $flashSuccess = session('success');
    $flashError = session('error');
    $firstValidationError = $errors->any() ? $errors->first() : null;

    $flashType = $flashSuccess ? 'success' : (($flashError || $firstValidationError) ? 'danger' : null);
    $flashTitle = $flashType === 'success' ? 'Saved & Confirmed' : 'Action Required';
    $flashMessage = $flashSuccess ?? $flashError ?? $firstValidationError ?? '';
@endphp

<style>
    dialog.app-ui-dialog {
        border-radius: 16px;
        max-width: 440px;
        width: calc(100% - 2rem);
        margin: auto;
        padding: 0;
        border: 1px solid var(--card-border);
        background: var(--card-bg);
        color: var(--text-main);
        box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45);
    }

    dialog.app-ui-dialog[open] {
        display: flex;
        flex-direction: column;
    }

    dialog.app-ui-dialog:modal {
        overscroll-behavior: contain;
    }

    dialog.app-ui-dialog::backdrop {
        overflow: hidden;
        overscroll-behavior: contain;
        background-color: rgba(2, 6, 23, 0.62);
        backdrop-filter: blur(4px);
    }

    .app-dialog-header {
        display: flex;
        align-items: center;
        gap: 0.85rem;
        padding: 1.35rem 1.35rem 0.75rem 1.35rem;
    }

    .app-dialog-icon {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .dialog-icon-success {
        background: rgba(16, 185, 129, 0.16);
        color: #10b981;
        border: 1px solid rgba(16, 185, 129, 0.35);
    }

    .dialog-icon-danger {
        background: rgba(239, 68, 68, 0.16);
        color: #ef4444;
        border: 1px solid rgba(239, 68, 68, 0.35);
    }

    .dialog-icon-warning {
        background: rgba(245, 158, 11, 0.16);
        color: #f59e0b;
        border: 1px solid rgba(245, 158, 11, 0.35);
    }

    .dialog-icon-primary {
        background: rgba(139, 92, 246, 0.16);
        color: var(--primary);
        border: 1px solid var(--primary-glow);
    }

    .app-dialog-title {
        font-size: 1.08rem;
        font-weight: 800;
        margin: 0;
        color: var(--text-main);
        line-height: 1.3;
    }

    .app-dialog-body {
        padding: 0 1.35rem 1.25rem 1.35rem;
        font-size: 0.9rem;
        line-height: 1.5;
        color: var(--text-muted);
    }

    .app-dialog-body p {
        margin: 0;
        word-break: break-word;
    }

    .app-dialog-actions {
        display: flex;
        justify-content: flex-end;
        align-items: center;
        gap: 0.6rem;
        flex-wrap: wrap;
        padding: 0.95rem 1.35rem;
        border-top: 1px solid var(--card-border);
        background: rgba(255, 255, 255, 0.02);
    }

    .app-dialog-actions button {
        width: auto;
        cursor: pointer;
        padding: 0.55rem 1.15rem;
        font-size: 0.86rem;
        font-weight: 700;
    }
</style>

{{-- Server & Client Notification Modal --}}
<dialog
    id="appNotificationDialog"
    class="app-ui-dialog"
    closedby="any"
    aria-labelledby="app-notice-title"
    data-auto-open="{{ $flashType ? '1' : '0' }}"
    data-flash-type="{{ $flashType ?? 'success' }}"
>
    <div class="app-dialog-header">
        <div id="app-notice-icon" class="app-dialog-icon {{ $flashType === 'danger' ? 'dialog-icon-danger' : 'dialog-icon-success' }}" aria-hidden="true">
            @if($flashType === 'danger')
                <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            @else
                <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
            @endif
        </div>
        <h1 id="app-notice-title" class="app-dialog-title">{{ $flashTitle }}</h1>
    </div>
    <div class="app-dialog-body">
        <p id="app-notice-message">{{ $flashMessage }}</p>
    </div>
    <form method="dialog" class="app-dialog-actions">
        <button type="submit" value="ok" id="app-notice-ok" class="btn-primary" autofocus>Okay</button>
    </form>
</dialog>

{{-- Interactive Confirmation / Save Prompt Modal --}}
<dialog
    id="appConfirmDialog"
    class="app-ui-dialog"
    closedby="closerequest"
    aria-labelledby="app-confirm-title"
>
    <div class="app-dialog-header">
        <div id="app-confirm-icon" class="app-dialog-icon dialog-icon-primary" aria-hidden="true">
            <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        </div>
        <h1 id="app-confirm-title" class="app-dialog-title">Confirm Action</h1>
    </div>
    <div class="app-dialog-body">
        <p id="app-confirm-message"></p>
    </div>
    <form method="dialog" class="app-dialog-actions">
        <button type="submit" value="cancel" id="app-confirm-cancel" class="btn-secondary">Cancel</button>
        <button type="submit" value="alt" id="app-confirm-alt" class="btn-secondary" hidden></button>
        <button type="submit" value="confirm" id="app-confirm-ok" class="btn-primary">Okay</button>
    </form>
</dialog>

<script>
(() => {
    const ICONS = {
        success: '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>',
        danger: '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>',
        warning: '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
        primary: '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>'
    };

    const noticeDialog = document.getElementById('appNotificationDialog');
    const noticeIcon = document.getElementById('app-notice-icon');
    const noticeTitle = document.getElementById('app-notice-title');
    const noticeMessage = document.getElementById('app-notice-message');
    const noticeOk = document.getElementById('app-notice-ok');

    const confirmDialog = document.getElementById('appConfirmDialog');
    const confirmIcon = document.getElementById('app-confirm-icon');
    const confirmTitle = document.getElementById('app-confirm-title');
    const confirmMessage = document.getElementById('app-confirm-message');
    const confirmCancel = document.getElementById('app-confirm-cancel');
    const confirmAlt = document.getElementById('app-confirm-alt');
    const confirmOk = document.getElementById('app-confirm-ok');

    function applyTone(iconEl, okBtn, tone) {
        const safeTone = ['success', 'danger', 'warning', 'primary'].includes(tone) ? tone : 'primary';
        iconEl.className = `app-dialog-icon dialog-icon-${safeTone}`;
        iconEl.innerHTML = ICONS[safeTone];

        if (okBtn) {
            if (safeTone === 'danger') {
                okBtn.style.background = '#ef4444';
                okBtn.style.borderColor = '#ef4444';
                okBtn.style.color = '#ffffff';
            } else if (safeTone === 'warning') {
                okBtn.style.background = '#d97706';
                okBtn.style.borderColor = '#d97706';
                okBtn.style.color = '#ffffff';
            } else if (safeTone === 'success') {
                okBtn.style.background = '#10b981';
                okBtn.style.borderColor = '#10b981';
                okBtn.style.color = '#ffffff';
            } else {
                okBtn.style.background = '';
                okBtn.style.borderColor = '';
                okBtn.style.color = '';
            }
        }
    }

    window.showAppNotice = function ({ type = 'success', title, message = '', okText = 'Okay' } = {}) {
        if (!noticeDialog) return;
        const safeType = ['success', 'danger', 'warning', 'primary'].includes(type) ? type : 'success';
        applyTone(noticeIcon, noticeOk, safeType);
        noticeTitle.textContent = title || (safeType === 'success' ? 'Saved & Confirmed' : 'Action Required');
        noticeMessage.textContent = message;
        noticeOk.textContent = okText;

        if (!noticeDialog.open) {
            noticeDialog.showModal();
        }
        noticeOk.focus();
    };

    window.showAppConfirm = function ({
        type = 'primary',
        title = 'Confirm Action',
        message = 'Are you sure you want to proceed?',
        okText = 'Okay',
        cancelText = 'Cancel',
        altText = ''
    } = {}) {
        if (!confirmDialog) {
            return Promise.resolve('cancel');
        }

        const safeType = ['success', 'danger', 'warning', 'primary'].includes(type) ? type : 'primary';
        applyTone(confirmIcon, confirmOk, safeType);
        confirmTitle.textContent = title;
        confirmMessage.textContent = message;
        confirmCancel.textContent = cancelText;
        confirmOk.textContent = okText;

        if (altText) {
            confirmAlt.textContent = altText;
            confirmAlt.hidden = false;
        } else {
            confirmAlt.textContent = '';
            confirmAlt.hidden = true;
        }

        return new Promise((resolve) => {
            const handleClose = () => {
                const choice = confirmDialog.returnValue || 'cancel';
                confirmDialog.returnValue = '';
                confirmDialog.removeEventListener('close', handleClose);
                resolve(choice === 'confirm' ? 'confirm' : (choice === 'alt' ? 'alt' : 'cancel'));
            };

            confirmDialog.returnValue = '';
            confirmDialog.addEventListener('close', handleClose);
            confirmDialog.showModal();

            if (safeType === 'danger') {
                confirmCancel.focus();
            } else {
                confirmOk.focus();
            }
        });
    };

    if (noticeDialog) {
        noticeDialog.addEventListener('close', () => {
            noticeDialog.returnValue = '';
        });
    }

    // Mandatory fallback for browsers without native dialog closedby support
    if (!('closedBy' in HTMLDialogElement.prototype)) {
        const outside = (e, dialog) => {
            const r = dialog.getBoundingClientRect();
            return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
        };
        for (const dialog of document.querySelectorAll('dialog[closedby="any"]')) {
            let pressedOutside = false;
            dialog.addEventListener('pointerdown', (e) => {
                pressedOutside = outside(e, dialog);
            });
            dialog.addEventListener('pointerup', (e) => {
                if (pressedOutside && outside(e, dialog)) {
                    dialog.close();
                }
            });
        }
    }

    // Intercept forms using declarative data-confirm prompts
    document.addEventListener('submit', async (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.dataset.confirm) {
            return;
        }

        if (form.dataset.confirmBypass === '1') {
            delete form.dataset.confirmBypass;
            return;
        }

        if (typeof form.reportValidity === 'function' && !form.reportValidity()) {
            return;
        }

        e.preventDefault();

        const choice = await window.showAppConfirm({
            type: form.dataset.confirmTone || 'primary',
            title: form.dataset.confirmTitle || 'Confirm Action',
            message: form.dataset.confirm,
            okText: form.dataset.confirmOk || 'Okay',
            cancelText: form.dataset.confirmCancel || 'Cancel',
            altText: form.dataset.confirmAltLabel || ''
        });

        if (choice === 'confirm' || choice === 'alt') {
            if (choice === 'alt' && form.dataset.confirmAltName) {
                let extra = form.querySelector(`input[data-alt-choice="1"][name="${form.dataset.confirmAltName}"]`);
                if (!extra) {
                    extra = document.createElement('input');
                    extra.type = 'hidden';
                    extra.name = form.dataset.confirmAltName;
                    extra.dataset.altChoice = '1';
                    form.appendChild(extra);
                }
                extra.value = form.dataset.confirmAltValue || '1';
            }
            form.dataset.confirmBypass = '1';
            HTMLFormElement.prototype.submit.call(form);
        }
    });

    // Show server-flashed status/error modal immediately on load
    document.addEventListener('DOMContentLoaded', () => {
        if (noticeDialog && noticeDialog.dataset.autoOpen === '1' && !noticeDialog.open) {
            noticeDialog.showModal();
            noticeOk?.focus();
        }
    });
})();
</script>
