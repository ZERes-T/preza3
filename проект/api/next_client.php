<?php
require_once '../db_connect.php';

header('Content-Type: application/json');

try {
    $stmt = $db->prepare("DELETE FROM queue_users WHERE queue_id = ? ORDER BY position_number ASC LIMIT 1");
    $stmt->execute([1]); // ID очереди
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
