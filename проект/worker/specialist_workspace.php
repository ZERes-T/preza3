<?php
session_start();
require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../includes/application_helpers.php';
require_once __DIR__ . '/../includes/notification_service.php';
require_once __DIR__ . '/../includes/security.php';

if (empty($_SESSION['user_id']) || !in_array($_SESSION['role'], ['specialist', 'admin'], true)) {
    header('Location: login.php');
    exit;
}

$specialistId = (int)$_SESSION['user_id'];
$role = $_SESSION['role'];

ensureApplicationTables($db);
ensureStaffColumns($db);

$profileStmt = $db->prepare('SELECT full_name, email FROM users WHERE id = ?');
$profileStmt->execute([$specialistId]);
$currentUser = $profileStmt->fetch(PDO::FETCH_ASSOC) ?: [];

$statusOptions = getApplicationStatusOptions();
$priorityOptions = ['Низкий', 'Средний', 'Высокий', 'Критический'];
$resolvedStatuses = ['Решение принято', 'Готово к выдаче', 'Завершено', 'Отказано'];
$message = null;
$error = null;
$csrfToken = getCsrfToken();

$workspaceUserId = $role === 'admin' && isset($_GET['user']) ? (int)$_GET['user'] : $specialistId;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Сессия формы истекла. Обновите страницу и попробуйте снова.';
    } else {
        $action = $_POST['action'] ?? 'update_status';

        if ($action === 'update_status') {
            if (!isset($_POST['application_id'], $_POST['status'])) {
                $error = 'Не переданы необходимые данные.';
            } else {
                $applicationId = (int)$_POST['application_id'];
                $status = trim($_POST['status']);
                $comment = trim($_POST['comment'] ?? '');

            $assignedStmt = $db->prepare('SELECT assigned_to FROM application_assignments WHERE application_id = ?');
            $assignedStmt->execute([$applicationId]);
            $assignedTo = (int)$assignedStmt->fetchColumn();
            $isAssigned = $assignedTo > 0 && $assignedTo === $workspaceUserId;

            if ($applicationId <= 0) {
                $error = 'Некорректный идентификатор обращения.';
            } elseif (!in_array($status, $statusOptions, true)) {
                $error = 'Недопустимый статус.';
            } elseif (!$isAssigned && $role !== 'admin') {
                $error = 'Это обращение не назначено вам.';
            } else {
                try {
                    $db->beginTransaction();
                    $updateStmt = $db->prepare('UPDATE applications SET status = ?, updated_at = NOW() WHERE id = ?');
                    $updateStmt->execute([$status, $applicationId]);

                    $historyStmt = $db->prepare('INSERT INTO application_updates (application_id, status, comment, updated_by) VALUES (?, ?, ?, ?)');
                    $historyStmt->execute([$applicationId, $status, $comment, $specialistId]);

                    $db->commit();
                    $notificationSent = sendStatusUpdateNotification($db, $applicationId, $status, $comment);
                    $message = $notificationSent
                        ? 'Статус обновлён и уведомление отправлено заявителю.'
                        : 'Статус обновлён. Email-уведомление не отправлено (нет адреса или требуется настройка почты).';
                } catch (Throwable $e) {
                    $db->rollBack();
                    $error = 'Не удалось сохранить изменения. Попробуйте позже.';
                }
            }
        }
        } elseif ($action === 'add_note') {
            $applicationId = (int)($_POST['application_id'] ?? 0);
            $note = trim($_POST['note'] ?? '');

        if ($applicationId <= 0 || $note === '') {
            $error = 'Введите текст заметки.';
        } else {
            $assignmentStmt = $db->prepare('SELECT assigned_to FROM application_assignments WHERE application_id = ?');
            $assignmentStmt->execute([$applicationId]);
            $assignedTo = (int)$assignmentStmt->fetchColumn();
            $isAssigned = $assignedTo > 0 && $assignedTo === $workspaceUserId;

            if (!$isAssigned && $role !== 'admin') {
                $error = 'Заметку может оставить только ответственный специалист.';
            } else {
                addApplicationNote($db, $applicationId, $specialistId, $note);
                $message = 'Заметка сохранена.';
            }
        }
        } elseif ($action === 'update_assignment') {
            $applicationId = (int)($_POST['application_id'] ?? 0);
            $priority = $_POST['priority'] ?? 'Средний';
        $dueDateRaw = trim($_POST['due_date'] ?? '');

        if ($applicationId <= 0) {
            $error = 'Некорректный идентификатор обращения.';
        } elseif (!in_array($priority, $priorityOptions, true)) {
            $error = 'Выберите приоритет из списка.';
        } else {
            $dueDateSql = null;
            if ($dueDateRaw !== '') {
                $dueDate = DateTime::createFromFormat('Y-m-d', $dueDateRaw);
                if (!$dueDate) {
                    $error = 'Неверный формат даты.';
                } else {
                    $dueDateSql = $dueDate->format('Y-m-d');
                }
            }

            if ($error === null) {
                $assignmentStmt = $db->prepare('SELECT assigned_to FROM application_assignments WHERE application_id = ?');
                $assignmentStmt->execute([$applicationId]);
                $assignedTo = (int)$assignmentStmt->fetchColumn();
                $isAssigned = $assignedTo > 0 && $assignedTo === $workspaceUserId;

                if (!$isAssigned && $role !== 'admin') {
                    $error = 'Параметры можно менять только для собственных обращений.';
                } elseif (!$assignedTo) {
                    $error = 'Сначала назначьте обращение в работу.';
                } else {
                    updateAssignmentAttributes($db, $applicationId, [
                        'priority' => $priority,
                        'due_date' => $dueDateSql,
                    ]);
                    $message = 'Приоритет и срок обновлены.';
                }
            }
        }
        } elseif ($action === 'staff_message') {
            $applicationId = (int)($_POST['application_id'] ?? 0);
            $messageBody = trim($_POST['message_body'] ?? '');
            $fileInputs = isset($_FILES['attachments']) ? normalizeUploadedFilesArray($_FILES['attachments']) : [];

            if ($applicationId <= 0) {
                $error = 'Некорректный идентификатор обращения.';
            } else {
                try {
                    $createdMessage = createApplicationMessage($db, [
                        'application_id' => $applicationId,
                    'direction' => 'staff',
                    'author_id' => $specialistId,
                    'author_name' => $currentUser['full_name'] ?? null,
                    'author_email' => $currentUser['email'] ?? null,
                    'message' => $messageBody,
                ], $fileInputs);

                notifyCitizenAboutStaffMessage($db, $applicationId, $createdMessage);
                $message = 'Сообщение отправлено заявителю.';
            } catch (Throwable $e) {
                $error = 'Не удалось отправить сообщение. Проверьте вложения и попробуйте снова.';
            }
        }
    }
}
}
$applications = fetchApplicationsForSpecialist($db, $workspaceUserId);

