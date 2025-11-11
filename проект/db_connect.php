<?php
$host = '127.0.0.1'; // Сервер базы данных
$dbname = 'queue_db'; // Имя базы данных
$user = 'root'; // Имя пользователя (по умолчанию в XAMPP это root)
$password = 'BN-jnltk'; // Пароль (по умолчанию пустой в XAMPP)

try {
    $db = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $user, $password);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Ошибка подключения к базе данных: " . $e->getMessage());
}

?>
