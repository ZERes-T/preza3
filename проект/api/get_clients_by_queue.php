<?php
header('Content-Type: application/json');
require_once '../db_connect.php';

$queue_id = $_GET['queue_id'] ?? null;

if (!$queue_id) {
    echo json_encode(['success' => false, 'error' => 'Очередь не указана']);
    exit;
}

$query = $db->prepare("SELECT id, full_code, user_name FROM queue_users WHERE queue_id = ? AND status = 'waiting' ORDER BY id ASC");
$query->execute([$queue_id]);
$clients = $query->fetchAll(PDO::FETCH_ASSOC);

echo json_encode(['success' => true, 'clients' => $clients]);
