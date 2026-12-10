<?php

require_once __DIR__ . '/../includes/auth_session.php';
require_once __DIR__.'/../includes/reason_fields.php';
require_once __DIR__ . '/../includes/database.php';
$user = authRequireRoles($pdo, ['Admin'], '../pages/login.php', '../pages/auth_account.php');
require_once __DIR__ . '/../includes/admin_reservation_actions.php';
require_once __DIR__ . '/../includes/admin_reservation_lifecycle.php';
require_once __DIR__ . '/../includes/admin_balance_settlement.php';
require_once __DIR__ . '/../includes/demo_stay_clock.php';
require_once __DIR__ . '/../includes/admin_hold_simulation.php';
require_once __DIR__ . '/../includes/admin_cancellation.php';
require_once __DIR__ . '/../includes/admin_rescheduling.php';
require_once __DIR__ . '/../includes/admin_stay_extension.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

$bookingID = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$paymentID = filter_input(INPUT_POST, 'payment_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
$decision = authPost('decision');
$reason = trim(authPost('decline_reason'));

try {
    if (!validAuthToken() || !$bookingID) throw new RuntimeException('Invalid request. Please review the reservation again.');
    if (in_array($decision,['decline','reject_payment'],true)) $reason=submittedReason($decision,'decline_reason');
    if ($decision === 'approve' && authPost('verified_manually') !== '1') {
        throw new RuntimeException('Confirm that you manually verified the submitted payment before approval.');
    }
    if ($decision === 'cash' && authPost('cash_received') !== '1') throw new RuntimeException('Confirm the exact simulated cash downpayment.');
    if ($decision === 'reject_payment' && authPost('no_funds_received') !== '1') throw new RuntimeException('Confirm that no matching simulated payment was verified.');
    if ($decision==='decline_extension') {
        $requestID=filter_input(INPUT_POST,'extension_request_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$requestID) throw new RuntimeException('Invalid extension request.');
        $pdo->beginTransaction();
        adminDeclineStayExtension($pdo,$bookingID,$requestID,(int)$user['user_id'],authPost('extension_no_funds')==='1',authPost('extension_payment_token'),authPost('extension_reconcile_received')==='1');
        $pdo->commit();
        $_SESSION['admin_reservation_feedback']=authPost('extension_reconcile_received')==='1'?'Extension closed and submitted credit verified for no-show refund review.':'Extension request closed. The original reservation dates remain in effect.';
    } elseif (in_array($decision,['extend_stay','confirm_extension'],true)) {
        $methodID=filter_input(INPUT_POST,'extension_method_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:null;
        $requestID=$decision==='confirm_extension'?(filter_input(INPUT_POST,'extension_request_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:null):null;
        if ($decision==='confirm_extension' && !$requestID) throw new RuntimeException('Invalid extension request.');
        $pdo->beginTransaction();
        $plan=adminExtendStay($pdo,$bookingID,(int)$user['user_id'],authPost('new_checkout'),$requestID?'Confirm quoted extension':submittedReason('extend_stay','extension_reason'),authPost('extension_review_token'),authPost('extension_consent')==='1',[
            'extra'=>authPost('preview_extension_charge'),'total'=>authPost('preview_extension_total'),'due'=>authPost('preview_extension_due'),'deposit'=>authPost('preview_extension_deposit'),'topup'=>authPost('preview_extension_topup')
        ],$methodID,authPost('extension_reference'),authPost('extension_received')==='1',authPost('extension_demo')==='1',$requestID,authPost('extension_payment_token'),authPost('extension_amount_received'));
        $pdo->commit();
        if ($plan['pending']) {
            $requestID=$plan['request_id'];
            $_SESSION['admin_reservation_feedback']='Extension quote created. Additional nights are temporarily held, awaiting verified downpayment.';
        } else {
            if (!$plan['in_house'] && ($_SESSION['demo_stay_clock']['booking_id']??null)===$bookingID) unset($_SESSION['demo_stay_clock']);
            $_SESSION['admin_reservation_feedback']=$plan['in_house']?'Stay extended and additional payment recorded.':'Stay extended and revised downpayment verified.';
        }
    } elseif ($decision==='reschedule') {
        $pdo->beginTransaction();
        $plan=adminRescheduleReservation($pdo,$bookingID,(int)$user['user_id'],authPost('new_checkin'),submittedReason('reschedule','reschedule_reason'),authPost('reschedule_review_token'),authPost('reschedule_consent')==='1');
        if (authPost('preview_checkout')!==$plan['checkout_Date'] || authPost('preview_deadline')!==$plan['refund_Deadline']) {
            throw new RuntimeException('The displayed dates or refund deadline changed. Review the new dates again.');
        }
        $pdo->commit();
        if (($_SESSION['demo_stay_clock']['booking_id']??null)===$bookingID) unset($_SESSION['demo_stay_clock']);
        $_SESSION['admin_reservation_feedback']='Reservation rescheduled successfully. The new dates are reserved and existing payments are preserved.';
    } elseif ($decision==='hotel_cancel') {
        if (authPost('confirmed_hotel_cancel')!=='1') throw new RuntimeException('Confirm hotel cancellation and payment reconciliation.');
        $pdo->beginTransaction();
        $requestID=adminHotelCancel($pdo,$bookingID,(int)$user['user_id'],submittedReason('hotel_cancel','hotel_reason'),authPost('payment_resolution'),authPost('hotel_review_token'),authPost('cancellation_demo')==='1');
        $pdo->commit();
        $_SESSION['admin_reservation_feedback']='Hotel cancellation recorded. All verified net payments are refundable; review the refund section.';
    } elseif ($decision==='no_show') {
        if (authPost('confirmed_no_show')!=='1') throw new RuntimeException('Confirm that the guest never arrived and funds were reconciled.');
        $pdo->beginTransaction();
        $requestID=adminRecordNoShow($pdo,$bookingID,(int)$user['user_id'],submittedReason('no_show','no_show_reason'),authPost('displayed_demo_time'));
        $pdo->commit();
        if (isset($_SESSION['demo_stay_clock']) && ($_SESSION['demo_stay_clock']['booking_id']??null)===$bookingID) unset($_SESSION['demo_stay_clock']);
        $_SESSION['admin_reservation_feedback']='No-show recorded. Review any approved refund in the cancellation section.';
    } elseif (in_array($decision,['approve_cancellation','reject_cancellation'],true)) {
        $requestID=filter_input(INPUT_POST,'cancellation_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$requestID || authPost('confirmed_cancellation')!=='1') throw new RuntimeException('Confirm the cancellation decision and payment review.');
        if ($decision==='approve_cancellation' && authPost('funds_reconciled')!=='1') throw new RuntimeException('Confirm that received funds and outstanding evidence have been reconciled.');
        $pdo->beginTransaction();
        $message=adminDecideCancellation($pdo,$bookingID,$requestID,(int)$user['user_id'],$decision==='approve_cancellation'?'approve':'reject',submittedReason($decision,$decision==='approve_cancellation'?'approve_reason':'reject_reason'),authPost('payment_resolution'),authPost('cancellation_review_token'),authPost('cancellation_demo')==='1');
        $pdo->commit();
        $_SESSION['admin_reservation_feedback']=$message;
    } elseif ($decision === 'expire_demo_hold') {
        $_SESSION['admin_reservation_feedback'] = adminExpireDemoHold($pdo, $bookingID, (int)$user['user_id'], authPost('confirmed_demo_hold') === '1');
    } elseif (in_array($decision, ['set_demo_clock','reset_demo_clock'], true)) {
        if (!demoStayClockAvailable()) throw new RuntimeException('Simulation is available only on this local classroom computer.');
        $stmt=$pdo->prepare("SELECT b.booking_ID FROM booking b JOIN booking_status bs ON bs.booking_Status_ID=b.booking_Status_ID WHERE b.booking_ID=? AND b.deleted_At IS NULL AND bs.booking_Status_Name IN ('Confirmed','Checked In')");
        $stmt->execute([$bookingID]);
        if (!$stmt->fetchColumn()) throw new RuntimeException('Only confirmed or checked-in reservations support simulated stay time.');
        if ($decision === 'reset_demo_clock') {
            if (($_SESSION['demo_stay_clock']['booking_id']??null)===$bookingID) unset($_SESSION['demo_stay_clock']);
            $_SESSION['admin_reservation_feedback']='Normal stay time restored. Recorded demo events remain unchanged.';
        } else {
            $clock=parseDemoStayClock(authPost('demo_stay_time'));
            if ($clock===null) throw new RuntimeException('Enter a valid demo date and time.');
            $_SESSION['demo_stay_clock']=['booking_id'=>$bookingID,'time'=>$clock];
            $_SESSION['admin_reservation_feedback']='Demo stay time set to '.$clock.' (Philippine time).';
        }
    } elseif ($decision === 'settle_balance') {
        if (authPost('confirmed_balance') !== '1') throw new RuntimeException('Confirm classroom simulation of the exact remaining balance first.');
        $methodID=filter_input(INPUT_POST,'balance_method_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$methodID) throw new RuntimeException('Select a valid payment method.');
        $_SESSION['admin_reservation_feedback']=adminSettleRemainingBalance($pdo,$bookingID,(int)$user['user_id'],$methodID,authPost('balance_amount'),authPost('balance_reference'),authPost('demo_balance')==='1');
    } elseif (in_array($decision, ['checkin', 'checkout'], true)) {
        if (authPost('confirmed_stay_action') !== '1') throw new RuntimeException('Confirm the actual arrival or departure first.');
        $expectedClock=bookingDemoStayClock($bookingID,true) ?? '';
        if (authPost('displayed_demo_time') !== $expectedClock) throw new RuntimeException('The stay clock changed. Reopen the reservation and confirm again.');
        $_SESSION['admin_reservation_feedback'] = adminReservationLifecycle($pdo, $bookingID, $decision, (int)$user['user_id'], authPost('displayed_checkout'));
    } else {
        $_SESSION['admin_reservation_feedback'] = adminReservationDecision($pdo, $bookingID, $decision, (int)$user['user_id'], $paymentID, $reason, authPost('payment_review_token'), authPost('verified_demo') === '1' || ($decision === 'cash' && authPost('cash_received') === '1') || ($decision === 'reject_payment' && authPost('no_funds_received') === '1'), authPost('cash_amount'));
    }
    $event=match($decision) {'approve','cash'=>'confirmed','decline'=>'declined','reject_payment'=>'payment_rejected','settle_balance'=>'balance_settled','approve_cancellation','hotel_cancel','no_show'=>'cancellation_approved','reject_cancellation'=>'cancellation_rejected','reschedule'=>'rescheduled','extend_stay'=>$plan['pending']?'extension_requested':'extended','confirm_extension'=>'extended','decline_extension'=>'extension_declined',default=>null};
    if ($event!==null) {
        require_once __DIR__.'/../includes/reservation_mailer.php';
        if (!notifyReservation($pdo,$bookingID,$event,$reason,$requestID??null)) $_SESSION['admin_reservation_feedback'].=' Email notification unavailable; the saved decision remains valid.';
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Admin reservation decision: ' . $e->getMessage());
    $_SESSION['admin_reservation_feedback'] = $e instanceof RuntimeException && !($e instanceof PDOException)
        ? $e->getMessage()
        : 'Unable to process this reservation. No decision was committed.';
}

$tab=match($decision) {
    'reschedule','extend_stay','confirm_extension','decline_extension','checkin','checkout'=>'stay',
    'hotel_cancel','no_show','approve_cancellation','reject_cancellation'=>'cancellation',
    'set_demo_clock','reset_demo_clock','expire_demo_hold'=>'simulation',
    default=>'payments'
};
header('Location: reservations.php' . ($bookingID ? '?' . http_build_query(['detail' => $bookingID,'tab'=>$tab]) : ''), true, 303);
exit;
