<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_housekeeping_history.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
header('Cache-Control: no-store');
$adminSection='housekeeping_history';
$history=null; $rooms=[]; $feedback=''; $roomID=null; $decision='';
try {
    $rooms=housekeepingHistoryRooms($pdo);
    $raw=$_GET['room']??''; $decision=$_GET['decision']??'';
    if (!is_string($raw) || !is_string($decision)) throw new RuntimeException('Select valid history filters.');
    if ($raw!=='') { $roomID=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]); if (!$roomID || !in_array($roomID,array_map('intval',array_column($rooms,'room_ID')),true)) throw new RuntimeException('Select a valid room.'); }
    $page=filter_input(INPUT_GET,'page',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
    $history=housekeepingHistory($pdo,$roomID,$decision,$page);
} catch(Throwable $e) { error_log('Housekeeping history: '.$e->getMessage()); $feedback=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to load housekeeping history.'; }
function historyPageUrl(int $page, ?int $roomID, string $decision): string { return 'housekeeping_history.php?'.http_build_query(['page'=>$page,'room'=>$roomID??'','decision'=>$decision]); }
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Housekeeping History | Bella Vista Hotel</title>
<link rel="stylesheet" href="../assets/css/global_style.css?v=11"><link rel="stylesheet" href="../assets/css/admin_dashboard.css?v=12"><link rel="stylesheet" href="../assets/css/admin_reservations.css?v=13"><link rel="stylesheet" href="../assets/css/admin_housekeeping.css?v=7">
<script src="../assets/js/admin_reservations.js?v=2" defer></script><?php include __DIR__."/../includes/theme_head.php"; ?>
</head>
<body class="admin-page"><a class="admin-skip" href="#admin-main">Skip to main content</a><?php require __DIR__.'/../includes/admin_sidebar.php'; ?>
<div class="admin-workspace"><header class="admin-topbar"><div><p class="admin-breadcrumb">Management / Housekeeping / History</p><p class="admin-topbar-title">Administration</p></div><?php require __DIR__.'/../includes/admin_account_menu.php'; ?></header>
<main class="admin-main" id="admin-main"><section class="admin-welcome"><div><p class="admin-eyebrow">Cleaning records</p><h1>Housekeeping History</h1><p>Review completed inspections and previous recleaning attempts. Each inspection is a separate historical record, not a separate cleaning task.</p></div><span class="admin-workspace-badge">Cleaning history</span></section>
<section class="reservation-panel admin-section"><div class="admin-section-heading"><h2>Inspection records</h2><?php if ($history!==null): ?><span class="admin-subtle"><?= $history['total'] ?> record(s)</span><?php endif; ?></div>
<form class="reservation-filter" method="GET" novalidate><label>Room<select name="room"><option value="">All rooms</option><?php foreach ($rooms as $room): ?><option value="<?= (int)$room['room_ID'] ?>" <?= $roomID===(int)$room['room_ID']?'selected':'' ?>><?= authEscape($room['room_Code']) ?></option><?php endforeach; ?></select></label>
<label>Outcome<select name="decision"><option value="">All outcomes</option><?php foreach (['Verified','Needs Recleaning','Cancelled'] as $outcome): ?><option value="<?= authEscape($outcome) ?>" <?= $decision===$outcome?'selected':'' ?>><?= authEscape($outcome) ?></option><?php endforeach; ?></select></label><button class="reservation-button">Filter</button><a class="reservation-secondary" href="housekeeping_history.php">Reset</a></form>
<?php if ($history!==null): ?><div class="reservation-table-wrap" tabindex="0" aria-label="Inspection history"><table class="reservation-table housekeeping-table"><thead><tr><th scope="col">Task / inspection</th><th scope="col">Room / booking</th><th scope="col">Assigned staff</th><th scope="col">Cleaning attempt</th><th scope="col">Inspection</th><th scope="col">Outcome</th><th scope="col">Reason / notes</th></tr></thead><tbody>
<?php foreach ($history['rows'] as $row): ?><tr><td>Task #<?= (int)$row['task_ID'] ?><small><?= $row['inspection_ID']!==null?'Inspection #'.(int)$row['inspection_ID']:'Legacy task (no inspection record)' ?></small></td><td><strong><?= authEscape($row['room_Code']) ?></strong><small><?= $row['floor_Number']===null?'Floor not assigned':'Floor '.authEscape($row['floor_Number']) ?></small><?php if($row['booking_ID']!==null): ?><a class="reservation-detail-link" href="reservations.php?detail=<?= (int)$row['booking_ID'] ?>">Booking #<?= (int)$row['booking_ID'] ?></a><?php else: ?><small>Existing dirty room</small><?php endif; ?></td><td><?= authEscape($row['staff_name']?:'Not recorded') ?><small>Assigned by <?= authEscape($row['assigner_name']?:'Not recorded') ?></small><small><?= authEscape($row['assigned_At']??'-') ?></small></td><td>Start report: <?= authEscape($row['started_At']??'Not recorded') ?><small>Completion report: <?= authEscape($row['completed_At']??'-') ?></small><small>Method: <?= authEscape($row['report_Method']??'Legacy / not recorded') ?></small><small>Recorded by: <?= authEscape($row['reporter_name']?:'Not recorded') ?></small></td><td><?= authEscape($row['inspector_name']?:'Not recorded') ?><small><?= authEscape($row['inspected_At']??'-') ?></small></td><td><span class="reservation-status"><?= authEscape($row['outcome']) ?></span><small>Current task: <?= authEscape($row['task_status']) ?></small></td><td><?= authEscape($row['reason']??'-') ?><small><?= authEscape($row['remarks']??'') ?></small></td></tr><?php endforeach; ?>
<?php if (!$history['rows']): ?><tr><td colspan="7" class="reservation-empty">No matching history records.</td></tr><?php endif; ?></tbody></table></div>
<nav class="reservation-pagination" aria-label="History pages"><span>Page <?= $history['page'] ?> of <?= $history['pages'] ?></span><?php if ($history['page']>1): ?><a href="<?= authEscape(historyPageUrl($history['page']-1,$roomID,$decision)) ?>">Previous</a><?php endif; ?><?php if($history['page']<$history['pages']): ?><a href="<?= authEscape(historyPageUrl($history['page']+1,$roomID,$decision)) ?>">Next</a><?php endif; ?></nav><?php endif; ?></section></main><footer class="admin-footer">Bella Vista Hotel &amp; Events Place &middot; Administration</footer></div>
<?php if ($feedback): ?><dialog id="reservationFeedback" class="admin-feedback-modal" aria-labelledby="feedback-title"><h2 id="feedback-title">Housekeeping history</h2><p><?= authEscape($feedback) ?></p><form method="dialog"><button type="submit">Okay</button></form></dialog><?php endif; ?></body></html>
