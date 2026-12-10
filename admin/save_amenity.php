<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_amenities.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); exit; }
unset($_SESSION['amenity_draft']);
$id=filter_input(INPUT_POST,'amenity_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$action=authPost('amenity_action');
try {
    if (!validAuthToken() || $id===false || authPost('confirmed')!=='1') throw new RuntimeException('Confirm the amenity details.');
    $pdo->beginTransaction();
    saveAmenity($pdo,$id,$action,authPost('name'),authPost('scope'),authPost('revision'));
    $actor=authCurrentUser($pdo,true);
    if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$user['user_id']) throw new RuntimeException('Admin session is no longer valid.');
    $pdo->commit();
    $_SESSION['amenity_feedback']=match($action){'restore'=>'Amenity restored.','deactivate'=>'Amenity deactivated.',default=>'Amenity saved.'};
} catch(Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (validAuthToken() && $id!==false && $action==='save') {
        $_SESSION['amenity_draft']=['key'=>$id===null?'new':(string)$id,'name'=>mb_substr(authPost('name'),0,100),'scope'=>substr(authPost('scope'),0,32),'revision'=>substr(authPost('revision'),0,64)];
    }
    $_SESSION['amenity_feedback']=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to save amenity. Refresh and try again.';
}
header('Location: amenities.php',true,303); exit;
