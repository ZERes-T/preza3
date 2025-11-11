<?php
require_once 'db_connect.php'; // подключение к БД

// Удаляем всех клиентов из очереди
$stmt = $db->prepare("DELETE FROM queue_users"); // или укажи свою таблицу
if ($stmt->execute()) {
    echo "Очередь очищена\n";
} else {
    echo "Ошибка при удалении\n";
}
?>
