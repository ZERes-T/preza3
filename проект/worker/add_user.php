<?php
require_once '../db_connect.php';
require_once __DIR__ . '/../includes/application_helpers.php';

$roleCatalog = require __DIR__ . '/../config/staff_roles.php';

ensureStaffColumns($db);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = $_POST['full_name'];
    $username = $_POST['username'];
    $password = password_hash($_POST['password'], PASSWORD_BCRYPT);
    $role = $_POST['role'];
    $email = trim($_POST['email'] ?? '');
    $specialization = trim($_POST['specialization'] ?? '');

    if (!isset($roleCatalog[$role])) {
        if ($role === 'worker' && isset($roleCatalog['front_office'])) {
            $role = 'front_office';
        } else {
            http_response_code(400);
            exit('Передана неизвестная роль сотрудника. Обновите страницу и попробуйте снова.');
        }
    }

    // SQL-запрос для добавления нового пользователя
    $stmt = $db->prepare("INSERT INTO users (full_name, username, password, role, email, specialization) VALUES (?, ?, ?, ?, ?, ?)");
    if ($stmt->execute([$full_name, $username, $password, $role, $email !== '' ? $email : null, $specialization !== '' ? $specialization : null])) {
        header('Location: admin_page.php?success=1');
        exit;
    } else {
        echo "Ошибка при добавлении пользователя.";
    }
}
?>
