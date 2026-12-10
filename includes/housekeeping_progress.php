<?php

function staffCleaningTasks(PDO $pdo, int $staffID): array {
    $stmt=$pdo->prepare("SELECT ht.task_ID,ht.assigned_At,ht.started_At,ht.completed_At,ht.remarks,r.room_Code,f.floor_Number,rs.room_Status_Name,hs.housekeeping_Status_Name,hs.is_Active AS task_active,
        COALESCE((SELECT MAX(i.inspection_ID) FROM housekeeping_inspection i WHERE i.task_ID=ht.task_ID),0) AS inspection_revision,
        (SELECT i.reason FROM housekeeping_inspection i WHERE i.task_ID=ht.task_ID ORDER BY i.inspection_ID DESC LIMIT 1) AS inspection_reason
        FROM housekeeping_task ht JOIN room r ON r.room_ID=ht.room_ID
        JOIN room_status rs ON rs.room_Status_ID=r.room_Status_ID JOIN housekeeping_status hs ON hs.housekeeping_Status_ID=ht.housekeeping_Status_ID
        LEFT JOIN floor f ON f.floor_ID=r.floor_ID AND f.deleted_At IS NULL
        WHERE ht.assigned_To=? AND ht.deleted_At IS NULL AND r.deleted_At IS NULL AND hs.housekeeping_Status_Name NOT IN ('Verified','Cancelled') ORDER BY ht.assigned_At,ht.task_ID");
    $stmt->execute([$staffID]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Caller owns transaction and checks the live authenticated staff identity before commit.
function updateCleaningProgress(PDO $pdo,int $taskID,int $staffID,string $action,?int $assistingAdmin=null,?int $expectedRevision=null): void {
    if (!$pdo->inTransaction()) throw new LogicException('Cleaning progress requires a transaction.');
    if (!in_array($action,['start','complete'],true)) throw new RuntimeException('Invalid cleaning action.');
    $start=$action==='start';
    $assisted=$assistingAdmin!==null;
    $stmt=$pdo->prepare('SELECT room_ID FROM housekeeping_task WHERE task_ID=? AND assigned_To=? AND deleted_At IS NULL');
    $stmt->execute([$taskID,$staffID]);
    $roomID=$stmt->fetchColumn();
    if (!$roomID) throw new RuntimeException('Assigned task is unavailable.');
    $stmt=$pdo->prepare('SELECT rs.room_Status_Name FROM room r JOIN room_status rs ON rs.room_Status_ID=r.room_Status_ID WHERE r.room_ID=? AND r.deleted_At IS NULL AND rs.is_Active=1 AND rs.ready_For_Checkin=0 FOR UPDATE');
    $stmt->execute([$roomID]);
    $roomState=$stmt->fetchColumn();
    $directReport=$assisted && !$start && $roomState==='Needs Cleaning';
    if ($roomState!==($start||$directReport?'Needs Cleaning':'Cleaning')) throw new RuntimeException('Room status changed. Refresh your tasks.');
    $stmt=$pdo->prepare("SELECT ht.task_ID FROM housekeeping_task ht JOIN housekeeping_status hs ON hs.housekeeping_Status_ID=ht.housekeeping_Status_ID
        WHERE ht.task_ID=? AND ht.room_ID=? AND ht.assigned_To=? AND ht.deleted_At IS NULL AND hs.is_Active=1 AND ".($start||$directReport?"hs.housekeeping_Status_Name IN ('Assigned','Needs Recleaning')":"hs.housekeeping_Status_Name='In Progress'")."
        AND ht.assigned_At IS NOT NULL AND ht.assigned_At<=NOW() AND ht.assigned_By IS NOT NULL AND ht.completed_At IS NULL AND ht.verified_At IS NULL AND ht.verified_By IS NULL
        AND ".($start||$directReport?'ht.started_At IS NULL AND ht.assigned_At<=NOW()':'ht.started_At IS NOT NULL AND ht.started_At<=NOW()')." FOR UPDATE");
    $stmt->execute([$taskID,$roomID,$staffID]);
    if (!$stmt->fetchColumn()) throw new RuntimeException('Task status or timing is invalid. Refresh your tasks and check the system clock.');
    $stmt=$pdo->prepare('SELECT inspection_ID, (inspected_At<=NOW()) AS time_valid FROM housekeeping_inspection WHERE task_ID=? ORDER BY inspection_ID DESC LIMIT 1 FOR UPDATE');
    $stmt->execute([$taskID]); $inspection=$stmt->fetch();
    if ($inspection && !$inspection['time_valid']) throw new RuntimeException('The system clock is earlier than the last inspection.');
    $revision=(int)($inspection['inspection_ID']??0);
    if ($expectedRevision!==null && $revision!==$expectedRevision) throw new RuntimeException('Cleaning attempt changed. Refresh the queue.');
    if ($assisted) {
        $stmt=$pdo->prepare("SELECT u.user_ID FROM users u JOIN user_role ur USING(role_ID) JOIN account_status ast USING(account_Status_ID) WHERE u.user_ID=? AND u.deleted_At IS NULL AND ur.role_Name='Housekeeping' AND ur.is_Active=1 AND ast.account_Status_Name='Active' AND ast.is_Active=1 FOR UPDATE");
        $stmt->execute([$staffID]); if (!$stmt->fetchColumn()) throw new RuntimeException('Assigned housekeeping staff is unavailable.');
    }
    $stmt=$pdo->prepare("SELECT b.booking_ID FROM booking_room br JOIN booking b ON b.booking_ID=br.booking_ID JOIN booking_status bs ON bs.booking_Status_ID=b.booking_Status_ID WHERE br.room_ID=? AND br.deleted_At IS NULL AND b.deleted_At IS NULL AND (bs.booking_Status_Name='Checked In' OR (br.checked_In_At IS NOT NULL AND br.checked_Out_At IS NULL)) LIMIT 1 FOR UPDATE");
    $stmt->execute([$roomID]);
    if ($stmt->fetchColumn()) throw new RuntimeException('Room is still occupied. Contact the Admin.');
    $stmt=$pdo->prepare('SELECT housekeeping_Status_ID FROM housekeeping_status WHERE housekeeping_Status_Name=? AND is_Active=1');
    $stmt->execute([$start?'In Progress':'Pending Verification']); $taskStatus=$stmt->fetchColumn();
    $stmt=$pdo->prepare('SELECT room_Status_ID FROM room_status WHERE room_Status_Name=? AND is_Active=1 AND ready_For_Checkin=0');
    $stmt->execute([$start?'Cleaning':'Pending Inspection']); $roomStatus=$stmt->fetchColumn();
    if (!$taskStatus || !$roomStatus) throw new RuntimeException('Required cleaning status is unavailable.');
    $stmt=$pdo->prepare('UPDATE housekeeping_task SET housekeeping_Status_ID=?, '.($start?'started_At':'completed_At').'=NOW() WHERE task_ID=? AND assigned_To=?');
    $stmt->execute([$taskStatus,$taskID,$staffID]);
    if ($stmt->rowCount()!==1) throw new RuntimeException('Task changed.');
    $stmt=$pdo->prepare('UPDATE room SET room_Status_ID=? WHERE room_ID=?'); $stmt->execute([$roomStatus,$roomID]);
    if ($stmt->rowCount()!==1) throw new RuntimeException('Room changed.');
    $stmt=$pdo->prepare('INSERT INTO housekeeping_progress_report (task_ID,staff_ID,recorded_By,action,report_Method,inspection_revision) VALUES (?,?,?,?,?,?)');
    $stmt->execute([$taskID,$staffID,$assistingAdmin??$staffID,$start?'Started':'Completed',$assisted?'Admin assisted':'Staff dashboard',$revision]);
}
