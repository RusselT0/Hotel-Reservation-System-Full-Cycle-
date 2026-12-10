<?php
require_once __DIR__.'/payment_balance.php';
require_once __DIR__.'/payment_methods.php';

function cancellationPolicyDays(PDO $pdo): int {
    $value=$pdo->query("SELECT setting_Value FROM hotel_setting WHERE setting_Key='late_cancellation_nonrefundable_days'")->fetchColumn();
    $days=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>365]]);
    if ($days===false) throw new RuntimeException('Cancellation policy is not configured.');
    return $days;
}

function cancellationDeadline(string $checkin, int $days): string {
    $timezone=new DateTimeZone('Asia/Manila');
    $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$checkin,$timezone);
    if (!$date || $date->format('Y-m-d H:i:s')!==$checkin || $days<1 || $days>365) throw new RuntimeException('Invalid cancellation deadline configuration.');
    return $date->sub(new DateInterval('PT'.($days*24).'H'))->format('Y-m-d H:i:s');
}

// Amounts are integer centavos. The original receipts remain in the ledger.
function cancellationRefundQuote(string $deadline, string $requestedAt, string $origin, int $requiredDeposit, int $verifiedDeposit, int $verifiedReceipts, int $verifiedRefunds): array {
    if (!in_array($origin,['Guest','Hotel','No show'],true) || min($requiredDeposit,$verifiedDeposit,$verifiedReceipts,$verifiedRefunds)<0 || $verifiedDeposit>$verifiedReceipts || $verifiedRefunds>$verifiedReceipts) throw new RuntimeException('Invalid cancellation payment totals.');
    $timezone=new DateTimeZone('Asia/Manila');
    foreach ([$deadline,$requestedAt] as $value) {
        $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,$timezone);
        if (!$date || $date->format('Y-m-d H:i:s')!==$value) throw new RuntimeException('Invalid cancellation timestamp.');
    }
    $fullRefund=$origin==='Hotel' || ($origin==='Guest' && $requestedAt<=$deadline);
    $retained=$fullRefund?0:min($requiredDeposit,$verifiedDeposit);
    $net=$verifiedReceipts-$verifiedRefunds;
    return ['refund_cents'=>max(0,$net-$retained),'retained_cents'=>min($net,$retained),'full_refund'=>$fullRefund];
}

function cancellationPaymentTotals(PDO $pdo,int $bookingID): array {
    $stmt=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN pt.balance_Effect=1 AND pt.payment_Type_Name='Downpayment' THEN p.amount ELSE 0 END),0) AS deposit, COALESCE(SUM(CASE WHEN pt.balance_Effect=1 THEN p.amount ELSE 0 END),0) AS receipts, COALESCE(SUM(CASE WHEN pt.balance_Effect=-1 THEN p.amount ELSE 0 END),0) AS refunds FROM payment p JOIN payment_status ps USING(payment_Status_ID) JOIN payment_type pt USING(payment_Type_ID) WHERE p.booking_ID=? AND p.deleted_At IS NULL AND ps.counts_As_Paid=1");
    $stmt->execute([$bookingID]);
    return array_map('paymentAmountCents',$stmt->fetch());
}

function cancellationHasReviewableEvidence(array $payment): bool {
    return !empty($payment['evidence_ID']) && (int)$payment['is_Demo']===1 &&
        !empty($payment['has_receipt']) && isOnlineReservationPayment($payment['payment_Method_Name']) &&
        preg_match('/\A[A-Z0-9]{6,120}\z/', (string)$payment['normalized_Reference'])===1 &&
        $payment['normalized_Reference']===strtoupper(str_replace([' ', '-'], '', trim((string)$payment['reference_No'])));
}

