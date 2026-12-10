<?php
require_once __DIR__.'/cancellation_policy.php';
require_once __DIR__.'/stay_extension_request.php';

// Only call with the authenticated Guest's server-side account ID.
function guestReservationHistory(PDO $pdo, int $guestID, int $page = 1): array {
    $from = ' FROM booking b JOIN booking_status bs ON bs.booking_Status_ID = b.booking_Status_ID
        WHERE b.user_ID = :guest_id AND b.deleted_At IS NULL';
    $stmt = $pdo->prepare('SELECT COUNT(*)' . $from);
    $stmt->execute(['guest_id' => $guestID]);
    $total = (int)$stmt->fetchColumn();
    $pageSize = 10;
    $pages = max(1, (int)ceil($total / $pageSize));
    $page = max(1, min($page, $pages));

    $stmt = $pdo->prepare("SELECT b.booking_ID, b.reservation_Reference,
        b.checkin_Date, b.checkout_Date, b.booking_Amount, b.required_Downpayment, b.created_At, b.refund_Deadline,
        (SELECT MAX(bl.action_Date) FROM booking_log bl WHERE bl.booking_ID=b.booking_ID AND bl.action_Type='Rescheduled') AS rescheduled_At,
        (SELECT MAX(bl.action_Date) FROM booking_log bl WHERE bl.booking_ID=b.booking_ID AND bl.action_Type='Stay Extended') AS extended_At,
        EXISTS (SELECT 1 FROM stay_extension_request er WHERE er.booking_ID=b.booking_ID AND er.decision='Pending' AND (er.expires_At>NOW() OR er.payment_ID IS NOT NULL) AND er.old_Checkin=b.checkin_Date AND er.old_Checkout=b.checkout_Date AND bs.booking_Status_Name='Confirmed') AS extension_payment_due,
        EXISTS (SELECT 1 FROM stay_extension_request er WHERE er.booking_ID=b.booking_ID AND er.decision='Pending' AND er.payment_ID IS NOT NULL) AS extension_payment_submitted,
        (bs.booking_Status_Name='Pending Payment' AND bs.is_Active=1 AND b.hold_Expires_At>NOW()) AS can_resume,
        1 AS demo_booking,
        CASE WHEN bs.requires_Hold_Expiry_Check = 1 AND b.hold_Expires_At IS NOT NULL
            AND b.hold_Expires_At <= NOW() THEN 'Expired' ELSE bs.booking_Status_Name END AS booking_status,
        (SELECT GROUP_CONCAT(CONCAT(rt.room_Type, ' (', r.room_Code, IF(f.floor_Number IS NULL, '', CONCAT(', Floor ',f.floor_Number)), ', ', br.num_Guest, ' guest(s))')
            ORDER BY r.room_Code SEPARATOR ', ') FROM booking_room br
            JOIN room r ON r.room_ID = br.room_ID JOIN room_type rt ON rt.room_Type_ID = r.room_Type_ID
            LEFT JOIN floor f ON f.floor_ID=r.floor_ID AND f.deleted_At IS NULL
            WHERE br.booking_ID = b.booking_ID AND br.deleted_At IS NULL) AS rooms,
        (SELECT GROUP_CONCAT(CONCAT(a.addon_Name, ' × ', ba.quantity) ORDER BY a.addon_Name SEPARATOR ', ')
            FROM booking_addon ba JOIN addon a ON a.addon_ID = ba.addon_ID
            WHERE ba.booking_ID = b.booking_ID AND ba.deleted_At IS NULL) AS addons,
        (SELECT COALESCE(SUM(p.amount * pt.balance_Effect), 0) FROM payment p
            JOIN payment_status ps ON ps.payment_Status_ID = p.payment_Status_ID
            JOIN payment_type pt ON pt.payment_Type_ID = p.payment_Type_ID
            WHERE p.booking_ID = b.booking_ID AND p.deleted_At IS NULL AND ps.counts_As_Paid = 1) AS verified_paid"
        . $from . ' ORDER BY b.created_At DESC, b.booking_ID DESC LIMIT :limit OFFSET :offset');
    $stmt->bindValue(':guest_id', $guestID, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $pageSize, PDO::PARAM_INT);
    $stmt->bindValue(':offset', ($page - 1) * $pageSize, PDO::PARAM_INT);
    $stmt->execute();
    $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
    // Fetch room photos for only the reservations displayed on this page.
    $displayRooms = [];
    if ($rows) {
        $ids = array_column($rows, 'booking_ID');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $photoStmt = $pdo->prepare("SELECT DISTINCT br.booking_ID, rt.room_Type, rt.image_Path
            FROM booking_room br JOIN room r ON r.room_ID=br.room_ID
            JOIN room_type rt ON rt.room_Type_ID=r.room_Type_ID
            WHERE br.deleted_At IS NULL AND br.booking_ID IN ($placeholders)
            ORDER BY br.booking_ID, rt.room_Type");
        $photoStmt->execute($ids);
        foreach ($photoStmt->fetchAll(PDO::FETCH_ASSOC) as $room) {
            $displayRooms[$room['booking_ID']][] = $room;
        }
    }
    $requestStmt=$pdo->prepare('SELECT cancellation_ID,decision,retained_Amount FROM cancellation_request WHERE booking_ID=? ORDER BY cancellation_ID DESC LIMIT 1');
    foreach($rows as &$row) {
        $row['display_rooms'] = $displayRooms[$row['booking_ID']] ?? [];
        $row['extension_request']=$row['extension_payment_due']?latestStayExtensionRequest($pdo,(int)$row['booking_ID']):null;
        $requestStmt->execute([(int)$row['booking_ID']]); $request=$requestStmt->fetch();
        $row['refund_progress']=$request && $request['decision']==='Approved'?cancellationRefundProgress($pdo,(int)$request['cancellation_ID']):null;
    }
    unset($row);
    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
}
