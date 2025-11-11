<?php
if ($_SERVER['REMOTE_ADDR'] !== '127.0.0.1' && $_SERVER['REMOTE_ADDR'] !== '::1') {
    require_once '../404.php';
    die();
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
            <input type="text" name="username" placeholder=" Логин" required>
            <input type="password" name="password" placeholder=" Пароль" required>
            <button type="submit">Войти</button>
        </form>
    </div>
    <canvas id="backgroundCanvas"></canvas>
    <script src="../js/login.js?v=<?php echo time(); ?>"></script>
</body>
</html>
