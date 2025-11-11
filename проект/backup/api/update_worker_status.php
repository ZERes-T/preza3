<?php
require_once '../db_connect.php';
session_start();

$data = json_decode(file_get_contents('php://input'), true);
$status = $data['status'] ?? 'offline';
$user_id = $_SESSION['user_id'] ?? null;

if (!$user_id) {
    echo json_encode(['success' => false, 'error' => 'Пользователь не найден']);
    exit;
}

$updateStmt = $db->prepare("UPDATE users SET status = ? WHERE id = ?");
$updateStmt->execute([$status, $user_id]);

echo json_encode(['success' => true]);
