<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_bed_types.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
header('Cache-Control: no-store');
$adminSection='bed_types';
$feedback=$_SESSION['bed_type_feedback']??'';
$draft=$_SESSION['bed_type_draft']??[];
unset($_SESSION['bed_type_feedback'],$_SESSION['bed_type_draft']);
$clearKey=is_string($_GET['clear']??null)?$_GET['clear']:'';
if ($clearKey!=='') $draft=[];
$bedTypes=[]; $loaded=false;
try {
    $bedTypes=$pdo->query('SELECT f.*, (SELECT COUNT(*) FROM room_type_bed_type rtf JOIN room_type rt USING(room_Type_ID) WHERE rtf.bed_Type_ID=f.bed_Type_ID AND rtf.deleted_At IS NULL AND rt.deleted_At IS NULL) AS room_count FROM bed_type f ORDER BY f.deleted_At IS NOT NULL,f.bed_Type_Name')->fetchAll();
    $loaded=true;
} catch(Throwable $e) { $feedback='Unable to load bed types.'; }
?>
<!doctype html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Bed Types | Bella Vista Hotel</title>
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
<header class="admin-topbar"><div><p class="admin-breadcrumb">Management / Rooms &amp; Facilities / Bed Types</p><p class="admin-topbar-title">Administration</p></div><?php require __DIR__.'/../includes/admin_account_menu.php'; ?></header>
<main class="admin-main" id="admin-main">
<section class="admin-welcome"><div><h1>Bed Types</h1><p>Manage bed types available for accommodation room configurations.</p></div></section>
<section class="reservation-panel admin-section">
<div class="admin-section-heading"><h2>Bed type directory</h2><?php if($loaded): ?><button class="reservation-button" type="button" data-open-dialog="bed-type-new">Add bed type</button><?php endif; ?></div>
<?php if($loaded): ?>
<div class="reservation-table-wrap" tabindex="0"><table class="reservation-table"><thead><tr><th>Bed type</th><th>Active room types</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach($bedTypes as $bedType): $id=(int)$bedType['bed_Type_ID']; ?>
<tr><td><?= authEscape($bedType['bed_Type_Name']) ?></td><td><?= (int)$bedType['room_count'] ?></td><td><?= $bedType['deleted_At']===null?'Active':'Inactive' ?></td><td>
<?php if($bedType['deleted_At']===null): ?><button class="reservation-secondary" type="button" data-open-dialog="bed-type-<?= $id ?>">Edit</button> <button class="reservation-decline" type="button" data-open-dialog="bed-type-state-<?= $id ?>">Deactivate</button>
<?php else: ?><button class="reservation-secondary" type="button" data-open-dialog="bed-type-state-<?= $id ?>">Restore</button><?php endif; ?>
</td></tr>
<?php endforeach; ?>
<?php if(!$bedTypes): ?><tr><td colspan="4" class="reservation-empty">No bed types found.</td></tr><?php endif; ?>
</tbody></table></div><?php endif; ?>
</section></main><footer class="admin-footer">Bella Vista Hotel</footer></div>
<?php if($loaded): foreach(array_merge([null],$bedTypes) as $bedType): if($bedType && $bedType['deleted_At']!==null) continue; $key=$bedType?(string)$bedType['bed_Type_ID']:'new'; $retry=($draft['key']??'')===$key; ?>
<dialog id="bed-type-<?= $key ?>" <?= !$feedback && $clearKey===$key?'data-auto-open-dialog':'' ?> class="reservation-dialog housekeeping-action-dialog" aria-labelledby="bed-type-title-<?= $key ?>">
<div class="reservation-dialog-heading"><h2 id="bed-type-title-<?= $key ?>"><?= $bedType?'Edit bed type':'Add bed type' ?></h2><form method="dialog"><button class="reservation-secondary">Close</button></form></div>
<form class="housekeeping-assignment inventory-form" method="POST" action="save_bed_type.php" novalidate>
<input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="bed_type_action" value="save">
<?php if($bedType): ?><input type="hidden" name="bed_type_id" value="<?= (int)$bedType['bed_Type_ID'] ?>"><input type="hidden" name="revision" value="<?= authEscape($retry?$draft['revision']:bedTypeRevision($bedType)) ?>"><?php endif; ?>
<label for="name-<?= $key ?>">Bed type name</label><input id="name-<?= $key ?>" name="name" maxlength="80" value="<?= authEscape($retry?$draft['name']:($bedType['bed_Type_Name']??'')) ?>">
<p class="admin-subtle">Remove the bed type from active room types before renaming it.</p>
<label class="housekeeping-confirm"><input type="checkbox" name="confirmed" value="1"> I confirm the bed type details.</label>
<div class="reservation-form-actions"><button class="reservation-button" type="submit">Save bed type</button><a class="reservation-secondary" href="bed_types.php?clear=<?= authEscape($key) ?>"><?= $bedType?'Clear changes':'Clear form' ?></a></div>
</form></dialog>
<?php endforeach; foreach($bedTypes as $bedType): $id=(int)$bedType['bed_Type_ID']; $restore=$bedType['deleted_At']!==null; ?>
<dialog id="bed-type-state-<?= $id ?>" class="reservation-dialog housekeeping-action-dialog" aria-labelledby="bed-type-state-title-<?= $id ?>">
<div class="reservation-dialog-heading"><h2 id="bed-type-state-title-<?= $id ?>"><?= $restore?'Restore bed type':'Deactivate bed type' ?></h2><form method="dialog"><button class="reservation-secondary">Close</button></form></div>
<p><?= authEscape($bedType['bed_Type_Name']) ?>. <?= $restore?'Make this bed type selectable for room types again.':'Remove this bed type from active room types first. Existing records are retained.' ?></p>
<form class="housekeeping-assignment inventory-form" method="POST" action="save_bed_type.php" novalidate>
<input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="bed_type_id" value="<?= $id ?>"><input type="hidden" name="bed_type_action" value="<?= $restore?'restore':'deactivate' ?>"><input type="hidden" name="revision" value="<?= bedTypeRevision($bedType) ?>">
<label class="housekeeping-confirm"><input type="checkbox" name="confirmed" value="1"> I confirm this bed type change.</label>
<div class="reservation-form-actions"><button type="submit" class="<?= $restore?'reservation-button':'reservation-decline' ?>"><?= $restore?'Restore bed type':'Deactivate bed type' ?></button><button type="reset" class="reservation-secondary">Clear form</button></div>
</form></dialog>
<?php endforeach; endif; ?>
<?php if($feedback): ?><dialog id="reservationFeedback" <?= $loaded && isset($draft['key'])?'data-reopen-dialog="bed-type-'.authEscape($draft['key']).'"':'' ?> class="admin-feedback-modal" aria-labelledby="feedback-title"><h2 id="feedback-title">Bed Types</h2><p><?= authEscape($feedback) ?></p><form method="dialog"><button>Okay</button></form></dialog><?php endif; ?>
</body></html>
