<?php
if (ob_get_length()) ob_end_clean(); // защита от мусора
ob_start();
header('Content-Type: application/json');
session_start();
require_once '../db_connect.php';

if (empty($_SESSION['user_id']) || $_SESSION['role'] !== 'worker') {
    echo json_encode(['success' => false, 'error' => 'Доступ запрещён']);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);
$client_id = $data['client_id'] ?? null;
$worker_id = $_SESSION['user_id'];

if (!$client_id || !$worker_id) {
    echo json_encode(['success' => false, 'error' => 'Некорректные данные']);
    exit;
}

// Защита: уже вызван?
$check = $db->prepare("SELECT status FROM queue_users WHERE id = ?");
$check->execute([$client_id]);
$clientStatus = $check->fetchColumn();

if ($clientStatus !== 'waiting') {
    echo json_encode(['success' => false, 'error' => 'Клиент уже вызван или обслужен']);
    exit;
}

// Защита: у работника уже есть вызванный клиент?
$already = $db->prepare("SELECT id FROM queue_users WHERE called_by_worker = ? AND status = 'called' LIMIT 1");
$already->execute([$worker_id]);
if ($already->fetch()) {
    echo json_encode(['success' => false, 'error' => 'У вас уже есть вызванный клиент']);
    exit;
}

// Обновляем статус клиента
$update = $db->prepare("UPDATE queue_users SET status = 'called', called_by_worker = ? WHERE id = ?");
$update->execute([$worker_id, $client_id]);

// Отдаем клиента
$query = $db->prepare("SELECT id, user_name, phone, full_code, queue_id FROM queue_users WHERE id = ?");
$query->execute([$client_id]);
$client = $query->fetch(PDO::FETCH_ASSOC);

echo json_encode(['success' => true, 'client' => $client]);
exit;
