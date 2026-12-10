<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/database.php';
$pdo->exec(file_get_contents(__DIR__.'/2026-11-30_profile_photo.sql'));
echo "Profile photos ready.\n";
