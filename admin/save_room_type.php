<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_room_types.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); exit; }
$uploadedPath=null;
unset($_SESSION['room_type_draft']);
try {
    $id=filter_input(INPUT_POST,'type_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $action=authPost('type_action');
    if ($action!=='') {
        if (!validAuthToken() || !$id || authPost('confirmed')!=='1') throw new RuntimeException('Confirm the room type action.');
        $pdo->beginTransaction();
        changeRoomTypeAvailability($pdo,$id,$action,authPost('revision'));
        $actor=authCurrentUser($pdo,true);
        if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$user['user_id']) throw new RuntimeException('Admin session is no longer valid.');
        $pdo->commit();
        $_SESSION['room_type_feedback']=$action==='restore'?'Room type restored. Restore its rooms separately when needed.':'Room type deactivated.';
        header('Location: room_types.php',true,303); exit;
    }
    $features=$_POST['features']??[]; $beds=$_POST['beds']??[];
    if (!validAuthToken() || $id===false || authPost('confirmed')!=='1' || !is_array($features) || !is_array($beds)) throw new RuntimeException('Confirm the room type details.');
    $input=['name'=>authPost('name'),'category'=>authPost('category'),'price'=>authPost('price'),'fee'=>authPost('fee'),'included'=>authPost('included'),'maximum'=>authPost('maximum'),'features'=>$features,'beds'=>$beds];
    $uploadedPath=storeRoomTypeImage($_FILES['room_image']??[]);
    $input['image_path']=$uploadedPath;
    if ($id===null && $uploadedPath===null) throw new RuntimeException('Add a room photo before saving a new room type.');
    $pdo->beginTransaction();
    saveRoomType($pdo,$id,$input,authPost('revision'));
    $actor=authCurrentUser($pdo,true);
    if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$user['user_id']) throw new RuntimeException('Admin session is no longer valid.');
    $pdo->commit(); $_SESSION['room_type_feedback']='Room type saved.';
} catch(Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($uploadedPath!==null) unlink(__DIR__.'/../'.$uploadedPath);
    if (validAuthToken() && $id!==false && ($action??'')==='') {
        $draft=['key'=>$id===null?'new':(string)$id,'revision'=>substr(authPost('revision'),0,128)];
        foreach (['name'=>90,'category'=>32,'price'=>13,'fee'=>13,'included'=>5,'maximum'=>5] as $field=>$limit) {
            $draft[$field]=mb_substr(authPost($field),0,$limit);
        }
        $draft['features']=[];
        if (is_array($features)) {
            foreach (array_slice($features,0,500) as $feature) {
                if (is_string($feature) && ctype_digit($feature)) $draft['features'][]=(int)$feature;
            }
        }
        $draft['beds']=[];
        if (is_array($beds)) {
            foreach (array_slice($beds,0,500,true) as $bed=>$quantity) {
                if (is_int($bed) && is_string($quantity)) $draft['beds'][$bed]=substr($quantity,0,5);
            }
        }
        $draft['photo_selected']=($_FILES['room_image']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE;
        $_SESSION['room_type_draft']=$draft;
    }
    error_log('Room type save failed.');
    $_SESSION['room_type_feedback']=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to save room type. Refresh and try again.';
}
header('Location: room_types.php',true,303); exit;
