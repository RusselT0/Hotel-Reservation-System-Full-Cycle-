<?php
require_once __DIR__ . '/payment_balance.php';
require_once __DIR__ . '/payment_evidence.php';
require_once __DIR__ . '/payment_methods.php';

// Call only after locking the booking, validating its ledger, and confirming receipt.
function adminRecordVerifiedPayment(PDO $pdo, int $bookingID, int $adminID, int $methodID, int $cents, string $reference, string $paymentType='Remaining Balance'): int {
    if (!$pdo->inTransaction() || $cents<=0) throw new LogicException('A positive verified payment requires a transaction.');
    $stmt=$pdo->prepare('SELECT payment_Method_Name FROM payment_method WHERE payment_Method_ID=? AND is_Active=1');
    $stmt->execute([$methodID]); $method=$stmt->fetchColumn();
    if (!is_string($method) || ($method!=='Cash' && !isOnlineReservationPayment($method))) throw new RuntimeException('Select a valid payment method.');
    $storedReference=null;
    if ($method!=='Cash') {
        $storedReference=normalizedPaymentReference($reference);
        lockDigitalPaymentReferences($pdo);
        requireUnusedPaymentReference($pdo,$storedReference);
    } elseif (trim($reference)!=='') throw new RuntimeException('Cash does not require an external transaction reference.');
    $status=$pdo->query("SELECT payment_Status_ID FROM payment_status WHERE payment_Status_Name='Verified' AND is_Active=1 AND counts_As_Paid=1")->fetchColumn();
    $stmt=$pdo->prepare('SELECT payment_Type_ID FROM payment_type WHERE payment_Type_Name=? AND is_Active=1 AND balance_Effect=1');
    $stmt->execute([$paymentType]); $type=$stmt->fetchColumn();
    if (!$status || !$type) throw new RuntimeException('Remaining balance payment is not configured.');
    $stmt=$pdo->prepare('INSERT INTO payment (booking_ID,payment_Method_ID,processed_By,payment_Status_ID,payment_Type_ID,amount,reference_No,payment_Date) VALUES (?,?,?,?,?,?,?,NOW())');
    $stmt->execute([$bookingID,$methodID,$adminID,$status,$type,paymentDecimal($cents),$storedReference]);
    return (int)$pdo->lastInsertId();
}

function adminSettleRemainingBalance(PDO $pdo, int $bookingID, int $adminID, int $methodID, string $displayedBalance, string $reference, bool $demoConfirmed): string {
    $pdo->beginTransaction();
    try {
        $stmt=$pdo->prepare("SELECT b.booking_Amount,b.required_Downpayment,b.booking_Status_ID,bs.booking_Status_Name,bs.is_Active,(b.checkout_Date>NOW()) AS stay_valid FROM booking b JOIN booking_status bs ON bs.booking_Status_ID=b.booking_Status_ID WHERE b.booking_ID=? AND b.deleted_At IS NULL FOR UPDATE");
        $stmt->execute([$bookingID]);
        $booking=$stmt->fetch(PDO::FETCH_ASSOC);
        if (!$booking || $booking['booking_Status_Name']!=='Confirmed' || !(int)$booking['is_Active'] || !(int)$booking['stay_valid']) throw new RuntimeException('Only a confirmed reservation with a valid stay can be settled at reception.');
        $stmt=$pdo->prepare('SELECT p.amount,p.deleted_At,ps.counts_As_Paid,ps.payment_Status_Name,pt.balance_Effect,pt.payment_Type_Name FROM payment p JOIN payment_status ps ON ps.payment_Status_ID=p.payment_Status_ID JOIN payment_type pt ON pt.payment_Type_ID=p.payment_Type_ID WHERE p.booking_ID=? ORDER BY p.payment_ID FOR UPDATE');
        $stmt->execute([$bookingID]);
        $net=0; $depositNet=0;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $payment) {
            if ($payment['deleted_At']!==null) continue;
            if ($payment['payment_Status_Name']==='Pending') throw new RuntimeException('Resolve pending payments before settlement.');
            if ((int)$payment['counts_As_Paid']!==1) continue;
            $value=paymentAmountCents($payment['amount'])*(int)$payment['balance_Effect'];
            $net+=$value;
            if ($payment['payment_Type_Name']==='Downpayment' || (int)$payment['balance_Effect']===-1) $depositNet+=$value;
        }
        if ($depositNet<paymentAmountCents($booking['required_Downpayment'])) throw new RuntimeException('The required downpayment is not verified. Resolve it before settlement.');
        $due=paymentAmountCents($booking['booking_Amount'])-$net;
        if ($due<=0) throw new RuntimeException('No outstanding balance remains.');
        if ($due!==paymentAmountCents($displayedBalance)) throw new RuntimeException('The balance changed. Review the refreshed amount before confirming.');
        if (!$demoConfirmed) throw new RuntimeException('Confirm classroom simulation before recording settlement.');
        $actor=authCurrentUser($pdo,true);
        if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$adminID) throw new RuntimeException('Your administrator session is no longer valid.');
        adminRecordVerifiedPayment($pdo,$bookingID,$adminID,$methodID,$due,$reference);
        $stmt=$pdo->prepare('INSERT INTO booking_log (booking_ID,user_ID,booking_Status_ID,action_Type,remarks) VALUES (?,?,?,?,?)');
        $stmt->execute([$bookingID,$adminID,$booking['booking_Status_ID'],'Balance Settled','Classroom simulated remaining balance recorded; no actual revenue.']);
        $pdo->commit();
        return 'Simulated remaining balance settled. Reservation remains Confirmed.';
    } catch(Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
