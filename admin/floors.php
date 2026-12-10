<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_floors.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
header('Cache-Control: no-store');
$adminSection='floors';
$feedback=$_SESSION['floor_feedback']??'';
$draft=$_SESSION['floor_draft']??[];
unset($_SESSION['floor_feedback'],$_SESSION['floor_draft']);
$clearKey=is_string($_GET['clear']??null)?$_GET['clear']:'';
if ($clearKey!=='') $draft=[];
$floors=[]; $loaded=false;
try {
    $floors=$pdo->query('SELECT f.*, (SELECT COUNT(*) FROM room r WHERE r.floor_ID=f.floor_ID AND r.deleted_At IS NULL) AS room_count FROM floor f ORDER BY f.deleted_At IS NOT NULL,f.floor_Number')->fetchAll();
    $loaded=true;
} catch(Throwable $e) { $feedback='Unable to load floors.'; }
?>
<!doctype html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Floors | Bella Vista Hotel</title>
<link rel="stylesheet" href="../assets/css/global_style.css?v=11">
<link rel="stylesheet" href="../assets/css/admin_dashboard.css?v=12">
<link rel="stylesheet" href="../assets/css/admin_reservations.css?v=15">
<link rel="stylesheet" href="../assets/css/admin_housekeeping.css?v=8">
<link rel="stylesheet" href="../assets/css/admin_room_inventory.css?v=10">
<script src="../assets/js/admin_reservations.js?v=4" defer></script>
<script src="../assets/js/admin_dialogs.js?v=2" defer></script>
<?php include __DIR__.'/../includes/theme_head.php'; ?>
</head>
<body class="admin-page"><a class="admin-skip" href="#admin-main">Skip to main content</a>
<?php require __DIR__.'/../includes/admin_sidebar.php'; ?>
<div class="admin-workspace">
<header class="admin-topbar"><div><p class="admin-breadcrumb">Management / Rooms &amp; Facilities / Floors</p><p class="admin-topbar-title">Administration</p></div><?php require __DIR__.'/../includes/admin_account_menu.php'; ?></header>
<main class="admin-main" id="admin-main">
<section class="admin-welcome"><div><h1>Floors</h1><p>Manage floor numbers and room assignments.</p></div></section>
<section class="reservation-panel admin-section">
<div class="admin-section-heading"><h2>Floor directory</h2><?php if($loaded): ?><button class="reservation-button" type="button" data-open-dialog="floor-new">Add floor</button><?php endif; ?></div>
<?php if($loaded): ?>
<div class="reservation-table-wrap" tabindex="0"><table class="reservation-table"><thead><tr><th>Floor</th><th>Active rooms</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach($floors as $floor): $id=(int)$floor['floor_ID']; ?>
<tr><td>Floor <?= (int)$floor['floor_Number'] ?></td><td><?= (int)$floor['room_count'] ?></td><td><?= $floor['deleted_At']===null?'Active':'Inactive' ?></td><td>
<?php if($floor['deleted_At']===null): ?><button class="reservation-secondary" type="button" data-open-dialog="floor-<?= $id ?>">Edit</button> <button class="reservation-decline" type="button" data-open-dialog="floor-state-<?= $id ?>">Deactivate</button>
<?php else: ?><button class="reservation-secondary" type="button" data-open-dialog="floor-state-<?= $id ?>">Restore</button><?php endif; ?>
</td></tr>
<?php endforeach; ?>
<?php if(!$floors): ?><tr><td colspan="4" class="reservation-empty">No floors found.</td></tr><?php endif; ?>
</tbody></table></div><?php endif; ?>
</section></main><footer class="admin-footer">Bella Vista Hotel</footer></div>
<?php if($loaded): foreach(array_merge([null],$floors) as $floor): if($floor && $floor['deleted_At']!==null) continue; $key=$floor?(string)$floor['floor_ID']:'new'; $retry=($draft['key']??'')===$key; ?>
<dialog id="floor-<?= $key ?>" <?= !$feedback && $clearKey===$key?'data-auto-open-dialog':'' ?> class="reservation-dialog housekeeping-action-dialog" aria-labelledby="floor-title-<?= $key ?>">
<div class="reservation-dialog-heading"><h2 id="floor-title-<?= $key ?>"><?= $floor?'Edit floor':'Add floor' ?></h2><form method="dialog"><button class="reservation-secondary">Close</button></form></div>
<form class="housekeeping-assignment inventory-form" method="POST" action="save_floor.php" novalidate>
<input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="floor_action" value="save">
<?php if($floor): ?><input type="hidden" name="floor_id" value="<?= (int)$floor['floor_ID'] ?>"><input type="hidden" name="revision" value="<?= authEscape($retry?$draft['revision']:floorRevision($floor)) ?>"><?php endif; ?>
<label for="number-<?= $key ?>">Floor number (1-1000)</label><input id="number-<?= $key ?>" name="number" inputmode="numeric" maxlength="4" value="<?= authEscape($retry?$draft['number']:($floor['floor_Number']??'')) ?>">
<p class="admin-subtle">Reassign or deactivate active rooms before renumbering a floor.</p>
<label class="housekeeping-confirm"><input type="checkbox" name="confirmed" value="1"> I confirm the floor details.</label>
<div class="reservation-form-actions"><button class="reservation-button" type="submit">Save floor</button><a class="reservation-secondary" href="floors.php?clear=<?= authEscape($key) ?>"><?= $floor?'Clear changes':'Clear form' ?></a></div>
</form></dialog>
<?php endforeach; foreach($floors as $floor): $id=(int)$floor['floor_ID']; $restore=$floor['deleted_At']!==null; ?>
<dialog id="floor-state-<?= $id ?>" class="reservation-dialog housekeeping-action-dialog" aria-labelledby="floor-state-title-<?= $id ?>">
<div class="reservation-dialog-heading"><h2 id="floor-state-title-<?= $id ?>"><?= $restore?'Restore floor':'Deactivate floor' ?></h2><form method="dialog"><button class="reservation-secondary">Close</button></form></div>
<p>Floor <?= (int)$floor['floor_Number'] ?>. <?= $restore?'Make this floor selectable for room assignments again.':'Reassign or deactivate all active rooms first. Existing records are retained.' ?></p>
<form class="housekeeping-assignment inventory-form" method="POST" action="save_floor.php" novalidate>
<input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="floor_id" value="<?= $id ?>"><input type="hidden" name="floor_action" value="<?= $restore?'restore':'deactivate' ?>"><input type="hidden" name="revision" value="<?= floorRevision($floor) ?>">
<label class="housekeeping-confirm"><input type="checkbox" name="confirmed" value="1"> I confirm this floor change.</label>
<div class="reservation-form-actions"><button type="submit" class="<?= $restore?'reservation-button':'reservation-decline' ?>"><?= $restore?'Restore floor':'Deactivate floor' ?></button><button type="reset" class="reservation-secondary">Clear form</button></div>
</form></dialog>
<?php endforeach; endif; ?>
<?php if($feedback): ?><dialog id="reservationFeedback" <?= $loaded && isset($draft['key'])?'data-reopen-dialog="floor-'.authEscape($draft['key']).'"':'' ?> class="admin-feedback-modal" aria-labelledby="feedback-title"><h2 id="feedback-title">Floors</h2><p><?= authEscape($feedback) ?></p><form method="dialog"><button>Okay</button></form></dialog><?php endif; ?>
</body></html>
