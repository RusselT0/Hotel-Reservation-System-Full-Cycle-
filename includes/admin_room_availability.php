<?php
require_once __DIR__.'/room_availability.php';

// Read-only inventory snapshot using the same physical and date rules as public booking.
function adminRoomAvailability(PDO $pdo,string $checkin,string $checkout): array {
    $settings=$pdo->query("SELECT setting_Key,setting_Value FROM hotel_setting WHERE setting_Key IN ('checkin_time','checkout_time')")->fetchAll(PDO::FETCH_KEY_PAIR);
    if (empty($settings['checkin_time']) || empty($settings['checkout_time'])) throw new RuntimeException('Hotel schedule is not configured.');
    $today=$pdo->query('SELECT CURDATE()')->fetchColumn();
    $bookable=$checkin>$today?roomBookableInAdvanceSql():roomReadySql();
    $stmt=$pdo->prepare("SELECT r.room_ID,r.room_Code,rt.room_Type,f.floor_Number,rs.room_Status_Name,
        (".roomReadySql().") AS physically_ready, (".$bookable.") AS bookable,
        EXISTS (SELECT 1 FROM booking_room br JOIN booking b USING(booking_ID) JOIN booking_status bs USING(booking_Status_ID)
            WHERE br.room_ID=r.room_ID AND ".roomBlockingReservationSql()." AND b.checkin_Date < ? AND ".roomBlockingCheckoutSql()." > ?) AS date_conflict,
        (SELECT hs.housekeeping_Status_Name FROM housekeeping_task ht JOIN housekeeping_status hs USING(housekeeping_Status_ID)
            WHERE ht.room_ID=r.room_ID AND ht.deleted_At IS NULL AND hs.housekeeping_Status_Name NOT IN ('Verified','Cancelled') ORDER BY ht.task_ID DESC LIMIT 1) AS cleaning_status
        FROM room r JOIN room_type rt USING(room_Type_ID) JOIN room_status rs USING(room_Status_ID)
        LEFT JOIN floor f ON f.floor_ID=r.floor_ID AND f.deleted_At IS NULL
        WHERE r.deleted_At IS NULL AND rt.deleted_At IS NULL ORDER BY r.room_Code");
    $stmt->execute([$checkout.' '.$settings['checkout_time'],$checkin.' '.$settings['checkin_time']]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
