<?php
require_once '../db_connect.php';

// 1️⃣ Находим вызванных клиентов, которых никто не обслуживает
$stmt = $db->query("
    SELECT id FROM queue_users 
    WHERE status = 'called' 
    AND called_by_worker NOT IN (SELECT id FROM users WHERE status = 'waiting')
");
$clients = $stmt->fetchAll(PDO::FETCH_COLUMN);

if ($clients) {
    // 2️⃣ Возвращаем их в очередь
    $placeholders = implode(',', array_fill(0, count($clients), '?'));
    $updateStmt = $db->prepare("UPDATE queue_users SET status = 'waiting', called_by_worker = NULL WHERE id IN ($placeholders)");
    $updateStmt->execute($clients);

    echo json_encode(['success' => true, 'reset_clients' => count($clients)]);
} else {
    echo json_encode(['success' => false, 'message' => 'Нет клиентов для возврата']);
}
?>
