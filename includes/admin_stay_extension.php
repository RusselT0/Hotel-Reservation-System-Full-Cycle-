<?php

require_once __DIR__.'/auth_session.php';
require_once __DIR__.'/room_availability.php';
require_once __DIR__.'/admin_balance_settlement.php';
require_once __DIR__.'/demo_stay_clock.php';
require_once __DIR__.'/stay_extension_request.php';
require_once __DIR__.'/admin_reservation_actions.php';
require_once __DIR__.'/cancellation_policy.php';

function adminExtensionNightlyCents(array $rooms): int {
    return array_sum(array_map(fn($room)=>paymentAmountCents($room['nightly_Rate']),$rooms));
}

function adminExtensionPercent(array $booking): float {
    $total=paymentAmountCents($booking['booking_Amount']);
    $rate=$booking['deposit_Percent']??($total>0?100*paymentAmountCents($booking['required_Downpayment'])/$total:0);
    if (!is_numeric($rate) || $rate<=0 || $rate>100) throw new RuntimeException('The original downpayment percentage requires review.');
    return (float)$rate;
}

function adminExtensionDepositCents(array $payments): int {
    $deposit=0;
    foreach ($payments as $payment) if ((int)$payment['counts_As_Paid']===1 && ($payment['payment_Type_Name']==='Downpayment' || (int)$payment['balance_Effect']===-1)) $deposit+=paymentAmountCents($payment['amount'])*(int)$payment['balance_Effect'];
    return $deposit;
}

