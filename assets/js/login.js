
document.addEventListener("DOMContentLoaded", () => {

    const form =
        document.getElementById("loginForm") ||
        document.getElementById("registerForm") ||
        document.getElementById("activateForm") ||
        document.getElementById("trackingForm");

    const password = document.getElementById("password");

    const modal = document.getElementById("loginFeedbackModal");
    const modalTitle = document.getElementById("authModalTitle");
    const modalMessage = document.getElementById("authModalMessage");

    const modalIcon = modal.querySelector(".auth-modal-icon");

    let invalidField = null;

    // ========================================
    // FEEDBACK MODAL
    // ========================================

    function showFeedback(title, message) {

        modalTitle.textContent = title;
        modalMessage.textContent = message;
        modalIcon.textContent = "!";
        modalIcon.classList.remove("is-success");

        if (!modal.open) {
            modal.showModal();
        }
    }

    // Display server-side messages
    if (modal.dataset.autoOpen === "true") {
        modal.showModal();
    }

    // ========================================
    // FORM VALIDATION
    // ========================================

    form?.addEventListener("submit", (event) => {

        if (event.submitter?.value === 'request_code' && event.submitter.name === 'action') {
            const email = form.elements.email;
            if (!email.checkValidity()) {
                event.preventDefault();
                invalidField = email;
                showFeedback("Validation Error", "Enter a valid booking email.");
            }
            return;
        }

        if (!form.checkValidity()) {

            event.preventDefault();

            invalidField = form.querySelector(":invalid");

            showFeedback(
                "Validation Error",
                invalidField.name === "accept_terms"
                    ? "Please agree to the Terms and Conditions."
                    : invalidField.validationMessage
            );

            return;
        }

        const confirmPassword =
            document.getElementById("confirm_password");

        if (
            confirmPassword &&
            password.value !== confirmPassword.value
        ) {

            event.preventDefault();
            invalidField = confirmPassword;

            showFeedback(
                "Validation Error",
                "Passwords do not match."
            );

            return;
        }

        // Valid forms continue to PHP normally.

    });

    // Return focus to the invalid field
    modal.addEventListener("close", () => {

        if (invalidField) {

            invalidField.focus();
            invalidField = null;

        }

    });

});
