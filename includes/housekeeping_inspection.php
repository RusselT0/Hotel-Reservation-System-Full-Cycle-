<?php

function inspectCleaningTask(PDO $pdo,int $taskID,int $adminID,string $decision,string $reason,int $revision): void {
    if (!$pdo->inTransaction()) throw new LogicException('Inspection requires a transaction.');
    if (!in_array($decision,['approve','reclean'],true)) throw new RuntimeException('Invalid inspection decision.');
    $approve=$decision==='approve';
    if (!$approve && ($reason==='' || strlen($reason)>500)) throw new RuntimeException('Enter a recleaning reason of up to 500 bytes.');
    $stmt=$pdo->prepare('SELECT room_ID FROM housekeeping_task WHERE task_ID=? AND deleted_At IS NULL'); $stmt->execute([$taskID]); $roomID=$stmt->fetchColumn();
    if (!$roomID) throw new RuntimeException('Task not found.');
    $stmt=$pdo->prepare("SELECT r.room_ID FROM room r JOIN room_status rs USING(room_Status_ID) WHERE r.room_ID=? AND r.deleted_At IS NULL AND rs.is_Active=1 AND rs.room_Status_Name='Pending Inspection' AND rs.ready_For_Checkin=0 FOR UPDATE");
    $stmt->execute([$roomID]); if (!$stmt->fetchColumn()) throw new RuntimeException('Room is no longer pending inspection.');
    $stmt=$pdo->prepare("SELECT ht.assigned_To,ht.started_At,ht.completed_At FROM housekeeping_task ht JOIN housekeeping_status hs USING(housekeeping_Status_ID) WHERE ht.task_ID=? AND ht.room_ID=? AND ht.deleted_At IS NULL AND hs.is_Active=1 AND hs.housekeeping_Status_Name='Pending Verification' AND ht.assigned_To IS NOT NULL AND ht.assigned_By IS NOT NULL AND ht.assigned_At IS NOT NULL AND ht.completed_At IS NOT NULL AND ht.completed_At>=ht.assigned_At AND ht.completed_At<=NOW() AND (ht.started_At IS NULL OR (ht.started_At>=ht.assigned_At AND ht.started_At<=ht.completed_At)) AND ht.verified_By IS NULL AND ht.verified_At IS NULL FOR UPDATE");
    $stmt->execute([$taskID,$roomID]); $task=$stmt->fetch(); if (!$task) throw new RuntimeException('Task is no longer awaiting verification or its timestamps are invalid.');
    $stmt=$pdo->prepare('SELECT inspection_ID FROM housekeeping_inspection WHERE task_ID=? ORDER BY inspection_ID DESC LIMIT 1 FOR UPDATE'); $stmt->execute([$taskID]);
    if ((int)$stmt->fetchColumn()!==$revision) throw new RuntimeException('Inspection changed. Refresh the queue.');
    $stmt=$pdo->prepare("SELECT b.booking_ID FROM booking_room br JOIN booking b USING(booking_ID) JOIN booking_status bs USING(booking_Status_ID) WHERE br.room_ID=? AND br.deleted_At IS NULL AND b.deleted_At IS NULL AND (bs.booking_Status_Name='Checked In' OR (br.checked_In_At IS NOT NULL AND br.checked_Out_At IS NULL)) LIMIT 1 FOR UPDATE");
    $stmt->execute([$roomID]); if ($stmt->fetchColumn()) throw new RuntimeException('Room is occupied. Review its status.');
    $stmt=$pdo->prepare("SELECT ht.task_ID FROM housekeeping_task ht JOIN housekeeping_status hs USING(housekeeping_Status_ID) WHERE ht.room_ID=? AND ht.task_ID<>? AND ht.deleted_At IS NULL AND hs.housekeeping_Status_Name NOT IN ('Verified','Cancelled') LIMIT 1 FOR UPDATE");
    $stmt->execute([$roomID,$taskID]); if ($stmt->fetchColumn()) throw new RuntimeException('Another open cleaning task exists. Review the queue.');
    $target=$approve?'Verified':'Needs Recleaning';
    $stmt=$pdo->prepare('SELECT housekeeping_Status_ID FROM housekeeping_status WHERE housekeeping_Status_Name=? AND is_Active=1'); $stmt->execute([$target]); $taskStatus=$stmt->fetchColumn();
    $stmt=$pdo->prepare('SELECT room_Status_ID FROM room_status WHERE room_Status_Name=? AND is_Active=1 AND ready_For_Checkin=?'); $stmt->execute([$approve?'Ready':'Needs Cleaning',$approve?1:0]); $roomStatus=$stmt->fetchColumn();
    if (!$taskStatus || !$roomStatus) throw new RuntimeException('Inspection statuses are unavailable.');
    $stmt=$pdo->prepare('INSERT INTO housekeeping_inspection (task_ID,inspected_By,staff_ID,started_At,completed_At,decision,reason) VALUES (?,?,?,?,?,?,?)'); $stmt->execute([$taskID,$adminID,$task['assigned_To'],$task['started_At'],$task['completed_At'],$target,$approve?null:$reason]);
    if ($approve) { $stmt=$pdo->prepare('UPDATE housekeeping_task SET housekeeping_Status_ID=?,verified_By=?,verified_At=NOW() WHERE task_ID=?'); $stmt->execute([$taskStatus,$adminID,$taskID]); }
    else { $stmt=$pdo->prepare('UPDATE housekeeping_task SET housekeeping_Status_ID=?,started_At=NULL,completed_At=NULL WHERE task_ID=?'); $stmt->execute([$taskStatus,$taskID]); }
    if ($stmt->rowCount()!==1) throw new RuntimeException('Task changed.');
    $stmt=$pdo->prepare('UPDATE room SET room_Status_ID=? WHERE room_ID=?'); $stmt->execute([$roomStatus,$roomID]); if($stmt->rowCount()!==1) throw new RuntimeException('Room changed.');
}
