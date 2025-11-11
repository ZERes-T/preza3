<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
header('Content-Type: application/json');

require_once '../db_connect.php';

$queue_id = $_GET['queue_id'] ?? null;
$number = $_GET['number'] ?? null;

if (!$queue_id || !$number) {
    echo json_encode(['success' => false, 'error' => 'Неверные параметры']);
    exit;
}

// Проверяем, был ли клиент вызван (ищем по queue_id и full_code)
$stmt = $db->prepare("
    SELECT u.office, u.desk 
    FROM queue_users q
    JOIN users u ON q.called_by_worker = u.id
    WHERE q.queue_id = ? AND q.full_code = ?
");
$stmt->execute([$queue_id, $number]);
$clientData = $stmt->fetch(PDO::FETCH_ASSOC);

if ($clientData) {
    echo json_encode([
        'success' => true,
        'called' => true,
        'office' => $clientData['office'],
        'desk' => $clientData['desk']
    ]);
} else {
    echo json_encode([
        'success' => true,
        'called' => false
    ]);
}
?>
