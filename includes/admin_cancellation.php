<?php
require_once __DIR__.'/auth_session.php';
require_once __DIR__.'/cancellation_policy.php';
require_once __DIR__.'/admin_reservation_actions.php';
require_once __DIR__.'/demo_stay_clock.php';
require_once __DIR__.'/admin_reservations.php';

function adminRecordNoShow(PDO $pdo,int $bookingID,int $adminID,string $reason,string $shownClock): int {
    if (!$pdo->inTransaction()) throw new LogicException('No-show requires a transaction.');
    $reason=trim($reason);
    if ($reason==='' || strlen($reason)>500) throw new RuntimeException('Enter a no-show reason of up to 500 bytes.');
    $stmt=$pdo->prepare('SELECT r.room_ID FROM booking_room br JOIN room r USING(room_ID) WHERE br.booking_ID=? AND br.deleted_At IS NULL ORDER BY r.room_ID FOR UPDATE');
    $stmt->execute([$bookingID]); if (!$stmt->fetchAll(PDO::FETCH_COLUMN)) throw new RuntimeException('Reservation rooms unavailable.');
    $stmt=$pdo->prepare("SELECT b.*,bs.booking_Status_Name,NOW() AS actual_now FROM booking b JOIN booking_status bs USING(booking_Status_ID) WHERE b.booking_ID=? AND b.deleted_At IS NULL AND bs.booking_Status_Name='Confirmed' AND bs.is_Active=1 FOR UPDATE");
    $stmt->execute([$bookingID]); $booking=$stmt->fetch();
    if (!$booking || !$booking['refund_Deadline']) throw new RuntimeException('Only confirmed reservations can be marked as no-show.');
    $stmt=$pdo->prepare("SELECT request_ID FROM stay_extension_request WHERE booking_ID=? AND decision='Pending' AND (expires_At>NOW() OR payment_ID IS NOT NULL) LIMIT 1 FOR UPDATE");
    $stmt->execute([$bookingID]); if ($stmt->fetchColumn()) throw new RuntimeException('Resolve the pending stay extension before recording a no-show.');
    $detail=adminReservationDetails($pdo,$bookingID);
    $clock=bookingDemoStayClock($bookingID,(bool)$detail['demo_booking']);
    if (($clock??'')!==$shownClock) throw new RuntimeException('The stay clock changed. Review again.');
    $effective=$clock??$booking['actual_now'];
    if ($effective<$booking['checkout_Date']) throw new RuntimeException('No-show is only available at or after scheduled checkout.');
    $stmt=$pdo->prepare('SELECT room_ID FROM booking_room WHERE booking_ID=? AND deleted_At IS NULL AND checked_In_At IS NOT NULL LIMIT 1 FOR UPDATE'); $stmt->execute([$bookingID]);
    if ($stmt->fetchColumn()) throw new RuntimeException('A guest arrival was already recorded.');
    $stmt=$pdo->prepare("SELECT p.payment_ID FROM payment p JOIN payment_status ps USING(payment_Status_ID) WHERE p.booking_ID=? AND p.deleted_At IS NULL AND ps.payment_Status_Name='Pending' LIMIT 1 FOR UPDATE"); $stmt->execute([$bookingID]);
    if ($stmt->fetchColumn()) throw new RuntimeException('Resolve pending payments before recording no-show.');
    $actor=authCurrentUser($pdo,true);
    if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$adminID) throw new RuntimeException('Admin session no longer valid.');
    $status=$pdo->query("SELECT booking_Status_ID FROM booking_status WHERE booking_Status_Name='Cancelled' AND is_Active=1 AND blocks_Availability=0")->fetchColumn();
    if (!$status) throw new RuntimeException('Cancellation status unavailable.');
    $totals=cancellationPaymentTotals($pdo,$bookingID);
    $quote=cancellationRefundQuote($booking['refund_Deadline'],$effective,'No show',paymentAmountCents($booking['required_Downpayment']),$totals['deposit'],$totals['receipts'],$totals['refunds']);
    $stmt=$pdo->prepare("INSERT INTO cancellation_request (booking_ID,previous_Status_ID,requested_By,origin,reason,requested_At,policy_Request_At,refund_Deadline,decision,decided_By,decided_At,decision_Reason,approved_Refund,retained_Amount) VALUES (?,?,?,'No show',?,NOW(),?,?,'Approved',?,NOW(),?,?,?)");
    $stmt->execute([$bookingID,$booking['booking_Status_ID'],$adminID,$reason,$effective,$booking['refund_Deadline'],$adminID,$reason,paymentDecimal($quote['refund_cents']),paymentDecimal($quote['retained_cents'])]); $id=(int)$pdo->lastInsertId();
    $stmt=$pdo->prepare('UPDATE booking SET booking_Status_ID=?,hold_Expires_At=NULL WHERE booking_ID=?'); $stmt->execute([$status,$bookingID]);
    $stmt=$pdo->prepare("UPDATE stay_extension_request SET decision='Declined',decided_By=?,decided_At=NOW() WHERE booking_ID=? AND decision='Pending'"); $stmt->execute([$adminID,$bookingID]);
    $stmt=$pdo->prepare('INSERT INTO booking_log (booking_ID,user_ID,booking_Status_ID,action_Type,remarks) VALUES (?,?,?,?,?)'); $stmt->execute([$bookingID,$adminID,$status,$clock?'Demo No Show':'No Show',$reason]);
    return $id;
}

