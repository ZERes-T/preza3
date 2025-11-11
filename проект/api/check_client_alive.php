<?php
session_start();
require_once '../db_connect.php';

$user_id = $_SESSION['user_id'] ?? null;
if (!$user_id) {
    echo json_encode(['alive' => false]);
    exit;
}

$query = $db->prepare("SELECT id FROM queue_users WHERE id = ?");
$query->execute([$user_id]);
$found = $query->fetch();

echo json_encode(['alive' => (bool)$found]);
exit;
