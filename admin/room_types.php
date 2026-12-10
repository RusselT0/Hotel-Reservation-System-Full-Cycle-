<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_room_types.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
header('Cache-Control: no-store');
$adminSection='room_types';
$feedback=$_SESSION['room_type_feedback']??'';
unset($_SESSION['room_type_feedback']);
$draft=$_SESSION['room_type_draft']??[];
unset($_SESSION['room_type_draft']);
$clearKey=is_string($_GET['clear']??null)?$_GET['clear']:'';
if ($clearKey!=='') $draft=[];
$types=$features=$beds=[]; $loaded=false;
try {
    $types=$pdo->query('SELECT rt.*, (SELECT COUNT(*) FROM room r WHERE r.room_Type_ID=rt.room_Type_ID AND r.deleted_At IS NULL) AS room_count FROM room_type rt ORDER BY rt.deleted_At IS NOT NULL,rt.room_Type')->fetchAll();
    $features=$pdo->query('SELECT feature_ID,feature_Name,facility_Scope FROM feature WHERE deleted_At IS NULL ORDER BY feature_Name')->fetchAll();
    $beds=$pdo->query('SELECT bed_Type_ID,bed_Type_Name FROM bed_type WHERE deleted_At IS NULL ORDER BY bed_Type_Name')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach($types as &$type) $type['metadata']=roomTypeMetadata($pdo,(int)$type['room_Type_ID']);
    unset($type); $loaded=true;
} catch(Throwable $e) { $feedback='Unable to load room types.'; }
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Room Types | Bella Vista Hotel</title>
<link rel="stylesheet" href="../assets/css/global_style.css?v=11"><link rel="stylesheet" href="../assets/css/admin_dashboard.css?v=12"><link rel="stylesheet" href="../assets/css/admin_reservations.css?v=15"><link rel="stylesheet" href="../assets/css/admin_housekeeping.css?v=8"><link rel="stylesheet" href="../assets/css/admin_room_inventory.css?v=10">
<script src="../assets/js/admin_reservations.js?v=2" defer></script><script src="../assets/js/admin_dialogs.js?v=2" defer></script><script src="../assets/js/admin_room_type_images.js?v=2" defer></script><script src="../assets/js/admin_room_type_fields.js?v=3" defer></script><?php include __DIR__."/../includes/theme_head.php"; ?>
</head>
<body class="admin-page"><a class="admin-skip" href="#admin-main">Skip to main content</a>
<?php require __DIR__.'/../includes/admin_sidebar.php'; ?>
<div class="admin-workspace"><header class="admin-topbar"><div><p class="admin-breadcrumb">Management / Rooms &amp; Facilities / Room types</p><p class="admin-topbar-title">Administration</p></div><?php require __DIR__.'/../includes/admin_account_menu.php'; ?></header>
<main class="admin-main" id="admin-main"><section class="admin-welcome"><div><p class="admin-eyebrow">Inventory</p><h1>Room types</h1><p>Configure rates, guest capacity, amenities and bed arrangements for each type.</p></div></section>
<section class="reservation-panel admin-section"><div class="admin-section-heading"><h2>Room type directory</h2><?php if($loaded): ?><button class="reservation-button" type="button" data-open-dialog="type-new">Add room type</button><?php endif; ?></div>
<?php if($loaded): ?><div class="reservation-table-wrap" tabindex="0"><table class="reservation-table"><thead><tr><th>Room type</th><th>Category</th><th>Nightly rate</th><th>Included / maximum guests</th><th>Extra-person fee</th><th>Active rooms</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach($types as $type): ?><tr><td><?= authEscape($type['room_Type']) ?></td><td><?= authEscape($type['facility_Category']) ?></td><td>₱<?= number_format((float)$type['base_Price'],2) ?></td><td><?= (int)$type['included_Guests'] ?> / <?= (int)$type['max_Guests'] ?></td><td>₱<?= number_format((float)$type['extra_Person_Fee'],2) ?></td><td><?= (int)$type['room_count'] ?></td><td><?= $type['deleted_At']===null?'Active':'Inactive' ?></td><td><?php if($type['deleted_At']===null): ?><button class="reservation-secondary" type="button" data-open-dialog="type-<?= (int)$type['room_Type_ID'] ?>">Edit type</button> <button class="reservation-decline" type="button" data-open-dialog="type-state-<?= (int)$type['room_Type_ID'] ?>">Deactivate</button><?php else: ?><button class="reservation-secondary" type="button" data-open-dialog="type-state-<?= (int)$type['room_Type_ID'] ?>">Restore</button><?php endif; ?></td></tr><?php endforeach; ?>
<?php if(!$types): ?><tr><td colspan="8" class="reservation-empty">No room types found.</td></tr><?php endif; ?></tbody></table></div><?php endif; ?></section></main><footer class="admin-footer">Bella Vista Hotel &amp; Events Place &middot; Administration</footer></div>
<?php if($loaded): foreach(array_merge([null],$types) as $type): if($type && $type['deleted_At']!==null) continue; $key=$type?(string)$type['room_Type_ID']:'new'; $metadata=$type['metadata']??['features'=>[],'beds'=>[]]; $retry=($draft['key']??'')===$key; $categoryValue=$retry?$draft['category']:($type['facility_Category']??''); ?>
<dialog id="type-<?= $key ?>" <?= !$feedback && $clearKey===$key?'data-auto-open-dialog':'' ?> class="reservation-dialog housekeeping-action-dialog" aria-labelledby="type-title-<?= $key ?>"><div class="reservation-dialog-heading"><h2 id="type-title-<?= $key ?>"><?= $type?'Edit room type':'Add room type' ?></h2><form method="dialog"><button class="reservation-secondary">Close</button></form></div>
<form class="housekeeping-assignment inventory-form" action="save_room_type.php" method="POST" enctype="multipart/form-data" novalidate>
<?php if($retry && ($draft['photo_selected']||!$type)): ?><p class="admin-subtle">Choose the photo again before saving if a new photo is needed.</p><?php endif; ?>
<?php if($retry && $type && $draft['revision']!==roomTypeRevision($type,$metadata)): ?><p class="admin-subtle">This room type has changed since you opened it. Reload the page to review the latest details before editing again.</p><?php endif; ?>
<input type="hidden" name="auth_token"  value="<?= authEscape($_SESSION['auth_token']) ?>">
<?php if($type): ?><input type="hidden" name="type_id" value="<?= (int)$type['room_Type_ID'] ?>"><input type="hidden" name="revision" value="<?= authEscape($retry?$draft['revision']:roomTypeRevision($type,$metadata)) ?>"><?php endif; ?>
<label for="category-<?= $key ?>">Facility category</label>
<select id="category-<?= $key ?>" name="category" data-facility-category data-original-category="<?= authEscape($type['facility_Category']??'') ?>" required>
    <option value="">Select category</option>
    <?php foreach(['Accommodation','Event Facility'] as $category): ?><option value="<?= $category ?>" <?= $categoryValue===$category?'selected':'' ?>><?= $category ?></option><?php endforeach; ?>
