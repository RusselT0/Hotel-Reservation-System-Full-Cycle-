<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/reason_fields.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_refund.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); exit; }
$bookingID=filter_input(INPUT_POST,'booking_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
unset($_SESSION['refund_draft']);
$committed=false;
try {
    $requestID=filter_input(INPUT_POST,'cancellation_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $methodID=filter_input(INPUT_POST,'method_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!validAuthToken() || !$bookingID || !$requestID || !$methodID || authPost('confirmed')!=='1') throw new RuntimeException('Confirm the refund payout details.');
    $receipt=null;
    if (($_FILES['receipt']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE) $receipt=validatePaymentReceipt($_FILES['receipt']);
    $pdo->beginTransaction();
    $refundPaymentID=adminRecordRefund($pdo,$bookingID,$requestID,(int)$user['user_id'],$methodID,authPost('amount'),authPost('shown_due'),authPost('reference'),authPost('demo')==='1',$receipt,authPost('guest_agreed')==='1',submittedReason('alternative_refund','alternative_reason',false));
    $pdo->commit(); $committed=true; $_SESSION['admin_reservation_feedback']='Refund recorded successfully. Review the updated refund balance.';
    require_once __DIR__.'/../includes/reservation_mailer.php';
    if (!notifyReservation($pdo,$bookingID,'refund_recorded','',$requestID,$refundPaymentID)) $_SESSION['admin_reservation_feedback'].=' Email unavailable; refund record remains saved.';
} catch(Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack(); error_log('Refund recording failed.');
    if ($committed) {
        $_SESSION['admin_reservation_feedback']='Refund recorded successfully. Email unavailable; refund record remains saved.';
    } else {
        if (validAuthToken() && $bookingID && $requestID) {
            $draft=['booking_id'=>$bookingID,'cancellation_id'=>$requestID];
            foreach (['method_id'=>20,'amount'=>13,'shown_due'=>13,'reference'=>40,'alternative_reason'=>100,'alternative_reason_other'=>300] as $field=>$limit) {
                $draft[$field]=mb_substr(authPost($field),0,$limit);
            }
            $draft['receipt_selected']=($_FILES['receipt']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE;
            $_SESSION['refund_draft']=$draft;
        }
        $_SESSION['admin_reservation_feedback']=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to record refund. No changes committed.';
    }
}
header('Location: reservations.php'.($bookingID?'?'.http_build_query(['detail'=>$bookingID,'tab'=>'cancellation']):''),true,303); exit;
