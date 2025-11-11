<?php
session_start();
include 'navigation.php';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="style_poli.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <title>Контакты</title>
</head>
<body>
    <div class="contact-container">
        <h1>Контакты</h1>
        <p>Если у вас есть вопросы, свяжитесь с нами:</p>
        <ul>
            <li><i class="fas fa-user"></i> вопросы по сайту: Дмитрий Никишин</li>
            <li><i class="fas fa-phone-alt"></i> Телефон: +7 (966) 197 66-35</li>
            <li><i class="fab fa-telegram"></i> telegram: <a href="https://t.me/Deffsss" target="_blank">@Deffsss</a></li>
            <li><i class="fas fa-envelope"></i> Email: не указано</li>
            <li><i class="fas fa-user"></i> вопросы по Студенческому Совету: Дмитрий Барски</li>
            <li><i class="fab fa-telegram"></i> telegram: <a href="https://t.me/Magic1q" target="_blank">@Magic1q</a></li>
            <li><i class="fas fa-envelope"></i> Email: не указано</li>
            <li><i class="fas fa-map-marker-alt"></i> Адрес: МОСКВА, МОСФИЛЬМОВСКАЯ, ДОМ 35</li>
        </ul>
    </div>
</body>
</html>
