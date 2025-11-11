<?php
require_once '../db_connect.php';
header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);
$name = trim($data['name'] ?? '');
$queue_id = $data['queue_id'] ?? null;

if (!$name || !$queue_id) {
    echo json_encode(['success' => false, 'error' => 'Данные не получены']);
    exit;
}

try {
    // Получаем следующий номер
    $stmt = $db->prepare("SELECT MAX(queue_number) AS max_number FROM queue_users WHERE queue_id = ?");
    $stmt->execute([$queue_id]);
    $max_number = $stmt->fetch()['max_number'] ?? 0;
    $next_number = $max_number + 1;
    $queue_number = str_pad($next_number, 3, '0', STR_PAD_LEFT);

    // Определяем букву очереди
    $letters = [1 => 'А', 2 => 'Б', 3 => 'Г', 4 => 'Д'];
    $queue_letter = $letters[$queue_id] ?? 'Z';

    // Вставка записи
    $insertQuery = $db->prepare("
        INSERT INTO queue_users (queue_id, user_name, queue_number, queue_letter, phone, status, joined_at)
        VALUES (?, ?, ?, ?, ?, 'waiting', NOW())
    ");
    $insertQuery->execute([
        $queue_id,
        $name,
        $queue_number,
        $queue_letter,
        '' // пустой телефон
    ]);

    echo json_encode(['success' => true]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