</select>
<label for="name-<?= $key ?>">Type name</label><input id="name-<?= $key ?>" name="name" maxlength="90" value="<?= authEscape($retry?$draft['name']:($type['room_Type']??'')) ?>">
<div class="room-photo-field<?= $type?'':' is-new' ?>"><span class="room-photo-label">Room photo<?= $type?'':' <em>(required)</em>' ?></span><label class="room-photo-picker" for="image-<?= $key ?>"><img class="room-type-image-preview" id="preview-<?= $key ?>" src="../<?= authEscape(roomTypeImagePath($type['image_Path']??null)) ?>" alt="Room photo preview" <?= $type?'':'data-placeholder="1"' ?>><span class="room-photo-cta" data-room-photo-cta><?= $type?'Change photo':'Choose a photo' ?></span></label><input class="room-photo-input" type="file" id="image-<?= $key ?>" name="room_image" accept="image/jpeg,image/png,image/webp" data-room-image-input="preview-<?= $key ?>" <?= $type?'':'required' ?> aria-describedby="image-hint-<?= $key ?>"><p class="admin-subtle" id="image-hint-<?= $key ?>" data-room-photo-name><?= $type?'JPG, PNG or WebP, up to 2 MB. Leave empty to keep the current photo.':'JPG, PNG or WebP, up to 2 MB. Guests see this photo when booking.' ?></p></div><label for="price-<?= $key ?>">Nightly rate (PHP)</label><input id="price-<?= $key ?>" name="price" inputmode="decimal" maxlength="13" pattern="[0-9]{1,10}(?:\.[0-9]{1,2})?" value="<?= authEscape($retry?$draft['price']:($type['base_Price']??'')) ?>">
<label for="included-<?= $key ?>">Included guests (1–10,000)</label><input id="included-<?= $key ?>" name="included" inputmode="numeric" maxlength="5" pattern="[0-9]{1,5}" value="<?= authEscape($retry?$draft['included']:($type['included_Guests']??'')) ?>">
<label for="maximum-<?= $key ?>">Maximum guests (1–10,000)</label><input id="maximum-<?= $key ?>" name="maximum" inputmode="numeric" maxlength="5" pattern="[0-9]{1,5}" value="<?= authEscape($retry?$draft['maximum']:($type['max_Guests']??'')) ?>">
<label for="fee-<?= $key ?>">Extra-person fee (one time per additional guest)</label><input id="fee-<?= $key ?>" name="fee" inputmode="decimal" maxlength="13" pattern="[0-9]{1,10}(?:\.[0-9]{1,2})?" value="<?= authEscape($retry?$draft['fee']:($type['extra_Person_Fee']??'0.00')) ?>">
<fieldset class="inventory-options"><legend>Amenities</legend>
<?php foreach($features as $feature):
    $id=(int)$feature['feature_ID'];
    $checked=in_array($id,$retry?$draft['features']:$metadata['features'],true);
    $legacy=in_array($id,$metadata['features'],true) && $feature['facility_Scope']!=='Both' && $feature['facility_Scope']!==($type['facility_Category']??'');
