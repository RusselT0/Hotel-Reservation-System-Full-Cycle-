<?php

require_once __DIR__ . '/../includes/auth_session.php';
require_once __DIR__.'/../includes/reason_fields.php';
require_once __DIR__ . '/../includes/database.php';
$user = authRequireRoles($pdo, ['Admin'], '../pages/login.php', '../pages/auth_account.php');
require_once __DIR__ . '/../includes/admin_reservations.php';
require_once __DIR__ . '/../includes/admin_reservation_actions.php';
require_once __DIR__ . '/../includes/payment_balance.php';
require_once __DIR__ . '/../includes/payment_methods.php';
require_once __DIR__ . '/../includes/demo_stay_clock.php';
require_once __DIR__ . '/../includes/admin_cancellation.php';
require_once __DIR__ . '/../includes/admin_refund.php';
require_once __DIR__ . '/../includes/admin_rescheduling.php';
require_once __DIR__ . '/../includes/admin_stay_extension.php';
require_once __DIR__ . '/../includes/online_booking_dates.php';

$adminSection = 'reservations';
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$statusID = filter_input(INPUT_GET, 'status', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$statusID = $statusID === false ? null : $statusID;
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$detailID = filter_input(INPUT_GET, 'detail', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$feedback = $_SESSION['admin_reservation_feedback'] ?? '';
unset($_SESSION['admin_reservation_feedback']);
$refundDraft=$_SESSION['refund_draft']??[];
unset($_SESSION['refund_draft']);
if (($refundDraft['booking_id']??null)!==$detailID || isset($_GET['clear_refund'])) $refundDraft=[];
$statuses = [];
$list = null;
$detail = null;
$settlementMethods = [];

if (strlen($search) > 190) {
    $search = '';
    $feedback = 'Search text is too long. Please enter a shorter search.';
}

try {
    $statuses = adminReservationStatuses($pdo);
    if ($statusID !== null && !in_array($statusID, array_map('intval', array_column($statuses, 'booking_Status_ID')), true)) {
        $statusID = null;
        $feedback = 'The selected reservation status is unavailable.';
    }
    $list = adminReservationList($pdo, $search, $statusID, $page);
    if ($detailID !== null) {
        $detail = $detailID ? adminReservationDetails($pdo, $detailID) : null;
        if ($detail) $settlementMethods=reservationPaymentMethods($pdo);
        if (!$detail) $feedback = 'The selected reservation was not found.';
    }
} catch (Throwable $e) {
    error_log('Admin reservations: ' . $e->getMessage());
    $feedback = 'Unable to load reservation information. Please try again.';
}

function reservationUrl(string $search, ?int $status, int $page, ?int $detail = null): string {
    $query = ['q' => $search, 'status' => $status, 'page' => $page, 'detail' => $detail];
    return 'reservations.php?' . http_build_query(array_filter($query, static fn($v) => $v !== null && $v !== ''));
}

function reservationMoney($value): string {
    return '₱' . number_format((float)$value, 2);
}

function reservationDate(?string $value, bool $time = false): string {
    return $value ? date($time ? 'M j, Y · g:i A' : 'M j, Y', strtotime($value)) : '—';
}

function renderAdminReceiptPreview(int $paymentID, string $label, array $parameters = []): void {
    $download = 'payment_receipt.php?' . http_build_query(['id'=>$paymentID] + $parameters);
    $preview = $download . '&inline=1';
    ?>
    <figure class="admin-receipt-preview">
        <a href="<?= authEscape($preview) ?>" target="_blank" rel="noopener noreferrer" aria-label="Open full-size <?= authEscape($label) ?> in a new tab">
            <img src="<?= authEscape($preview) ?>" alt="<?= authEscape($label) ?>" loading="lazy" decoding="async">
        </a>
        <figcaption><a href="<?= authEscape($preview) ?>" target="_blank" rel="noopener noreferrer">View full size</a><a href="<?= authEscape($download) ?>">Download <?= authEscape($label) ?></a></figcaption>
    </figure>
    <?php
}

$extensionRequest=$detail?latestStayExtensionRequest($pdo,(int)$detail['booking_ID']):null;
$activeExtension=$extensionRequest && $extensionRequest['active_hold'];
$extensionPayment=null;
if ($extensionRequest && $extensionRequest['decision']==='Pending' && $extensionRequest['payment_ID']!==null) {
    foreach ($detail['payments'] as $payment) if ((int)$payment['payment_ID']===(int)$extensionRequest['payment_ID']) { $extensionPayment=$payment; break; }
}
$pendingCancellationPayments=$detail?array_values(array_filter($detail['payments'],fn($p)=>$p['payment_Status_Name']==='Pending')):[];
$cancellationPayment=count($pendingCancellationPayments)===1?$pendingCancellationPayments[0]:null;
$canVerifyCancellationPayment=$cancellationPayment && $cancellationPayment['payment_Type_Name']==='Downpayment'
    && (int)$cancellationPayment['balance_Effect']===1 && (int)$cancellationPayment['counts_As_Paid']===0
    && cancellationHasReviewableEvidence($cancellationPayment)
    && paymentAmountCents($cancellationPayment['amount'])>0
    && paymentAmountCents($cancellationPayment['amount'])===paymentAmountCents($extensionPayment && $extensionPayment['payment_ID']===$cancellationPayment['payment_ID']?$extensionRequest['topup_Amount']:$detail['required_Downpayment']);
$canReschedule = $detail && !$activeExtension && $detail['booking_status']==='Confirmed' && $detail['reschedule_future']
    && $detail['refund_Deadline'] && !$detail['rescheduling_history'] && $detail['rooms']
    && !array_filter($detail['rooms'],fn($r)=>!$r['room_bookable'] || $r['checked_In_At']!==null || $r['checked_Out_At']!==null)
    && !array_filter($detail['payments'],fn($p)=>$p['payment_Status_Name']==='Pending')
    && !array_filter($detail['cancellations'],fn($r)=>$r['decision']==='Pending');
$extensionInHouse=$detail && $detail['booking_status']==='Checked In';
$extensionClock=$extensionInHouse?bookingDemoStayClock((int)$detail['booking_ID'],(bool)$detail['demo_booking']):null;
$canExtend=$detail && !$activeExtension && $detail['refund_Deadline'] && $detail['rooms']
    && ($extensionInHouse?((bool)$detail['simulated_arrival']===($extensionClock!==null) && ($extensionClock!==null?$extensionClock<$detail['checkout_Date']:$detail['settlement_stay_valid'])):($detail['booking_status']==='Confirmed' && $detail['reschedule_future']))
    && !array_filter($detail['rooms'],fn($r)=>!$r['extension_ready'] || $r['checked_Out_At']!==null || ($extensionInHouse!==($r['checked_In_At']!==null)))
    && !array_filter($detail['payments'],fn($p)=>$p['payment_Status_Name']==='Pending')
    && !array_filter($detail['cancellations'],fn($r)=>$r['decision']==='Pending');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reservations | Bella Vista Hotel</title>
    <link rel="stylesheet" href="../assets/css/global_style.css?v=11">
    <link rel="stylesheet" href="../assets/css/admin_dashboard.css?v=12">
    <link rel="stylesheet" href="../assets/css/admin_reservations.css?v=14">
    <link rel="stylesheet" href="../assets/css/reason_fields.css?v=1">
    <script src="../assets/js/reason_fields.js?v=2" defer></script>
    <script src="../assets/js/admin_reservations.js?v=4" defer></script>
    <script src="../assets/js/admin_dialogs.js?v=2" defer></script>
    <script src="../assets/js/admin_rescheduling.js?v=1" defer></script>
    <script src="../assets/js/admin_stay_extension.js?v=4" defer></script>
    <script src="../assets/js/admin_receipt_preview.js?v=1" defer></script>
<?php include __DIR__."/../includes/theme_head.php"; ?>
</head>
<body class="admin-page">
    <a class="admin-skip" href="#admin-main">Skip to main content</a>
    <?php require __DIR__ . '/../includes/admin_sidebar.php'; ?>
    <div class="admin-workspace">
        <header class="admin-topbar">
            <div><p class="admin-breadcrumb">Management / Reservations</p><p class="admin-topbar-title">Administration</p></div>
            <?php require __DIR__.'/../includes/admin_account_menu.php'; ?>
        </header>
        <main class="admin-main" id="admin-main">
            <section class="admin-welcome">
                <div><p class="admin-eyebrow">Reservation management</p><h1>Reservations</h1><p>Search bookings and review guest, room, and payment information.</p></div>
                <span class="admin-workspace-badge">Reservation review</span>
            </section>

            <section class="reservation-panel admin-section" aria-labelledby="reservations-heading">
                <div class="admin-section-heading">
                    <h2 id="reservations-heading">Reservation records</h2>
                    <span class="admin-subtle"><?= $list ? number_format($list['total']) . ' matching records' : 'Records unavailable' ?></span>
                </div>
                <form method="GET" action="reservations.php" class="reservation-filter" novalidate>
                    <label>Search bookings<input name="q" type="search" maxlength="190" value="<?= authEscape($search) ?>" placeholder="Guest, email, room or reference"></label>
                    <label>Booking status<select name="status"><option value="">All statuses</option>
                        <?php foreach ($statuses as $status): ?>
                            <option value="<?= (int)$status['booking_Status_ID'] ?>" <?= $statusID === (int)$status['booking_Status_ID'] ? 'selected' : '' ?>><?= authEscape($status['booking_Status_Name']) ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <button class="reservation-button" type="submit">Search</button>
                    <a class="reservation-secondary" href="reservations.php">Reset</a>
                </form>

                <?php if ($list !== null): ?>
                    <div class="reservation-table-wrap" tabindex="0" aria-label="Reservation records, scroll horizontally if needed">
                        <table class="reservation-table">
                            <thead><tr><th scope="col">Booking / guest</th><th scope="col">Room</th><th scope="col">Stay dates</th><th scope="col">Total amount</th><th scope="col">Booking status</th><th scope="col">Payment records</th><th scope="col">Details</th></tr></thead>
                            <tbody>
                            <?php foreach ($list['rows'] as $row): ?>
                                <tr>
                                    <td><strong>#<?= (int)$row['booking_ID'] ?></strong><span><?= authEscape($row['guest_name']) ?></span><small><?= authEscape($row['reservation_Reference']) ?></small></td>
                                    <td><?= authEscape($row['room_codes'] ?? 'Not assigned') ?></td>
                                    <td><?= authEscape(reservationDate($row['checkin_Date'])) ?><span>to <?= authEscape(reservationDate($row['checkout_Date'])) ?></span></td>
                                    <td><strong><?= authEscape(reservationMoney($row['booking_Amount'])) ?></strong><small>Deposit <?= authEscape(reservationMoney($row['required_Downpayment'])) ?></small></td>
                                    <td><span class="reservation-status" data-status="<?= authEscape($row['hold_expired']?'Expired':$row['booking_status']) ?>"><?= authEscape($row['hold_expired']?'Expired':$row['booking_status']) ?></span><?php if ($row['hold_expired']): ?><small>Hold expired</small><?php endif; ?></td>
                                    <td><?= authEscape($row['payment_statuses'] ?? 'No payment records') ?><small><?= $row['demo_booking'] ? 'Verified demo credit: ' : 'Verified net: ' ?><?= authEscape(reservationMoney($row['verified_paid'])) ?></small></td>
                                    <td><a class="reservation-detail-link" href="<?= authEscape(reservationUrl($search, $statusID, $list['page'], (int)$row['booking_ID'])) ?>">View</a></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$list['rows']): ?><tr><td colspan="7" class="reservation-empty">No reservations match these filters.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <nav class="reservation-pagination" aria-label="Reservation pages">
                        <span>Page <?= $list['page'] ?> of <?= $list['pages'] ?></span>
                        <?php if ($list['page'] > 1): ?><a href="<?= authEscape(reservationUrl($search, $statusID, $list['page'] - 1)) ?>">Previous</a><?php endif; ?>
                        <?php if ($list['page'] < $list['pages']): ?><a href="<?= authEscape(reservationUrl($search, $statusID, $list['page'] + 1)) ?>">Next</a><?php endif; ?>
                    </nav>
                <?php endif; ?>
            </section>
        </main>
        <footer class="admin-footer">Bella Vista Hotel &amp; Events Place &middot; Administration</footer>
    </div>

    <?php if ($detail): ?>
        <?php $roomBlocked = !$detail['rooms'] || (bool)array_filter($detail['rooms'], static fn($room) => !$room['room_ready']);
        // Approval only needs the room to be bookable; physical readiness is enforced at check-in.
        $approvalBlocked = !$detail['rooms'] || (bool)array_filter($detail['rooms'], static fn($room) => !$room['room_bookable']); ?>
        <dialog id="reservationDetails" class="reservation-dialog" aria-labelledby="reservation-details-title">
            <div class="reservation-dialog-heading"><div><p class="admin-eyebrow">Reservation record</p><h2 id="reservation-details-title">Booking #<?= (int)$detail['booking_ID'] ?></h2></div><form method="dialog"><button type="submit" class="reservation-secondary">Close</button></form></div>
            <span class="reservation-status" data-status="<?= authEscape($detail['hold_expired']?'Expired':$detail['booking_status']) ?>"><?= authEscape($detail['hold_expired']?'Expired':$detail['booking_status']) ?></span>
            <?php if ($detail['simulated_arrival']): ?><span class="reservation-status">Simulated stay timestamps</span><?php endif; ?>
            <?php if ($detail['hold_expired']): ?><span class="reservation-status">Hold expired</span><?php endif; ?>
            <p class="admin-subtle">Classroom simulation: all recorded payments and refunds are simulated.</p>
            <nav class="reservation-tabs" aria-label="Reservation detail sections" hidden></nav>
            <dl class="reservation-details-grid" data-reservation-tab="overview">
                <div><dt>Guest</dt><dd><?= authEscape($detail['guest_name']) ?></dd></div>
                <div><dt>Email</dt><dd><?= authEscape($detail['email_Address']) ?></dd></div>
                <div><dt>Phone</dt><dd><?= authEscape($detail['phone_Number'] ?? '—') ?></dd></div>
                <div><dt>Reservation reference</dt><dd><?= authEscape($detail['reservation_Reference']) ?></dd></div>
                <div><dt>Check-in</dt><dd><?= authEscape(reservationDate($detail['checkin_Date'], true)) ?></dd></div>
                <div><dt>Checkout</dt><dd><?= authEscape(reservationDate($detail['checkout_Date'], true)) ?></dd></div>
                <div><dt>Full refund deadline (PHT)</dt><dd><?= authEscape(reservationDate($detail['refund_Deadline'], true)) ?></dd></div>
                <div><dt>Created</dt><dd><?= authEscape(reservationDate($detail['created_At'], true)) ?></dd></div>
                <div><dt>Hold expiry</dt><dd><?= authEscape(reservationDate($detail['hold_Expires_At'], true)) ?></dd></div>
                <div><dt>Booking total</dt><dd><?= authEscape(reservationMoney($detail['booking_Amount'])) ?></dd></div>
                <div><dt>Required downpayment</dt><dd><?= authEscape(reservationMoney($detail['required_Downpayment'])) ?></dd></div>
                <div><dt><?= $detail['demo_booking'] ? 'Verified simulated credits' : 'Verified net payments' ?></dt><dd><?= authEscape(reservationMoney($detail['verified_paid'])) ?></dd></div>
                <div><dt>Outstanding balance</dt><dd><?= authEscape(reservationMoney(paymentDecimal($detail['hold_expired'] || in_array($detail['booking_status'],['Cancelled','Declined','Expired'],true)?0:paymentBalanceCents($detail['booking_Amount'],$detail['verified_paid'])))) ?></dd></div>
            </dl>
            <?php if ($detail['email_history']): ?>
                <section class="reservation-detail-section" data-reservation-tab="overview">
                    <details class="reservation-history"><summary>Email notification history</summary>
                        <?php foreach($detail['email_history'] as $emailEvent): ?>
                            <article><strong><?= $emailEvent['action_Type']==='Email Accepted'?'Accepted by local SMTP':'Email unavailable' ?></strong><p><?= authEscape(ucfirst(str_replace('_',' ',$emailEvent['remarks']))) ?> · <?= authEscape(reservationDate($emailEvent['action_Date'],true)) ?> (PHT)</p></article>
                        <?php endforeach; ?>
                    </details>
                </section>
            <?php endif; ?>
            <?php if ($detail['rescheduling_history'] || $detail['booking_status']==='Confirmed'): ?>
                <section class="reservation-detail-section" data-reservation-tab="stay"><h3>Rescheduling</h3>
                    <?php if ($detail['rescheduling_history']): ?><details class="reservation-history"><summary>Rescheduling history</summary><?php foreach ($detail['rescheduling_history'] as $change): ?>
                        <article><strong>Rescheduled <?= authEscape(reservationDate($change['action_Date'],true)) ?> (PHT)</strong><p><?= authEscape($change['remarks']) ?></p></article>
                    <?php endforeach; ?></details><?php endif; ?>
                    <?php if ($canReschedule): ?>
                        <button type="button" class="reservation-button" data-open-dialog="rescheduleReservation">Reschedule reservation</button>
                    <?php elseif ($activeExtension): ?><p>Resolve the pending extension request before rescheduling.</p>
                    <?php elseif (!$detail['rescheduling_history']): ?>
                        <p>Rescheduling requires a confirmed future stay, rooms with verified cleaning, and resolved payments and cancellation requests.</p>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
            <?php if ($detail['extension_history'] || in_array($detail['booking_status'],['Confirmed','Checked In'],true)): ?>
                <section class="reservation-detail-section" data-reservation-tab="stay"><h3>Stay extensions</h3>
                    <?php if ($extensionRequest && $extensionRequest['decision']==='Pending'): ?>
                        <article><strong><?= $extensionPayment?'Additional downpayment awaiting verification':($activeExtension?'Awaiting extension downpayment':'Extension hold inactive or expired') ?></strong><p>Proposed checkout: <?= authEscape(reservationDate($extensionRequest['new_Checkout'],true)) ?> (PHT)</p><p>Revised total: <?= authEscape(reservationMoney($extensionRequest['new_Total'])) ?> | Required downpayment: <?= authEscape(reservationMoney($extensionRequest['new_Deposit'])) ?></p><p>Additional downpayment: <?= authEscape(reservationMoney($extensionRequest['topup_Amount'])) ?> | Submission deadline: <?= authEscape(reservationDate($extensionRequest['expires_At'],true)) ?> (PHT)</p><p>Original reservation dates remain in effect until approved.</p></article>
                        <div class="reservation-decision">
                        <?php if ($activeExtension && $detail['settlement_stay_valid']): ?>
                            <form method="POST" action="reservation_decision.php" novalidate>
                                <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="booking_id" value="<?= (int)$detail['booking_ID'] ?>"><input type="hidden" name="extension_request_id" value="<?= (int)$extensionRequest['request_ID'] ?>">
                                <input type="hidden" name="decision" value="confirm_extension"><input type="hidden" name="extension_review_token" value="<?= authEscape(adminExtensionReviewToken($detail,$detail['rooms'],paymentAmountCents($detail['verified_paid']),$_SESSION['auth_token'],null)) ?>">
                                <input type="hidden" name="preview_extension_charge" value="<?= authEscape(paymentDecimal(paymentAmountCents($extensionRequest['new_Total'])-paymentAmountCents($extensionRequest['old_Total']))) ?>"><input type="hidden" name="preview_extension_total" value="<?= authEscape($extensionRequest['new_Total']) ?>"><input type="hidden" name="preview_extension_deposit" value="<?= authEscape($extensionRequest['new_Deposit']) ?>"><input type="hidden" name="preview_extension_topup" value="<?= authEscape($extensionRequest['topup_Amount']) ?>"><input type="hidden" name="preview_extension_due" value="<?= authEscape(paymentDecimal(paymentAmountCents($extensionRequest['new_Total'])-paymentAmountCents($detail['verified_paid'])-paymentAmountCents($extensionRequest['topup_Amount']))) ?>">
                                <?php if (paymentAmountCents($extensionRequest['topup_Amount'])>0): ?>
                                    <?php if ($extensionPayment): ?>
                                        <input type="hidden" name="extension_payment_token" value="<?= authEscape(adminPaymentReviewToken($extensionPayment,$_SESSION['auth_token'])) ?>">
                                        <p>Submitted via <?= authEscape($extensionPayment['payment_Method_Name']) ?>. Reference: <?= authEscape($extensionPayment['reference_No']) ?></p>
                                        <?php if ($extensionPayment['has_receipt']): renderAdminReceiptPreview((int)$extensionPayment['payment_ID'],'extension payment receipt'); else: ?><p>No valid receipt image available.</p><?php endif; ?>
                                    <?php else: ?>
                                    <label>Payment method<select name="extension_method_id"><option value="">Select method</option><?php foreach ($settlementMethods as $method): ?><option value="<?= (int)$method['payment_Method_ID'] ?>"><?= authEscape($method['payment_Method_Name']) ?></option><?php endforeach; ?></select></label>
                                    <label>Simulated amount received (PHP)<input name="extension_amount_received" type="text" inputmode="decimal" maxlength="13" autocomplete="off" placeholder="0.00" required></label>
                                    <button type="button" class="reservation-secondary" data-use-payment-amount="preview_extension_topup" data-payment-target="extension_amount_received" data-payment-confirmation="extension_received">Use required downpayment</button>
                                    <label>Digital transaction reference (leave blank for Cash)<input type="text" name="extension_reference" maxlength="40" autocomplete="off"></label>
                                    <?php endif; ?>
                                    <?php if ($detail['demo_booking']): ?><label class="reservation-review-check"><input type="checkbox" name="extension_demo" value="1"> Confirm classroom simulation.</label><?php endif; ?>
                                    <label class="reservation-review-check"><input type="checkbox" name="extension_received" value="1"> I verified the exact simulated additional downpayment.</label>
                                <?php endif; ?>
                                <label class="reservation-review-check"><input type="checkbox" name="extension_consent" value="1"> The guest agreed to the quoted dates and charges.</label>
                                <button class="reservation-button" type="submit"><?= paymentAmountCents($extensionRequest['topup_Amount'])>0?'Approve paid extension':'Approve extension' ?></button>
                            </form>
                        <?php endif; ?>
                            <form method="POST" action="reservation_decision.php" novalidate><input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="booking_id" value="<?= (int)$detail['booking_ID'] ?>"><input type="hidden" name="extension_request_id" value="<?= (int)$extensionRequest['request_ID'] ?>"><?php if ($extensionPayment): ?><input type="hidden" name="extension_payment_token" value="<?= authEscape(adminPaymentReviewToken($extensionPayment,$_SESSION['auth_token'])) ?>"><?php if ($extensionPayment['has_receipt'] && !($activeExtension && $detail['settlement_stay_valid'])) renderAdminReceiptPreview((int)$extensionPayment['payment_ID'],'extension payment receipt'); ?><?php endif; ?><label class="reservation-review-check"><input type="checkbox" name="extension_no_funds" value="1"> No additional funds remain unrecorded or unreconciled.</label><button type="submit" class="reservation-decline" name="decision" value="decline_extension">Close extension request</button></form>
                            <?php if ($extensionPayment && $detail['booking_status']==='Confirmed' && !$detail['settlement_stay_valid']): ?>
                                <form method="POST" action="reservation_decision.php" novalidate><input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="booking_id" value="<?= (int)$detail['booking_ID'] ?>"><input type="hidden" name="extension_request_id" value="<?= (int)$extensionRequest['request_ID'] ?>"><input type="hidden" name="extension_payment_token" value="<?= authEscape(adminPaymentReviewToken($extensionPayment,$_SESSION['auth_token'])) ?>"><label class="reservation-review-check"><input type="checkbox" name="extension_reconcile_received" value="1"> I verified the submitted classroom receipt. Record the credit for no-show refund review and close the extension.</label><button class="reservation-button" type="submit" name="decision" value="decline_extension">Reconcile received payment</button></form>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($detail['extension_history']): ?><details class="reservation-history"><summary>Extension history (<?= count($detail['extension_history']) ?>)</summary><?php foreach ($detail['extension_history'] as $change): ?>
                        <article><strong>Extended <?= authEscape(reservationDate($change['action_Date'],true)) ?> (PHT)</strong><p><?= authEscape($change['remarks']) ?></p></article>
                    <?php endforeach; ?></details><?php endif; ?>
                    <?php if ($canExtend): ?><button type="button" class="reservation-button" data-open-dialog="extendReservation">Extend stay</button>
                    <?php elseif (!$activeExtension && in_array($detail['booking_status'],['Confirmed','Checked In'],true)): ?><p>Extensions require an eligible stay, available assigned rooms, the correct stay clock and resolved payment records.</p><?php endif; ?>
                </section>
            <?php endif; ?>
            <section class="reservation-detail-section" data-reservation-tab="overview"><h3>Rooms &amp; facilities</h3>
                <?php foreach ($detail['rooms'] as $room): ?>
                    <p><?= $room['floor_Number'] !== null ? 'Floor '.authEscape($room['floor_Number']) : 'Floor not assigned' ?> &middot; Current room status: <?= authEscape($room['room_Status_Name']) ?> &middot; <?= $room['room_ready'] ? 'Physically ready' : 'Unavailable for new arrivals' ?></p>
                    <article><strong><?= authEscape($room['room_Code'] . ' · ' . $room['room_Type']) ?></strong><p><?= (int)$room['num_Guest'] ?> guest(s), <?= (int)$room['included_Guests_Snapshot'] ?> included · <?= authEscape(reservationMoney($room['nightly_Rate'])) ?>/night · Extra guest fee <?= authEscape(reservationMoney($room['extra_Guest_Fee'])) ?> per additional guest, once per reservation</p><p>Actual check-in: <?= authEscape(reservationDate($room['checked_In_At'], true)) ?> · Actual checkout: <?= authEscape(reservationDate($room['checked_Out_At'], true)) ?></p></article>
                <?php endforeach; ?>
                <?php if (!$detail['rooms']): ?><p>No room records.</p><?php endif; ?>
            </section>
            <section class="reservation-detail-section" data-reservation-tab="overview"><h3>Add-ons</h3>
                <?php foreach ($detail['addons'] as $addon): ?><article><strong><?= authEscape($addon['addon_Name']) ?></strong><p><?= (int)$addon['quantity'] ?> × <?= authEscape(reservationMoney($addon['unit_Price'])) ?></p></article><?php endforeach; ?>
                <?php if (!$detail['addons']): ?><p>No add-ons selected.</p><?php endif; ?>
            </section>
            <section class="reservation-detail-section" data-reservation-tab="payments"><h3>Payment records</h3>
                <?php foreach ($detail['payments'] as $payment): ?>
                    <article>
                        <strong><?= authEscape($payment['payment_Type_Name'] . ' · ' . reservationMoney($payment['amount'])) ?></strong>
                        <p><?= authEscape($payment['payment_Method_Name'] . ' · ' . $payment['payment_Status_Name']) ?></p>
                        <p>Reference: <?= authEscape($payment['reference_No'] ?? '-') ?> · Payment date: <?= authEscape(reservationDate($payment['payment_Date'], true)) ?></p>
                        <?php if ($payment['evidence_ID']): ?>
                            <?php if ($payment['has_receipt']): ?>
                                <p>Submitted classroom payment evidence</p>
                                <?php renderAdminReceiptPreview((int)$payment['payment_ID'],'payment receipt'); ?>
                            <?php else: ?><p>No valid receipt image available.</p><?php endif; ?>
                        <?php endif; ?>
                        <?php if ($payment['refund_record_ID']): ?>
                            <p><?= $payment['refund_demo']?'Classroom simulated refund':'Recorded refund' ?></p>
                            <?php if ($payment['refund_has_receipt']) renderAdminReceiptPreview((int)$payment['payment_ID'],'refund proof',['refund'=>1]); ?>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
                <?php if (!$detail['payments']): ?><p>No payment records.</p><?php endif; ?>
                <?php foreach ($detail['payment_rejections'] as $rejection): ?>
                    <article><strong>Payment rejection · <?= authEscape(reservationDate($rejection['action_Date'], true)) ?></strong><p><?= authEscape($rejection['remarks']) ?></p></article>
                <?php endforeach; ?>
                <?php foreach ($detail['receipt_history'] as $revision): ?>
                    <article><strong>Previous rejected receipt</strong><p>Submitted <?= authEscape(reservationDate($revision['submitted_At'], true)) ?></p><?php if ($revision['has_receipt']): renderAdminReceiptPreview((int)$revision['payment_ID'],'archived receipt',['history'=>(int)$revision['history_ID']]); else: ?><p>No valid archived receipt image available.</p><?php endif; ?></article>
                <?php endforeach; ?>
            </section>
            <?php if (in_array($detail['booking_status'],['Pending Payment','Pending Approval','Confirmed','Cancellation Requested'],true) && $detail['settlement_stay_valid'] && !array_filter($detail['rooms'],fn($r)=>$r['checked_In_At']!==null)): ?>
                <section class="reservation-detail-section reservation-decision" data-reservation-tab="cancellation"><h3>Hotel-initiated cancellation</h3><p>Use when the hotel cannot honor the reservation. All verified net payments are refundable, regardless of the cancellation deadline.</p>
                    <form method="POST" action="reservation_decision.php" novalidate>
                        <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="booking_id" value="<?= (int)$detail['booking_ID'] ?>"><input type="hidden" name="hotel_review_token" value="<?= authEscape(hotelCancellationReviewToken($detail,$_SESSION['auth_token'])) ?>">
                        <?php if ($pendingCancellationPayments): ?>
                            <?php foreach ($pendingCancellationPayments as $pendingPayment): ?>
                                <p>Pending payment #<?= (int)$pendingPayment['payment_ID'] ?> · <?= authEscape(reservationMoney($pendingPayment['amount'])) ?> · Reference: <?= authEscape($pendingPayment['reference_No']??'-') ?></p>
                                <?php if ($pendingPayment['has_receipt']): renderAdminReceiptPreview((int)$pendingPayment['payment_ID'],'pending payment receipt'); else: ?><p>No valid receipt image available.</p><?php endif; ?>
                            <?php endforeach; ?>
                            <label>Pending downpayment resolution<select name="payment_resolution"><option value="">Choose after checking classroom evidence</option><?php if ($canVerifyCancellationPayment): ?><option value="received">Verified simulated payment</option><?php endif; ?><option value="not_received">No valid simulated payment</option></select></label>
                                <?php if (!$canVerifyCancellationPayment): ?><p>Payment verification is unavailable because valid matching evidence or the exact required amount is missing. Leave the request pending if further review is needed.</p><?php endif; ?>
                            <?php if($detail['demo_booking']): ?><label class="reservation-review-check"><input type="checkbox" name="cancellation_demo" value="1"> I reviewed the pending payment and confirm this is classroom payment handling.</label><?php endif; ?>
                        <?php endif; ?>
                        <?php renderReasonField('hotel_cancel','hotel_reason','Hotel cancellation reason'); ?>
                        <label class="reservation-review-check"><input type="checkbox" name="confirmed_hotel_cancel" value="1"> I confirm the hotel cannot honor this booking and all simulated payments have been reconciled.</label>
                        <button class="reservation-decline" name="decision" value="hotel_cancel">Cancel on behalf of hotel</button>
                    </form>
                </section>
            <?php endif; ?>
            <?php $noShowClock=bookingDemoStayClock((int)$detail['booking_ID'],(bool)$detail['demo_booking']); ?>
            <?php if ($detail['booking_status']==='Confirmed' && ($noShowClock??$detail['database_now']) >= $detail['checkout_Date'] && !array_filter($detail['rooms'],fn($r)=>$r['checked_In_At']!==null)): ?>
                <section class="reservation-detail-section reservation-decision" data-reservation-tab="cancellation"><h3>No-show management</h3><p>The scheduled stay has ended without a recorded arrival. The downpayment is retained; any eligible excess verified payment is refundable.</p>
                    <?php if ($activeExtension || $pendingCancellationPayments): ?>
                        <p>Resolve the pending extension or payment before recording a no-show.</p>
                    <?php else: ?>
                    <form method="POST" action="reservation_decision.php" novalidate>
                        <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="booking_id" value="<?= (int)$detail['booking_ID'] ?>"><input type="hidden" name="displayed_demo_time" value="<?= authEscape($noShowClock??'') ?>">
                        <?php renderReasonField('no_show','no_show_reason','No-show reason'); ?>
                        <label class="reservation-review-check"><input type="checkbox" name="confirmed_no_show" value="1"> I confirmed the guest never arrived and all payments are reconciled.</label>
                        <button class="reservation-decline" name="decision" value="no_show">Record no-show</button>
                    </form>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
            <?php if (!empty($detail['cancellations'])): ?>
                <section class="reservation-detail-section reservation-decision" data-reservation-tab="cancellation"><h3>Cancellation requests</h3>
                <?php foreach ($detail['cancellations'] as $request): ?>
                    <article><strong><?= authEscape($request['decision']) ?> · <?= authEscape($request['origin']) ?></strong><p>Requested <?= authEscape(reservationDate($request['requested_At'],true)) ?> · Full refund deadline <?= authEscape(reservationDate($request['refund_Deadline'],true)) ?></p><p>Previous status: <?= authEscape($request['previous_status']) ?></p><p>Reason: <?= authEscape($request['reason']) ?></p>
                    <?php if ($request['decision']!=='Pending'): ?><p>Decision reason: <?= authEscape($request['decision_Reason']) ?></p><?php endif; ?>
                    <?php if ($request['decision']==='Approved'): ?><p>Approved refund: <?= authEscape(reservationMoney($request['approved_Refund'])) ?> · Retained: <?= authEscape(reservationMoney($request['retained_Amount'])) ?></p><?php endif; ?></article>
                    <?php if ($request['decision']==='Approved'): ?>
                        <?php $progress=cancellationRefundProgress($pdo,(int)$request['cancellation_ID']); $refundMethods=reservationPaymentMethods($pdo); ?>
                        <article><strong><?= $progress['approved']===0?'No refund required':($progress['due']===0?'Refund completed':($progress['paid']>0?'Partially refunded':'Refund awaiting payout')) ?></strong><p>Recorded: <?= authEscape(reservationMoney(paymentDecimal($progress['paid']))) ?> · Outstanding refund: <?= authEscape(reservationMoney(paymentDecimal($progress['due']))) ?></p></article>
                        <?php foreach ($detail['payments'] as $refundPayment): ?>
                            <?php if ($refundPayment['refund_has_receipt'] && (int)$refundPayment['refund_cancellation_ID']===(int)$request['cancellation_ID']): ?>
                                <article><strong>Recorded refund <?= authEscape(reservationMoney($refundPayment['amount'])) ?></strong><p><?= authEscape($refundPayment['payment_Method_Name']) ?> · Reference: <?= authEscape($refundPayment['reference_No']??'-') ?></p><?php renderAdminReceiptPreview((int)$refundPayment['payment_ID'],'refund proof',['refund'=>1]); ?></article>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <?php if ($progress['due']>0 && $detail['booking_status']==='Cancelled' && $refundMethods): ?>
                        <?php $retryRefund=($refundDraft['cancellation_id']??null)===(int)$request['cancellation_ID']; ?>
                        <form method="POST" action="record_refund.php" enctype="multipart/form-data" novalidate>
                            <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="booking_id" value="<?= (int)$detail['booking_ID'] ?>"><input type="hidden" name="cancellation_id" value="<?= (int)$request['cancellation_ID'] ?>"><input type="hidden" name="shown_due" value="<?= paymentDecimal($progress['due']) ?>">
                            <label>Refund payout method<select name="method_id"><option value="">Choose method</option><?php foreach($refundMethods as $method): ?><option value="<?= (int)$method['payment_Method_ID'] ?>" <?= $retryRefund && (string)$method['payment_Method_ID']===$refundDraft['method_id']?'selected':'' ?>><?= authEscape($method['payment_Method_Name']) ?></option><?php endforeach; ?></select></label>
                            <p>Use any supported method agreed with the guest, up to the total outstanding refund.</p>
                            <?php renderReasonField('alternative_refund','alternative_reason','Alternative payout reason (required if exceeding the amount received via this method)',false,'-'.$request['cancellation_ID'],$retryRefund?$refundDraft['alternative_reason_other']:'',$retryRefund?$refundDraft['alternative_reason']:null); ?>
                            <label class="reservation-review-check"><input type="checkbox" name="guest_agreed" value="1"> I verified the guest's identity and payout details, and confirmed their agreement to this method.</label>
                            <label>Refund amount (PHP)<input name="amount" inputmode="decimal" maxlength="13" value="<?= authEscape($retryRefund?$refundDraft['amount']:paymentDecimal($progress['due'])) ?>"></label>
                            <button type="button" class="reservation-secondary" data-use-payment-amount="shown_due" data-payment-target="amount" data-payment-confirmation="confirmed">Use outstanding refund</button>
                            <label>Digital refund reference (leave empty for cash)<input name="reference" maxlength="40" value="<?= authEscape($retryRefund?$refundDraft['reference']:'') ?>"></label>
                            <?php if($retryRefund && $refundDraft['receipt_selected']): ?><p>Choose the refund receipt again if needed.</p><?php endif; ?>
                            <?php if($retryRefund && $refundDraft['shown_due']!==paymentDecimal($progress['due'])): ?><p>The outstanding refund balance has changed. Review the current amount before confirming again.</p><?php endif; ?>
                            <label>Refund receipt or signed cash acknowledgment (JPG/PNG, max 512 KB)<input type="file" name="receipt" accept="image/jpeg,image/png" data-refund-receipt></label><figure class="admin-receipt-preview" data-refund-preview hidden><img alt="Selected refund receipt preview"><figcaption role="status"></figcaption></figure>
                            <?php if ($detail['demo_booking']): ?><label class="reservation-review-check"><input type="checkbox" name="demo" value="1"> This is a classroom simulated refund. No actual funds are sent; proof image is optional.</label><?php endif; ?>
                            <label class="reservation-review-check"><input type="checkbox" name="confirmed" value="1"> I confirmed the simulated refund for the verified guest and checked the amount and reference.</label>
                            <div class="reservation-form-actions"><button class="reservation-button" type="submit">Record refund</button><a class="reservation-secondary" href="<?= authEscape(reservationUrl($search,$statusID,$page,(int)$detail['booking_ID']).'&tab=cancellation&clear_refund=1') ?>">Clear form</a></div>
                        </form>
                        <?php elseif ($progress['due']>0): ?><p>No supported refund method is available or the reservation status needs review.</p><?php endif; ?>
                    <?php endif; ?>
                    <?php if ($request['decision']==='Pending' && $detail['booking_status']==='Cancellation Requested'): ?>
                        <?php $totals=cancellationPaymentTotals($pdo,(int)$detail['booking_ID']); $estimate=cancellationRefundQuote($request['refund_Deadline'],$request['policy_Request_At'],$request['origin'],paymentAmountCents($detail['required_Downpayment']),$totals['deposit'],$totals['receipts'],$totals['refunds']); ?>
                        <p><?= $estimate['full_refund']?'Full-refund policy applies.':'Late cancellation policy applies.' ?> Verified net payments: <?= authEscape(reservationMoney($detail['verified_paid'])) ?>. Current estimated refund: <?= authEscape(reservationMoney(paymentDecimal($estimate['refund_cents']))) ?>. Estimated retained amount: <?= authEscape(reservationMoney(paymentDecimal($estimate['retained_cents']))) ?>. Final refund is calculated after payment reconciliation.</p>
                        <form method="POST" action="reservation_decision.php" novalidate>
                            <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="booking_id" value="<?= (int)$detail['booking_ID'] ?>"><input type="hidden" name="cancellation_id" value="<?= (int)$request['cancellation_ID'] ?>"><input type="hidden" name="cancellation_review_token" value="<?= authEscape(adminCancellationReviewToken($request,$detail['payments'],$_SESSION['auth_token'])) ?>">
                            <?php if ($pendingCancellationPayments): ?>
                                <?php foreach ($pendingCancellationPayments as $pendingPayment): ?>
                                    <p>Pending payment #<?= (int)$pendingPayment['payment_ID'] ?> · <?= authEscape(reservationMoney($pendingPayment['amount'])) ?> · Reference: <?= authEscape($pendingPayment['reference_No']??'-') ?></p>
                                    <?php if ($pendingPayment['has_receipt']): renderAdminReceiptPreview((int)$pendingPayment['payment_ID'],'pending payment receipt'); else: ?><p>No valid receipt image available.</p><?php endif; ?>
                                <?php endforeach; ?>
                                <p>Review the pending payment evidence above. Only a valid classroom receipt can be verified. If payment is uncertain, leave the request pending.</p>
                                <label>Pending downpayment resolution <select name="payment_resolution"><option value="">Choose after checking classroom evidence</option><?php if ($canVerifyCancellationPayment): ?><option value="received">Verified simulated payment</option><?php endif; ?><option value="not_received">No valid simulated payment</option></select></label>
                                <?php if (!$canVerifyCancellationPayment): ?><p>Payment verification is unavailable because valid matching evidence or the exact required amount is missing. Leave the request pending if further review is needed.</p><?php endif; ?>
                                <?php if ($detail['demo_booking']): ?><label class="reservation-review-check"><input type="checkbox" name="cancellation_demo" value="1"> I reviewed the pending payment and confirm this is classroom payment handling.</label><?php endif; ?>
                            <?php endif; ?>
                            <label class="reservation-review-check"><input type="checkbox" name="funds_reconciled" value="1"> For approval, I confirmed all simulated credits and outstanding evidence are accounted for.</label>
                            <label for="cancel-decision-<?= (int)$request['cancellation_ID'] ?>">Cancellation decision</label>
                            <select name="decision" id="cancel-decision-<?= (int)$request['cancellation_ID'] ?>" data-reason-context required>
                                <option value="">Select decision</option>
                                <option value="approve_cancellation">Approve cancellation</option>
                                <option value="reject_cancellation">Reject cancellation</option>
                            </select>
                            <div data-reason-choice="approve_cancellation"><?php renderReasonField('approve_cancellation','approve_reason','Approval reason',true,'-'.$request['cancellation_ID']); ?></div>
                            <div data-reason-choice="reject_cancellation"><?php renderReasonField('reject_cancellation','reject_reason','Rejection reason',true,'-'.$request['cancellation_ID']); ?></div>
                            <label class="reservation-review-check"><input type="checkbox" name="confirmed_cancellation" value="1"> I confirm this decision. Approval releases the reserved dates; refund payment is recorded separately.</label>
                            <button class="reservation-button" type="submit">Confirm cancellation decision</button>
                        </form>
                    <?php endif; ?>
                <?php endforeach; ?>
                </section>
            <?php endif; ?>
            <?php if ($detail['booking_status'] === 'Pending Approval'): ?>
                <?php
                $pendingPayments = array_values(array_filter($detail['payments'], static fn($p) => $p['payment_Status_Name'] === 'Pending'));
                $hasVerified = (bool)array_filter($detail['payments'], static fn($p) => (int)$p['counts_As_Paid'] === 1);
                $hasEvidence = (bool)array_filter($detail['payments'], static fn($p) => (bool)$p['evidence_ID']);
                $candidate = count($pendingPayments) === 1 && $pendingPayments[0]['payment_Type_Name'] === 'Downpayment' ? $pendingPayments[0] : null;
                ?>
                <section class="reservation-detail-section reservation-decision" data-reservation-tab="payments"><h3>Reservation decision</h3>
                    <?php if (!(int)$detail['stay_valid']): ?>
                        <p>Approval is unavailable because the selected stay dates have passed.</p>
                    <?php elseif (!$candidate): ?>
                        <p>Approval requires a single pending downpayment record.</p>
                    <?php elseif (empty($candidate['evidence_ID'])): ?>
                        <p class="reservation-approval-blocked"><strong>Receipt required.</strong> This payment has a reference number but no uploaded receipt, so it can't be approved yet. Ask the guest to upload the receipt, or decline the reservation below.</p>
                    <?php elseif ($approvalBlocked): ?>
                        <p>Approval is unavailable while an assigned room is unavailable or requires cleaning. Keep submitted payment evidence for review.</p>
                    <?php else: ?>
                        <form method="POST" action="reservation_decision.php" novalidate>
                            <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
                            <input type="hidden" name="booking_id" value="<?= (int)$detail['booking_ID'] ?>">
                            <input type="hidden" name="payment_id" value="<?= (int)$candidate['payment_ID'] ?>">
                            <input type="hidden" name="payment_review_token" value="<?= authEscape(adminPaymentReviewToken($candidate, $_SESSION['auth_token'])) ?>">
                            <input type="hidden" name="decision" value="approve">
                            <?php if ($hasEvidence): ?>
                                <p>Compare the classroom receipt, reference and required amount. Approval records the simulated required downpayment.</p>
                                <label class="reservation-review-check"><input type="checkbox" name="verified_demo" value="1"> I independently checked the test evidence and understand this is a simulated credit.</label>
                            <?php endif; ?>
                            <label class="reservation-review-check"><input type="checkbox" name="verified_manually" value="1"> I have manually verified the submitted payment.</label>
                            <button type="submit" class="reservation-button"><?= $hasEvidence ? 'Verify demo & approve' : 'Verify payment & approve' ?></button>
                        </form>
                    <?php endif; ?>
                    <?php if ($hasEvidence): ?>
                        <?php if ($candidate && (int)$candidate['is_Demo'] === 1 && !$hasVerified && $detail['stay_valid'] && !$approvalBlocked): ?>
                            <form method="POST" action="reservation_decision.php" novalidate>
                                <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
                                <input type="hidden" name="booking_id" value="<?= (int)$detail['booking_ID'] ?>">
                                <input type="hidden" name="payment_id" value="<?= (int)$candidate['payment_ID'] ?>">
                                <input type="hidden" name="payment_review_token" value="<?= authEscape(adminPaymentReviewToken($candidate, $_SESSION['auth_token'])) ?>">
                                <input type="hidden" name="decision" value="reject_payment">
                                <?php renderReasonField('reject_payment','decline_reason','Payment rejection reason (visible to guest)'); ?>
                                <p>Reject only when the submitted classroom evidence cannot be verified. The guest can retry during a renewed hold; the original receipt is retained.</p>
                                <label class="reservation-review-check"><input type="checkbox" name="no_funds_received" value="1"> I independently confirmed no matching simulated payment was verified.</label>
                                <button type="submit" class="reservation-decline">Reject payment &amp; allow retry</button>
                            </form>
                        <?php endif; ?>
                    <?php elseif (!$hasVerified): ?>
                        <form method="POST" action="reservation_decision.php" novalidate>
                            <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
                            <input type="hidden" name="booking_id" value="<?= (int)$detail['booking_ID'] ?>">
                            <input type="hidden" name="decision" value="decline">
                            <?php renderReasonField('decline','decline_reason','Decline reason'); ?>
                            <p>Declining releases the reservation dates and cancels pending payment records.</p>
                            <button type="submit" class="reservation-decline">Decline reservation</button>
                        </form>
                    <?php else: ?>
                        <p>Decline is unavailable because this reservation has verified payments. Refund handling is not implemented yet.</p>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
            <?php if ($detail['booking_status'] === 'Pending Payment' && !$detail['payments']): ?>
                <section class="reservation-detail-section reservation-decision" data-reservation-tab="payments"><h3>Cash downpayment at reception</h3>
                    <?php if ($detail['hold_expired'] || !$detail['stay_valid'] || empty($detail['hold_Expires_At'])): ?>
                        <p>Cash recording is unavailable because the reservation hold or stay dates are no longer valid.</p>
                    <?php elseif ($approvalBlocked): ?>
                        <p>Cash recording is unavailable while an assigned room is unavailable or requires cleaning. Do not collect cash for this hold.</p>
                    <?php else: ?>
                        <form method="POST" action="reservation_decision.php" novalidate>
                            <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
                            <input type="hidden" name="booking_id" value="<?= (int)$detail['booking_ID'] ?>">
                            <input type="hidden" name="decision" value="cash">
                            <p>Required downpayment: <strong><?= authEscape(reservationMoney($detail['required_Downpayment'])) ?></strong>. Confirm the guest's identity and enter the simulated amount received at reception.</p>
                            <label for="cash-amount">Simulated cash amount received (PHP)</label>
                            <input id="cash-amount" name="cash_amount" type="text" inputmode="decimal" autocomplete="off" maxlength="13" required placeholder="0.00">
                            <button type="button" class="reservation-secondary" data-payment-value="<?= authEscape(paymentDecimal(paymentAmountCents($detail['required_Downpayment']))) ?>" data-payment-target="cash_amount" data-payment-confirmation="cash_received">Use required downpayment</button>
                            <p>Leave this reservation pending if the simulated cash payment has not been completed.</p>
                            <label class="reservation-review-check"><input type="checkbox" name="cash_received" value="1"> I verified that the simulated cash downpayment was completed and the entered amount is correct.</label>
                            <button type="submit" class="reservation-button">Record cash &amp; confirm</button>
                        </form>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
            <?php if (demoStayClockAvailable() && $detail['demo_hold_eligible']): ?>
                <section class="reservation-detail-section reservation-decision" data-reservation-tab="simulation"><h3>Classroom payment hold simulation</h3>
                    <form method="POST" action="reservation_decision.php" novalidate>
                        <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
                        <input type="hidden" name="booking_id" value="<?= (int)$detail['booking_ID'] ?>">
                        <input type="hidden" name="decision" value="expire_demo_hold">
                        <p>Expire this reservation's hold now instead of waiting 30 minutes. This permanently releases its availability hold; other reservations and the stay clock are unchanged.</p>
                        <label class="reservation-review-check"><input type="checkbox" name="confirmed_demo_hold" value="1"> I confirm this is a disposable classroom reservation and no money has been sent or received.</label>
                        <button type="submit" class="reservation-decline">Simulate hold expiration</button>
                    </form>
                </section>
            <?php endif; ?>
            <?php if ($detail['booking_status'] === 'Confirmed'): ?>
                <?php $remainingCents=paymentBalanceCents($detail['booking_Amount'],$detail['verified_paid']); ?>
                <section class="reservation-detail-section reservation-decision" data-reservation-tab="payments"><h3>Remaining balance settlement</h3>
                    <?php if ($remainingCents===0): ?>
                        <p>Fully settled. No further payment is due.</p>
                    <?php elseif (!$detail['settlement_stay_valid']): ?>
                        <p>The scheduled stay has ended. Contact management for reconciliation.</p>
                    <?php else: ?>
                        <form method="POST" action="reservation_decision.php" novalidate>
                            <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
                            <input type="hidden" name="booking_id" value="<?= (int)$detail['booking_ID'] ?>">
                            <input type="hidden" name="decision" value="settle_balance">
                            <input type="hidden" name="balance_amount" value="<?= authEscape(paymentDecimal($remainingCents)) ?>">
                            <p>Amount due: <strong><?= authEscape(reservationMoney(paymentDecimal($remainingCents))) ?></strong></p>
                            <label for="balance-method">Payment method</label>
                            <select id="balance-method" name="balance_method_id"><option value="">Select method</option><?php foreach ($settlementMethods as $method): ?><option value="<?= (int)$method['payment_Method_ID'] ?>"><?= authEscape($method['payment_Method_Name']) ?></option><?php endforeach; ?></select>
                            <label for="balance-reference">Digital transaction reference (leave blank for Cash)</label>
                            <input type="text" id="balance-reference" name="balance_reference" maxlength="40" autocomplete="off">
                            <p>Record classroom simulated credit for the displayed balance.</p>
                            <label class="reservation-review-check"><input type="checkbox" name="demo_balance" value="1"> I understand this is a simulated settlement.</label>
                            <label class="reservation-review-check"><input type="checkbox" name="confirmed_balance" value="1"> I confirm the simulated settlement amount.</label>
                            <button type="submit" class="reservation-button">Settle remaining balance</button>
                        </form>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
            <?php if (in_array($detail['booking_status'], ['Confirmed', 'Checked In'], true)): ?>
                <?php $isArrival = $detail['booking_status'] === 'Confirmed'; ?>
                <?php $demoClock=bookingDemoStayClock((int)$detail['booking_ID'],(bool)$detail['demo_booking']); ?>
                <?php $arrivalDue=$demoClock!==null ? ($demoClock >= $detail['checkin_Date'] && $demoClock < $detail['checkout_Date']) : (bool)$detail['arrival_due']; ?>
                <?php $paymentBlock = $isArrival ? checkinPaymentBlockReason($detail['booking_Amount'], $detail['payments']) : null; ?>
                <?php if ($detail['demo_booking'] && demoStayClockAvailable()): ?>
                    <section class="reservation-detail-section reservation-decision" data-reservation-tab="simulation"><h3>Classroom stay clock</h3>
                        <p class="reservation-demo-clock"> <?= $demoClock!==null ? 'DEMO MODE ACTIVE: '.authEscape($demoClock).' (Philippine time)' : 'Normal clock active.' ?> </p>
                        <p>Applies only to this booking's check-in, checkout and no-show review. Use a disposable classroom reservation: check-in and checkout still update the booking and assigned rooms. Payments, holds, system time and audit timestamps stay real.</p>
                        <form method="POST" action="reservation_decision.php" novalidate>
                            <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
                            <input type="hidden" name="booking_id" value="<?= (int)$detail['booking_ID'] ?>">
                            <label for="demo-stay-time">Simulated date and time (Philippine time)</label>
                            <input type="datetime-local" id="demo-stay-time" name="demo_stay_time" value="<?= authEscape(date('Y-m-d\TH:i',strtotime($demoClock ?? ($isArrival ? $detail['checkin_Date'] : $detail['checkout_Date'])))) ?>">
                            <button class="reservation-button" type="submit" name="decision" value="set_demo_clock">Apply demo time</button>
                            <button class="reservation-secondary" type="submit" name="decision" value="reset_demo_clock">Return to normal time</button>
                        </form>
                    </section>
                <?php endif; ?>
                <section class="reservation-detail-section reservation-decision" data-reservation-tab="stay"><h3>Guest stay</h3>
                    <?php if ($isArrival && $activeExtension): ?>
                        <p>Resolve the pending stay extension before checking in.</p>
                    <?php elseif (!$isArrival && (bool)$detail['simulated_arrival']!==($demoClock!==null)): ?>
                        <p><?= $detail['simulated_arrival']?'Set the demo clock to continue this simulated stay.':'Return to normal time before checking out this stay.' ?></p>
                    <?php elseif (!$isArrival && array_filter($detail['rooms'],fn($r)=>$r['checked_In_At']!==null && ($demoClock??$detail['database_now'])<$r['checked_In_At'])): ?>
                        <p>Checkout cannot occur before the recorded arrival. Review the stay clock.</p>
                    <?php elseif ($paymentBlock !== null): ?>
                        <p><?= authEscape($paymentBlock) ?></p>
                    <?php elseif ($isArrival && !$arrivalDue): ?>
                        <p>Check-in is available during the scheduled stay dates and times.</p>
                    <?php elseif ($isArrival && $roomBlocked): ?>
                        <p>Check-in is unavailable until every assigned room is unoccupied and ready, with no unfinished housekeeping tasks.</p>
                    <?php else: ?>
                        <form method="POST" action="reservation_decision.php" novalidate id="stay-action-form" <?= $isArrival ? '' : 'data-confirm-checkout="checkout-confirm"' ?>>
                            <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
                            <input type="hidden" name="booking_id" value="<?= (int)$detail['booking_ID'] ?>">
                            <input type="hidden" name="decision" value="<?= $isArrival ? 'checkin' : 'checkout' ?>">
                            <input type="hidden" name="displayed_demo_time" value="<?= authEscape($demoClock ?? '') ?>">
                            <input type="hidden" name="displayed_checkout" value="<?= authEscape($detail['checkout_Date']) ?>">
                            <p><?= $isArrival ? 'Payment is fully settled. Confirm only when the guest arrives and all assigned rooms are ready.' : 'Confirm only after the guest physically departs. Assigned rooms will require cleaning.' ?></p>
                            <?php if ($isArrival && $detail['demo_booking']): ?><p>Classroom simulated check-in; verified credits do not represent actual funds.</p><?php endif; ?>
                            <label class="reservation-review-check"><input type="checkbox" name="confirmed_stay_action" value="1"> <?= $demoClock!==null ? ($isArrival ? 'Confirm simulated guest arrival.' : 'Confirm simulated guest departure.') : ($isArrival ? 'The guest has arrived.' : 'The guest has departed.') ?></label>
                            <button type="submit" class="reservation-button"><?= $isArrival ? 'Check in guest' : 'Check out guest' ?></button>
                        </form>
                        <?php if (!$isArrival): ?>
                        <dialog id="checkout-confirm" class="admin-feedback-modal checkout-confirm" aria-labelledby="checkout-confirm-title">
                            <h2 id="checkout-confirm-title">Check out this guest?</h2>
                            <dl class="checkout-confirm-summary">
                                <div><dt>Guest</dt><dd><?= authEscape($detail['guest_name']) ?></dd></div>
                                <div><dt>Room<?= count($detail['rooms'])>1?'s':'' ?></dt><dd><?= authEscape(implode(', ', array_column($detail['rooms'], 'room_Code'))) ?></dd></div>
                                <div><dt>Scheduled checkout</dt><dd><?= authEscape(reservationDate($detail['checkout_Date'], true)) ?></dd></div>
                            </dl>
                            <p>This ends the stay and sends the room<?= count($detail['rooms'])>1?'s':'' ?> to the cleaning queue. It can't be undone.</p>
                            <div class="checkout-confirm-actions">
                                <button type="button" class="reservation-secondary" data-checkout-cancel autofocus>Cancel</button>
                                <button type="button" class="reservation-decline" data-checkout-proceed>Yes, check out</button>
                            </div>
                        </dialog>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </dialog>
    <?php endif; ?>
    <?php if ($canReschedule): ?>
        <dialog id="rescheduleReservation" class="reservation-dialog" aria-labelledby="reschedule-title">
            <div class="reservation-dialog-heading"><h2 id="reschedule-title">Reschedule reservation</h2><form method="dialog"><button class="reservation-secondary" type="submit">Close</button></form></div>
            <p>One rescheduling is allowed. The same rooms, number of nights, charges and payments will be retained.</p>
            <dl class="reservation-details-grid">
                <div><dt>Current check-in (PHT)</dt><dd><?= authEscape(reservationDate($detail['checkin_Date'],true)) ?></dd></div>
                <div><dt>Current checkout (PHT)</dt><dd><?= authEscape(reservationDate($detail['checkout_Date'],true)) ?></dd></div>
                <div><dt>Current full refund deadline (PHT)</dt><dd><?= authEscape(reservationDate($detail['refund_Deadline'],true)) ?></dd></div>
            </dl>
            <section class="reservation-detail-section reservation-decision">
                <form id="rescheduleForm" method="POST" action="reservation_decision.php" novalidate data-arrival="<?= authEscape($detail['checkin_Date']) ?>" data-departure="<?= authEscape($detail['checkout_Date']) ?>" data-deadline="<?= authEscape($detail['refund_Deadline']) ?>">
                    <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
                    <input type="hidden" name="booking_id" value="<?= (int)$detail['booking_ID'] ?>">
                    <input type="hidden" name="decision" value="reschedule">
                    <input type="hidden" name="reschedule_review_token" value="<?= authEscape(adminRescheduleReviewToken($detail,$_SESSION['auth_token'])) ?>">
                    <input type="hidden" name="preview_checkout">
                    <input type="hidden" name="preview_deadline">
                    <label>New check-in date<input type="date" name="new_checkin" min="<?= authEscape(earliestOnlineCheckin()->format('Y-m-d')) ?>" max="9999-12-31" required></label>
                    <dl class="reservation-details-grid" aria-live="polite">
                        <div><dt>New check-in (PHT)</dt><dd id="rescheduleArrival">Choose a date</dd></div>
                        <div><dt>New checkout (PHT)</dt><dd id="rescheduleDeparture">-</dd></div>
                        <div><dt>Full refund deadline (PHT)</dt><dd id="rescheduleDeadline">-</dd></div>
                    </dl>
                    <p>The full refund deadline can become earlier but cannot be extended. Availability is checked when you confirm.</p>
                    <?php renderReasonField('reschedule','reschedule_reason','Rescheduling reason'); ?>
                    <label class="reservation-review-check"><input type="checkbox" name="reschedule_consent" value="1"> I confirm the guest agreed to the updated dates and refund deadline.</label>
                    <button class="reservation-button" type="submit">Confirm rescheduling</button>
                </form>
            </section>
        </dialog>
    <?php endif; ?>
    <?php if ($canExtend): ?>
        <dialog id="extendReservation" class="reservation-dialog" aria-labelledby="extend-title">
            <div class="reservation-dialog-heading"><h2 id="extend-title">Extend stay</h2><form method="dialog"><button class="reservation-secondary" type="submit">Close</button></form></div>
            <p>Add nights at the original room rate. The reserved rooms, check-in and refund deadline are retained. <?= $extensionInHouse?'The additional nights require full payment.':'The required downpayment is recalculated using the accepted original percentage.' ?></p>
            <dl class="reservation-details-grid">
                <div><dt>Current checkout (PHT)</dt><dd><?= authEscape(reservationDate($detail['checkout_Date'],true)) ?></dd></div>
                <div><dt>Current total</dt><dd><?= authEscape(reservationMoney($detail['booking_Amount'])) ?></dd></div>
                <div><dt>Combined nightly rate</dt><dd><?= authEscape(reservationMoney(paymentDecimal(adminExtensionNightlyCents($detail['rooms'])))) ?></dd></div>
            </dl>
            <section class="reservation-detail-section reservation-decision">
                <form id="extensionForm" method="POST" action="reservation_decision.php" novalidate data-checkout="<?= authEscape($detail['checkout_Date']) ?>" data-rate="<?= adminExtensionNightlyCents($detail['rooms']) ?>" data-total="<?= paymentAmountCents($detail['booking_Amount']) ?>" data-verified="<?= paymentAmountCents($detail['verified_paid']) ?>" data-deposit="<?= paymentAmountCents($detail['required_Downpayment']) ?>" data-paid-deposit="<?= adminExtensionDepositCents($detail['payments']) ?>" data-percent="<?= authEscape((string)adminExtensionPercent($detail)) ?>" data-in-house="<?= $extensionInHouse?'1':'0' ?>">
                    <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
                    <input type="hidden" name="booking_id" value="<?= (int)$detail['booking_ID'] ?>">
                    <input type="hidden" name="decision" value="extend_stay">
                    <input type="hidden" name="extension_review_token" value="<?= authEscape(adminExtensionReviewToken($detail,$detail['rooms'],paymentAmountCents($detail['verified_paid']),$_SESSION['auth_token'],$extensionClock)) ?>">
                    <input type="hidden" name="preview_extension_charge"><input type="hidden" name="preview_extension_total"><input type="hidden" name="preview_extension_due"><input type="hidden" name="preview_extension_deposit"><input type="hidden" name="preview_extension_topup">
                    <label>New checkout date<input type="date" name="new_checkout" min="<?= authEscape((new DateTimeImmutable($detail['checkout_Date']))->modify('+1 day')->format('Y-m-d')) ?>" max="9999-12-31" required></label>
                    <dl class="reservation-details-grid" aria-live="polite">
                        <div><dt>New checkout (PHT)</dt><dd id="extensionCheckout">Choose a date</dd></div>
                        <div><dt>Additional nights</dt><dd id="extensionNights">-</dd></div>
                        <div><dt>Additional charge</dt><dd id="extensionCharge">-</dd></div>
                        <div><dt>Revised booking total</dt><dd id="extensionTotal">-</dd></div>
                        <?php if (!$extensionInHouse): ?><div><dt>Revised required downpayment</dt><dd id="extensionDeposit">-</dd></div><div><dt>Additional downpayment to receive</dt><dd id="extensionTopup">-</dd></div><?php endif; ?>
                        <div><dt><?= $extensionInHouse?'Amount to receive now':'Revised balance due before check-in' ?></dt><dd id="extensionDue">-</dd></div>
                    </dl>
                    <?php if ($extensionInHouse): ?>
                        <p>Review the assigned rooms' reservation schedule before collecting the additional charge. Availability is rechecked when you confirm.</p>
                        <label>Payment method<select name="extension_method_id"><option value="">Select method</option><?php foreach ($settlementMethods as $method): ?><option value="<?= (int)$method['payment_Method_ID'] ?>"><?= authEscape($method['payment_Method_Name']) ?></option><?php endforeach; ?></select></label>
                        <label>Simulated amount received (PHP)<input name="extension_amount_received" type="text" inputmode="decimal" maxlength="13" autocomplete="off" placeholder="0.00" required></label>
                        <button type="button" class="reservation-secondary" data-use-payment-amount="preview_extension_charge" data-payment-target="extension_amount_received" data-payment-confirmation="extension_received" disabled>Use additional charge</button>
                                    <label>Digital transaction reference (leave blank for Cash)<input type="text" name="extension_reference" maxlength="40" autocomplete="off"></label>
                        <?php if ($detail['demo_booking']): ?><label class="reservation-review-check"><input type="checkbox" name="extension_demo" value="1"> Confirm classroom simulation.</label><?php endif; ?>
                        <label class="reservation-review-check"><input type="checkbox" name="extension_received" value="1"> I confirm the exact simulated additional payment.</label>
                    <?php else: ?><p>Send a payment request to the guest. The additional nights are held temporarily. Confirm the extension after verifying the top-up at reception.</p><?php endif; ?>
                    <?php renderReasonField('extend_stay','extension_reason','Extension reason'); ?>
                    <label class="reservation-review-check"><input type="checkbox" name="extension_consent" value="1"> I confirm the guest agreed to the new checkout date and charges.</label>
                    <button class="reservation-button" type="submit"><?= $extensionInHouse?'Confirm extension':'Request additional downpayment' ?></button>
                </form>
            </section>
        </dialog>
    <?php endif; ?>
    <?php if ($feedback): ?>
        <dialog id="reservationFeedback" class="admin-feedback-modal" aria-labelledby="reservationFeedbackTitle" aria-describedby="reservationFeedbackMessage">
            <h2 id="reservationFeedbackTitle">Reservation information</h2><p id="reservationFeedbackMessage"><?= authEscape($feedback) ?></p><form method="dialog"><button type="submit">Okay</button></form>
        </dialog>
    <?php endif; ?>
</body>
</html>