function adminStayExtensionPlan(array $booking, array $rooms, int $verifiedCents, string $day, ?int $verifiedDeposit=null): array {
    $zone=new DateTimeZone('Asia/Manila');
    if (!preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/',$day)) throw new RuntimeException('Select a valid later checkout date.');
    $newDay=DateTimeImmutable::createFromFormat('!Y-m-d',$day,$zone);
    $oldDay=DateTimeImmutable::createFromFormat('!Y-m-d',substr($booking['checkout_Date'],0,10),$zone);
    if (!$newDay || $newDay->format('Y-m-d')!==$day || !$oldDay || $newDay<=$oldDay) throw new RuntimeException('The new checkout must be later than the current checkout date.');
    $nights=(int)$oldDay->diff($newDay)->days;
    $rate=adminExtensionNightlyCents($rooms);
    $total=paymentAmountCents($booking['booking_Amount']);
    // DECIMAL(12,2) capacity; check before multiplying large date intervals.
    if ($rate<=0 || $total<=0 || $rate>intdiv(999999999999-$total,$nights)) throw new RuntimeException('The extension amount requires pricing review.');
    $extra=$rate*$nights;
    $inHouse=($booking['booking_status']??$booking['booking_Status_Name']??'Confirmed')==='Checked In';
    $oldDeposit=paymentAmountCents($booking['required_Downpayment']);
    $required=$inHouse?$oldDeposit:(int)round(($total+$extra)*adminExtensionPercent($booking)/100);
    $topup=$inHouse?0:max(0,$required-($verifiedDeposit??$oldDeposit));
    if ($required<$oldDeposit || $verifiedCents+$topup>$total+$extra) throw new RuntimeException('The revised downpayment requires payment reconciliation.');
    return ['checkout_Date'=>$day.' '.substr($booking['checkout_Date'],11),'nights'=>$nights,'extra'=>$extra,'total'=>$total+$extra,'deposit'=>$required,'topup'=>$topup,'due'=>$total+$extra-$verifiedCents-$topup];
}

function adminExtensionReviewToken(array $booking,array $rooms,int $verifiedCents,string $secret,?string $clock): string {
    $rates=[];
    foreach ($rooms as $room) $rates[(int)$room['room_ID']]=paymentAmountCents($room['nightly_Rate']);
    ksort($rates);
    return hash_hmac('sha256',json_encode([(int)$booking['booking_ID'],$booking['booking_status']??$booking['booking_Status_Name'],
        $booking['checkin_Date'],$booking['checkout_Date'],$booking['refund_Deadline'],paymentAmountCents($booking['booking_Amount']),
        paymentAmountCents($booking['required_Downpayment']),adminExtensionPercent($booking),$rates,$verifiedCents,(bool)$booking['demo_booking'],$clock],JSON_THROW_ON_ERROR),$secret);
}

// The caller commits the dates, changed total, audit and any on-site payment together.
function adminExtendStay(PDO $pdo,int $bookingID,int $adminID,string $day,string $reason,string $token,bool $consent,array $preview,?int $methodID,string $reference,bool $received,bool $demoAcknowledged,?int $requestID=null,string $paymentToken='', string $receivedAmount=''): array {
    if (!$pdo->inTransaction()) throw new LogicException('Stay extension requires a transaction.');
    $reason=trim($reason);
    if (!$consent || $reason==='' || strlen($reason)>250) throw new RuntimeException('Confirm guest consent and enter a reason of up to 250 bytes.');
    $stmt=$pdo->prepare('SELECT room_ID FROM booking_room WHERE booking_ID=? AND deleted_At IS NULL ORDER BY room_ID');
    $stmt->execute([$bookingID]); $ids=array_map('intval',$stmt->fetchAll(PDO::FETCH_COLUMN));
    if (!$ids) throw new RuntimeException('No assigned rooms found.');
    $lock=$pdo->prepare('SELECT room_ID FROM room WHERE room_ID=? AND deleted_At IS NULL FOR UPDATE');
    foreach ($ids as $id) { $lock->execute([$id]); if (!$lock->fetchColumn()) throw new RuntimeException('An assigned room is unavailable.'); }

    $stmt=$pdo->prepare('SELECT b.*,bs.booking_Status_Name,bs.is_Active,bs.blocks_Availability FROM booking b JOIN booking_status bs USING(booking_Status_ID) WHERE b.booking_ID=? AND b.deleted_At IS NULL FOR UPDATE');
    $stmt->execute([$bookingID]); $booking=$stmt->fetch();
    if (!$booking || !in_array($booking['booking_Status_Name'],['Confirmed','Checked In'],true) || !(int)$booking['is_Active'] || !(int)$booking['blocks_Availability'] || !$booking['refund_Deadline']) throw new RuntimeException('Only confirmed or checked-in reservations with valid stay details can be extended.');
    $inHouse=$booking['booking_Status_Name']==='Checked In';
    $stmt=$pdo->prepare("UPDATE stay_extension_request SET decision='Expired',decided_At=NOW() WHERE booking_ID=? AND decision='Pending' AND payment_ID IS NULL AND expires_At<=NOW()");
    $stmt->execute([$bookingID]);
    $stmt=$pdo->prepare("SELECT * FROM stay_extension_request WHERE booking_ID=? AND decision='Pending' FOR UPDATE");
    $stmt->execute([$bookingID]); $request=$stmt->fetch();
    if ($requestID!==null) {
        if ($inHouse || !$request || (int)$request['request_ID']!==$requestID) throw new RuntimeException('The extension request expired or changed. Review the reservation again.');
        $day=substr($request['new_Checkout'],0,10); $reason=$request['reason'];
    } elseif ($request) throw new RuntimeException('Resolve the existing extension request first.');
    $stmt=$pdo->prepare('SELECT room_ID,nightly_Rate,checked_In_At,checked_Out_At FROM booking_room WHERE booking_ID=? AND deleted_At IS NULL ORDER BY room_ID FOR UPDATE');
    $stmt->execute([$bookingID]); $rooms=$stmt->fetchAll();
    if (array_map('intval',array_column($rooms,'room_ID'))!==$ids) throw new RuntimeException('Room assignments changed.');
    foreach ($rooms as $room) {
        if ($room['checked_Out_At']!==null || ($inHouse!==($room['checked_In_At']!==null))) throw new RuntimeException('Recorded arrival or departure is inconsistent with the reservation status.');
    }
    $stmt=$pdo->prepare("SELECT cancellation_ID FROM cancellation_request WHERE booking_ID=? AND decision='Pending' LIMIT 1 FOR UPDATE");
    $stmt->execute([$bookingID]); if ($stmt->fetchColumn()) throw new RuntimeException('Resolve the pending cancellation request first.');

    $stmt=$pdo->prepare('SELECT p.payment_ID,p.amount,p.reference_No,p.deleted_At,ps.counts_As_Paid,ps.payment_Status_Name,pt.balance_Effect,pt.payment_Type_Name,pm.payment_Method_Name,pe.payment_ID AS evidence_ID,pe.is_Demo,pe.normalized_Reference,(OCTET_LENGTH(pe.receipt_Data)>0 AND pe.receipt_Mime IN (\'image/jpeg\',\'image/png\')) AS has_receipt,(SELECT COALESCE(MAX(h.history_ID),0) FROM payment_evidence_history h WHERE h.payment_ID=p.payment_ID) AS evidence_revision FROM payment p JOIN payment_status ps USING(payment_Status_ID) JOIN payment_type pt USING(payment_Type_ID) JOIN payment_method pm USING(payment_Method_ID) LEFT JOIN payment_evidence pe USING(payment_ID) WHERE p.booking_ID=? ORDER BY p.payment_ID FOR UPDATE');
    $stmt->execute([$bookingID]); $net=0; $deposit=0; $submittedPayment=null;
    foreach ($stmt->fetchAll() as $payment) {
        if ($payment['deleted_At']!==null) continue;
        if ($payment['payment_Status_Name']==='Pending') {
            if ($requestID===null || (int)($request['payment_ID']??0)!==(int)$payment['payment_ID']) throw new RuntimeException('Resolve pending payments before extending a stay.');
            $submittedPayment=$payment; continue;
        }
        if (!(int)$payment['counts_As_Paid']) continue;
        $amount=paymentAmountCents($payment['amount'])*(int)$payment['balance_Effect'];
        $net+=$amount;
        if ($payment['payment_Type_Name']==='Downpayment' || (int)$payment['balance_Effect']===-1) $deposit+=$amount;
    }
    $oldTotal=paymentAmountCents($booking['booking_Amount']);
    if ($deposit<paymentAmountCents($booking['required_Downpayment']) || $net<0 || $net>$oldTotal || ($inHouse && $net!==$oldTotal)) throw new RuntimeException('Reconcile the existing reservation payments before extending the stay.');
    $booking['demo_booking']=1;
    $clock=$inHouse?bookingDemoStayClock($bookingID,true):null;
    if ($inHouse) {
        $stmt=$pdo->prepare("SELECT log_ID FROM booking_log WHERE booking_ID=? AND action_Type='Demo Checked In' LIMIT 1 FOR UPDATE");
        $stmt->execute([$bookingID]); $simulated=$stmt->fetchColumn()!==false;
        if ($simulated!==($clock!==null)) throw new RuntimeException('Use the correct actual or demo stay clock before extending the stay.');
    }
    if (!hash_equals(adminExtensionReviewToken($booking,$rooms,$net,$_SESSION['auth_token'],$clock),$token)) throw new RuntimeException('Reservation dates, rates or payments changed. Review again.');
    $plan=adminStayExtensionPlan($booking,$rooms,$net,$day,$deposit);
    if ($preview!==['extra'=>paymentDecimal($plan['extra']),'total'=>paymentDecimal($plan['total']),'due'=>paymentDecimal($plan['due']),'deposit'=>paymentDecimal($plan['deposit']),'topup'=>paymentDecimal($plan['topup'])]) throw new RuntimeException('The displayed extension amount changed. Review the charges again.');

    $conflict=$pdo->prepare('SELECT b.booking_ID FROM booking_room br JOIN booking b USING(booking_ID) JOIN booking_status bs USING(booking_Status_ID) WHERE br.room_ID=? AND b.booking_ID<>? AND '.roomBlockingReservationSql().' AND b.checkin_Date<? AND '.roomBlockingCheckoutSql(true).'>? LIMIT 1 FOR UPDATE');
    foreach ($ids as $id) {
        $roomEligible=$inHouse?roomReadyForBooking($pdo,$id,true,$bookingID):roomBookableInAdvance($pdo,$id,true);
        if (!$roomEligible) throw new RuntimeException('An assigned room is unavailable for this extension.');
        $conflict->execute([$id,$bookingID,$plan['checkout_Date'],$booking['checkout_Date']]);
        if ($conflict->fetchColumn()) throw new RuntimeException('An assigned room is reserved or held by another booking during the additional nights.');
    }
    $actor=authCurrentUser($pdo,true);
    if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$adminID) throw new RuntimeException('Your administrator session is no longer valid.');
    $now=$clock??$pdo->query('SELECT NOW()')->fetchColumn();
    if ($now>=($inHouse || $submittedPayment?$booking['checkout_Date']:$booking['checkin_Date'])) throw new RuntimeException('The scheduled stay deadline has passed. Review the reservation with reception.');
    if (!$inHouse && $requestID===null) {
        $minutes=filter_var($pdo->query("SELECT setting_Value FROM hotel_setting WHERE setting_Key='pending_hold_minutes'")->fetchColumn(),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1440]]);
        if (!$minutes) throw new RuntimeException('Reservation hold settings require review.');
        $expiry=min((new DateTimeImmutable($now))->modify('+'.$minutes.' minutes')->format('Y-m-d H:i:s'),$booking['checkin_Date']);
        $stmt=$pdo->prepare('INSERT INTO stay_extension_request (booking_ID,old_Checkin,old_Checkout,old_Total,old_Deposit,new_Checkout,new_Total,new_Deposit,topup_Amount,reason,created_By,expires_At) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$bookingID,$booking['checkin_Date'],$booking['checkout_Date'],$booking['booking_Amount'],$booking['required_Downpayment'],$plan['checkout_Date'],paymentDecimal($plan['total']),paymentDecimal($plan['deposit']),paymentDecimal($plan['topup']),$reason,$adminID,$expiry]);
        return $plan+['in_house'=>false,'pending'=>true,'request_id'=>(int)$pdo->lastInsertId()];
    }
    if ($submittedPayment && $plan['topup']<=0) throw new RuntimeException('The submitted extension payment requires reconciliation.');
    $paymentID=null;
    $manualAmount=$inHouse?$plan['extra']:$plan['topup'];
    if (!$submittedPayment && $manualAmount>0 && (!preg_match('/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/',$receivedAmount) || paymentAmountCents($receivedAmount)!==$manualAmount)) {
        throw new RuntimeException('Enter the exact simulated extension payment received before confirming.');
    }
    if (!$inHouse) {
        if ((!$submittedPayment && $request['expires_At']<=$now) || $request['old_Checkin']!==$booking['checkin_Date'] || $request['old_Checkout']!==$booking['checkout_Date'] || $request['old_Total']!==$booking['booking_Amount'] || $request['old_Deposit']!==$booking['required_Downpayment'] || $request['new_Checkout']!==$plan['checkout_Date'] || $request['new_Total']!==paymentDecimal($plan['total']) || $request['new_Deposit']!==paymentDecimal($plan['deposit']) || $request['topup_Amount']!==paymentDecimal($plan['topup'])) throw new RuntimeException('The extension quote expired or changed. Review the reservation again.');
        if ($plan['topup']>0) {
            if (!$received || !$demoAcknowledged) throw new RuntimeException('Verify the exact simulated additional downpayment and confirm classroom simulation.');
            if ($submittedPayment) {
                if (!hash_equals(adminPaymentReviewToken($submittedPayment,$_SESSION['auth_token']),$paymentToken) || !cancellationHasReviewableEvidence($submittedPayment) || $submittedPayment['payment_Type_Name']!=='Downpayment' || (int)$submittedPayment['balance_Effect']!==1 || (int)$submittedPayment['counts_As_Paid']!==0 || paymentAmountCents($submittedPayment['amount'])!==$plan['topup']) throw new RuntimeException('The submitted payment evidence changed. Review again.');
                $paymentID=(int)$submittedPayment['payment_ID'];
                $status=$pdo->query("SELECT payment_Status_ID FROM payment_status WHERE payment_Status_Name='Verified' AND is_Active=1 AND counts_As_Paid=1")->fetchColumn();
                if (!$status) throw new RuntimeException('Verified payment status unavailable.');
                $stmt=$pdo->prepare('UPDATE payment SET payment_Status_ID=?,processed_By=?,payment_Date=NOW() WHERE payment_ID=?'); $stmt->execute([$status,$adminID,$paymentID]);
            } else {
                if (!$methodID || $request['payment_ID']!==null) throw new RuntimeException('Review the current extension payment first.');
                $paymentID=adminRecordVerifiedPayment($pdo,$bookingID,$adminID,$methodID,$plan['topup'],$reference,'Downpayment');
            }
        }
        $confirmedAt=$pdo->query('SELECT NOW()')->fetchColumn();
        if ($confirmedAt>=($submittedPayment?$booking['checkout_Date']:$request['expires_At'])) throw new RuntimeException('The extension confirmation deadline passed. Review the submitted payment with reception.');
        $stmt=$pdo->prepare("UPDATE stay_extension_request SET decision='Approved',decided_By=?,decided_At=NOW(),payment_ID=? WHERE request_ID=?");
        $stmt->execute([$adminID,$paymentID,$requestID]);
    }
    if ($inHouse) {
        foreach ($rooms as $room) if ($now<$room['checked_In_At']) throw new RuntimeException('The stay clock is earlier than the recorded check-in.');
        if (!$received || !$methodID || !$demoAcknowledged) throw new RuntimeException('Confirm the exact simulated extension charge and classroom simulation.');
        adminRecordVerifiedPayment($pdo,$bookingID,$adminID,$methodID,$plan['extra'],$reference);
        if ($clock===null && $pdo->query('SELECT NOW()')->fetchColumn()>=$booking['checkout_Date']) throw new RuntimeException('The scheduled checkout time passed. Review the stay and payment at reception.');
    }

    $remarks='Checkout '.$booking['checkout_Date'].' -> '.$plan['checkout_Date'].'. Added '.$plan['nights'].' night(s), PHP '.paymentDecimal($plan['extra']).'. Total PHP '.paymentDecimal($oldTotal).' -> '.paymentDecimal($plan['total']).'. '.($inHouse?'Additional simulated credit recorded. ':'Deposit PHP '.paymentDecimal($plan['deposit']).'; top-up PHP '.paymentDecimal($plan['topup']).'. ').'Consent confirmed. Reason: '.$reason;
    if (strlen($remarks)>500) throw new RuntimeException('The extension reason is too long for the audit record.');
    $stmt=$pdo->prepare('UPDATE booking SET checkout_Date=?,booking_Amount=?,required_Downpayment=?,deposit_Percent=? WHERE booking_ID=?');
    $stmt->execute([$plan['checkout_Date'],paymentDecimal($plan['total']),paymentDecimal($plan['deposit']),adminExtensionPercent($booking),$bookingID]);
    if ($stmt->rowCount()!==1) throw new RuntimeException('The stay could not be extended.');
    $stmt=$pdo->prepare("INSERT INTO booking_log (booking_ID,user_ID,booking_Status_ID,action_Type,remarks) VALUES (?,?,?,'Stay Extended',?)");
    $stmt->execute([$bookingID,$adminID,$booking['booking_Status_ID'],$remarks]);
    return $plan+['in_house'=>$inHouse,'pending'=>false];
}

