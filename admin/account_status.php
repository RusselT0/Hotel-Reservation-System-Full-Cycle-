<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_users.php';
require_once __DIR__.'/../includes/reason_fields.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); exit; }
$id=filter_input(INPUT_POST,'user_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$version=filter_input(INPUT_POST,'version',FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
$target=authPost('status');
try {
    if (!validAuthToken() || !$id || $version===false || $version===null || authPost('confirmed')!=='1') throw new RuntimeException('Confirm the account status change.');
    if (!in_array($target,['Active','Suspended','Disabled'],true)) throw new RuntimeException('Select an account status.');
    $reason=submittedReason($target,'reason_'.$target);
    $pdo->beginTransaction(); $actor=authCurrentUser($pdo,true);
    if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$user['user_id']) throw new RuntimeException('Your Admin session is no longer valid.');
    changeManagedAccountStatus($pdo,$id,(int)$user['user_id'],$version,$target,$reason);
    $pdo->commit(); $_SESSION['user_directory_feedback']='Account status changed. Existing sessions are invalidated; historical records are preserved.';
} catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); error_log('Account status update failed.'); $_SESSION['user_directory_feedback']=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to update account status. No changes committed.'; if(validAuthToken()&&$id){$target=in_array($target,['Active','Suspended','Disabled'],true)?$target:'';$name='reason_'.$target;$reason=authPost($name)==='other'?trim(authPost($name.'_other')):authPost($name);$_SESSION['user_directory_draft']=['dialog'=>'status-'.$id,'version'=>$version,'status'=>$target,'reason'=>strlen($reason)<=500?$reason:''];} }
header('Location: users.php'.($id?'?search='.$id:''),true,303); exit;
