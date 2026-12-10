<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_users.php';
require_once __DIR__.'/../includes/reason_fields.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$adminSection='user_management';
$filters=['roles'=>[],'statuses'=>[]]; $directory=null; $feedback=$_SESSION['user_directory_feedback']??'';
unset($_SESSION['user_directory_feedback']);
$draft=$_SESSION['user_directory_draft']??[];
unset($_SESSION['user_directory_draft']);
$search=''; $role=null; $status=null; $access='';
try {
    $filters=adminUserFilters($pdo);
    foreach (['search','role','status','access'] as $key) if (isset($_GET[$key]) && !is_string($_GET[$key])) throw new RuntimeException('Select valid user filters.');
    $search=trim($_GET['search']??''); $access=$_GET['access']??'';
    foreach (['role'=>['roles','role_ID'],'status'=>['statuses','account_Status_ID']] as $key=>$lookup) {
        $raw=$_GET[$key]??'';
        if ($raw==='') continue;
        $id=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$id || !in_array($id,array_map('intval',array_column($filters[$lookup[0]],$lookup[1])),true)) throw new RuntimeException('Select a valid role or account status.');
        if ($key==='role') $role=$id; else $status=$id;
    }
    $page=filter_input(INPUT_GET,'page',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
    $directory=adminUserDirectory($pdo,$search,$role,$status,$access,$page);
} catch(Throwable $e) { error_log('User directory could not be loaded.'); $feedback=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to load the user directory. Please try again.'; }
function userDirectoryUrl(int $page,string $search,?int $role,?int $status,string $access): string { return 'users.php?'.http_build_query(['page'=>$page,'search'=>$search,'role'=>$role??'','status'=>$status??'','access'=>$access]); }
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>User Directory | Bella Vista Hotel</title>
<link rel="stylesheet" href="../assets/css/global_style.css?v=11"><link rel="stylesheet" href="../assets/css/admin_dashboard.css?v=12"><link rel="stylesheet" href="../assets/css/admin_reservations.css?v=13"><link rel="stylesheet" href="../assets/css/admin_users.css?v=12"><link rel="stylesheet" href="../assets/css/password_visibility.css?v=1">
<link rel="stylesheet" href="../assets/css/reason_fields.css?v=1"><script src="../assets/js/reason_fields.js?v=2" defer></script>
<script src="../assets/js/admin_reservations.js?v=2" defer></script><?php include __DIR__."/../includes/theme_head.php"; ?>
</head>
<body class="admin-page"><a class="admin-skip" href="#admin-main">Skip to main content</a><?php require __DIR__.'/../includes/admin_sidebar.php'; ?>
<div class="admin-workspace"><header class="admin-topbar"><div><p class="admin-breadcrumb">Management / Users / Account management</p><p class="admin-topbar-title">Administration</p></div><?php require __DIR__.'/../includes/admin_account_menu.php'; ?></header>
<main class="admin-main" id="admin-main"><section class="admin-welcome"><div><p class="admin-eyebrow">Account management</p><h1>User Directory</h1><p>Find staff accounts, registered guests, and guest records created during reservations without an account.</p></div><span class="admin-workspace-badge">User management</span></section>
<section class="admin-section"><button type="button" class="reservation-button" data-open-dialog="staff-create">Create housekeeping account</button></section>
<dialog id="staff-create" class="reservation-dialog staff-edit-dialog" aria-labelledby="staff-create-title">
<div class="reservation-dialog-heading"><h2 id="staff-create-title">Create housekeeping account</h2><form method="dialog"><button class="reservation-secondary">Close</button></form></div>
<p>New staff accounts use the Housekeeping role and Active status. Choose a unique email and share the password privately.</p>
<form class="staff-create-form" action="create_staff.php" method="POST" novalidate>
    <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
    <label>First name<input name="first_name" maxlength="80" value="<?= authEscape(($draft['dialog']??'')==='staff-create'?($draft['first_name']??''):'') ?>" required></label>
    <label>Last name<input name="last_name" maxlength="80" value="<?= authEscape(($draft['dialog']??'')==='staff-create'?($draft['last_name']??''):'') ?>" required></label>
    <label>Email<input name="email" type="email" maxlength="190" value="<?= authEscape(($draft['dialog']??'')==='staff-create'?($draft['email']??''):'') ?>" required></label>
    <label>Phone (optional)<input name="phone" type="tel" maxlength="25" value="<?= authEscape(($draft['dialog']??'')==='staff-create'?($draft['phone']??''):'') ?>"></label>
    <div class="staff-password-field"><label for="staff-create-password">Password (12–72 bytes)</label><div class="auth-password-wrapper"><input id="staff-create-password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required><button type="button" class="auth-toggle-password" aria-label="Show password" aria-pressed="false">Show</button></div></div>
    <div class="staff-password-field"><label for="staff-create-confirm_password">Confirm password</label><div class="auth-password-wrapper"><input id="staff-create-confirm_password" name="confirm_password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required><button type="button" class="auth-toggle-password" aria-label="Show password" aria-pressed="false">Show</button></div></div>
    <label class="staff-create-confirm"><input name="confirmed" type="checkbox" value="1"> Confirm creation of this Housekeeping account.</label>
    <button class="reservation-button" type="submit">Create account</button>
</form></dialog>
<section class="reservation-panel admin-section" aria-labelledby="users-heading"><div class="admin-section-heading"><h2 id="users-heading">User records</h2><?php if($directory!==null): ?><span class="admin-subtle"><?= $directory['total'] ?> matching record(s)</span><?php endif; ?></div>
<form class="reservation-filter user-directory-filter" method="GET" novalidate>
<label>Search<input name="search" type="search" maxlength="190" value="<?= authEscape($search) ?>" placeholder="Name, email or user ID"></label>
<label>Role<select name="role"><option value="">All roles</option><?php foreach($filters['roles'] as $r): ?><option value="<?= (int)$r['role_ID'] ?>" <?= $role===(int)$r['role_ID']?'selected':'' ?>><?= authEscape($r['role_Name']) ?></option><?php endforeach; ?></select></label>
<label>Account status<select name="status"><option value="">All statuses</option><?php foreach($filters['statuses'] as $s): ?><option value="<?= (int)$s['account_Status_ID'] ?>" <?= $status===(int)$s['account_Status_ID']?'selected':'' ?>><?= authEscape($s['account_Status_Name']) ?></option><?php endforeach; ?></select></label>
<label>Account access<select name="access"><option value="">All records</option><option value="registered" <?= $access==='registered'?'selected':'' ?>>Registered accounts</option><option value="unregistered" <?= $access==='unregistered'?'selected':'' ?>>Guests without account</option></select></label>
<button class="reservation-button" type="submit">Filter</button><a class="reservation-secondary" href="users.php">Reset</a></form>
<?php if ($directory!==null): ?><div class="reservation-table-wrap" tabindex="0" aria-label="User directory"><table class="reservation-table"><thead><tr><th scope="col">User / contact</th><th scope="col">Role</th><th scope="col">Account status</th><th scope="col">Account access</th><th scope="col">Reservations</th><th scope="col">Created</th></tr></thead><tbody>
<?php foreach($directory['rows'] as $row): ?><tr><td><strong><?= authEscape($row['first_Name'].' '.$row['last_Name']) ?></strong><span><?= authEscape($row['email_Address']) ?></span><small>#<?= (int)$row['user_ID'] ?><?= (int)$row['user_ID']===$user['user_id']?' (You)':'' ?></small><small><?= authEscape($row['phone_Number']??'-') ?></small><?php if($row['role_Name']==='Housekeeping'): ?><button type="button" class="reservation-secondary staff-edit-button" data-edit-staff="<?= (int)$row['user_ID'] ?>">Edit profile</button><?php endif; ?></td><td><?= authEscape($row['role_Name']) ?></td><td><span class="reservation-status"><?= authEscape($row['account_Status_Name']) ?></span><?php if($row['registered'] && in_array($row['role_Name'],['Housekeeping','Guest'],true)): ?><small><button class="reservation-secondary staff-edit-button" type="button" data-open-dialog="status-<?= (int)$row['user_ID'] ?>">Change status</button></small><?php endif; ?></td><td><?= $row['registered']?'Registered':($row['role_Name']==='Guest'?'Guest without account':'No login password') ?><small><?= $row['can_sign_in']?'Sign-in allowed':'Sign-in unavailable' ?></small><?php if($row['role_Name']==='Housekeeping' && $row['can_sign_in']): ?><button class="reservation-secondary staff-edit-button" type="button" data-open-dialog="password-<?= (int)$row['user_ID'] ?>">Reset password</button><?php endif; ?></td><td><?= (int)$row['booking_count'] ?></td><td><?= authEscape($row['created_At']) ?></td></tr><?php endforeach; ?>
<?php if (!$directory['rows']): ?><tr><td colspan="6" class="reservation-empty">No matching user records.</td></tr><?php endif; ?></tbody></table></div>
<nav class="reservation-pagination" aria-label="User directory pages"><span>Page <?= $directory['page'] ?> of <?= $directory['pages'] ?></span><?php if($directory['page']>1): ?><a href="<?= authEscape(userDirectoryUrl($directory['page']-1,$search,$role,$status,$access)) ?>">Previous</a><?php endif; ?><?php if($directory['page']<$directory['pages']): ?><a href="<?= authEscape(userDirectoryUrl($directory['page']+1,$search,$role,$status,$access)) ?>">Next</a><?php endif; ?></nav><?php endif; ?></section></main><footer class="admin-footer">Bella Vista Hotel &amp; Events Place &middot; Administration</footer></div>
<?php foreach($directory['rows']??[] as $row): if($row['role_Name']!=='Housekeeping') continue; $id=(int)$row['user_ID']; $retry=($draft['dialog']??'')==='staff-edit-'.$id && ($draft['revision']??'')===staffProfileRevision($row); ?>
<dialog class="reservation-dialog staff-edit-dialog" id="staff-edit-<?= $id ?>" aria-labelledby="staff-edit-title-<?= $id ?>">
    <div class="reservation-dialog-heading"><h2 id="staff-edit-title-<?= $id ?>">Edit housekeeping profile #<?= $id ?></h2><form method="dialog"><button class="reservation-secondary">Close</button></form></div>
    <p>Changing the email changes the staff sign-in email. Role, password, status and task history stay unchanged.</p>
    <form class="staff-create-form" method="POST" action="edit_staff.php" novalidate>
        <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="user_id" value="<?= $id ?>"><input type="hidden" name="revision" value="<?= authEscape(staffProfileRevision($row)) ?>">
        <label>First name<input name="first_name" maxlength="80" value="<?= authEscape($retry?$draft['first_name']:$row['first_Name']) ?>"></label>
        <label>Last name<input name="last_name" maxlength="80" value="<?= authEscape($retry?$draft['last_name']:$row['last_Name']) ?>"></label>
        <label>Email<input type="email" name="email" maxlength="190" value="<?= authEscape($retry?$draft['email']:$row['email_Address']) ?>"></label>
        <label>Phone (optional)<input type="tel" name="phone" maxlength="25" value="<?= authEscape($retry?$draft['phone']:($row['phone_Number']??'')) ?>"></label>
        <label class="staff-create-confirm"><input type="checkbox" name="confirmed" value="1"> Confirm this staff profile update.</label><button class="reservation-button" type="submit">Save changes</button>
    </form>
</dialog><?php endforeach; ?>
<?php foreach($directory['rows']??[] as $row): if(!$row['registered'] || !in_array($row['role_Name'],['Housekeeping','Guest'],true)) continue; $id=(int)$row['user_ID']; $retry=($draft['dialog']??'')==='status-'.$id && ($draft['version']??-1)===(int)$row['auth_Version']; ?>
<dialog class="reservation-dialog staff-edit-dialog" id="status-<?= $id ?>" aria-labelledby="status-title-<?= $id ?>">
    <div class="reservation-dialog-heading"><h2 id="status-title-<?= $id ?>">Change account status #<?= $id ?></h2><form method="dialog"><button class="reservation-secondary">Close</button></form></div>
    <p><strong><?= authEscape($row['first_Name'].' '.$row['last_Name']) ?></strong> &middot; <?= authEscape($row['role_Name']) ?> &middot; Current status: <?= authEscape($row['account_Status_Name']) ?></p>
    <div class="account-status-guide" aria-label="Account status meanings">
        <p><strong>Active</strong> &middot; Normal account access.</p>
        <p><strong>Suspended (temporary restriction)</strong><br>Use for temporary leave, pending identity verification or an issue under review. An administrator must reactivate the account when the issue is resolved.</p>
        <p><strong>Disabled (long-term closure)</strong><br>Use when employment ends, a guest requests account closure or access is no longer needed. An administrator can restore access if appropriate.</p>
    </div>
    <p>Both restrictions block sign-in, invalidate existing sessions and unused recovery codes, and preserve account history. Resolve active reservations and unfinished cleaning tasks before restricting access. Neither restriction expires automatically.</p>
    <form class="account-status-form" action="account_status.php" method="POST" novalidate>
        <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="user_id" value="<?= $id ?>"><input type="hidden" name="version" value="<?= (int)$row['auth_Version'] ?>">
        <label for="new-status-<?= $id ?>">New status</label><select id="new-status-<?= $id ?>" name="status" data-reason-context required><option value="">Select status</option><?php foreach($filters['statuses'] as $option): if(!$option['is_Active'] || !in_array($option['account_Status_Name'],['Active','Suspended','Disabled'],true) || $option['account_Status_Name']===$row['account_Status_Name']) continue; ?><option value="<?= authEscape($option['account_Status_Name']) ?>" <?= $retry&&($draft['status']??'')===$option['account_Status_Name']?'selected':'' ?>><?= authEscape($option['account_Status_Name']) ?></option><?php endforeach; ?></select>
        <?php foreach (['Active','Suspended','Disabled'] as $target): ?>
            <div data-reason-choice="<?= $target ?>"><?php renderReasonField($target,'reason_'.$target,'Reason for '.$target,true,'-'.$id,$retry&&($draft['status']??'')===$target?($draft['reason']??''):''); ?></div>
        <?php endforeach; ?>
        <label><input type="checkbox" name="confirmed" value="1"> I confirm this account status change.</label><button class="reservation-button" type="submit">Save status</button>
    </form>
</dialog><?php endforeach; ?>
<?php foreach($directory['rows']??[] as $row): if($row['role_Name']!=='Housekeeping' || !$row['can_sign_in']) continue; $id=(int)$row['user_ID']; $retry=($draft['dialog']??'')==='password-'.$id && ($draft['version']??-1)===(int)$row['auth_Version']; ?>
<dialog class="reservation-dialog staff-edit-dialog" id="password-<?= $id ?>" aria-labelledby="password-title-<?= $id ?>">
    <div class="reservation-dialog-heading"><h2 id="password-title-<?= $id ?>">Reset staff password #<?= $id ?></h2><form method="dialog"><button class="reservation-secondary">Close</button></form></div>
    <p><strong><?= authEscape($row['first_Name'].' '.$row['last_Name']) ?></strong> &middot; <?= authEscape($row['email_Address']) ?></p>
    <p>Independently verify the staff member. Prefer having them enter their new password privately in person; never send it through public channels. This invalidates previous sessions and does not change the account status or task assignments.</p>
    <form class="staff-create-form" action="reset_staff_password.php" method="POST" novalidate>
        <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><input type="hidden" name="user_id" value="<?= $id ?>"><input type="hidden" name="version" value="<?= (int)$row['auth_Version'] ?>">
        <div class="staff-password-field"><label for="staff-reset-password-<?= $id ?>">New staff password (12–72 bytes)</label><div class="auth-password-wrapper"><input id="staff-reset-password-<?= $id ?>" type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" required><button type="button" class="auth-toggle-password" aria-label="Show password" aria-pressed="false">Show</button></div></div>
        <div class="staff-password-field"><label for="staff-reset-confirm_password-<?= $id ?>">Confirm new password</label><div class="auth-password-wrapper"><input id="staff-reset-confirm_password-<?= $id ?>" type="password" name="confirm_password" autocomplete="new-password" minlength="12" maxlength="72" required><button type="button" class="auth-toggle-password" aria-label="Show password" aria-pressed="false">Show</button></div></div>
        <div class="staff-password-field"><label for="staff-reset-admin_password-<?= $id ?>">Your Admin password</label><div class="auth-password-wrapper"><input id="staff-reset-admin_password-<?= $id ?>" type="password" name="admin_password" autocomplete="current-password" maxlength="72" required><button type="button" class="auth-toggle-password" aria-label="Show password" aria-pressed="false">Show</button></div></div>
        <?php renderReasonField('staff_reset','reason','Reset reason',true,'-'.$id,$retry?($draft['reason']??''):''); ?>
        <label class="staff-create-confirm"><input name="confirmed" type="checkbox" value="1"> I independently verified staff identity and confirm this reset.</label>
        <button class="reservation-button" type="submit">Reset password</button>
    </form>
</dialog><?php endforeach; ?>
<?php if($feedback): ?><dialog id="reservationFeedback" class="admin-feedback-modal" aria-labelledby="feedback-title" data-reopen-dialog="<?= authEscape($draft['dialog']??'') ?>"><h2 id="feedback-title">User directory</h2><p><?= authEscape($feedback) ?></p><form method="dialog"><button type="submit">Okay</button></form></dialog><?php endif; ?><script src="../assets/js/admin_users.js?v=2" defer></script><script src="../assets/js/admin_dialogs.js?v=2" defer></script><script src="../assets/js/password_visibility.js?v=1" defer></script></body></html>
