<?php

require_once __DIR__ . '/../includes/auth_session.php';
require_once __DIR__ . '/../includes/database.php';

$user = authRequireRoles($pdo, ['Housekeeping'], '../pages/login.php', '../pages/auth_account.php');
$dashboardTitle = 'Housekeeping Dashboard';
$dashboardDescription = 'View assigned room tasks and coordinate room readiness.';
$dashboardSections = ['Assigned housekeeping tasks', 'Room readiness'];
header('Cache-Control: no-store');
require_once __DIR__.'/../includes/housekeeping_progress.php';
require_once __DIR__.'/../includes/admin_housekeeping_history.php';
$staffTasks=null;
$staffHistory=null;
$staffFeedback=$_SESSION['staff_cleaning_feedback']??'';
unset($_SESSION['staff_cleaning_feedback']);
try { $staffTasks=staffCleaningTasks($pdo,(int)$user['user_id']); }
catch(Throwable $e) { error_log('Staff tasks: '.$e->getMessage()); $staffFeedback='Unable to load assigned cleaning tasks.'; }
try {
    $historyPage=filter_var($_GET['history_page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) ?: 1;
    $staffHistory=housekeepingHistory($pdo,null,'',$historyPage,(int)$user['user_id']);
} catch(Throwable $e) {
    error_log('Staff history: '.$e->getMessage());
    $staffFeedback='Unable to load cleaning history.';
}

require __DIR__ . '/../includes/dashboard_layout.php';
