<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/database.php';
$pdo->exec("ALTER TABLE room_type ADD COLUMN IF NOT EXISTS facility_Category ENUM('Accommodation','Event Facility') DEFAULT NULL");
$pdo->exec("UPDATE room_type SET facility_Category=CASE WHEN room_Type='Event Hall' THEN 'Event Facility' ELSE 'Accommodation' END WHERE facility_Category IS NULL");
$pdo->exec("ALTER TABLE room_type MODIFY facility_Category ENUM('Accommodation','Event Facility') NOT NULL DEFAULT 'Accommodation'");
echo "Facility categories ready.\n";
