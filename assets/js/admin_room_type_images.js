document.querySelectorAll('[data-room-image-input]').forEach(input => {
    const preview = document.getElementById(input.dataset.roomImageInput);
    const field = input.closest('.room-photo-field');
    const cta = field?.querySelector('[data-room-photo-cta]');
    const note = field?.querySelector('[data-room-photo-name]');
    const savedImage = preview.src;
    const savedNote = note?.textContent;
    const savedCta = cta?.textContent;
    let objectUrl;
    input.addEventListener('change', () => {
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = undefined;
        const file = input.files[0];
        const valid = file && ['image/jpeg', 'image/png', 'image/webp'].includes(file.type) && file.size <= 2 * 1024 * 1024;
        if (valid) objectUrl = URL.createObjectURL(file);
        preview.src = objectUrl || savedImage;
        field?.classList.toggle('has-photo', Boolean(valid));
        if (note) note.textContent = valid ? 'Selected: ' + file.name : (file ? 'Use a JPG, PNG or WebP image up to 2 MB.' : savedNote);
        if (cta) cta.textContent = valid ? 'Change photo' : savedCta;
    });
});
