<?php

require_once __DIR__ . '/../includes/auth_session.php';
require_once __DIR__.'/../includes/reason_fields.php';
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

// ========================================
// 1. RETRIEVE SUCCESSFUL BOOKING DETAILS
// ========================================

$booking = $_SESSION['booking_success'] ?? null;

// Prevent opening this page without
// a successful reservation submission.
if (!is_array($booking)) {

    header('Location: track_reservation.php');
    exit;
}

// ========================================
// 2. ESCAPE OUTPUT SAFELY
// ========================================

function e($value): string {

    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// ========================================
// PAYMENT FORM DATA
// ========================================

require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/payment_methods.php';
require_once __DIR__ . '/../includes/payment_evidence.php';
require_once __DIR__ . '/../includes/reservation_access.php';
require_once __DIR__ . '/../includes/payment_balance.php';
require_once __DIR__ . '/../includes/guest_cancellation.php';
require_once __DIR__ . '/../includes/stay_extension_request.php';
require_once __DIR__ . '/../includes/guest_reservation_revision.php';
$currentUser = authCurrentUser($pdo);

// One-time security token for payment submission
if (empty($_SESSION['payment_token'])) {
    $_SESSION['payment_token'] = bin2hex(
        random_bytes(32)
    );
}

// Retrieve payment feedback
$paymentMessage = $_SESSION['payment_message'] ?? null;
$paymentError = $_SESSION['payment_error'] ?? null;

unset(
    $_SESSION['payment_message'],
    $_SESSION['payment_error']
);

// Get the CURRENT booking status from MySQL
$receiptRevision=guestReservationRevision($pdo,null,(int)$booking['booking_id']);
$stmt = $pdo->prepare("
    SELECT
        b.booking_ID,
        b.user_ID,
        b.booking_Amount,
        b.reservation_Reference,
        b.required_Downpayment,
        b.deposit_Percent,
        b.hold_Expires_At,
        b.refund_Deadline,
        b.checkin_Date,
        b.checkout_Date,
        (SELECT MAX(bl.action_Date) FROM booking_log bl WHERE bl.booking_ID=b.booking_ID AND bl.action_Type='Rescheduled') AS rescheduled_At,
        (SELECT MAX(bl.action_Date) FROM booking_log bl WHERE bl.booking_ID=b.booking_ID AND bl.action_Type='Stay Extended') AS extended_At,
        bs.is_Active,
        (b.checkout_Date>NOW()) AS stay_open,
        NOW() AS database_now,
        bs.booking_Status_Name,
        (
            b.hold_Expires_At IS NOT NULL
            AND b.hold_Expires_At > NOW()
        ) AS hold_active
    FROM Booking b
    JOIN Booking_Status bs
        ON b.booking_Status_ID = bs.booking_Status_ID
    WHERE b.booking_ID = ?
      AND b.deleted_At IS NULL
");

$stmt->execute([
    (int)$booking['booking_id']
]);

$currentBooking = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$currentBooking || (!empty($booking['requires_account']) && !$currentUser) || ($currentUser && ($currentUser['role'] !== 'Guest' || $currentUser['user_id'] !== (int)$currentBooking['user_ID'])) || (! $currentUser && !recoveredReservationAccessValid($pdo, (int)$booking['booking_id'], $booking))) {
    header('Location: track_reservation.php', true, 303);
    exit;
}
$creationEmailUnavailable=!empty($booking['email_unavailable']);
unset($_SESSION['booking_success']['email_unavailable']);
$extensionRequest=latestStayExtensionRequest($pdo,(int)$booking['booking_id']);
$rejectionStmt = $pdo->prepare("SELECT remarks FROM booking_log WHERE booking_ID=? AND action_Type='Payment Rejected' ORDER BY log_ID DESC LIMIT 1");
$rejectionStmt->execute([(int)$booking['booking_id']]);
$rejectionReason = $rejectionStmt->fetchColumn();

$canSubmitPayment = (
    $currentBooking &&
    $currentBooking['booking_Status_Name'] === 'Pending Payment' &&
    (int)$currentBooking['hold_active'] === 1
);

// Retrieve permitted online/manual payment methods
$paymentMethods = reservationPaymentMethods($pdo);
if ($rejectionReason !== false) $paymentMethods = array_values(array_filter($paymentMethods, static fn($m) => isOnlineReservationPayment($m['payment_Method_Name'])));

// ========================================
// ROOM INFORMATION FOR BOOKING SUMMARY
// ========================================

$roomStmt = $pdo->prepare("
    SELECT
        r.room_Code,
        f.floor_Number,
        rt.room_Type, rt.image_Path,
        br.num_Guest

    FROM Booking b

    JOIN Booking_Room br
        ON b.booking_ID = br.booking_ID

    JOIN Room r
        ON br.room_ID = r.room_ID

    JOIN Room_Type rt
        ON r.room_Type_ID = rt.room_Type_ID

    LEFT JOIN floor f ON f.floor_ID=r.floor_ID AND f.deleted_At IS NULL

    WHERE b.booking_ID = ?
      AND b.deleted_At IS NULL
      AND br.deleted_At IS NULL

    LIMIT 1
");

$roomStmt->execute([
    (int)$booking['booking_id']
]);

$roomInfo = $roomStmt->fetch(PDO::FETCH_ASSOC) ?: [];

// Match the existing room images

$roomType = $roomInfo['room_Type'] ?? 'Selected Room';

require_once __DIR__ . '/../includes/room_type_image.php';
$roomImage = '../'.roomTypeImagePath($roomInfo['image_Path']??null);

// ========================================
// CURRENT PAYMENT AND BOOKING STATUS
// ========================================

$currentStatus = $currentBooking['booking_Status_Name']
    ?? 'Unavailable';

$holdExpired = (
    $currentStatus === 'Pending Payment' &&
    !$canSubmitPayment
);
$displayStatus=$holdExpired?'Expired':$currentStatus;

$totalCents = paymentAmountCents($currentBooking['booking_Amount']);

$depositCents = paymentAmountCents($currentBooking['required_Downpayment']);

$paymentSummary=bookingPaymentSummary($pdo,(int)$booking['booking_id']);
$verifiedCents=paymentAmountCents($paymentSummary['verified_paid']);
$balanceCents=paymentBalanceCents($currentBooking['booking_Amount'],$paymentSummary['verified_paid']);
if (in_array($displayStatus,['Cancelled','Declined','Expired'],true)) $balanceCents=0;
$cancellationQuote=guestCancellationEligible($currentBooking)?guestCancellationQuote($pdo,$currentBooking,$currentBooking['database_now']):null;
$cancellationFeedback=$_SESSION['cancellation_feedback']??null;
unset($_SESSION['cancellation_feedback']);
$cancellationStmt=$pdo->prepare('SELECT cancellation_ID,origin,decision,reason,requested_At,policy_Request_At,refund_Deadline,decision_Reason,approved_Refund,retained_Amount FROM cancellation_request WHERE booking_ID=? ORDER BY cancellation_ID DESC LIMIT 1');
$cancellationStmt->execute([(int)$booking['booking_id']]);
$latestCancellation=$cancellationStmt->fetch();
$pendingRefundEstimate=null;
if ($cancellationQuote!==null || ($latestCancellation && $latestCancellation['decision']==='Pending')) {
    $pendingRefundEstimate=pendingDownpaymentRefundEstimate($pdo,(int)$booking['booking_id'],$latestCancellation && $latestCancellation['decision']==='Pending'?$latestCancellation['refund_Deadline']:$currentBooking['refund_Deadline'],$latestCancellation && $latestCancellation['decision']==='Pending'?$latestCancellation['policy_Request_At']:$currentBooking['database_now'],paymentAmountCents($currentBooking['required_Downpayment']));
}

// ========================================
// MODAL FEEDBACK
// ========================================

$feedbackTitle = '';
$feedbackMessage = '';
$feedbackType = 'error';

if (is_array($cancellationFeedback)) {
    $feedbackTitle=$cancellationFeedback['success']?'Cancellation Requested':'Cancellation Request Error';
    $feedbackMessage=$cancellationFeedback['message'];
    $feedbackType=$cancellationFeedback['success']?'success':'error';
} elseif (!empty($paymentError)) {

    $feedbackTitle = 'Payment Error';
    $feedbackMessage = $paymentError;

} elseif (!empty($paymentMessage)) {

    $feedbackTitle = 'Payment Details Submitted';
    $feedbackMessage = $paymentMessage;
    $feedbackType = 'success';

} elseif (!$currentBooking) {

    $feedbackTitle = 'Reservation Error';
    $feedbackMessage =
        'The reservation could not be found.';

} elseif ($holdExpired) {

    $feedbackTitle = 'Payment Hold Expired';
    $feedbackMessage =
        'The payment submission deadline has passed. ' .
        'This reservation can no longer submit payment details.';
    if ($rejectionReason !== false) $feedbackMessage .= ' Last payment rejection: ' . $rejectionReason;

} elseif ($canSubmitPayment && $rejectionReason !== false) {
    $feedbackTitle = 'Payment Correction Required';
    $feedbackMessage = (string)$rejectionReason . ' Submit corrected evidence before the renewed hold expires. You may reuse the failed reference for this reservation with its original payment method. Use classroom evidence only.';

} elseif ($creationEmailUnavailable && $canSubmitPayment) {
    $feedbackTitle='Reservation Saved';
    $feedbackMessage='Your reservation is saved, but the email notification is unavailable. Keep your reservation reference and any private access key shown on this receipt.';
    $feedbackType='success';

} elseif ($currentStatus === 'Declined') {
    $declineStmt = $pdo->prepare("SELECT remarks FROM booking_log WHERE booking_ID=? AND action_Type='Declined' ORDER BY log_ID DESC LIMIT 1");
    $declineStmt->execute([(int)$booking['booking_id']]);
    $feedbackTitle = 'Reservation Declined';
    $feedbackMessage = (string)($declineStmt->fetchColumn() ?: 'Your reservation was declined. Contact the hotel for assistance.');

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        Reservation Details | Bella Vista Hotel
    </title>

    <link rel="stylesheet" href="../assets/css/global_style.css?v=11">
    <link rel="stylesheet" href="../assets/css/reason_fields.css?v=1">
    <link rel="stylesheet" href="../assets/css/landing.css?v=18">
    <link rel="stylesheet" href="../assets/css/public_footer.css?v=1">
    <link rel="stylesheet" href="../assets/css/booking_created.css?v=19">
    <link rel="stylesheet" href="../assets/css/reservation_copy.css?v=1">
    <link rel="stylesheet" href="../assets/css/guest_extension_comparison.css?v=6">
    <link rel="stylesheet" href="../assets/css/responsive_landing.css?v=30">
<?php include __DIR__."/../includes/theme_head.php"; ?>
</head>

<body>

<!-- NAVIGATION -->
<?php $publicNavIsHome = false; require __DIR__ . '/../includes/public_navbar.php'; ?>

<!-- ========================================
     BOOKING CREATED - MAIN CONTENT
======================================== -->

<main class="bc-page" data-receipt-booking-id="<?= (int)$booking['booking_id'] ?>">

    <div class="bc-container">

        <!-- PAGE HEADING -->

        <div class="bc-heading">

            <p class="bc-eyebrow">
                BELLA VISTA HOTEL & EVENTS PLACE
            </p>

            <h1><?= $currentStatus==='Cancellation Requested'?'Cancellation Requested':'Reservation Details' ?></h1>
            <a class="bc-secondary-link" href="reservation_receipt.php?booking_id=<?= (int)$booking['booking_id'] ?>&amp;download=1">Download receipt</a>
            <button type="button" class="bc-secondary-link" hidden data-reservation-revision="<?= e($receiptRevision) ?>" data-revision-url="../actions/guest_reservation_revision.php?scope=receipt&amp;booking_id=<?= (int)$booking['booking_id'] ?>">View updated reservation</button><span class="bc-update-announcement" role="status" aria-atomic="true" data-reservation-update-status></span>

            <p>
                <?= $canSubmitPayment?'Review your reservation and complete the classroom downpayment demonstration.':'Review your reservation and its current status. All recorded payment amounts are simulated.' ?>
            </p>

        </div>

        <div class="bc-layout">

            <!-- ========================================
                 LEFT COLUMN
            ======================================== -->

            <div class="bc-main-column">

                <!-- RESERVATION STATUS -->

                <section class="bc-card">

                    <div class="bc-section-heading">

                        <div class="bc-heading-icon">
                            01
                        </div>

                        <div>
                            <h2>Reservation Status</h2>

                            <p>
                                Current status of your booking
                            </p>
                        </div>

                    </div>

                    <div class="bc-status-panel">

                        <span class="bc-status-label">
                            Current Status
                        </span>

                        <strong class="bc-status-value" data-status="<?= e($displayStatus) ?>">
                            <?= e($displayStatus) ?>
                        </strong>

                    </div>

                    <div class="bc-info-row">

                        <span>Booking Reference</span>

                        <div class="bv-copy-value">
                            <strong class="bc-reference" id="receipt-booking-reference"><?= e($currentBooking['reservation_Reference'] ?? 'Unavailable') ?></strong>
                            <?php if (!empty($currentBooking['reservation_Reference'])): ?><button type="button" class="bv-copy-button" data-copy-target="receipt-booking-reference" aria-label="Copy booking reference" hidden>Copy</button><span class="bv-visually-hidden" role="status"></span><?php endif; ?>
                        </div>

                    </div>

                    <p class="bc-hint">Save your reservation reference privately. Use the same reference from submission through check-out.</p>
                    <p class="bc-hint"><a href="track_reservation.php">Track your reservation</a> using your reference and booking email.</p>
                    <?php if (!$currentUser && !empty($booking['issued_access_key'])): ?>
                        <div class="bc-info-row"><span>Private reservation access key</span><div class="bv-copy-value"><strong id="receipt-access-key"><?= e($booking['issued_access_key']) ?></strong><button type="button" class="bv-copy-button" data-copy-target="receipt-access-key" aria-label="Copy private reservation access key" hidden>Copy</button><span class="bv-visually-hidden" role="status"></span></div></div>
                        <p class="bc-hint">Save this key privately along with your reference and email. It lets you reopen this reservation without an account if you leave this page. It is not another reservation identifier.</p>
                    <?php endif; ?>

                    <?php if ($currentStatus === 'Pending Payment'): ?>

                        <div class="bc-info-row">

                            <span>Payment Hold Deadline</span>

                            <strong>
                                <?= e(
                                    $currentBooking['hold_Expires_At']
                                    ?? 'Unavailable'
                                ) ?>
                            </strong>

                        </div>

                        <p class="bc-hint">
                            Philippine Standard Time (UTC+08:00)
                        </p>

                    <?php endif; ?>

                </section>

                <!-- ========================================
                     DOWNPAYMENT SUBMISSION
                ======================================== -->

                <?php if ($canSubmitPayment): ?>

                    <section class="bc-card">

                        <div class="bc-section-heading">

                            <div class="bc-heading-icon">
                                02
                            </div>

                            <div>
                                <h2><?= $rejectionReason !== false ? 'Resubmit Downpayment Evidence' : 'Downpayment Submission' ?></h2>

                                <p>
                                Select a payment method before the hold expires.
                                </p>
                            </div>

                        </div>

                        <div class="bc-amount-panel">

                            <span>Required Downpayment<?= $currentBooking['deposit_Percent']!==null?' ('.e(rtrim(rtrim((string)$currentBooking['deposit_Percent'],'0'),'.')).'%)':'' ?></span>

                            <strong>
                                ₱<?= number_format(
                                    (float)$currentBooking['required_Downpayment'],
                                    2
                                ) ?>
                            </strong>

                        </div>

                        <?php if (!empty($paymentMethods)): ?>

                            <form
                                method="POST"
                                enctype="multipart/form-data"
                                action="../actions/submit_downpayment.php"
                                class="bc-payment-form"
                                id="bcPaymentForm"
                                novalidate
                            >

                                <!-- SECURITY TOKEN -->
                                <input type="hidden" name="booking_id" value="<?= (int)$booking['booking_id'] ?>">

                                <input
                                    type="hidden"
                                    name="payment_token"
                                    value="<?= e(
                                        $_SESSION['payment_token']
                                    ) ?>"
                                >

                                <!-- PAYMENT METHOD -->

                                <div class="bc-field">

                                    <label for="bcPaymentMethod">
                                        Payment Method
                                    </label>

                                    <select
                                        id="bcPaymentMethod"
                                        data-qr-amount="<?= e(number_format((float)$currentBooking['required_Downpayment'], 2)) ?>"
                                        name="payment_method_id"
                                        required
                                    >

                                        <option value="">
                                            Select Payment Method
                                        </option>

                                        <?php foreach (
                                            $paymentMethods as $method
                                        ): ?>

                                            <option
                                                value="<?= (int)$method['payment_Method_ID'] ?>"
                                                data-online="<?= isOnlineReservationPayment($method['payment_Method_Name']) ? 'true' : 'false' ?>"
                                            >
                                                <?= e(
                                                    $method['payment_Method_Name']
                                                ) ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                </div>

                                <!-- REFERENCE NUMBER -->

                                <div id="bcDigitalPaymentFields">
                                <div class="bc-simulation-notice">
                                    <strong>Classroom payment simulation</strong>
                                    <?php if ($rejectionReason !== false): ?>
                                        <p>Upload corrected classroom evidence. You can reuse the failed reference and original payment method for this reservation.</p>
                                    <?php else: ?>
                                        <p>Use a fictional receipt screenshot and a unique test reference. No money transfer is needed. The approved simulated downpayment will equal the required amount shown above.</p>
                                    <?php endif; ?>
                                    <button type="button" class="bc-secondary-link" data-payment-qr-for="bcPaymentMethod" hidden>View payment QR</button>
                                </div>
                                <div class="bc-field">

                                    <label for="bcReference">
                                        Transaction Reference Number
                                    </label>

                                    <input
                                        type="text"
                                        id="bcReference"
                                        name="reference_no"
                                        minlength="6"
                                        maxlength="40"
                                        pattern="[A-Za-z0-9 \-]{6,40}"
                                        placeholder="Enter reference from classroom receipt"
                                        required
                                    >

                                    <span class="bc-field-hint">
                                        Enter the reference shown on your classroom receipt.
                                    </span>

                                </div>

                                <div class="bc-field">
                                    <label for="bcReceipt">Classroom receipt screenshot</label>
                                    <input type="file" id="bcReceipt" name="receipt" accept="image/jpeg,image/png" required>
                                    <span class="bc-field-hint">JPG or PNG, up to 512 KB. Visible only to authorized administrators.</span>
                                </div>
                                <label class="bc-demo-check"><input type="checkbox" name="demo_acknowledged" value="1" required> I confirm this is a classroom simulated payment.</label>

                                <!-- SIMULATION NOTICE -->

                                <div class="bc-simulation-notice">

                                    <strong>
                                        Payment Simulation
                                    </strong>

                                    <p>
                                        The calculated simulated downpayment and receipt remain pending until the Admin manually verifies the test evidence. Approved demo credit is not real payment of hotel charges.
                                    </p>

                                </div>

                                <button
                                    type="submit"
                                    class="bc-primary-btn"
                                >
                                    Submit Test Payment Receipt
                                </button>
                                </div>

                                <div id="bcCashInstructions" class="bc-simulation-notice" hidden>
                                    <strong>Cash at reception</strong>
                                    <p>Present your reservation reference and simulate the required downpayment at reception before the existing hold expires. Staff will record the simulated credit and confirm your booking. Selecting Cash does not confirm or extend the hold.</p>
                                </div>

                            </form>

                        <?php endif; ?>

                    </section>

                <?php elseif ($currentStatus === 'Pending Approval'): ?>

                    <!-- WAITING FOR ADMIN VERIFICATION -->

                    <section class="bc-card">

                        <div class="bc-section-heading">

                            <div class="bc-heading-icon">
                                02
                            </div>

                            <div>
                                <h2>Awaiting Admin Verification</h2>

                                <p>
                                    Payment details have been submitted.
                                </p>
                            </div>

                        </div>

                        <div class="bc-status-panel">

                            <strong>
                                Pending Approval
                            </strong>

                            <p>
                                The administrator will review
                                the submitted payment details
                                before confirming the reservation.
                            </p>

                        </div>

                    </section>

                <?php elseif ($holdExpired): ?>

                    <!-- EXPIRED PAYMENT HOLD -->

                    <section class="bc-card">

                        <div class="bc-section-heading">

                            <div class="bc-heading-icon">
                                02
                            </div>

                            <div>
                                <h2>Payment Submission Unavailable</h2>

                                <p>
                                    Your payment hold has expired.
                                </p>
                            </div>

                        </div>

                        <a
                            href="../index.php"
                            class="bc-secondary-link"
                        >
                            Search for Another Room
                        </a>

                    </section>

                <?php endif; ?>

                <?php if ($extensionRequest && in_array($extensionRequest['decision'],['Pending','Expired','Declined'],true)): ?>
                    <section class="bc-card">
                        <div class="bc-section-heading"><div><h2><?= $extensionRequest['decision']==='Pending' && $extensionRequest['payment_ID']!==null?'Extension payment awaiting verification':($extensionRequest['active_hold']?'Additional downpayment required':'Extension request closed or expired') ?></h2><p>Your original reservation dates remain in effect until the additional downpayment is verified.</p></div></div>
                        <div class="bc-info-row"><span>Proposed checkout (PHT)</span><strong><?= e(date('M j, Y, g:i A',strtotime($extensionRequest['new_Checkout']))) ?></strong></div>
                        <div class="bc-info-row"><span>Revised booking total</span><strong>&#8369;<?= number_format((float)$extensionRequest['new_Total'],2) ?></strong></div>
                        <div class="bc-info-row"><span>Revised required downpayment</span><strong>&#8369;<?= number_format((float)$extensionRequest['new_Deposit'],2) ?></strong></div>
                        <div class="bc-info-row"><span>Additional downpayment</span><strong>&#8369;<?= number_format((float)$extensionRequest['topup_Amount'],2) ?></strong></div>
                        <?php if ($extensionRequest['decision']==='Pending' && $extensionRequest['payment_ID']!==null): ?>
                            <p>Your receipt was submitted. Additional nights remain held while the Admin reviews your payment.</p>
                        <?php elseif ($extensionRequest['active_hold']): ?>
                            <div class="bc-info-row"><span>Payment submission deadline (PHT)</span><strong><?= e(date('M j, Y, g:i A',strtotime($extensionRequest['expires_At']))) ?></strong></div>
                            <?php if (paymentAmountCents($extensionRequest['topup_Amount'])>0): ?>
                            <form class="bc-payment-form" method="POST" action="../actions/submit_extension_payment.php" enctype="multipart/form-data" novalidate>
                                <input type="hidden" name="auth_token" value="<?= e($_SESSION['auth_token']) ?>"><input type="hidden" name="booking_id" value="<?= (int)$booking['booking_id'] ?>"><input type="hidden" name="extension_request_id" value="<?= (int)$extensionRequest['request_ID'] ?>">
                                <div class="bc-simulation-notice"><strong>Classroom payment simulation</strong><p>Use a fictional receipt and a unique test reference. The additional simulated downpayment will be recorded after verification.</p></div>
                                <div class="bc-field"><label for="bcExtensionMethod">Payment method</label><select id="bcExtensionMethod" name="payment_method_id" data-qr-amount="<?= e(number_format((float)$extensionRequest['topup_Amount'], 2)) ?>"><option value="">Select payment method</option><?php foreach ($paymentMethods as $method): if (!isOnlineReservationPayment($method['payment_Method_Name'])) continue; ?><option value="<?= (int)$method['payment_Method_ID'] ?>" data-online="true"><?= e($method['payment_Method_Name']) ?></option><?php endforeach; ?></select><button type="button" class="bc-secondary-link" data-payment-qr-for="bcExtensionMethod" hidden>View payment QR</button></div>
                                <div class="bc-field"><label for="bcExtensionReference">Transaction reference</label><input id="bcExtensionReference" name="reference_no" maxlength="40" autocomplete="off"></div>
                                <div class="bc-field"><label for="bcExtensionReceipt">Classroom receipt screenshot</label><input type="file" id="bcExtensionReceipt" name="receipt" accept="image/jpeg,image/png"><span class="bc-field-hint">JPG or PNG, up to 512 KB. Visible only to authorized administrators.</span></div>
                                <label class="bc-demo-check"><input type="checkbox" name="demo_acknowledged" value="1"> I confirm this is a classroom simulated payment.</label>
                                <button type="submit" class="bc-primary-btn">Submit Additional Downpayment Receipt</button>
                            </form>
                            <p>Simulated cash payments can be recorded by hotel staff at reception.</p>
                            <?php else: ?><p>No additional downpayment is due. Contact reception to confirm the extension.</p><?php endif; ?>
                        <?php else: ?><p>Contact reception for a fresh quote or to reconcile submitted classroom evidence.</p><?php endif; ?>
                    </section>
                <?php endif; ?>
                <?php if ($currentBooking['rescheduled_At']): ?>
                    <section class="bc-card">
                        <div class="bc-section-heading"><div><h2>Reservation rescheduled</h2><p>Updated on <?= e(date('M j, Y, g:i A',strtotime($currentBooking['rescheduled_At']))) ?> (PHT).</p></div></div>
                        <p>Your rescheduling was approved. See Reservation Details for the current stay dates and refund deadline, including any subsequent extension. One rescheduling is permitted per reservation.</p>
                    </section>
                <?php endif; ?>
                <?php if ($currentBooking['extended_At']): ?>
                    <section class="bc-card">
                        <div class="bc-section-heading"><div><h2>Stay extended</h2><p>Last extended on <?= e(date('M j, Y, g:i A',strtotime($currentBooking['extended_At']))) ?> (PHT).</p></div></div>
                        <div class="bc-info-row"><span>Current checkout (PHT)</span><strong><?= e(date('M j, Y, g:i A',strtotime($currentBooking['checkout_Date']))) ?></strong></div>
                        <div class="bc-info-row"><span>Updated booking total</span><strong>&#8369;<?= number_format($totalCents/100,2) ?></strong></div>
                        <div class="bc-info-row"><span>Balance due</span><strong>&#8369;<?= number_format(($currentStatus==='Cancelled'?0:$balanceCents)/100,2) ?></strong></div>
                        <div class="bc-info-row"><span>Full refund deadline (PHT)</span><strong><?= e(date('M j, Y, g:i A',strtotime($currentBooking['refund_Deadline']))) ?></strong></div>
                    </section>
                <?php endif; ?>
                <?php if ($cancellationQuote!==null || $latestCancellation): ?>
                <section class="bc-card">
                    <div class="bc-section-heading"><div><h2><?= ($latestCancellation['origin']??'')==='No show'?'No-show record':'Cancellation' ?></h2><p><?= ($latestCancellation['origin']??'')==='No show'?'Your scheduled stay ended without a recorded arrival.':'Review your cancellation eligibility and status.' ?></p></div></div>
                    <?php if ($latestCancellation): ?>
                        <?php if ($latestCancellation['origin']==='Hotel'): ?><p>Cancelled by the hotel. All verified net payments qualify for a full refund.</p><?php endif; ?>
                        <div class="bc-status-panel"><strong><?= e($latestCancellation['decision']) ?></strong><p>Requested <?= e(date('M j, Y, g:i A',strtotime($latestCancellation['requested_At']))) ?> (PHT)</p><p><?= e($latestCancellation['reason']) ?></p><?php if ($latestCancellation['decision_Reason']): ?><p><?= e($latestCancellation['decision_Reason']) ?></p><?php endif; ?></div>
                    <?php endif; ?>
                    <?php if ($cancellationQuote!==null): ?>
                        <button type="button" class="bc-primary-btn" id="bcOpenCancellation">Request cancellation</button>
                    <?php elseif ($currentStatus==='Cancellation Requested'): ?>
                        <p class="bc-summary-note">Awaiting Admin review. Your reservation remains held until the cancellation is approved.</p>
                        <?php if ($pendingRefundEstimate && $pendingRefundEstimate['pending']>0): ?><p>Submitted downpayment awaiting verification: &#8369;<?= number_format($pendingRefundEstimate['pending']/100,2) ?>. Potential total refund if verified: &#8369;<?= number_format($pendingRefundEstimate['potential']/100,2) ?>. The Admin must confirm receipt before approving the amount.</p><?php endif; ?>
                    <?php elseif ($latestCancellation && $latestCancellation['decision']==='Approved'): ?>
                        <p>Approved refund: &#8369;<?= number_format((float)$latestCancellation['approved_Refund'],2) ?>. Retained amount: &#8369;<?= number_format((float)$latestCancellation['retained_Amount'],2) ?>.</p>
                        <?php $refundProgress=cancellationRefundProgress($pdo,(int)$latestCancellation['cancellation_ID']); ?>
                        <div class="bc-status-panel"><strong><?= e(refundProgressLabel($refundProgress)) ?></strong><p>Recorded refund: &#8369;<?= number_format($refundProgress['paid']/100,2) ?>. Outstanding refund: &#8369;<?= number_format($refundProgress['due']/100,2) ?>. <?= $paymentSummary['demo_booking']?'Classroom simulation only.':'' ?></p></div>
                        <?php foreach(guestRefundTransactions($pdo,(int)$booking['booking_id'],(int)$latestCancellation['cancellation_ID']) as $refund): ?>
                            <div class="bc-status-panel"><strong><?= $refund['is_Demo']?'Simulated refund':'Refund recorded' ?>: &#8369;<?= number_format((float)$refund['amount'],2) ?></strong><p><?= e($refund['payment_Method_Name']) ?> · <?= e(date('M j, Y, g:i A',strtotime($refund['payment_Date']))) ?> (PHT)</p><?php if($refund['reference_No']): ?><p>Refund reference: <?= e($refund['reference_No']) ?></p><?php endif; ?></div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </section>
                <?php endif; ?>

            </div>

            <!-- ========================================
                 RIGHT COLUMN - BOOKING SUMMARY
            ======================================== -->

            <aside class="bc-summary-column">

                <section class="bc-summary-card">

                    <!-- ROOM IMAGE -->

                    <img
                        src="<?= e($roomImage) ?>"
                        alt="<?= e($roomType) ?>"
                        class="bc-room-image"
                    >

                    <div class="bc-summary-content">

                        <span class="bc-summary-eyebrow">
                            YOUR SELECTED ACCOMMODATION
                        </span>

                        <h2>
                            <?= e($roomType) ?>
                        </h2>

                        <p class="bc-room-code">
                            <?= e(
                                $roomInfo['room_Code']
                                ?? $booking['room_code'] ?? 'Unavailable'
                            ) ?>
                            <?php if (($roomInfo['floor_Number'] ?? null) !== null): ?>
                                &bull; Floor <?= (int)$roomInfo['floor_Number'] ?>
                            <?php endif; ?>
                        </p>

                        <div class="bc-divider"></div>

                        <!-- RESERVATION DETAILS -->

                        <details class="bc-details-disclosure" open><summary><h3>Reservation Details</h3></summary>

                        <div class="bc-details-grid">

                            <?php if (!empty($currentBooking['refund_Deadline'])): ?>
                            <div><span>Full refund deadline (PHT)</span><strong><?= e(date('M j, Y, g:i A',strtotime($currentBooking['refund_Deadline']))) ?></strong></div>
                            <?php endif; ?>

                            <div>

                                <span>Check-in</span>

                                <strong>
                                    <?php if (
                                        !empty($currentBooking['checkin_Date'])
                                    ): ?>

                                        <?= e(date(
                                            'M j, Y',
                                            strtotime(
                                                $currentBooking['checkin_Date']
                                            )
                                        )) ?>

                                    <?php else: ?>
                                        Unavailable
                                    <?php endif; ?>
                                </strong>

                            </div>

                            <div>

                                <span><?= !empty($extensionRequest['active_hold'])?'Confirmed check-out':'Check-out' ?></span>

                                <strong>
                                    <?php if (
                                        !empty($currentBooking['checkout_Date'])
                                    ): ?>

                                        <?= e(date(
                                            'M j, Y',
                                            strtotime(
                                                $currentBooking['checkout_Date']
                                            )
                                        )) ?>

                                    <?php else: ?>
                                        Unavailable
                                    <?php endif; ?>
                                </strong>

                            </div>

                            <div>

                                <span>Guests</span>

                                <strong>
                                    <?= (int)(
                                        $roomInfo['num_Guest'] ?? 0
                                    ) ?>
                                </strong>

                            </div>

                            <div>

                                <span>Booking Reference</span>

                                <div class="bv-copy-value">
                                    <strong class="bc-reference" id="summary-booking-reference"><?= e($currentBooking['reservation_Reference'] ?? 'Unavailable') ?></strong>
                                    <?php if (!empty($currentBooking['reservation_Reference'])): ?><button type="button" class="bv-copy-button" data-copy-target="summary-booking-reference" aria-label="Copy booking reference" hidden>Copy</button><span class="bv-visually-hidden" role="status"></span><?php endif; ?>
                                </div>

                            </div>

                        </div>

                        </details>
<div class="bc-divider"></div>

                        <!-- PAYMENT BREAKDOWN -->

                        <h3>Payment Breakdown</h3>

                        <?php if (!empty($extensionRequest['active_hold'])):
                            $extensionComparisonBooking=$currentBooking;
                            $extensionComparisonRequest=$extensionRequest;
                            $extensionComparisonVerified=$paymentSummary['verified_paid'];
                            require __DIR__.'/../includes/guest_extension_comparison.php';
                        else: ?>
                        <div class="bc-price-row">

                            <span>Total Booking Amount</span>

                            <strong>
                                ₱<?= number_format(
                                    $totalCents / 100,
                                    2
                                ) ?>
                            </strong>

                        </div>

                        <div class="bc-price-row bc-deposit-row">

                            <span>Required Downpayment</span>

                            <strong>
                                ₱<?= number_format(
                                    $depositCents / 100,
                                    2
                                ) ?>
                            </strong>

                        </div>

                        <div class="bc-price-row">

                            <span><?= $paymentSummary['demo_booking'] ? 'Verified simulated credits' : 'Verified net payments' ?></span>
                            <strong>&#8369;<?= number_format($verifiedCents/100,2) ?></strong>
                        </div>

                        <div class="bc-price-row">
                            <span><?= in_array($displayStatus,['Cancelled','Declined','Expired'],true)?'Remaining booking charges':'Outstanding balance' ?></span>

                            <strong>
                                ₱<?= number_format(
                                    $balanceCents / 100,
                                    2
                                ) ?>
                            </strong>

                        </div>

                        <?php endif; ?>
                        <div class="bc-divider"></div>

                        <p class="bc-summary-note">
                            <?php if (!empty($extensionRequest['active_hold'])): ?>
                                The proposed extension is awaiting approval. <?= $paymentSummary['demo_booking'] ? 'Classroom simulation only.' : '' ?>
                            <?php else: ?>
                            <?php if ($currentStatus === 'Cancelled'): ?>
                                This reservation was cancelled. See the cancellation decision for any approved refund.
                            <?php elseif (in_array($displayStatus,['Declined','Expired'],true)): ?>
                                This reservation is closed. No further booking payment is due.
                            <?php elseif ($currentStatus === 'Cancellation Requested'): ?>
                                Cancellation is awaiting review. Contact reception regarding any submitted classroom evidence.
                            <?php elseif ($currentStatus === 'Confirmed' && $balanceCents > 0): ?>
                                Simulate settlement of your remaining balance at reception. <?= $paymentSummary['demo_booking'] ? 'Classroom simulation only.' : '' ?>
                            <?php elseif (in_array($currentStatus,['Checked In','Checked Out','Completed'],true) && $balanceCents>0): ?>
                                A payment balance remains in the hotel records. Contact reception for reconciliation.
                            <?php elseif ($balanceCents === 0): ?>
                                No outstanding balance. <?= $paymentSummary['demo_booking'] ? 'Classroom credits only, not actual revenue.' : '' ?>
                            <?php else: ?>
                                Your reservation is confirmed after the required downpayment is reviewed and approved by an administrator.
                            <?php endif; ?>
                            <?php endif; ?>
                        </p>

                    </div>

                </section>

            </aside>

        </div>

        <!-- RETURN LINK -->

        <div class="bc-bottom-links">

            <a href="../index.php">
                Return to Home
            </a>

        </div>

    </div>

</main>

<?php if ($cancellationQuote!==null): ?>
<dialog id="bcCancellationModal" class="bc-feedback-modal bc-cancellation-modal" aria-labelledby="bcCancellationTitle">
    <div class="bc-modal-content">
        <h2 id="bcCancellationTitle">Request cancellation</h2>
        <p>Reservation <?= e($currentBooking['reservation_Reference']) ?></p>
        <p>Check-in: <?= e(date('M j, Y, g:i A',strtotime($currentBooking['checkin_Date']))) ?> (PHT)</p>
        <p>Full refund deadline: <?= e(date('M j, Y, g:i A',strtotime($currentBooking['refund_Deadline']))) ?> (PHT)</p>
        <p><strong><?= $cancellationQuote['full_refund']?'Within full-refund deadline':'Late cancellation: downpayment forfeiture applies' ?></strong></p>
        <div class="bc-cancellation-totals">
            <div><span>Verified net payments</span><strong>&#8369;<?= number_format($verifiedCents/100,2) ?></strong></div>
            <div><span>Estimated refund from verified payments</span><strong>&#8369;<?= number_format($cancellationQuote['refund_cents']/100,2) ?></strong></div>
            <?php if ($pendingRefundEstimate && $pendingRefundEstimate['pending']>0): ?>
                <div><span>Submitted downpayment (unverified)</span><strong>&#8369;<?= number_format($pendingRefundEstimate['pending']/100,2) ?></strong></div>
                <div><span>Potential total refund if verified</span><strong>&#8369;<?= number_format($pendingRefundEstimate['potential']/100,2) ?></strong></div>
            <?php endif; ?>
            <div><span>Estimated retained amount</span><strong>&#8369;<?= number_format($cancellationQuote['retained_cents']/100,2) ?></strong></div>
        </div>
        <p><?= $pendingRefundEstimate && $pendingRefundEstimate['pending']>0?'Awaiting payment verification. The potential refund assumes the submitted payment is verified; the Admin must confirm receipt before finalizing the refund.':'Amounts are estimates based on verified payments.' ?> <?= $paymentSummary['demo_booking']?'Classroom simulation only.':'' ?></p>
        <form method="POST" action="../actions/request_cancellation.php" class="bc-payment-form" novalidate>
            <input type="hidden" name="auth_token" value="<?= e($_SESSION['auth_token']) ?>">
            <input type="hidden" name="booking_id" value="<?= (int)$booking['booking_id'] ?>">
            <input type="hidden" name="refund_cents" value="<?= $cancellationQuote['refund_cents'] ?>">
            <input type="hidden" name="retained_cents" value="<?= $cancellationQuote['retained_cents'] ?>">
            <input type="hidden" name="full_refund" value="<?= $cancellationQuote['full_refund']?'1':'0' ?>">
            <input type="hidden" name="shown_checkin" value="<?= e($currentBooking['checkin_Date']) ?>">
            <input type="hidden" name="shown_checkout" value="<?= e($currentBooking['checkout_Date']) ?>">
            <?php if ($extensionRequest && $extensionRequest['active_hold']): ?><p><?= $extensionRequest['payment_ID']!==null?'The Admin must review your submitted extension payment when deciding this cancellation.':'Requesting cancellation will close the unpaid extension hold. If you already sent additional funds, inform reception for reconciliation.' ?></p><?php endif; ?>
            <?php renderReasonField('guest_cancel','reason','Reason for cancellation'); ?>
            <label class="bc-cancellation-confirm"><input type="checkbox" name="confirmed" value="1"> I understand the estimated refund and request cancellation.</label>
            <button class="bc-primary-btn" type="submit">Submit request</button>
        </form>
        <form method="dialog"><button class="bc-secondary-link" type="submit">Close</button></form>
    </div>
</dialog>
<?php endif; ?>

<?php if ($canSubmitPayment || ($extensionRequest && $extensionRequest['active_hold'] && paymentAmountCents($extensionRequest['topup_Amount']) > 0 && $extensionRequest['payment_ID'] === null)): ?>
<dialog id="bcPaymentQrModal" class="bc-feedback-modal" aria-labelledby="bcPaymentQrTitle" aria-describedby="bcPaymentQrNotice">
    <div class="bc-modal-content">
        <h2 id="bcPaymentQrTitle">Payment QR preview</h2>
        <p id="bcPaymentQrAmount"></p>
        <p id="bcPaymentQrNotice"><strong>Classroom simulation only.</strong> Do not scan or send money. Use a fictional receipt and test reference to continue.</p>
        <div class="bc-payment-qr-preview">
            <img class="bc-payment-qr" src="../assets/images/gcash_qr.jpg" alt="GCash payment QR preview" loading="lazy">
            <span aria-hidden="true">DEMO ONLY</span>
        </div>
        <form method="dialog"><button type="submit" class="bc-modal-btn" autofocus>Continue to receipt</button></form>
    </div>
</dialog>
<?php endif; ?>

<!-- ========================================
     PAYMENT FEEDBACK MODAL
======================================== -->

<dialog
    id="bcFeedbackModal"
    class="bc-feedback-modal"
    data-auto-open="<?= $feedbackMessage !== '' ? 'true' : 'false' ?>"
    aria-labelledby="bcModalTitle"
    aria-describedby="bcModalMessage"
>

    <div class="bc-modal-content">

        <div
            class="bc-modal-icon <?= $feedbackType === 'success'
                ? 'bc-modal-success'
                : 'bc-modal-error' ?>"
        >
            <?= $feedbackType === 'success' ? '✓' : '!' ?>
        </div>

        <h2 id="bcModalTitle">
            <?= e($feedbackTitle) ?>
        </h2>

        <p id="bcModalMessage">
            <?= e($feedbackMessage) ?>
        </p>

        <form method="dialog">

            <button
                type="submit"
                class="bc-modal-btn"
            >
                Okay
            </button>

        </form>

    </div>

</dialog>

        <!-- FOOTER -->
        <?php require __DIR__.'/../includes/public_footer.php'; ?>

        <script src="../assets/js/navbar.js?v=8" defer></script>
        <script src="../assets/js/reason_fields.js?v=1" defer></script>
        <script src="../assets/js/booking_created.js?v=7" defer></script>
        <script src="../assets/js/reservation_copy.js?v=1" defer></script>
        <script src="../assets/js/guest_reservation_refresh.js?v=2" defer></script>
</body>
</html>
