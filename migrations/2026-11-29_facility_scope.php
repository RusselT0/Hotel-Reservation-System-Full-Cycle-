<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/database.php';
$pdo->exec("ALTER TABLE feature ADD COLUMN IF NOT EXISTS facility_Scope ENUM('Both','Accommodation','Event Facility') DEFAULT NULL");
$pdo->exec("UPDATE feature SET facility_Scope=CASE
    WHEN feature_Name IN ('Television','Private Bathroom','Hot and Cold Shower') THEN 'Accommodation'
    WHEN feature_Name IN ('Sound System','Projector','Function Area') THEN 'Event Facility'
    ELSE 'Both' END WHERE facility_Scope IS NULL");
$pdo->exec("ALTER TABLE feature MODIFY facility_Scope ENUM('Both','Accommodation','Event Facility') NOT NULL DEFAULT 'Both'");
$pdo->exec("ALTER TABLE addon ADD COLUMN IF NOT EXISTS facility_Scope ENUM('Both','Accommodation','Event Facility') DEFAULT NULL");
$pdo->exec("UPDATE addon SET facility_Scope=CASE
    WHEN addon_Name IN ('Breakfast','Extra Pillow','Extra Blanket','Extra Towel','Extra Mattress','Room Decoration') THEN 'Accommodation'
    WHEN addon_Name IN ('Event Decoration','Additional Projector Rental') THEN 'Event Facility'
    ELSE 'Both' END WHERE facility_Scope IS NULL");
$pdo->exec("ALTER TABLE addon MODIFY facility_Scope ENUM('Both','Accommodation','Event Facility') NOT NULL DEFAULT 'Both'");
echo "Facility scopes ready.\n";
