<?php
session_start();
require_once '../db_connect.php';

// Если пользователь уже авторизован, перенаправляем на страницу работника
// if (!empty($_SESSION['user_id'])) {
//     header('Location: worker_page.php');
//     exit;
// }

// Логика обработки логина
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    $stmt = $db->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['role'] = $user['role'];
        if ($user['role'] === 'admin') {
            header('Location: admin_page.php');
        } else {
            header('Location: worker_page.php');
        }
        exit;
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
    <link rel="stylesheet" href="../css/login.css?v=<?php echo time(); ?>">
</head>
<body>
    <div class="login-container">
        <form method="POST" class="login-form">
            <h1>Вход</h1>
            <?php if ($error): ?>
                <p class="error"><?= htmlspecialchars($error) ?></p>
            <?php endif; ?>
            <input type="text" name="username" placeholder=" Логин" required>
            <input type="password" name="password" placeholder=" Пароль" required>
            <button type="submit">Войти</button>
        </form>
    </div>
    <canvas id="backgroundCanvas"></canvas>
    <script src="../js/login.js?v=<?php echo time(); ?>"></script>
</body>
</html>
