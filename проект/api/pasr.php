<?php
require_once '../db_connect.php';

// Замените ID пользователя и новый пароль
$username = 'worker1';
$newPassword = '1234';

// Генерируем новый хэш
$hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

// Обновляем в базе данных
$stmt = $db->prepare("UPDATE users SET password = ? WHERE username = ?");
$stmt->execute([$hashedPassword, $username]);

echo "Пароль обновлён для пользователя: $username";
?>
