<?php
header('Content-Type: application/json');

// Имитируем включение уведомлений
$request = json_decode(file_get_contents('php://input'), true);

if (isset($request['type'])) {
    $type = $request['type'];

    // Логика обработки включения уведомлений
    if ($type === 'telegram') {
        // Здесь можно добавить интеграцию с Telegram API
        echo json_encode(['success' => true]);
    } elseif ($type === 'browser') {
        // Здесь можно добавить логику для Push API браузера
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Неверный тип уведомления']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Не передан тип уведомления']);
}
?>
