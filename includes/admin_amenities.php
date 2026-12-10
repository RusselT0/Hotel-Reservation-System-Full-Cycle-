<?php

function amenityRevision(array $amenity): string {
    return hash('sha256',json_encode([$amenity['feature_Name'],$amenity['facility_Scope'],$amenity['deleted_At']]));
}

function saveAmenity(PDO $pdo,?int $id,string $action,string $name,string $scope,string $revision): void {
    if (!$pdo->inTransaction()) throw new LogicException('Amenity changes require a transaction.');
    if (!in_array($action,['save','deactivate','restore'],true) || ($id===null && $action!=='save')) throw new RuntimeException('Invalid amenity action.');
    $amenity=null;
    if ($id!==null) {
        $stmt=$pdo->prepare('SELECT * FROM feature WHERE feature_ID=? FOR UPDATE');
        $stmt->execute([$id]);
        $amenity=$stmt->fetch();
        if (!$amenity || !hash_equals(amenityRevision($amenity),$revision)) throw new RuntimeException('Amenity details changed. Refresh and try again.');
        if (($amenity['deleted_At']!==null)!==($action==='restore')) throw new RuntimeException('Amenity activation status changed. Refresh and try again.');
    }
    if ($action==='restore') {
        $pdo->prepare('UPDATE feature SET deleted_At=NULL WHERE feature_ID=?')->execute([$id]);
        return;
    }
    if ($action==='save') {
        $name=trim($name);
        if ($name==='' || mb_strlen($name)>100) throw new RuntimeException('Enter an amenity name of 1 to 100 characters.');
        if (!in_array($scope,['Both','Accommodation','Event Facility'],true)) throw new RuntimeException('Select a valid facility category.');
        $stmt=$pdo->prepare('SELECT feature_ID FROM feature WHERE feature_Name=? AND feature_ID<>?');
        $stmt->execute([$name,$id??0]);
        if ($stmt->fetchColumn()) throw new RuntimeException('This amenity already exists. Restore it if inactive.');
    }
    if ($id!==null && ($action==='deactivate' || $name!==$amenity['feature_Name'] || $scope!==$amenity['facility_Scope'])) {
        $stmt=$pdo->prepare('SELECT rt.room_Type_ID FROM room_type_feature rtf JOIN room_type rt USING(room_Type_ID) WHERE rtf.feature_ID=? AND rtf.deleted_At IS NULL AND rt.deleted_At IS NULL LIMIT 1 FOR UPDATE');
        $stmt->execute([$id]);
        if ($stmt->fetchColumn()) throw new RuntimeException('Remove the amenity from all active room types first.');
    }
    if ($id!==null && $action==='save' && $scope!==$amenity['facility_Scope'] && $scope!=='Both') {
        $stmt=$pdo->prepare('SELECT rt.room_Type_ID FROM room_type_feature rtf JOIN room_type rt USING(room_Type_ID) WHERE rtf.feature_ID=? AND rtf.deleted_At IS NULL AND rt.facility_Category<>? LIMIT 1 FOR UPDATE');
        $stmt->execute([$id,$scope]);
        if ($stmt->fetchColumn()) throw new RuntimeException('Remove incompatible room type assignments before changing the category.');
    }
    if ($action==='deactivate') {
        $pdo->prepare('UPDATE feature SET deleted_At=NOW() WHERE feature_ID=?')->execute([$id]);
    } elseif ($id===null) {
        $pdo->prepare('INSERT INTO feature (feature_Name,facility_Scope) VALUES (?,?)')->execute([$name,$scope]);
    } else {
        $pdo->prepare('UPDATE feature SET feature_Name=?,facility_Scope=? WHERE feature_ID=?')->execute([$name,$scope,$id]);
    }
}
