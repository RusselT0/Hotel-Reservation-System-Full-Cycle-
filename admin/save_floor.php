<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_floors.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); exit; }
unset($_SESSION['floor_draft']);
$id=filter_input(INPUT_POST,'floor_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$action=authPost('floor_action');
try {
    if (!validAuthToken() || $id===false || authPost('confirmed')!=='1') throw new RuntimeException('Confirm the floor details.');
    $pdo->beginTransaction();
    saveFloor($pdo,$id,$action,authPost('number'),authPost('revision'));
    $actor=authCurrentUser($pdo,true);
    if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$user['user_id']) throw new RuntimeException('Admin session is no longer valid.');
    $pdo->commit();
    $_SESSION['floor_feedback']=match($action){'restore'=>'Floor restored.','deactivate'=>'Floor deactivated.',default=>'Floor saved.'};
} catch(Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (validAuthToken() && $id!==false && $action==='save') {
        $_SESSION['floor_draft']=['key'=>$id===null?'new':(string)$id,'number'=>substr(authPost('number'),0,4),'revision'=>substr(authPost('revision'),0,64)];
    }
    $_SESSION['floor_feedback']=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to save floor. Refresh and try again.';
}
header('Location: floors.php',true,303); exit;
