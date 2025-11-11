<?php
require_once '../db_connect.php';
require_once 'bot.php'; // Подключаем файл бота

// Получаем клиентов, которых вызвали
$query = $db->query("SELECT user_id, position_number, office, desk, telegram_id FROM queue_users WHERE status = 'called'");
$clients = $query->fetchAll(PDO::FETCH_ASSOC);

foreach ($clients as $client) {
    $message = "🚀 Вас вызвали! Пройдите в кабинет {$client['office']}, стол {$client['desk']}.\nВаш номер: #{$client['position_number']}";
    sendMessage($client['telegram_id'], $message);
}

echo json_encode(["success" => true, "message" => "Уведомления отправлены"]);
?>
