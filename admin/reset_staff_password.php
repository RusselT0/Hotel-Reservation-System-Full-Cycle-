<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_users.php';
require_once __DIR__.'/../includes/reason_fields.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); exit; }
$id=filter_input(INPUT_POST,'user_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$version=filter_input(INPUT_POST,'version',FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
try {
    if (!validAuthToken() || !$id || $version===false || $version===null || authPost('confirmed')!=='1') throw new RuntimeException('Independently verify staff identity and confirm this password reset.');
    $reason=submittedReason('staff_reset','reason');
    $pdo->beginTransaction(); $actor=authCurrentUser($pdo,true);
    if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$user['user_id']) throw new RuntimeException('Your Admin session is no longer valid.');
    // Reconfirm the Admin's own credentials before this sensitive operation.
    $attempts=array_values(array_filter($_SESSION['staff_reset_reauth_attempts']??[],static fn($t)=>is_int($t)&&$t>time()-900));
    $_SESSION['staff_reset_reauth_attempts']=$attempts;
    if (count($attempts)>=5) throw new RuntimeException('Too many incorrect Admin password attempts. Wait 15 minutes before retrying.');
    $stmt=$pdo->prepare('SELECT password_Hash FROM users WHERE user_ID=?'); $stmt->execute([$actor['user_id']]); $adminHash=$stmt->fetchColumn();
    $adminPassword=authPost('admin_password');
    if (!is_string($adminHash) || $adminPassword==='' || strlen($adminPassword)>72 || strpos($adminPassword,"\0")!==false || !password_verify($adminPassword,$adminHash)) { $_SESSION['staff_reset_reauth_attempts'][]=time(); throw new RuntimeException('Your Admin password is incorrect.'); }
    unset($_SESSION['staff_reset_reauth_attempts']);
    $recipient=resetHousekeepingPassword($pdo,$id,(int)$actor['user_id'],$version,authPost('password'),authPost('confirm_password'),$reason);
    $pdo->commit(); $_SESSION['user_directory_feedback']='Staff password reset. The staff member must sign in again using the new password.';
    require_once __DIR__.'/../includes/hotel_mailer.php';
    if (!sendHotelEmail($recipient,'Staff password changed - Bella Vista Hotel','Your housekeeping account password was reset by hotel administration. Contact the hotel if you did not request this change.')) {
        $_SESSION['user_directory_feedback'].=' Email confirmation unavailable; password reset is saved.';
    }
} catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); error_log('Staff password reset failed.'); $_SESSION['user_directory_feedback']=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to reset password. No changes committed.'; if(validAuthToken()&&$id){$reason=authPost('reason')==='other'?trim(authPost('reason_other')):authPost('reason');$_SESSION['user_directory_draft']=['dialog'=>'password-'.$id,'version'=>$version,'reason'=>strlen($reason)<=500?$reason:''];} }
header('Location: users.php'.($id?'?search='.$id:''),true,303); exit;
