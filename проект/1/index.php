<?php
session_start();
require_once '../db_connect.php';
require_once '../includes/application_helpers.php';

ensureApplicationTables($db);

// Получаем количество активных очередей
$queueCountQuery = $db->query("SELECT COUNT(*) AS total FROM queues");
$queueCount = $queueCountQuery->fetch()['total'] ?? 0;

// Получаем количество активных пользователей
$userCountQuery = $db->query("SELECT COUNT(*) AS total FROM users WHERE role = 'front_office'");
$userCount = $userCountQuery->fetch()['total'] ?? 0;

// Получаем количество ожидающих в очереди
$waitingCountQuery = $db->query("SELECT COUNT(*) AS total FROM queue_users WHERE called_by_worker IS NULL");
$waitingCount = $waitingCountQuery->fetch()['total'] ?? 0;

// Статистика по обращениям
$appTotal = (int)$db->query('SELECT COUNT(*) FROM applications')->fetchColumn();
$appInWork = (int)$db->query("SELECT COUNT(*) FROM applications WHERE status NOT IN ('Завершено', 'Отказано')")->fetchColumn();
$appCompleted = (int)$db->query("SELECT COUNT(*) FROM applications WHERE status = 'Завершено'")->fetchColumn();

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Панель навигации</title>
    <link rel="stylesheet" href="style.css?v=<?= time(); ?>">
</head>
<body>
    <span class="particle" style="width: 12px; height: 12px; top: 14%; left: 12%; animation-delay: 0s;"></span>
    <span class="particle" style="width: 18px; height: 18px; top: 68%; left: 80%; animation-delay: 2s;"></span>
    <span class="particle" style="width: 9px; height: 9px; top: 38%; left: 32%; animation-delay: 4s;"></span>
    <span class="particle" style="width: 16px; height: 16px; top: 58%; left: 52%; animation-delay: 1s;"></span>
    <span class="particle" style="width: 7px; height: 7px; top: 26%; left: 72%; animation-delay: 3s;"></span>
    <span class="particle" style="width: 22px; height: 22px; top: 84%; left: 18%; animation-delay: 5s;"></span>

    <div class="navigation-shell">
        <header class="nav-header">
            <div class="nav-brand">
                <span class="brand-kicker">Центр приёма обращений</span>
                <h1>Панель навигации портала</h1>
                <p>Единое пространство для быстрого доступа к сервисам, мониторингу нагрузки и управлению командами обслуживания граждан.</p>
                <div class="brand-actions">
                    <a class="action-btn primary" target="_blank" href="../index.php">Открыть портал для граждан</a>
                    <a class="action-btn ghost" target="_blank" href="../queue_status.php">Табло очереди</a>
                </div>
            </div>
            <div class="status-panel">
                <div class="status-card">
                    <span>Активные очереди</span>
                    <strong><?= number_format($queueCount, 0, ',', ' '); ?></strong>
                </div>
                <div class="status-card">
                    <span>Сотрудники в смене</span>
                    <strong><?= number_format($userCount, 0, ',', ' '); ?></strong>
                </div>
                <div class="status-card">
                    <span>Ожидают приёма</span>
                    <strong><?= number_format($waitingCount, 0, ',', ' '); ?></strong>
                </div>
                <div class="status-card highlight">
                    <span>Обращения в работе</span>
                    <strong><?= number_format($appInWork, 0, ',', ' '); ?></strong>
                </div>
            </div>
        </header>

        <div class="nav-grid">
            <aside class="nav-menu">
                <h2>Основные разделы</h2>
                <nav>
                    <a target="_blank" href="../submit_application.php">📥 Приём заявлений</a>
                    <a target="_blank" href="../track_application.php">🔍 Отслеживание статуса</a>
                    <a target="_blank" href="../worker/applications.php">🗂 Управление обращениями</a>
                    <a target="_blank" href="../worker/specialist_workspace.php">🛠 Рабочая зона специалиста</a>
                    <a target="_blank" href="../worker/supervisor_dashboard.php">📋 Кабинет руководителя смены</a>
                    <a target="_blank" href="../worker/admin_page.php">🛡 Администрирование</a>
                    <a target="_blank" href="../contacts.php">☎ Контактный центр</a>
                </nav>
                <div class="menu-note">
                    Для доступа к внутренним разделам используйте учётную запись сотрудника.
                </div>
            </aside>

            <main class="nav-content">
                <section class="spotlight">
                    <h2>Сводка по обращениям</h2>
                    <div class="spotlight-cards">
                        <article>
                            <span>Всего</span>
                            <strong><?= number_format($appTotal, 0, ',', ' '); ?></strong>
                        </article>
                        <article>
                            <span>В обработке</span>
                            <strong><?= number_format($appInWork, 0, ',', ' '); ?></strong>
                        </article>
                        <article>
                            <span>Завершено</span>
                            <strong><?= number_format($appCompleted, 0, ',', ' '); ?></strong>
                        </article>
                        <article>
                            <span>Ожидают офлайн-приёма</span>
                            <strong><?= number_format($waitingCount, 0, ',', ' '); ?></strong>
                        </article>
                    </div>
                </section>

                <section class="quick-links">
                    <h3>Быстрые действия</h3>
                    <div class="quick-actions">
                        <a target="_blank" href="../worker/login.php">🔐 Авторизация сотрудников</a>
                        <a target="_blank" href="../docs/deployment_guide.md">📘 Инструкции по развёртыванию</a>
                        <a target="_blank" href="../docs/mail_setup.md">✉ Подключение почтового ящика</a>
                        <a target="_blank" href="../database/migrations/001_portal_schema.sql">🗄 Структура базы данных</a>
                    </div>
                </section>

                <section class="logbook">
                    <h3>Памятка оператора</h3>
                    <ul>
                        <li>Проверяйте, чтобы все обращения имели ответственного исполнителя и срок исполнения.</li>
                        <li>Используйте вкладку «Рабочая зона специалиста» для добавления заметок и внутренней переписки.</li>
                        <li>Руководитель смены может переназначить обращения и контролировать перегруженность сотрудников.</li>
                    </ul>
                </section>
            </main>
        </div>
    </div>
</body>
</html>
