<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/reservation_access.php';
require_once __DIR__.'/../includes/payment_balance.php';
require_once __DIR__.'/../includes/cancellation_policy.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$user=authCurrentUser($pdo);
$session=$_SESSION['booking_success']??[];
$id=filter_input(INPUT_GET,'booking_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$id=$id??($session['booking_id']??null);
if (!$id) { http_response_code(404); exit('Reservation unavailable.'); }
$stmt=$pdo->prepare("SELECT b.*,u.first_Name,u.last_Name,u.email_Address,
    CASE WHEN bs.requires_Hold_Expiry_Check=1 AND b.hold_Expires_At<=NOW() THEN 'Expired' ELSE bs.booking_Status_Name END AS display_status
    FROM booking b JOIN users u USING(user_ID) JOIN booking_status bs USING(booking_Status_ID)
    WHERE b.booking_ID=? AND b.deleted_At IS NULL");
$stmt->execute([$id]);
$booking=$stmt->fetch();
if (!$booking || ($user ? $user['role']!=='Guest' || $user['user_id']!==(int)$booking['user_ID']
    : (int)($session['booking_id']??0)!==(int)$id || !recoveredReservationAccessValid($pdo,(int)$id,$session))) {
    http_response_code(404); exit('Reservation unavailable.');
}
$stmt=$pdo->prepare('SELECT r.room_Code,rt.room_Type,br.num_Guest,br.nightly_Rate,br.extra_Guest_Fee,br.included_Guests_Snapshot FROM booking_room br JOIN room r USING(room_ID) JOIN room_type rt USING(room_Type_ID) WHERE br.booking_ID=? AND br.deleted_At IS NULL ORDER BY r.room_Code');
$stmt->execute([$id]); $rooms=$stmt->fetchAll();
$stmt=$pdo->prepare('SELECT a.addon_Name,ba.quantity,ba.unit_Price FROM booking_addon ba JOIN addon a USING(addon_ID) WHERE ba.booking_ID=? AND ba.deleted_At IS NULL ORDER BY a.addon_Name');
$stmt->execute([$id]); $addons=$stmt->fetchAll();
$summary=bookingPaymentSummary($pdo,(int)$id);
$balance=in_array($booking['display_status'],['Cancelled','Declined','Expired'],true)?0:paymentBalanceCents($booking['booking_Amount'],$summary['verified_paid']);
$stmt=$pdo->prepare("SELECT cancellation_ID FROM cancellation_request WHERE booking_ID=? AND decision='Approved' ORDER BY cancellation_ID DESC LIMIT 1");
$stmt->execute([$id]); $refundID=$stmt->fetchColumn();
$refund=$refundID?cancellationRefundProgress($pdo,(int)$refundID):null;
$money=fn($cents)=>'PHP '.number_format($cents/100,2);
$filename='Bella-Vista-'.preg_replace('/[^A-Za-z0-9-]/','',(string)$booking['reservation_Reference']).'.html';
header('Content-Type: text/html; charset=UTF-8');
if (($_GET['download']??'')==='1') header('Content-Disposition: attachment; filename="'.$filename.'"');
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Reservation receipt | Bella Vista</title>
<style>body{font:16px/1.55 system-ui,sans-serif;color:#353e2b;background:#fff;margin:32px auto;padding:0 20px;max-width:720px}h1{font-size:26px}h2{font-size:19px;margin-top:24px}table{border-collapse:collapse;width:100%}th,td{border-bottom:1px solid #ccc;padding:8px;text-align:left}dt{font-weight:600}dd{margin:0 0 8px}p{overflow-wrap:anywhere}@media print{body{margin:0;max-width:none}table{break-inside:avoid}}</style></head>
<body><header><h1>Bella Vista Hotel &amp; Events Place</h1><p>Reservation summary &middot; Classroom simulation</p></header>
<dl><dt>Reference</dt><dd><?= authEscape($booking['reservation_Reference']) ?></dd><dt>Status</dt><dd><?= authEscape($booking['display_status']) ?></dd><dt>Guest</dt><dd><?= authEscape($booking['first_Name'].' '.$booking['last_Name']) ?></dd><dt>Check-in (PHT)</dt><dd><?= authEscape($booking['checkin_Date']) ?></dd><dt>Checkout (PHT)</dt><dd><?= authEscape($booking['checkout_Date']) ?></dd></dl>
<h2>Rooms and facilities</h2><table><thead><tr><th>Room</th><th>Type</th><th>Guests</th><th>Nightly rate</th><th>Extra guest fee (one-time)</th></tr></thead><tbody><?php foreach($rooms as $room): ?><tr><td><?= authEscape($room['room_Code']) ?></td><td><?= authEscape($room['room_Type']) ?></td><td><?= (int)$room['num_Guest'] ?></td><td><?= $money(paymentAmountCents($room['nightly_Rate'])) ?></td><td><?= $money(max(0,(int)$room['num_Guest']-(int)$room['included_Guests_Snapshot'])*paymentAmountCents($room['extra_Guest_Fee'])) ?></td></tr><?php endforeach; ?></tbody></table>
<?php if($addons): ?><h2>Add-ons</h2><table><thead><tr><th>Service</th><th>Quantity</th><th>Unit price</th></tr></thead><tbody><?php foreach($addons as $addon): ?><tr><td><?= authEscape($addon['addon_Name']) ?></td><td><?= (int)$addon['quantity'] ?></td><td><?= $money(paymentAmountCents($addon['unit_Price'])) ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
<h2>Payment summary</h2><dl><dt>Booking total</dt><dd><?= $money(paymentAmountCents($booking['booking_Amount'])) ?></dd><dt>Required downpayment</dt><dd><?= $money(paymentAmountCents($booking['required_Downpayment'])) ?></dd><dt>Verified net simulated credits</dt><dd><?= $money(paymentAmountCents($summary['verified_paid'])) ?></dd><dt>Outstanding balance</dt><dd><?= $money($balance) ?></dd>
<?php if($refund): ?><dt>Approved refund</dt><dd><?= $money($refund['approved']) ?></dd><dt>Recorded refund</dt><dd><?= $money($refund['paid']) ?></dd><dt>Outstanding refund</dt><dd><?= $money($refund['due']) ?></dd><?php endif; ?></dl>
<p>Generated <?= authEscape(date('M j, Y g:i A')) ?> (PHT). All recorded amounts represent simulated credits. This summary reflects the reservation at the time of download.</p>
</body></html>
