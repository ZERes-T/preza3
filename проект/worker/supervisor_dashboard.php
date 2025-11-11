<?php
session_start();
require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../includes/application_helpers.php';
require_once __DIR__ . '/../includes/notification_service.php';

if (empty($_SESSION['user_id']) || !in_array($_SESSION['role'], ['supervisor', 'admin'], true)) {
    header('Location: login.php');
    exit;
}

ensureApplicationTables($db);
ensureStaffColumns($db);

$message = null;
$error = null;
$priorityOptions = ['Низкий', 'Средний', 'Высокий', 'Критический'];
$resolvedStatuses = ['Решение принято', 'Готово к выдаче', 'Завершено', 'Отказано'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_application'])) {
    $applicationId = (int)($_POST['application_id'] ?? 0);
    $specialistId = (int)($_POST['specialist_id'] ?? 0);
    $priority = $_POST['priority'] ?? 'Средний';
    $dueDateRaw = trim($_POST['due_date'] ?? '');

    if ($applicationId <= 0 || $specialistId <= 0) {
        $error = 'Выберите обращение и сотрудника.';
    } elseif (!in_array($priority, $priorityOptions, true)) {
        $error = 'Выберите приоритет из списка.';
    } else {
        $dueDateSql = null;
        if ($dueDateRaw !== '') {
            $dueDate = DateTime::createFromFormat('Y-m-d', $dueDateRaw);
            if (!$dueDate) {
                $error = 'Укажите срок в формате ГГГГ-ММ-ДД.';
            } else {
                $dueDateSql = $dueDate->format('Y-m-d');
            }
        }

        if ($error === null) {
            $appStmt = $db->prepare('SELECT id FROM applications WHERE id = ?');
            $appStmt->execute([$applicationId]);
            $applicationExists = (bool)$appStmt->fetchColumn();

            $specStmt = $db->prepare("SELECT id, full_name, specialization FROM users WHERE id = ? AND role = 'specialist'");
            $specStmt->execute([$specialistId]);
            $specialist = $specStmt->fetch(PDO::FETCH_ASSOC);

            if (!$applicationExists) {
                $error = 'Обращение не найдено.';
            } elseif (!$specialist) {
                $error = 'Выбранный сотрудник не имеет роли специалиста.';
            } else {
                upsertApplicationAssignment(
                    $db,
                    $applicationId,
                    $specialistId,
                    $specialist['specialization'] ? 'Специалист — ' . $specialist['specialization'] : 'Специалист',
                    $priority,
                    $dueDateSql
                );
                notifySpecialistAssignment($db, $applicationId, $specialistId);
                $message = 'Обращение назначено специалисту ' . $specialist['full_name'];
                if ($dueDateSql) {
                    $message .= ' со сроком до ' . date('d.m.Y', strtotime($dueDateSql));
                }
            }
        }
    }
}

$statusCounts = fetchApplicationCountsByStatus($db);
$totalApplications = array_sum($statusCounts);
$awaitingCount = $statusCounts['Получено'] ?? 0;
$inProgressCount = ($statusCounts['В обработке'] ?? 0) + ($statusCounts['На рассмотрении специалиста'] ?? 0);
$resolvedCount = ($statusCounts['Решение принято'] ?? 0) + ($statusCounts['Готово к выдаче'] ?? 0) + ($statusCounts['Завершено'] ?? 0);

$todayCount = (int)$db->query('SELECT COUNT(*) FROM applications WHERE DATE(submitted_at) = CURDATE()')->fetchColumn();
$unassignedApplications = fetchUnassignedApplications($db);
$specialists = fetchSpecialists($db);
$specialistWorkload = fetchSpecialistWorkload($db);
$overdueAssignments = (int)$db->query(
    "SELECT COUNT(*) FROM application_assignments aa "
    . "INNER JOIN applications a ON a.id = aa.application_id "
    . "WHERE aa.due_date IS NOT NULL AND aa.due_date < CURDATE() "
    . "AND a.status NOT IN ('Решение принято','Готово к выдаче','Завершено','Отказано')"
)->fetchColumn();

$assignmentsStmt = $db->query(
    'SELECT a.tracking_code, a.service_category, u.full_name, aa.assigned_role, aa.priority, aa.due_date, aa.assigned_at '
    . 'FROM application_assignments aa '
    . 'LEFT JOIN applications a ON a.id = aa.application_id '
    . 'LEFT JOIN users u ON u.id = aa.assigned_to '
    . 'ORDER BY aa.assigned_at DESC LIMIT 10'
);
$recentAssignments = $assignmentsStmt->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Панель руководителя — Обращения граждан</title>
    <link rel="stylesheet" href="../css/staff_dashboards.css?v=<?= time(); ?>">
