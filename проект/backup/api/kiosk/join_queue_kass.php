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

// Проверка данных из формы
if (!isset($_POST['name'], $_POST['phone'], $_POST['queue_id'])) {
    die("Ошибка: отсутствуют необходимые данные");
}

$user_name = trim($_POST['name']);
$phone = trim($_POST['phone']);
$queue_id = (int)$_POST['queue_id'];

$letters = [
    1 => 'А',
    2 => 'Б',
    3 => 'Г',
    4 => 'Д',
];
$queue_letter = $letters[$queue_id] ?? 'Z';

// Получение последнего номера в очереди
$stmt = $db->prepare("SELECT MAX(queue_number) FROM queue_users WHERE queue_id = ?");
$stmt->execute([$queue_id]);
$last_number = $stmt->fetchColumn();
$queue_number = str_pad((int)$last_number + 1, 3, '0', STR_PAD_LEFT);
$full_code = $queue_letter . $queue_number;

$stmt = $db->prepare("INSERT INTO queue_users 
(queue_id, queue_letter, queue_number, user_name, phone, status, joined_at)
VALUES (?, ?, ?, ?, ?, 'waiting', NOW())");

$success = $stmt->execute([$queue_id, $queue_letter, $queue_number, $user_name, $phone]);

if ($success) {
    $user_id = $db->lastInsertId();

    // Сохраняем в сессию
    $_SESSION['user_id'] = $user_id;
    $_SESSION['user_name'] = $user_name;
    $_SESSION['phone'] = $phone;

    header("Location: ./queue_kass.php");
    exit();
} else {
    echo "❌ Ошибка при добавлении в очередь.";
}
?>