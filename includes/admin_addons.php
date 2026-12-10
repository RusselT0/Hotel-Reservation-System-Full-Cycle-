<?php

function addonTypeIDs(PDO $pdo,int $id,bool $lock=false): array {
    $stmt=$pdo->prepare('SELECT room_Type_ID FROM room_type_addon WHERE addon_ID=? AND deleted_At IS NULL ORDER BY room_Type_ID'.($lock?' FOR UPDATE':''));
    $stmt->execute([$id]); return array_map('intval',$stmt->fetchAll(PDO::FETCH_COLUMN));
}

function addonRevision(array $addon,array $types): string {
    return hash('sha256',json_encode([$addon['addon_Name'],(string)$addon['addon_Price'],$addon['deleted_At'],$addon['addon_Description']??null,$addon['facility_Scope'],$types]));
}

function saveAddon(PDO $pdo,?int $id,string $name,string $price,bool $active,array $types,string $revision,?string $description=null,string $scope='Both'): void {
    if (!$pdo->inTransaction()) throw new LogicException('Add-on changes require a transaction.');
    $name=trim($name); $price=trim($price); $description=$description===null?null:trim($description); if ($description!==null && mb_strlen($description)>1000) throw new RuntimeException('Description must be up to 1000 characters.');
    if ($name==='' || mb_strlen($name)>100 || !preg_match('/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/',$price)) throw new RuntimeException('Enter a valid add-on name and nonnegative price.');
    if (!in_array($scope,['Both','Accommodation','Event Facility'],true)) throw new RuntimeException('Select the facility category for this add-on.');
    $allowed=$pdo->query('SELECT room_Type_ID,facility_Category FROM room_type WHERE deleted_At IS NULL ORDER BY room_Type_ID FOR UPDATE')->fetchAll(PDO::FETCH_KEY_PAIR);
    $selected=[];
    foreach($types as $value) {
        $type=filter_var($value,FILTER_VALIDATE_INT);
        if ($type===false || !isset($allowed[$type])) throw new RuntimeException('Select valid room types.');
        if ($scope!=='Both' && $allowed[$type]!==$scope) throw new RuntimeException('Select room types compatible with the add-on category.');
        $selected[]=$type;
    }
    $selected=array_values(array_unique($selected)); sort($selected);
    if ($active && !$selected) throw new RuntimeException('Assign at least one room type to an active add-on.');
    if ($id!==null) {
        $stmt=$pdo->prepare('SELECT * FROM addon WHERE addon_ID=? FOR UPDATE'); $stmt->execute([$id]); $current=$stmt->fetch();
        if (!$current || addonRevision($current,addonTypeIDs($pdo,$id,true))!==$revision) throw new RuntimeException('Add-on changed. Refresh and review again.');
        if ($name!==$current['addon_Name']) {
            $stmt=$pdo->prepare('SELECT booking_ID FROM booking_addon WHERE addon_ID=? LIMIT 1'); $stmt->execute([$id]);
            if ($stmt->fetchColumn()) throw new RuntimeException('This add-on name is referenced by reservation history. Create a new add-on to offer a different service.');
        }
    }
    $stmt=$pdo->prepare('SELECT addon_ID FROM addon WHERE addon_Name=? AND addon_ID<>?'); $stmt->execute([$name,$id??0]);
    if ($stmt->fetchColumn()) throw new RuntimeException('An add-on with that name already exists.');
    if ($id===null) {
        $stmt=$pdo->prepare('INSERT INTO addon (addon_Name,addon_Price,addon_Description,facility_Scope,deleted_At) VALUES (?,?,?,?,'.($active?'NULL':'NOW()').')'); $stmt->execute([$name,$price,$description,$scope]); $id=(int)$pdo->lastInsertId();
    } else {
        $stmt=$pdo->prepare('UPDATE addon SET addon_Name=?,addon_Price=?,addon_Description=COALESCE(?,addon_Description),facility_Scope=?,deleted_At='.($active?'NULL':'COALESCE(deleted_At,NOW())').' WHERE addon_ID=?'); $stmt->execute([$name,$price,$description,$scope,$id]);
    }
    $stmt=$pdo->prepare('UPDATE room_type_addon SET deleted_At=NOW() WHERE addon_ID=? AND deleted_At IS NULL'); $stmt->execute([$id]);
    $stmt=$pdo->prepare('INSERT INTO room_type_addon (room_Type_ID,addon_ID) VALUES (?,?) ON DUPLICATE KEY UPDATE deleted_At=NULL');
    foreach($selected as $type) $stmt->execute([$type,$id]);
}
