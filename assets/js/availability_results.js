// Refresh restored browser-history pages rather than showing stale room cards.
window.addEventListener("pageshow", event => {
    if (event.persisted) window.location.reload();
});

document.addEventListener("DOMContentLoaded", async () => {

    const resultsContainer = document.getElementById(
        "availabilityResults"
    );

    const availabilityCount = document.getElementById(
        "availabilityCount"
    );

    if (!resultsContainer || !availabilityCount) return;
    const filterForm = document.getElementById("availabilityFilters");
    const filterFields = document.getElementById("availabilityFilterFields");
    // Get search values from the URL
    const params = new URLSearchParams(window.location.search);

    const formData = new URLSearchParams();

    const fields = ["checkin", "checkout", "facility", "guests"];

    fields.forEach(field => {
        formData.set(field, params.get(field) ?? "");
    });


    formData.set("include_other_types", "1");

    // Format prices into Philippine pesos
    function formatPrice(amount) {
        return new Intl.NumberFormat("en-PH", {
            style: "currency",
            currency: "PHP",
            minimumFractionDigits: 2
        }).format(Number(amount));
    }

    function showResultsError(message, field = null) {
        const modal = document.getElementById("availabilityErrorModal");
        document.getElementById("availabilityErrorMessage").textContent = message;

        if (field) modal.addEventListener("close", () => field.focus(), {once:true});
        if (!modal.open) {
            modal.showModal();
        }
    }

    // Create an individual room card
    function createRoomCard(room, data) {

        const card = document.createElement("article");
        card.className = "avp-room-card";

        // ROOM IMAGE
        const image = document.createElement("img");
        image.className = "avp-room-image";
        image.src = data.image_path ? "../" + data.image_path : "../assets/images/hero.webp";
        image.alt = `${data.room_type} - ${room.room_Code}`;
        image.loading = "lazy";

        // ROOM DETAILS
        const details = document.createElement("div");
        details.className = "avp-room-details";

        const title = document.createElement("h2");
        title.textContent = room.room_Code;

        const roomType = document.createElement("p");
        roomType.textContent = data.room_type;

        if (room.floor_Number != null) {
            roomType.textContent += ` • Floor ${room.floor_Number}`;
        }

        const status = document.createElement("p");
        status.className = "avp-available-text";
        status.textContent = "✓ Available for selected dates";

        const capacity = document.createElement("p");
        capacity.textContent =
            `${data.included_guests} included guests • ` +
            `Maximum ${data.max_guests} guests`;

        details.append(title, roomType, status, capacity);

        // Bed configuration and amenities come from each room type.
        if (data.beds?.length) {
            const beds = document.createElement("p");
            beds.textContent = "Beds: " + data.beds.map(bed =>
                `${bed.quantity} × ${bed.type}`
            ).join(", ");
            details.append(beds);
        }

        if (data.features?.length) {
            const featureDisclosure = document.createElement("details");
            featureDisclosure.className = "avp-room-amenities";
            const featuresLabel = document.createElement("summary");
            featuresLabel.className = "avp-features-label";
            featuresLabel.textContent = "Amenities (" + data.features.length + ")";

            const features = document.createElement("ul");
            features.className = "avp-room-features";

            data.features.forEach(feature => {
                const item = document.createElement("li");
                item.textContent = feature;
                features.append(item);
            });

            featureDisclosure.append(featuresLabel, features);
            details.appendChild(featureDisclosure);
        }

        if (data.max_guests > data.included_guests) {
            const fee = document.createElement("p");
            fee.className = "avp-extra-fee";
            fee.textContent = Number(data.extra_person_fee) > 0
                ? `${formatPrice(data.extra_person_fee)} per additional guest (one-time per reservation).`
                : "No extra fee for additional guests within capacity.";
            details.append(fee);
        }

        // PRICE SECTION
        const priceSection = document.createElement("div");
        priceSection.className = "avp-room-price";

        const priceLabel = document.createElement("span");
        priceLabel.className = "avp-price-label";
        priceLabel.textContent = "Base rate per night";

        const price = document.createElement("strong");
        price.className = "avp-price";
        price.textContent = formatPrice(data.nightly_rate);

        // BOOK NOW BUTTON
        
        const bookButton = document.createElement("button");

        bookButton.type = "button";
        bookButton.className = "avp-book-btn";
        bookButton.textContent = "Book Now";
        bookButton.setAttribute("aria-label", "Book " + room.room_Code);

        // Redirect to the booking page
        bookButton.addEventListener("click", () => {

            const params = new URLSearchParams({
                room_id: room.room_ID,
                checkin: data.checkin,
                checkout: data.checkout,
                guests: data.guests
            });

            bookButton.disabled = true;
            bookButton.textContent = "Opening reservation...";
            window.location.href =
                "booking.php?" + params.toString();

        });

        priceSection.append(priceLabel, price, bookButton);

        // COMPLETE CARD
        card.append(image, details, priceSection);

        return card;
    }

    function renderRooms(rooms, search, scope, total) {
        resultsContainer.replaceChildren();
        const count = rooms.length;
        const noun = count === 1 ? "room" : "rooms";
        availabilityCount.textContent = scope === "filters"
            ? count + " of " + total + " available rooms match your filters"
            : count + " " + noun + (scope === "selected"
                ? " available for your selected room type"
                : " available across all room types");

        if (!count) {
            const message = document.createElement("p");
            message.textContent = scope === "filters"
                ? "No rooms match these filters. Adjust or clear your filters."
                : "No rooms are available for the selected dates and guest count. Try different dates.";
            resultsContainer.appendChild(message);
            return;
        }
        rooms.forEach(({ room, type }) => {
            resultsContainer.appendChild(createRoomCard(room, { ...search, ...type }));
        });
    }

    function enableFilters(data, allRooms, initialRooms, initialScope) {
        if (!filterForm || !filterFields || !allRooms.length) return;
        const floor = document.getElementById("filterFloor");
        if (allRooms.some(({ room }) => room.floor_Number === null)) {
            const option = document.createElement("option");
            option.value = "unassigned";
            option.textContent = "No assigned floor";
            floor.appendChild(option);
        }
        filterFields.disabled = false;
        const featureCount = document.getElementById("filterFeatureCount");
        function updateFeatureCount() {
            const selected = filterForm.querySelectorAll('input[name="features[]"]:checked').length;
            if (featureCount) featureCount.textContent = selected ? "(" + selected + " selected)" : "";
        }
        filterForm.addEventListener("change", updateFeatureCount);
        updateFeatureCount();

        filterForm.addEventListener("submit", event => {
            event.preventDefault();
            const min = filterForm.elements.min_price;
            const max = filterForm.elements.max_price;
            const capacity = filterForm.elements.capacity;
            const invalidField = [min,max,capacity].find(input => !input.validity.valid);
            if (invalidField) {
                const message = invalidField === capacity
                    ? "Enter a whole-number guest capacity between " + capacity.min + " and " + capacity.max + "."
                    : "Enter a nightly price between " + formatPrice(invalidField.min) + " and " + formatPrice(invalidField.max) + " with at most two decimal places.";
                showResultsError(message, invalidField);
                return;
            }
            const minPrice = min.value === "" ? 0 : Number(min.value);
            const maxPrice = max.value === "" ? Infinity : Number(max.value);
            if (minPrice > maxPrice) {
                showResultsError("The minimum price must not exceed the maximum price.", min);
                return;
            }
            const minimumCapacity = capacity.value === "" ? 0 : Number(capacity.value);
            const features = [...filterForm.querySelectorAll('input[name="features[]"]:checked')].map(input => input.value);
            const matching = allRooms.filter(({ room, type }) => {
                const rate = Number(type.nightly_rate);
                return rate >= minPrice && rate <= maxPrice
                    && Number(type.max_guests) >= minimumCapacity
                    && features.every(feature => type.features.includes(feature))
                    && (floor.value === ""
                        || (floor.value === "unassigned" && room.floor_Number === null)
                        || (room.floor_Number !== null && String(room.floor_Number) === floor.value));
            });
            renderRooms(matching, data, "filters", allRooms.length);
        });
        filterForm.addEventListener("reset", () => {
            if (featureCount) featureCount.textContent = "";
            renderRooms(initialRooms, data, initialScope, allRooms.length);
        });
    }

    // Opened without a search: invite one instead of reporting an error.
    if (fields.every(field => !params.get(field))) {
        availabilityCount.textContent = "Choose your dates to see available rooms";
        const prompt = document.createElement("p");
        prompt.className = "avp-search-prompt";
        prompt.textContent = "Pick check-in and checkout dates, a room type and the number of guests above, then select Check Availability.";
        resultsContainer.replaceChildren(prompt);
        resultsContainer.setAttribute("aria-busy", "false");
        return;
    }

    try {

        // Send search values to the existing PHP backend
        const response = await fetch("../actions/check_availability.php", {
            method: "POST",
            cache: "no-store",
            body: formData
        });

        const data = await response.json();

        resultsContainer.replaceChildren();

        // Display backend errors
        if (!response.ok || !data.success) {
            availabilityCount.textContent =
                "Unable to load results";

            showResultsError(data.message || "Please try another search.");

            return;
        }

        const allRooms = data.room_types.flatMap(type => type.rooms.map(room => ({ room, type })));
        const selectedRooms = allRooms.filter(({ type }) => type.room_type_id === Number(params.get("facility")));
        const initialScope = selectedRooms.length ? "selected" : "all";
        const initialRooms = selectedRooms.length ? selectedRooms : allRooms;
        renderRooms(initialRooms, data, initialScope, allRooms.length);
        enableFilters(data, allRooms, initialRooms, initialScope);

    } catch (error) {

        console.error("Availability results error:", error);

        availabilityCount.textContent =
            "Unable to load availability";

        resultsContainer.replaceChildren();
        showResultsError("Something went wrong while loading the rooms.");

    } finally { resultsContainer.setAttribute("aria-busy", "false"); }

});
