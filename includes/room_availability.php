<?php

// Shared physical readiness policy, using room r and room_status rs aliases.
// A future date alone cannot make an occupied or unverified room ready.
function roomReadySql(bool $lock = false, ?int $ownStayID = null): string {
    $locking = $lock ? ' FOR UPDATE' : '';
    $ownStay = $ownStayID === null ? '' : ' AND occupied_b.booking_ID<>'.(int)$ownStayID;
    return "rs.is_Active=1 AND rs.ready_For_Checkin=1
        AND NOT EXISTS (SELECT 1 FROM housekeeping_task ht
            JOIN housekeeping_status hs ON hs.housekeeping_Status_ID=ht.housekeeping_Status_ID
            WHERE ht.room_ID=r.room_ID AND ht.deleted_At IS NULL
            AND hs.housekeeping_Status_Name NOT IN ('Verified','Cancelled')$locking)
        AND NOT EXISTS (SELECT 1 FROM booking_room occupied_br
            JOIN booking occupied_b ON occupied_b.booking_ID=occupied_br.booking_ID
            JOIN booking_status occupied_bs ON occupied_bs.booking_Status_ID=occupied_b.booking_Status_ID
            WHERE occupied_br.room_ID=r.room_ID AND occupied_br.deleted_At IS NULL AND occupied_b.deleted_At IS NULL
            AND (occupied_bs.booking_Status_Name='Checked In' OR (occupied_br.checked_In_At IS NOT NULL AND occupied_br.checked_Out_At IS NULL))$ownStay$locking)";
}

// Call under the room lock for mutations. The shared read predicate is also
// used for live searches; locking the room serializes lifecycle/task changes.
function roomReadyForBooking(PDO $pdo, int $roomID, bool $lock = false, ?int $ownStayID = null): bool {
    $stmt = $pdo->prepare('SELECT r.room_ID FROM room r JOIN room_status rs ON rs.room_Status_ID=r.room_Status_ID
        JOIN room_type rt ON rt.room_Type_ID=r.room_Type_ID
        WHERE r.room_ID=? AND r.deleted_At IS NULL AND rt.deleted_At IS NULL AND '.roomReadySql($lock,$ownStayID).($lock ? ' FOR UPDATE' : ''));
    $stmt->execute([$roomID]);
    return $stmt->fetchColumn() !== false;
}

// Advance reservations may follow an occupied stay, but unfinished cleaning
// must be verified before offering the room again.
function roomBookableInAdvanceSql(bool $lock = false): string {
    $locking = $lock ? ' FOR UPDATE' : '';
    return "rs.is_Active=1 AND rs.ready_For_Checkin=1
        AND NOT EXISTS (SELECT 1 FROM housekeeping_task ht
            JOIN housekeeping_status hs USING(housekeeping_Status_ID)
            WHERE ht.room_ID=r.room_ID AND ht.deleted_At IS NULL
            AND hs.housekeeping_Status_Name NOT IN ('Verified','Cancelled')$locking)";
}

function roomBookableInAdvance(PDO $pdo, int $roomID, bool $lock = false): bool {
    $stmt = $pdo->prepare('SELECT r.room_ID FROM room r JOIN room_status rs ON rs.room_Status_ID=r.room_Status_ID
        JOIN room_type rt ON rt.room_Type_ID=r.room_Type_ID
        WHERE r.room_ID=? AND r.deleted_At IS NULL AND rt.deleted_At IS NULL AND '.roomBookableInAdvanceSql($lock).($lock ? ' FOR UPDATE' : ''));
    $stmt->execute([$roomID]);
    return $stmt->fetchColumn() !== false;
}

// Date conflict predicate for aliases b, br, bs; preserve temporary holds.
function roomBlockingReservationSql(): string {
    return "br.deleted_At IS NULL AND b.deleted_At IS NULL AND bs.blocks_Availability=1
        AND (bs.requires_Hold_Expiry_Check=0 OR b.hold_Expires_At IS NULL OR b.hold_Expires_At>NOW())";
}

// A pending extension temporarily reserves the additional dates, without changing the confirmed booking.
function roomBlockingCheckoutSql(bool $lock=false): string {
    return "COALESCE((SELECT er.new_Checkout FROM stay_extension_request er
        WHERE er.booking_ID=b.booking_ID AND er.decision='Pending' AND (er.expires_At>NOW() OR er.payment_ID IS NOT NULL)
        AND er.old_Checkin=b.checkin_Date AND er.old_Checkout=b.checkout_Date
        AND (bs.booking_Status_Name='Confirmed' OR (bs.booking_Status_Name='Cancellation Requested' AND er.payment_ID IS NOT NULL)) LIMIT 1".($lock?' FOR UPDATE':'')."),b.checkout_Date)";
}
