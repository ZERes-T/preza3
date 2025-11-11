<?php
require_once __DIR__ . '/db_connect.php';

$queueStmt = $db->query("SELECT name, letter FROM queues ORDER BY id ASC");
$queues = $queueStmt ? $queueStmt->fetchAll(PDO::FETCH_ASSOC) : [];

$preVisitChecklist = [
    'Паспорт гражданина РФ или иной документ, удостоверяющий личность.',
    'Документы-основания по выбранной услуге (договор, свидетельства, решения судов).',
    'Доверенность, если обращение подаётся представителем.',
    'Контактный телефон и электронная почта для уведомлений.',
];

$faq = [
    [
        'question' => 'Нужно ли записываться заранее?',
        'answer' => 'Вы можете подать обращение онлайн или оформить талон в электронной очереди. Для приёма без ожидания рекомендуем воспользоваться записью через раздел «Живая очередь».',
    ],
    [
        'question' => 'Как узнать о готовности услуги?',
        'answer' => 'Используйте код формата REQ-YYMMDD-XXXXXX, указанный при подаче. Проверьте статус на странице отслеживания или дождитесь уведомления на электронную почту.',
    ],
    [
        'question' => 'Можно ли получить консультацию перед визитом?',
        'answer' => 'Да. На странице контактов указаны телефоны и адреса электронных приёмных. Также вы можете заказать обратный звонок в разделе «Получить консультацию».',
    ],
];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Памятка посетителю</title>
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
                <h1>Гид посетителя центра приёма обращений</h1>
                <p>Подготовьтесь к визиту заранее: соберите документы, выберите удобное время и узнайте, как отслеживать результат рассмотрения обращения.</p>
                <div class="hero-actions">
                    <a class="btn-primary" href="submit_application.php">Подать заявление онлайн</a>
                    <a class="btn-secondary" href="queue_booking.php">Получить талон в очереди</a>
                </div>
            </div>
        </header>

        <section class="stats">
            <div class="stat-card">
                <h3>Перед визитом</h3>
                <ul>
                    <?php foreach ($preVisitChecklist as $item): ?>
                        <li><?= htmlspecialchars($item) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="stat-card">
                <h3>Часы работы</h3>
                <p>Пн–Пт: 9:00–20:00<br>Сб: 9:00–16:00<br>Вс: выходной</p>
                <p class="muted">Точные графики отделений уточняйте в разделе контактов.</p>
            </div>
            <div class="stat-card">
                <h3>Онлайн сервисы</h3>
                <ul>
                    <li><a href="track_application.php">Проверка статуса обращения</a></li>
                    <li><a href="contacts.php">Контакты и консультации</a></li>
                    <li><a href="queue_booking.php">Запись на личный приём</a></li>
                    <li><a href="queue_status.php">Монитор очереди</a></li>
                </ul>
            </div>
        </section>

        <div class="section-title">
            <h2>Очереди центра</h2>
            <p>Выберите направление заранее, чтобы сотрудник быстрее принял ваше обращение.</p>
        </div>

        <section class="service-grid">
            <?php if (!empty($queues)): ?>
                <?php foreach ($queues as $queue): ?>
                    <article class="service-card">
                        <h3><?= htmlspecialchars($queue['name']) ?></h3>
                        <p>Талон категории <?= htmlspecialchars($queue['letter'] ?? '—') ?> выдаётся автоматически в киоске самообслуживания или онлайн.</p>
                    </article>
                <?php endforeach; ?>
            <?php else: ?>
                <article class="service-card">
                    <h3>Очереди не настроены</h3>
                    <p>Администратору необходимо добавить направления в таблицу <code>queues</code>, чтобы они отображались здесь и в киоске.</p>
                </article>
            <?php endif; ?>
        </section>

        <section class="process">
            <div class="section-title">
                <h2>Частые вопросы</h2>
                <p>Собрали ключевую информацию, которая поможет пройти процедуру без задержек.</p>
            </div>
            <div class="process-steps">
                <?php foreach ($faq as $item): ?>
                    <div class="process-step">
                        <span>?</span>
                        <h3><?= htmlspecialchars($item['question']) ?></h3>
                        <p><?= htmlspecialchars($item['answer']) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="cta">
            <h2>Нужна помощь?</h2>
            <p>Обратитесь в колл-центр или посетите офис. Специалисты помогут подобрать услугу и проверить комплект документов.</p>
            <div class="hero-actions" style="justify-content: center;">
                <a class="btn-primary" href="contacts.php">Связаться с оператором</a>
                <a class="btn-secondary" href="submit_application.php">Подать обращение</a>
            </div>
        </section>

        <footer>
            Единый портал обращений граждан · <?= date('Y'); ?>
        </footer>
    </div>
</body>
</html>
