<?php
require_once __DIR__.'/room_availability.php';
require_once __DIR__.'/room_type_image.php';

function roomTypeMetadata(PDO $pdo, int $id, bool $lock=false): array {
    $suffix=$lock?' FOR UPDATE':'';
    $stmt=$pdo->prepare('SELECT feature_ID FROM room_type_feature WHERE room_Type_ID=? AND deleted_At IS NULL ORDER BY feature_ID'.$suffix);
    $stmt->execute([$id]);
    $features=array_map('intval',$stmt->fetchAll(PDO::FETCH_COLUMN));
    $stmt=$pdo->prepare('SELECT bed_Type_ID,num_Beds FROM room_type_bed_type WHERE room_Type_ID=? AND deleted_At IS NULL ORDER BY bed_Type_ID'.$suffix);
    $stmt->execute([$id]);
    return ['features'=>$features,'beds'=>array_map('intval',$stmt->fetchAll(PDO::FETCH_KEY_PAIR))];
}

function roomTypeRevision(array $type, array $metadata): string {
    return hash('sha256',json_encode([$type['room_Type'],$type['facility_Category'],(string)$type['base_Price'],(int)$type['included_Guests'],(int)$type['max_Guests'],(string)$type['extra_Person_Fee'],$metadata,$type['image_Path']??null,$type['deleted_At']??null]));
}

function saveRoomType(PDO $pdo, ?int $id, array $input, string $revision): void {
    if (!$pdo->inTransaction()) throw new LogicException('Room type changes require a transaction.');
    $name=trim($input['name']);
    $category=$input['category']??'';
    if (!in_array($category,['Accommodation','Event Facility'],true)) throw new RuntimeException('Select a facility category.');
    $price=trim($input['price']); $fee=trim($input['fee']);
    $included=filter_var($input['included'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>10000]]);
    $maximum=filter_var($input['maximum'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>10000]]);
    if ($name==='' || mb_strlen($name)>90 || !$included || !$maximum || $maximum<$included) throw new RuntimeException('Enter a valid name and capacity. Maximum guests must be at least the included guests.');
    foreach ([$price,$fee] as $amount) if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D',$amount)) throw new RuntimeException('Use valid nonnegative peso amounts with up to two decimal places.');
    if ((float)$price<=0) throw new RuntimeException('Nightly price must be greater than zero.');
    $featureScopes=$pdo->query('SELECT feature_ID,facility_Scope FROM feature WHERE deleted_At IS NULL FOR UPDATE')->fetchAll(PDO::FETCH_KEY_PAIR);
    $bedIDs=array_map('intval',$pdo->query('SELECT bed_Type_ID FROM bed_type WHERE deleted_At IS NULL FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN));
    $features=[]; $beds=[];
    foreach ($input['features'] as $value) {
        $feature=filter_var($value,FILTER_VALIDATE_INT);
        if ($feature===false || !isset($featureScopes[$feature])) throw new RuntimeException('Select valid amenities.');
        $features[]=$feature;
    }
    $features=array_values(array_unique($features)); sort($features);
    foreach ($input['beds'] as $key=>$value) {
        $bed=filter_var($key,FILTER_VALIDATE_INT);
        $quantity=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>10000]]);
        if (!in_array($bed,$bedIDs,true) || $quantity===false) throw new RuntimeException('Enter valid bed quantities.');
        if ($quantity>0) $beds[$bed]=$quantity;
    }
    if ($category==='Event Facility' && $beds) throw new RuntimeException('Event facilities cannot have bed configurations.');
    if ($category==='Accommodation' && !$beds) throw new RuntimeException('Specify at least one bed for an accommodation.');
    ksort($beds); $metadata=['features'=>$features,'beds'=>$beds];
    $current=null; $old=['features'=>[],'beds'=>[]];
    if ($id!==null) {
        $stmt=$pdo->prepare('SELECT * FROM room_type WHERE room_Type_ID=? AND deleted_At IS NULL FOR UPDATE'); $stmt->execute([$id]); $current=$stmt->fetch();
        $old=roomTypeMetadata($pdo,$id,true);
        if (!$current || roomTypeRevision($current,$old)!==$revision) throw new RuntimeException('Room type changed. Refresh and try again.');
        if ($name!==$current['room_Type'] || $category!==$current['facility_Category']) {
            $stmt=$pdo->prepare('SELECT br.booking_ID FROM room r JOIN booking_room br USING(room_ID) WHERE r.room_Type_ID=? LIMIT 1'); $stmt->execute([$id]);
            if ($stmt->fetchColumn()) throw new RuntimeException('Room type name and category are used in reservation history and cannot be changed. Create a new type instead.');
        }
        if ($category!==$current['facility_Category']) {
            $stmt=$pdo->prepare("SELECT a.addon_Name FROM room_type_addon rta JOIN addon a USING(addon_ID) WHERE rta.room_Type_ID=? AND rta.deleted_At IS NULL AND a.facility_Scope NOT IN ('Both',?) LIMIT 1 FOR UPDATE");
            $stmt->execute([$id,$category]);
            if ($stmt->fetchColumn()) throw new RuntimeException('Remove incompatible add-on assignments before changing the facility category.');
        }
        if ($old!==$metadata || (int)$current['included_Guests']!==$included || (int)$current['max_Guests']!==$maximum) {
            $stmt=$pdo->prepare('SELECT br.booking_ID FROM room r JOIN booking_room br USING(room_ID) JOIN booking b USING(booking_ID) JOIN booking_status bs USING(booking_Status_ID) WHERE r.room_Type_ID=? AND ('.roomBlockingReservationSql().') LIMIT 1 FOR UPDATE'); $stmt->execute([$id]);
            if ($stmt->fetchColumn()) throw new RuntimeException('Resolve active reservations before changing capacity or room amenities and beds. Pricing can still be updated.');
        }
    }
    foreach ($features as $feature) {
        $existing=$current && $current['facility_Category']===$category && in_array($feature,$old['features'],true);
        if ($featureScopes[$feature]!=='Both' && $featureScopes[$feature]!==$category && !$existing) throw new RuntimeException('Select amenities compatible with the facility category.');
    }
    $stmt=$pdo->prepare('SELECT room_Type_ID FROM room_type WHERE room_Type=? AND room_Type_ID<>?'); $stmt->execute([$name,$id??0]);
    if ($stmt->fetchColumn()) throw new RuntimeException('That room type name already exists.');
    if ($id===null) {
        $stmt=$pdo->prepare('INSERT INTO room_type (room_Type,facility_Category,base_Price,included_Guests,max_Guests,extra_Person_Fee,image_Path) VALUES (?,?,?,?,?,?,?)'); $stmt->execute([$name,$category,$price,$included,$maximum,$fee,$input['image_path']??null]); $id=(int)$pdo->lastInsertId();
    } else {
        $stmt=$pdo->prepare('UPDATE room_type SET room_Type=?,facility_Category=?,base_Price=?,included_Guests=?,max_Guests=?,extra_Person_Fee=?,image_Path=COALESCE(?,image_Path) WHERE room_Type_ID=?'); $stmt->execute([$name,$category,$price,$included,$maximum,$fee,$input['image_path']??null,$id]);
        if ($old===$metadata) return;
    }
    $stmt=$pdo->prepare('UPDATE room_type_feature SET deleted_At=NOW() WHERE room_Type_ID=? AND deleted_At IS NULL'); $stmt->execute([$id]);
    $stmt=$pdo->prepare('INSERT INTO room_type_feature (room_Type_ID,feature_ID) VALUES (?,?) ON DUPLICATE KEY UPDATE deleted_At=NULL');
    foreach ($features as $feature) $stmt->execute([$id,$feature]);
    $stmt=$pdo->prepare('UPDATE room_type_bed_type SET deleted_At=NOW() WHERE room_Type_ID=? AND deleted_At IS NULL'); $stmt->execute([$id]);
    $stmt=$pdo->prepare('INSERT INTO room_type_bed_type (room_Type_ID,bed_Type_ID,num_Beds) VALUES (?,?,?) ON DUPLICATE KEY UPDATE num_Beds=VALUES(num_Beds),deleted_At=NULL');
    foreach ($beds as $bed=>$quantity) $stmt->execute([$id,$bed,$quantity]);
}

