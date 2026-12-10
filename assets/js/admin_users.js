document.querySelectorAll('[data-edit-staff]').forEach(button => {
    button.setAttribute('aria-haspopup', 'dialog');
    button.addEventListener('click', () => {
        const dialog = document.getElementById('staff-edit-' + button.dataset.editStaff);
        if (dialog && !dialog.open) dialog.showModal();
    });
});
