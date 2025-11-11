<?php
session_start();
require_once '../db_connect.php';
header('Content-Type: application/json');

$user_id = $_SESSION['user_id'] ?? null;

if (!$user_id) {
    echo json_encode(['success' => false, 'error' => 'not_logged_in']);
    exit;
}

try {
    $query = $db->prepare("SELECT full_code FROM queue_users WHERE id = ?");
    $query->execute([$user_id]);
    $user = $query->fetch(PDO::FETCH_ASSOC);

    if ($user) {
        echo json_encode(['success' => true, 'full_code' => $user['full_code']]);
    } else {
        echo json_encode(['success' => false, 'error' => 'not_found']);
    }
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => 'db_error', 'message' => $e->getMessage()]);
}
