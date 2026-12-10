<?php
require_once __DIR__.'/hotel_mailer.php';
require_once __DIR__.'/payment_balance.php';
require_once __DIR__.'/cancellation_policy.php';

// Called after committed business actions. SMTP failure must never undo a booking.
function notifyReservation(PDO $pdo,int $bookingID,string $event,string $reason='',?int $requestID=null,?int $refundPaymentID=null,?string $accessKey=null): bool {
    try {
        if ($pdo->inTransaction()) return false;
        $stmt=$pdo->prepare('SELECT b.booking_Status_ID,b.reservation_Reference,b.checkin_Date,b.checkout_Date,b.booking_Amount,b.required_Downpayment,b.hold_Expires_At,b.refund_Deadline,b.guest_Access_Hash,u.password_Hash,u.email_Address,bs.booking_Status_Name FROM booking b JOIN users u USING(user_ID) JOIN booking_status bs USING(booking_Status_ID) WHERE b.booking_ID=? AND b.deleted_At IS NULL AND u.deleted_At IS NULL');
        $stmt->execute([$bookingID]); $booking=$stmt->fetch();
        if (!$booking) return false;
        $summary=bookingPaymentSummary($pdo,$bookingID);
        $balance=paymentBalanceCents($booking['booking_Amount'],$summary['verified_paid']);
        $money=fn($value)=>'PHP '.number_format((float)$value,2);
        $dates="Reservation reference: {$booking['reservation_Reference']}\nCheck-in: {$booking['checkin_Date']} (PHT)\nCheckout: {$booking['checkout_Date']} (PHT)\n";
        if (in_array($event,['cancellation_requested','cancellation_approved','cancellation_rejected','refund_recorded'],true)) {
            $stmt=$pdo->prepare('SELECT cancellation_ID,decision,decision_Reason,retained_Amount,origin FROM cancellation_request WHERE booking_ID=? ORDER BY cancellation_ID DESC LIMIT 1');
            $stmt->execute([$bookingID]); $request=$stmt->fetch();
            if (!$request || (int)$request['cancellation_ID']!==$requestID) return false;
            $expectedDecision=match($event){'cancellation_requested'=>'Pending','cancellation_rejected'=>'Rejected',default=>'Approved'};
            if ($request['decision']!==$expectedDecision) return false;
            $expected=match($event){'cancellation_requested'=>'Cancellation Requested','cancellation_rejected'=>$booking['booking_Status_Name'],default=>'Cancelled'};
            if ($event==='cancellation_requested') {
                $subject='Cancellation request received'; $message='Your request is awaiting Admin review. The reservation remains held until approval.';
            } elseif ($event==='cancellation_rejected') {
                $subject='Cancellation request rejected'; $message="Reason: {$request['decision_Reason']}\nCurrent reservation status: {$booking['booking_Status_Name']}.";
            } else {
                $progress=cancellationRefundProgress($pdo,$requestID);
                $amounts='Approved refund: '.$money(paymentDecimal($progress['approved']))."\nRecorded refunds: ".$money(paymentDecimal($progress['paid']))."\nOutstanding refund: ".$money(paymentDecimal($progress['due']))."\nRetained amount: ".$money($request['retained_Amount']);
                if ($event==='cancellation_approved') {
                    $subject=match($request['origin']){'No show'=>'Reservation marked no-show','Hotel'=>'Reservation cancelled by hotel',default=>'Cancellation approved'};
                    $message=match($request['origin']){'No show'=>'Your reserved stay ended without a recorded arrival. The reservation is closed as a no-show.','Hotel'=>"The hotel cancelled your reservation. Reason: {$request['decision_Reason']}\nAll verified net payments are eligible for a full refund.",default=>'Your reservation is cancelled.'};
                    $message.="\n$amounts\n".($progress['due']>0?'Refund is awaiting payout.':'No outstanding refund.');
                } else {
                    $stmt=$pdo->prepare("SELECT p.amount,pm.payment_Method_Name,rr.is_Demo FROM refund_record rr JOIN payment p USING(payment_ID) JOIN payment_status ps USING(payment_Status_ID) JOIN payment_type pt USING(payment_Type_ID) JOIN payment_method pm USING(payment_Method_ID) WHERE rr.cancellation_ID=? AND rr.payment_ID=? AND p.booking_ID=? AND p.deleted_At IS NULL AND ps.counts_As_Paid=1 AND pt.balance_Effect=-1");
                    $stmt->execute([$requestID,$refundPaymentID,$bookingID]); $payment=$stmt->fetch();
                    if (!$payment) return false;
                    $subject=$progress['due']===0?'Refund completed':'Partial refund recorded';
                    $message=($payment['is_Demo']?'Simulated refund recorded: ':'Refund recorded: ').$money($payment['amount']).' via '.$payment['payment_Method_Name'].".\n$amounts";
                }
            }
        } elseif (in_array($event,['extension_requested','extension_submitted','extension_declined'],true)) {
            $stmt=$pdo->prepare('SELECT * FROM stay_extension_request WHERE request_ID=? AND booking_ID=?');
            $stmt->execute([$requestID,$bookingID]); $extension=$stmt->fetch();
            if (!$extension) return false;
            $expected=$booking['booking_Status_Name'];
            if ($event==='extension_requested') {
                if ($expected!=='Confirmed' || $extension['decision']!=='Pending') return false;
                $subject=paymentAmountCents($extension['topup_Amount'])>0?'Additional downpayment required for stay extension':'Stay extension awaiting confirmation';
                $message="Proposed checkout: {$extension['new_Checkout']} (PHT)\nRevised booking total: ".$money($extension['new_Total'])."\nRevised required downpayment: ".$money($extension['new_Deposit'])."\nAdditional downpayment: ".$money($extension['topup_Amount'])."\nPayment submission deadline: {$extension['expires_At']} (PHT). ".(paymentAmountCents($extension['topup_Amount'])>0?'Open your reservation receipt to submit classroom receipt evidence or simulate payment at reception before this deadline.':'No additional downpayment is due. Contact reception to confirm before this deadline.').' The original reservation remains confirmed until the extension is approved.';
            } elseif ($event==='extension_submitted') {
                if ($expected!=='Confirmed' || $extension['decision']!=='Pending' || $extension['payment_ID']===null) return false;
                $stmt=$pdo->prepare("SELECT p.amount FROM payment p JOIN payment_status ps USING(payment_Status_ID) JOIN payment_type pt USING(payment_Type_ID) JOIN payment_evidence pe USING(payment_ID)
                    WHERE p.payment_ID=? AND p.booking_ID=? AND p.deleted_At IS NULL AND ps.payment_Status_Name='Pending' AND ps.counts_As_Paid=0 AND pt.payment_Type_Name='Downpayment' AND pt.balance_Effect=1 AND pe.is_Demo=1");
                $stmt->execute([$extension['payment_ID'],$bookingID]); $amount=$stmt->fetchColumn();
                if ($amount===false || $amount!==$extension['topup_Amount']) return false;
                $subject='Extension payment evidence received';
                $message="Proposed checkout: {$extension['new_Checkout']} (PHT)\nSubmitted additional downpayment: ".$money($amount).". Your classroom evidence awaits Admin verification. The original stay dates remain in effect until approval.";
            } else {
                if ($extension['decision']!=='Declined') return false;
                $subject='Stay extension request closed'; $message='The proposed additional nights have been released. Please review your current reservation dates and balance.';
            }
        } else {
            if (in_array($event,['rescheduled','extended'],true)) {
                $stmt=$pdo->prepare('SELECT log_ID FROM booking_log WHERE booking_ID=? AND action_Type=? LIMIT 1');
                $stmt->execute([$bookingID,$event==='rescheduled'?'Rescheduled':'Stay Extended']);
                if (!$stmt->fetchColumn()) return false;
            }
            if ($event==='extended' && !in_array($booking['booking_Status_Name'],['Confirmed','Checked In'],true)) return false;
            [$subject,$expected,$message]=match($event) {
            'created'=>['Reservation request received','Pending Payment','Required downpayment: '.$money($booking['required_Downpayment'])."\nPayment submission deadline: {$booking['hold_Expires_At']} (PHT)\nFull refund deadline: {$booking['refund_Deadline']} (PHT).\nSubmit classroom payment evidence or simulate cash payment at reception before the hold expires."],
            'submitted'=>['Payment evidence received','Pending Approval','Your submitted classroom payment evidence is awaiting Admin verification. Required downpayment: '.$money($booking['required_Downpayment']).'.'],
            'confirmed'=>['Reservation confirmed','Confirmed','Your downpayment has been verified. Outstanding balance: '.$money(paymentDecimal($balance)).'. Simulate settlement of any remaining balance at reception before check-in.'],
            'payment_rejected'=>['Payment correction required','Pending Payment',"Reason: $reason\nSubmit corrected evidence before {$booking['hold_Expires_At']} (PHT). Use classroom evidence only."],
            'declined'=>['Reservation declined','Declined',"Reason: $reason\nContact reception for assistance."],
            'balance_settled'=>['Remaining balance recorded','Confirmed','Your remaining balance has been recorded. Outstanding balance: '.$money(paymentDecimal($balance)).'.'],
            'rescheduled'=>['Reservation rescheduled','Confirmed','Your agreed new stay dates are confirmed above. Your existing room assignment, reservation reference and payments are preserved. Outstanding balance: '.$money(paymentDecimal($balance)).".\nFull refund deadline: {$booking['refund_Deadline']} (PHT).\nOne rescheduling is permitted per reservation."],
            'extended'=>['Stay extended',$booking['booking_Status_Name'],'Your extended stay is confirmed with the checkout date above. Updated booking total: '.$money($booking['booking_Amount']).".\nOutstanding balance: ".$money(paymentDecimal($balance)).".\nFull refund deadline: {$booking['refund_Deadline']} (PHT)."],
            default=>throw new InvalidArgumentException('Unsupported notification event.')
        }; }
        if ($booking['booking_Status_Name']!==$expected) return false;
        if ($accessKey!==null && in_array($event,['created','confirmed'],true) && $booking['password_Hash']===null &&
            is_string($booking['guest_Access_Hash']) && hash_equals($booking['guest_Access_Hash'],hash('sha256',$accessKey))) {
            $dates.="Private reservation access key: $accessKey\nKeep it confidential.\n";
        }
        $body=$dates."\n$message\n\nClassroom simulation: recorded amounts represent simulated credits. No actual payment is confirmed by this email.\n\nView your reservation in the Guest Dashboard or Track Reservation using your saved private access key.\nBella Vista Hotel & Events Place";
        $sent=sendHotelEmail($booking['email_Address'],$subject.' - Bella Vista Hotel',$body);
        try {
            $stmt=$pdo->prepare('INSERT INTO booking_log (booking_ID,user_ID,booking_Status_ID,action_Type,remarks) VALUES (?,NULL,?,?,?)');
            $stmt->execute([$bookingID,$booking['booking_Status_ID'],$sent?'Email Accepted':'Email Failed',$event]);
        } catch(Throwable $e) { error_log('Reservation email audit unavailable.'); }
        return $sent;
    } catch(Throwable $e) { error_log('Reservation email notification unavailable.'); return false; }
}
