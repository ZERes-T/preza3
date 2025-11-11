<?php
if (ob_get_length()) ob_end_clean(); // защита от мусора
ob_start();
header('Content-Type: application/json');
session_start();
require_once '../db_connect.php';
require_once __DIR__ . '/../includes/queue_helpers.php';
require_once __DIR__ . '/../includes/notification_service.php';

if (empty($_SESSION['user_id']) || $_SESSION['role'] !== 'front_office') {
    echo json_encode(['success' => false, 'error' => 'Доступ запрещён']);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);
$client_id = $data['client_id'] ?? null;
$worker_id = $_SESSION['user_id'];

if (!$client_id || !$worker_id) {
    echo json_encode(['success' => false, 'error' => 'Некорректные данные']);
    exit;
}

// Защита: уже вызван?
$check = $db->prepare("SELECT status FROM queue_users WHERE id = ?");
$check->execute([$client_id]);
$clientStatus = $check->fetchColumn();

if ($clientStatus !== 'waiting') {
    echo json_encode(['success' => false, 'error' => 'Клиент уже вызван или обслужен']);
    exit;
}

// Защита: у работника уже есть вызванный клиент?
$already = $db->prepare("SELECT id FROM queue_users WHERE called_by_worker = ? AND status = 'called' LIMIT 1");
$already->execute([$worker_id]);
if ($already->fetch()) {
    echo json_encode(['success' => false, 'error' => 'У вас уже есть вызванный клиент']);
    exit;
}

// Получаем telegram_id и определяем статус
$tgStmt = $db->prepare("SELECT telegram_id FROM queue_users WHERE id = ?");
$tgStmt->execute([$client_id]);
$telegram_id = trim((string)$tgStmt->fetchColumn());

$statusToSet = ($telegram_id !== '' && $telegram_id !== '0') ? 'notified' : 'called';

// Обновляем статус и работника
$update = $db->prepare("UPDATE queue_users SET status = :status, called_by_worker = :worker_id WHERE id = :client_id");
$update->execute([
    'status' => $statusToSet,
    'worker_id' => $worker_id,
    'client_id' => $client_id
]);

// Отдаём данные клиента
$query = $db->prepare("SELECT id, user_name, phone, full_code, queue_id FROM queue_users WHERE id = ?");
$query->execute([$client_id]);
$client = $query->fetch(PDO::FETCH_ASSOC);

if ($client) {
    try {
        $contact = fetchQueueUserContact($db, (int)$client_id);
        if ($contact) {
            $workerStmt = $db->prepare('SELECT office, desk FROM users WHERE id = ? LIMIT 1');
            $workerStmt->execute([$worker_id]);
            $location = $workerStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            sendQueueStatusNotification($contact, 'called', [
                'office' => $location['office'] ?? '',
                'desk' => $location['desk'] ?? '',
            ]);
        }
    } catch (Throwable $e) {
        // Игнорируем ошибки почты, чтобы не мешать основной логике
    }
}

echo json_encode(['success' => true, 'client' => $client]);
exit;
