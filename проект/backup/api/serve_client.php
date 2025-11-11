<?php
require_once '../db_connect.php';
session_start();

$client_id = $_POST['client_id'] ?? null;
$worker_id = $_SESSION['user_id'] ?? null;

if (!$client_id || !$worker_id) {
    echo json_encode(['success' => false, 'error' => 'Недостаточно данных']);
    exit;
}

// Завершаем обслуживание клиента (ставим статус "served")
$updateClient = $db->prepare("UPDATE queue_users SET status = 'served' WHERE id = ? AND called_by_worker = ?");
$updateClient->execute([$client_id, $worker_id]);

echo json_encode(['success' => true]);
?>
