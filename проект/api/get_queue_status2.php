<?php
require_once '../db_connect.php';

$query = $db->query("
    SELECT 
        q.id AS queue_id, q.name AS queue_name, 
        u.id AS user_id, u.user_name, u.position_number, u.called_by_worker, 
        w.office, w.desk
    FROM queue_users u
    JOIN queues q ON u.queue_id = q.id
    LEFT JOIN users w ON u.called_by_worker = w.id
    ORDER BY u.queue_id, u.position_number ASC
");
$queue_data = $query->fetchAll(PDO::FETCH_ASSOC);

// Группируем данные по очередям
$queues = [];
foreach ($queue_data as $row) {
    $queue_id = $row['queue_id'];
    if (!isset($queues[$queue_id])) {
        $queues[$queue_id] = [
            'name' => $row['queue_name'],
            'waiting' => [],
            'called' => []
        ];
    }

    if ($row['called_by_worker']) {
        $queues[$queue_id]['called'][] = $row;
    } else {
        $queues[$queue_id]['waiting'][] = $row;
    }
}

// Формируем HTML
ob_start();
?>
<?php foreach ($queues as $queue_id => $queue): ?>
    <div class="queue-section">
        <h2>📌 <?= htmlspecialchars($queue['name']) ?></h2>

        <div class="queue-block">
            <h3>⏳ Ожидают:</h3>
            <ul class="waiting-list">
                <?php if (!empty($queue['waiting'])): ?>
                    <?php foreach ($queue['waiting'] as $user): ?>
                        <li>
                            <span class="position">#<?= $user['position_number'] ?></span>
                            <span class="name"><?= htmlspecialchars($user['user_name']) ?></span>
                        </li>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p>Нет ожидающих</p>
                <?php endif; ?>
            </ul>
        </div>

        <div class="queue-block">
            <h3>🚀 Вызваны:</h3>
            <ul class="called-list">
                <?php if (!empty($queue['called'])): ?>
                    <?php foreach ($queue['called'] as $user): ?>
                        <li>
                            <span class="position">#<?= $user['position_number'] ?></span>
                            <span class="name"><?= htmlspecialchars($user['user_name']) ?></span>
                            <span class="location">➡ Кабинет <?= $user['office'] ?? '—' ?>, Стол <?= $user['desk'] ?? '—' ?></span>
                        </li>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p>Нет вызванных</p>
                <?php endif; ?>
            </ul>
        </div>
    </div>
<?php endforeach; ?>

<?php
$html = ob_get_clean();
echo json_encode(['success' => true, 'html' => $html]);
?>