</head>
<body class="staff-theme">
    <div class="particle-layer"></div>
    <div class="staff-wrapper">
        <header class="staff-header">
            <div>
                <h1>Панель руководителя</h1>
                <p>Управление загрузкой специалистов и мониторинг обращений</p>
            </div>
            <nav>
                <a href="admin_page.php">Администрирование</a>
                <a href="applications.php">Общий список</a>
                <a href="specialist_workspace.php">Рабочая область специалиста</a>
                <a href="logout.php" class="logout">Выход</a>
            </nav>
        </header>

        <?php if ($message): ?>
            <div class="alert success"><?= htmlspecialchars($message); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert error"><?= htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <section class="metrics-grid">
            <article class="metric-card">
                <span class="label">Всего обращений</span>
                <span class="value"><?= $totalApplications; ?></span>
            </article>
            <article class="metric-card">
                <span class="label">Получено сегодня</span>
                <span class="value"><?= $todayCount; ?></span>
            </article>
            <article class="metric-card">
                <span class="label">Ожидают назначения</span>
                <span class="value"><?= count($unassignedApplications); ?></span>
            </article>
            <article class="metric-card">
                <span class="label">В работе специалистов</span>
                <span class="value"><?= $inProgressCount; ?></span>
            </article>
            <article class="metric-card">
                <span class="label">Завершено</span>
                <span class="value"><?= $resolvedCount; ?></span>
            </article>
            <article class="metric-card">
                <span class="label">Просрочено</span>
                <span class="value"><?= $overdueAssignments; ?></span>
            </article>
        </section>

        <section class="panel">
            <div class="panel-header">
                <h2>Назначение обращений специалистам</h2>
                <p>Выберите подходящего специалиста в зависимости от специализации и загрузки.</p>
            </div>
            <?php if (empty($specialists)): ?>
                <p class="muted">Добавьте в систему сотрудников с ролью «Специалист по обращениям», чтобы использовать назначение.</p>
            <?php endif; ?>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Код</th>
                            <th>Заявитель</th>
                            <th>Услуга</th>
                            <th>Поступило</th>
                            <th>Назначить</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($unassignedApplications)): ?>
                            <tr>
                                <td colspan="5" class="muted">Все обращения распределены между специалистами.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($unassignedApplications as $application): ?>
                                <tr>
                                    <td><?= htmlspecialchars($application['tracking_code']); ?></td>
                                    <td><?= htmlspecialchars($application['applicant_name']); ?></td>
                                    <td><?= htmlspecialchars($application['service_category']); ?></td>
                                    <td><?= date('d.m.Y H:i', strtotime($application['submitted_at'])); ?></td>
                                    <td>
                                        <form method="post" class="assign-form">
                                            <input type="hidden" name="application_id" value="<?= (int)$application['id']; ?>">
                                            <input type="hidden" name="assign_application" value="1">
                                            <select name="specialist_id" required>
                                                <option value="" disabled selected>Выберите</option>
                                                <?php foreach ($specialists as $specialist): ?>
                                                    <option value="<?= (int)$specialist['id']; ?>">
                                                        <?= htmlspecialchars($specialist['full_name']); ?>
                                                        <?php if (!empty($specialist['specialization'])): ?>
                                                            — <?= htmlspecialchars($specialist['specialization']); ?>
                                                        <?php endif; ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <select name="priority">
                                                <?php foreach ($priorityOptions as $option): ?>
                                                    <option value="<?= htmlspecialchars($option); ?>" <?= $option === 'Средний' ? 'selected' : ''; ?>><?= htmlspecialchars($option); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <input type="date" name="due_date" placeholder="Срок">
                                            <button type="submit">Назначить</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel">
            <div class="panel-header">
                <h2>Загрузка специалистов</h2>
                <p>Контролируйте баланс обращений и своевременность исполнения.</p>
            </div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Специалист</th>
                            <th>Специализация</th>
                            <th>Всего</th>
                            <th>Активных</th>
                            <th>Просрочено</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($specialistWorkload)): ?>
                            <tr>
                                <td colspan="5" class="muted">Добавьте специалистов и распределите обращения, чтобы увидеть статистику.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($specialistWorkload as $row): ?>
                                <?php $overdue = (int)($row['overdue'] ?? 0); ?>
                                <tr class="<?= $overdue > 0 ? 'warning-row' : ''; ?>">
                                    <td><?= htmlspecialchars($row['full_name']); ?></td>
                                    <td><?= htmlspecialchars($row['specialization'] ?? '—'); ?></td>
                                    <td><?= (int)($row['total'] ?? 0); ?></td>
                                    <td><?= (int)($row['active'] ?? 0); ?></td>
                                    <td><?= $overdue; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel">
            <div class="panel-header">
                <h2>Последние назначения</h2>
                <p>Контролируйте актуальность распределения и загрузку специалистов.</p>
            </div>
            <ul class="timeline">
                <?php if (empty($recentAssignments)): ?>
                    <li class="timeline-item muted">Назначений пока не было.</li>
                <?php else: ?>
                    <?php foreach ($recentAssignments as $item): ?>
                        <li class="timeline-item">
                            <span class="time"><?= date('d.m.Y H:i', strtotime($item['assigned_at'])); ?></span>
                            <span class="title"><?= htmlspecialchars($item['tracking_code']); ?></span>
                            <span class="detail">Назначено: <?= htmlspecialchars($item['full_name'] ?? 'Неизвестно'); ?></span>
                            <?php if (!empty($item['service_category'])): ?>
                                <span class="detail">Услуга: <?= htmlspecialchars($item['service_category']); ?></span>
                            <?php endif; ?>
                            <?php if (!empty($item['assigned_role'])): ?>
                                <span class="detail">Роль: <?= htmlspecialchars($item['assigned_role']); ?></span>
                            <?php endif; ?>
                            <?php if (!empty($item['priority'])): ?>
                                <span class="detail">Приоритет: <?= htmlspecialchars($item['priority']); ?></span>
                            <?php endif; ?>
                            <?php if (!empty($item['due_date'])): ?>
                                <?php $isRecentOverdue = strtotime($item['due_date']) < strtotime('today'); ?>
                                <span class="detail<?= $isRecentOverdue ? ' warning' : ''; ?>">Срок: <?= date('d.m.Y', strtotime($item['due_date'])); ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
        </section>
    </div>
</body>
</html>
