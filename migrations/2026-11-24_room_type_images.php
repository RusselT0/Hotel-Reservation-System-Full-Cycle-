<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/database.php';
$pdo->exec('ALTER TABLE room_type ADD COLUMN IF NOT EXISTS image_Path VARCHAR(255) DEFAULT NULL');
$stmt = $pdo->prepare('UPDATE room_type SET image_Path=? WHERE room_Type_ID=? AND image_Path IS NULL');
foreach ([1=>'assets/images/standard room.jfif',2=>'assets/images/family room.webp',3=>'assets/images/event hall.jfif'] as $id=>$path) $stmt->execute([$path,$id]);
echo "Room type images ready.\n";
