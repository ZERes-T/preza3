<?php
session_start();
require_once __DIR__ . '/../db_connect.php';
header('Content-Type: application/json');

error_reporting(E_ERROR);
ini_set('display_errors', 0);

$data = json_decode(file_get_contents('php://input'), true);
$client_id = intval($data['client_id'] ?? 0);

if (!$client_id) {
    echo json_encode(['success' => false, 'error' => 'Отсутствует ID клиента']);
    exit;
}

try {
    // Получаем клиента
    $stmt = $db->prepare("SELECT * FROM queue_users WHERE id = ?");
    $stmt->execute([$client_id]);
    $client = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$client) {
        echo json_encode(['success' => false, 'error' => 'Клиент не найден']);
        exit;
    }

    // Вычисляем времена
    $joined_time = strtotime($client['joined_at']);
    $called_time_raw = $client['called_time'] ?? date('Y-m-d H:i:s');
    $called_time = strtotime($called_time_raw);
    $wait_time = max(0, $called_time - $joined_time);
    $service_time = max(0, time() - $called_time);

    // Сохраняем в статистику
    $stmt = $db->prepare("
        INSERT INTO client_statistics (client_id, worker_id, queue_id, wait_time, service_time, called_time) 
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $client['id'],
        $client['called_by_worker'],
        $client['queue_id'],
        $wait_time,
        $service_time,
        $called_time_raw
    ]);

    // Удаляем клиента из очереди
    $stmt = $db->prepare("DELETE FROM queue_users WHERE id = ?");
    $stmt->execute([$client_id]);

    echo json_encode(['success' => true, 'message' => 'Клиент успешно завершил приём']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => 'Ошибка: ' . $e->getMessage()]);
}
?>
