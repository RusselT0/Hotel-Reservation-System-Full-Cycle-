<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_room_inventory.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
header('Cache-Control: no-store');
$adminSection='room_inventory';
$feedback=$_SESSION['inventory_feedback']??'';
unset($_SESSION['inventory_feedback']);
$draft=$_SESSION['inventory_draft']??[];
unset($_SESSION['inventory_draft']);
$clearKey=is_string($_GET['clear']??null)?$_GET['clear']:'';
if ($clearKey!=='') $draft=[];
$rooms=$types=$floors=[];
$loaded=false;
try {
    $rooms=$pdo->query('SELECT r.*,rt.room_Type,f.floor_Number,rs.room_Status_Name FROM room r JOIN room_type rt USING(room_Type_ID) JOIN room_status rs USING(room_Status_ID) LEFT JOIN floor f USING(floor_ID) ORDER BY r.deleted_At IS NOT NULL,r.room_Code')->fetchAll();
    $types=$pdo->query('SELECT room_Type_ID,room_Type FROM room_type WHERE deleted_At IS NULL ORDER BY room_Type')->fetchAll();
    $floors=$pdo->query('SELECT floor_ID,floor_Number FROM floor WHERE deleted_At IS NULL ORDER BY floor_Number')->fetchAll();
    $loaded=true;
} catch(Throwable $e) { $feedback='Unable to load room inventory.'; }
$editableStatuses=['Ready','Under Maintenance','Out of Service'];
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Room Inventory | Bella Vista Hotel</title>
<link rel="stylesheet" href="../assets/css/global_style.css?v=11"><link rel="stylesheet" href="../assets/css/admin_dashboard.css?v=12"><link rel="stylesheet" href="../assets/css/admin_reservations.css?v=15"><link rel="stylesheet" href="../assets/css/admin_housekeeping.css?v=8"><link rel="stylesheet" href="../assets/css/admin_room_inventory.css?v=8">
<script src="../assets/js/admin_reservations.js?v=2" defer></script><script src="../assets/js/admin_dialogs.js?v=2" defer></script><?php include __DIR__."/../includes/theme_head.php"; ?>
</head>
<body class="admin-page"><a class="admin-skip" href="#admin-main">Skip to main content</a>
<?php require __DIR__.'/../includes/admin_sidebar.php'; ?>
<div class="admin-workspace"><header class="admin-topbar"><div><p class="admin-breadcrumb">Management / Rooms &amp; Facilities / Inventory</p><p class="admin-topbar-title">Administration</p></div><?php require __DIR__.'/../includes/admin_account_menu.php'; ?></header>
<main class="admin-main" id="admin-main"><section class="admin-welcome"><div><p class="admin-eyebrow">Inventory</p><h1>Room inventory</h1><p>Manage physical rooms and facilities, their assigned types, floors and operational status.</p></div></section>
<section class="reservation-panel admin-section"><div class="admin-section-heading"><h2>Room directory</h2><?php if($loaded): ?><span class="admin-subtle"><?= count(array_filter($rooms,fn($room)=>$room['deleted_At']===null)) ?> active / <?= count(array_filter($rooms,fn($room)=>$room['deleted_At']!==null)) ?> inactive</span><button class="reservation-button" type="button" data-open-dialog="room-new">Add room</button><?php endif; ?></div>
<?php if($loaded): ?><div class="reservation-table-wrap" tabindex="0"><table class="reservation-table"><thead><tr><th>Room code</th><th>Type</th><th>Floor</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach($rooms as $room): ?><tr><td><?= authEscape($room['room_Code']) ?></td><td><?= authEscape($room['room_Type']) ?></td><td><?= authEscape($room['floor_Number']??'Not assigned') ?></td><td><?= authEscape($room['deleted_At']!==null?'Inactive':$room['room_Status_Name']) ?></td><td><?php if($room['deleted_At']!==null): ?><button class="reservation-secondary" type="button" data-open-dialog="room-state-<?= (int)$room['room_ID'] ?>">Restore</button><?php elseif(in_array($room['room_Status_Name'],$editableStatuses,true)): ?><button class="reservation-secondary" type="button" data-open-dialog="room-<?= (int)$room['room_ID'] ?>">Edit room</button> <button class="reservation-decline" type="button" data-open-dialog="room-state-<?= (int)$room['room_ID'] ?>">Deactivate</button><?php else: ?><small>Housekeeping workflow</small><?php endif; ?></td></tr><?php endforeach; ?>
<?php if(!$rooms): ?><tr><td colspan="5" class="reservation-empty">No rooms found.</td></tr><?php endif; ?></tbody></table></div><?php endif; ?></section></main><footer class="admin-footer">Bella Vista Hotel &amp; Events Place &middot; Administration</footer></div>
<?php if($loaded): foreach(array_merge([null],$rooms) as $room): if($room && ($room['deleted_At']!==null || !in_array($room['room_Status_Name'],$editableStatuses,true))) continue; $key=$room?(string)$room['room_ID']:'new'; $retry=($draft['key']??'')===$key; ?>
<dialog id="room-<?= $key ?>" <?= !$feedback && $clearKey===$key?'data-auto-open-dialog':'' ?> class="reservation-dialog housekeeping-action-dialog" aria-labelledby="room-title-<?= $key ?>"><div class="reservation-dialog-heading"><h2 id="room-title-<?= $key ?>"><?= $room?'Edit room':'Add room' ?></h2><form method="dialog"><button class="reservation-secondary">Close</button></form></div>
<form class="housekeeping-assignment inventory-form" action="save_room.php" method="POST" novalidate>
<input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
<?php if($room): ?><input type="hidden" name="room_id" value="<?= (int)$room['room_ID'] ?>"><input type="hidden" name="revision" value="<?= authEscape($retry?$draft['revision']:inventoryRoomRevision($room)) ?>"><?php endif; ?>
<label for="code-<?= $key ?>">Room code</label><input id="code-<?= $key ?>" name="code" maxlength="40" value="<?= authEscape($retry?$draft['code']:($room['room_Code']??'')) ?>">
<label for="type-<?= $key ?>">Room type</label><select id="type-<?= $key ?>" name="type_id"><option value="">Choose type</option><?php foreach($types as $type): ?><option value="<?= (int)$type['room_Type_ID'] ?>" <?= (string)($retry?$draft['type_id']:($room['room_Type_ID']??''))===(string)$type['room_Type_ID']?'selected':'' ?>><?= authEscape($type['room_Type']) ?></option><?php endforeach; ?></select>
<label for="floor-<?= $key ?>">Floor</label><select id="floor-<?= $key ?>" name="floor_id"><option value="">Not assigned</option><?php if($retry && $draft['floor_id']!=='' && !in_array($draft['floor_id'],array_map('strval',array_column($floors,'floor_ID')),true)): ?><option value="<?= authEscape($draft['floor_id']) ?>" selected>Previously selected floor (unavailable)</option><?php endif; ?><?php foreach($floors as $floor): ?><option value="<?= (int)$floor['floor_ID'] ?>" <?= (string)($retry?$draft['floor_id']:($room['floor_ID']??''))===(string)$floor['floor_ID']?'selected':'' ?>>Floor <?= authEscape($floor['floor_Number']) ?></option><?php endforeach; ?></select>
<label for="status-<?= $key ?>">Operational status</label><select id="status-<?= $key ?>" name="status"><option value="" disabled <?= $retry && !in_array($draft['status'],$editableStatuses,true)?'selected':'' ?>>Choose status</option><?php foreach($editableStatuses as $status): ?><option <?= ($retry?$draft['status']:($room['room_Status_Name']??'Out of Service'))===$status?'selected':'' ?>><?= authEscape($status) ?></option><?php endforeach; ?></select>
<?php if($retry && $room && $draft['revision']!==inventoryRoomRevision($room)): ?><p class="admin-subtle">The room has changed since you opened it. Reload the page to review its current details before editing again.</p><?php endif; ?>
<?php if($retry && $draft['floor_id']!=='' && !in_array($draft['floor_id'],array_map('strval',array_column($floors,'floor_ID')),true)): ?><p class="admin-subtle">The previously selected floor is unavailable. Review the floor selection before saving.</p><?php endif; ?>
<p class="admin-subtle">Out of Service removes the room from booking. Select Ready only after confirming the room is physically ready. Active reservations and cleaning tasks must be resolved first.</p>
<label class="housekeeping-confirm"><input type="checkbox" name="confirmed" value="1"> I confirm these details and the physical room status.</label><div class="reservation-form-actions"><button class="reservation-button" type="submit">Save room</button><a class="reservation-secondary" href="room_inventory.php?clear=<?= authEscape($key) ?>"><?= $room?'Clear changes':'Clear form' ?></a></div></form></dialog>
<?php endforeach; endif; ?>
<?php if($loaded): foreach($rooms as $room): if($room['deleted_At']===null && !in_array($room['room_Status_Name'],$editableStatuses,true)) continue; $restore=$room['deleted_At']!==null; $id=(int)$room['room_ID']; ?>
<dialog id="room-state-<?= $id ?>" class="reservation-dialog housekeeping-action-dialog" aria-labelledby="room-state-title-<?= $id ?>">
<div class="reservation-dialog-heading"><h2 id="room-state-title-<?= $id ?>"><?= $restore?'Restore room':'Deactivate room' ?></h2><form method="dialog"><button class="reservation-secondary">Close</button></form></div>
<p><?= authEscape($room['room_Code']) ?>. <?= $restore?'The room will return as Out of Service. Verify readiness before making it available.':'Remove this room from availability and retain its reservation history.' ?></p>
<form class="housekeeping-assignment inventory-form" method="POST" action="save_room.php" novalidate>
<input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
<input type="hidden" name="room_id" value="<?= $id ?>">
<input type="hidden" name="inventory_action" value="<?= $restore?'restore':'deactivate' ?>">
<input type="hidden" name="revision" value="<?= inventoryRoomRevision($room) ?>">
<label class="housekeeping-confirm"><input type="checkbox" name="confirmed" value="1"> I confirm this room inventory change.</label>
<div class="reservation-form-actions"><button type="submit" class="<?= $restore?'reservation-button':'reservation-decline' ?>"><?= $restore?'Restore room':'Deactivate room' ?></button><button type="reset" class="reservation-secondary">Clear form</button></div>
</form></dialog>
<?php endforeach; endif; ?>
<?php if($feedback): ?><dialog id="reservationFeedback" <?= $loaded && isset($draft['key'])?'data-reopen-dialog="room-'.authEscape($draft['key']).'"':'' ?> class="admin-feedback-modal" aria-labelledby="feedback-title"><h2 id="feedback-title">Room inventory</h2><p><?= authEscape($feedback) ?></p><form method="dialog"><button type="submit">Okay</button></form></dialog><?php endif; ?></body></html>
