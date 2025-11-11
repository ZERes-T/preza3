<?php
require_once '../db_connect.php';

// Получаем всех ожидающих клиентов
$query = $db->query("
    SELECT q.id AS queue_id, q.name AS queue_name, 
           u.id AS user_id, u.user_name, u.position_number, 
           u.status, u.called_by_worker,
           w.office, w.desk
    FROM queue_users u
    JOIN queues q ON u.queue_id = q.id
    LEFT JOIN users w ON u.called_by_worker = w.id
    WHERE q.id IN (1, 2, 3, 4)
    ORDER BY u.queue_id, u.status DESC, u.position_number ASC
");

$queue_data = $query->fetchAll(PDO::FETCH_ASSOC);

$queues = [
    1 => ['name' => 'Очередь 1', 'waiting' => [], 'called' => []],
    2 => ['name' => 'Очередь 2', 'waiting' => [], 'called' => []],
    3 => ['name' => 'Очередь 3', 'waiting' => [], 'called' => []],
    4 => ['name' => 'Очередь 4', 'waiting' => [], 'called' => []]
];

foreach ($queue_data as $row) {
    $queue_id = $row['queue_id'];

    if ($row['status'] === 'in_progress') {
        $queues[$queue_id]['called'][] = $row; // Если клиент в процессе обслуживания
    } else {
        $queues[$queue_id]['waiting'][] = $row; // Если клиент еще ждет
    }
}

echo json_encode(['success' => true, 'queues' => $queues]);
?>