function cancellationRefundProgress(PDO $pdo,int $requestID): array {
    $stmt=$pdo->prepare('SELECT cr.approved_Refund,COALESCE(SUM(CASE WHEN p.deleted_At IS NULL AND ps.counts_As_Paid=1 AND pt.balance_Effect=-1 THEN p.amount ELSE 0 END),0) AS paid FROM cancellation_request cr LEFT JOIN refund_record rr USING(cancellation_ID) LEFT JOIN payment p ON p.payment_ID=rr.payment_ID AND p.booking_ID=cr.booking_ID LEFT JOIN payment_status ps USING(payment_Status_ID) LEFT JOIN payment_type pt USING(payment_Type_ID) WHERE cr.cancellation_ID=? GROUP BY cr.cancellation_ID,cr.approved_Refund');
    $stmt->execute([$requestID]); $row=$stmt->fetch();
    $approved=paymentAmountCents($row['approved_Refund']??'0'); $paid=paymentAmountCents($row['paid']??'0');
    return ['approved'=>$approved,'paid'=>$paid,'due'=>max(0,$approved-$paid)];
}

// Informational estimate only: pending evidence never counts as money received.
function pendingDownpaymentRefundEstimate(PDO $pdo,int $bookingID,string $deadline,string $requestedAt,int $requiredDeposit): array {
    $stmt=$pdo->prepare("SELECT p.amount,p.reference_No,pm.payment_Method_Name,pe.payment_ID AS evidence_ID,pe.is_Demo,pe.normalized_Reference,(OCTET_LENGTH(pe.receipt_Data)>0 AND pe.receipt_Mime IN ('image/jpeg','image/png')) AS has_receipt,
        COALESCE((SELECT se.topup_Amount FROM stay_extension_request se WHERE se.booking_ID=p.booking_ID AND se.payment_ID=p.payment_ID AND se.decision='Pending'),b.required_Downpayment) AS expected_amount
        FROM payment p JOIN booking b USING(booking_ID) JOIN payment_status ps USING(payment_Status_ID) JOIN payment_type pt USING(payment_Type_ID) JOIN payment_method pm USING(payment_Method_ID) LEFT JOIN payment_evidence pe USING(payment_ID)
        WHERE p.booking_ID=? AND p.deleted_At IS NULL AND ps.payment_Status_Name='Pending' AND ps.counts_As_Paid=0 AND pt.payment_Type_Name='Downpayment' AND pt.balance_Effect=1");
    $stmt->execute([$bookingID]); $rows=$stmt->fetchAll();
    $pending=0;
    if (count($rows)===1 && cancellationHasReviewableEvidence($rows[0])) {
        $amount=paymentAmountCents($rows[0]['amount']);
        if ($amount>0 && $amount===paymentAmountCents($rows[0]['expected_amount'])) $pending=$amount;
    }
    $totals=cancellationPaymentTotals($pdo,$bookingID);
    $quote=cancellationRefundQuote($deadline,$requestedAt,'Guest',$requiredDeposit,$totals['deposit']+$pending,$totals['receipts']+$pending,$totals['refunds']);
    return ['pending'=>$pending,'potential'=>$quote['refund_cents']];
}

function refundProgressLabel(array $progress): string {
    return $progress['approved']===0?'No refund required':($progress['due']===0?'Refund completed':($progress['paid']>0?'Partially refunded':'Refund awaiting payout'));
}

function guestRefundTransactions(PDO $pdo,int $bookingID,int $requestID): array {
    $stmt=$pdo->prepare('SELECT p.amount,p.payment_Date,p.reference_No,pm.payment_Method_Name,rr.is_Demo FROM refund_record rr JOIN payment p USING(payment_ID) JOIN payment_status ps USING(payment_Status_ID) JOIN payment_type pt USING(payment_Type_ID) JOIN payment_method pm USING(payment_Method_ID) WHERE rr.cancellation_ID=? AND p.booking_ID=? AND p.deleted_At IS NULL AND ps.counts_As_Paid=1 AND pt.balance_Effect=-1 ORDER BY p.payment_Date,p.payment_ID');
    $stmt->execute([$requestID,$bookingID]); return $stmt->fetchAll();
}
