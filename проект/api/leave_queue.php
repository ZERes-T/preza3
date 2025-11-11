<?php
header('Content-Type: application/json');
require_once '../db_connect.php';

// Получаем данные из POST-запроса
$data = json_decode(file_get_contents("php://input"), true);

// Проверка наличия user_id
if (!isset($data['user_id'])) {
    echo json_encode(["status" => "error", "message" => "user_id не передан"]);
    exit;
}

$user_id = $data['user_id'];

// Проверяем, существует ли пользователь
$stmt = $db->prepare("SELECT id FROM queue_users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user) {
    echo json_encode(["status" => "error", "message" => "Пользователь не найден"]);
    exit;
}

// Удаляем пользователя из очереди
$delete = $db->prepare("DELETE FROM queue_users WHERE id = ?");
if ($delete->execute([$user_id])) {
    echo json_encode(["status" => "success"]);
} else {
    echo json_encode(["status" => "error", "message" => "Ошибка при удалении"]);
}
