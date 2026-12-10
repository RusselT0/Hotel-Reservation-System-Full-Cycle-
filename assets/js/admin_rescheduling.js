// Treat Philippine calendar dates as UTC calendar values for preview arithmetic.
// The server independently recalculates and verifies the preview before committing.
function reschedulePreview(arrival, departure, deadline, day) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(day) || day === arrival.slice(0, 10)) return null;
    const parse = value => Date.parse(value.replace(' ', 'T') + 'Z');
    const format = value => new Date(value).toISOString().slice(0, 19).replace('T', ' ');
    const midnight = Date.parse(`${day}T00:00:00Z`);
    const dayMs = 86400000;
    const nights = (Date.parse(departure.slice(0, 10)) - Date.parse(arrival.slice(0, 10))) / dayMs;
    const interval = parse(arrival) - parse(deadline);
    if (!Number.isFinite(midnight) || format(midnight).slice(0, 10) !== day || nights < 1 || !Number.isFinite(nights) || interval < dayMs || interval > 365 * dayMs || interval % dayMs !== 0) return null;

    const newArrival = `${day} ${arrival.slice(11)}`;
    const checkoutDay = format(midnight + nights * dayMs).slice(0, 10);
    if (!/^\d{4}-\d{2}-\d{2}$/.test(checkoutDay)) return null;
    return {
        arrival: newArrival,
        departure: `${checkoutDay} ${departure.slice(11)}`,
        deadline: format(Math.min(parse(deadline), parse(newArrival) - interval))
    };
}

document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('rescheduleForm');
    if (!form) return;

    const checkin = form.elements.new_checkin;
    function updatePreview() {
        const plan = checkin.value >= checkin.min ? reschedulePreview(form.dataset.arrival, form.dataset.departure, form.dataset.deadline, checkin.value) : null;
        document.getElementById('rescheduleArrival').textContent = plan?.arrival ?? 'Choose a date';
        document.getElementById('rescheduleDeparture').textContent = plan?.departure ?? '-';
        document.getElementById('rescheduleDeadline').textContent = plan?.deadline ?? '-';
        form.elements.preview_checkout.value = plan?.departure ?? '';
        form.elements.preview_deadline.value = plan?.deadline ?? '';
        form.elements.reschedule_consent.checked = false;
    }
    checkin.addEventListener('input', updatePreview);
    checkin.addEventListener('change', updatePreview);
    document.getElementById('rescheduleReservation').addEventListener('close', () => {
        form.elements.reschedule_consent.checked = false;
    });
    updatePreview();
});
