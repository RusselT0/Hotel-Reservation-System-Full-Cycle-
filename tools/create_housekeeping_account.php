<?php
// Local maintenance only. No public staff registration or default password.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function readStaffInput(string $label, bool $trim = true): string {
    echo $label;
    $line = fgets(STDIN);
    if ($line === false) throw new RuntimeException('Input ended.');
    return $trim ? trim($line) : rtrim($line,"\r\n");
}

try {
    $first = readStaffInput('First name: ');
    $last = readStaffInput('Last name: ');
    $email = strtolower(readStaffInput('Email: '));
    if ($first==='' || $last==='' || strlen($first)>80 || strlen($last)>80 || strlen($email)>190 || !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter valid names and a unique email.');
    $password = readStaffInput('Password (12-72 bytes; visible in this terminal): ',false);
    $confirmation = readStaffInput('Confirm password: ',false);
    if (strlen($password)<12 || strlen($password)>72 || strpos($password,"\0")!==false || !hash_equals($password,$confirmation)) throw new RuntimeException('Passwords must match and contain 12-72 bytes.');
    if (readStaffInput('Type CREATE to create this Housekeeping account: ')!=='CREATE') { echo "Cancelled.\n"; exit; }
    require_once __DIR__ . '/../includes/database.php';
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("INSERT INTO users (role_ID,account_Status_ID,first_Name,last_Name,email_Address,password_Hash)
        SELECT ur.role_ID,ast.account_Status_ID,?,?,?,? FROM user_role ur CROSS JOIN account_status ast
        WHERE ur.role_Name='Housekeeping' AND ur.is_Active=1 AND ast.account_Status_Name='Active' AND ast.is_Active=1");
    $stmt->execute([$first,$last,$email,password_hash($password,PASSWORD_DEFAULT)]);
    if ($stmt->rowCount()!==1) throw new RuntimeException('Housekeeping role or Active account status is unavailable.');
    $pdo->commit();
    echo "Housekeeping account created. Sign in using the email and password you entered.\n";
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    $message = $e instanceof RuntimeException && !($e instanceof PDOException) ? $e->getMessage() : 'Unable to create account. Confirm the email is not already in use.';
    fwrite(STDERR,$message." No account was created.\n");
    exit(1);
} finally {
    unset($password,$confirmation);
}
