<?php
require_once __DIR__.'/reservation_access.php';
require_once __DIR__.'/hotel_mailer.php';

// Lock the eligible booking and owner while issuing or replacing a key.
function recoveryBooking(PDO $pdo,string $reference,string $email): ?array {
    $reference=normalizeReservationReference($reference);
    $email=trim($email);
    if ($reference===null || strlen($email)>190 || !filter_var($email,FILTER_VALIDATE_EMAIL)) return null;
    $stmt=$pdo->prepare("SELECT b.booking_ID,b.reservation_Reference,u.email_Address
        FROM booking b JOIN users u USING(user_ID) JOIN user_role r USING(role_ID)
        JOIN account_status s USING(account_Status_ID)
        WHERE b.reservation_Reference=? AND u.email_Address=? AND b.deleted_At IS NULL
        AND u.deleted_At IS NULL AND u.password_Hash IS NULL AND r.role_Name='Guest' AND r.is_Active=1
        AND s.account_Status_Name='Active' AND s.is_Active=1 AND NOW()<DATE_ADD(b.checkout_Date,INTERVAL 7 DAY)
        FOR UPDATE");
    $stmt->execute([$reference,$email]);
    return $stmt->fetch()?:null;
}

function requestReservationKeyRecovery(PDO $pdo,string $reference,string $email): void {
    $pdo->beginTransaction();
    try {
        $booking=recoveryBooking($pdo,$reference,$email);
        if (!$booking) { $pdo->rollBack(); return; }
        $id=(int)$booking['booking_ID'];
        $stmt=$pdo->prepare("SELECT COUNT(*) AS recent,COALESCE(MAX(created_At)>=DATE_SUB(NOW(),INTERVAL 60 SECOND),0) AS cooldown
            FROM reservation_key_recovery WHERE booking_ID=? AND created_At>=DATE_SUB(NOW(),INTERVAL 1 HOUR)");
        $stmt->execute([$id]);
        $limits=$stmt->fetch();
        if ((int)$limits['recent']>=5 || (int)$limits['cooldown']===1) { $pdo->rollBack(); return; }
        $code=bin2hex(random_bytes(32));
        $stmt=$pdo->prepare("INSERT INTO reservation_key_recovery (booking_ID,email_Hash,token_Hash,expires_At)
            VALUES (?,?,?,DATE_ADD(NOW(),INTERVAL 10 MINUTE))");
        $stmt->execute([$id,hash('sha256',strtolower($booking['email_Address'])),hash('sha256',$code)]);
        $tokenID=(int)$pdo->lastInsertId();
        $sent=sendHotelEmail($booking['email_Address'],'Reservation access recovery - Bella Vista Hotel',
            "Reservation reference: {$booking['reservation_Reference']}\n\nYour private recovery code:\n$code\n\nThis code expires in 10 minutes. Enter it on Track Reservation to replace your access key. If you did not request recovery, ignore this email.");
        if ($sent) {
            $pdo->prepare('UPDATE reservation_key_recovery SET revoked_At=NOW() WHERE booking_ID=? AND recovery_ID<>? AND used_At IS NULL AND revoked_At IS NULL')->execute([$id,$tokenID]);
        } else {
            $pdo->prepare('UPDATE reservation_key_recovery SET revoked_At=NOW() WHERE recovery_ID=?')->execute([$tokenID]);
        }
        $pdo->commit();
    } catch(Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function redeemReservationKeyRecovery(PDO $pdo,string $reference,string $email,string $code): ?array {
    $code=strtolower(trim($code));
    if (!preg_match('/\A[a-f0-9]{64}\z/',$code)) return null;
    $pdo->beginTransaction();
    try {
        $booking=recoveryBooking($pdo,$reference,$email);
        if (!$booking) { $pdo->rollBack(); return null; }
        $id=(int)$booking['booking_ID'];
        $stmt=$pdo->prepare('UPDATE reservation_key_recovery SET used_At=NOW() WHERE booking_ID=? AND email_Hash=? AND token_Hash=? AND used_At IS NULL AND revoked_At IS NULL AND expires_At>NOW()');
        $stmt->execute([$id,hash('sha256',strtolower($booking['email_Address'])),hash('sha256',$code)]);
        if ($stmt->rowCount()!==1) { $pdo->rollBack(); return null; }
        $key=newReservationAccessKey();
        $pdo->prepare('UPDATE booking SET guest_Access_Hash=? WHERE booking_ID=?')->execute([hash('sha256',$key),$id]);
        $pdo->prepare('UPDATE reservation_key_recovery SET revoked_At=NOW() WHERE booking_ID=? AND used_At IS NULL AND revoked_At IS NULL')->execute([$id]);
        $pdo->commit();
        return ['booking_id'=>$id,'key'=>$key];
    } catch(Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
