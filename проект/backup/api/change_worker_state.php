<?php
session_start();
require_once '../db_connect.php';

header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);
$user_id = $_SESSION['user_id'] ?? null;
$new_state = $data['state'] ?? null;

if ($user_id && $new_state) {
    $stmt = $db->prepare("UPDATE users SET status = ? WHERE id = ?");
    if ($stmt->execute([$new_state, $user_id])) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Ошибка обновления состояния']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Некорректные данные']);
}
?>
