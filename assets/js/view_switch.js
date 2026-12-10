for (const controls of document.querySelectorAll('[data-view-switch]')) {
    const results = document.getElementById(controls.dataset.viewSwitch);
    const buttons = controls.querySelectorAll('[data-view-choice]');
    if (!results || !buttons.length) continue;

    controls.hidden = false;
    for (const button of buttons) {
        button.addEventListener('click', () => {
            results.dataset.view = button.dataset.viewChoice;
            for (const option of buttons) {
                option.setAttribute('aria-pressed', String(option === button));
            }
        });
    }
}
