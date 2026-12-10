<?php
require_once __DIR__.'/phone_validation.php';

// Caller owns transaction; only the server-selected Housekeeping role may be created.
function createHousekeepingUser(PDO $pdo,string $first,string $last,string $email,string $phone,string $password,string $confirmation): int {
    if (!$pdo->inTransaction()) throw new LogicException('Account creation requires a transaction.');
    $first=trim($first); $last=trim($last); $email=strtolower(trim($email)); $phone=trim($phone);
    if ($first==='' || $last==='' || strlen($first)>80 || strlen($last)>80 || strlen($email)>190 || !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter valid names and email address.');
    if ($phone!=='' && !validHotelPhone($phone)) throw new RuntimeException('Enter a valid phone number or leave it blank.');
    if (strlen($password)<12 || strlen($password)>72 || strpos($password,"\0")!==false || !hash_equals($password,$confirmation)) throw new RuntimeException('Passwords must match and contain 12-72 bytes.');
    $stmt=$pdo->prepare('SELECT user_ID FROM users WHERE email_Address=?'); $stmt->execute([$email]);
    if ($stmt->fetchColumn()!==false) throw new RuntimeException('This email already belongs to a user record. Choose a different email.');
    $stmt=$pdo->prepare("INSERT INTO users (role_ID,account_Status_ID,first_Name,last_Name,email_Address,phone_Number,password_Hash)
        SELECT ur.role_ID,ast.account_Status_ID,?,?,?,?,? FROM user_role ur CROSS JOIN account_status ast
        WHERE ur.role_Name='Housekeeping' AND ur.is_Active=1 AND ast.account_Status_Name='Active' AND ast.is_Active=1");
    try { $stmt->execute([$first,$last,$email,$phone===''?null:$phone,password_hash($password,PASSWORD_DEFAULT)]); }
    catch(PDOException $e) { if (($e->errorInfo[1]??null)===1062) throw new RuntimeException('This email already belongs to a user record.'); throw $e; }
    if ($stmt->rowCount()!==1) throw new RuntimeException('Housekeeping account creation is unavailable.');
    return (int)$pdo->lastInsertId();
}

function adminUserFilters(PDO $pdo): array {
    return [
        'roles'=>$pdo->query('SELECT role_ID,role_Name FROM user_role ORDER BY role_Name')->fetchAll(),
        'statuses'=>$pdo->query('SELECT account_Status_ID,account_Status_Name,is_Active FROM account_status ORDER BY account_Status_Name')->fetchAll(),
    ];
}

function changeManagedAccountStatus(PDO $pdo,int $id,int $adminID,int $expectedVersion,string $target,string $reason): void {
    if (!$pdo->inTransaction()) throw new LogicException('Status management requires a transaction.');
    if ($id===$adminID || !in_array($target,['Active','Suspended','Disabled'],true)) throw new RuntimeException('This account status change is not allowed.');
    $reason=trim($reason);
    if ($reason==='' || strlen($reason)>500) throw new RuntimeException('Enter a reason of up to 500 bytes.');
    $stmt=$pdo->prepare("SELECT u.account_Status_ID,u.auth_Version,ur.role_Name,ur.is_Active AS role_active,ast.account_Status_Name
        FROM users u JOIN user_role ur USING(role_ID) JOIN account_status ast USING(account_Status_ID)
        WHERE u.user_ID=? AND u.deleted_At IS NULL AND u.password_Hash IS NOT NULL AND u.password_Hash<>'' AND ur.role_Name IN ('Housekeeping','Guest') FOR UPDATE");
    $stmt->execute([$id]); $row=$stmt->fetch();
    if (!$row) throw new RuntimeException('Only registered guest or housekeeping accounts can be managed here. Admin accounts are protected.');
    if ((int)$row['auth_Version']!==$expectedVersion) throw new RuntimeException('Account status changed. Refresh the directory.');
    if ($row['account_Status_Name']===$target) throw new RuntimeException('Select a different account status.');
    if ($target==='Active' && !(int)$row['role_active']) throw new RuntimeException('The assigned role is inactive.');
    if ($target!=='Active') {
        if ($row['role_Name']==='Housekeeping') {
            $stmt=$pdo->prepare("SELECT ht.task_ID FROM housekeeping_task ht JOIN housekeeping_status hs USING(housekeeping_Status_ID) WHERE ht.assigned_To=? AND ht.deleted_At IS NULL AND hs.housekeeping_Status_Name NOT IN ('Verified','Cancelled') LIMIT 1 FOR UPDATE");
        } else {
            $stmt=$pdo->prepare("SELECT b.booking_ID FROM booking b JOIN booking_status bs USING(booking_Status_ID) WHERE b.user_ID=? AND b.deleted_At IS NULL AND (bs.booking_Status_Name IN ('Pending Approval','Confirmed','Checked In','Cancellation Requested') OR (bs.booking_Status_Name='Pending Payment' AND (b.hold_Expires_At IS NULL OR b.hold_Expires_At>NOW()))) LIMIT 1 FOR UPDATE");
        }
        $stmt->execute([$id]);
        if ($stmt->fetchColumn()) throw new RuntimeException($row['role_Name']==='Housekeeping'?'Finish assigned housekeeping tasks before suspending or disabling this account.':'Resolve active or unresolved reservations before suspending or disabling this guest account.');
    }
    $stmt=$pdo->prepare('SELECT account_Status_ID FROM account_status WHERE account_Status_Name=? AND is_Active=1'); $stmt->execute([$target]); $statusID=$stmt->fetchColumn();
    if (!$statusID) throw new RuntimeException('Selected status is unavailable.');
    $stmt=$pdo->prepare('UPDATE users SET account_Status_ID=?,auth_Version=auth_Version+1 WHERE user_ID=?'); $stmt->execute([$statusID,$id]);
    if ($stmt->rowCount()!==1) throw new RuntimeException('Account status update failed.');
    $stmt=$pdo->prepare('UPDATE account_token SET revoked_At=NOW() WHERE user_ID=? AND used_At IS NULL AND revoked_At IS NULL'); $stmt->execute([$id]);
    $stmt=$pdo->prepare('INSERT INTO user_status_history (user_ID,changed_By,previous_Status_ID,new_Status_ID,reason) VALUES (?,?,?,?,?)'); $stmt->execute([$id,$adminID,$row['account_Status_ID'],$statusID,$reason]);
}

// Only a verified Admin may call this inside a transaction. Do not retain passwords.
function resetHousekeepingPassword(PDO $pdo,int $id,int $adminID,int $version,string $password,string $confirmation,string $reason): string {
    if (!$pdo->inTransaction()) throw new LogicException('Password reset requires a transaction.');
    if ($id===$adminID) throw new RuntimeException('Admin passwords cannot be reset here.');
    if (strlen($password)<12 || strlen($password)>72 || strpos($password,"\0")!==false || !hash_equals($password,$confirmation)) throw new RuntimeException('Passwords must match and contain 12-72 bytes.');
    $reason=trim($reason);
    if ($reason==='' || strlen($reason)>500) throw new RuntimeException('Enter a reset reason of up to 500 bytes.');
    $stmt=$pdo->prepare("SELECT u.auth_Version,u.password_Hash,u.email_Address FROM users u JOIN user_role ur USING(role_ID) JOIN account_status ast USING(account_Status_ID)
        WHERE u.user_ID=? AND u.deleted_At IS NULL AND ur.role_Name='Housekeeping' AND ur.is_Active=1 AND ast.account_Status_Name='Active' AND ast.is_Active=1 AND u.password_Hash IS NOT NULL AND u.password_Hash<>'' FOR UPDATE");
    $stmt->execute([$id]); $row=$stmt->fetch();
    if (!$row) throw new RuntimeException('Only active Housekeeping accounts can be reset here.');
    if ((int)$row['auth_Version']!==$version) throw new RuntimeException('Account details changed. Refresh the directory before resetting the password.');
    if (password_verify($password,$row['password_Hash'])) throw new RuntimeException('Choose a different password.');
    $stmt=$pdo->prepare('UPDATE users SET password_Hash=?,auth_Version=auth_Version+1 WHERE user_ID=?'); $stmt->execute([password_hash($password,PASSWORD_DEFAULT),$id]);
    if ($stmt->rowCount()!==1) throw new RuntimeException('Password update failed.');
    $stmt=$pdo->prepare('UPDATE account_token SET revoked_At=NOW() WHERE user_ID=? AND used_At IS NULL AND revoked_At IS NULL'); $stmt->execute([$id]);
    $stmt=$pdo->prepare('INSERT INTO staff_password_history (user_ID,reset_By,reason) VALUES (?,?,?)'); $stmt->execute([$id,$adminID,$reason]);
    return $row['email_Address'];
}

function staffProfileRevision(array $row): string {
    return hash('sha256',json_encode([(int)$row['user_ID'],$row['first_Name'],$row['last_Name'],$row['email_Address'],$row['phone_Number']]));
}

// One-request retry data; explicitly exclude all password fields.
function staffFormDraft(string $dialog): array {
    $draft=['dialog'=>$dialog];
    foreach (['first_name'=>80,'last_name'=>80,'email'=>190,'phone'=>25] as $field=>$max) {
        $value=authPost($field); $draft[$field]=strlen($value)<=$max?$value:'';
    }
    return $draft;
}

function updateHousekeepingProfile(PDO $pdo,int $id,string $revision,string $first,string $last,string $email,string $phone): void {
    if (!$pdo->inTransaction()) throw new LogicException('Profile editing requires a transaction.');
    $first=trim($first); $last=trim($last); $email=strtolower(trim($email)); $phone=trim($phone);
    if ($first==='' || $last==='' || strlen($first)>80 || strlen($last)>80 || strlen($email)>190 || !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter valid names and email address.');
    if ($phone!=='' && !validHotelPhone($phone)) throw new RuntimeException('Enter a valid phone number or leave it blank.');
    $stmt=$pdo->prepare("SELECT u.user_ID,u.first_Name,u.last_Name,u.email_Address,u.phone_Number FROM users u JOIN user_role ur USING(role_ID) WHERE u.user_ID=? AND u.deleted_At IS NULL AND ur.role_Name='Housekeeping' FOR UPDATE");
    $stmt->execute([$id]); $row=$stmt->fetch();
    if (!$row) throw new RuntimeException('Only existing Housekeeping profiles can be edited here.');
    if (!hash_equals(staffProfileRevision($row),$revision)) throw new RuntimeException('This profile changed. Refresh the directory before editing.');
    $stmt=$pdo->prepare('SELECT user_ID FROM users WHERE email_Address=? AND user_ID<>?'); $stmt->execute([$email,$id]);
    if ($stmt->fetchColumn()!==false) throw new RuntimeException('This email already belongs to another user record.');
    $stmt=$pdo->prepare('UPDATE users SET first_Name=?,last_Name=?,email_Address=?,phone_Number=? WHERE user_ID=?');
    try { $stmt->execute([$first,$last,$email,$phone===''?null:$phone,$id]); }
    catch(PDOException $e) { if ((int)($e->errorInfo[1]??0)===1062) throw new RuntimeException('This email already belongs to another user record.'); throw $e; }
    if (strcasecmp($email,$row['email_Address'])!==0) {
        $stmt=$pdo->prepare('UPDATE account_token SET revoked_At=NOW() WHERE user_ID=? AND used_At IS NULL AND revoked_At IS NULL');
        $stmt->execute([$id]);
    }
}

function adminUserDirectory(PDO $pdo,string $search,?int $role,?int $status,string $access,int $page=1): array {
    if (strlen($search)>190 || !in_array($access,['','registered','unregistered'],true)) throw new RuntimeException('Invalid user directory filter.');
    $from=' FROM users u JOIN user_role ur ON ur.role_ID=u.role_ID JOIN account_status ast ON ast.account_Status_ID=u.account_Status_ID WHERE u.deleted_At IS NULL';
    $params=[];
    if ($search!=='') {
        $like='%'.strtr($search,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        $from.=" AND (CONCAT_WS(' ',u.first_Name,u.last_Name) LIKE :name ESCAPE '!' OR u.email_Address LIKE :email ESCAPE '!' OR CAST(u.user_ID AS CHAR)=:uid)";
        $params=['name'=>$like,'email'=>$like,'uid'=>$search];
    }
    if ($role!==null) { $from.=' AND u.role_ID=:role'; $params['role']=$role; }
    if ($status!==null) { $from.=' AND u.account_Status_ID=:status'; $params['status']=$status; }
    if ($access==='registered') $from.=" AND u.password_Hash IS NOT NULL AND u.password_Hash<>''";
    if ($access==='unregistered') $from.=" AND ur.role_Name='Guest' AND u.password_Hash IS NULL";
    $stmt=$pdo->prepare('SELECT COUNT(*)'.$from); $stmt->execute($params); $total=(int)$stmt->fetchColumn();
    $size=20; $pages=max(1,(int)ceil($total/$size)); $page=max(1,min($page,$pages));
    $stmt=$pdo->prepare("SELECT u.user_ID,u.first_Name,u.last_Name,u.email_Address,u.phone_Number,u.created_At,u.auth_Version,ur.role_Name,ast.account_Status_Name,
        (u.password_Hash IS NOT NULL AND u.password_Hash<>'') AS registered,
        (ur.is_Active=1 AND ast.is_Active=1 AND ast.account_Status_Name='Active' AND u.password_Hash IS NOT NULL AND u.password_Hash<>'') AS can_sign_in,
        (SELECT COUNT(*) FROM booking b WHERE b.user_ID=u.user_ID AND b.deleted_At IS NULL) AS booking_count".$from.' ORDER BY u.created_At DESC,u.user_ID DESC LIMIT :limit OFFSET :offset');
    foreach ($params as $key=>$value) $stmt->bindValue(':'.$key,$value,is_int($value)?PDO::PARAM_INT:PDO::PARAM_STR);
    $stmt->bindValue(':limit',$size,PDO::PARAM_INT); $stmt->bindValue(':offset',($page-1)*$size,PDO::PARAM_INT); $stmt->execute();
    return ['rows'=>$stmt->fetchAll(PDO::FETCH_ASSOC),'total'=>$total,'page'=>$page,'pages'=>$pages];
}
