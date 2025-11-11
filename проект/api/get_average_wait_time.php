<?php
require_once '../db_connect.php';
header('Content-Type: application/json');

$queue_id = $_GET['queue_id'] ?? 1;

// Получаем среднее время ожидания клиентов в данной очереди
$query = $db->prepare("SELECT AVG(wait_time) AS avg_time FROM workers_statistics WHERE queue_id = ?");
$query->execute([$queue_id]);
$result = $query->fetch(PDO::FETCH_ASSOC);

// Отправляем результат на клиентскую страницу
echo json_encode([
    "success" => true,
    "average_time" => round($result['avg_time'], 1)
]);
?>
