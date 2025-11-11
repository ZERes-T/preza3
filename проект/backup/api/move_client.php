<?php
session_start();
require_once '../db_connect.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Неверный метод запроса']);
    exit;
}

$client_id = $_POST['client_id'] ?? null;
$new_queue_id = $_POST['new_queue_id'] ?? null;
$queue_number_str = str_pad($next_number, 3, '0', STR_PAD_LEFT);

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

    // Получаем общее количество людей в очереди
    $query = $db->prepare("SELECT COUNT(*) AS total FROM queue_users WHERE queue_id = ?");
    $query->execute([$new_queue_id]);
    $total = (int)($query->fetch()['total'] ?? 0);

    // Получаем максимальный queue_number
    $query = $db->prepare("SELECT MAX(queue_number) AS max_number FROM queue_users WHERE queue_id = ?");
    $query->execute([$new_queue_id]);
    $max_number = (int)($query->fetch()['max_number'] ?? 0);

    // Логика вставки: если в очереди ≥ 3 → вставить через 3, иначе в конец
    $offset = ($total >= 3) ? 3 : 0;
    $next_number = $max_number + 1 + $offset;

    // Обновляем клиента
    $letters = [1 => 'А', 2 => 'Б', 3 => 'Г', 4 => 'Д'];
    $queue_letter = $letters[$new_queue_id] ?? 'Z';
    $queue_number_str = str_pad($next_number, 3, '0', STR_PAD_LEFT);
    $full_code = $queue_letter . $queue_number_str;

    $status = !empty($client['telegram_id']) ? 'moved' : 'waiting';

    $updateQuery = $db->prepare("
        UPDATE queue_users 
        SET queue_id = ?, queue_number = ?, queue_letter = ?, status = ?, called_by_worker = NULL 
        WHERE id = ?
    ");
    $updateQuery->execute([
        $new_queue_id,
        $queue_number_str,
        $queue_letter,
        $status,
        $client_id
    ]);
    
    $db->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Клиент успешно перемещён',
        'new_queue_id' => $new_queue_id,
        'new_position' => $next_number,
        'full_code' => $queue_letter . $queue_number_str,
        'user_name' => $client['user_name']
    ]);
} catch (Exception $e) {
    $db->rollBack();
    echo json_encode(['success' => false, 'error' => 'Ошибка при перемещении: ' . $e->getMessage()]);
}