function adminDeclineStayExtension(PDO $pdo,int $bookingID,int $requestID,int $adminID,bool $noFunds,string $paymentToken='',bool $reconcileReceived=false): void {
    if (!$pdo->inTransaction() || $noFunds===$reconcileReceived) throw new RuntimeException('Confirm receipt or the absence of additional funds before closing the request.');
    $stmt=$pdo->prepare('SELECT r.room_ID FROM booking_room br JOIN room r USING(room_ID) WHERE br.booking_ID=? AND br.deleted_At IS NULL ORDER BY r.room_ID FOR UPDATE');
    $stmt->execute([$bookingID]); if (!$stmt->fetchAll(PDO::FETCH_COLUMN)) throw new RuntimeException('Reservation rooms unavailable.');
    $stmt=$pdo->prepare('SELECT b.booking_ID,b.booking_Status_ID,b.checkout_Date,bs.booking_Status_Name FROM booking b JOIN booking_status bs USING(booking_Status_ID) WHERE b.booking_ID=? AND b.deleted_At IS NULL FOR UPDATE');
    $stmt->execute([$bookingID]); $booking=$stmt->fetch(); if (!$booking) throw new RuntimeException('Reservation unavailable.');
    $actor=authCurrentUser($pdo,true);
    if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$adminID) throw new RuntimeException('Admin session no longer valid.');
    $stmt=$pdo->prepare("SELECT payment_ID,topup_Amount FROM stay_extension_request WHERE request_ID=? AND booking_ID=? AND decision='Pending' FOR UPDATE");
    $stmt->execute([$requestID,$bookingID]); $row=$stmt->fetch();
    if (!$row) throw new RuntimeException('The extension request changed.');
    if ($row['payment_ID']!==null) {
        $stmt=$pdo->prepare("SELECT p.payment_ID,p.amount,p.reference_No,pm.payment_Method_Name,ps.counts_As_Paid,pt.balance_Effect,pt.payment_Type_Name,pe.payment_ID AS evidence_ID,pe.is_Demo,pe.normalized_Reference,(OCTET_LENGTH(pe.receipt_Data)>0 AND pe.receipt_Mime IN ('image/jpeg','image/png')) AS has_receipt,(SELECT COALESCE(MAX(h.history_ID),0) FROM payment_evidence_history h WHERE h.payment_ID=p.payment_ID) AS evidence_revision FROM payment p JOIN payment_status ps USING(payment_Status_ID) JOIN payment_method pm USING(payment_Method_ID) JOIN payment_type pt USING(payment_Type_ID) LEFT JOIN payment_evidence pe USING(payment_ID) WHERE p.payment_ID=? AND p.booking_ID=? AND p.deleted_At IS NULL AND ps.payment_Status_Name='Pending' FOR UPDATE");
        $stmt->execute([$row['payment_ID'],$bookingID]); $payment=$stmt->fetch();
        if (!$payment || !hash_equals(adminPaymentReviewToken($payment,$_SESSION['auth_token']),$paymentToken)) throw new RuntimeException('Review the current submitted receipt before closing the extension.');
        if ((int)$payment['counts_As_Paid']!==0 || $payment['payment_Type_Name']!=='Downpayment' || (int)$payment['balance_Effect']!==1) throw new RuntimeException('The extension payment requires manual reconciliation.');
        if ($reconcileReceived && ($booking['booking_Status_Name']!=='Confirmed' || $booking['checkout_Date']>$pdo->query('SELECT NOW()')->fetchColumn() || !cancellationHasReviewableEvidence($payment) || $payment['amount']!==$row['topup_Amount'] || paymentAmountCents($payment['amount'])<=0)) throw new RuntimeException('This reconciliation requires valid matching extension evidence after the original stay ended.');
        $target=$reconcileReceived?'Verified':'Cancelled';
        $stmt=$pdo->prepare('SELECT payment_Status_ID FROM payment_status WHERE payment_Status_Name=? AND counts_As_Paid=? AND is_Active=1'); $stmt->execute([$target,$reconcileReceived?1:0]); $status=$stmt->fetchColumn();
        if (!$status) throw new RuntimeException('Payment status unavailable.');
        $stmt=$pdo->prepare('UPDATE payment SET payment_Status_ID=?,processed_By=?'.($reconcileReceived?',payment_Date=NOW()':'').' WHERE payment_ID=?'); $stmt->execute([$status,$adminID,$row['payment_ID']]);
        if ($reconcileReceived) {
            $stmt=$pdo->prepare("INSERT INTO booking_log (booking_ID,user_ID,booking_Status_ID,action_Type,remarks) VALUES (?,?,?,'Extension Payment Reconciled','Verified top-up after original stay ended; extension closed for cancellation or no-show refund review.')");
            $stmt->execute([$bookingID,$adminID,$booking['booking_Status_ID']]);
        }
    } elseif ($reconcileReceived) throw new RuntimeException('No submitted extension payment to reconcile.');
    $stmt=$pdo->prepare("UPDATE stay_extension_request SET decision='Declined',decided_By=?,decided_At=NOW() WHERE request_ID=? AND booking_ID=? AND decision='Pending'");
    $stmt->execute([$adminID,$requestID,$bookingID]);
    if ($stmt->rowCount()!==1) throw new RuntimeException('The extension request changed. Review again.');
}
