<?php
session_start();
require_once '../db_connect.php';

if (empty($_SESSION['user_id']) || !in_array($_SESSION['role'], ['front_office', 'supervisor', 'admin'], true)) {
    header('Location: login.php');
    exit;
}

$workerId = (int)$_SESSION['user_id'];

$checkStmt = $db->prepare('SELECT queue_check FROM users WHERE id = ?');
$checkStmt->execute([$workerId]);
$checkResult = $checkStmt->fetch(PDO::FETCH_ASSOC);

if ($checkResult && (int)$checkResult['queue_check'] === 0) {
    header('Location: initial_setup.php');
    exit;
}

$queueId = isset($_SESSION['queue_id']) ? (int)$_SESSION['queue_id'] : null;

if (!$queueId) {
    header('Location: select_queue.php');
    exit;
}

$db->prepare("UPDATE users SET status = 'break' WHERE id = ?")->execute([$workerId]);
$_SESSION['status'] = 'break';

$statusStmt = $db->prepare('SELECT status, office FROM users WHERE id = ?');
$statusStmt->execute([$workerId]);
$workerData = $statusStmt->fetch(PDO::FETCH_ASSOC);

$currentStatus = $workerData['status'] ?? 'break';
$currentOffice = $workerData['office'] ?? 'Не выбрано';

$count = 0;
$countQuery = $db->prepare("SELECT COUNT(*) AS count FROM queue_users WHERE queue_id = ? AND status = 'waiting'");
$countQuery->execute([$queueId]);
$countResult = $countQuery->fetch(PDO::FETCH_ASSOC);
if ($countResult && isset($countResult['count'])) {
    $count = (int)$countResult['count'];
}

$calledClientStmt = $db->prepare("SELECT * FROM queue_users WHERE called_by_worker = ? AND status = 'called' LIMIT 1");
$calledClientStmt->execute([$workerId]);
$calledClient = $calledClientStmt->fetch(PDO::FETCH_ASSOC);

