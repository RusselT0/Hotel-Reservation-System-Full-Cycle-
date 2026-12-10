<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_users.php';
$user=authRequireRoles($pdo,['Admin'],'../pages/login.php','../pages/auth_account.php');
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); exit; }
try {
    if (!validAuthToken() || authPost('confirmed')!=='1') throw new RuntimeException('Confirm creation of the staff account.');
    $pdo->beginTransaction();
    $actor=authCurrentUser($pdo,true);
    if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$user['user_id']) throw new RuntimeException('Your Admin session is no longer valid.');
    createHousekeepingUser($pdo,authPost('first_name'),authPost('last_name'),authPost('email'),authPost('phone'),authPost('password'),authPost('confirm_password'));
    $pdo->commit(); $_SESSION['user_directory_feedback']='Housekeeping account created successfully. Share the sign-in details privately with the staff member.';
} catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); error_log('Staff account creation failed.'); $_SESSION['user_directory_feedback']=$e instanceof RuntimeException && !($e instanceof PDOException)?$e->getMessage():'Unable to create staff account. No account was created.'; if(validAuthToken()) $_SESSION['user_directory_draft']=staffFormDraft('staff-create'); }
header('Location: users.php',true,303); exit;
