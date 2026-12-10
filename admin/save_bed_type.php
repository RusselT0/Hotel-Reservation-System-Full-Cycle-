<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_bed_types.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); exit; }
unset($_SESSION['bed_type_draft']);
$id=filter_input(INPUT_POST,'bed_type_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$action=authPost('bed_type_action');
try {
    if (!validAuthToken() || $id===false || authPost('confirmed')!=='1') throw new RuntimeException('Confirm the bed type details.');
    $pdo->beginTransaction();
    saveBedType($pdo,$id,$action,authPost('name'),authPost('revision'));
    $actor=authCurrentUser($pdo,true);
    if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$user['user_id']) throw new RuntimeException('Admin session is no longer valid.');
    $pdo->commit();
    $_SESSION['bed_type_feedback']=match($action){'restore'=>'Bed type restored.','deactivate'=>'Bed type deactivated.',default=>'Bed type saved.'};
} catch(Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (validAuthToken() && $id!==false && $action==='save') {
        $_SESSION['bed_type_draft']=['key'=>$id===null?'new':(string)$id,'name'=>mb_substr(authPost('name'),0,80),'revision'=>substr(authPost('revision'),0,64)];
    }
    $_SESSION['bed_type_feedback']=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to save bed type. Refresh and try again.';
}
header('Location: bed_types.php',true,303); exit;
