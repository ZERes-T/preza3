<?php
session_start();
require_once '../db_connect.php';

// Проверка авторизации
if (empty($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

// Получение списка всех пользователей
$stmt = $db->query("SELECT id, full_name, username, role FROM users");
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Панель администратора</title>
    <link rel="stylesheet" href="../css/admin_page.css?v=<?php echo time(); ?>">
</head>
<body>
    <div class="snow"></div>
    <script src="../js/snow.js"></script>
    <div class="admin-container">
        <header>
            <h1>Панель администратора</h1>
            <a href="logout.php" class="logout-btn">Выйти</a>
        </header>

        <section class="users-section">
            <h2>Список пользователей</h2>
            <table>
                <thead>
                    <tr>
                        <th>ФИО</th>
                        <th>Логин</th>
                        <th>Роль</th>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                        <tr>
                            <td><?= htmlspecialchars($user['full_name']) ?></td>
                            <td><?= htmlspecialchars($user['username']) ?></td>
                            <td><?= htmlspecialchars($user['role']) ?></td>
                            <td>
                                <a href="user_profile.php?user_id=<?= $user['id'] ?>" class="edit-btn">Просмотр/Редактирование</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <section class="add-user-section">
            <h2>Добавить нового пользователя</h2>
            <form action="add_user.php" method="post" class="add-user-form">
                <div class="form-group">
                    <label for="full_name">ФИО:</label>
                    <input type="text" id="full_name" name="full_name" required>
                </div>
                <div class="form-group">
                    <label for="username">Логин:</label>
                    <input type="text" id="username" name="username" required>
                </div>
                <div class="form-group">
                    <label for="password">Пароль:</label>
                    <input type="password" id="password" name="password" required>
                </div>
                <div class="form-group">
                    <label for="role">Роль:</label>
                    <div class="custom-select">
                        <select id="role" name="role" required>
                            <option value="worker">Работник</option>
                            <option value="admin">Администратор</option>
                        </select>
                    </div>
                </div>
                <button type="submit" class="add-user-btn">Создать пользователя</button>
            </form>
        </section>
    </div>
</body>
</html>
