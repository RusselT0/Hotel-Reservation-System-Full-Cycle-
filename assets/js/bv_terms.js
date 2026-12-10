// Opens the Terms and Conditions dialog from [data-terms-open] links.
// Without the dialog (or JavaScript) the link opens pages/terms.php instead.
document.addEventListener('DOMContentLoaded', () => {
    const dialog = document.getElementById('bv-terms-dialog');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    let opener = null;
    document.querySelectorAll('[data-terms-open]').forEach(link => {
        link.setAttribute('aria-haspopup', 'dialog');
        link.addEventListener('click', event => {
            event.preventDefault();
            opener = link;
            dialog.showModal();
        });
    });
    dialog.addEventListener('close', () => opener?.focus());
    dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
});
