
document.addEventListener("DOMContentLoaded", () => {

    const form = document.getElementById("availabilityForm");

    const modal = document.getElementById("availabilityErrorModal");

    const errorMessage = document.getElementById("availabilityErrorMessage");

    const closeButton = document.getElementById("closeAvailabilityError");

    if (!form || !modal || !errorMessage || !closeButton) return;
    const submitButton = form.querySelector('button[type="submit"]');
    const facilityInput = form.elements.facility;
    const guestsInput = form.elements.guests;
    function syncGuestLimit() {
        const max = facilityInput.selectedOptions[0]?.dataset.maxGuests;
        if (max) guestsInput.max = max;
        else guestsInput.removeAttribute('max');
    }
    facilityInput.addEventListener('change', syncGuestLimit);
    syncGuestLimit();


    const originalLabel = submitButton.innerHTML;
    let invalidField = null;
    let searchFeedback = false;
    // Display validation modal
    function showError(message, field = null) {
        invalidField = field;
        searchFeedback = true;

        errorMessage.textContent = message;

        if (!modal.open) {
            modal.showModal();
        }

    }


    // Close validation modal
    closeButton.addEventListener("click", () => {
        modal.close();
    });


    modal.addEventListener("close", () => {
        if (searchFeedback) (invalidField || submitButton).focus();
        searchFeedback = false;
        invalidField = null;
    });

    // Handle Check Availability
    form.addEventListener("submit", async (event) => {

        event.preventDefault();
        if (submitButton.disabled) return;

        const formData = new FormData(form);

        const checkin = formData.get("checkin");
        const checkout = formData.get("checkout");
        const facility = formData.get("facility");
        const guests = formData.get("guests");


        // STEP 1: Check empty fields
        if (!checkin || !checkout || !facility || !guests) {

            showError("Please complete all required fields.", Array.from(form.elements).find(element => element.required && !element.value));
            return;

        }


        // STEP 2: Check guest count
        if (!Number.isInteger(Number(guests)) || Number(guests) < 1) {

            showError("Please enter a valid number of guests.", form.elements.guests);
            return;

        }

        if (guestsInput.max && Number(guests) > Number(guestsInput.max)) {
            showError("Maximum capacity for the selected room type is " + guestsInput.max + " guests.", guestsInput);
            return;
        }


        // STEP 3: Send data to PHP for validation
        submitButton.disabled = true;
        submitButton.textContent = "Checking availability...";
        form.setAttribute("aria-busy", "true");

        try {

            const response = await fetch(
                new URL("../actions/check_availability.php", form.action),
                {
                    method: "POST",
                    body: formData
                }
            );

            const data = await response.json();


            // STEP 4: Display backend validation errors
            if (!response.ok || !data.success) {

                showError(
                    data.message || "Unable to check availability."
                );

                return;

            }


            // Open results even when only other room types may be available.
            const searchParams = new URLSearchParams();

            searchParams.set("checkin", checkin);
            searchParams.set("checkout", checkout);
            searchParams.set("facility", facility);
            searchParams.set("guests", guests);

            const redirectURL = new URL(form.action);

            redirectURL.search = searchParams.toString();

            window.location.href = redirectURL.href;

        } catch (error) {

            console.error("Availability error:", error);

            showError(
                "Unable to process your request. Please try again."
            );

        } finally {

            submitButton.disabled = false;
            submitButton.innerHTML = originalLabel;
            form.removeAttribute("aria-busy");

        }

    });

});
