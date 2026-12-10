<?php
require_once __DIR__.'/../includes/auth_session.php';
require_once __DIR__.'/../includes/database.php';
require_once __DIR__.'/../includes/admin_dashboard_stats.php';
$lastSeen=$_SESSION['auth_last_seen']??null;
authRequireRoles($pdo,['Admin']);
// Passive monitoring should not extend an idle administrator session.
if ($lastSeen!==null) $_SESSION['auth_last_seen']=$lastSeen;
session_write_close();
header('Content-Type: application/json; charset=utf-8');
try {
    echo json_encode(['items'=>adminAttentionStats($pdo)],JSON_THROW_ON_ERROR);
} catch(Throwable $e) {
    http_response_code(500);
    echo json_encode(['message'=>'Unable to refresh attention counts.']);
}
