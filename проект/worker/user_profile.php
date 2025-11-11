<?php
session_start();
require_once '../db_connect.php';
require_once __DIR__ . '/../includes/application_helpers.php';

ensureStaffColumns($db);
$roleCatalog = require __DIR__ . '/../config/staff_roles.php';

// Проверка авторизации
if (empty($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

// Получение ID пользователя
$user_id = $_GET['user_id'] ?? null;

if (!$user_id) {
    header('Location: admin_page.php');
    exit;
}

// Получение данных пользователя
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user) {
    echo "Пользователь не найден.";
    exit;
}

// Обновление данных пользователя
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Удаление
    if (isset($_POST['delete_user'])) {
        $deleteStmt = $db->prepare("DELETE FROM users WHERE id = ?");
        if ($deleteStmt->execute([$user_id])) {
            header("Location: admin_page.php?deleted=1");
            exit;
        } else {
            echo "❌ Ошибка при удалении пользователя.";
        }
    }

    // Обновление (выполняется ТОЛЬКО если не было delete_user)
    if (!isset($_POST['delete_user'])) {
        $full_name = $_POST['full_name'];
        $username = $_POST['username'];
        $email = trim($_POST['email'] ?? '');
        $specialization = trim($_POST['specialization'] ?? '');
        $password = !empty($_POST['password']) ? password_hash($_POST['password'], PASSWORD_BCRYPT) : $user['password'];
        $role = $_POST['role'];

        if (!isset($roleCatalog[$role])) {
            if ($role === 'worker' && isset($roleCatalog['front_office'])) {
                $role = 'front_office';
            } else {
                echo "❌ Передана неизвестная роль.";
                exit;
            }
        }

        $updateStmt = $db->prepare("UPDATE users SET full_name = ?, username = ?, password = ?, role = ?, email = ?, specialization = ? WHERE id = ?");
        if ($updateStmt->execute([$full_name, $username, $password, $role, $email !== '' ? $email : null, $specialization !== '' ? $specialization : null, $user_id])) {
            header("Location: admin_page.php?updated=1");
            exit;
        } else {
            echo "❌ Ошибка при обновлении.";
        }
    }
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Редактирование пользователя</title>
    <link rel="stylesheet" href="../css/profile.css?v=<?php echo time(); ?>">
</head>
<body>
    <div class="snow"></div>
    <script src="../js/snow.js"></script>
    <div class="edit-user-container">
        <h1>Редактирование пользователя</h1>
        <form action="" method="post" class="edit-user-form">
            <!-- Обновление данных -->
            <div class="form-group">
                <label for="full_name">ФИО:</label>
                <input type="text" id="full_name" name="full_name" value="<?= htmlspecialchars($user['full_name']) ?>" required>
            </div>
            <!-- <div class="form-group">
                <label for="username">Логин:</label>
                <label type="text" id="username" name="username" value="<?= htmlspecialchars($user['username']) ?>" required></label>
            </div> -->
            <div class="form-group">
                <label for="username">Логин:</label>
                <input type="text" id="username" name="username" value="<?= htmlspecialchars($user['username']) ?>" required>
            </div>
            <div class="form-group">
                <label for="email">Email:</label>
                <input type="email" id="email" name="email" value="<?= htmlspecialchars($user['email'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="password">Новый пароль:</label>
                <input type="password" id="password" name="password">
            </div>
            <div class="form-group">
                <label for="role">Роль:</label>
                <select id="role" name="role" required>
                    <?php foreach ($roleCatalog as $roleKey => $roleMeta): ?>
                        <option value="<?= htmlspecialchars($roleKey) ?>" <?= $user['role'] === $roleKey ? 'selected' : '' ?>>
                            <?= htmlspecialchars($roleMeta['label'] ?? $roleKey) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="specialization">Специализация:</label>
                <input type="text" id="specialization" name="specialization" value="<?= htmlspecialchars($user['specialization'] ?? '') ?>">
            </div>
            <button type="submit" class="save-btn">Сохранить изменения</button>
        </form>

        <!-- Отдельная форма для удаления -->
        <form method="post" onsubmit="return confirm('Вы уверены, что хотите удалить этого пользователя?');" style="margin-top: 20px;">
            <input type="hidden" name="delete_user" value="1">
            <button type="submit" class="delete-btn">❌ Удалить пользователя</button>
        </form>
        <a href="admin_page.php" class="back-btn">Назад</a>
    </div>
</body>
</html>
