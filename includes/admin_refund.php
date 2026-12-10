<?php
require_once __DIR__.'/auth_session.php';
require_once __DIR__.'/payment_balance.php';
require_once __DIR__.'/payment_evidence.php';
require_once __DIR__.'/payment_methods.php';
require_once __DIR__.'/cancellation_policy.php';

function adminRecordRefund(PDO $pdo,int $bookingID,int $requestID,int $adminID,int $methodID,string $amount,string $shownDue,string $reference,bool $demoConfirmed,?array $receipt,bool $guestAgreed,string $alternativeReason): int {
    if (!$pdo->inTransaction()) throw new LogicException('Refund requires a transaction.');
    if (!preg_match('/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/',$amount) || !preg_match('/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/',$shownDue)) throw new RuntimeException('Enter a valid peso amount.');
    $cents=paymentAmountCents($amount);
    if ($cents<=0) throw new RuntimeException('Enter a positive refund amount.');
    $stmt=$pdo->prepare("SELECT b.booking_Status_ID FROM booking b JOIN booking_status bs USING(booking_Status_ID) WHERE b.booking_ID=? AND b.deleted_At IS NULL AND bs.booking_Status_Name='Cancelled' FOR UPDATE"); $stmt->execute([$bookingID]); $bookingStatus=$stmt->fetchColumn();
    if (!$bookingStatus) throw new RuntimeException('Refunds require a cancelled reservation.');
    $stmt=$pdo->prepare("SELECT approved_Refund,retained_Amount FROM cancellation_request WHERE cancellation_ID=? AND booking_ID=? AND decision='Approved' FOR UPDATE"); $stmt->execute([$requestID,$bookingID]); $request=$stmt->fetch();
    if (!$request || $request['approved_Refund']===null || $request['retained_Amount']===null) throw new RuntimeException('Approved cancellation not found.');
    $stmt=$pdo->prepare('SELECT p.amount,p.payment_Method_ID,ps.counts_As_Paid,ps.payment_Status_Name,pt.balance_Effect FROM payment p JOIN payment_status ps USING(payment_Status_ID) JOIN payment_type pt USING(payment_Type_ID) WHERE p.booking_ID=? AND p.deleted_At IS NULL ORDER BY p.payment_ID FOR UPDATE'); $stmt->execute([$bookingID]);
    $net=0; $methodNet=0;
    foreach ($stmt->fetchAll() as $payment) {
        if ($payment['payment_Status_Name']==='Pending') throw new RuntimeException('Resolve pending payments before recording a refund.');
        if ((int)$payment['counts_As_Paid']!==1) continue;
        $value=paymentAmountCents($payment['amount'])*(int)$payment['balance_Effect']; $net+=$value;
        if ((int)$payment['payment_Method_ID']===$methodID) $methodNet+=$value;
    }
    $progress=cancellationRefundProgress($pdo,$requestID);
    if ($progress['due']!==paymentAmountCents($shownDue)) throw new RuntimeException('Refund balance changed. Review again.');
    if ($cents>$progress['due'] || $cents>$net-paymentAmountCents($request['retained_Amount'])) throw new RuntimeException('Refund exceeds the approved outstanding amount or refundable verified funds.');
    if (!$guestAgreed) throw new RuntimeException('Confirm the guest has agreed to the refund method.');
    $alternative=$cents>max(0,$methodNet);
    $alternativeReason=trim($alternativeReason);
    if (strlen($alternativeReason)>300 || ($alternative && $alternativeReason==='')) throw new RuntimeException('Enter a reason (up to 300 bytes) when refunding beyond the original method amount.');
    if (!$demoConfirmed) throw new RuntimeException('Confirm classroom simulation before recording a refund.');
    $actor=authCurrentUser($pdo,true);
    if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$adminID) throw new RuntimeException('Admin session is no longer valid.');
    $stmt=$pdo->prepare('SELECT payment_Method_Name FROM payment_method WHERE payment_Method_ID=? AND is_Active=1'); $stmt->execute([$methodID]); $method=$stmt->fetchColumn();
    if (!is_string($method) || ($method!=='Cash'&&!isOnlineReservationPayment($method))) throw new RuntimeException('Select a valid refund method.');
    $storedReference=null;
    if ($method!=='Cash') {
        $storedReference=normalizedPaymentReference($reference);
        lockDigitalPaymentReferences($pdo); requireUnusedPaymentReference($pdo,$storedReference);
    } elseif (trim($reference)!=='') throw new RuntimeException('Cash refunds do not require a transaction reference.');
    $status=$pdo->query("SELECT payment_Status_ID FROM payment_status WHERE payment_Status_Name='Verified' AND is_Active=1 AND counts_As_Paid=1")->fetchColumn();
    $type=$pdo->query("SELECT payment_Type_ID FROM payment_type WHERE payment_Type_Name='Refund' AND is_Active=1 AND balance_Effect=-1")->fetchColumn();
    if (!$status || !$type) throw new RuntimeException('Refund payment type is unavailable.');
    $stmt=$pdo->prepare('INSERT INTO payment (booking_ID,payment_Method_ID,processed_By,payment_Status_ID,payment_Type_ID,amount,reference_No,payment_Date) VALUES (?,?,?,?,?,?,?,NOW())'); $stmt->execute([$bookingID,$methodID,$adminID,$status,$type,paymentDecimal($cents),$storedReference]); $paymentID=(int)$pdo->lastInsertId();
    $stmt=$pdo->prepare('INSERT INTO refund_record (payment_ID,cancellation_ID,is_Demo,receipt_Mime,receipt_Data) VALUES (?,?,?,?,?)'); $stmt->execute([$paymentID,$requestID,1,$receipt['mime']??null,$receipt['bytes']??null]);
    $remarks='Classroom simulated refund; no actual payout. Payment #'.$paymentID.'. Guest agreed to '.$method.'.';
    if ($alternative) $remarks.=' Alternative method: '.$alternativeReason;
    $stmt=$pdo->prepare('INSERT INTO booking_log (booking_ID,user_ID,booking_Status_ID,action_Type,remarks) VALUES (?,?,?,?,?)'); $stmt->execute([$bookingID,$adminID,$bookingStatus,'Refund Recorded',$remarks]);
    return $paymentID;
}
