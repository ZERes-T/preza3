<?php
require_once '../db_connect.php';
session_start();

header('Content-Type: application/json');

// 🧹 ОЧИЩАЕМ ВЫВОД (ОЧЕНЬ ВАЖНО!)
ob_clean();

$queue_id = $_GET['queue_id'] ?? null;

if (!$queue_id) {
    echo json_encode(['success' => false, 'error' => 'Очередь не указана']);
    exit;
}

$stmt = $db->prepare("SELECT id, user_name, phone, full_code FROM queue_users WHERE queue_id = ? AND status = 'waiting' ORDER BY full_code ASC");
$stmt->execute([$queue_id]);
$clients = $stmt->fetchAll(PDO::FETCH_ASSOC);

$client = [
    'id' => 123,
    'user_name' => 'Иванов Иван',
    'queue_id' => 2,
    'queue_number' => 5,
    'full_code' => 'A005',
    'phone' => '+7 (999) 123-45-67',
];

// ✅ Возвращаем корректный JSON
echo json_encode([
    'success' => true,
    'client' => $client
]);