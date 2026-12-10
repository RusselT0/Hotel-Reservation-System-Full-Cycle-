document.addEventListener('DOMContentLoaded', () => {
    const eyeIcon = (crossed) =>
        '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' +
        '<path d="M2.5 12s3.5-6.5 9.5-6.5 9.5 6.5 9.5 6.5-3.5 6.5-9.5 6.5S2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/>' +
        (crossed ? '<path d="M4 4l16 16"/>' : '') + '</svg>';

    document.querySelectorAll('.auth-toggle-password').forEach(toggle => {
        const field = toggle.closest('.auth-password-wrapper')?.querySelector('input');
        if (!field) return;
        const label = toggle.dataset.passwordLabel || 'password';
        function setVisibility(visible) {
            field.type = visible ? 'text' : 'password';
            toggle.innerHTML = eyeIcon(visible);
            toggle.setAttribute('aria-pressed', String(visible));
            toggle.setAttribute('aria-label', (visible ? 'Hide ' : 'Show ') + label);
        }
        setVisibility(false);
        toggle.addEventListener('click', () => setVisibility(field.type === 'password'));
        field.closest('dialog')?.addEventListener('close', () => {
            field.value = '';
            setVisibility(false);
        });
    });
});
