<?php
// CLI-only; back up the database before applying.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/database.php';
if (!$pdo->query("SHOW COLUMNS FROM booking LIKE 'guest_Access_Hash'")->fetch()) {
    $pdo->exec('ALTER TABLE booking ADD guest_Access_Hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL');
}
echo 'Reservation access credential column ready.' . PHP_EOL;
