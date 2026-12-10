<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/housekeeping_progress.php';
$user=authRequireRoles($pdo,['Housekeeping'],'../pages/login.php','../pages/auth_account.php');
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); exit; }
try {
    $taskID=filter_input(INPUT_POST,'task_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $action=authPost('action');
    $revision=filter_input(INPUT_POST,'revision',FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    if (!validAuthToken() || !$taskID || $revision===false || $revision===null || authPost('confirmed')!=='1') throw new RuntimeException('Confirm the cleaning action before submitting.');
    $pdo->beginTransaction();
    updateCleaningProgress($pdo,$taskID,(int)$user['user_id'],$action,null,$revision);
    $actor=authCurrentUser($pdo,true);
    if (!$actor || $actor['role']!=='Housekeeping' || $actor['user_id']!==$user['user_id']) throw new RuntimeException('Your staff session is no longer valid.');
    $pdo->commit();
    $_SESSION['staff_cleaning_feedback']=$action==='start'?'Cleaning started.':'Cleaning submitted for Admin verification. The room remains unavailable.';
} catch(Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Cleaning progress: '.$e->getMessage());
    $_SESSION['staff_cleaning_feedback']=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to update cleaning progress. No changes committed.';
}
header('Location: dashboard.php',true,303); exit;
