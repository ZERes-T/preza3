<?php
session_start();
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
require_once '../db_connect.php';
require_once __DIR__ . '/../includes/application_helpers.php';

ensureStaffColumns($db);
$roleCatalog = require __DIR__ . '/../config/staff_roles.php';
$roleDestinations = [];
foreach ($roleCatalog as $roleKey => $meta) {
    if (!is_array($meta)) {
        continue;
    }
    $roleDestinations[$roleKey] = $meta['route'] ?? null;
}

// Проверка уже залогиненного
if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    $role = $_SESSION['role'];
    $destination = $roleDestinations[$role] ?? null;

    if ($destination) {
        header('Location: ' . $destination);
        exit;
    }

    session_unset();
    session_destroy();
    header('Location: login.php');
    exit;
}

$error = '';
$success = false;
$target = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['username'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    $stmt = $db->prepare("SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1");
    $stmt->execute([$identifier, $identifier]);
    $user = $stmt->fetch();

    if ($user) {
        $storedPassword = (string)($user['password'] ?? '');
        $passwordInfo = password_get_info($storedPassword);
        $isHashed = !empty($storedPassword) && $passwordInfo['algo'] !== 0;
        $passwordValid = false;

        if ($isHashed) {
            $passwordValid = password_verify($password, $storedPassword);
            if ($passwordValid && password_needs_rehash($storedPassword, PASSWORD_BCRYPT)) {
                $rehash = $db->prepare('UPDATE users SET password = ? WHERE id = ?');
                $rehash->execute([password_hash($password, PASSWORD_BCRYPT), $user['id']]);
            }
        } elseif ($storedPassword !== '') {
            $legacyMd5 = md5($password);
            $passwordValid = hash_equals($storedPassword, $password) || hash_equals($storedPassword, $legacyMd5);
            if ($passwordValid) {
                $rehash = $db->prepare('UPDATE users SET password = ? WHERE id = ?');
                $rehash->execute([password_hash($password, PASSWORD_BCRYPT), $user['id']]);
            }
        }

        if ($passwordValid) {
            $normalizedRole = $user['role'];
            if (!isset($roleCatalog[$normalizedRole]) && $normalizedRole === 'worker' && isset($roleCatalog['front_office'])) {
                $normalizedRole = 'front_office';
            }

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['role'] = $normalizedRole;
            $_SESSION['user_name'] = $user['full_name'] ?? $user['username'];
            $success = true;

            $target = $roleDestinations[$normalizedRole] ?? 'worker_page.php';
        } else {
            $error = 'Неверный логин или пароль.';
        }
    } else {
        $error = 'Неверный логин или пароль.';
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Авторизация</title>
    <link rel="stylesheet" href="../css/login.css?v=<?= time(); ?>">
</head>
<body>
    <?php if ($success): ?>
        <div class="login-container">
            <h2>✅ Вход выполнен успешно</h2>
            <p>Перенаправляем...</p>
        </div>
        <script>
            // Удаляем текущую страницу из истории, чтобы "назад" не возвращал сюда
            history.replaceState(null, null, location.href);
            setTimeout(() => {
                window.location.href = '<?= $target ?>';
            }, 1200);
        </script>
    <?php else: ?>
        <div class="login-container">
            <form id="login-form" method="POST" class="login-form" autocomplete="on">
                <h1>Вход</h1>
                <?php if ($error): ?>
                    <p class="error"><?= htmlspecialchars($error) ?></p>
                <?php endif; ?>
                <input type="text" name="username" placeholder="Логин" required autocomplete="username">
                <input type="password" name="password" placeholder="Пароль" required autocomplete="current-password">
                <button type="submit">Войти</button>
            </form>
        </div>
    <?php endif; ?>

    <canvas id="backgroundCanvas"></canvas>
    <script src="../js/login.js?v=<?= time(); ?>"></script>
</body>
</html>
