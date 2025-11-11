<?php
require_once '../db_connect.php';

$query = $db->query("
    SELECT
        q.id AS queue_id,
        q.name AS queue_name,
        u.id AS user_id,
        u.user_name,
        u.full_code AS position_number,
        u.called_by_worker,
        w.office,
        w.desk,
        u.status
    FROM queue_users u
    JOIN queues q ON u.queue_id = q.id
    LEFT JOIN users w ON u.called_by_worker = w.id
    WHERE q.id IN (1, 2, 3, 4)
    ORDER BY u.queue_id, u.called_by_worker DESC, u.queue_number ASC
");

$queue_data = $query->fetchAll(PDO::FETCH_ASSOC);

$result = [
    'success' => true,
    'queues' => [
        'waiting' => ['name' => 'Ожидающие', 'users' => []]
    ]
];

$calledUserIds = [];

foreach ($queue_data as $row) {
    $qid = $row['queue_id'];
    $isCalled = in_array($row['status'], ['called', 'notified']);

    if (!isset($result['queues'][$qid])) {
        $result['queues'][$qid] = [
            'name' => $row['queue_name'],
            'called' => []
        ];
    }

    if ($isCalled) {
        $result['queues'][$qid]['called'][] = $row;
        $calledUserIds[$row['user_id']] = true;
    }
}

foreach ($queue_data as $row) {
    if (!isset($calledUserIds[$row['user_id']]) && $row['status'] === 'waiting') {
        $result['queues']['waiting']['users'][] = $row;
    }
}

echo json_encode($result);
