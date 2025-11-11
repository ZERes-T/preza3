<?php
session_start();
require_once '../db_connect.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'front_office') {
    echo json_encode(['success' => false, 'error' => 'Доступ запрещён']);
    exit;
}

$worker_id = $_SESSION['user_id'];

$query = $db->prepare("
    SELECT id, user_name, phone, queue_letter, queue_number, queue_id, called_by_worker 
    FROM queue_users 
    WHERE status = 'called' AND called_by_worker = ? 
    ORDER BY id DESC 
    LIMIT 1
");
$query->execute([$worker_id]);
$client = $query->fetch(PDO::FETCH_ASSOC);

if ($client) {
    $client['position_number'] = $client['queue_letter'] . str_pad($client['queue_number'], 3, '0', STR_PAD_LEFT);
    echo json_encode(['success' => true, 'client' => $client]);
} else {
    echo json_encode(['success' => false, 'error' => 'Нет вызванного клиента']);
}
?>
