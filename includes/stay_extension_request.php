<?php

// The same quote is displayed on the Admin details and authorized guest receipt.
function latestStayExtensionRequest(PDO $pdo,int $bookingID): ?array {
    $stmt=$pdo->prepare("SELECT er.*, (er.decision='Pending' AND (er.expires_At>NOW() OR er.payment_ID IS NOT NULL) AND bs.booking_Status_Name='Confirmed' AND b.checkin_Date=er.old_Checkin AND b.checkout_Date=er.old_Checkout) AS active_hold FROM stay_extension_request er JOIN booking b USING(booking_ID) JOIN booking_status bs USING(booking_Status_ID) WHERE er.booking_ID=? ORDER BY er.request_ID DESC LIMIT 1");
    $stmt->execute([$bookingID]); return $stmt->fetch()?:null;
}
