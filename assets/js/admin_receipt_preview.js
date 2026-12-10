document.querySelectorAll('[data-refund-receipt]').forEach(input => {
    const preview = input.closest('label').nextElementSibling;
    const image = preview.querySelector('img');
    const caption = preview.querySelector('figcaption');
    let objectUrl = null;
    function clear() {
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = null;
        image.removeAttribute('src');
        caption.textContent = '';
        preview.hidden = true;
    }
    input.addEventListener('change', () => {
        clear();
        const file = input.files[0];
        if (!file || !['image/jpeg', 'image/png'].includes(file.type) || file.size < 1 || file.size > 512 * 1024) return;
        objectUrl = URL.createObjectURL(file);
        image.src = objectUrl;
        caption.textContent = 'Selected refund receipt: ' + file.name;
        preview.hidden = false;
    });
    input.form.addEventListener('reset', clear);
    window.addEventListener('pagehide', event => { if (!event.persisted) clear(); });
});
