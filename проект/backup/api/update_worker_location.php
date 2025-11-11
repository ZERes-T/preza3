<?php
session_start();
require_once '../db_connect.php';

$data = json_decode(file_get_contents("php://input"), true);
$worker_id = $_SESSION['user_id'];

if (!$worker_id || !isset($data['office']) || !isset($data['desk'])) {
    echo json_encode(["success" => false, "error" => "Недостаточно данных"]);
    exit;
}

// Обновляем местоположение в БД
$stmt = $db->prepare("UPDATE users SET office = ?, desk = ? WHERE id = ?");
if ($stmt->execute([$data['office'], $data['desk'], $worker_id])) {
    echo json_encode(["success" => true]);
} else {
    echo json_encode(["success" => false, "error" => "Ошибка обновления"]);
}
?>
