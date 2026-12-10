<?php
require_once __DIR__.'/auth_session.php';
require_once __DIR__.'/admin_icons.php';

function renderAccountAvatar(array $user,string $class='',string $root='../'): void {
    $icon=match($user['role']){'Admin'=>'overview','Housekeeping'=>'housekeeping',default=>'account'};
    ?>
    <span class="bv-account-avatar <?= authEscape($class) ?>" aria-hidden="true">
        <?php if (!empty($user['has_profile_photo'])): ?>
            <img src="<?= authEscape($root.'pages/profile_photo.php') ?>" alt="">
        <?php else: ?>
            <?= adminIcon($icon) ?>
        <?php endif; ?>
    </span>
    <?php
}

function validateProfilePhoto(array $file): array {
    if (($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) ||
        $file['size']<1 || $file['size']>2*1024*1024) throw new RuntimeException('Choose a photo no larger than 2 MB.');
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $info=@getimagesize($file['tmp_name']);
    if (!in_array($mime,['image/jpeg','image/png','image/webp'],true) || !$info || $info['mime']!==$mime ||
        $info[0]<1 || $info[1]<1 || $info[0]>4000 || $info[1]>4000) throw new RuntimeException('Choose a valid JPG, PNG or WebP photo up to 4000 pixels per side.');
    $bytes=file_get_contents($file['tmp_name']);
    if ($bytes===false || strlen($bytes)>2*1024*1024) throw new RuntimeException('Unable to read the selected photo.');
    return ['mime'=>$mime,'bytes'=>$bytes];
}

function saveOwnProfilePhoto(PDO $pdo,?array $photo): void {
    if (!$pdo->inTransaction()) throw new LogicException('Profile photo changes require a transaction.');
    $user=authCurrentUser($pdo,true);
    if (!$user) throw new RuntimeException('Your session is no longer valid.');
    if ($photo===null) {
        $pdo->prepare('DELETE FROM user_profile_photo WHERE user_ID=?')->execute([$user['user_id']]);
        return;
    }
    $pdo->prepare('INSERT INTO user_profile_photo (user_ID,photo_Mime,photo_Data) VALUES (?,?,?) ON DUPLICATE KEY UPDATE photo_Mime=VALUES(photo_Mime),photo_Data=VALUES(photo_Data)')->execute([$user['user_id'],$photo['mime'],$photo['bytes']]);
}
