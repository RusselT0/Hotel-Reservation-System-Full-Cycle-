<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_amenities.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
header('Cache-Control: no-store');
$adminSection='amenities';
$feedback=$_SESSION['amenity_feedback']??'';
$draft=$_SESSION['amenity_draft']??[];
unset($_SESSION['amenity_feedback'],$_SESSION['amenity_draft']);
$clearKey=is_string($_GET['clear']??null)?$_GET['clear']:'';
if ($clearKey!=='') $draft=[];
$amenities=[]; $loaded=false;
try {
    $amenities=$pdo->query('SELECT f.*, (SELECT COUNT(*) FROM room_type_feature rtf JOIN room_type rt USING(room_Type_ID) WHERE rtf.feature_ID=f.feature_ID AND rtf.deleted_At IS NULL AND rt.deleted_At IS NULL) AS room_count FROM feature f ORDER BY f.deleted_At IS NOT NULL,f.feature_Name')->fetchAll();
    $loaded=true;
} catch(Throwable $e) { $feedback='Unable to load amenities.'; }
?>
<!doctype html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Amenities | Bella Vista Hotel</title>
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
<header class="admin-topbar"><div><p class="admin-breadcrumb">Management / Rooms &amp; Facilities / Amenities</p><p class="admin-topbar-title">Administration</p></div><?php require __DIR__.'/../includes/admin_account_menu.php'; ?></header>
<main class="admin-main" id="admin-main">
<section class="admin-welcome"><div><h1>Amenities</h1><p>Manage amenities and their eligible facility categories.</p></div></section>
<section class="reservation-panel admin-section">
<div class="admin-section-heading"><h2>Amenity directory</h2><?php if($loaded): ?><button class="reservation-button" type="button" data-open-dialog="amenity-new">Add amenity</button><?php endif; ?></div>
<?php if($loaded): ?>
<div class="reservation-table-wrap" tabindex="0"><table class="reservation-table"><thead><tr><th>Amenity</th><th>Category</th><th>Active room types</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach($amenities as $amenity): $id=(int)$amenity['feature_ID']; ?>
<tr><td><?= authEscape($amenity['feature_Name']) ?></td><td><?= authEscape($amenity['facility_Scope']) ?></td><td><?= (int)$amenity['room_count'] ?></td><td><?= $amenity['deleted_At']===null?'Active':'Inactive' ?></td><td>
<?php if($amenity['deleted_At']===null): ?><button class="reservation-secondary" type="button" data-open-dialog="amenity-<?= $id ?>">Edit</button> <button class="reservation-decline" type="button" data-open-dialog="amenity-state-<?= $id ?>">Deactivate</button>
<?php else: ?><button class="reservation-secondary" type="button" data-open-dialog="amenity-state-<?= $id ?>">Restore</button><?php endif; ?>
</td></tr>
<?php endforeach; ?>
<?php if(!$amenities): ?><tr><td colspan="5" class="reservation-empty">No amenities found.</td></tr><?php endif; ?>
</tbody></table></div><?php endif; ?>
</section></main><footer class="admin-footer">Bella Vista Hotel</footer></div>
<?php if($loaded): foreach(array_merge([null],$amenities) as $amenity): if($amenity && $amenity['deleted_At']!==null) continue; $key=$amenity?(string)$amenity['feature_ID']:'new'; $retry=($draft['key']??'')===$key; ?>
<dialog id="amenity-<?= $key ?>" <?= !$feedback && $clearKey===$key?'data-auto-open-dialog':'' ?> class="reservation-dialog housekeeping-action-dialog" aria-labelledby="amenity-title-<?= $key ?>">
<div class="reservation-dialog-heading"><h2 id="amenity-title-<?= $key ?>"><?= $amenity?'Edit amenity':'Add amenity' ?></h2><form method="dialog"><button class="reservation-secondary">Close</button></form></div>
<form class="housekeeping-assignment inventory-form" method="POST" action="save_amenity.php" novalidate>
<input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="amenity_action" value="save">
<?php if($amenity): ?><input type="hidden" name="amenity_id" value="<?= (int)$amenity['feature_ID'] ?>"><input type="hidden" name="revision" value="<?= authEscape($retry?$draft['revision']:amenityRevision($amenity)) ?>"><?php endif; ?>
<label for="name-<?= $key ?>">Amenity name</label><input id="name-<?= $key ?>" name="name" maxlength="100" value="<?= authEscape($retry?$draft['name']:($amenity['feature_Name']??'')) ?>">
<label for="scope-<?= $key ?>">Facility category</label><select id="scope-<?= $key ?>" name="scope"><option value="">Select category</option><?php foreach(['Both','Accommodation','Event Facility'] as $scope): ?><option value="<?= $scope ?>" <?= ($retry?$draft['scope']:($amenity['facility_Scope']??''))===$scope?'selected':'' ?>><?= $scope ?></option><?php endforeach; ?></select>
<p class="admin-subtle">Remove the amenity from active room types before renaming or changing its category.</p>
<label class="housekeeping-confirm"><input type="checkbox" name="confirmed" value="1"> I confirm the amenity details.</label>
<div class="reservation-form-actions"><button class="reservation-button" type="submit">Save amenity</button><a class="reservation-secondary" href="amenities.php?clear=<?= authEscape($key) ?>"><?= $amenity?'Clear changes':'Clear form' ?></a></div>
</form></dialog>
<?php endforeach; foreach($amenities as $amenity): $id=(int)$amenity['feature_ID']; $restore=$amenity['deleted_At']!==null; ?>
<dialog id="amenity-state-<?= $id ?>" class="reservation-dialog housekeeping-action-dialog" aria-labelledby="amenity-state-title-<?= $id ?>">
<div class="reservation-dialog-heading"><h2 id="amenity-state-title-<?= $id ?>"><?= $restore?'Restore amenity':'Deactivate amenity' ?></h2><form method="dialog"><button class="reservation-secondary">Close</button></form></div>
<p><?= authEscape($amenity['feature_Name']) ?>. <?= $restore?'Make this amenity selectable for room types again.':'Remove this amenity from active room types first. Existing records are retained.' ?></p>
<form class="housekeeping-assignment inventory-form" method="POST" action="save_amenity.php" novalidate>
<input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="amenity_id" value="<?= $id ?>"><input type="hidden" name="amenity_action" value="<?= $restore?'restore':'deactivate' ?>"><input type="hidden" name="revision" value="<?= amenityRevision($amenity) ?>">
<label class="housekeeping-confirm"><input type="checkbox" name="confirmed" value="1"> I confirm this amenity change.</label>
<div class="reservation-form-actions"><button type="submit" class="<?= $restore?'reservation-button':'reservation-decline' ?>"><?= $restore?'Restore amenity':'Deactivate amenity' ?></button><button type="reset" class="reservation-secondary">Clear form</button></div>
</form></dialog>
<?php endforeach; endif; ?>
<?php if($feedback): ?><dialog id="reservationFeedback" <?= $loaded && isset($draft['key'])?'data-reopen-dialog="amenity-'.authEscape($draft['key']).'"':'' ?> class="admin-feedback-modal" aria-labelledby="feedback-title"><h2 id="feedback-title">Amenities</h2><p><?= authEscape($feedback) ?></p><form method="dialog"><button>Okay</button></form></dialog><?php endif; ?>
</body></html>
