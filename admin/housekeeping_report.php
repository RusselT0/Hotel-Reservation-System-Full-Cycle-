<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/housekeeping_progress.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); exit; }
$task=filter_input(INPUT_POST,'task_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$staff=filter_input(INPUT_POST,'staff_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$revision=filter_input(INPUT_POST,'revision',FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
try {
    if (!validAuthToken() || !$task || !$staff || $revision===false || $revision===null || authPost('confirmed')!=='1') throw new RuntimeException('Confirm the report from the assigned staff member.');
    $pdo->beginTransaction();
    updateCleaningProgress($pdo,$task,$staff,authPost('action'),(int)$user['user_id'],$revision);
    $actor=authCurrentUser($pdo,true); if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$user['user_id']) throw new RuntimeException('Your Admin session is no longer valid.');
    $pdo->commit(); $_SESSION['housekeeping_feedback']=authPost('action')==='start'?'Staff start report recorded.':'Staff completion report recorded. Room remains unavailable until Admin inspection.';
} catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack();error_log('Assisted cleaning report failed.');$_SESSION['housekeeping_feedback']=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to record report. No changes committed.';if(validAuthToken()&&$task) $_SESSION['housekeeping_draft']=['dialog'=>'report-'.$task]; }
header('Location: housekeeping.php',true,303); exit;
