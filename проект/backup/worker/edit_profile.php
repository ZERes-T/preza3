<?php
session_start();
require_once '../db_connect.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = $_SESSION['user_id'];

// Обновление профиля
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = $_POST['full_name'] ?? '';
    $stmt = $db->prepare("UPDATE users SET full_name = ? WHERE id = ?");
    $stmt->execute([$fullName, $userId]);
    $_SESSION['success'] = 'Профиль успешно обновлён!';
}

// Получаем текущую информацию о сотруднике
$stmt = $db->prepare("SELECT full_name FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Редактирование профиля</title>
    <link rel="stylesheet" href="../css/worker_page.css">
</head>
<body>
    <div class="edit-profile-container">
        <h1>Редактировать профиль</h1>
        <?php if (!empty($_SESSION['success'])): ?>
            <p class="success-message"><?= $_SESSION['success'] ?></p>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>
        <form method="POST">
            <label for="full_name">ФИО:</label>
            <input type="text" id="full_name" name="full_name" value="<?= htmlspecialchars($user['full_name'] ?? '') ?>" required>
            <button type="submit">Сохранить</button>
        </form>
        <a href="worker_page.php">Назад</a>
    </div>
</body>
</html>
