<?php
require_once '../db_connect.php';

header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);

$queue_id = $data['queue_id'] ?? null;

if ($queue_id) {
    // Получаем следующего клиента
    $stmt = $db->prepare("SELECT * FROM queue_users WHERE queue_id = ? ORDER BY position_number ASC LIMIT 1");
    $stmt->execute([$queue_id]);
    $client = $stmt->fetch();

    if ($client) {
        // Удаляем клиента из очереди
        $deleteStmt = $db->prepare("DELETE FROM queue_users WHERE id = ?");
        $deleteStmt->execute([$client['id']]);

        echo json_encode([
            'success' => true,
            'client_name' => $client['user_name'],
            'client_number' => $client['position_number']
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Очередь пуста.']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Некорректный запрос.']);
}

if ($client) {
    // Отправка уведомления через Telegram
    if (!empty($client['telegram_id'])) {
        $botToken = 'ВАШ_ТЕЛЕГРАМ_ТОКЕН';
        $chatId = $client['telegram_id'];
        $message = urlencode("Ваш номер: {$client['position_number']}\nИмя: {$client['user_name']}\nПожалуйста, пройдите к администратору.");

        file_get_contents("https://api.telegram.org/bot$botToken/sendMessage?chat_id=$chatId&text=$message");
    }

    echo json_encode([
        'success' => true,
        'client_name' => $client['user_name'],
        'client_number' => $client['position_number']
    ]);
}
?>
