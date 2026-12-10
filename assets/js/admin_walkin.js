// Walk-in form: live estimate preview. The server recalculates and validates the real total.
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('walkin-form');
    if (!form) return;
    const findGuest = document.getElementById('walkin-find-guest');
    const lookupFeedback = document.getElementById('walkin-lookup-feedback');
    const email = form.elements.email;
    let lookupVersion = 0;
    let filled = null;
    function lookupMessage(message) {
        lookupFeedback.querySelector('p').textContent = message;
        lookupFeedback.showModal();
    }
    function clearConfirmations(identity = false, stay = false) {
        form.elements.confirmed.checked = false;
        if (identity) {
            form.elements.adult.checked = false;
            form.elements.update_phone.checked = false;
        }
        if (identity || stay) form.elements.terms.checked = false;
    }
    function clearLookup() {
        if (filled) {
            for (const field of ['first', 'last', 'phone']) form.elements[field].value = '';
        }
        filled = null;
        form.elements.update_phone.checked = false;
    }
    email.addEventListener('input', () => {
        lookupVersion++;
        clearLookup();
        clearConfirmations(true);
    });
    findGuest.addEventListener('click', async () => {
        if (!email.value.trim() || !email.validity.valid) {
            lookupMessage('Enter a valid email address.');
            return;
        }
        const version = ++lookupVersion;
        findGuest.disabled = true;
        try {
            const response = await fetch('walkin.php', {
                method: 'POST',
                body: new URLSearchParams({
                    action: 'find_guest',
                    email: email.value.trim(),
                    auth_token: form.elements.auth_token.value
                })
            });
            const result = await response.json();
            if (version !== lookupVersion) return;
            if (!response.ok) throw new Error(result.message || 'Unable to find guest.');
            clearLookup();
            if (result.guest) {
                clearConfirmations(true);
                filled = result.guest;
                for (const field of ['first', 'last', 'phone']) form.elements[field].value = filled[field];
                lookupMessage('Returning guest found. Confirm the identity and contact information.');
            } else {
                lookupMessage('No matching guest found. Enter the new guest details.');
            }
        } catch (error) {
            if (version === lookupVersion) lookupMessage(error.message || 'Unable to find guest.');
        } finally {
            findGuest.disabled = false;
        }
    });
    const estimate = document.getElementById('walkin-estimate');
    const lines = document.getElementById('walkin-lines');
    const addonsEmpty = document.getElementById('walkin-addons-empty');
    const guestHint = document.getElementById('walkin-guest-hint');
    const useEstimate = document.getElementById('walkin-use-estimate');
    const amount = form.elements.amount;
    const referenceField = document.getElementById('walkin-reference-field');
    const peso = value => value.toLocaleString('en-PH', { style: 'currency', currency: 'PHP' });
    let total = 0;

    function row(label, value) {
        const dt = document.createElement('dt'); dt.textContent = label;
        const dd = document.createElement('dd'); dd.textContent = value;
        lines.append(dt, dd);
    }

    function update() {
        const room = form.elements.room_id.selectedOptions[0];
        let addonTotal = 0, visibleAddons = 0, invalidQuantity = false;
        const addonRows = [];
        form.querySelectorAll('[data-addon-types]').forEach(label => {
            const input = label.querySelector('input');
            const available = Boolean(room.value) && label.dataset.addonTypes.split(',').includes(room.dataset.type);
            label.hidden = !available;
            input.disabled = !available;
            if (!available) { input.value = '0'; return; }
            visibleAddons++;
            const qty = Number(input.value);
            if (!Number.isInteger(qty) || qty < 0 || qty > 10) invalidQuantity = true;
            const cost = Number(input.dataset.addonPrice) * qty;
            addonTotal += cost;
            label.classList.toggle('is-selected', qty > 0);
            if (qty > 0) addonRows.push([input.dataset.addonName + ' × ' + qty, cost]);
        });
        addonsEmpty.hidden = visibleAddons > 0;
        addonsEmpty.textContent = room.value ? 'No add-ons are offered for this room type.' : 'Choose a room to see eligible add-ons.';

        if (room.value) {
            const extra = Number(room.dataset.included);
            guestHint.textContent = 'Up to ' + room.dataset.max + ' guests. ' + extra + ' included in the rate' + (Number(room.dataset.fee) > 0 ? ', then ' + peso(Number(room.dataset.fee)) + ' per extra guest.' : '.');
            form.elements.guests.max = room.dataset.max;
        } else {
            guestHint.textContent = 'Choose a room to see its capacity.';
            form.elements.guests.removeAttribute('max');
        }

        const nights = (Date.parse(form.elements.checkout.value) - Date.parse(form.elements.day.value)) / 86400000;
        const guests = Number(form.elements.guests.value);
        lines.replaceChildren();
        if (!room.value || !Number.isInteger(nights) || nights < 1 || !Number.isInteger(guests) || guests < 1 || guests > Number(room.dataset.max) || invalidQuantity) {
            total = 0;
            lines.hidden = true;
            estimate.textContent = 'Select a room, checkout date, valid guest count and add-on quantities (0–10) to estimate the total.';
            estimate.classList.remove('has-total');
            useEstimate.disabled = true;
            return;
        }
        const extraGuests = Math.max(0, guests - Number(room.dataset.included));
        const roomCharge = Number(room.dataset.rate) * nights;
        const extraCharge = Number(room.dataset.fee) * extraGuests;
        total = roomCharge + extraCharge + addonTotal;

        row(room.dataset.label, '');
        row(nights + (nights === 1 ? ' night' : ' nights') + ' × ' + peso(Number(room.dataset.rate)), peso(roomCharge));
        if (extraGuests > 0) row(extraGuests + ' extra ' + (extraGuests === 1 ? 'guest' : 'guests'), peso(extraCharge));
        addonRows.forEach(([label, cost]) => row(label, peso(cost)));
        lines.hidden = false;

        estimate.textContent = 'Estimated full payment: ' + peso(total);
        estimate.classList.add('has-total');
        estimate.animate?.([{ opacity: .4, transform: 'translateY(2px)' }, { opacity: 1, transform: 'none' }], { duration: 180, easing: 'ease-out' });
        useEstimate.disabled = false;
    }

    function syncReference() {
        const method = form.elements.method_id.selectedOptions[0]?.dataset.method || '';
        const cash = method === 'Cash';
        referenceField.hidden = cash;
        if (cash) form.elements.reference.value = '';
    }

    useEstimate.addEventListener('click', () => {
        if (!total) return;
        amount.value = total.toFixed(2);
        clearConfirmations();
        amount.focus();
    });
    form.addEventListener('input', event => {
        const field = event.target.name || '';
        if (['first','last','email','phone'].includes(field)) clearConfirmations(true);
        else if (['room_id','checkout','guests'].includes(field) || field.startsWith('addons[')) clearConfirmations(false, true);
        else if (['method_id','amount','reference'].includes(field)) clearConfirmations();
        update();
    });
    form.elements.method_id.addEventListener('change', syncReference);
    update();
    syncReference();
});
