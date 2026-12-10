document.querySelectorAll('[data-facility-category]').forEach(select => {
    const beds = select.form.querySelector('[data-bed-config]');
    const originalCategory = select.dataset.originalCategory ?? select.value;
    const options = select.form.querySelectorAll('[data-facility-scope]');
    function update() {
        const accommodation = select.value === 'Accommodation';
        if (beds) {
            beds.hidden = !accommodation;
            beds.disabled = !accommodation;
        }
        options.forEach(option => {
            const scope = option.dataset.facilityScope;
            const legacy = option.dataset.existingAssignment === '1' && select.value === originalCategory;
            const visible = select.value !== '' && (select.value === 'Both' || scope === 'Both' || scope === select.value || legacy);
            option.hidden = !visible;
            option.querySelector('input').disabled = !visible;
        });
    }
    select.addEventListener('change', update);
    select.form.addEventListener('reset', () => setTimeout(update, 0));
    update();
});
