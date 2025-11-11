<?php
header('Content-Type: application/json');
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();
require_once '../db_connect.php';
require_once __DIR__ . '/../includes/queue_helpers.php';
require_once __DIR__ . '/../includes/notification_service.php';

$data = json_decode(file_get_contents("php://input"), true);
$worker_id = $_SESSION['user_id'] ?? $data['worker_id'] ?? null;
$queue_id = $_SESSION['queue_id'] ?? null;

if (!$worker_id || !$queue_id) {
    echo json_encode(['success' => false, 'error' => 'Отсутствует ID работника или ID очереди']);
    exit;
}

// 🔁 Сброс return_after_position у тех, кто сам является точкой возврата
$db->exec("
    UPDATE queue_users AS target
    JOIN (
        SELECT DISTINCT CAST(return_after_position AS UNSIGNED) AS ref_num
        FROM queue_users
        WHERE queue_id = $queue_id AND return_after_position IS NOT NULL
    ) AS refs ON CAST(target.queue_number AS UNSIGNED) = refs.ref_num
    SET target.return_after_position = NULL
    WHERE target.queue_id = $queue_id
");

// 🔍 Проверка: у работника уже есть вызванный клиент
$alreadyCalled = $db->prepare("
    SELECT * FROM queue_users 
    WHERE called_by_worker = ? AND status IN ('called', 'notified') 
    LIMIT 1
");
$alreadyCalled->execute([$worker_id]);
$existingClient = $alreadyCalled->fetch(PDO::FETCH_ASSOC);

if ($existingClient) {
    $existingClient['position_number'] = $existingClient['queue_letter'] . str_pad($existingClient['queue_number'], 3, '0', STR_PAD_LEFT);
    echo json_encode(['success' => true, 'client' => $existingClient]);
    exit;
}

// 🔢 Получаем максимум вызванного номера
$maxCalled = $db->query("
    SELECT MAX(CAST(queue_number AS UNSIGNED)) 
    FROM queue_users 
    WHERE queue_id = $queue_id AND status IN ('called', 'notified')
")->fetchColumn();

$maxCalled = (int)$maxCalled;

// 🔍 Попытка 1: обычный вызов по return_after_position
$nextClientQuery = $db->prepare("
    SELECT * FROM queue_users
    WHERE queue_id = :queue_id
        AND status IN ('waiting', 'return')
        AND called_by_worker IS NULL
        AND (
            return_after_position IS NULL
            OR CAST(return_after_position AS UNSIGNED) <= :max_called
        )
    ORDER BY CAST(queue_number AS UNSIGNED) ASC
    LIMIT 1
");
$nextClientQuery->execute([
    'queue_id' => $queue_id,
    'max_called' => $maxCalled
]);
$nextClient = $nextClientQuery->fetch(PDO::FETCH_ASSOC);

// 🔁 Попытка 2: fallback (если всё заблокировано)
if (!$nextClient) {
    $fallbackQuery = $db->prepare("
        SELECT * FROM queue_users
        WHERE queue_id = :queue_id
          AND status IN ('waiting', 'return')
        ORDER BY 
            CAST(return_after_position IS NOT NULL AS UNSIGNED), 
            CAST(return_after_position AS UNSIGNED) ASC,
            CAST(queue_number AS UNSIGNED) ASC
        LIMIT 1
    ");
    $fallbackQuery->execute(['queue_id' => $queue_id]);
    $nextClient = $fallbackQuery->fetch(PDO::FETCH_ASSOC);

    if (!$nextClient) {
        echo json_encode(['success' => false, 'error' => 'Очередь пуста']);
        exit;
    }
}

// 🟢 Выбираем статус в зависимости от наличия Telegram
$statusToSet = ($nextClient['telegram_id'] !== null && $nextClient['telegram_id'] !== '0' && $nextClient['telegram_id'] !== 0)
    ? 'notified'
    : 'called';

// ✅ Обновляем статус клиента
$updateStmt = $db->prepare("
    UPDATE queue_users 
    SET status = :status, 
        called_by_worker = :worker_id, 
        return_after_position = NULL 
    WHERE id = :client_id
");
$updateStmt->execute([
    'status' => $statusToSet,
    'worker_id' => $worker_id,
    'client_id' => $nextClient['id']
]);

try {
    $contact = fetchQueueUserContact($db, (int)$nextClient['id']);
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
    // Почтовые ошибки игнорируем
}

// 🔢 Формируем позиционный номер
$nextClient['position_number'] = $nextClient['queue_letter'] . str_pad($nextClient['queue_number'], 3, '0', STR_PAD_LEFT);

// 🔚 Ответ
echo json_encode([
    'success' => true,
    'client' => $nextClient
]);
exit;
?>
