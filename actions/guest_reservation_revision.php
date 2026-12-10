<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/reservation_access.php';
require_once __DIR__.'/../includes/guest_reservation_revision.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD']!=='GET') { http_response_code(405); exit; }
try {
    $user=authCurrentUser($pdo);
    $scope=$_GET['scope']??'';
    if ($scope==='dashboard') {
        if (!$user || $user['role']!=='Guest') { http_response_code(403); exit; }
        $revision=guestReservationRevision($pdo,$user['user_id']);
    } elseif ($scope==='receipt') {
        $session=$_SESSION['booking_success']??null;
        $id=filter_input(INPUT_GET,'booking_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$id || !is_array($session) || $id!==(int)($session['booking_id']??0)) { http_response_code(409); exit; }
        if ($user) {
            $stmt=$pdo->prepare('SELECT booking_ID FROM booking WHERE booking_ID=? AND user_ID=? AND deleted_At IS NULL');
            $stmt->execute([$id,$user['user_id']]);
            if ($user['role']!=='Guest' || !$stmt->fetchColumn()) { http_response_code(403); exit; }
        } elseif (!empty($session['requires_account']) || !is_string($session['recovered_access_hash']??null) || !recoveredReservationAccessValid($pdo,$id,$session)) { http_response_code(403); exit; }
        $revision=guestReservationRevision($pdo,$user['user_id']??null,$id);
    } else { http_response_code(400); exit; }
    echo json_encode(['revision'=>$revision],JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    error_log('Reservation revision unavailable.'); http_response_code(500);
}
