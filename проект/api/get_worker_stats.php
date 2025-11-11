<?php
session_start();
require_once '../db_connect.php';
header('Content-Type: application/json');

$worker_id = $_SESSION['user_id'] ?? null;
if (!$worker_id) {
    echo json_encode(['success' => false]);
    exit;
}

try {
    $stmt1 = $db->prepare("SELECT COUNT(*) FROM queue_users WHERE called_by_worker = ?");
    $stmt1->execute([$worker_id]);
    $called = $stmt1->fetchColumn();

    $stmt2 = $db->prepare("SELECT COUNT(*) FROM queue_users WHERE called_by_worker = ? AND status IN ('done','served')");
    $stmt2->execute([$worker_id]);
    $done = $stmt2->fetchColumn();

    $stmt3 = $db->prepare("SELECT AVG(TIMESTAMPDIFF(SECOND, joined_at, COALESCE(updated_at, NOW()))) AS avg_wait FROM queue_users WHERE called_by_worker = ? AND status IN ('done','served')");
    $stmt3->execute([$worker_id]);
    $avg_wait = $stmt3->fetchColumn();
    $avg_wait = $avg_wait ? round($avg_wait / 60) . " мин" : '—';

    echo json_encode([
        'success' => true,
        'called' => $called,
        'done' => $done,
        'avg_wait' => $avg_wait
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
