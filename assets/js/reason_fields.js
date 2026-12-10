document.querySelectorAll('[data-reason-field]').forEach(field => {
    const select = field.querySelector('[data-reason-select]');
    const other = field.querySelector('[data-reason-other]');
    const input = other.querySelector('textarea');

    function update() {
        const custom = !select.disabled && select.value === 'other';
        other.hidden = !custom;
        input.disabled = !custom;
        input.required = custom;
    }

    select.addEventListener('change', update);
    select.form?.addEventListener('reset', () => setTimeout(update, 0));
    window.addEventListener('pageshow', update);
    update();
});
document.querySelectorAll('[data-reason-context]').forEach(select => {
    const groups = select.form.querySelectorAll('[data-reason-choice]');
    function update() {
        groups.forEach(group => {
            const active = group.dataset.reasonChoice === select.value;
            group.hidden = !active;
            const reason = group.querySelector('[data-reason-select]');
            reason.disabled = !active;
            reason.dispatchEvent(new Event('change'));
        });
    }
    select.addEventListener('change', update);
    select.form.addEventListener('reset', () => setTimeout(update, 0));
    window.addEventListener('pageshow', update);
    update();
});