?>
    <label class="housekeeping-confirm" data-facility-scope="<?= authEscape($feature['facility_Scope']) ?>" data-existing-assignment="<?= $legacy?'1':'0' ?>">
        <input type="checkbox" name="features[]" value="<?= $id ?>" <?= $checked?'checked':'' ?>>
        <span><?= authEscape($feature['feature_Name']) ?><?= $legacy?' (existing assignment, review)':'' ?></span>
    </label>
<?php endforeach; ?>
</fieldset>
<fieldset class="inventory-options" data-bed-config <?= $categoryValue==='Event Facility'?'hidden disabled':'' ?>><legend>Bed configuration (at least one bed required, 0-10,000 per type)</legend><?php foreach($beds as $id=>$name): ?><label for="bed-<?= $key ?>-<?= (int)$id ?>"><?= authEscape($name) ?></label><input id="bed-<?= $key ?>-<?= (int)$id ?>" name="beds[<?= (int)$id ?>]" inputmode="numeric" maxlength="5" pattern="[0-9]{1,5}" value="<?= authEscape($retry?($draft['beds'][$id]??'0'):(string)($metadata['beds'][$id]??0)) ?>"><?php endforeach; ?></fieldset>
<p class="admin-subtle">Category changes require a type without reservation history. Rates apply to new reservations. Active reservations prevent changes to capacity, amenities and beds. Historical reservations preserve their original charges.</p>
<label class="housekeeping-confirm"><input type="checkbox" name="confirmed" value="1"> I confirm the room type details.</label><div class="reservation-form-actions"><button class="reservation-button" type="submit">Save room type</button><a class="reservation-secondary" href="room_types.php?clear=<?= authEscape($key) ?>"><?= $type?'Clear changes':'Clear form' ?></a></div></form></dialog>
<?php endforeach; endif; ?>
<?php if($loaded): foreach($types as $type): $restore=$type['deleted_At']!==null; $id=(int)$type['room_Type_ID']; ?>
<dialog id="type-state-<?= $id ?>" class="reservation-dialog housekeeping-action-dialog" aria-labelledby="type-state-title-<?= $id ?>">
<div class="reservation-dialog-heading"><h2 id="type-state-title-<?= $id ?>"><?= $restore?'Restore room type':'Deactivate room type' ?></h2><form method="dialog"><button class="reservation-secondary">Close</button></form></div>
<p><?= authEscape($type['room_Type']) ?>. <?= $restore?'Return this type to the catalog. Its inactive rooms can be restored separately.':'Deactivate all assigned rooms first. The type, photo and reservation history will be retained.' ?></p>
<form class="housekeeping-assignment inventory-form" method="POST" action="save_room_type.php" novalidate>
<input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
<input type="hidden" name="type_id" value="<?= $id ?>">
<input type="hidden" name="type_action" value="<?= $restore?'restore':'deactivate' ?>">
<input type="hidden" name="revision" value="<?= roomTypeRevision($type,$type['metadata']) ?>">
<label class="housekeeping-confirm"><input type="checkbox" name="confirmed" value="1"> I confirm this room type change.</label>
<div class="reservation-form-actions"><button type="submit" class="<?= $restore?'reservation-button':'reservation-decline' ?>"><?= $restore?'Restore type':'Deactivate type' ?></button><button type="reset" class="reservation-secondary">Clear form</button></div>
</form></dialog>
<?php endforeach; endif; ?>
<?php if($feedback): ?><dialog id="reservationFeedback" <?= $loaded && isset($draft['key'])?'data-reopen-dialog="type-'.authEscape($draft['key']).'"':'' ?> class="admin-feedback-modal" aria-labelledby="feedback-title"><h2 id="feedback-title">Room types</h2><p><?= authEscape($feedback) ?></p><form method="dialog"><button type="submit">Okay</button></form></dialog><?php endif; ?></body></html>
