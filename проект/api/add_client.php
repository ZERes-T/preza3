<?php
require_once '../db_connect.php';
require_once __DIR__ . '/../includes/queue_helpers.php';
require_once __DIR__ . '/../includes/notification_service.php';
header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);
$name = trim($data['name'] ?? '');
$queue_id = $data['queue_id'] ?? null;
$email = isset($data['email']) ? trim($data['email']) : '';
$phone = isset($data['phone']) ? trim($data['phone']) : '';

if (!$name || !$queue_id) {
    echo json_encode(['success' => false, 'error' => 'Данные не получены']);
    exit;
}

if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'error' => 'Некорректный email']);
    exit;
}

try {
    $ticket = createQueueTicket($db, (int)$queue_id, $name, $phone, $email);

    if ($email !== '') {
        try {
            $meta = requireQueueMeta($db, (int)$queue_id);
            sendQueueTicketNotification($ticket, $meta ?? [], $email, $name);
        } catch (Throwable $e) {
            // Логируем при необходимости, но не прерываем процесс
        }
    }

    echo json_encode(['success' => true, 'ticket' => $ticket]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
