document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-payment-target]').forEach(button => {
        const form = button.form;
        const amount = form.elements[button.dataset.paymentTarget];
        const confirmation = form.elements[button.dataset.paymentConfirmation];
        button.addEventListener('click', () => {
            const value = button.dataset.paymentValue ?? form.elements[button.dataset.usePaymentAmount]?.value;
            if (!value || !/^\d{1,10}(?:\.\d{1,2})?$/.test(value) || Number(value) <= 0) return;
            amount.value = value;
            confirmation.checked = false;
            amount.focus();
        });
        amount.addEventListener('input', () => { confirmation.checked = false; });
    });
    const feedback = document.getElementById('reservationFeedback');
    const details = document.getElementById('reservationDetails');
    const dialog = feedback || details;
    if (dialog && !dialog.open) dialog.showModal();
    if (feedback && details) {
        feedback.addEventListener('close', () => {
            if (!details.open) details.showModal();
        });
    }

    if (details) {
        const navigation = details.querySelector('.reservation-tabs');
        if (navigation) {
            const groups = [['overview', 'Overview'], ['payments', 'Payments'], ['stay', 'Stay management'], ['cancellation', 'Cancellation & refunds'], ['simulation', 'Demo tools']];
            const sections = [...details.querySelectorAll(':scope > [data-reservation-tab]')];
            const tabs = [];
            navigation.setAttribute('role', 'tablist');
            for (const [key, label] of groups) {
                const members = sections.filter(section => section.dataset.reservationTab === key);
                if (!members.length) continue;
                const tab = document.createElement('button');
                tab.type = 'button';
                tab.id = `reservation-tab-${key}`;
                tab.textContent = label;
                tab.setAttribute('role', 'tab');
                const panel = document.createElement('div');
                panel.id = `reservation-panel-${key}`;
                panel.setAttribute('role', 'tabpanel');
                panel.setAttribute('aria-labelledby', tab.id);
                tab.setAttribute('aria-controls', panel.id);
                members.forEach(member => panel.append(member));
                navigation.append(tab);
                details.append(panel);
                tabs.push({key, tab, panel});
            }
            function select(key, focus = false) {
                const selected = tabs.find(item => item.key === key) || tabs[0];
                for (const item of tabs) {
                    const active = item === selected;
                    item.tab.setAttribute('aria-selected', String(active));
                    item.tab.tabIndex = active ? 0 : -1;
                    item.panel.hidden = !active;
                }
                if (focus) selected.tab.focus();
                details.scrollTop = 0;
                const url = new URL(window.location.href);
                url.searchParams.set('tab', selected.key);
                window.history.replaceState(null, '', url);
            }
            tabs.forEach((item, index) => {
                item.tab.addEventListener('click', () => select(item.key));
                item.tab.addEventListener('keydown', event => {
                    const offset = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
                    if (!offset && !['Home','End'].includes(event.key)) return;
                    event.preventDefault();
                    const next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : (index + offset + tabs.length) % tabs.length;
                    select(tabs[next].key, true);
                });
            });
            if (tabs.length) {
                navigation.hidden = false;
                select(new URL(window.location.href).searchParams.get('tab'));
            }
        }
        details.addEventListener('close', () => {
            const url = new URL(window.location.href);
            url.searchParams.delete('detail');
            url.searchParams.delete('tab');
            window.history.replaceState(null, '', url);
        });
    }
});
