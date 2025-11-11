<?php
require_once '../db_connect.php';
session_start();

$worker_id = $_SESSION['user_id'] ?? null;
if (!$worker_id) {
    echo json_encode(['success' => false]);
    exit;
}

$stmt = $db->prepare("SELECT office, desk FROM users WHERE id = ?");
$stmt->execute([$worker_id]);
$data = $stmt->fetch(PDO::FETCH_ASSOC);

echo json_encode([
    'success' => true,
    'office' => $data['office'] ?? 'Не указан',
    'desk' => $data['desk'] ?? 'Не указан'
]);
?>
