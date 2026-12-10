<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_users.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); exit; }
try {
    $id=filter_input(INPUT_POST,'user_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!validAuthToken() || !$id || authPost('confirmed')!=='1' || !isset($_POST['phone']) || !is_string($_POST['phone'])) throw new RuntimeException('Confirm the staff profile update.');
    $pdo->beginTransaction();
    $actor=authCurrentUser($pdo,true);
    if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$user['user_id']) throw new RuntimeException('Your Admin session is no longer valid.');
    updateHousekeepingProfile($pdo,$id,authPost('revision'),authPost('first_name'),authPost('last_name'),authPost('email'),authPost('phone'));
    $pdo->commit(); $_SESSION['user_directory_feedback']='Staff profile saved. If the email changed, the staff member must use the new email to sign in.';
} catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); error_log('Staff profile update failed.'); $_SESSION['user_directory_feedback']=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to update staff profile. No changes committed.'; if(validAuthToken() && $id) { $_SESSION['user_directory_draft']=staffFormDraft('staff-edit-'.$id)+['revision'=>substr(authPost('revision'),0,64)]; header('Location: users.php?search='.$id,true,303); exit; } }
header('Location: users.php',true,303); exit;
