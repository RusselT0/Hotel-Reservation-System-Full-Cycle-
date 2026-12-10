<?php

require_once __DIR__ . '/../includes/auth_session.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/admin_housekeeping.php';
$user = authRequireRoles($pdo, ['Admin'], '../pages/login.php', '../pages/auth_account.php');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }

try {
    $taskID = filter_input(INPUT_POST,'task_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $staffID = filter_input(INPUT_POST,'staff_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!validAuthToken() || !$taskID || !$staffID) throw new RuntimeException('Select a staff member and submit a valid assignment.');
    $pdo->beginTransaction();
    assignPendingHousekeepingTask($pdo,$taskID,$staffID,(int)$user['user_id']);
    $actor = authCurrentUser($pdo,true);
    if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$user['user_id']) throw new RuntimeException('Your Admin session is no longer valid.');
    $pdo->commit();
    $_SESSION['housekeeping_feedback'] = 'Cleaning task assigned successfully. The room remains Needs Cleaning until cleaning and verification are complete.';
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Housekeeping assignment: '.$e->getMessage());
    $_SESSION['housekeeping_feedback'] = $e instanceof RuntimeException && !($e instanceof PDOException) ? $e->getMessage() : 'Unable to assign the task. No assignment was committed.';
    if (validAuthToken() && $taskID) $_SESSION['housekeeping_draft']=['dialog'=>'assign-'.$taskID,'staff_id'=>$staffID?:null];
}
header('Location: housekeeping.php',true,303);
exit;
