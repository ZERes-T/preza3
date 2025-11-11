<?php
session_start();
require_once '../db_connect.php';

header('Content-Type: application/json');

if (empty($_SESSION['user_id']) || $_SESSION['role'] !== 'front_office') {
    echo json_encode(['success' => false, 'error' => 'Неавторизованный доступ']);
    exit;
}

$worker_id = $_SESSION['user_id'];
$queue_id = $_GET['queue_id'] ?? ($_SESSION['queue_id'] ?? null); // ✅ Ключевая правка

if (!$queue_id) {
    echo json_encode(['success' => false, 'error' => 'Очередь не выбрана']);
    exit;
}

try {
    $waitingStmt = $db->prepare("
        SELECT id, queue_id, queue_number, queue_letter, user_name, phone, full_code, return_after_position, status
        FROM queue_users
        WHERE status IN ('waiting', 'return') AND queue_id = ?
        ORDER BY 
            CASE 
                WHEN return_after_position IS NULL THEN CAST(queue_number AS UNSIGNED)
                WHEN CAST(queue_number AS UNSIGNED) <= CAST(return_after_position AS UNSIGNED) THEN CAST(queue_number AS UNSIGNED) + 10000
                ELSE CAST(queue_number AS UNSIGNED)
            END ASC
    ");
    $waitingStmt->execute([$queue_id]);

    $waiting = $waitingStmt->fetchAll(PDO::FETCH_ASSOC);

    $calledStmt = $db->prepare("SELECT id, full_code, user_name, phone FROM queue_users WHERE called_by_worker = ? AND status = 'called' LIMIT 1");
    $calledStmt->execute([$worker_id]);
    $called = $calledStmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'waiting' => $waiting,
        'called' => $called
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Ошибка сервера: ' . $e->getMessage()
    ]);
}
