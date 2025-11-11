<?php
session_start();
require_once '../../db_connect.php';

header('Content-Type: application/json');

// Получаем тело запроса
$data = json_decode(file_get_contents('php://input'), true);

// Проверка user_id
$user_id = $data['user_id'] ?? null;
if (!$user_id) {
    echo json_encode(['status' => 'error', 'message' => 'Нет user_id']);
    exit;
}

// Удаляем пользователя из очереди
$stmt = $db->prepare("DELETE FROM queue_users WHERE id = ?");
if ($stmt->execute([$user_id])) {
    session_unset();
    session_destroy();
    echo json_encode(['status' => 'success']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Ошибка удаления']);
}
