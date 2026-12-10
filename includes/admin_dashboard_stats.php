<?php

require_once __DIR__ . '/room_availability.php';

// Read-only overview totals. Only guarded Admin pages should display these.
function adminDashboardStats(PDO $pdo): array {
    $stmt = $pdo->query("
        SELECT
            (SELECT COUNT(*)
             FROM booking b
             WHERE b.deleted_At IS NULL) AS total_reservations,

            (SELECT COUNT(*)
             FROM booking b
             JOIN booking_status bs ON bs.booking_Status_ID = b.booking_Status_ID
             WHERE b.deleted_At IS NULL
               AND bs.is_Active = 1
               AND bs.booking_Status_Name = 'Pending Approval') AS pending_approval,

            (SELECT COUNT(*)
             FROM room r
             JOIN room_type rt ON rt.room_Type_ID = r.room_Type_ID
             JOIN room_status rs ON rs.room_Status_ID = r.room_Status_ID
             WHERE r.deleted_At IS NULL
               AND rt.deleted_At IS NULL
               AND " . roomReadySql() . ") AS ready_rooms,

            (SELECT COALESCE(SUM(p.amount * pt.balance_Effect), 0)
             FROM payment p
             JOIN booking b ON b.booking_ID = p.booking_ID
             JOIN payment_status ps ON ps.payment_Status_ID = p.payment_Status_ID
             JOIN payment_type pt ON pt.payment_Type_ID = p.payment_Type_ID
             WHERE p.deleted_At IS NULL
               AND b.deleted_At IS NULL
               AND ps.counts_As_Paid = 1) AS verified_revenue
    ");

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function adminAttentionStats(PDO $pdo): array {
    $reservations=$pdo->query("SELECT bs.booking_Status_Name AS status,bs.booking_Status_ID AS id,COUNT(b.booking_ID) AS total FROM booking_status bs LEFT JOIN booking b ON b.booking_Status_ID=bs.booking_Status_ID AND b.deleted_At IS NULL WHERE bs.booking_Status_Name IN ('Pending Approval','Cancellation Requested') GROUP BY bs.booking_Status_ID,bs.booking_Status_Name")->fetchAll();
    $items=[];
    foreach ($reservations as $row) {
        $items[]=['label'=>$row['status']==='Pending Approval'?'Reservations awaiting approval':'Cancellation requests','count'=>(int)$row['total'],'href'=>'reservations.php?status='.(int)$row['id']];
    }
    $cleaning=$pdo->query("SELECT hs.housekeeping_Status_Name AS status,COUNT(ht.task_ID) AS total FROM housekeeping_status hs LEFT JOIN housekeeping_task ht ON ht.housekeeping_Status_ID=hs.housekeeping_Status_ID AND ht.deleted_At IS NULL AND EXISTS(SELECT 1 FROM room r WHERE r.room_ID=ht.room_ID AND r.deleted_At IS NULL) WHERE hs.housekeeping_Status_Name IN ('Pending','Pending Verification') GROUP BY hs.housekeeping_Status_Name")->fetchAll();
    foreach ($cleaning as $row) {
        $items[]=['label'=>$row['status']==='Pending'?'Cleaning tasks awaiting assignment':'Cleaning awaiting inspection','count'=>(int)$row['total'],'href'=>'housekeeping.php?status='.rawurlencode($row['status'])];
    }
    return $items;
}
