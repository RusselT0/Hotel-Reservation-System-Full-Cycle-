function stayExtensionPreview(checkout, rate, total, verified, day, oldDeposit, paidDeposit, percent, inHouse) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(day)) return null;
    const next = Date.parse(`${day}T00:00:00Z`);
    const current = Date.parse(`${checkout.slice(0, 10)}T00:00:00Z`);
    if (!Number.isFinite(next) || new Date(next).toISOString().slice(0, 10) !== day) return null;
    const nights = (next - current) / 86400000;
    const extra = nights * rate;
    const revised = total + extra;
    if (!Number.isInteger(nights) || nights < 1 || rate <= 0 || !Number.isSafeInteger(revised) || revised > 999999999999 || revised < verified) return null;
    const deposit = inHouse ? oldDeposit : Math.round(revised * percent / 100);
    const topup = inHouse ? 0 : Math.max(0, deposit - paidDeposit);
    if (deposit < oldDeposit || verified + topup > revised) return null;
    return {checkout: `${day} ${checkout.slice(11)}`, nights, extra, total: revised, deposit, topup, due: revised - verified - topup};
}

document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('extensionForm');
    if (!form) return;
    const date = form.elements.new_checkout;
    const money = new Intl.NumberFormat('en-PH', {style: 'currency', currency: 'PHP'});
    const displayMoney = value => money.format(value / 100);
    const clearConsent = () => {
        form.elements.extension_consent.checked = false;
        if (form.elements.extension_received) form.elements.extension_received.checked = false;
        if (form.elements.extension_amount_received) form.elements.extension_amount_received.value = '';
    };
    function updatePreview() {
        const plan = date.value >= date.min ? stayExtensionPreview(form.dataset.checkout, Number(form.dataset.rate), Number(form.dataset.total), Number(form.dataset.verified), date.value, Number(form.dataset.deposit), Number(form.dataset.paidDeposit), Number(form.dataset.percent), form.dataset.inHouse==='1') : null;
        document.getElementById('extensionCheckout').textContent = plan?.checkout ?? 'Choose a date';
        document.getElementById('extensionNights').textContent = plan?.nights ?? '-';
        document.getElementById('extensionCharge').textContent = plan ? displayMoney(plan.extra) : '-';
        document.getElementById('extensionTotal').textContent = plan ? displayMoney(plan.total) : '-';
        document.getElementById('extensionDue').textContent = plan ? displayMoney(plan.due) : '-';
        if (document.getElementById('extensionDeposit')) document.getElementById('extensionDeposit').textContent = plan ? displayMoney(plan.deposit) : '-';
        if (document.getElementById('extensionTopup')) document.getElementById('extensionTopup').textContent = plan ? displayMoney(plan.topup) : '-';
        form.elements.preview_extension_charge.value = plan ? (plan.extra / 100).toFixed(2) : '';
        form.elements.preview_extension_total.value = plan ? (plan.total / 100).toFixed(2) : '';
        form.elements.preview_extension_due.value = plan ? (plan.due / 100).toFixed(2) : '';
        form.elements.preview_extension_deposit.value = plan ? (plan.deposit / 100).toFixed(2) : '';
        form.elements.preview_extension_topup.value = plan ? (plan.topup / 100).toFixed(2) : '';
        const useCharge = form.querySelector('[data-use-payment-amount="preview_extension_charge"]');
        if (useCharge) useCharge.disabled = !plan || plan.extra <= 0;
        clearConsent();
    }
    date.addEventListener('input', updatePreview);
    date.addEventListener('change', updatePreview);
    document.getElementById('extendReservation').addEventListener('close', clearConsent);
    updatePreview();
});
