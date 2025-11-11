<?php
session_start();
session_unset();
session_destroy();
require_once '../db_connect.php';

if (isset($_SESSION['user_id'])) {
    $userId = $_SESSION['user_id'];

    // Обновляем статус сотрудника на "offline"
    $stmt = $db->prepare("UPDATE users SET status = 'offline' WHERE id = ?");
    $stmt->execute([$userId]);

    // Логируем изменение
    $logStmt = $db->prepare("INSERT INTO worker_logs (user_id, state) VALUES (?, 'offline')");
    $logStmt->execute([$userId]);

    // Уничтожаем сессию
    session_destroy();
}

header('Location: login.php');
exit;
?>
