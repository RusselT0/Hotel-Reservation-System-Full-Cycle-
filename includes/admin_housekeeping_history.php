<?php

// One record per actual inspection, plus closed legacy tasks without inspections.
function housekeepingHistory(PDO $pdo, ?int $roomID, string $decision, int $page=1, ?int $staffID=null): array {
    if (!in_array($decision,['','Verified','Needs Recleaning','Cancelled'],true)) throw new RuntimeException('Invalid inspection outcome.');
    $from=" FROM housekeeping_task ht JOIN room r ON r.room_ID=ht.room_ID
        JOIN housekeeping_status hs ON hs.housekeeping_Status_ID=ht.housekeeping_Status_ID
        LEFT JOIN floor f ON f.floor_ID=r.floor_ID AND f.deleted_At IS NULL
        LEFT JOIN housekeeping_inspection i ON i.task_ID=ht.task_ID
        LEFT JOIN users staff ON staff.user_ID=COALESCE(i.staff_ID,ht.assigned_To)
        LEFT JOIN users inspector ON inspector.user_ID=COALESCE(i.inspected_By,ht.verified_By)
        LEFT JOIN users assigner ON assigner.user_ID=ht.assigned_By
        LEFT JOIN housekeeping_progress_report pr ON pr.report_ID=(SELECT MAX(p.report_ID) FROM housekeeping_progress_report p WHERE p.task_ID=ht.task_ID AND p.action='Completed' AND p.inspection_revision=COALESCE((SELECT MAX(prev.inspection_ID) FROM housekeeping_inspection prev WHERE prev.task_ID=ht.task_ID AND (i.inspection_ID IS NULL OR prev.inspection_ID<i.inspection_ID)),0))
        LEFT JOIN users reporter ON reporter.user_ID=pr.recorded_By
        WHERE ht.deleted_At IS NULL AND (i.inspection_ID IS NOT NULL OR hs.housekeeping_Status_Name IN ('Verified','Cancelled'))";
    $params=[];
    if ($staffID!==null) {
        $from.=' AND COALESCE(i.staff_ID,ht.assigned_To)=:staff';
        $params['staff']=$staffID;
    }
    if ($roomID!==null) { $from.=' AND ht.room_ID=:room'; $params['room']=$roomID; }
    if ($decision!=='') {
        // Compare each source in its native collation (the inspection enum and legacy status differ).
        $from.=' AND ((i.inspection_ID IS NOT NULL AND i.decision=:inspection_decision) OR (i.inspection_ID IS NULL AND hs.housekeeping_Status_Name=:legacy_decision))';
        $params['inspection_decision']=$decision; $params['legacy_decision']=$decision;
    }
    $stmt=$pdo->prepare('SELECT COUNT(*)'.$from); $stmt->execute($params); $total=(int)$stmt->fetchColumn();
    $size=20; $pages=max(1,(int)ceil($total/$size)); $page=max(1,min($page,$pages));
    $stmt=$pdo->prepare("SELECT ht.task_ID,ht.booking_ID,ht.remarks,ht.assigned_At,r.room_Code,f.floor_Number,hs.housekeeping_Status_Name AS task_status,
        i.inspection_ID,COALESCE(i.decision,hs.housekeeping_Status_Name) AS outcome,i.reason,
        CASE WHEN i.inspection_ID IS NOT NULL THEN i.started_At ELSE ht.started_At END AS started_At,COALESCE(i.completed_At,ht.completed_At) AS completed_At,
        COALESCE(i.inspected_At,ht.verified_At) AS inspected_At,
        CONCAT_WS(' ',staff.first_Name,staff.last_Name) AS staff_name,CONCAT_WS(' ',inspector.first_Name,inspector.last_Name) AS inspector_name,
        CONCAT_WS(' ',assigner.first_Name,assigner.last_Name) AS assigner_name,pr.report_Method,CONCAT_WS(' ',reporter.first_Name,reporter.last_Name) AS reporter_name".$from.
        ' ORDER BY COALESCE(i.inspected_At,ht.verified_At,ht.completed_At,ht.created_At,ht.assigned_At) DESC,ht.task_ID DESC,i.inspection_ID DESC LIMIT :limit OFFSET :offset');
    foreach($params as $key=>$value) $stmt->bindValue(':'.$key,$value,is_int($value)?PDO::PARAM_INT:PDO::PARAM_STR);
    $stmt->bindValue(':limit',$size,PDO::PARAM_INT); $stmt->bindValue(':offset',($page-1)*$size,PDO::PARAM_INT); $stmt->execute();
    return ['rows'=>$stmt->fetchAll(PDO::FETCH_ASSOC),'total'=>$total,'page'=>$page,'pages'=>$pages];
}

function housekeepingHistoryRooms(PDO $pdo): array {
    return $pdo->query('SELECT DISTINCT r.room_ID,r.room_Code FROM room r JOIN housekeeping_task ht ON ht.room_ID=r.room_ID WHERE ht.deleted_At IS NULL ORDER BY r.room_Code')->fetchAll(PDO::FETCH_ASSOC);
}
