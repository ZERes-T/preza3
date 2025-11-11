<?php
session_start();
require_once '../db_connect.php';
require_once __DIR__ . '/../includes/queue_helpers.php';
require_once __DIR__ . '/../includes/notification_service.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Неверный метод запроса']);
    exit;
}

$client_id = $_POST['client_id'] ?? null;
$new_queue_id = $_POST['new_queue_id'] ?? null;

if (!$client_id || !$new_queue_id) {
    echo json_encode(['success' => false, 'error' => 'Отсутствуют параметры']);
    exit;
}

try {
    $db->beginTransaction();

    // Получаем текущие данные клиента
    $query = $db->prepare("SELECT * FROM queue_users WHERE id = ?");
    $query->execute([$client_id]);
    $client = $query->fetch(PDO::FETCH_ASSOC);

    if (!$client) {
        echo json_encode(['success' => false, 'error' => 'Клиент не найден']);
        exit;
    }

    $previousQueueId = (int)($client['queue_id'] ?? 0);
    $previousMeta = $previousQueueId > 0 ? getQueueMeta($db, $previousQueueId) : null;

    // Получаем общее количество людей в новой очереди
    $query = $db->prepare("SELECT COUNT(*) AS total FROM queue_users WHERE queue_id = ?");
    $query->execute([$new_queue_id]);
    $total = (int)($query->fetch()['total'] ?? 0);

    // Получаем максимальный queue_number
    $query = $db->prepare("SELECT MAX(CAST(queue_number AS UNSIGNED)) AS max_number FROM queue_users WHERE queue_id = ?");
    $query->execute([$new_queue_id]);
    $max_number = (int)($query->fetch()['max_number'] ?? 0);

    // Логика вставки: если в очереди ≥ 3 → вставить через 3, иначе в конец
    $offset = ($total >= 3) ? 3 : 0;
    $next_number = $max_number + 1 + $offset;
    $queue_number_str = str_pad($next_number, 3, '0', STR_PAD_LEFT);

    // Буква очереди
    try {
        $queue_letter = requireQueueMeta($db, (int)$new_queue_id)['letter'] ?? 'Q';
    } catch (Throwable $e) {
        $queue_letter = 'Q';
    }

    $full_code = $queue_letter . $queue_number_str;

    // Статус — возвращаем в "ожидающие"
    $tgStmt = $db->prepare("SELECT telegram_id FROM queue_users WHERE id = ?");
    $tgStmt->execute([$client_id]);
    $telegram_id = trim((string)$tgStmt->fetchColumn());

    $status = ($telegram_id !== '' && $telegram_id !== '0') ? 'moved' : 'waiting';
    // $status = 'waiting';

    // Обновление клиента
    $updateQuery = $db->prepare(
        "UPDATE queue_users
            SET queue_id = ?,
                queue_number = ?,
                queue_letter = ?,
                full_code = ?,
                status = ?,
                called_by_worker = NULL,
                joined_at = NOW()
         WHERE id = ?"
    );
    $updateQuery->execute([
        $new_queue_id,
        $queue_number_str,
        $queue_letter,
        $full_code,
        $status,
        $client_id
    ]);

    $db->commit();

    try {
        $contact = fetchQueueUserContact($db, (int)$client_id);
        if ($contact) {
            $context = [];
            if ($previousMeta && isset($previousMeta['name'])) {
                $context['from_queue'] = $previousMeta['name'];
            }
            sendQueueStatusNotification($contact, 'moved', $context);
        }
    } catch (Throwable $e) {
        // Ошибки почтового уведомления не критичны
    }

    echo json_encode([
        'success' => true,
        'message' => 'Клиент успешно перемещён',
        'new_queue_id' => $new_queue_id,
        'new_position' => $next_number,
        'full_code' => $full_code,
        'user_name' => $client['user_name']
    ]);
} catch (Exception $e) {
    $db->rollBack();
    echo json_encode(['success' => false, 'error' => 'Ошибка при перемещении: ' . $e->getMessage()]);
}
