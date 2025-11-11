<?php
session_start();
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
require_once '../db_connect.php';
require_once __DIR__ . '/../includes/application_helpers.php';

$roleCatalog = require __DIR__ . '/../config/staff_roles.php';

ensureStaffColumns($db);

// Проверка авторизации
if (empty($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

if (isset($_POST['clear_queue'])) {
    $stmt = $db->prepare("DELETE FROM queue_users"); // название таблицы с очередью
    if ($stmt->execute()) {
        $message = "Очередь успешно очищена!";
    } else {
        $message = "Ошибка при очистке очереди.";
    }
}

// Получение списка всех пользователей
$stmt = $db->query("SELECT id, full_name, username, role, email, specialization FROM users ORDER BY full_name");
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);
$roleOptions = array_filter($roleCatalog, static fn($config) => is_array($config));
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
<?php if (isset($message)): ?>
    <div class="admin-message"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

    <div class="snow"></div>
    <script src="../js/snow.js"></script>
    <div class="admin-container">
        <header>
            <h1>Панель администратора</h1>
            <nav class="admin-nav">
                <a href="applications.php" class="nav-link">Заявления граждан</a>
                <a href="supervisor_dashboard.php" class="nav-link">Панель руководителя</a>
                <a href="specialist_workspace.php" class="nav-link">Рабочая область специалиста</a>
                <a href="worker_page.php" class="nav-link">Очередь сотрудников</a>
            </nav>
            <form method="post" onsubmit="return confirm('Ты уверен, что хочешь очистить очередь?');">
                <button type="submit" name="clear_queue" class="clear-queue-btn">🧹 Очистить очередь</button>
            </form>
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
                        <th>Email</th>
                        <th>Специализация</th>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                        <tr>
                            <td><?= htmlspecialchars($user['full_name']) ?></td>
                            <td><?= htmlspecialchars($user['username']) ?></td>
                            <td>
                                <span class="role-label" data-role="<?= htmlspecialchars($user['role']) ?>">
                                    <?= htmlspecialchars($roleCatalog[$user['role']]['label'] ?? $user['role']) ?>
                                </span>
                            </td>
                            <td><?= htmlspecialchars($user['email'] ?? '—') ?></td>
                            <td><?= htmlspecialchars($user['specialization'] ?? '—') ?></td>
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
                    <label for="email">Email (для уведомлений):</label>
                    <input type="email" id="email" name="email" placeholder="user@example.com">
                </div>
                <div class="form-group-inline">
                    <div class="form-group">
                        <label for="role">Роль:</label>
                        <div class="custom-select">
                            <select id="role" name="role" required>
                                <?php foreach ($roleOptions as $roleKey => $roleData): ?>
                                    <option value="<?= htmlspecialchars($roleKey) ?>">
                                        <?= htmlspecialchars($roleData['label'] ?? $roleKey) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="specialization">Специализация (для специалистов):</label>
                        <input type="text" id="specialization" name="specialization" placeholder="Напр. Соц.поддержка">
                    </div>
                </div>
                <button type="submit" class="add-user-btn">Создать пользователя</button>
            </form>
        </section>

        <section class="role-hints">
            <h2>Пояснение по ролям</h2>
            <ul>
                <?php foreach ($roleOptions as $roleKey => $roleData): ?>
                    <li>
                        <strong><?= htmlspecialchars($roleData['label'] ?? $roleKey) ?>:</strong>
                        <span><?= htmlspecialchars($roleData['description'] ?? 'Назначение роли не описано.') ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    </div>
</body>
</html>
