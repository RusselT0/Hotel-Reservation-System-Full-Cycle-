<?php
require_once __DIR__.'/payment_balance.php';

// The confirmed balance and proposed figures use the same verified payment ledger.
$comparisonPaid = paymentAmountCents($extensionComparisonVerified);
$comparisonTotal = paymentAmountCents($extensionComparisonRequest['new_Total']);
$comparisonTopup = paymentAmountCents($extensionComparisonRequest['topup_Amount']);
$comparisonMoney = static fn(int $cents): string => '&#8369;'.number_format($cents/100, 2);
?>
<div class="extension-comparison">
    <h3>Pending stay extension</h3>
    <p><?= $extensionComparisonRequest['payment_ID'] !== null ? 'Payment submitted. Awaiting verification.' : 'Additional downpayment required.' ?> Proposed dates and charges take effect after approval.</p>
    <table>
        <thead><tr><th scope="col">Details</th><th scope="col">Confirmed</th><th scope="col">Proposed</th></tr></thead>
        <tbody>
            <tr><th scope="row">Checkout (PHT)</th><td><?= htmlspecialchars(date('M j, Y', strtotime($extensionComparisonBooking['checkout_Date']))) ?></td><td><?= htmlspecialchars(date('M j, Y', strtotime($extensionComparisonRequest['new_Checkout']))) ?></td></tr>
            <tr><th scope="row">Booking total</th><td><?= $comparisonMoney(paymentAmountCents($extensionComparisonBooking['booking_Amount'])) ?></td><td><?= $comparisonMoney($comparisonTotal) ?></td></tr>
            <tr><th scope="row">Required downpayment</th><td><?= $comparisonMoney(paymentAmountCents($extensionComparisonBooking['required_Downpayment'])) ?></td><td><?= $comparisonMoney(paymentAmountCents($extensionComparisonRequest['new_Deposit'])) ?></td></tr>
            <tr><th scope="row">Verified payments</th><td><?= $comparisonMoney($comparisonPaid) ?></td><td><?= $comparisonMoney($comparisonPaid) ?></td></tr>
            <tr><th scope="row">Outstanding balance</th><td><?= $comparisonMoney(paymentBalanceCents($extensionComparisonBooking['booking_Amount'], $extensionComparisonVerified)) ?></td><td><?= $comparisonMoney(max(0, $comparisonTotal-$comparisonPaid)) ?></td></tr>
        </tbody>
    </table>
    <dl class="extension-comparison-totals">
        <div><dt>Additional downpayment <?= $extensionComparisonRequest['payment_ID'] !== null ? '(submitted)' : 'required' ?></dt><dd><?= $comparisonMoney($comparisonTopup) ?></dd></div>
        <div><dt>Remaining balance after approval</dt><dd><?= $comparisonMoney(max(0, $comparisonTotal-$comparisonPaid-$comparisonTopup)) ?></dd></div>
    </dl>
</div>
