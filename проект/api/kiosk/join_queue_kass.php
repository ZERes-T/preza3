<?php
// ini_set('display_errors', 1);
// error_reporting(E_ALL);
// session_start();

// echo "<pre>POST:\n";
// print_r($_POST);

// echo "\nSESSION:\n";
// print_r($_SESSION);
// exit();

ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();
require_once '../../db_connect.php';
require_once __DIR__ . '/../../includes/queue_helpers.php';
require_once __DIR__ . '/../../includes/notification_service.php';

// Проверка данных из формы
if (!isset($_POST['name'], $_POST['phone'], $_POST['queue_id'], $_POST['email'])) {
    die("Ошибка: отсутствуют необходимые данные");
}

$user_name = trim($_POST['name']);
$phone = trim($_POST['phone']);
$email = trim($_POST['email']);
$queue_id = (int)$_POST['queue_id'];

$ticket = null;

try {
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Некорректный email.');
    }

    $ticket = createQueueTicket($db, $queue_id, $user_name, $phone, $email);
} catch (Throwable $e) {
    http_response_code(500);
    exit('❌ Ошибка: ' . $e->getMessage());
}

if ($ticket) {
    $user_id = $ticket['id'];

    // Сохраняем в сессию
    $_SESSION['user_id'] = $user_id;
    $_SESSION['user_name'] = $user_name;
    $_SESSION['phone'] = $phone;
    if ($email !== '') {
        $_SESSION['user_email'] = $email;
        try {
            $meta = requireQueueMeta($db, $queue_id);
            sendQueueTicketNotification($ticket, $meta ?? [], $email, $user_name);
        } catch (Throwable $e) {
            // Игнорируем сбои почты в киоске
        }
    }

    header("Location: ./queue_kass.php");
    exit();
}

echo "❌ Ошибка при добавлении в очередь.";
?>