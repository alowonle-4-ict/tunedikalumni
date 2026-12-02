<?php
require_once dirname(__DIR__) . '/config/app.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    echo json_encode(['count' => 0]);
    exit;
}

$userId = (int)currentUserId();
$stmt   = getDB()->prepare(
    'SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0'
);
$stmt->execute([':uid' => $userId]);
$count = (int)$stmt->fetchColumn();

echo json_encode(['count' => $count]);