function changeRoomTypeAvailability(PDO $pdo,int $id,string $action,string $revision): void {
    if (!$pdo->inTransaction()) throw new LogicException('Room type changes require a transaction.');
    if (!in_array($action,['deactivate','restore'],true)) throw new RuntimeException('Select a valid room type action.');
    $stmt=$pdo->prepare('SELECT * FROM room_type WHERE room_Type_ID=? FOR UPDATE');
    $stmt->execute([$id]);
    $type=$stmt->fetch();
    if (!$type || !hash_equals(roomTypeRevision($type,roomTypeMetadata($pdo,$id,true)),$revision)) throw new RuntimeException('Room type changed. Refresh and try again.');
    if (($type['deleted_At']!==null)!==($action==='restore')) throw new RuntimeException('Room type activation status changed. Refresh and try again.');
    if ($action==='deactivate') {
        $stmt=$pdo->prepare('SELECT room_ID FROM room WHERE room_Type_ID=? AND deleted_At IS NULL LIMIT 1 FOR UPDATE');
        $stmt->execute([$id]);
        if ($stmt->fetchColumn()) throw new RuntimeException('Deactivate all assigned active rooms first.');
        $pdo->prepare('UPDATE room_type SET deleted_At=NOW() WHERE room_Type_ID=?')->execute([$id]);
    } else {
        $stmt=$pdo->prepare('SELECT rtf.feature_ID FROM room_type_feature rtf JOIN feature f USING(feature_ID) WHERE rtf.room_Type_ID=? AND rtf.deleted_At IS NULL AND f.deleted_At IS NOT NULL LIMIT 1 FOR UPDATE');
        $stmt->execute([$id]);
        if ($stmt->fetchColumn()) throw new RuntimeException('Restore the assigned inactive amenities first.');
        $stmt=$pdo->prepare('SELECT rtb.bed_Type_ID FROM room_type_bed_type rtb JOIN bed_type bt USING(bed_Type_ID) WHERE rtb.room_Type_ID=? AND rtb.deleted_At IS NULL AND bt.deleted_At IS NOT NULL LIMIT 1 FOR UPDATE');
        $stmt->execute([$id]);
        if ($stmt->fetchColumn()) throw new RuntimeException('Restore the assigned inactive bed types first.');
        $stmt=$pdo->prepare("SELECT a.addon_ID FROM room_type_addon rta JOIN addon a USING(addon_ID) WHERE rta.room_Type_ID=? AND rta.deleted_At IS NULL AND a.deleted_At IS NULL AND a.facility_Scope NOT IN ('Both',?) LIMIT 1 FOR UPDATE");
        $stmt->execute([$id,$type['facility_Category']]);
        if ($stmt->fetchColumn()) throw new RuntimeException('Resolve incompatible add-on assignments before restoring.');
        $pdo->prepare('UPDATE room_type SET deleted_At=NULL WHERE room_Type_ID=?')->execute([$id]);
    }
}
