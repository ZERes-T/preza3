<?php
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Получаем введённый пароль
    $plain_password = $_POST['password'];

    // Хешируем пароль
    $hashed_password = password_hash($plain_password, PASSWORD_DEFAULT);
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Хеширование пароля</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            margin: 0;
            background-color: #f4f4f9;
        }

        .container {
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
            width: 300px;
        }

        .container h2 {
            text-align: center;
            margin-bottom: 20px;
        }

        input[type="password"], button {
            width: 100%;
            padding: 10px;
            margin: 10px 0;
            border: 1px solid #ccc;
            border-radius: 4px;
        }

        input[type="password"]:focus, button:focus {
            border-color: #5cb85c;
            outline: none;
        }

        .result {
            margin-top: 20px;
            padding: 10px;
            background-color: #f0f0f0;
            border-radius: 4px;
            word-wrap: break-word;
            white-space: pre-wrap;
        }

        .note {
            font-size: 0.9em;
            color: #888;
            text-align: center;
        }
    </style>
</head>
<body>

<div class="container">
    <h2>Хеширование пароля</h2>
    <form method="POST">
        <input type="password" name="password" placeholder="Введите пароль" required>
        <button type="submit">Хешировать пароль</button>
    </form>

    <?php if (isset($hashed_password)): ?>
        <div class="result">
            <h4>Хеш пароля:</h4>
            <p><?php echo $hashed_password; ?></p>
        </div>
    <?php endif; ?>

    <p class="note">Введите пароль и получите его хеш, который можно использовать для безопасного хранения.</p>
</div>

</body>
</html>
