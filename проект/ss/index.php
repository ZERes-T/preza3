<?php
session_start();
require_once '../db_connect.php';

// Получаем количество активных очередей
$queueCountQuery = $db->query("SELECT COUNT(*) AS total FROM queues");
$queueCount = $queueCountQuery->fetch()['total'] ?? 0;

// Получаем количество активных пользователей
$userCountQuery = $db->query("SELECT COUNT(*) AS total FROM users WHERE role = 'front_office'");
$userCount = $userCountQuery->fetch()['total'] ?? 0;

// Получаем количество ожидающих в очереди
$waitingCountQuery = $db->query("SELECT COUNT(*) AS total FROM queue_users WHERE called_by_worker IS NULL");
$waitingCount = $waitingCountQuery->fetch()['total'] ?? 0;

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Панель навигации</title>
    <link rel="stylesheet" href="style.css?v=<?= time(); ?>">
</head>
<body>
    <div class="sidebar">
        <h2>Панель навигации</h2>
        <ul>
            <li><a target="_blank" href="../api/clear_session.php">✅ Отчистка сессии</a></li>
            <li><a target="_blank" href="../worker">✅ Админ Панель</a></li>
            <li><a target="_blank" href="../">📋 моб очередь</a></li>
            <li><a target="_blank" href="../api/kiosk">👥 киоск</a></li>
            <li><a target="_blank" href="../queue_status.php">📊 Табло очередей</a></li>
            <li><a target="_blank" href="../voice_tester.php">    Выбор аудио озвучки</a></li>
            <li><a target="_blank" href="http://localhost/phpmyadmin/">⚙ Настройки Mysql</a></li>
            <li><a target="_blank" href="../php/">⚙ Настройки Mysql ВАДИМ</a></li>
        </ul>
    </div>

    <div class="main-content">
        <h1>👨‍💻 Панель навигации</h1>
        <p> Добро пожаловать, <?= $_SESSION['user_name'] ?? 'Админ'; ?>!</p>

        <div class="dashboard-cards">
            <div class="card">
                <h3>📋 Очереди</h3>
                <p><?= $queueCount; ?> активных</p>
            </div>
            <div class="card">
                <h3>👥 Работники</h3>
                <p><?= $userCount; ?> человек</p>
            </div>
            <div class="card">
                <h3>⏳ Ожидающие</h3>
                <p><?= $waitingCount; ?> клиентов</p>
            </div>
        </div>
    </div>
</body>
</html>
