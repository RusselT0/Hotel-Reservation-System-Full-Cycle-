<?php
require_once __DIR__.'/auth_session.php';
require_once __DIR__.'/room_availability.php';
require_once __DIR__.'/cancellation_policy.php';
require_once __DIR__.'/reservation_access.php';
require_once __DIR__.'/payment_methods.php';
require_once __DIR__.'/payment_evidence.php';

function findWalkinGuest(PDO $pdo,string $email): ?array {
    if (strlen($email)>190 || !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid email address.');
    $stmt=$pdo->prepare("SELECT u.first_Name,u.last_Name,u.phone_Number,u.deleted_At,ur.role_Name,ur.is_Active AS role_active,ast.account_Status_Name,ast.is_Active AS status_active FROM users u JOIN user_role ur USING(role_ID) JOIN account_status ast USING(account_Status_ID) WHERE u.email_Address=?");
    $stmt->execute([$email]);
    $row=$stmt->fetch();
    if (!$row) return null;
    if ($row['deleted_At']!==null || $row['role_Name']!=='Guest' || $row['account_Status_Name']!=='Active' || !$row['role_active'] || !$row['status_active']) throw new RuntimeException('This email cannot be used for a walk-in reservation.');
    return ['first'=>$row['first_Name'],'last'=>$row['last_Name'],'phone'=>$row['phone_Number']??''];
}

function createWalkin(PDO $pdo,int $adminID,int $roomID,int $guests,string $checkout,array $guest,int $methodID,string $amount,string $reference,string $shownDay,array $addons=[]): array {
    if (!$pdo->inTransaction()) throw new LogicException('Walk-in requires a transaction.');
    $tz=new DateTimeZone('Asia/Manila');
    $today=new DateTimeImmutable('today',$tz);
    $end=DateTimeImmutable::createFromFormat('!Y-m-d',$checkout,$tz);
    if ($shownDay!==$today->format('Y-m-d') || !$end || $end->format('Y-m-d')!==$checkout || $end<=$today || $guests<1) throw new RuntimeException('Select a checkout date after today and a valid guest count.');
    foreach(['first','last','email','phone'] as $field) $guest[$field]=trim($guest[$field]);
    if ($guest['first']==='' || $guest['last']==='' || mb_strlen($guest['first'])>80 || mb_strlen($guest['last'])>80 || strlen($guest['email'])>190 || !filter_var($guest['email'],FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter valid guest contact details.');
    if (!validHotelPhone($guest['phone'])) throw new RuntimeException('Enter a valid phone number, such as 09171234567 or +639171234567.');
    $settings=$pdo->query("SELECT setting_Key,setting_Value FROM hotel_setting WHERE setting_Key IN ('checkin_time','checkout_time','downpayment_percent')")->fetchAll(PDO::FETCH_KEY_PAIR);
    if (!preg_match('/\A\d{2}:\d{2}:\d{2}\z/',$settings['checkin_time']??'') || !preg_match('/\A\d{2}:\d{2}:\d{2}\z/',$settings['checkout_time']??'') || !is_numeric($settings['downpayment_percent']??null) || $settings['downpayment_percent']<=0 || $settings['downpayment_percent']>100) throw new RuntimeException('Hotel settings unavailable.');
    $start=$shownDay.' '.$settings['checkin_time']; $finish=$checkout.' '.$settings['checkout_time'];
    $stmt=$pdo->prepare('SELECT rt.* FROM room r JOIN room_type rt USING(room_Type_ID) WHERE r.room_ID=? AND r.deleted_At IS NULL AND rt.deleted_At IS NULL FOR UPDATE'); $stmt->execute([$roomID]); $room=$stmt->fetch();
    if (!$room || $guests>(int)$room['max_Guests'] || !roomReadyForBooking($pdo,$roomID,true)) throw new RuntimeException('Room unavailable or guest capacity exceeded.');
    $stmt=$pdo->prepare('SELECT br.booking_ID FROM booking_room br JOIN booking b USING(booking_ID) JOIN booking_status bs USING(booking_Status_ID) WHERE br.room_ID=? AND '.roomBlockingReservationSql().' AND b.checkin_Date<? AND '.roomBlockingCheckoutSql(true).'>? LIMIT 1 FOR UPDATE'); $stmt->execute([$roomID,$finish,$start]);
    if ($stmt->fetchColumn()) throw new RuntimeException('The room is reserved for the selected dates.');
    $nightly=paymentAmountCents($room['base_Price']); $fee=paymentAmountCents($room['extra_Person_Fee']);
    $total=$nightly*(int)$today->diff($end)->days+$fee*max(0,$guests-(int)$room['included_Guests']);
    $addonLines=[];
    $stmt=$pdo->prepare("SELECT a.addon_Price FROM addon a JOIN room_type_addon rta USING(addon_ID) JOIN room_type rt ON rt.room_Type_ID=rta.room_Type_ID WHERE a.addon_ID=? AND rta.room_Type_ID=? AND a.deleted_At IS NULL AND rta.deleted_At IS NULL AND a.facility_Scope IN ('Both',rt.facility_Category) FOR UPDATE");
    foreach($addons as $key=>$raw) {
        $addonID=filter_var($key,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $quantity=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>10]]);
        if (!$addonID || $quantity===false) throw new RuntimeException('Invalid add-on quantity.');
        if ($quantity===0) continue;
        $stmt->execute([$addonID,$room['room_Type_ID']]); $price=$stmt->fetchColumn();
        if ($price===false) throw new RuntimeException('An add-on is no longer available for this room type.');
        $total+=paymentAmountCents($price)*$quantity;
        $addonLines[]=[$addonID,$quantity,$price];
    }
    $deposit=(int)round($total*(float)$settings['downpayment_percent']/100);
    if (!preg_match('/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/',$amount) || $total<=0 || $deposit<=0 || $total!==paymentAmountCents($amount)) throw new RuntimeException('Confirm exact full simulated payment: PHP '.paymentDecimal($total).'.');
    $actor=authCurrentUser($pdo,true);
    if (!$actor || $actor['role']!=='Admin' || $actor['user_id']!==$adminID) throw new RuntimeException('Admin session no longer valid.');
    $stmt=$pdo->prepare('SELECT u.*,ur.role_Name,ur.is_Active AS role_active,ast.account_Status_Name,ast.is_Active AS status_active FROM users u JOIN user_role ur USING(role_ID) JOIN account_status ast USING(account_Status_ID) WHERE u.email_Address=? FOR UPDATE'); $stmt->execute([$guest['email']]); $existing=$stmt->fetch();
    if ($existing) {
        if ($existing['deleted_At']!==null || $existing['role_Name']!=='Guest' || $existing['account_Status_Name']!=='Active' || !$existing['role_active'] || !$existing['status_active'] || strcasecmp($existing['first_Name'],$guest['first'])!==0 || strcasecmp($existing['last_Name'],$guest['last'])!==0) throw new RuntimeException('Existing email requires matching active guest identity.');
        $guestID=(int)$existing['user_ID'];
        if ($guest['phone']!==($existing['phone_Number']??'')) {
            if (empty($guest['update_phone'])) throw new RuntimeException('Confirm the updated guest phone number before saving.');
            $pdo->prepare('UPDATE users SET phone_Number=? WHERE user_ID=?')->execute([$guest['phone'],$guestID]);
        }
        $key=$existing['password_Hash']===null?newReservationAccessKey():null;
    } else {
        $role=$pdo->query("SELECT role_ID FROM user_role WHERE role_Name='Guest' AND is_Active=1")->fetchColumn(); $active=$pdo->query("SELECT account_Status_ID FROM account_status WHERE account_Status_Name='Active' AND is_Active=1")->fetchColumn();
        if (!$role || !$active) throw new RuntimeException('Guest account settings unavailable.');
        $stmt=$pdo->prepare('INSERT INTO users (role_ID,account_Status_ID,first_Name,last_Name,email_Address,phone_Number) VALUES (?,?,?,?,?,?)'); $stmt->execute([$role,$active,$guest['first'],$guest['last'],$guest['email'],$guest['phone']]); $guestID=(int)$pdo->lastInsertId(); $key=newReservationAccessKey();
    }
    $stmt=$pdo->prepare('SELECT payment_Method_Name FROM payment_method WHERE payment_Method_ID=? AND is_Active=1'); $stmt->execute([$methodID]); $method=$stmt->fetchColumn();
    if ($method==='Cash') { if(trim($reference)!=='')throw new RuntimeException('Leave cash reference empty.'); $reference=null; }
    elseif (is_string($method)&&isOnlineReservationPayment($method)) { $reference=normalizedPaymentReference($reference); lockDigitalPaymentReferences($pdo); requireUnusedPaymentReference($pdo,$reference); }
    else throw new RuntimeException('Select a supported payment method.');
    $status=$pdo->query("SELECT booking_Status_ID FROM booking_status WHERE booking_Status_Name='Confirmed' AND is_Active=1 AND blocks_Availability=1")->fetchColumn();
    $paid=$pdo->query("SELECT payment_Status_ID FROM payment_status WHERE payment_Status_Name='Verified' AND is_Active=1 AND counts_As_Paid=1")->fetchColumn();
    $types=$pdo->query("SELECT payment_Type_Name,payment_Type_ID FROM payment_type WHERE is_Active=1 AND balance_Effect=1")->fetchAll(PDO::FETCH_KEY_PAIR);
    if (!$status || !$paid || !isset($types['Downpayment'],$types['Remaining Balance'])) throw new RuntimeException('Payment or booking status unavailable.');
    if ($shownDay!==(new DateTimeImmutable('today',$tz))->format('Y-m-d')) throw new RuntimeException('The date changed. Review again.');
    $code=newReservationReference();
    $stmt=$pdo->prepare('INSERT INTO booking (user_ID,booking_Status_ID,checkin_Date,checkout_Date,booking_Amount,required_Downpayment,deposit_Percent,reservation_Reference,guest_Access_Hash,refund_Deadline) VALUES (?,?,?,?,?,?,?,?,?,?)'); $stmt->execute([$guestID,$status,$start,$finish,paymentDecimal($total),paymentDecimal($deposit),$settings['downpayment_percent'],$code,$key===null?null:hash('sha256',$key),cancellationDeadline($start,cancellationPolicyDays($pdo))]); $id=(int)$pdo->lastInsertId();
    $stmt=$pdo->prepare('INSERT INTO booking_room (booking_ID,room_ID,num_Guest,nightly_Rate,extra_Guest_Fee,included_Guests_Snapshot) VALUES (?,?,?,?,?,?)'); $stmt->execute([$id,$roomID,$guests,$room['base_Price'],$room['extra_Person_Fee'],$room['included_Guests']]);
    $stmt=$pdo->prepare('INSERT INTO booking_addon (booking_ID,addon_ID,quantity,unit_Price) VALUES (?,?,?,?)');
    foreach($addonLines as $line) $stmt->execute([$id,...$line]);
    $stmt=$pdo->prepare('INSERT INTO payment (booking_ID,payment_Method_ID,processed_By,payment_Status_ID,payment_Type_ID,amount,reference_No,payment_Date) VALUES (?,?,?,?,?,?,?,NOW())');
    $stmt->execute([$id,$methodID,$adminID,$paid,$types['Downpayment'],paymentDecimal($deposit),$reference]); $depositID=(int)$pdo->lastInsertId();
    if ($total>$deposit) $stmt->execute([$id,$methodID,$adminID,$paid,$types['Remaining Balance'],paymentDecimal($total-$deposit),null]);
    $stmt=$pdo->prepare('INSERT INTO booking_log (booking_ID,user_ID,booking_Status_ID,action_Type,remarks) VALUES (?,?,?,?,?)'); $stmt->execute([$id,$adminID,$status,'Walk-in Created','Reception verified full simulated payment; downpayment and balance allocated from one transaction. Payment reference recorded on downpayment #'.$depositID.'.']);
    return ['id'=>$id,'reference'=>$code,'key'=>$key];
}
