<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
$user=authRequireRoles($pdo,['Admin','Housekeeping','Guest']);
$stmt=$pdo->prepare('SELECT photo_Mime,photo_Data FROM user_profile_photo WHERE user_ID=?');
$stmt->execute([$user['user_id']]);
$photo=$stmt->fetch();
if (!$photo || !in_array($photo['photo_Mime'],['image/jpeg','image/png','image/webp'],true)) { http_response_code(404); exit; }
header('Content-Type: '.$photo['photo_Mime']);
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline');
header('Cache-Control: no-store');
echo $photo['photo_Data'];
