<?php
require_once __DIR__.'/cancellation_policy.php';
require_once __DIR__.'/auth_session.php';
require_once __DIR__.'/reservation_access.php';

function guestCancellationEligible(array $booking): bool {
    return !empty($booking['refund_Deadline']) && (int)$booking['stay_open']===1 && (int)$booking['is_Active']===1 &&
        (in_array($booking['booking_Status_Name'],['Pending Approval','Confirmed'],true) || ($booking['booking_Status_Name']==='Pending Payment' && (int)$booking['hold_active']===1));
}

function guestCancellationQuote(PDO $pdo,array $booking,string $now): array {
    $totals=cancellationPaymentTotals($pdo,(int)$booking['booking_ID']);
    return cancellationRefundQuote($booking['refund_Deadline'],$now,'Guest',paymentAmountCents($booking['required_Downpayment']),$totals['deposit'],$totals['receipts'],$totals['refunds']);
}

function requestGuestCancellation(PDO $pdo,array $session,string $reason,int $shownRefund,int $shownRetained,bool $shownFull,string $shownCheckin,string $shownCheckout): int {
    if (!$pdo->inTransaction()) throw new LogicException('Cancellation requires a transaction.');
    $reason=trim($reason);
    if ($reason==='' || strlen($reason)>500) throw new RuntimeException('Enter a cancellation reason of up to 500 bytes.');
    $id=(int)($session['booking_id']??0);
    if ($id<1) throw new RuntimeException('Reservation access expired.');
    // Follow the booking and housekeeping room-first lock order.
    $stmt=$pdo->prepare('SELECT r.room_ID FROM booking_room br JOIN room r USING(room_ID) WHERE br.booking_ID=? AND br.deleted_At IS NULL ORDER BY r.room_ID FOR UPDATE');
    $stmt->execute([$id]);
    if (!$stmt->fetchAll(PDO::FETCH_COLUMN)) throw new RuntimeException('Reservation rooms are unavailable.');
    $stmt=$pdo->prepare('SELECT b.*,bs.booking_Status_Name,bs.is_Active,(b.checkout_Date>NOW()) AS stay_open,(b.hold_Expires_At IS NOT NULL AND b.hold_Expires_At>NOW()) AS hold_active FROM booking b JOIN booking_status bs USING(booking_Status_ID) WHERE b.booking_ID=? AND b.deleted_At IS NULL FOR UPDATE');
    $stmt->execute([$id]); $booking=$stmt->fetch();
    if (!$booking) throw new RuntimeException('Reservation unavailable.');
    $user=authCurrentUser($pdo,true);
    if ($user) {
        if ($user['role']!=='Guest' || $user['user_id']!==(int)$booking['user_ID']) throw new RuntimeException('Reservation access expired.');
    } else {
        if (!recoveredReservationAccessValid($pdo,$id,$session,true)) throw new RuntimeException('Reservation access expired.');
    }
    // Recheck the clock after acquiring locks; a hold cannot be revived after expiry.
    $now=$pdo->query('SELECT NOW()')->fetchColumn();
    $booking['stay_open']=$booking['checkout_Date']>$now;
    $booking['hold_active']=$booking['hold_Expires_At']!==null && $booking['hold_Expires_At']>$now;
    if (!guestCancellationEligible($booking)) throw new RuntimeException('This reservation is no longer eligible for a cancellation request.');
    if ($booking['checkin_Date']!==$shownCheckin || $booking['checkout_Date']!==$shownCheckout) throw new RuntimeException('Your reservation dates changed. Review the updated stay before confirming cancellation.');
    $stmt=$pdo->prepare('SELECT room_ID FROM booking_room WHERE booking_ID=? AND deleted_At IS NULL AND checked_In_At IS NOT NULL LIMIT 1 FOR UPDATE'); $stmt->execute([$id]);
    if ($stmt->fetchColumn()) throw new RuntimeException('Contact reception about early checkout.');
    $quote=guestCancellationQuote($pdo,$booking,$now);
    if ($quote['refund_cents']!==$shownRefund || $quote['retained_cents']!==$shownRetained || $quote['full_refund']!==$shownFull) throw new RuntimeException('The refund estimate changed. Review the updated cancellation details before confirming.');
    $status=$pdo->query("SELECT booking_Status_ID FROM booking_status WHERE booking_Status_Name='Cancellation Requested' AND is_Active=1 AND blocks_Availability=1")->fetchColumn();
    if (!$status) throw new RuntimeException('Cancellation requests are unavailable.');
    $stmt=$pdo->prepare("INSERT INTO cancellation_request (booking_ID,previous_Status_ID,requested_By,origin,reason,requested_At,policy_Request_At,refund_Deadline) VALUES (?,?,?,'Guest',?,?,?,?)");
    $stmt->execute([$id,$booking['booking_Status_ID'],$booking['user_ID'],$reason,$now,$now,$booking['refund_Deadline']]);
    $requestID=(int)$pdo->lastInsertId();
    $stmt=$pdo->prepare("UPDATE stay_extension_request SET decision='Declined',decided_At=NOW(),decided_By=? WHERE booking_ID=? AND decision='Pending' AND payment_ID IS NULL");
    $stmt->execute([$booking['user_ID'],$id]);
    $stmt=$pdo->prepare('UPDATE booking SET booking_Status_ID=? WHERE booking_ID=?'); $stmt->execute([$status,$id]);
    $stmt=$pdo->prepare("INSERT INTO booking_log (booking_ID,user_ID,booking_Status_ID,action_Type,remarks) VALUES (?,?,?,'Cancellation Requested',?)"); $stmt->execute([$id,$booking['user_ID'],$status,$reason]);
    return $requestID;
}
