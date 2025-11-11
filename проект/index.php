<?php
session_start();
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/includes/application_helpers.php';

ensureApplicationTables($db);

// Получаем статистику для главной страницы
$submittedCount = (int)$db->query('SELECT COUNT(*) FROM applications')->fetchColumn();
$inProgressCount = (int)$db->query("SELECT COUNT(*) FROM applications WHERE status NOT IN ('Завершено', 'Отказано')")->fetchColumn();
$completedCount = (int)$db->query("SELECT COUNT(*) FROM applications WHERE status = 'Завершено'")->fetchColumn();

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Центр приёма обращений граждан</title>
    <link rel="stylesheet" href="css/portal.css?v=<?= time(); ?>">
</head>
<body>
    <span class="particle" style="width: 12px; height: 12px; top: 14%; left: 12%; animation-delay: 0s;"></span>
    <span class="particle" style="width: 18px; height: 18px; top: 68%; left: 78%; animation-delay: 2s;"></span>
    <span class="particle" style="width: 9px; height: 9px; top: 36%; left: 30%; animation-delay: 4s;"></span>
    <span class="particle" style="width: 15px; height: 15px; top: 58%; left: 52%; animation-delay: 1s;"></span>
    <span class="particle" style="width: 7px; height: 7px; top: 26%; left: 74%; animation-delay: 3s;"></span>
    <span class="particle" style="width: 20px; height: 20px; top: 84%; left: 18%; animation-delay: 5s;"></span>

    <div class="page-container">
        <header class="hero">
            <div>
                <h1>Единый портал обращений граждан</h1>
                <p>Подайте обращение, приложите необходимые документы и отслеживайте статус рассмотрения в режиме реального времени. Специалисты центра обработают заявку и уведомят о результате.</p>
                <div class="hero-actions">
                    <a class="btn-primary" href="submit_application.php">Подать заявление</a>
                    <a class="btn-secondary" href="track_application.php">Отследить статус</a>
                </div>
                <div class="hero-secondary-actions">
                    <a class="btn-ghost" href="queue_booking.php">Запись на личный приём</a>
                    <a class="btn-ghost" href="citizen_resources.php">Памятка заявителю</a>
                    <a class="btn-ghost" href="contacts.php">Контакты и график работы</a>
                </div>
            </div>
            <div>
                <div class="service-card">
                    <h3>Прозрачное рассмотрение</h3>
                    <p>Каждое действие фиксируется в истории заявки — вы всегда знаете, на каком этапе находится обращение.</p>
                </div>
            </div>
        </header>

        <section class="stats">
            <div class="stat-card">
                <h3>Поступило заявлений</h3>
                <p><?= number_format($submittedCount, 0, ',', ' '); ?></p>
            </div>
            <div class="stat-card">
                <h3>В работе</h3>
                <p><?= number_format($inProgressCount, 0, ',', ' '); ?></p>
            </div>
            <div class="stat-card">
                <h3>Успешно завершено</h3>
                <p><?= number_format($completedCount, 0, ',', ' '); ?></p>
            </div>
        </section>

        <div class="section-title">
            <h2>Популярные услуги</h2>
            <p>Поддерживаем основные направления обслуживания населения и предоставления государственных услуг.</p>
        </div>

        <section class="service-grid">
            <article class="service-card">
                <h3>Социальные выплаты</h3>
                <p>Назначение пособий, субсидий и иных мер социальной поддержки граждан.</p>
            </article>
            <article class="service-card">
                <h3>Регистрация недвижимости</h3>
                <p>Подготовка и подача заявлений на государственную регистрацию прав и кадастровый учет.</p>
            </article>
            <article class="service-card">
                <h3>Справки и выписки</h3>
                <p>Получение справок из государственных информационных систем и реестров.</p>
            </article>
            <article class="service-card">
                <h3>Бизнесу</h3>
                <p>Регистрация юридических лиц, оформление лицензий и разрешительной документации.</p>
            </article>
        </section>

        <section class="portal-shortcuts">
            <div class="shortcut-grid">
                <a class="shortcut-card" href="submit_application.php">
                    <span>Подать заявление</span>
                    <strong>Электронная форма</strong>
                    <p>Заполните обращение дистанционно и приложите необходимые документы.</p>
                </a>
                <a class="shortcut-card" href="track_application.php">
                    <span>Отследить статус</span>
                    <strong>Проверка по коду</strong>
                    <p>Введите код REQ-XXXX, чтобы узнать текущее состояние обращения.</p>
                </a>
                <a class="shortcut-card" href="queue_booking.php">
                    <span>Живая очередь</span>
                    <strong>Получить талон</strong>
                    <p>Запишитесь в электронную очередь и получите уведомление о подходе.</p>
                </a>
                <a class="shortcut-card" href="citizen_resources.php">
                    <span>Гид по услугам</span>
                    <strong>Памятка посетителю</strong>
                    <p>Соберите документы, изучите сроки и найдите ответы на частые вопросы.</p>
                </a>
            </div>
        </section>

        <section class="process">
            <div class="section-title">
                <h2>Как работает электронный приём обращений</h2>
                <p>Все этапы обработки обращения доступны в личном статус-трекере.</p>
            </div>
            <div class="process-steps">
                <div class="process-step">
                    <span>1</span>
                    <h3>Заполните обращение</h3>
                    <p>Опишите ситуацию, выберите услугу и прикрепите контактные данные для связи.</p>
                </div>
                <div class="process-step">
                    <span>2</span>
                    <h3>Получите код отслеживания</h3>
                    <p>Система сформирует индивидуальный код. С его помощью можно проверять статус в любое время.</p>
                </div>
                <div class="process-step">
                    <span>3</span>
                    <h3>Следите за обработкой</h3>
                    <p>Статусы обновляются специалистами центра: запрос дополнительных документов, рассмотрение, готовность решения.</p>
                </div>
                <div class="process-step">
                    <span>4</span>
                    <h3>Получите результат</h3>
                    <p>Когда обращение будет завершено, вы получите уведомление о возможности получения услуги.</p>
                </div>
            </div>
        </section>

        <section class="cta">
            <h2>Нужна консультация?</h2>
            <p>Свяжитесь с нашим оператором или посетите офлайн-офис. Электронное обращение поможет подготовить документы заранее и сократить время визита.</p>
            <div class="hero-actions" style="justify-content: center;">
                <a class="btn-primary" href="submit_application.php">Начать оформление</a>
                <a class="btn-secondary" href="contacts.php">Получить консультацию</a>
                <a class="btn-secondary" href="citizen_resources.php">Подготовить документы</a>
            </div>
        </section>

        <footer>
            Единый портал обращений граждан · Центр приёма и обработки обращений · <?= date('Y'); ?>
        </footer>
    </div>
</body>
</html>
