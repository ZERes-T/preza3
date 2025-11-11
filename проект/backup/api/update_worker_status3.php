<?php
session_start();
require_once '../db_connect.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Не авторизован']);
    exit;
}

$worker_id = $_SESSION['user_id'];
$new_status = $_POST['status'] ?? '';

// Проверяем корректность статуса
if (!in_array($new_status, ['working', 'break'])) {
    echo json_encode(['success' => false, 'error' => 'Некорректный статус']);
    exit;
}

// Получаем текущие данные оператора
$query = $db->prepare("SELECT * FROM workers_statistics WHERE worker_id = ? ORDER BY served_at DESC LIMIT 1");
$query->execute([$worker_id]);
$last_record = $query->fetch(PDO::FETCH_ASSOC);

$last_time = strtotime($last_record['served_at']);
$time_spent = time() - $last_time;

// В зависимости от прошлого статуса обновляем время
if ($last_record) {
    if ($last_record['service_time'] === null && $last_record['wait_time'] === null) {
        if ($last_record['worker_id'] == $worker_id) {
            $update = $db->prepare("UPDATE workers_statistics SET wait_time = ? WHERE id = ?");
            $update->execute([$time_spent, $last_record['id']]);
        }
    }
}

// Добавляем новую запись
$insert = $db->prepare("INSERT INTO workers_statistics (worker_id, queue_id, wait_time, service_time, served_at) VALUES (?, ?, ?, ?, NOW())");
$insert->execute([$worker_id, $_SESSION['queue_id'], $new_status === 'working' ? 0 : $time_spent, $new_status === 'working' ? $time_spent : 0]);

echo json_encode(['success' => true, 'message' => 'Статус обновлён']);
?>
