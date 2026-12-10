<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/payment_methods.php';
require_once __DIR__.'/../includes/payment_evidence.php';
require_once __DIR__.'/../includes/payment_balance.php';
require_once __DIR__.'/../includes/reservation_access.php';

if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); exit; }
$session=$_SESSION['booking_success']??null;
if (!is_array($session)) { header('Location: ../pages/track_reservation.php',true,303); exit; }
try {
    $id=filter_input(INPUT_POST,'booking_id',FILTER_VALIDATE_INT);
    $requestID=filter_input(INPUT_POST,'extension_request_id',FILTER_VALIDATE_INT);
    $methodID=filter_input(INPUT_POST,'payment_method_id',FILTER_VALIDATE_INT);
    if (!validAuthToken() || $id!==(int)$session['booking_id'] || !$requestID || !$methodID || authPost('demo_acknowledged')!=='1') throw new RuntimeException('Review the extension payment and confirm classroom simulation.');
    $reference=normalizedPaymentReference(authPost('reference_no'));
    $receipt=validatePaymentReceipt($_FILES['receipt']??[]);

    $pdo->beginTransaction();
    $stmt=$pdo->prepare('SELECT r.room_ID FROM booking_room br JOIN room r USING(room_ID) WHERE br.booking_ID=? AND br.deleted_At IS NULL ORDER BY r.room_ID FOR UPDATE');
    $stmt->execute([$id]); if (!$stmt->fetchAll(PDO::FETCH_COLUMN)) throw new RuntimeException('Assigned rooms are unavailable.');
    $stmt=$pdo->prepare('SELECT b.*,bs.booking_Status_Name,bs.is_Active,bs.blocks_Availability FROM booking b JOIN booking_status bs USING(booking_Status_ID) WHERE b.booking_ID=? AND b.deleted_At IS NULL FOR UPDATE');
    $stmt->execute([$id]); $booking=$stmt->fetch();
    $user=authCurrentUser($pdo,true);
    if (!$booking) throw new RuntimeException('Reservation unavailable.');
    if ($user) {
        if ($user['role']!=='Guest' || $user['user_id']!==(int)$booking['user_ID']) throw new RuntimeException('Reservation access expired.');
    } else {
        if (!recoveredReservationAccessValid($pdo,$id,$session,true)) throw new RuntimeException('Reservation access expired.');
    }
    $stmt=$pdo->prepare("SELECT * FROM stay_extension_request WHERE request_ID=? AND booking_ID=? AND decision='Pending' FOR UPDATE");
    $stmt->execute([$requestID,$id]); $request=$stmt->fetch();
    if ($booking['booking_Status_Name']!=='Confirmed' || !(int)$booking['is_Active'] || !(int)$booking['blocks_Availability'] || !$request || $request['payment_ID']!==null || $request['old_Checkin']!==$booking['checkin_Date'] || $request['old_Checkout']!==$booking['checkout_Date'] || $request['old_Total']!==$booking['booking_Amount'] || $request['old_Deposit']!==$booking['required_Downpayment'] || paymentAmountCents($request['topup_Amount'])<=0) throw new RuntimeException('This extension is no longer awaiting an additional payment.');
    $stmt=$pdo->prepare("SELECT p.payment_ID FROM payment p JOIN payment_status ps USING(payment_Status_ID) WHERE p.booking_ID=? AND p.deleted_At IS NULL AND ps.payment_Status_Name='Pending' LIMIT 1 FOR UPDATE");
    $stmt->execute([$id]); if ($stmt->fetchColumn()) throw new RuntimeException('An earlier payment is still awaiting review.');
    $stmt=$pdo->prepare('SELECT payment_Method_Name FROM payment_method WHERE payment_Method_ID=? AND is_Active=1'); $stmt->execute([$methodID]);
    $method=$stmt->fetchColumn(); if (!is_string($method) || !isOnlineReservationPayment($method)) throw new RuntimeException('Select a valid digital payment method.');
    lockDigitalPaymentReferences($pdo);
    requireUnusedPaymentReference($pdo,$reference);
    if ($pdo->query('SELECT NOW()')->fetchColumn()>=$request['expires_At']) throw new RuntimeException('The extension hold expired. Contact reception to review any submitted classroom evidence.');
    $status=$pdo->query("SELECT payment_Status_ID FROM payment_status WHERE payment_Status_Name='Pending' AND is_Active=1 AND counts_As_Paid=0")->fetchColumn();
    $type=$pdo->query("SELECT payment_Type_ID FROM payment_type WHERE payment_Type_Name='Downpayment' AND is_Active=1 AND balance_Effect=1")->fetchColumn();
    if (!$status || !$type) throw new RuntimeException('Extension payment is unavailable.');
    $stmt=$pdo->prepare('INSERT INTO payment (booking_ID,payment_Method_ID,payment_Status_ID,payment_Type_ID,amount,reference_No) VALUES (?,?,?,?,?,?)');
    $stmt->execute([$id,$methodID,$status,$type,$request['topup_Amount'],$reference]); $paymentID=(int)$pdo->lastInsertId();
    $stmt=$pdo->prepare('INSERT INTO payment_evidence (payment_ID,normalized_Reference,is_Demo,receipt_Mime,receipt_Data) VALUES (?,?,1,?,?)');
    $stmt->bindValue(1,$paymentID,PDO::PARAM_INT); $stmt->bindValue(2,$reference); $stmt->bindValue(3,$receipt['mime']); $stmt->bindValue(4,$receipt['bytes'],PDO::PARAM_LOB); $stmt->execute();
    $stmt=$pdo->prepare("UPDATE stay_extension_request SET payment_ID=? WHERE request_ID=? AND decision='Pending' AND payment_ID IS NULL AND expires_At>NOW()");
    $stmt->execute([$paymentID,$requestID]);
    if ($stmt->rowCount()!==1) throw new RuntimeException('The extension hold expired or changed. Review the reservation again.');
    $stmt=$pdo->prepare("INSERT INTO booking_log (booking_ID,user_ID,booking_Status_ID,action_Type,remarks) VALUES (?,?,?,'Extension Payment Submitted',?)");
    $stmt->execute([$id,$booking['user_ID'],$booking['booking_Status_ID'],'Additional classroom downpayment evidence submitted for extension #'.$requestID.'.']);
    $pdo->commit();
    $_SESSION['payment_message']='Additional downpayment receipt submitted. Your extension is awaiting Admin verification.';
    require_once __DIR__.'/../includes/reservation_mailer.php';
    if (!notifyReservation($pdo,$id,'extension_submitted','',$requestID)) $_SESSION['payment_message'].=' Email notification unavailable; your submitted details are saved.';
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Extension payment submission: '.$e->getMessage());
    $_SESSION['payment_error']=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to submit the extension payment. Please try again.';
}
header('Location: ../pages/booking_created.php',true,303); exit;
