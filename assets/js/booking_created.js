
document.addEventListener("DOMContentLoaded", () => {

    const cancellationButton = document.getElementById('bcOpenCancellation');
    const cancellationModal = document.getElementById('bcCancellationModal');
    if (cancellationButton && cancellationModal) {
        cancellationButton.addEventListener('click', () => cancellationModal.showModal());
    }

    // ========================================
    // MODAL ELEMENTS
    // ========================================

    const modal = document.getElementById(
        "bcFeedbackModal"
    );

    const modalTitle = document.getElementById(
        "bcModalTitle"
    );

    const modalMessage = document.getElementById(
        "bcModalMessage"
    );

    if (!modal || !modalTitle || !modalMessage) {
        return;
    }

    let invalidField = null;

    // ========================================
    // REUSABLE MODAL FUNCTION
    // ========================================

    function showModal(title, message, type = "error") {

        modalTitle.textContent = title;
        modalMessage.textContent = message;

        const icon = modal.querySelector(".bc-modal-icon");

        if (icon) {
            icon.classList.toggle(
                "bc-modal-success",
                type === "success"
            );

            icon.classList.toggle(
                "bc-modal-error",
                type !== "success"
            );

            icon.textContent =
                type === "success" ? "✓" : "!";
        }

        if (!modal.open) {
            modal.showModal();
        }
    }

    // ========================================
    // SHOW SERVER-SIDE FEEDBACK
    // ========================================

    if (modal.dataset.autoOpen === "true") {
        modal.showModal();
    }

    // ========================================
    // PAYMENT FORM VALIDATION
    // ========================================

    const paymentForm = document.getElementById(
        "bcPaymentForm"
    );

    if (paymentForm) {

        paymentForm.noValidate = true;

        const method = document.getElementById('bcPaymentMethod');
        const digital = document.getElementById('bcDigitalPaymentFields');
        const cash = document.getElementById('bcCashInstructions');
        const updateMethod = () => {
            const isCash = method.selectedOptions[0]?.dataset.online === 'false';
            digital.hidden = isCash;
            cash.hidden = !isCash;
            digital.querySelectorAll('input, button').forEach(control => {
                control.disabled = isCash;
            });
        };
        method.addEventListener('change', updateMethod);
        updateMethod();

        paymentForm.addEventListener("submit", (event) => {

            if (method.selectedOptions[0]?.dataset.online === 'false') {
                event.preventDefault();
                showModal('Cash Payment', 'Cash payments must be recorded by hotel staff at reception.');
                return;
            }

            if (paymentForm.checkValidity()) {
                return;
            }

            event.preventDefault();

            const firstInvalid = paymentForm.querySelector(
                ":invalid"
            );

            if (!firstInvalid) {
                return;
            }

            invalidField = firstInvalid;

            let message = firstInvalid.validationMessage;

            if (firstInvalid.name === "payment_method_id") {

                message =
                    "Please select a payment method.";

            } else if (firstInvalid.name === "reference_no") {

                if (firstInvalid.validity.valueMissing) {

                    message =
                        "Please enter a transaction reference number.";

                } else {

                    message =
                        "Please enter a valid transaction reference " +
                        "containing 6 to 40 letters, numbers, " +
                        "spaces, or hyphens.";

                }
            }

            if (firstInvalid.name === 'receipt') message = 'Please upload your payment receipt screenshot.';
            if (firstInvalid.name === 'demo_acknowledged') message = 'Please acknowledge the classroom demonstration payment notice.';

            showModal(
                "Validation Error",
                message
            );

        });

    }

    const qrModal = document.getElementById('bcPaymentQrModal');
    if (qrModal) {
        const qrTitle = document.getElementById('bcPaymentQrTitle');
        const qrAmount = document.getElementById('bcPaymentQrAmount');
        let qrTrigger = null;

        document.querySelectorAll('[data-payment-qr-for]').forEach(button => {
            const select = document.getElementById(button.dataset.paymentQrFor);
            if (!select) return;
            const isOnline = () => select.selectedOptions[0]?.dataset.online === 'true';
            const openQr = trigger => {
                if (!isOnline() || qrModal.open) return;
                qrTrigger = trigger;
                qrTitle.textContent = select.selectedOptions[0].textContent.trim() + ' payment QR preview';
                qrAmount.textContent = 'Simulated amount: PHP ' + select.dataset.qrAmount;
                qrModal.showModal();
            };
            const updateQrButton = () => {
                button.hidden = !isOnline();
            };
            select.addEventListener('change', () => {
                updateQrButton();
                if (isOnline()) openQr(select);
            });
            button.addEventListener('click', () => openQr(button));
            updateQrButton();
        });
        qrModal.addEventListener('close', () => {
            qrTrigger?.focus();
            qrTrigger = null;
        });
    }

    // ========================================
    // Show a local preview of the selected receipt without uploading it.
    document.querySelectorAll('.bc-payment-form input[type="file"][name="receipt"]').forEach(input => {
        const preview = document.createElement('div');
        preview.className = 'bc-receipt-preview';
        preview.hidden = true;
        const image = document.createElement('img');
        image.alt = 'Selected payment receipt preview';
        const caption = document.createElement('p');
        caption.setAttribute('role', 'status');
        preview.append(image, caption);
        input.after(preview);
        let objectUrl = null;
        function clearPreview() {
            if (objectUrl) URL.revokeObjectURL(objectUrl);
            objectUrl = null;
            image.removeAttribute('src');
            caption.textContent = '';
            preview.hidden = true;
        }
        input.addEventListener('change', () => {
            clearPreview();
            const file = input.files[0];
            if (!file) return;
            if (!['image/jpeg','image/png'].includes(file.type) || file.size < 1 || file.size > 512 * 1024) {
                input.value = '';
                invalidField = input;
                showModal('Invalid receipt', 'Choose a JPG or PNG image no larger than 512 KB.');
                return;
            }
            objectUrl = URL.createObjectURL(file);
            image.src = objectUrl;
            caption.textContent = 'Selected receipt: ' + file.name;
            preview.hidden = false;
        });
        window.addEventListener('pagehide', event => { if (!event.persisted) clearPreview(); });
    });
    document.querySelectorAll('.bc-payment-form[enctype="multipart/form-data"]').forEach(form => {
        const button = form.querySelector('button[type="submit"]');
        const originalLabel = button?.textContent.trim();
        window.addEventListener('pageshow', event => {
            if (event.persisted && button) { button.disabled = false; button.textContent = originalLabel; }
        });
        form.addEventListener('submit', event => {
            if (event.defaultPrevented) return;
            const submit = form.querySelector('button[type="submit"]');
            if (submit) {
                if (submit.disabled) { event.preventDefault(); return; }
                submit.disabled = true;
                submit.textContent = 'Submitting receipt...';
            }
        });
    });

    // RETURN FOCUS TO INVALID FIELD
    // ========================================

    modal.addEventListener("close", () => {

        if (invalidField) {

            invalidField.focus();
            invalidField = null;

        }

    });

});
