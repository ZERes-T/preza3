<?php
session_start();
require_once '../db_connect.php';

if (empty($_SESSION['user_id']) || $_SESSION['role'] !== 'worker') {
    header('Location: login.php');
    exit;
}

$worker_id = $_SESSION['user_id'];
$queue_id = $_SESSION['queue_id'] ?? null;
$queue_name = $_SESSION['queue_name'] ?? 'Не выбрана';

if (!$queue_id) {
    header('Location: select_queue.php');
    exit;
}

$db->prepare("UPDATE users SET status = 'break' WHERE id = ?")->execute([$worker_id]);
$_SESSION['status'] = 'break';

$statusStmt = $db->prepare("SELECT status, office, desk FROM users WHERE id = ?");
$statusStmt->execute([$worker_id]);
$workerData = $statusStmt->fetch();

$current_status = $workerData['status'] ?? 'break';
$current_office = $workerData['office'] ?? 'Не выбрано';
$current_desk = $workerData['desk'] ?? 'Не выбрано';

$countQuery = $db->prepare("SELECT COUNT(*) AS count FROM queue_users WHERE queue_id = ? AND status = 'waiting'");
$countQuery->execute([$queue_id]);
$count = $countQuery->fetch()['count'] ?? 0;

$calledClientStmt = $db->prepare("SELECT * FROM queue_users WHERE called_by_worker = ? AND status = 'called' LIMIT 1");
$calledClientStmt->execute([$worker_id]);
$calledClient = $calledClientStmt->fetch(PDO::FETCH_ASSOC);

// Получение списка очередей для выбора
$queues = $db->query("SELECT id, name FROM queues ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
$selectedQueueId = $_GET['admin_queue_id'] ?? $queue_id;

// Получаем ожидающих клиентов для панели слева
$waitingClients = $db->prepare("SELECT id, user_name, phone, full_code FROM queue_users WHERE queue_id = ? AND status = 'waiting' ORDER BY full_code ASC");
$waitingClients->execute([$selectedQueueId]);
$waitingList = $waitingClients->fetchAll(PDO::FETCH_ASSOC);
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
            <option value="1">Очередь 1</option>
            <option value="2">Очередь 2</option>
            <option value="3">Очередь 3</option>
            <option value="4">Очередь 4</option>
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
            <span class="selected-queue">Выбрана: <strong><?= htmlspecialchars($queue_name) ?></strong></span>
            <a href="logout.php" class="logout-btn">Выйти</a>
        </div>

        <div class="location-container">
            <h2>Ваше местоположение</h2>
            <p><strong>Кабинет:</strong> <span id="current-office"><?= htmlspecialchars($current_office) ?></span></p>
            <p><strong>Стол:</strong> <span id="current-desk"><?= htmlspecialchars($current_desk) ?></span></p>
            <button id="change-location-btn" onclick="openModal('location-modal')">Изменить местоположение</button>
        </div>

        <h1 id="queue-count">Загрузка...</h1>

        <p>Ваш статус: <strong id="worker-status"><?= strtoupper($current_status) ?></strong></p>
        <button id="toggle-status">
            <?= $current_status === 'break' ? 'Приступить к работе' : 'Перерыв' ?>
        </button>

        <div class="current-client" id="current-client-container" style="display: <?= $calledClient ? 'block' : 'none' ?>;">
            <h2>Номер приглашенного посетителя</h2>
            <div id="client-info"></div>
        </div>

        <div class="queue-actions">
            <button id="call-btn" <?= $calledClient ? 'disabled' : ($count > 0 ? '' : 'disabled') ?>>Пригласить следующего</button>
            <button id="add-client-btn" onclick="openAddClientModal(); onclick=updateQueueStatus()">Добавить клиента</button>
            <button id="end-session-btn">Закончить приём</button>
        </div>
    </div>

    <!-- ➤ Правая панель -->
    <div class="right-panel">
        <h2>В РАЗРАБОТКЕ!</h2>
        <h2>Инфо и статистика</h2>
        <div class="stat-block">
            <p><strong>Вызвано:</strong> <span id="stat-called">—</span></p>
            <p><strong>Обслужено:</strong> <span id="stat-done">—</span></p>
            <p><strong>Среднее ожидание:</strong> <span id="stat-wait">—</span></p>
        </div>

        <div class="activity-log">
            <h3>Журнал</h3>
            <ul id="activity-list">
                <li>🔔 Начало смены</li>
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
                <option class="select-queue" value="1">Очередь 1</option>
                <option class="select-queue" value="2">Очередь 2</option>
                <option class="select-queue" value="3">Очередь 3</option>
                <option class="select-queue" value="4">Очередь 4</option>
            </select>
            <button id="confirm-add-client">Добавить</button>
            <button onclick="closeModal('add-client-modal')">Закрыть</button>
        </div>
    </div>

    <!-- Модальное окно перемещения клиента в другую очередь -->
    <div id="move-client-modal" class="modal" style="display: none;">
        <div class="modal-content">
            <h2>Переместить клиента в другую очередь</h2>

            <label for="new-queue-list">Выберите очередь:</label>
            <select id="new-queue">
                <option class="select-queue" value="1">Очередь 1</option>
                <option class="select-queue" value="2">Очередь 2</option>
                <option class="select-queue" value="3">Очередь 3</option>
                <option class="select-queue" value="4">Очередь 4</option>
            </select>


            <button id="confirm-move-client">Переместить</button>
            <button id="close-move-client" onclick="closeModal('move-client-modal')">Закрыть</button>
        </div>
    </div>

    <!-- Модальное окно изменения местоположения -->
    <div id="location-modal" class="modal">
        <div class="modal-content">
            <h2>Выберите местоположение</h2>

            <label for="office">Выберите кабинет:</label>
            <select id="office">
                <option class="select-queue" value="101">101</option>
                <option class="select-queue" value="102">102</option>
            </select>

            <label for="desk">Выберите стол:</label>
            <select id="desk">
                <option class="select-queue" value="1">Стол 1</option>
                <option class="select-queue" value="2">Стол 2</option>
                <option class="select-queue" value="3">Стол 3</option>
                <option class="select-queue" value="4">Стол 4</option>
            </select>

            <button id="save-location-btn" onclick="updateWorkerLocation()">Сохранить</button>
            <button onclick="closeModal('location-modal')">Закрыть</button>
        </div>
    </div>

    <script>
    function updateWorkerLocation() {
        fetch('../api/get_worker_location.php')
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById("current-office").innerText = `${data.office}`;
                    document.getElementById("current-desk").innerText = `${data.desk}`;
                }
            })
            .catch(error => console.error("Ошибка обновления местоположения:", error));
    }

    // Запускаем обновление местоположения работника каждые 10 секунд
    setInterval(updateWorkerLocation, 5000);
    </script>

<script src="../js/worker_page.js?v=<?= time() ?>"></script>
</body>
</html>
