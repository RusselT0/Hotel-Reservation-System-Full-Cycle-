<?php
// Bella Vista Terms and Conditions: the original booking policies plus Section V. One source for the terms page,
// the booking modal and the walk-in/registration links.
require_once __DIR__.'/cancellation_policy.php';

function hotelTermsDays(PDO $pdo): int {
    try { return cancellationPolicyDays($pdo); } catch (Throwable $e) { return 3; }
}

function hotelTerms(int $cancellationDays): array {
    $dayLabel = $cancellationDays === 1 ? '1 day' : $cancellationDays.' days';
    $hours = $cancellationDays * 24;
    return [
        ['Check-in and check-out', 'Check-in time is 2:00 PM. Check-out time is 12:00 PM.'],
        ['Booking confirmation and downpayment', 'A simulated downpayment is required to secure and confirm any reservation. The simulated remaining balance must be settled upon check-in. All payments and refunds are classroom records.'],
        ['Cancellation policy', 'Guest cancellations submitted at least '.$hours.' hours before scheduled check-in qualify for a full refund of verified payments. Cancellations made less than '.$dayLabel.' prior to the check-in date are strictly non-refundable: the downpayment is forfeited, while verified payments exceeding the downpayment remain refundable. Hotel-initiated cancellations qualify for a full refund.'],
        ['Extra-person fees', 'Extra-person fees are charged once per additional guest per reservation, not per night.'],
        ['Damage policy', 'Guests shall be held liable and billed for any damage or loss caused to hotel property, furniture, or fixtures during their stay.'],
        ['No smoking policy', 'Smoking is strictly prohibited inside all guest rooms. A fine of ₱2,000 will be charged for violations.'],
        ['Quiet hours', 'Noise and loud activities must be kept to a minimum after 10:00 PM around the accommodation areas to ensure the peace and comfort of all guests.'],
    ];
}

function renderHotelTerms(int $cancellationDays): void {
    echo '<ol class="bv-terms-list">';
    foreach (hotelTerms($cancellationDays) as [$title, $body]) {
        echo '<li><h3>'.htmlspecialchars($title, ENT_QUOTES, 'UTF-8').'</h3><p>'.htmlspecialchars($body, ENT_QUOTES, 'UTF-8').'</p></li>';
    }
    echo '</ol>';
}

// Native dialog with the full terms; opened by any [data-terms-open] link (assets/js/bv_terms.js).
function renderHotelTermsDialog(int $cancellationDays): void {
    echo '<dialog class="bv-terms-dialog" id="bv-terms-dialog" aria-labelledby="bv-terms-title">';
    echo '<div class="bv-terms-dialog-head"><h2 id="bv-terms-title">Terms and Conditions</h2><form method="dialog"><button type="submit" class="bv-terms-close" aria-label="Close terms">Close</button></form></div>';
    echo '<div class="bv-terms-dialog-body">';
    renderHotelTerms($cancellationDays);
    echo '</div><form method="dialog" class="bv-terms-dialog-foot"><button type="submit" class="bv-terms-done">I understand</button></form></dialog>';
}