$assignedCount = count($applications);
$activeCount = 0;
$completedCount = 0;
$overdueCount = 0;
foreach ($applications as $application) {
    if (in_array($application['status'], ['Решение принято', 'Готово к выдаче', 'Завершено'], true)) {
        $completedCount++;
    } else {
        $activeCount++;
    }

    if (!empty($application['due_date'])
        && strtotime($application['due_date']) < strtotime('today')
        && !in_array($application['status'], $resolvedStatuses, true)) {
        $overdueCount++;
    }
}

$timelineStmt = $db->prepare(
    'SELECT au.*, u.full_name FROM application_updates au LEFT JOIN users u ON u.id = au.updated_by WHERE au.application_id = ? ORDER BY au.created_at DESC'
);

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Рабочая область специалиста</title>
    <link rel="stylesheet" href="../css/staff_dashboards.css?v=<?= time(); ?>">
</head>
<body class="staff-theme">
    <div class="particle-layer"></div>
    <div class="staff-wrapper">
        <header class="staff-header">
            <div>
                <h1>Рабочая область специалиста</h1>
                <p>Назначенные обращения и история взаимодействия</p>
            </div>
            <nav>
                <?php if ($role === 'admin'): ?>
                    <a href="admin_page.php">Администрирование</a>
                <?php else: ?>
                    <a href="supervisor_dashboard.php">Панель руководителя</a>
                <?php endif; ?>
                <a href="applications.php">Все обращения</a>
                <a href="logout.php" class="logout">Выход</a>
            </nav>
        </header>

        <section class="metrics-grid">
            <article class="metric-card">
                <span class="label">Всего назначено</span>
                <span class="value"><?= $assignedCount; ?></span>
            </article>
            <article class="metric-card">
                <span class="label">В активной работе</span>
                <span class="value"><?= $activeCount; ?></span>
            </article>
            <article class="metric-card">
                <span class="label">Завершено</span>
                <span class="value"><?= $completedCount; ?></span>
            </article>
            <article class="metric-card">
                <span class="label">Просрочено</span>
                <span class="value"><?= $overdueCount; ?></span>
            </article>
        </section>

        <?php if ($message): ?>
            <div class="alert success"><?= htmlspecialchars($message); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert error"><?= htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <?php if (empty($applications)): ?>
            <p class="muted">Вам пока не назначены обращения. Обратитесь к руководителю смены.</p>
        <?php endif; ?>

        <?php foreach ($applications as $application): ?>
            <?php
                $currentPriority = $application['priority'] ?? 'Средний';
                if (!in_array($currentPriority, $priorityOptions, true)) {
                    $currentPriority = 'Средний';
                }
                $dueDateValue = $application['due_date'] ?? null;
                $isOverdue = $dueDateValue && strtotime($dueDateValue) < strtotime('today')
                    && !in_array($application['status'], $resolvedStatuses, true);
                $notes = fetchApplicationNotes($db, (int)$application['id']);
            ?>
            <article class="panel">
                <div class="panel-header">
                    <h2><?= htmlspecialchars($application['tracking_code']); ?></h2>
                    <span class="status-pill">Статус: <?= htmlspecialchars($application['status']); ?></span>
                </div>
                <div class="assignment-tags">
                    <span class="badge priority <?= 'priority-' . mb_strtolower($currentPriority, 'UTF-8'); ?>">Приоритет: <?= htmlspecialchars($currentPriority); ?></span>
                    <span class="badge due-date <?= $isOverdue ? 'overdue' : ''; ?>">
                        <?= $dueDateValue ? 'Срок: ' . date('d.m.Y', strtotime($dueDateValue)) : 'Срок не установлен'; ?>
                    </span>
                    <?php if ($isOverdue): ?>
                        <span class="badge warning">Требует срочного внимания</span>
                    <?php endif; ?>
                </div>
                <div class="application-meta">
                    <span><strong>Заявитель:</strong> <?= htmlspecialchars($application['applicant_name']); ?></span>
                    <?php if (!empty($application['applicant_phone'])): ?>
                        <span><strong>Телефон:</strong> <?= htmlspecialchars($application['applicant_phone']); ?></span>
                    <?php endif; ?>
                    <?php if (!empty($application['applicant_email'])): ?>
                        <span><strong>Email:</strong> <?= htmlspecialchars($application['applicant_email']); ?></span>
                    <?php endif; ?>
                    <span><strong>Услуга:</strong> <?= htmlspecialchars($application['service_category']); ?></span>
                    <span><strong>Назначено:</strong> <?= date('d.m.Y H:i', strtotime($application['assigned_at'])); ?></span>
                    <span><strong>Обновлено:</strong> <?= date('d.m.Y H:i', strtotime($application['updated_at'])); ?></span>
                </div>
                <?php if (!empty($application['description'])): ?>
                    <p><?= nl2br(htmlspecialchars($application['description'])); ?></p>
                <?php endif; ?>

                <?php
                    $timelineStmt->execute([$application['id']]);
                    $history = $timelineStmt->fetchAll(PDO::FETCH_ASSOC);
                ?>
                <?php if ($history): ?>
                    <div class="timeline">
                        <?php foreach ($history as $item): ?>
                            <div class="timeline-entry">
                                <span><?= date('d.m.Y H:i', strtotime($item['created_at'])); ?> · <?= htmlspecialchars($item['full_name'] ?: 'Система портала'); ?></span>
                                <strong><?= htmlspecialchars($item['status']); ?></strong>
                                <?php if (!empty($item['comment'])): ?>
                                    <div><?= nl2br(htmlspecialchars($item['comment'])); ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php $conversation = fetchApplicationMessages($db, (int)$application['id']); ?>
                <div class="conversation-block">
                    <h3>Переписка с заявителем</h3>
                <?php if ($conversation): ?>
                    <div class="conversation-thread">
                        <?php foreach ($conversation as $entry): ?>
                            <?php
                                $isCitizen = ($entry['direction'] ?? 'citizen') === 'citizen';
                                $authorName = $isCitizen
                                    ? ($entry['author_name'] ?: $application['applicant_name'] ?: 'Заявитель')
                                    : ($entry['full_name'] ?: ($entry['author_name'] ?: 'Сотрудник'));
                                $timestamp = date('d.m.Y H:i', strtotime($entry['created_at']));
                                $attachments = $entry['attachments'] ?? [];
                                $initial = mb_strtoupper(mb_substr($authorName, 0, 1, 'UTF-8') ?: '•', 'UTF-8');
                                $bubbleClasses = 'conversation-message ' . ($isCitizen ? 'from-citizen' : 'from-staff');
                            ?>
                            <article class="<?= $bubbleClasses; ?>" data-message-id="<?= (int)$entry['id']; ?>">
                                <span class="author-avatar" aria-hidden="true"><?= htmlspecialchars($initial); ?></span>
                                <div class="message-content">
                                    <div class="message-meta">
                                        <span class="author"><?= htmlspecialchars($authorName); ?></span>
                                        <span class="time"><?= htmlspecialchars($timestamp); ?></span>
                                    </div>
                                    <?php if (!empty($entry['message'])): ?>
                                        <div class="message-body"><?= nl2br(htmlspecialchars($entry['message'])); ?></div>
                                    <?php else: ?>
                                        <div class="message-body muted">Сообщение без текста</div>
                                    <?php endif; ?>
                                    <?php if ($attachments): ?>
                                        <ul class="attachments">
                                            <?php foreach ($attachments as $file): ?>
                                                <li>
                                                    <span class="attachment-icon" aria-hidden="true">📎</span>
                                                    <a href="../download_application_file.php?id=<?= (int)$file['id']; ?>">
                                                        <?= htmlspecialchars($file['original_name']); ?>
                                                    </a>
                                                    <span class="file-size"><?= number_format((int)$file['size'] / 1024, 1, ',', ' '); ?> КБ</span>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="conversation-empty">Переписка пока отсутствует.</p>
                <?php endif; ?>

                    <form method="post" class="conversation-form" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="staff_message">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken); ?>">
                        <input type="hidden" name="application_id" value="<?= (int)$application['id']; ?>">
                        <label>
                            <span>Сообщение</span>
                            <textarea name="message_body" placeholder="Ответ заявителю" required></textarea>
                        </label>
                        <label class="file-upload">
                            <span>Вложения</span>
                            <input type="file" name="attachments[]" multiple>
                            <small>До 10 МБ, изображения и офисные документы.</small>
                        </label>
                        <button type="submit">Отправить ответ</button>
                    </form>
                </div>

                <form method="post" class="assignment-form">
                    <input type="hidden" name="action" value="update_assignment">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken); ?>">
                    <input type="hidden" name="application_id" value="<?= (int)$application['id']; ?>">
                    <div class="assignment-form-grid">
                        <label>
                            <span>Приоритет</span>
                            <select name="priority">
                                <?php foreach ($priorityOptions as $option): ?>
                                    <option value="<?= htmlspecialchars($option); ?>" <?= $currentPriority === $option ? 'selected' : ''; ?>><?= htmlspecialchars($option); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>
                            <span>Срок</span>
                            <input type="date" name="due_date" value="<?= $dueDateValue ? htmlspecialchars($dueDateValue) : ''; ?>">
                        </label>
                    </div>
                    <button type="submit">Обновить параметры</button>
                </form>

                <form method="post" class="update-form">
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken); ?>">
                    <input type="hidden" name="application_id" value="<?= (int)$application['id']; ?>">
                    <label for="status-<?= (int)$application['id']; ?>">Изменить статус</label>
                    <select id="status-<?= (int)$application['id']; ?>" name="status" required>
                        <?php foreach ($statusOptions as $option): ?>
                            <option value="<?= htmlspecialchars($option); ?>" <?= $application['status'] === $option ? 'selected' : ''; ?>><?= htmlspecialchars($option); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <textarea name="comment" placeholder="Комментарий заявителю"></textarea>
                    <button type="submit">Сохранить</button>
                </form>

                <section class="notes-section">
                    <div class="notes-header">
                        <h3>Внутренние заметки</h3>
                        <span class="badge notes"><?= count($notes); ?></span>
                    </div>
                    <?php if (empty($notes)): ?>
                        <p class="muted">Заметок пока нет. Добавьте первую, чтобы зафиксировать детали работы.</p>
                    <?php else: ?>
                        <ul class="notes-list">
                            <?php foreach ($notes as $note): ?>
                                <li class="note-item">
                                    <div class="note-meta">
                                        <strong><?= htmlspecialchars($note['full_name'] ?? 'Сотрудник'); ?></strong>
                                        <span><?= date('d.m.Y H:i', strtotime($note['created_at'])); ?></span>
                                    </div>
                                    <div class="note-text"><?= nl2br(htmlspecialchars($note['note'])); ?></div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <form method="post" class="note-form">
                        <input type="hidden" name="action" value="add_note">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken); ?>">
                        <input type="hidden" name="application_id" value="<?= (int)$application['id']; ?>">
                        <textarea name="note" placeholder="Зафиксируйте детали общения, договорённости или задачи." required></textarea>
                        <button type="submit">Добавить заметку</button>
                    </form>
                </section>
            </article>
        <?php endforeach; ?>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('.conversation-thread').forEach(thread => {
                thread.scrollTop = thread.scrollHeight;
            });
        });
    </script>
</body>
</html>
