
document.addEventListener("DOMContentLoaded", () => {

    // ========================================
    // MODAL ELEMENTS
    // ========================================

    const modal = document.getElementById(
        "bookingFeedbackModal"
    );

    const modalTitle = document.getElementById(
        "bkModalTitle"
    );

    const modalMessage = document.getElementById(
        "bkModalMessage"
    );

    if (!modal || !modalTitle || !modalMessage) {
        return;
    }

    let invalidField = null;

    // ========================================
    // REUSABLE FUNCTION TO SHOW MESSAGES
    // ========================================

    function showBookingModal(title, message) {

        modalTitle.textContent = title;
        modalMessage.textContent = message;

        if (!modal.open) {
            modal.showModal();
        }
    }

    // ========================================
    // SHOW SERVER-SIDE PHP ERRORS
    // ========================================

    if (modal.dataset.autoOpen === "true") {
        modal.showModal();
    }

    // ========================================
    // VALIDATE GUEST INFORMATION FORM
    // ========================================

    const bookingForm = document.querySelector(
        ".bk-form"
    );

    if (bookingForm) {

        // Let our modal handle browser validation
        bookingForm.noValidate = true;
        const links = [...bookingForm.querySelectorAll(".bk-progress a")];
        function markSection(section) {
            links.forEach(link => {
                if (link.hash === "#" + section.id) link.setAttribute("aria-current", "location");
                else link.removeAttribute("aria-current");
            });
        }
        links.forEach(link => link.addEventListener("click", () => {
            const section = document.getElementById(link.hash.slice(1));
            if (section) {
                markSection(section);
                const disclosure = section.id === "bkAddons" ? section.querySelector("details") : null;
                if (disclosure) disclosure.open = true;
                (disclosure?.querySelector("summary") || section).focus({preventScroll: true});
            }
        }));
        bookingForm.addEventListener("focusin", event => {
            const section = event.target.closest(".bk-panel[id]");
            if (section) markSection(section);
        });

        const preview = document.getElementById("bkLivePreview");
        const quantities = [...bookingForm.querySelectorAll("input[data-price-cents]")];
        const addonCount = document.getElementById("bkAddonCount");
        function updateAddonCount() {
            if (!addonCount) return;
            const total = quantities.reduce((sum, input) => sum + (Number(input.value) || 0), 0);
            addonCount.textContent = quantities.every(input => input.validity.valid)
                ? total + (total === 1 ? " item selected" : " items selected")
                : "Check item quantities";
        }
        quantities.forEach(input => input.addEventListener("input", updateAddonCount));
        updateAddonCount();
        const base = Number(bookingForm.dataset.baseCents);
        const deposit = Number(bookingForm.dataset.depositPercent);
        const money = cents => new Intl.NumberFormat("en-PH", {style:"currency",currency:"PHP"}).format(cents/100);
        if (preview && bookingForm.dataset.baseCents !== "" && Number.isSafeInteger(base)) {
            const announcement = preview.querySelector(".bk-preview-announcement");
            let announcementTimer;
            function updatePreview(announce = false) {
                let addons = 0;
                for (const input of quantities) {
                    const quantity = Number(input.value);
                    if (!input.value || !Number.isInteger(quantity) || quantity < 0 || quantity > 10) {
                        preview.hidden = true;
                        document.getElementById("bkPreviewFallback").hidden = false;
                        return;
                    }
                    addons += quantity * Number(input.dataset.priceCents);
                }
                const total = base + addons;
                preview.querySelector("[data-preview-addons]").textContent = money(addons);
                preview.querySelector("[data-preview-total]").textContent = money(total);
                const showDeposit = deposit > 0 && deposit <= 100;
                preview.querySelector("[data-preview-deposit-row]").hidden = !showDeposit;
                if (showDeposit) preview.querySelector("[data-preview-deposit]").textContent = money(Math.round(total * (deposit/100)));
                preview.hidden = false;
                document.getElementById("bkPreviewFallback").hidden = true;
                clearTimeout(announcementTimer);
                if (announce) announcementTimer = setTimeout(() => { announcement.textContent = "Estimated booking total " + money(total); }, 250);
            }
            for (const input of quantities) {
                const control = document.createElement("div");
                control.className = "bk-quantity-control";
                const decrease = document.createElement("button");
                const increase = document.createElement("button");
                for (const [button, label, delta] of [[decrease,"Decrease",-1],[increase,"Increase",1]]) {
                    button.type = "button";
                    button.textContent = delta < 0 ? "−" : "+";
                    button.setAttribute("aria-label", label + " " + input.dataset.addonName + " quantity");
                    button.addEventListener("click", () => {
                        const value = Number(input.value);
                        input.value = String(Math.max(0, Math.min(10, (Number.isFinite(value) ? Math.trunc(value) : 0) + delta)));
                        input.dispatchEvent(new Event("input",{bubbles:true}));
                    });
                }
                input.before(control);
                control.append(decrease,input,increase);
                input.addEventListener("input", () => updatePreview(true));
            }
            updatePreview();
        }

        const submitButton = bookingForm.querySelector("button[type=submit]");
        const originalLabel = submitButton?.textContent.trim();
        window.addEventListener("pageshow", event => {
            if (event.persisted && submitButton) { submitButton.disabled = false; submitButton.textContent = originalLabel; }
        });
        bookingForm.addEventListener("submit", (event) => {
            if (submitButton?.disabled) { event.preventDefault(); return; }

            if (bookingForm.checkValidity()) {
                const submit = submitButton;
                if (submit) { submit.disabled = true; submit.textContent = "Reviewing reservation..."; }
                return;
            }

            // Stop submission if invalid
            event.preventDefault();

            const firstInvalid = bookingForm.querySelector(
                ":invalid"
            );

            if (!firstInvalid) {
                return;
            }

            invalidField = firstInvalid;

            let errorMessage = firstInvalid.validationMessage;

            // Required checkboxes
            if (firstInvalid.name === "confirm_adult") {

                errorMessage =
                    "Please confirm the guest is at least 18 years old.";

            }

            else if (firstInvalid.name === "accept_terms") {

                errorMessage =
                    "Please accept the booking terms and conditions.";

            }

            // Required text fields
            else if (firstInvalid.validity.valueMissing) {

                const label = firstInvalid.labels?.[0];

                const fieldName = label
                    ? label.textContent.trim()
                    : "required field";

                errorMessage =
                    "Please complete the " + fieldName + ".";

            }

            // Invalid email format
            else if (firstInvalid.validity.typeMismatch) {

                errorMessage =
                    "Please enter a valid email address.";

            }

            // Invalid add-on quantity
            else if (
                firstInvalid.validity.rangeOverflow ||
                firstInvalid.validity.rangeUnderflow
            ) {

                errorMessage =
                    "Please enter an add-on quantity between 0 and 10.";

            }

            showBookingModal(
                "Validation Error",
                errorMessage
            );

        });

    }

    // ========================================
    const reviewForm = document.querySelector('form[action="../actions/save_pending_booking.php"]');
    if (reviewForm && reviewForm !== bookingForm) {
        const button = reviewForm.querySelector('button[type="submit"]');
        if (button) {
            const label = button.textContent.trim();
            reviewForm.addEventListener('submit', event => {
                if (button.disabled) { event.preventDefault(); return; }
                button.disabled = true;
                button.textContent = 'Submitting reservation...';
            });
            window.addEventListener('pageshow', event => {
                if (event.persisted) { button.disabled = false; button.textContent = label; }
            });
        }
    }

    // RETURN FOCUS TO INVALID INPUT
    // ========================================

    modal.addEventListener("close", () => {

        if (invalidField) {

            const disclosure = invalidField.closest(".bk-addons-disclosure");
            if (disclosure) disclosure.open = true;
            invalidField.focus();
            invalidField = null;

        }

    });

});
