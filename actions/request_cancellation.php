<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/reason_fields.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/guest_cancellation.php';
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); exit; }
$booking=$_SESSION['booking_success']??null;
if (!is_array($booking)) { header('Location: ../pages/track_reservation.php',true,303); exit; }
try {
    $id=filter_input(INPUT_POST,'booking_id',FILTER_VALIDATE_INT);
    $refund=filter_input(INPUT_POST,'refund_cents',FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    $retained=filter_input(INPUT_POST,'retained_cents',FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    $full=authPost('full_refund');
    if (!validAuthToken() || $id!==(int)$booking['booking_id'] || !is_int($refund) || !is_int($retained) || !in_array($full,['0','1'],true) || authPost('confirmed')!=='1') throw new RuntimeException('Review and confirm the cancellation request.');
    $pdo->beginTransaction();
    $requestID=requestGuestCancellation($pdo,$booking,submittedReason('guest_cancel','reason'),$refund,$retained,$full==='1',authPost('shown_checkin'),authPost('shown_checkout'));
    $pdo->commit();
    $_SESSION['cancellation_feedback']=['success'=>true,'message'=>'Cancellation request submitted. The hotel will review the request and confirm any refund.'];
    require_once __DIR__.'/../includes/reservation_mailer.php';
    if (!notifyReservation($pdo,$id,'cancellation_requested','',$requestID)) $_SESSION['cancellation_feedback']['message'].=' Email unavailable; your request is saved.';
} catch(Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Cancellation submission failed.');
    $_SESSION['cancellation_feedback']=['success'=>false,'message'=>$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to submit cancellation. Refresh and try again.'];
}
header('Location: ../pages/booking_created.php',true,303); exit;
