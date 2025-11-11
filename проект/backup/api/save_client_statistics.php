<?php
require_once '../db_connect.php';
header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);
if (!$data['client_id'] || !$data['worker_id'] || !$data['queue_id']) {
    echo json_encode(["success" => false, "error" => "Недостаточно данных"]);
    exit;
}

// ✅ Добавляем клиента в статистику
$query = $db->prepare("INSERT INTO workers_statistics (client_id, worker_id, queue_id, wait_time, service_time, served_at) VALUES (?, ?, ?, ?, ?, NOW())");
$success = $query->execute([
    $data['client_id'],
    $data['worker_id'],
    $data['queue_id'],
    $data['wait_time'],
    $data['service_time']
]);

echo json_encode(["success" => $success]);
?>