function adminCancellationReviewToken(array $request,array $payments,string $secret): string {
    $rows=[];
    foreach ($payments as $payment) $rows[(int)$payment['payment_ID']]=[$payment['payment_Status_Name'],adminPaymentReviewToken($payment,$secret)];
    ksort($rows);
    return hash_hmac('sha256',json_encode([(int)$request['cancellation_ID'],$request['decision'],$request['policy_Request_At'],$request['refund_Deadline'],$rows]),$secret);
}

function hotelCancellationReviewToken(array $booking,string $secret): string {
    return adminCancellationReviewToken(['cancellation_ID'=>$booking['booking_ID'],'decision'=>$booking['booking_status'],'policy_Request_At'=>$booking['checkin_Date'],'refund_Deadline'=>$booking['checkout_Date']],$booking['payments'],$secret);
}

function adminHotelCancel(PDO $pdo,int $bookingID,int $adminID,string $reason,string $resolution,string $token,bool $demoAcknowledged): int {
    if (!$pdo->inTransaction()) throw new LogicException('Hotel cancellation requires a transaction.');
    $reason=trim($reason);
    if ($reason==='' || strlen($reason)>500) throw new RuntimeException('Enter a hotel cancellation reason of up to 500 bytes.');
    $stmt=$pdo->prepare('SELECT r.room_ID FROM booking_room br JOIN room r USING(room_ID) WHERE br.booking_ID=? AND br.deleted_At IS NULL ORDER BY r.room_ID FOR UPDATE');
    $stmt->execute([$bookingID]); if (!$stmt->fetchAll(PDO::FETCH_COLUMN)) throw new RuntimeException('Reservation rooms unavailable.');
    $stmt=$pdo->prepare("SELECT b.*,bs.booking_Status_Name,NOW() AS actual_now FROM booking b JOIN booking_status bs USING(booking_Status_ID) WHERE b.booking_ID=? AND b.deleted_At IS NULL AND bs.is_Active=1 FOR UPDATE");
    $stmt->execute([$bookingID]); $booking=$stmt->fetch();
    if (!$booking || !$booking['refund_Deadline'] || !in_array($booking['booking_Status_Name'],['Pending Payment','Pending Approval','Confirmed','Cancellation Requested'],true) || $booking['checkout_Date']<=$booking['actual_now']) throw new RuntimeException('This reservation is not eligible for hotel cancellation.');
    $detail=adminReservationDetails($pdo,$bookingID);
    if (!hash_equals(hotelCancellationReviewToken($detail,$_SESSION['auth_token']),$token)) throw new RuntimeException('Reservation or payments changed. Review again.');
    $actor=authCurrentUser($pdo,true);
    if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$adminID) throw new RuntimeException('Admin session no longer valid.');
    $status=$pdo->query("SELECT booking_Status_ID FROM booking_status WHERE booking_Status_Name='Cancellation Requested' AND is_Active=1 AND blocks_Availability=1")->fetchColumn();
    if (!$status) throw new RuntimeException('Cancellation status unavailable.');
    $previous=$booking['booking_Status_ID'];
    if ($booking['booking_Status_Name']==='Cancellation Requested') {
        $stmt=$pdo->prepare("SELECT cancellation_ID,previous_Status_ID FROM cancellation_request WHERE booking_ID=? AND decision='Pending' AND origin='Guest' FOR UPDATE"); $stmt->execute([$bookingID]); $pending=$stmt->fetch();
        if (!$pending) throw new RuntimeException('Resolve the existing cancellation request first.');
        $previous=$pending['previous_Status_ID'];
        $stmt=$pdo->prepare("UPDATE cancellation_request SET decision='Rejected',decided_By=?,decided_At=NOW(),decision_Reason='Superseded by hotel cancellation with full refund eligibility.' WHERE cancellation_ID=?"); $stmt->execute([$adminID,$pending['cancellation_ID']]);
    }
    $now=$booking['actual_now'];
    $stmt=$pdo->prepare("INSERT INTO cancellation_request (booking_ID,previous_Status_ID,requested_By,origin,reason,requested_At,policy_Request_At,refund_Deadline) VALUES (?,?,?,'Hotel',?,?,?,?)");
    $stmt->execute([$bookingID,$previous,$adminID,$reason,$now,$now,$booking['refund_Deadline']]); $id=(int)$pdo->lastInsertId();
    $stmt=$pdo->prepare('UPDATE booking SET booking_Status_ID=? WHERE booking_ID=?'); $stmt->execute([$status,$bookingID]);
    $request=['cancellation_ID'=>$id,'decision'=>'Pending','policy_Request_At'=>$now,'refund_Deadline'=>$booking['refund_Deadline']];
    adminDecideCancellation($pdo,$bookingID,$id,$adminID,'approve',$reason,$resolution,adminCancellationReviewToken($request,$detail['payments'],$_SESSION['auth_token']),$demoAcknowledged);
    return $id;
}

