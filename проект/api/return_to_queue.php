<?php
session_start();
require_once '../db_connect.php';
require_once __DIR__ . '/../includes/queue_helpers.php';
require_once __DIR__ . '/../includes/notification_service.php';
header('Content-Type: application/json');

$data = json_decode(file_get_contents("php://input"), true);

$client_id = $data['client_id'] ?? null;
$queue_id = $data['queue_id'] ?? null;
$position_number = $data['position_number'] ?? null;

if (!$client_id || !$queue_id || !$position_number) {
    echo json_encode(['success' => false, 'error' => 'Недостаточно данных']);
    exit;
}

try {
    // Получаем максимальный queue_number в этой очереди
    $stmt = $db->prepare("SELECT MAX(queue_number) AS max_number FROM queue_users WHERE queue_id = ?");
    $stmt->execute([$queue_id]);
    $max_number = (int)($stmt->fetch()['max_number'] ?? 0);

    // Определим, после какого номера ставить клиента (через 3 позиции)
    $return_after = str_pad($max_number, 3, '0', STR_PAD_LEFT);

    // Получаем текущие данные клиента
    $stmt = $db->prepare("SELECT queue_number, queue_letter FROM queue_users WHERE id = ?");
    $stmt->execute([$client_id]);
    $client = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$client) {
        echo json_encode(['success' => false, 'error' => 'Клиент не найден']);
        exit;
    }

    $queue_number = $client['queue_number'];
    $queue_letter = $client['queue_letter'] ?? null;

    // Обновляем клиента
    $stmt = $db->prepare("
        UPDATE queue_users 
        SET 
            status = 'return',
            called_by_worker = NULL,
            return_after_position = ? 
        WHERE id = ?
    ");
    $stmt->execute([$return_after, $client_id]);

    // Формируем полный код (на всякий случай)
    if ($queue_letter === null || $queue_letter === '') {
        try {
            $queue_letter = requireQueueMeta($db, (int)$queue_id)['letter'] ?? 'Q';
        } catch (Throwable $e) {
            $queue_letter = 'Q';
        }
    }

    $full_code = $queue_letter . str_pad($queue_number, 3, '0', STR_PAD_LEFT);

    try {
        $contact = fetchQueueUserContact($db, (int)$client_id);
        if ($contact) {
            sendQueueStatusNotification($contact, 'returned', ['return_after' => $return_after]);
        }
    } catch (Throwable $e) {
        // Почтовые ошибки игнорируем
    }

    echo json_encode([
        'success' => true,
        'message' => '✅ Клиент возвращён в очередь',
        'full_code' => $full_code,
        'return_after' => $return_after
    ]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => 'Ошибка: ' . $e->getMessage()]);
}
