<?php

// Match the same active-account conditions used by the login guard.
function housekeepingStaffSql(): string {
    return " FROM users u JOIN user_role ur ON ur.role_ID=u.role_ID
        JOIN account_status ast ON ast.account_Status_ID=u.account_Status_ID
        WHERE u.deleted_At IS NULL AND u.password_Hash IS NOT NULL AND u.password_Hash<>''
        AND ur.role_Name='Housekeeping' AND ur.is_Active=1
        AND ast.account_Status_Name='Active' AND ast.is_Active=1";
}

function eligibleHousekeepingStaff(PDO $pdo): array {
    return $pdo->query('SELECT u.user_ID,u.first_Name,u.last_Name'.housekeepingStaffSql().' ORDER BY u.first_Name,u.last_Name,u.user_ID')->fetchAll(PDO::FETCH_ASSOC);
}

// Caller must hold a transaction and revalidate the authenticated Admin before commit.
function assignPendingHousekeepingTask(PDO $pdo, int $taskID, int $staffID, int $adminID): void {
    if (!$pdo->inTransaction()) throw new LogicException('Assignment requires a transaction.');
    $stmt = $pdo->prepare('SELECT room_ID FROM housekeeping_task WHERE task_ID=? AND deleted_At IS NULL');
    $stmt->execute([$taskID]);
    $roomID = $stmt->fetchColumn();
    if (!$roomID) throw new RuntimeException('Cleaning task was not found.');

    // Room-first locking is shared with checkout and future housekeeping actions.
    $stmt = $pdo->prepare("SELECT r.room_ID FROM room r JOIN room_status rs ON rs.room_Status_ID=r.room_Status_ID
        WHERE r.room_ID=? AND r.deleted_At IS NULL AND rs.is_Active=1 AND rs.room_Status_Name='Needs Cleaning' AND rs.ready_For_Checkin=0 FOR UPDATE");
    $stmt->execute([$roomID]);
    if (!$stmt->fetchColumn()) throw new RuntimeException('The room is no longer awaiting cleaning. Refresh the queue.');

    $stmt = $pdo->prepare("SELECT ht.task_ID FROM housekeeping_task ht JOIN housekeeping_status hs ON hs.housekeeping_Status_ID=ht.housekeeping_Status_ID
        WHERE ht.task_ID=? AND ht.room_ID=? AND ht.deleted_At IS NULL AND hs.is_Active=1 AND hs.housekeeping_Status_Name='Pending'
        AND ht.assigned_To IS NULL AND ht.assigned_By IS NULL AND ht.assigned_At IS NULL
        AND ht.started_At IS NULL AND ht.completed_At IS NULL AND ht.verified_At IS NULL AND ht.verified_By IS NULL
        AND (ht.created_At IS NULL OR ht.created_At<=NOW()) FOR UPDATE");
    $stmt->execute([$taskID,$roomID]);
    if (!$stmt->fetchColumn()) throw new RuntimeException('This task is no longer pending and unassigned. Refresh the queue.');

    $stmt=$pdo->prepare("SELECT b.booking_ID FROM booking_room br JOIN booking b USING(booking_ID) JOIN booking_status bs USING(booking_Status_ID) WHERE br.room_ID=? AND br.deleted_At IS NULL AND b.deleted_At IS NULL AND (bs.booking_Status_Name='Checked In' OR (br.checked_In_At IS NOT NULL AND br.checked_Out_At IS NULL)) LIMIT 1 FOR UPDATE");
    $stmt->execute([$roomID]);
    if ($stmt->fetchColumn()) throw new RuntimeException('The room is still occupied. Record checkout before assigning cleaning.');
    $stmt = $pdo->prepare('SELECT u.user_ID'.housekeepingStaffSql().' AND u.user_ID=? FOR UPDATE');
    $stmt->execute([$staffID]);
    if (!$stmt->fetchColumn()) throw new RuntimeException('Select an active Housekeeping staff account.');
    $status = $pdo->query("SELECT housekeeping_Status_ID FROM housekeeping_status WHERE housekeeping_Status_Name='Assigned' AND is_Active=1")->fetchColumn();
    if (!$status) throw new RuntimeException('Assigned housekeeping status is unavailable.');
    $stmt = $pdo->prepare('UPDATE housekeeping_task SET assigned_To=?,assigned_By=?,assigned_At=NOW(),housekeeping_Status_ID=? WHERE task_ID=? AND deleted_At IS NULL AND assigned_To IS NULL');
    $stmt->execute([$staffID,$adminID,$status,$taskID]);
    if ($stmt->rowCount()!==1) throw new RuntimeException('Task assignment changed. Refresh the queue.');
}
