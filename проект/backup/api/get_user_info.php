<?php
session_start();
require_once '../db_connect.php';

$user_id = $_SESSION['user_id'] ?? null;

if (!$user_id) {
    echo json_encode(['error' => 'not_logged_in']);
    exit;
}

$query = $db->prepare("SELECT full_code FROM queue_users WHERE id = ?");
$query->execute([$user_id]);
$user = $query->fetch();

if ($user) {
    echo json_encode(['success' => true, 'full_code' => $user['full_code']]);
} else {
    echo json_encode(['error' => 'not_found']);
}
