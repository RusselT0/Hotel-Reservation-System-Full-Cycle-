<?php

function floorRevision(array $floor): string {
    return hash('sha256',json_encode([(int)$floor['floor_Number'],$floor['deleted_At']]));
}

function saveFloor(PDO $pdo,?int $id,string $action,string $number,string $revision): void {
    if (!$pdo->inTransaction()) throw new LogicException('Floor changes require a transaction.');
    if (!in_array($action,['save','deactivate','restore'],true) || ($id===null && $action!=='save')) throw new RuntimeException('Invalid floor action.');
    $floor=null;
    if ($id!==null) {
        $stmt=$pdo->prepare('SELECT * FROM floor WHERE floor_ID=? FOR UPDATE');
        $stmt->execute([$id]);
        $floor=$stmt->fetch();
        if (!$floor || !hash_equals(floorRevision($floor),$revision)) throw new RuntimeException('Floor details changed. Refresh and try again.');
        if (($floor['deleted_At']!==null)!==($action==='restore')) throw new RuntimeException('Floor activation status changed. Refresh and try again.');
    }
    if ($action==='restore') {
        $pdo->prepare('UPDATE floor SET deleted_At=NULL WHERE floor_ID=?')->execute([$id]);
        return;
    }
    if ($action==='save') {
        $number=filter_var($number,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000]]);
        if ($number===false) throw new RuntimeException('Enter a floor number from 1 to 1000.');
        $stmt=$pdo->prepare('SELECT floor_ID FROM floor WHERE floor_Number=? AND floor_ID<>?');
        $stmt->execute([$number,$id??0]);
        if ($stmt->fetchColumn()) throw new RuntimeException('This floor number already exists. Restore the existing floor if inactive.');
    }
    if ($id!==null && ($action==='deactivate' || (int)$floor['floor_Number']!==$number)) {
        $stmt=$pdo->prepare('SELECT room_ID FROM room WHERE floor_ID=? AND deleted_At IS NULL LIMIT 1 FOR UPDATE');
        $stmt->execute([$id]);
        if ($stmt->fetchColumn()) throw new RuntimeException('Reassign or deactivate all active rooms on this floor first.');
    }
    if ($action==='deactivate') {
        $pdo->prepare('UPDATE floor SET deleted_At=NOW() WHERE floor_ID=?')->execute([$id]);
    } elseif ($id===null) {
        $pdo->prepare('INSERT INTO floor (floor_Number) VALUES (?)')->execute([$number]);
    } else {
        $pdo->prepare('UPDATE floor SET floor_Number=? WHERE floor_ID=?')->execute([$number,$id]);
    }
}
