<?php
session_start();
require_once '../db_connect.php';
header('Content-Type: application/json');

$data = json_decode(file_get_contents("php://input"), true);

$client_id = $data['client_id'] ?? null;
$queue_id = $data['queue_id'] ?? null;

if (!$client_id || !$queue_id) {
    echo json_encode(['success' => false, 'error' => 'Недостаточно данных']);
    exit;
}

try {
    // Получаем номер клиента
    $stmt = $db->prepare("SELECT queue_number, telegram_id FROM queue_users WHERE id = ?");
    $stmt->execute([$client_id]);
    $client = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$client) {
        echo json_encode(['success' => false, 'error' => 'Клиент не найден']);
        exit;
    }

    $queue_number = $client['queue_number'];
    $telegram_id = $client['telegram_id'] ?? null;

    // Находим следующих клиентов
    $nextTwoStmt = $db->prepare("
        SELECT queue_number FROM queue_users
        WHERE queue_id = ? AND CAST(queue_number AS UNSIGNED) > CAST(? AS UNSIGNED)
        ORDER BY CAST(queue_number AS UNSIGNED)
        LIMIT 2
    ");
    $nextTwoStmt->execute([$queue_id, $queue_number]);
    $nextTwo = $nextTwoStmt->fetchAll(PDO::FETCH_COLUMN);

    // ❗ Исправление: если следующий клиент = он сам → return_after = null
    $return_after = $nextTwo[1] ?? $nextTwo[0] ?? $queue_number;

    // Преобразуем в числа
    $return_after_num = (int)$return_after;
    $queue_number_num = (int)$queue_number;
    
    if ($return_after_num === $queue_number_num) {
        $return_after = str_pad($queue_number_num + 1, 3, '0', STR_PAD_LEFT);
    }
    
    $new_status = !empty($telegram_id) ? 'return' : 'waiting';

    $stmt = $db->prepare("
        UPDATE queue_users 
        SET 
            status = ?, 
            called_by_worker = NULL, 
            return_after_position = ? 
        WHERE id = ?
    ");
    $stmt->execute([$new_status, $return_after, $client_id]);

    // Формируем код
    $letters = [1 => 'А', 2 => 'Б', 3 => 'Г', 4 => 'Д'];
    $queue_letter = $letters[$queue_id] ?? 'Z';
    $full_code = $queue_letter . str_pad($queue_number, 3, '0', STR_PAD_LEFT);

    echo json_encode([
        'success' => true,
        'message' => '✅ Клиент возвращён в очередь' . ($new_status === 'return' ? ' (с задержкой)' : ''),
        'full_code' => $full_code,
        'return_after' => $return_after
    ]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => 'Ошибка: ' . $e->getMessage()]);
}
