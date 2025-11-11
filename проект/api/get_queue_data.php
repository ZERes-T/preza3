<?php
require_once '../db_connect.php';
require_once __DIR__ . '/../includes/queue_helpers.php';
header('Content-Type: application/json');

try {
    $queues = fetchQueueOverview($db);
    $order = array_map('intval', array_column($queues, 'id'));

    $result = [
        'success' => true,
        'queues' => [
            'waiting' => ['name' => 'Ожидающие', 'users' => []],
            'order' => $order,
        ],
    ];

    foreach ($queues as $queue) {
        $result['queues'][(int)$queue['id']] = [
            'name' => $queue['name'],
            'called' => [],
        ];
    }

    $query = $db->query(
        "SELECT
            q.id AS queue_id,
            u.id AS user_id,
            u.user_name,
            u.full_code AS position_number,
            u.called_by_worker,
            w.office,
            u.status
        FROM queue_users u
        JOIN queues q ON u.queue_id = q.id
        LEFT JOIN users w ON u.called_by_worker = w.id
        ORDER BY q.id, u.called_by_worker DESC, CAST(u.queue_number AS UNSIGNED) ASC"
    );

    $queueData = $query->fetchAll(PDO::FETCH_ASSOC);
    $calledUserIds = [];
    $waitingStatuses = ['waiting', 'returned', 'moved'];

    foreach ($queueData as $row) {
        $queueId = (int)$row['queue_id'];
        if (!isset($result['queues'][$queueId])) {
            continue;
        }

        if (in_array($row['status'], ['called', 'notified'], true) && $row['called_by_worker']) {
            $result['queues'][$queueId]['called'][] = $row;
            $calledUserIds[$row['user_id']] = true;
        }
    }

    foreach ($queueData as $row) {
        $queueId = (int)$row['queue_id'];
        if (!isset($result['queues'][$queueId])) {
            continue;
        }

        if (!isset($calledUserIds[$row['user_id']]) && in_array($row['status'], $waitingStatuses, true) && !$row['called_by_worker']) {
            $result['queues']['waiting']['users'][] = $row;
        }
    }

    echo json_encode($result);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Ошибка сервера: ' . $e->getMessage(),
    ]);
}
