document.addEventListener('DOMContentLoaded', () => {
    const refresh = document.querySelector('[data-reservation-revision]');
    if (!refresh) return;
    const endpoint = refresh.dataset.revisionUrl;
    const initial = refresh.dataset.reservationRevision;
    const notice = document.querySelector("[data-reservation-update-status]");
    let dirty = false;
    let busy = false;
    let ended = false;
    let changed = false;
    let reopen = false;

    document.addEventListener('input', event => {
        if (event.target.closest('form') && event.target.matches('input:not([type=hidden]), textarea, select')) dirty = true;
    });
    document.addEventListener('change', event => {
        if (event.target.closest('form') && event.target.matches('input:not([type=hidden]), textarea, select')) dirty = true;
    });
    refresh.addEventListener('click', () => {
        if (reopen) window.location.href = '../pages/track_reservation.php';
        else window.location.reload();
    });

    async function check() {
        if (busy || ended || document.hidden) return;
        busy = true;
        try {
            const response = await fetch(endpoint, {cache: 'no-store', credentials: 'same-origin'});
            if ([403, 409].includes(response.status)) {
                ended = true;
                reopen = true;
                refresh.textContent = 'Reopen your reservation';
                refresh.hidden = false;
                if (notice) notice.textContent = "Reservation access changed. Reopen your reservation.";
                return;
            }
            if (!response.ok) return;
            const data = await response.json();
            if (data.revision !== initial) changed = true;
            if (!changed) return;
            // An automatic reload must preserve unsent form entries and open feedback dialogs.
            if (dirty || document.querySelector('dialog[open]') || (notice && document.activeElement?.matches('a, button, input, select, textarea, summary'))) {
                refresh.textContent = dirty ? 'Refresh reservation (discard unsent entries)' : 'View updated reservation';
                refresh.hidden = false;
                if (notice && !notice.textContent) notice.textContent = "Reservation updated. Use the refresh button to see the latest details.";
            } else {
                ended = true;
                window.location.reload();
            }
        } catch (error) {
            // A temporary disconnection is retried on the next poll.
        } finally {
            busy = false;
        }
    }
    window.setInterval(check, 4000);
    window.addEventListener('focus', check);
    window.addEventListener('pageshow', check);
    document.addEventListener('visibilitychange', check);
});
