<?php

function bedTypeRevision(array $bedType): string {
    return hash('sha256',json_encode([$bedType['bed_Type_Name'],$bedType['deleted_At']]));
}

function saveBedType(PDO $pdo,?int $id,string $action,string $name,string $revision): void {
    if (!$pdo->inTransaction()) throw new LogicException('Bed type changes require a transaction.');
    if (!in_array($action,['save','deactivate','restore'],true) || ($id===null && $action!=='save')) throw new RuntimeException('Invalid bed type action.');
    $bedType=null;
    if ($id!==null) {
        $stmt=$pdo->prepare('SELECT * FROM bed_type WHERE bed_Type_ID=? FOR UPDATE');
        $stmt->execute([$id]);
        $bedType=$stmt->fetch();
        if (!$bedType || !hash_equals(bedTypeRevision($bedType),$revision)) throw new RuntimeException('Bed type details changed. Refresh and try again.');
        if (($bedType['deleted_At']!==null)!==($action==='restore')) throw new RuntimeException('Bed type activation status changed. Refresh and try again.');
    }
    if ($action==='restore') {
        $pdo->prepare('UPDATE bed_type SET deleted_At=NULL WHERE bed_Type_ID=?')->execute([$id]);
        return;
    }
    if ($action==='save') {
        $name=trim($name);
        if ($name==='' || mb_strlen($name)>80) throw new RuntimeException('Enter a bed type name of 1 to 80 characters.');
        $stmt=$pdo->prepare('SELECT bed_Type_ID FROM bed_type WHERE bed_Type_Name=? AND bed_Type_ID<>?');
        $stmt->execute([$name,$id??0]);
        if ($stmt->fetchColumn()) throw new RuntimeException('This bed type already exists. Restore it if inactive.');
    }
    if ($id!==null && ($action==='deactivate' || $name!==$bedType['bed_Type_Name'])) {
        $stmt=$pdo->prepare('SELECT rt.room_Type_ID FROM room_type_bed_type rtf JOIN room_type rt USING(room_Type_ID) WHERE rtf.bed_Type_ID=? AND rtf.deleted_At IS NULL AND rt.deleted_At IS NULL LIMIT 1 FOR UPDATE');
        $stmt->execute([$id]);
        if ($stmt->fetchColumn()) throw new RuntimeException('Remove the bed type from all active room types first.');
    }
    if ($action==='deactivate') {
        $pdo->prepare('UPDATE bed_type SET deleted_At=NOW() WHERE bed_Type_ID=?')->execute([$id]);
    } elseif ($id===null) {
        $pdo->prepare('INSERT INTO bed_type (bed_Type_Name) VALUES (?)')->execute([$name]);
    } else {
        $pdo->prepare('UPDATE bed_type SET bed_Type_Name=? WHERE bed_Type_ID=?')->execute([$name,$id]);
    }
}
