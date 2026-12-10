<?php

// Fingerprint the displayed reservation state without exposing its contents to the polling client.
function guestReservationRevision(PDO $pdo, ?int $guestID, ?int $bookingID=null): string {
    if ($guestID===null && $bookingID===null) throw new LogicException('Reservation revision requires a scope.');
    $sql="SELECT b.booking_ID,b.booking_Status_ID,b.checkin_Date,b.checkout_Date,b.booking_Amount,b.required_Downpayment,b.refund_Deadline,b.hold_Expires_At,
        (b.hold_Expires_At>NOW()) AS hold_active,(b.checkout_Date>NOW()) AS stay_open,(b.refund_Deadline>=NOW()) AS full_refund,
        (SELECT MAX(bl.log_ID) FROM booking_log bl WHERE bl.booking_ID=b.booking_ID AND bl.action_Type NOT IN ('Email Accepted','Email Failed')) AS log_revision,
        (SELECT CONCAT_WS('|',er.request_ID,er.decision,er.payment_ID,(er.expires_At>NOW() OR er.payment_ID IS NOT NULL)) FROM stay_extension_request er WHERE er.booking_ID=b.booking_ID ORDER BY er.request_ID DESC LIMIT 1) AS extension_revision,
        (SELECT CONCAT_WS('|',cr.cancellation_ID,cr.decision,cr.approved_Refund,cr.retained_Amount) FROM cancellation_request cr WHERE cr.booking_ID=b.booking_ID ORDER BY cr.cancellation_ID DESC LIMIT 1) AS cancellation_revision,
        (SELECT COALESCE(SUM(CASE WHEN ps.counts_As_Paid=1 THEN p.amount*pt.balance_Effect ELSE 0 END),0) FROM payment p JOIN payment_status ps USING(payment_Status_ID) JOIN payment_type pt USING(payment_Type_ID) WHERE p.booking_ID=b.booking_ID AND p.deleted_At IS NULL) AS net_paid,
        (SELECT COUNT(*) FROM payment p JOIN payment_status ps USING(payment_Status_ID) WHERE p.booking_ID=b.booking_ID AND p.deleted_At IS NULL AND ps.payment_Status_Name='Pending') AS pending_payments
        FROM booking b WHERE b.deleted_At IS NULL";
    $args=[];
    if ($guestID!==null) { $sql.=' AND b.user_ID=?'; $args[]=$guestID; }
    if ($bookingID!==null) { $sql.=' AND b.booking_ID=?'; $args[]=$bookingID; }
    $stmt=$pdo->prepare($sql.' ORDER BY b.booking_ID'); $stmt->execute($args);
    return hash('sha256',json_encode($stmt->fetchAll(),JSON_THROW_ON_ERROR));
}
