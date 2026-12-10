document.querySelectorAll('[data-open-dialog]').forEach(button => {
    button.setAttribute('aria-haspopup', 'dialog');
    button.addEventListener('click', () => {
        const dialog = document.getElementById(button.dataset.openDialog);
        if (dialog && !dialog.open) dialog.showModal();
    });
});

document.querySelectorAll('dialog.reservation-dialog').forEach(dialog => {
    dialog.addEventListener('close', () => {
        dialog.querySelectorAll('input[type="password"], .auth-password-wrapper input').forEach(input => { input.value = ''; });
        dialog.querySelectorAll('input[name="confirmed"], input[name="identity_verified"]').forEach(input => { input.checked = false; });
    });
});

// Reopen a still-eligible form only after the server feedback is dismissed.
document.querySelectorAll('dialog[data-reopen-dialog]').forEach(feedback => {
    feedback.addEventListener('close', () => {
        const dialog = document.getElementById(feedback.dataset.reopenDialog);
        if (dialog && !dialog.open) dialog.showModal();
    }, { once: true });
});

// Checkout needs a second, explicit confirmation so a guest is never checked out by accident.
document.querySelectorAll('form[data-confirm-checkout]').forEach(form => {
    const dialog = document.getElementById(form.dataset.confirmCheckout);
    if (!dialog) return;
    let confirmed = false;
    form.addEventListener('submit', event => {
        if (confirmed) return;
        event.preventDefault();
        const box = form.querySelector('input[name="confirmed_stay_action"]');
        if (box && !box.checked) {
            box.focus();
            box.closest('label')?.classList.add('needs-attention');
            return;
        }
        dialog.showModal();
    });
    dialog.querySelector('[data-checkout-cancel]')?.addEventListener('click', () => dialog.close());
    dialog.querySelector('[data-checkout-proceed]')?.addEventListener('click', () => {
        confirmed = true;
        dialog.close();
        form.requestSubmit ? form.requestSubmit() : form.submit();
    });
});

// A fresh form is reopened after explicitly clearing its unsaved changes.
document.querySelectorAll('dialog[data-auto-open-dialog]').forEach(dialog => {
    if (!dialog.open) dialog.showModal();
});
