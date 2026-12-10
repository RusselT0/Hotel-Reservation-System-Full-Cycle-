<?php
// Top bar controls for guarded Admin pages: mobile navigation toggle and the account menu.
if (!isset($user) || $user['role'] !== 'Admin') { http_response_code(404); exit; }
require_once __DIR__.'/admin_icons.php';
require_once __DIR__.'/profile_photo.php';
$adminFullName = trim($user['first_name'].' '.$user['last_name']);
?>
<button type="button" class="admin-nav-toggle" data-admin-nav-open aria-controls="admin-sidebar" aria-expanded="false"><?= adminIcon('menu') ?><span class="bv-visually-hidden">Open navigation</span></button>
<?php $themeToggleClass = 'admin-theme-toggle'; include __DIR__.'/theme_toggle.php'; ?>
<details class="admin-account">
    <summary class="admin-account-trigger" aria-label="Account menu for <?= authEscape($adminFullName) ?>">
        <?php renderAccountAvatar($user,'admin-avatar'); ?>
        <span class="admin-account-text"><span class="admin-profile-name"><?= authEscape($adminFullName) ?></span><span class="admin-profile-role">Admin</span></span>
        <span class="admin-menu-chevron" aria-hidden="true"></span>
    </summary>
    <div class="admin-account-panel">
        <a href="../pages/auth_account.php"><?= adminIcon('account') ?>My account</a>
        <a href="../index.php"><?= adminIcon('website') ?>Hotel website</a>
        <form method="POST" action="../pages/auth_account.php">
            <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
            <button type="submit"><?= adminIcon('signout') ?>Sign out</button>
        </form>
    </div>
</details>
