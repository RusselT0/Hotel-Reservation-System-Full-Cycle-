<?php
require_once __DIR__.'/auth_session.php';

function ownProfileRevision(array $user): string {
    return hash('sha256',json_encode([$user['user_id'],$user['first_name'],$user['last_name'],$user['phone_number']]));
}

function updateOwnAccount(PDO $pdo,string $action,array $input): void {
    if (!$pdo->inTransaction()) throw new LogicException('Account changes require a transaction.');
    if (!in_array($action,['profile','password'],true)) throw new RuntimeException('Invalid account action.');
    $user=authCurrentUser($pdo,true);
    if (!$user) throw new RuntimeException('Your session is no longer valid. Sign in again.');
    $id=$user['user_id'];
    $stmt=$pdo->prepare('SELECT password_Hash FROM users WHERE user_ID=? FOR UPDATE');
    $stmt->execute([$id]);
    $hash=$stmt->fetchColumn();
    $current=$input['current_password'];
    if (!is_string($hash) || strlen($current)>72 || strpos($current,"\0")!==false || !password_verify($current,$hash)) throw new RuntimeException('Enter your correct current password.');
    if ($action==='profile') {
        if (!hash_equals(ownProfileRevision($user),$input['revision'])) throw new RuntimeException('Your profile changed. Reload the account page before editing again.');
        $first=trim($input['first_name']); $last=trim($input['last_name']); $phone=trim($input['phone']);
        if ($first==='' || $last==='' || mb_strlen($first)>80 || mb_strlen($last)>80) throw new RuntimeException('Enter valid first and last names (up to 80 characters).');
        if (($phone!=='' || $user['role']==='Guest') && !validHotelPhone($phone)) throw new RuntimeException('Enter a valid phone number.');
        $pdo->prepare('UPDATE users SET first_Name=?,last_Name=?,phone_Number=? WHERE user_ID=?')->execute([$first,$last,$phone===''?null:$phone,$id]);
        return;
    }
    $password=$input['password'];
    if (strlen($password)<12 || strlen($password)>72 || strpos($password,"\0")!==false || !hash_equals($password,$input['confirm_password'])) throw new RuntimeException('Passwords must match and contain 12-72 bytes.');
    if (password_verify($password,$hash)) throw new RuntimeException('Choose a different password.');
    $pdo->prepare('UPDATE users SET password_Hash=?,auth_Version=auth_Version+1 WHERE user_ID=?')->execute([password_hash($password,PASSWORD_DEFAULT),$id]);
    $pdo->prepare('UPDATE account_token SET revoked_At=NOW() WHERE user_ID=? AND used_At IS NULL AND revoked_At IS NULL')->execute([$id]);
    if ($user['role']==='Housekeeping') {
        $pdo->prepare('INSERT INTO staff_password_history (user_ID,reset_By,reason) VALUES (?,?,?)')->execute([$id,$id,'Self-service password change']);
    }
}
