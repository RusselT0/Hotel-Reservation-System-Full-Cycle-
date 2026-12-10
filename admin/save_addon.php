<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_addons.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); exit; }
unset($_SESSION['addon_draft']);
try {
    $id=filter_input(INPUT_POST,'addon_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $types=$_POST['types']??[]; $status=authPost('status');
    if (!validAuthToken() || $id===false || !is_array($types) || !in_array($status,['active','inactive'],true) || authPost('confirmed')!=='1') throw new RuntimeException('Confirm the add-on details.');
    $pdo->beginTransaction();
    saveAddon($pdo,$id,authPost('name'),authPost('price'),$status==='active',$types,authPost('revision'),authPost('description'),authPost('scope'));
    $actor=authCurrentUser($pdo,true);
    if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$user['user_id']) throw new RuntimeException('Admin session is no longer valid.');
    $pdo->commit(); $_SESSION['addon_feedback']='Add-on saved.';
} catch(Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (validAuthToken() && $id!==false) {
        $draft=['key'=>$id===null?'new':(string)$id];
        foreach (['name'=>100,'description'=>1000,'price'=>13,'status'=>16,'scope'=>32,'revision'=>64] as $field=>$limit) {
            $draft[$field]=mb_substr(authPost($field),0,$limit);
        }
        $draft['types']=[];
        if (is_array($types)) {
            foreach (array_slice($types,0,500) as $type) {
                if (is_string($type) && ctype_digit($type)) $draft['types'][]=(int)$type;
            }
        }
        $_SESSION['addon_draft']=$draft;
    }
    $_SESSION['addon_feedback']=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to save add-on.';
}
header('Location: addons.php',true,303); exit;
