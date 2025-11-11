<?php
require_once '../db_connect.php';
require_once __DIR__ . '/../includes/queue_helpers.php';
require_once __DIR__ . '/../includes/notification_service.php';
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

try {
    $contact = fetchQueueUserContact($db, (int)$client_id);
    if ($contact) {
        sendQueueStatusNotification($contact, 'served');
    }
} catch (Throwable $e) {
    // Игнорируем ошибки почтового уведомления
}

echo json_encode(['success' => true]);
?>