$queues = $db->query('SELECT id, name FROM queues ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);
$queueMap = [];
foreach ($queues as $queueRow) {
    $queueMap[(int)$queueRow['id']] = $queueRow['name'];
}

$queueName = $queueMap[$queueId] ?? ($_SESSION['queue_name'] ?? 'Не выбрана');
if (isset($queueMap[$queueId])) {
    $_SESSION['queue_name'] = $queueName;
}

$selectedQueueId = isset($_GET['admin_queue_id']) ? (int)$_GET['admin_queue_id'] : $queueId;
if (!isset($queueMap[$selectedQueueId]) && !empty($queues)) {
    $selectedQueueId = (int)$queues[0]['id'];
}

$waitingList = [];
if ($selectedQueueId && isset($queueMap[$selectedQueueId])) {
    $waitingClients = $db->prepare(
        "SELECT id, user_name, phone, full_code FROM queue_users WHERE queue_id = ? AND status = 'waiting' ORDER BY full_code ASC"
    );
    $waitingClients->execute([$selectedQueueId]);
    $waitingList = $waitingClients->fetchAll(PDO::FETCH_ASSOC);
}

function formatAverageWaitDuration(?string $seconds): string
{
    if ($seconds === null) {
        return '—';
    }

    $seconds = (int)$seconds;
    if ($seconds <= 0) {
        return '—';
    }

    $minutes = intdiv($seconds, 60);
    $remaining = $seconds % 60;

    if ($minutes >= 60) {
        $hours = intdiv($minutes, 60);
        $minutes %= 60;
        $parts = [$hours . ' ч'];
        if ($minutes > 0) {
            $parts[] = $minutes . ' мин';
        }
        return implode(' ', $parts);
    }

    if ($minutes > 0) {
        $label = $minutes . ' мин';
        if ($remaining > 0) {
            $label .= ' ' . $remaining . ' с';
        }
        return $label;
    }

    return $remaining . ' с';
}

$stats = [
    'called' => 0,
    'served' => 0,
    'avg_wait' => '—',
];

try {
    $calledCountStmt = $db->prepare('SELECT COUNT(*) FROM queue_users WHERE called_by_worker = ?');
    $calledCountStmt->execute([$workerId]);
    $stats['called'] = (int)$calledCountStmt->fetchColumn();

    $servedCountStmt = $db->prepare("SELECT COUNT(*) FROM queue_users WHERE called_by_worker = ? AND status IN ('done','served')");
    $servedCountStmt->execute([$workerId]);
    $stats['served'] = (int)$servedCountStmt->fetchColumn();

    $avgWaitStmt = $db->prepare(
        "SELECT AVG(TIMESTAMPDIFF(SECOND, joined_at, COALESCE(updated_at, NOW()))) FROM queue_users WHERE called_by_worker = ? AND status IN ('done','served')"
    );
    $avgWaitStmt->execute([$workerId]);
    $avgSeconds = $avgWaitStmt->fetchColumn();
    $stats['avg_wait'] = formatAverageWaitDuration($avgSeconds);
} catch (Throwable $e) {
    $stats = [
        'called' => 0,
        'served' => 0,
        'avg_wait' => '—',
    ];
}

$activityLog = [];
$statusLabels = [
    'waiting' => 'Ожидает приглашения',
    'called' => 'Приглашён к окну',
    'served' => 'Обслужен',
    'done' => 'Обслужен',
    'removed' => 'Удалён из очереди',
    'skipped' => 'Отмечен как отсутствующий',
];

try {
    $activityStmt = $db->prepare(
        "SELECT user_name, status, COALESCE(updated_at, joined_at) AS event_time FROM queue_users WHERE called_by_worker = ? ORDER BY COALESCE(updated_at, joined_at) DESC LIMIT 6"
    );
    $activityStmt->execute([$workerId]);
    $activityLog = $activityStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $activityLog = [];
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Панель работника</title>
    <link rel="stylesheet" href="../css/worker_page.css?v=<?= time() ?>">
</head>
<body>
<div class="page-layout">
    <!-- Левая панель вызова из очереди -->
    <div class="queue-panel">
        <h2>Вызвать из очереди</h2>

        <select id="queue-select" class="queue-select">
            <?php if (!empty($queues)): ?>
                <?php foreach ($queues as $queue): ?>
                    <option value="<?= (int)$queue['id']; ?>" <?= (int)$queue['id'] === (int)$selectedQueueId ? 'selected' : ''; ?>>
                        <?= htmlspecialchars($queue['name']); ?>
                    </option>
                <?php endforeach; ?>
            <?php else: ?>
                <option value="">Очереди не найдены</option>
            <?php endif; ?>
        </select>

        <table class="queue-table" id="admin-queue-table">
            <thead>
                <tr>
                    <th>Номер</th>
                    <th>ФИО</th>
                    <th>Телефон</th>
                    <th>Действие</th>
                </tr>
            </thead>
            <tbody>
                <!-- Данные будут подгружаться из JS -->
            </tbody>
        </table>
    </div>

    <!-- Основной блок -->
    <div class="worker-container">
        <div class="header">
            <button class="select-queue-btn" onclick="location.href='select_queue.php'">Выбрать очередь</button>
            <span class="selected-queue">Выбрана: <strong><?= htmlspecialchars($queueName) ?></strong></span>
            <a href="logout.php" class="logout-btn">Выйти</a>
        </div>

        <div class="location-container">
            <h2>Ваше местоположение</h2>
            <p><strong>Кабинет:</strong> <span id="current-office"><?= htmlspecialchars($currentOffice) ?></span></p>
            <button id="change-location-btn">Изменить местоположение</button>
        </div>

        <h1 id="queue-count">Загрузка...</h1>

        <p>Ваш статус: <strong id="worker-status"><?= strtoupper($currentStatus) ?></strong></p>
        <button id="toggle-status">
            <?= $currentStatus === 'break' ? 'Приступить к работе' : 'Перерыв' ?>
        </button>

        <div class="current-client" id="current-client-container" style="display: <?= $calledClient ? 'block' : 'none' ?>;">
            <h2>Номер приглашенного посетителя</h2>
            <div id="client-info"></div>
        </div>

        <div class="queue-actions">
            <button id="call-btn" type="button" <?= $calledClient ? 'disabled' : ($count > 0 ? '' : 'disabled') ?>>Пригласить следующего</button>
            <button id="add-client-btn" type="button">Добавить клиента</button>
            <button id="end-session-btn" type="button" class="btn-green">Закончить приём</button>
        </div>
    </div>

    <!-- ➤ Правая панель -->
    <div class="right-panel">
        <h2>Статистика смены</h2>
        <div class="stat-block">
            <p><strong>Вызвано:</strong> <span id="stat-called"><?= (int)$stats['called']; ?></span></p>
            <p><strong>Обслужено:</strong> <span id="stat-done"><?= (int)$stats['served']; ?></span></p>
            <p><strong>Среднее ожидание:</strong> <span id="stat-wait"><?= htmlspecialchars($stats['avg_wait']); ?></span></p>
        </div>

        <div class="activity-log">
            <h3>Журнал</h3>
            <ul id="activity-list">
                <?php if (!empty($activityLog)): ?>
                    <?php foreach ($activityLog as $activity): ?>
                        <?php
                            $eventTimeRaw = $activity['event_time'] ?? null;
                            $eventTime = $eventTimeRaw ? date('H:i', strtotime($eventTimeRaw)) : '—';
                            $statusKey = $activity['status'] ?? '';
                            $statusText = $statusLabels[$statusKey] ?? ('Статус: ' . ($statusKey !== '' ? $statusKey : 'неизвестен'));
                            $visitorName = $activity['user_name'] ?? 'Посетитель';
                        ?>
                        <li>
                            <span class="log-time"><?= htmlspecialchars($eventTime); ?></span>
                            <span class="log-entry"><?= htmlspecialchars($visitorName); ?> — <?= htmlspecialchars($statusText); ?></span>
                        </li>
                    <?php endforeach; ?>
                <?php else: ?>
                    <li>Пока нет событий за смену.</li>
                <?php endif; ?>
            </ul>
        </div>
    </div>

</div>
    <!-- Модальное окно для ввода данных клиента -->
    <div id="add-client-modal" class="modal" style="display: none;">
        <div class="modal-content">
            <h2>Добавить клиента</h2>
            <input type="text" id="client-name" placeholder="Введите ФИО клиента">
            <select id="queue-list">
                <?php if (!empty($queues)): ?>
                    <?php foreach ($queues as $queue): ?>
                        <option value="<?= (int)$queue['id']; ?>" <?= (int)$queue['id'] === $queueId ? 'selected' : ''; ?>>
                            <?= htmlspecialchars($queue['name']); ?>
                        </option>
                    <?php endforeach; ?>
                <?php else: ?>
                    <option value="">Очереди не найдены</option>
                <?php endif; ?>
            </select>
            <button id="confirm-add-client" type="button">Добавить</button>
            <button type="button" onclick="closeModal('add-client-modal')">Закрыть</button>
        </div>
    </div>

    <!-- Модальное окно перемещения клиента в другую очередь -->
    <div id="move-client-modal" class="modal" style="display: none;">
        <div class="modal-content">
            <h2>Переместить клиента в другую очередь</h2>

            <label for="new-queue-list">Выберите очередь:</label>
            <select id="new-queue">
                <?php if (!empty($queues)): ?>
                    <?php foreach ($queues as $queue): ?>
                        <option value="<?= (int)$queue['id']; ?>">
                            <?= htmlspecialchars($queue['name']); ?>
                        </option>
                    <?php endforeach; ?>
                <?php else: ?>
                    <option value="">Очереди не найдены</option>
                <?php endif; ?>
            </select>

            <button id="confirm-move-client" type="button">Переместить</button>
            <button id="close-move-client" type="button" onclick="closeModal('move-client-modal')">Закрыть</button>
        </div>
    </div>

    <!-- Модальное окно изменения местоположения -->
    <div id="location-modal" class="modal">
        <div class="modal-content">
            <h2>Выберите местоположение</h2>

            <label for="office">Выберите кабинет:</label>
            <select id="office">
                <option class="select-queue" value="113">113</option>
                <option class="select-queue" value="114">114</option>
                <option class="select-queue" value="115">115</option>
            </select>

            <button id="save-location-btn" type="button">Сохранить</button>
            <button type="button" onclick="closeModal('location-modal')">Закрыть</button>
        </div>
    </div>

    <div class="alert-center-container" id="alert-container"></div>

<style>
.alert-center-container {
    position: fixed;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    z-index: 9999;
    display: flex;
    flex-direction: column;
    align-items: center;
    pointer-events: none;
}

.alert {
    background: #2f3542;
    color: #fff;
    padding: 16px 24px;
    border-radius: 12px;
    font-size: 16px;
    font-weight: 600;
    max-width: 80vw;
    box-shadow: 0 12px 24px rgba(0,0,0,0.3);
    text-align: center;
    pointer-events: auto;
    opacity: 0;
    transform: scale(0.95);
    animation: fadeInScale 4s ease forwards;
}

.alert.success { background-color: #2ecc71; }
.alert.error   { background-color: #e74c3c; }
.alert.info    { background-color: #3498db; }

@keyframes fadeInScale {
    0%   { opacity: 0; transform: scale(0.95); }
    10%  { opacity: 1; transform: scale(1); }
    90%  { opacity: 1; transform: scale(1); }
    100% { opacity: 0; transform: scale(0.95); }
}
</style>

<script>
// Перехват alert() в центре
window.alert = function(message) {
    let type = 'info';
    if (message.includes('❌')) type = 'error';
    if (message.includes('✅')) type = 'success';

    const container = document.getElementById('alert-container');
    const alert = document.createElement('div');
    alert.className = 'alert ' + type;
    alert.innerText = message;

    container.appendChild(alert);
    setTimeout(() => alert.remove(), 4000);
};
</script>

<script>
window.portalConfig = <?= json_encode([
    'selectedQueueId' => $selectedQueueId,
    'workerQueueId' => $queueId,
    'stats' => $stats,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
</script>

<script src="../js/worker_page.js?v=<?= time() ?>"></script>
<script>
document.addEventListener("DOMContentLoaded", () => {
  const waitingColumn = document.querySelector('.queue-column[data-queue="waiting"]');
  const waitingList = waitingColumn?.querySelector(".waiting-list");

  if (!waitingColumn || !waitingList) return;

  let scrollDir = 1; // 1 = вниз, -1 = вверх
  let step = 1; // px за тик
  let delay = 20; // мс

  function autoScroll() {
    const maxScroll = waitingList.scrollHeight - waitingColumn.clientHeight;
    waitingColumn.scrollTop += scrollDir * step;

    if (waitingColumn.scrollTop >= maxScroll) scrollDir = -1;
    if (waitingColumn.scrollTop <= 0) scrollDir = 1;
  }

  setInterval(autoScroll, delay);
});
</script>

</body>
</html>
