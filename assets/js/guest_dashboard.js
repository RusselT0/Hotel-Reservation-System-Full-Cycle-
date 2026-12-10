(() => {
    const dialog = document.getElementById('guest-receipt-dialog');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    const frame = dialog.querySelector('iframe');
    const status = dialog.querySelector('[role="status"]');
    let opener;
    let bookingId;

    for (const form of document.querySelectorAll('[data-booking-resume]')) {
        form.querySelector('button').setAttribute('aria-haspopup', 'dialog');
        form.addEventListener('submit', event => {
            opener = event.submitter || form.querySelector('button');
            bookingId = form.elements.resume_booking_id.value;
            frame.hidden = true;
            status.hidden = false;
            status.textContent = 'Loading reservation receipt…';
            dialog.showModal();
            form.target = frame.name;
        });
    }

    frame.addEventListener('load', () => {
        if (!dialog.open) return;
        const receipt = frame.contentDocument;
        if (receipt?.URL === 'about:blank') return;
        const content = receipt?.querySelector('[data-receipt-booking-id]');
        if (content?.dataset.receiptBookingId !== bookingId) {
            frame.hidden = true;
            status.hidden = false;
            status.textContent = 'This receipt could not be opened. Close this window and try again.';
            return;
        }

        receipt.documentElement.classList.add('receipt-in-dashboard');
        // Honor Escape in the embedded receipt, including its own feedback dialogs.
        receipt.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !receipt.querySelector('dialog[open]')) {
                event.preventDefault();
                dialog.close();
            }
        });
        frame.hidden = false;
        status.textContent = '';
        status.hidden = true;
    });

    dialog.addEventListener('close', () => {
        frame.hidden = true;
        frame.src = 'about:blank';
        opener?.form?.removeAttribute('target');
        opener?.focus();
    });
})();
