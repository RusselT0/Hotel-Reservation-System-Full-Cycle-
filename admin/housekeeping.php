<?php
require_once __DIR__ . '/../includes/auth_session.php';
require_once __DIR__ . '/../includes/reason_fields.php';
require_once __DIR__ . '/../includes/database.php';
$user = authRequireRoles($pdo, ['Admin'], '../pages/login.php', '../pages/auth_account.php');
header('Cache-Control: no-store');
$adminSection = 'housekeeping';
require_once __DIR__ . '/../includes/admin_housekeeping.php';
$feedback = $_SESSION['housekeeping_feedback'] ?? '';
unset($_SESSION['housekeeping_feedback']);
$draft=$_SESSION['housekeeping_draft']??[];
unset($_SESSION['housekeeping_draft']);
$tasks = null;
$staff = [];
$statusFilter=is_string($_GET['status']??null) && in_array($_GET['status'],['Pending','Pending Verification'],true)?$_GET['status']:'';
try {
    $staff = eligibleHousekeepingStaff($pdo);
    $tasks = $pdo->query("SELECT ht.task_ID, ht.booking_ID, ht.created_At, ht.remarks, r.room_Code, rs.room_Status_Name, hs.housekeeping_Status_Name,
        f.floor_Number, ht.assigned_To, ht.assigned_At, CONCAT_WS(' ',staff.first_Name,staff.last_Name) AS staff_name,
        CONCAT_WS(' ',assigner.first_Name,assigner.last_Name) AS assigned_by_name,
        ht.started_At, ht.completed_At,
        (hs.is_Active=1 AND rs.is_Active=1 AND rs.ready_For_Checkin=0 AND ht.assigned_To IS NOT NULL AND ht.assigned_By IS NOT NULL AND ht.assigned_At IS NOT NULL AND ht.completed_At IS NULL AND ht.verified_At IS NULL AND ht.verified_By IS NULL AND ((hs.housekeeping_Status_Name IN ('Assigned','Needs Recleaning') AND rs.room_Status_Name='Needs Cleaning' AND ht.started_At IS NULL) OR (hs.housekeeping_Status_Name='In Progress' AND rs.room_Status_Name='Cleaning' AND ht.started_At IS NOT NULL))) AS reportable,
        COALESCE((SELECT MAX(i.inspection_ID) FROM housekeeping_inspection i WHERE i.task_ID=ht.task_ID),0) AS inspection_revision,
        (SELECT i.reason FROM housekeeping_inspection i WHERE i.task_ID=ht.task_ID ORDER BY i.inspection_ID DESC LIMIT 1) AS inspection_reason,
        (hs.is_Active=1 AND hs.housekeeping_Status_Name='Pending Verification' AND rs.is_Active=1 AND rs.room_Status_Name='Pending Inspection' AND ht.completed_At IS NOT NULL AND ht.verified_At IS NULL) AS inspectable,
        (hs.is_Active=1 AND hs.housekeeping_Status_Name='Pending' AND ht.assigned_To IS NULL AND ht.assigned_By IS NULL AND ht.assigned_At IS NULL
        AND ht.started_At IS NULL AND ht.completed_At IS NULL AND ht.verified_At IS NULL AND ht.verified_By IS NULL
        AND rs.is_Active=1 AND rs.room_Status_Name='Needs Cleaning' AND rs.ready_For_Checkin=0) AS assignable
        FROM housekeeping_task ht JOIN room r ON r.room_ID=ht.room_ID
        JOIN room_status rs ON rs.room_Status_ID=r.room_Status_ID
        JOIN housekeeping_status hs ON hs.housekeeping_Status_ID=ht.housekeeping_Status_ID
        LEFT JOIN floor f ON f.floor_ID=r.floor_ID AND f.deleted_At IS NULL
        LEFT JOIN users staff ON staff.user_ID=ht.assigned_To
        LEFT JOIN users assigner ON assigner.user_ID=ht.assigned_By
        WHERE ht.deleted_At IS NULL AND r.deleted_At IS NULL AND hs.housekeeping_Status_Name NOT IN ('Verified','Cancelled')
        ORDER BY COALESCE(ht.created_At,ht.assigned_At),ht.task_ID")->fetchAll(PDO::FETCH_ASSOC);
    if ($statusFilter!=='') $tasks=array_values(array_filter($tasks,fn($task)=>$task['housekeeping_Status_Name']===$statusFilter));
} catch (Throwable $e) {
    error_log('Housekeeping queue: '.$e->getMessage());
    $feedback = 'Unable to load cleaning tasks. Please refresh to try again.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Housekeeping | Bella Vista Hotel</title>
    <link rel="stylesheet" href="../assets/css/global_style.css?v=11">
    <link rel="stylesheet" href="../assets/css/admin_dashboard.css?v=12">
    <link rel="stylesheet" href="../assets/css/admin_reservations.css?v=13">
    <link rel="stylesheet" href="../assets/css/admin_housekeeping.css?v=8">
    <link rel="stylesheet" href="../assets/css/reason_fields.css?v=1">
    <script src="../assets/js/reason_fields.js?v=2" defer></script>
    <script src="../assets/js/admin_reservations.js?v=2" defer></script>
    <script src="../assets/js/admin_dialogs.js?v=1" defer></script>
<?php include __DIR__."/../includes/theme_head.php"; ?>
</head>
<body class="admin-page">
    <a class="admin-skip" href="#admin-main">Skip to main content</a>
    <?php require __DIR__ . '/../includes/admin_sidebar.php'; ?>
    <div class="admin-workspace">
        <header class="admin-topbar">
            <div><p class="admin-breadcrumb">Management / Housekeeping / Cleaning queue</p><p class="admin-topbar-title">Administration</p></div>
            <?php require __DIR__.'/../includes/admin_account_menu.php'; ?>
        </header>
        <main class="admin-main" id="admin-main">
            <section class="admin-welcome">
                <div><p class="admin-eyebrow">Room readiness</p><h1>Housekeeping</h1><p>Cleaning tasks are created automatically on checkout. Rooms with unfinished cleaning are excluded from availability until inspection is approved.</p></div>
                <span class="admin-workspace-badge">Cleaning queue</span>
            </section>
            <section class="reservation-panel admin-section" aria-labelledby="queue-heading">
                <?php if ($statusFilter!==''): ?><p class="admin-subtle">Showing <?= authEscape($statusFilter) ?> tasks. <a class="reservation-secondary" href="housekeeping.php">Show all</a></p><?php endif; ?>
                <div class="admin-section-heading"><h2 id="queue-heading">Open cleaning tasks</h2><span class="admin-subtle"><?= $tasks === null ? 'Records unavailable' : count($tasks).' open task(s)' ?></span><a class="reservation-secondary" href="housekeeping.php">Refresh</a></div>
                <?php if ($tasks !== null): ?>
                <div class="reservation-table-wrap" tabindex="0" aria-label="Cleaning tasks, scroll horizontally if needed">
                    <table class="reservation-table housekeeping-table">
                        <thead><tr><th scope="col">Task</th><th scope="col">Room / status</th><th scope="col">Booking</th><th scope="col">Created</th><th scope="col">Task status</th><th scope="col">Remarks</th><th scope="col">Assigned staff / action</th></tr></thead>
                        <tbody>
                        <?php foreach ($tasks as $task): ?>
                            <tr>
                                <td>#<?= (int)$task['task_ID'] ?></td>
                                <td><strong><?= authEscape($task['room_Code']) ?></strong><small><?= $task['floor_Number'] !== null ? 'Floor '.authEscape($task['floor_Number']) : 'Floor not assigned' ?></small><small><?= authEscape($task['room_Status_Name']) ?></small></td>
                                <td><?php if ($task['booking_ID'] !== null): ?><a class="reservation-detail-link" href="reservations.php?detail=<?= (int)$task['booking_ID'] ?>">#<?= (int)$task['booking_ID'] ?></a><?php else: ?>Existing dirty room<?php endif; ?></td>
                                <td><?= authEscape($task['created_At'] ?? '-') ?></td>
                                <td><span class="reservation-status" data-status="<?= authEscape($task['housekeeping_Status_Name']) ?>"><?= authEscape($task['housekeeping_Status_Name']) ?></span></td>
                                <td><?= authEscape($task['remarks'] ?? '-') ?><?php if ($task['inspection_reason']): ?><small>Recleaning: <?= authEscape($task['inspection_reason']) ?></small><?php endif; ?><?php if ($task['completed_At']): ?><small>Completed <?= authEscape($task['completed_At']) ?></small><?php endif; ?></td>
                                <td>
                                    <?php if ($task['assigned_To'] !== null): ?>
                                        <strong><?= authEscape($task['staff_name']) ?></strong><small>Assigned <?= authEscape($task['assigned_At'] ?? '-') ?></small><small>By <?= authEscape($task['assigned_by_name']) ?></small>
                                    <?php elseif ($task['assignable'] && $staff): ?>
                                        <button class="reservation-button" type="button" data-open-dialog="assign-<?= (int)$task['task_ID'] ?>">Assign task</button>
                                    <?php elseif ($task['assignable']): ?><small>No active Housekeeping accounts. Create a staff account before assigning tasks.</small>
                                    <?php else: ?><small>Assignment unavailable</small><?php endif; ?>
                                    <?php if ($task['inspectable']): ?>
                                        <button class="reservation-button housekeeping-inspect-button" type="button" data-open-dialog="inspect-<?= (int)$task['task_ID'] ?>">Inspect cleaning</button>
                                    <?php endif; ?>
                                    <?php if ($task['reportable']): ?>
                                        <button class="reservation-button housekeeping-inspect-button" type="button" data-open-dialog="report-<?= (int)$task['task_ID'] ?>">Record staff report</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$tasks): ?><tr><td colspan="7" class="reservation-empty">No open cleaning tasks.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </section>
        </main>
        <footer class="admin-footer">Bella Vista Hotel &amp; Events Place &middot; Administration</footer>
    </div>
    <?php foreach($tasks??[] as $task): $id=(int)$task['task_ID']; ?>
        <?php if($task['assignable'] && $staff): ?>
        <dialog id="assign-<?= $id ?>" class="reservation-dialog housekeeping-action-dialog" aria-labelledby="assign-title-<?= $id ?>">
            <div class="reservation-dialog-heading"><h2 id="assign-title-<?= $id ?>">Assign cleaning task #<?= $id ?></h2><form method="dialog"><button class="reservation-secondary">Close</button></form></div>
            <p><?= authEscape($task['room_Code']) ?> &middot; <?= $task['floor_Number']!==null?'Floor '.authEscape($task['floor_Number']):'Floor not assigned' ?></p>
            <form class="housekeeping-assignment" action="housekeeping_assignment.php" method="POST" novalidate>
                <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="task_id" value="<?= $id ?>">
                <label for="staff-<?= $id ?>">Select housekeeping staff</label>
                <select id="staff-<?= $id ?>" name="staff_id"><option value="">Choose staff</option><?php foreach($staff as $member): ?><option value="<?= (int)$member['user_ID'] ?>" <?= ($draft['dialog']??'')==='assign-'.$id && (int)($draft['staff_id']??0)===(int)$member['user_ID']?'selected':'' ?>><?= authEscape($member['first_Name'].' '.$member['last_Name'].' (#'.$member['user_ID'].')') ?></option><?php endforeach; ?></select>
                <button class="reservation-button" type="submit">Assign task</button>
            </form>
        </dialog>
        <?php endif; ?>
        <?php if($task['reportable']): ?>
        <dialog id="report-<?= $id ?>" class="reservation-dialog housekeeping-action-dialog" aria-labelledby="report-title-<?= $id ?>">
            <div class="reservation-dialog-heading"><h2 id="report-title-<?= $id ?>">Record staff report #<?= $id ?></h2><form method="dialog"><button class="reservation-secondary">Close</button></form></div>
            <p><?= authEscape($task['room_Code']) ?> &middot; <?= authEscape($task['staff_name']) ?></p>
            <p>Record a verbal report on behalf of the assigned staff member. A start report is optional; if none was received, its time remains unknown. Completion still requires a separate physical inspection.</p>
            <form class="housekeeping-assignment" action="housekeeping_report.php" method="POST" novalidate>
                <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="task_id" value="<?= $id ?>"><input type="hidden" name="staff_id" value="<?= (int)$task['assigned_To'] ?>"><input type="hidden" name="revision" value="<?= (int)$task['inspection_revision'] ?>">
                <label class="housekeeping-confirm"><input type="checkbox" name="confirmed" value="1"> I received this report from the assigned staff member.</label>
                <div class="housekeeping-decision-actions"><?php if ($task['started_At']===null): ?><button class="reservation-secondary" name="action" value="start">Record start report</button><?php endif; ?><button class="reservation-button" name="action" value="complete">Record completion report</button></div>
            </form>
        </dialog>
        <?php endif; ?>
        <?php if($task['inspectable']): ?>
        <dialog id="inspect-<?= $id ?>" class="reservation-dialog housekeeping-action-dialog" aria-labelledby="inspect-title-<?= $id ?>">
            <div class="reservation-dialog-heading"><h2 id="inspect-title-<?= $id ?>">Inspect cleaning #<?= $id ?></h2><form method="dialog"><button class="reservation-secondary">Close</button></form></div>
            <p><?= authEscape($task['room_Code']) ?> &middot; <?= authEscape($task['staff_name']) ?></p><p>Completed: <?= authEscape($task['completed_At']) ?></p>
            <form class="housekeeping-assignment" action="housekeeping_inspection.php" method="POST" novalidate>
                <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="task_id" value="<?= $id ?>"><input type="hidden" name="revision" value="<?= (int)$task['inspection_revision'] ?>">
                <label class="housekeeping-confirm"><input type="checkbox" name="confirmed" value="1"> I physically inspected this room.</label>
                <?php $inspectionDraft = ($draft['dialog']??'')==='inspect-'.$id && ($draft['revision']??-1)===(int)$task['inspection_revision'] ? $draft : []; ?>
                <label for="decision-<?= $id ?>">Inspection decision</label>
                <select id="decision-<?= $id ?>" name="decision" data-reason-context required>
                    <option value="">Select decision</option>
                    <option value="approve" <?= ($inspectionDraft['decision']??'')==='approve'?'selected':'' ?>>Verify cleaning</option>
                    <option value="reclean" <?= ($inspectionDraft['decision']??'')==='reclean'?'selected':'' ?>>Request recleaning</option>
                </select>
                <div data-reason-choice="reclean"><?php renderReasonField('reclean','reason','Reason for recleaning',true,'-'.$id,$inspectionDraft['reason']??''); ?></div>
                <button class="reservation-button" type="submit">Submit inspection</button>
            </form>
        </dialog>
        <?php endif; ?>
    <?php endforeach; ?>
    <?php if ($feedback): ?>
        <dialog id="reservationFeedback" class="admin-feedback-modal" aria-labelledby="reservationFeedbackTitle" data-reopen-dialog="<?= authEscape($draft['dialog']??'') ?>"><h2 id="reservationFeedbackTitle">Housekeeping information</h2><p><?= authEscape($feedback) ?></p><form method="dialog"><button type="submit">Okay</button></form></dialog>
    <?php endif; ?>
</body>
</html>
