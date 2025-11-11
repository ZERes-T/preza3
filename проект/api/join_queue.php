<?php
require_once '../db_connect.php';
require_once __DIR__ . '/../includes/queue_helpers.php';
require_once __DIR__ . '/../includes/notification_service.php';

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);


$queue_id = intval($_POST['queue_id']);
$name = trim($_POST['name']);
$phone = isset($_POST['phone']) ? trim($_POST['phone']) : '';
$email = isset($_POST['email']) ? trim($_POST['email']) : '';

$name = trim($name);
$phone = trim($phone);

if ($queue_id <= 0 || $name === '') {
    http_response_code(400);
    exit('Недостаточно данных для записи в очередь.');
}

if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    exit('Укажите корректный адрес электронной почты.');
}

try {
    $ticket = createQueueTicket($db, $queue_id, $name, $phone, $email);
} catch (Throwable $e) {
    http_response_code(500);
    exit('Не удалось создать талон: ' . $e->getMessage());
}

// Сохраняем ID пользователя в сессию
session_start();
$_SESSION['user_id'] = $ticket['id'];
$_SESSION['user_name'] = $name;
$_SESSION['phone'] = $phone;
if ($email !== '') {
    $_SESSION['user_email'] = $email;
    try {
        $meta = requireQueueMeta($db, $queue_id);
        sendQueueTicketNotification($ticket, $meta ?? [], $email, $name);
    } catch (Throwable $e) {
        // Проглатываем ошибки отправки почты, чтобы не мешать выдаче талона
    }
}

// Перенаправляем на страницу очереди
header('Location: ../queue_page.php');
exit();
?>
