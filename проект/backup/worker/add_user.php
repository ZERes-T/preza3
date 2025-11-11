<?php
require_once '../db_connect.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = $_POST['full_name'];
    $username = $_POST['username'];
    $password = password_hash($_POST['password'], PASSWORD_BCRYPT);
    $role = $_POST['role'];

    // SQL-запрос для добавления нового пользователя
    $stmt = $db->prepare("INSERT INTO users (full_name, username, password, role) VALUES (?, ?, ?, ?)");
    if ($stmt->execute([$full_name, $username, $password, $role])) {
        header('Location: admin_page.php?success=1');
        exit;
    } else {
        echo "Ошибка при добавлении пользователя.";
    }
}
?>
