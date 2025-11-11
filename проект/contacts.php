<?php
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/includes/queue_helpers.php';

$queues = fetchQueueOverview($db);
$totalWaiting = array_sum(array_column($queues, 'waiting'));
$topQueues = array_slice($queues, 0, 3);

$contactChannels = [
    [
        'label' => 'Контакт-центр',
        'value' => '+7 (495) 123-45-67',
        'description' => 'Работаем ежедневно с 08:00 до 20:00. Перенаправим на профильного специалиста.',
    ],
    [
        'label' => 'Электронная почта',
        'value' => 'info@civic-portal.ru',
        'description' => 'Приём обращений и документов в электронном виде. Ответ в течение одного рабочего дня.',
    ],
    [
        'label' => 'Горячая линия',
        'value' => '122',
        'description' => 'Круглосуточные консультации по срочным ситуациям и льготным программам.',
    ],
];

$offices = [
    [
        'name' => 'Центральный офис приёма граждан',
        'address' => 'Москва, ул. Мосфильмовская, д. 35',
        'hours' => 'Пн–Пт: 09:00–20:00 · Сб: 09:00–16:00 · Вс: выходной',
        'phone' => '+7 (495) 123-45-67, доб. 101',
        'email' => 'central@civic-portal.ru',
    ],
    [
        'name' => 'Удалённая приёмная (онлайн)',
        'address' => 'Доступна на портале 24/7',
        'hours' => 'Обращения обрабатываются в течение двух часов в рабочее время.',
        'phone' => '+7 (495) 123-45-67, доб. 777',
        'email' => 'digital@civic-portal.ru',
    ],
];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Контакты и график работы</title>
    <link rel="stylesheet" href="css/portal.css?v=<?= time(); ?>">
</head>
<body class="compact-page">
    <span class="particle" style="width: 12px; height: 12px; top: 12%; left: 8%; animation-delay: 0s;"></span>
    <span class="particle" style="width: 18px; height: 18px; top: 74%; left: 72%; animation-delay: 2s;"></span>
    <span class="particle" style="width: 8px; height: 8px; top: 34%; left: 28%; animation-delay: 3s;"></span>
    <span class="particle" style="width: 16px; height: 16px; top: 58%; left: 52%; animation-delay: 5s;"></span>

    <div class="page-container">
        <header class="hero">
            <div>
                <h1>Контакты центра приёма обращений</h1>
                <p>Свяжитесь с операторами, запишитесь на личный приём или получите консультацию онлайн. Мы подскажем, какие документы подготовить и как ускорить рассмотрение обращения.</p>
                <div class="hero-actions">
                    <a class="btn-primary" href="queue_booking.php">Записаться на личный приём</a>
                    <a class="btn-secondary" href="submit_application.php">Подать обращение онлайн</a>
                </div>
            </div>
            <div class="service-card">
                <h3>Обновление статуса</h3>
                <p>Сейчас ожидают в очередях: <strong><?= number_format($totalWaiting, 0, ',', ' '); ?></strong> граждан.</p>
                <p>Среднее время ответа контакт-центра — 3 минуты.</p>
            </div>
        </header>

        <section class="stats">
            <?php foreach ($contactChannels as $channel): ?>
                <div class="stat-card">
                    <h3><?= htmlspecialchars($channel['label']); ?></h3>
                    <p class="big-text"><?= htmlspecialchars($channel['value']); ?></p>
                    <p class="muted"><?= htmlspecialchars($channel['description']); ?></p>
                </div>
            <?php endforeach; ?>
        </section>

        <div class="section-title">
            <h2>Адреса и графики работы</h2>
            <p>Выберите удобный способ обращения — посещение офиса, звонок или цифровые сервисы.</p>
        </div>

        <section class="service-grid">
            <?php foreach ($offices as $office): ?>
                <article class="service-card">
                    <h3><?= htmlspecialchars($office['name']); ?></h3>
                    <p><strong>Адрес:</strong> <?= htmlspecialchars($office['address']); ?></p>
                    <p><strong>График:</strong> <?= htmlspecialchars($office['hours']); ?></p>
                    <p><strong>Телефон:</strong> <?= htmlspecialchars($office['phone']); ?></p>
                    <p><strong>Email:</strong> <?= htmlspecialchars($office['email']); ?></p>
                </article>
            <?php endforeach; ?>
        </section>

        <?php if ($topQueues): ?>
            <div class="section-title">
                <h2>Популярные направления сегодня</h2>
                <p>Направления с наибольшей загрузкой. Запишитесь заранее, чтобы сократить ожидание.</p>
            </div>
            <section class="service-grid">
                <?php foreach ($topQueues as $queue): ?>
                    <article class="service-card">
                        <h3><?= htmlspecialchars($queue['name']); ?></h3>
                        <p>Сейчас ожидают: <strong><?= (int)$queue['waiting']; ?></strong></p>
                        <p>Талон категории <?= htmlspecialchars($queue['letter']); ?> доступен через электронную запись.</p>
                        <a class="btn-secondary" href="queue_booking.php">Записаться</a>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <section class="cta">
            <h2>Нужна персональная консультация?</h2>
            <p>Задайте вопрос оператору в чате, оформите талон на удобное время или отправьте документы в электронную приёмную.</p>
            <div class="hero-actions" style="justify-content: center;">
                <a class="btn-primary" href="queue_booking.php">Выбрать время визита</a>
                <a class="btn-secondary" href="track_application.php">Проверить статус обращения</a>
                <a class="btn-secondary" href="docs/email_account_setup.md" target="_blank">Подключить уведомления по почте</a>
            </div>
        </section>

        <footer>
            Центр приёма обращений граждан · <?= date('Y'); ?>
        </footer>
    </div>
</body>
</html>