function adminDecideCancellation(PDO $pdo,int $bookingID,int $requestID,int $adminID,string $decision,string $reason,string $paymentResolution,string $reviewToken,bool $demoAcknowledged): string {
    if (!$pdo->inTransaction()) throw new LogicException('Cancellation decision requires a transaction.');
    $reason=trim($reason);
    if (!in_array($decision,['approve','reject'],true) || $reason==='' || strlen($reason)>500) throw new RuntimeException('Enter a decision reason of up to 500 bytes.');
    $stmt=$pdo->prepare('SELECT r.room_ID FROM booking_room br JOIN room r USING(room_ID) WHERE br.booking_ID=? AND br.deleted_At IS NULL ORDER BY r.room_ID FOR UPDATE');
    $stmt->execute([$bookingID]);
    if (!$stmt->fetchAll(PDO::FETCH_COLUMN)) throw new RuntimeException('Reservation rooms unavailable.');
    $stmt=$pdo->prepare('SELECT b.*,bs.booking_Status_Name,bs.is_Active FROM booking b JOIN booking_status bs USING(booking_Status_ID) WHERE b.booking_ID=? AND b.deleted_At IS NULL FOR UPDATE');
    $stmt->execute([$bookingID]); $booking=$stmt->fetch();
    if (!$booking || $booking['booking_Status_Name']!=='Cancellation Requested' || !(int)$booking['is_Active']) throw new RuntimeException('This booking is no longer awaiting cancellation.');
    $stmt=$pdo->prepare('SELECT cr.*,bs.booking_Status_Name AS previous_status FROM cancellation_request cr JOIN booking_status bs ON bs.booking_Status_ID=cr.previous_Status_ID WHERE cr.cancellation_ID=? AND cr.booking_ID=? FOR UPDATE');
    $stmt->execute([$requestID,$bookingID]); $request=$stmt->fetch();
    if (!$request || $request['decision']!=='Pending' || !in_array($request['previous_status'],['Pending Payment','Pending Approval','Confirmed'],true)) throw new RuntimeException('Cancellation request changed. Refresh and review again.');
    $stmt=$pdo->prepare('SELECT room_ID FROM booking_room WHERE booking_ID=? AND deleted_At IS NULL AND checked_In_At IS NOT NULL LIMIT 1 FOR UPDATE');
    $stmt->execute([$bookingID]); if ($stmt->fetchColumn()) throw new RuntimeException('This reservation has an arrival record. Review with reception.');
    $stmt=$pdo->prepare('SELECT p.payment_ID,p.amount,p.reference_No,ps.payment_Status_Name,ps.counts_As_Paid,pt.payment_Type_Name,pt.balance_Effect,pm.payment_Method_Name,pe.payment_ID AS evidence_ID,pe.is_Demo,pe.normalized_Reference,(OCTET_LENGTH(pe.receipt_Data)>0 AND pe.receipt_Mime IN (\'image/jpeg\',\'image/png\')) AS has_receipt,(SELECT COALESCE(MAX(h.history_ID),0) FROM payment_evidence_history h WHERE h.payment_ID=p.payment_ID) AS evidence_revision FROM payment p JOIN payment_status ps USING(payment_Status_ID) JOIN payment_type pt USING(payment_Type_ID) JOIN payment_method pm USING(payment_Method_ID) LEFT JOIN payment_evidence pe USING(payment_ID) WHERE p.booking_ID=? AND p.deleted_At IS NULL ORDER BY p.payment_ID FOR UPDATE');
    $stmt->execute([$bookingID]); $payments=$stmt->fetchAll();
    if (!hash_equals(adminCancellationReviewToken($request,$payments,$_SESSION['auth_token']),$reviewToken)) throw new RuntimeException('Cancellation or payment details changed. Review again.');
    $actor=authCurrentUser($pdo,true);
    if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$adminID) throw new RuntimeException('Admin session is no longer valid.');
    $now=$pdo->query('SELECT NOW()')->fetchColumn();
    $refund=$retained=null;
    if ($decision==='approve') {
        $pending=array_values(array_filter($payments,fn($p)=>$p['payment_Status_Name']==='Pending'));
        if ($pending) {
            if (count($pending)!==1 || $pending[0]['payment_Type_Name']!=='Downpayment' || (int)$pending[0]['balance_Effect']!==1 || (int)$pending[0]['counts_As_Paid']!==0 || !in_array($paymentResolution,['received','not_received'],true)) throw new RuntimeException('Resolve the pending downpayment before approving cancellation.');
            $payment=$pending[0];
            $stmt=$pdo->prepare("SELECT topup_Amount FROM stay_extension_request WHERE booking_ID=? AND payment_ID=? AND decision='Pending' FOR UPDATE");
            $stmt->execute([$bookingID,$payment['payment_ID']]); $extensionAmount=$stmt->fetchColumn();
            $expectedAmount=$extensionAmount===false?$booking['required_Downpayment']:$extensionAmount;
            if (!$demoAcknowledged) throw new RuntimeException('Confirm classroom demonstration payment handling.');
            if ($paymentResolution==='received' && (!cancellationHasReviewableEvidence($payment) || paymentAmountCents($payment['amount'])<=0 || paymentAmountCents($payment['amount'])!==paymentAmountCents($expectedAmount))) {
                throw new RuntimeException('A valid classroom receipt, matching reference and exact downpayment amount are required before verifying payment during cancellation.');
            }
            $target=$paymentResolution==='received'?'Verified':'Cancelled';
            $stmt=$pdo->prepare('SELECT payment_Status_ID FROM payment_status WHERE payment_Status_Name=? AND is_Active=1 AND counts_As_Paid=?'); $stmt->execute([$target,$paymentResolution==='received'?1:0]); $paymentStatus=$stmt->fetchColumn();
            if (!$paymentStatus) throw new RuntimeException('Payment status unavailable.');
            $stmt=$pdo->prepare('UPDATE payment SET payment_Status_ID=?,processed_By=?'.($paymentResolution==='received'?',payment_Date=COALESCE(payment_Date,NOW())':'').' WHERE payment_ID=?'); $stmt->execute([$paymentStatus,$adminID,$payment['payment_ID']]);
            $stmt=$pdo->prepare('INSERT INTO booking_log (booking_ID,user_ID,booking_Status_ID,action_Type,remarks) VALUES (?,?,?,?,?)');
            $stmt->execute([$bookingID,$adminID,$booking['booking_Status_ID'],'Cancellation Payment Review',$paymentResolution==='received'?'Simulated downpayment independently verified during cancellation review.':'Admin confirmed no valid simulated payment; pending downpayment cancelled.']);
        } elseif ($paymentResolution!=='') throw new RuntimeException('No pending payment needs review.');
        $totals=cancellationPaymentTotals($pdo,$bookingID);
        $quote=cancellationRefundQuote($request['refund_Deadline'],$request['policy_Request_At'],$request['origin'],paymentAmountCents($booking['required_Downpayment']),$totals['deposit'],$totals['receipts'],$totals['refunds']);
        $refund=paymentDecimal($quote['refund_cents']); $retained=paymentDecimal($quote['retained_cents']);
        $target='Cancelled';
    } else {
        $target=$request['previous_status'];
        if ($target==='Pending Payment' && (empty($booking['hold_Expires_At']) || $booking['hold_Expires_At']<=$now || $booking['checkout_Date']<=$now)) $target='Expired';
    }
    $blocks=in_array($target,['Pending Payment','Pending Approval','Confirmed'],true)?1:0;
    $stmt=$pdo->prepare('SELECT booking_Status_ID FROM booking_status WHERE booking_Status_Name=? AND is_Active=1 AND blocks_Availability=?'); $stmt->execute([$target,$blocks]); $status=$stmt->fetchColumn();
    if (!$status) throw new RuntimeException('Booking status unavailable.');
    $stmt=$pdo->prepare('UPDATE booking SET booking_Status_ID=?,hold_Expires_At='.($target==='Pending Payment'?'hold_Expires_At':'NULL').' WHERE booking_ID=?'); $stmt->execute([$status,$bookingID]);
    if ($decision==='approve') {
        $stmt=$pdo->prepare("UPDATE stay_extension_request SET decision='Declined',decided_By=?,decided_At=NOW() WHERE booking_ID=? AND decision='Pending'"); $stmt->execute([$adminID,$bookingID]);
    }
    $stmt=$pdo->prepare('UPDATE cancellation_request SET decision=?,decided_By=?,decided_At=NOW(),decision_Reason=?,approved_Refund=?,retained_Amount=? WHERE cancellation_ID=? AND decision=\'Pending\'');
    $stmt->execute([$decision==='approve'?'Approved':'Rejected',$adminID,$reason,$refund,$retained,$requestID]);
    if ($stmt->rowCount()!==1) throw new RuntimeException('Cancellation decision changed.');
    $stmt=$pdo->prepare('INSERT INTO booking_log (booking_ID,user_ID,booking_Status_ID,action_Type,remarks) VALUES (?,?,?,?,?)'); $stmt->execute([$bookingID,$adminID,$status,$decision==='approve'?'Cancellation Approved':'Cancellation Rejected',$reason]);
    return $decision==='approve'?'Cancellation approved. The reserved dates are released. Approved refund: PHP '.$refund.'. Review the refund section for payout recording.':'Cancellation rejected. Reservation status: '.$target.'.';
}
