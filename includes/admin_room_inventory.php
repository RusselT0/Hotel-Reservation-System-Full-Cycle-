<?php
require_once __DIR__.'/room_availability.php';

function saveInventoryRoom(PDO $pdo, ?int $id, string $code, int $type, ?int $floor, string $status, string $revision): void {
    if (!$pdo->inTransaction()) throw new LogicException('Room changes require a transaction.');
    $code = trim($code);
    if ($code === '' || mb_strlen($code) > 40) throw new RuntimeException('Enter a room code of 1 to 40 characters.');
    if (!in_array($status, ['Ready', 'Under Maintenance', 'Out of Service'], true)) throw new RuntimeException('Select a valid inventory status.');
    $current = null;
    if ($id !== null) {
        $stmt = $pdo->prepare('SELECT r.*,rs.room_Status_Name FROM room r JOIN room_status rs USING(room_Status_ID) WHERE room_ID=? AND r.deleted_At IS NULL FOR UPDATE');
        $stmt->execute([$id]);
        $current = $stmt->fetch();
        if (!$current || inventoryRoomRevision($current) !== $revision) throw new RuntimeException('Room details changed. Refresh the inventory.');
        if (!in_array($current['room_Status_Name'], ['Ready','Under Maintenance','Out of Service'], true)) throw new RuntimeException('Complete the housekeeping workflow first.');
        requireIdleInventoryRoom($pdo,$id);
        if ((int)$current['room_Type_ID'] !== $type) {
            $stmt = $pdo->prepare('SELECT booking_ID FROM booking_room WHERE room_ID=? LIMIT 1');
            $stmt->execute([$id]);
            if ($stmt->fetchColumn()) throw new RuntimeException('Room type cannot change after reservation history exists.');
        }
    }
    $stmt = $pdo->prepare('SELECT room_Type_ID FROM room_type WHERE room_Type_ID=? AND deleted_At IS NULL FOR UPDATE');
    $stmt->execute([$type]);
    if (!$stmt->fetchColumn()) throw new RuntimeException('Select an existing room type.');
    if ($floor !== null) {
        $stmt = $pdo->prepare('SELECT floor_ID FROM floor WHERE floor_ID=? AND deleted_At IS NULL FOR UPDATE');
        $stmt->execute([$floor]);
        if (!$stmt->fetchColumn()) throw new RuntimeException('Select an existing floor.');
    }
    $stmt = $pdo->prepare('SELECT room_Status_ID FROM room_status WHERE room_Status_Name=? AND is_Active=1 AND ready_For_Checkin=?');
    $stmt->execute([$status, $status === 'Ready' ? 1 : 0]);
    $statusID = $stmt->fetchColumn();
    if (!$statusID) throw new RuntimeException('Room status is unavailable.');
    $stmt = $pdo->prepare('SELECT room_ID FROM room WHERE room_Code=? AND room_ID<>?');
    $stmt->execute([$code, $id ?? 0]);
    if ($stmt->fetchColumn()) throw new RuntimeException('This room code already exists.');
    if ($id === null) {
        $stmt = $pdo->prepare('INSERT INTO room (room_Code,room_Type_ID,floor_ID,room_Status_ID) VALUES (?,?,?,?)');
        $stmt->execute([$code,$type,$floor,$statusID]);
    } else {
        $stmt = $pdo->prepare('UPDATE room SET room_Code=?,room_Type_ID=?,floor_ID=?,room_Status_ID=? WHERE room_ID=?');
        $stmt->execute([$code,$type,$floor,$statusID,$id]);
    }
}

function requireIdleInventoryRoom(PDO $pdo,int $id): void {
    $stmt = $pdo->prepare("SELECT br.booking_ID FROM booking_room br JOIN booking b USING(booking_ID) JOIN booking_status bs USING(booking_Status_ID) WHERE br.room_ID=? AND br.deleted_At IS NULL AND b.deleted_At IS NULL AND (bs.booking_Status_Name IN ('Pending Approval','Confirmed','Cancellation Requested','Checked In') OR (br.checked_In_At IS NOT NULL AND br.checked_Out_At IS NULL) OR (".roomBlockingReservationSql().")) LIMIT 1 FOR UPDATE");
    $stmt->execute([$id]);
    if ($stmt->fetchColumn()) throw new RuntimeException('Resolve active reservations and payment holds before changing this room.');
    $stmt = $pdo->prepare("SELECT ht.task_ID FROM housekeeping_task ht JOIN housekeeping_status hs USING(housekeeping_Status_ID) WHERE ht.room_ID=? AND ht.deleted_At IS NULL AND hs.housekeeping_Status_Name NOT IN ('Verified','Cancelled') LIMIT 1 FOR UPDATE");
    $stmt->execute([$id]);
    if ($stmt->fetchColumn()) throw new RuntimeException('Resolve unfinished cleaning tasks first.');
}

function changeInventoryRoomAvailability(PDO $pdo,int $id,string $action,string $revision): void {
    if (!$pdo->inTransaction()) throw new LogicException('Room changes require a transaction.');
    if (!in_array($action,['deactivate','restore'],true)) throw new RuntimeException('Select a valid inventory action.');
    $stmt=$pdo->prepare('SELECT r.*,rs.room_Status_Name FROM room r JOIN room_status rs USING(room_Status_ID) WHERE room_ID=? FOR UPDATE');
    $stmt->execute([$id]);
    $room=$stmt->fetch();
    if (!$room || !hash_equals(inventoryRoomRevision($room),$revision)) throw new RuntimeException('Room details changed. Refresh the inventory.');
    if (($room['deleted_At']!==null)!==($action==='restore')) throw new RuntimeException('Room activation status changed. Refresh the inventory.');
    if (!in_array($room['room_Status_Name'],['Ready','Under Maintenance','Out of Service'],true)) throw new RuntimeException('Complete the housekeeping workflow first.');
    requireIdleInventoryRoom($pdo,$id);
    if ($action==='deactivate') {
        $pdo->prepare('UPDATE room SET deleted_At=NOW() WHERE room_ID=?')->execute([$id]);
        return;
    }
    $stmt=$pdo->prepare('SELECT room_Type_ID FROM room_type WHERE room_Type_ID=? AND deleted_At IS NULL FOR UPDATE');
    $stmt->execute([$room['room_Type_ID']]);
    if (!$stmt->fetchColumn()) throw new RuntimeException('Restore the assigned room type first.');
    if ($room['floor_ID']!==null) {
        $stmt=$pdo->prepare('SELECT floor_ID FROM floor WHERE floor_ID=? AND deleted_At IS NULL FOR UPDATE');
        $stmt->execute([$room['floor_ID']]);
        if (!$stmt->fetchColumn()) throw new RuntimeException('Restore the assigned floor first.');
    }
    $status=$pdo->query("SELECT room_Status_ID FROM room_status WHERE room_Status_Name='Out of Service' AND is_Active=1 AND ready_For_Checkin=0")->fetchColumn();
    if (!$status) throw new RuntimeException('Out of Service status is unavailable.');
    $pdo->prepare('UPDATE room SET deleted_At=NULL,room_Status_ID=? WHERE room_ID=?')->execute([$status,$id]);
}

function inventoryRoomRevision(array $room): string {
    return hash('sha256', json_encode([$room['room_Code'],(int)$room['room_Type_ID'],$room['floor_ID']===null?null:(int)$room['floor_ID'],(int)$room['room_Status_ID'],$room['deleted_At']??null]));
}
