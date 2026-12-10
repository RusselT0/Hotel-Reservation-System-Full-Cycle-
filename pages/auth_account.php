<?php

require_once __DIR__ . '/../includes/auth_session.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/own_account.php';
require_once __DIR__ . '/../includes/profile_photo.php';
$user = authRequireRoles($pdo, ['Admin', 'Housekeeping', 'Guest'], 'login.php');
header('Cache-Control: no-store');

$guardError = $_SESSION['auth_guard_error'] ?? '';
unset($_SESSION['auth_guard_error']);

$notice=$_SESSION['own_account_notice']??'';
$draft=$_SESSION['own_account_draft']??[];
unset($_SESSION['own_account_notice'],$_SESSION['own_account_draft']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $action=authPost('action')?:'logout';
    try {
        if (!validAuthToken()) throw new RuntimeException('Invalid request. Please try again.');
        if ($action==='logout') {
            $_SESSION=[];
            session_regenerate_id(true);
            header('Location: login.php',true,303);
            exit;
        }
        if (in_array($action,['photo_upload','photo_remove'],true)) {
            $photo=$action==='photo_upload'?validateProfilePhoto($_FILES['profile_photo']??[]):null;
            $pdo->beginTransaction();
            saveOwnProfilePhoto($pdo,$photo);
            $pdo->commit();
            $_SESSION['own_account_notice']=$photo?'Profile picture updated.':'Default role avatar restored.';
            header('Location: auth_account.php',true,303);
            exit;
        }
        $input=[];
        foreach (['current_password','password','confirm_password','first_name','last_name','phone','revision'] as $field) $input[$field]=authPost($field);
        $pdo->beginTransaction();
        updateOwnAccount($pdo,$action,$input);
        $pdo->commit();
        if ($action==='password') {
            $_SESSION=[];
            session_regenerate_id(true);
            $_SESSION['auth_success']='Password changed. Sign in with your new password.';
            require_once __DIR__.'/../includes/hotel_mailer.php';
            sendHotelEmail($user['email'],'Password changed - Bella Vista Hotel','Your account password was changed. Contact the hotel if you did not make this change.');
            header('Location: login.php',true,303);
            exit;
        }
        $_SESSION['own_account_notice']='Profile updated.';
    } catch(Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['auth_guard_error']=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to update your account. Please try again.';
        if (validAuthToken() && $action==='profile') {
            foreach (['first_name'=>80,'last_name'=>80,'phone'=>25,'revision'=>64] as $field=>$limit) $_SESSION['own_account_draft'][$field]=mb_substr(authPost($field),0,$limit);
        }
    }
    header('Location: auth_account.php',true,303);
    exit;
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Account | Bella Vista Hotel</title>

    <link rel="stylesheet" href="../assets/css/global_style.css?v=11">
    <link rel="stylesheet" href="../assets/css/login.css?v=14">
    <link rel="stylesheet" href="../assets/css/dashboard.css?v=12">

<link rel="stylesheet" href="../assets/css/password_visibility.css?v=1">
<script src="../assets/js/password_visibility.js?v=1" defer></script>
<?php include __DIR__."/../includes/theme_head.php"; ?>
</head>

<body class="dashboard-page">
    <header class="dashboard-header">
        <a href="../index.php" class="dashboard-brand"><img src="../assets/images/logo-removebg.png" alt="Bella Vista Hotel logo"><span>Bella Vista Hotel <small>&amp; Events Place</small></span></a>
        <nav class="dashboard-nav" aria-label="Account navigation"><a href="../<?= authEscape(authDashboardPath($user['role'])) ?>">Dashboard</a><a href="../index.php">Hotel website</a><a class="bv-avatar-link" href="auth_account.php" aria-current="page"><?php renderAccountAvatar($user); ?> My Account</a></nav>
    </header>
    <main class="dashboard-main">
        <section class="dashboard-intro"><p class="dashboard-role"><?= authEscape($user['role']) ?> account</p><h1>My Account</h1><p>Welcome, <?= authEscape($user['first_name']) ?>. Manage your profile and password.</p></section>
        <section class="dashboard-card" aria-labelledby="account-details-heading">
            <h2 id="account-details-heading">Account details</h2><?php renderAccountAvatar($user,'bv-avatar-large'); ?>
            <dl class="dashboard-account-fields">
                <div><dt>Name</dt><dd><?= authEscape(trim($user['first_name'].' '.$user['last_name'])) ?></dd></div>
                <div><dt>Email</dt><dd><?= authEscape($user['email']) ?></dd></div>
                <div><dt>Phone</dt><dd><?= authEscape($user['phone_number']??'Not provided') ?></dd></div>
                <div><dt>Role</dt><dd><?= authEscape($user['role']) ?></dd></div>
            </dl>
            <div class="dashboard-action-group">
                <form method="POST"><input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>"><button class="dashboard-primary" type="submit">Sign Out</button></form>
            </div>
        </section>
        <div class="dashboard-grid account-edit-grid">
            <section class="dashboard-card" aria-labelledby="photo-heading">
                <h2 id="photo-heading">Profile picture</h2>
                <p>Upload a JPG, PNG or WebP image up to 2 MB. Your role avatar is used when no personal picture is set.</p>
                <form method="POST" enctype="multipart/form-data" class="auth-form account-edit-form" novalidate>
                    <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
                    <div class="auth-field"><label for="profile-photo">Choose profile picture</label><input type="file" id="profile-photo" name="profile_photo" accept="image/jpeg,image/png,image/webp"></div>
                    <div class="account-form-actions"><button type="submit" name="action" value="photo_upload" class="dashboard-primary">Save picture</button><button type="reset" class="dashboard-secondary">Clear form</button>
                    <?php if(!empty($user['has_profile_photo'])): ?><button type="submit" name="action" value="photo_remove" class="dashboard-secondary">Restore default avatar</button><?php endif; ?></div>
                </form>
            </section>
            <section class="dashboard-card" aria-labelledby="profile-heading">
                <h2 id="profile-heading">Edit profile</h2>
                <p>Your registered email is used for reservation access and recovery. Contact reception to request an email change.</p>
                <form class="auth-form account-edit-form" method="POST" novalidate>
                    <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
                    <input type="hidden" name="action" value="profile">
                    <input type="hidden" name="revision" value="<?= authEscape($draft['revision']??ownProfileRevision($user)) ?>">
                    <?php foreach(['first_name'=>'First name','last_name'=>'Last name','phone'=>'Phone number'] as $field=>$label): ?>
                    <div class="auth-field"><label for="profile-<?= $field ?>"><?= $label ?></label><input id="profile-<?= $field ?>" name="<?= $field ?>" type="<?= $field==='phone'?'tel':'text' ?>" maxlength="<?= $field==='phone'?25:80 ?>" value="<?= authEscape($draft[$field]??($user[$field==='phone'?'phone_number':$field]??'')) ?>"></div>
                    <?php endforeach; ?>
                    <div class="auth-field"><label for="profile-current">Current password</label><div class="auth-password-wrapper"><input type="password" id="profile-current" name="current_password" maxlength="72" autocomplete="current-password" required><button class="auth-toggle-password" type="button" data-password-toggle="profile-current" aria-label="Show password">Show</button></div></div>
                    <div class="account-form-actions"><button type="submit" class="dashboard-primary">Save profile</button><a class="dashboard-secondary" href="auth_account.php">Clear changes</a></div>
                </form>
            </section>
            <section class="dashboard-card" aria-labelledby="password-heading">
                <h2 id="password-heading">Change password</h2>
                <p>Use at least 12 characters. Changing your password signs out all existing sessions.</p>
                <form class="auth-form account-edit-form" method="POST" novalidate>
                    <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
                    <input type="hidden" name="action" value="password">
                    <?php foreach(['current_password'=>'Current password','password'=>'New password','confirm_password'=>'Confirm new password'] as $field=>$label): ?>
                    <div class="auth-field"><label for="change-<?= $field ?>"><?= $label ?></label><div class="auth-password-wrapper"><input type="password" id="change-<?= $field ?>" name="<?= $field ?>" maxlength="72" autocomplete="<?= $field==='current_password'?'current-password':'new-password' ?>" required><button class="auth-toggle-password" type="button" data-password-toggle="change-<?= $field ?>" aria-label="Show password">Show</button></div></div>
                    <?php endforeach; ?>
                    <div class="account-form-actions"><button type="submit" class="dashboard-primary">Change password</button><button type="reset" class="dashboard-secondary">Clear form</button></div>
                </form>
            </section>
        </div>
    </main>
    <footer class="dashboard-footer">Bella Vista Hotel &amp; Events Place</footer>

    <?php if ($guardError || $notice): ?>
        <dialog id="accountFeedbackModal" class="auth-feedback-modal"
                aria-labelledby="accountModalTitle" aria-describedby="accountModalMessage">
            <div class="auth-modal-content">
                <div class="auth-modal-icon <?= $notice?'is-success':'' ?>" aria-hidden="true"><?= $notice?'&#10003;':'!' ?></div>
                <h2 id="accountModalTitle"><?= $notice?'Account updated':'Account information' ?></h2>
                <p id="accountModalMessage"><?= authEscape($notice?:$guardError) ?></p>
                <form method="dialog">
                    <button type="submit" class="auth-submit-btn">Okay</button>
                </form>
            </div>
        </dialog>
        <script src="../assets/js/auth_guard_feedback.js?v=1" defer></script>
    <?php endif; ?>

</body>
</html>
