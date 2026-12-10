<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/housekeeping_inspection.php';
require_once __DIR__.'/../includes/reason_fields.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); exit; }
try {
    $task=filter_input(INPUT_POST,'task_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $revision=filter_input(INPUT_POST,'revision',FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    $decision=authPost('decision');
    if (!validAuthToken() || !$task || $revision===false || $revision===null || authPost('confirmed')!=='1') throw new RuntimeException('Confirm the physical inspection before submitting.');
    $reason = $decision==='reclean' ? submittedReason('reclean','reason') : '';
    $pdo->beginTransaction(); inspectCleaningTask($pdo,$task,(int)$user['user_id'],$decision,$reason,$revision);
    $actor=authCurrentUser($pdo,true); if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$user['user_id']) throw new RuntimeException('Admin session expired.');
    $pdo->commit(); $_SESSION['housekeeping_feedback']=$decision==='approve'?'Cleaning verified. Room is Ready, subject to reservation date availability.':'Recleaning requested. Room remains unavailable.';
} catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); error_log('Housekeeping inspection: '.$e->getMessage()); $_SESSION['housekeeping_feedback']=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to record inspection. No changes committed.'; if(validAuthToken() && $task) { $reason=authPost('reason')==='other'?trim(authPost('reason_other')):authPost('reason'); $_SESSION['housekeeping_draft']=['dialog'=>'inspect-'.$task,'revision'=>$revision,'decision'=>$decision,'reason'=>strlen($reason)<=500?$reason:'']; } }
header('Location: housekeeping.php',true,303); exit;
