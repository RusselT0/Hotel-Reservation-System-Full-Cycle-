<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_room_inventory.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); exit; }
unset($_SESSION['inventory_draft']);
try {
    $id=filter_input(INPUT_POST,'room_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $action=authPost('inventory_action');
    if ($action!=='') {
        if (!validAuthToken() || !$id || authPost('confirmed')!=='1') throw new RuntimeException('Confirm the inventory action.');
        $pdo->beginTransaction();
        changeInventoryRoomAvailability($pdo,$id,$action,authPost('revision'));
        $actor=authCurrentUser($pdo,true);
        if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$user['user_id']) throw new RuntimeException('Admin session is no longer valid.');
        $pdo->commit();
        $_SESSION['inventory_feedback']=$action==='restore'?'Room restored as Out of Service. Verify its physical readiness before making it Ready.':'Room deactivated.';
        header('Location: room_inventory.php',true,303); exit;
    }
    $type=filter_input(INPUT_POST,'type_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $floor=authPost('floor_id')===''?null:filter_input(INPUT_POST,'floor_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!validAuthToken() || !$type || !isset($_POST['floor_id']) || !is_string($_POST['floor_id']) || $floor===false || $id===false || authPost('confirmed')!=='1') throw new RuntimeException('Confirm the room details and physical status.');
    $pdo->beginTransaction();
    saveInventoryRoom($pdo,$id,authPost('code'),$type,$floor,authPost('status'),authPost('revision'));
    $actor=authCurrentUser($pdo,true);
    if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$user['user_id']) throw new RuntimeException('Admin session is no longer valid.');
    $pdo->commit();
    $_SESSION['inventory_feedback']='Room inventory saved.';
} catch(Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (validAuthToken() && $id!==false && ($action??'')==='') {
        $draft=['key'=>$id===null?'new':(string)$id];
        foreach (['code'=>40,'type_id'=>20,'floor_id'=>20,'status'=>32,'revision'=>64] as $field=>$limit) {
            $draft[$field]=mb_substr(authPost($field),0,$limit);
        }
        $_SESSION['inventory_draft']=$draft;
    }
    error_log('Room inventory save failed.');
    $_SESSION['inventory_feedback']=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to save room inventory. Refresh and try again.';
}
header('Location: room_inventory.php',true,303); exit;
