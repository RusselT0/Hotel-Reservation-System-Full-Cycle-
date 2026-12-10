<?php

require_once __DIR__.'/admin_guest_activation.php';
require_once __DIR__.'/hotel_mailer.php';

// The account row serializes public requests with manual issuance and redemption.
function requestGuestActivationEmail(PDO $pdo, string $email, string $purpose = 'Activation'): void {
    $condition=adminGuestTokenPasswordCondition($purpose);
    $roles=$purpose==='Activation'?"'Guest'":"'Guest','Housekeeping'";
    $label=$purpose==='Activation'?'activation':'password reset';
    $page=$purpose==='Activation'?'Activate Account':'Reset Password';
    if (strlen($email)>190 || !filter_var($email,FILTER_VALIDATE_EMAIL)) return;
    $pdo->beginTransaction();
    try {
        $stmt=$pdo->prepare("SELECT u.user_ID,u.email_Address FROM users u JOIN user_role r USING(role_ID)
            JOIN account_status s USING(account_Status_ID)
            WHERE u.email_Address=? AND u.deleted_At IS NULL AND $condition
            AND r.role_Name IN ($roles) AND r.is_Active=1 AND s.account_Status_Name='Active' AND s.is_Active=1
            FOR UPDATE");
        $stmt->execute([$email]);
        $guest=$stmt->fetch();
        if (!$guest) { $pdo->rollBack(); return; }
        $id=(int)$guest['user_ID'];
        $stmt=$pdo->prepare("SELECT COUNT(*) AS recent,COALESCE(MAX(created_At)>=DATE_SUB(NOW(),INTERVAL 60 SECOND),0) AS cooldown
            FROM account_token WHERE user_ID=? AND purpose=? AND delivery_Method='Email'
            AND created_At>=DATE_SUB(NOW(),INTERVAL 1 HOUR)");
        $stmt->execute([$id,$purpose]);
        $limits=$stmt->fetch();
        if ((int)$limits['recent']>=5 || (int)$limits['cooldown']===1) { $pdo->rollBack(); return; }
        $code=bin2hex(random_bytes(32));
        $stmt=$pdo->prepare("INSERT INTO account_token (user_ID,token_Hash,purpose,delivery_Method,issued_By,expires_At)
            VALUES (?,?,?,'Email',NULL,DATE_ADD(NOW(),INTERVAL ".GUEST_CODE_MINUTES." MINUTE))");
        $stmt->execute([$id,hash('sha256',$code),$purpose]);
        $tokenID=(int)$pdo->lastInsertId();
        $sent=sendHotelEmail($guest['email_Address'],ucfirst($label).' code - Bella Vista Hotel',
            "Your private $label code is:\n\n".$code."\n\nIt expires in ".GUEST_CODE_MINUTES." minutes. Enter it on $page with your registered email. If you did not request this code, disregard this message.");
        if ($sent) {
            $stmt=$pdo->prepare("UPDATE account_token SET revoked_At=NOW() WHERE user_ID=? AND purpose=?
                AND delivery_Method='Email' AND token_ID<>? AND used_At IS NULL AND revoked_At IS NULL");
            $stmt->execute([$id,$purpose,$tokenID]);
        } else {
            $pdo->prepare('UPDATE account_token SET revoked_At=NOW() WHERE token_ID=?')->execute([$tokenID]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

// Separate activation and reset eligibility; the calling page selects the purpose.
// Keep lock order consistent with issuance: guest first, then account tokens.
function redeemGuestActivation(PDO $pdo, string $email, string $code, string $password, string $purpose = 'Activation'): bool {
    $roles=$purpose==='Activation'?"'Guest'":"'Guest','Housekeeping'";
    $condition = match ($purpose) {
        'Activation' => 'password_Hash IS NULL',
        'Password Reset' => "password_Hash IS NOT NULL AND password_Hash <> ''",
        default => throw new InvalidArgumentException('Invalid token purpose.')
    };
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190 ||
        !preg_match('/\A[0-9a-f]{64}\z/', $code) || strlen($password) < 12 ||
        strlen($password) > 72 || strpos($password, "\0") !== false) {
        return false;
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT u.user_ID,u.password_Hash,r.role_Name FROM users u
            JOIN user_role r ON r.role_ID = u.role_ID
            JOIN account_status s ON s.account_Status_ID = u.account_Status_ID
            WHERE u.email_Address = ? AND u.deleted_At IS NULL AND $condition
              AND r.role_Name IN ($roles) AND r.is_Active = 1
              AND s.account_Status_Name = 'Active' AND s.is_Active = 1 FOR UPDATE");
        $stmt->execute([$email]);
        $account = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$account) {
            $pdo->rollBack();
            return false;
        }

        $guestID=(int)$account['user_ID'];
        $staff=$account['role_Name']==='Housekeeping';
        $manualAllowed=$staff?'0=1':'1=1';
        $stmt = $pdo->prepare("SELECT t.token_ID FROM account_token t
            LEFT JOIN users issuer ON issuer.user_ID = t.issued_By
            LEFT JOIN user_role ir ON ir.role_ID = issuer.role_ID
            LEFT JOIN account_status ist ON ist.account_Status_ID = issuer.account_Status_ID
            WHERE t.user_ID = ? AND t.token_Hash = ? AND t.purpose = ?
              AND t.used_At IS NULL AND t.revoked_At IS NULL AND t.expires_At > NOW()
              AND ((t.delivery_Method='Email' AND t.issued_By IS NULL)
                OR ($manualAllowed AND t.delivery_Method='Admin Assisted' AND issuer.deleted_At IS NULL AND issuer.password_Hash IS NOT NULL
                AND ir.role_Name='Admin' AND ir.is_Active=1 AND ist.account_Status_Name='Active' AND ist.is_Active=1)) FOR UPDATE");
        $stmt->execute([(int)$guestID, hash('sha256', $code), $purpose]);
        $tokenID = $stmt->fetchColumn();
        if (!$tokenID) {
            $pdo->rollBack();
            return false;
        }

        if ($staff && password_verify($password,$account['password_Hash'])) {
            $pdo->rollBack();
            return false;
        }
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET password_Hash = ?, auth_Version=auth_Version+1 WHERE user_ID = ? AND $condition AND deleted_At IS NULL");
        $stmt->execute([$passwordHash, (int)$guestID]);
        if ($stmt->rowCount() !== 1) throw new RuntimeException('Activation account changed.');

        $stmt = $pdo->prepare('UPDATE account_token SET used_At = NOW() WHERE token_ID = ? AND user_ID = ? AND used_At IS NULL AND revoked_At IS NULL AND expires_At > NOW()');
        $stmt->execute([(int)$tokenID, (int)$guestID]);
        if ($stmt->rowCount() !== 1) throw new RuntimeException('Activation token changed or expired.');

        $stmt = $pdo->prepare("UPDATE account_token SET revoked_At = NOW() WHERE user_ID = ? AND purpose = ? AND used_At IS NULL AND revoked_At IS NULL");
        $stmt->execute([(int)$guestID, $purpose]);
        if ($staff) {
            $stmt=$pdo->prepare('INSERT INTO staff_password_history (user_ID,reset_By,reason) VALUES (?,?,?)');
            $stmt->execute([$guestID,$guestID,'Self-service email password recovery']);
        }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
