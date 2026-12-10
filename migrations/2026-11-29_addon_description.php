<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/database.php';
$pdo->exec('ALTER TABLE addon ADD COLUMN IF NOT EXISTS addon_Description VARCHAR(1000) DEFAULT NULL');
echo "Add-on descriptions ready.\n";
