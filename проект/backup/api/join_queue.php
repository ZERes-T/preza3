<?php
require_once '../db_connect.php';

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);


$queue_id = intval($_POST['queue_id']);
$name = trim($_POST['name']);
$phone = isset($_POST['phone']) ? trim($_POST['phone']) : '';

$letters = [
    1 => 'А',
    2 => 'Б',
    3 => 'Г',
    4 => 'Д',
];

$letter = $letters[$queue_id] ?? 'А'; // если не найдена — пусть будет А

// Получаем последний номер в очереди с этой буквой
$query = $db->prepare("SELECT queue_number FROM queue_users WHERE queue_id = ? AND queue_letter = ? ORDER BY id DESC LIMIT 1");
$query->execute([$queue_id, $letter]);
$last = $query->fetchColumn();
$last_number = $last ? intval($last) : 0;

$next = $last_number + 1;
if ($next > 99) $next = 1;

$queue_number = str_pad($next, 3, '0', STR_PAD_LEFT);

// Запись в базу
$insert = $db->prepare("INSERT INTO queue_users (queue_id, queue_letter, queue_number, user_name, phone, status) VALUES (?, ?, ?, ?, ?, 'waiting')");
$insert->execute([$queue_id, $letter, $queue_number, $name, $phone]);

// Сохраняем ID пользователя в сессию
session_start();
$_SESSION['user_id'] = $db->lastInsertId();

// Перенаправляем на страницу очереди
header("Location: ../queue_page.php");
exit();
?>
