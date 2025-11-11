<?php
session_start();
require_once __DIR__ . '/../db_connect.php';
require_once __DIR__ . '/../includes/application_helpers.php';
require_once __DIR__ . '/../includes/notification_service.php';
require_once __DIR__ . '/../includes/security.php';

if (empty($_SESSION['user_id']) || !in_array($_SESSION['role'], ['case_manager', 'admin', 'supervisor'], true)) {
    header('Location: login.php');
    exit;
}

$workerId = (int)$_SESSION['user_id'];
$role = $_SESSION['role'];

ensureApplicationTables($db);
ensureStaffColumns($db);

$profileStmt = $db->prepare('SELECT full_name, email FROM users WHERE id = ?');
$profileStmt->execute([$workerId]);
$currentUser = $profileStmt->fetch(PDO::FETCH_ASSOC) ?: [];

$statusFilter = trim($_GET['status'] ?? '');
$search = trim($_GET['search'] ?? '');
$priorityFilter = trim($_GET['priority'] ?? '');
$ownershipFilter = trim($_GET['ownership'] ?? '');
$overdueOnly = isset($_GET['overdue']) && $_GET['overdue'] === '1';
$message = null;
$error = null;
$csrfToken = getCsrfToken();

$priorityOptions = ['Низкий', 'Средний', 'Высокий', 'Критический'];
$resolvedStatuses = ['Решение принято', 'Готово к выдаче', 'Завершено', 'Отказано'];
$specialistDirectory = [];

if (in_array($role, ['admin', 'supervisor', 'case_manager'], true)) {
    $specialistDirectory = fetchSpecialists($db);
}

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

                if ($applicationId <= 0) {
                    $error = 'Некорректный идентификатор обращения.';
                } elseif (!in_array($status, getApplicationStatusOptions(), true)) {
                    $error = 'Неизвестный статус обращения.';
                } else {
                    try {
                        $db->beginTransaction();

                        $updateStmt = $db->prepare('UPDATE applications SET status = ?, updated_at = NOW() WHERE id = ?');
                        $updateStmt->execute([$status, $applicationId]);

                        $historyStmt = $db->prepare(
                            'INSERT INTO application_updates (application_id, status, comment, updated_by) VALUES (?, ?, ?, ?)'
                        );
                        $historyStmt->execute([$applicationId, $status, $comment, $workerId]);

                        $db->commit();
                        $notificationSent = sendStatusUpdateNotification($db, $applicationId, $status, $comment);
                        $message = $notificationSent
                            ? 'Статус обращения обновлён и уведомление отправлено заявителю.'
                            : 'Статус обращения обновлён. Уведомление по email не отправлено (нет адреса или требуется настройка почты).';
                    } catch (Throwable $e) {
                        $db->rollBack();
                        $error = 'Не удалось сохранить изменения. Попробуйте ещё раз.';
                    }
                }
            }
        } elseif ($action === 'update_assignment') {
            $applicationId = (int)($_POST['application_id'] ?? 0);
            $priority = $_POST['priority'] ?? 'Средний';
            $dueDateRaw = trim($_POST['due_date'] ?? '');
            $assignedSelect = $_POST['assigned_to'] ?? '';

            if ($applicationId <= 0) {
                $error = 'Некорректный идентификатор обращения.';
            } elseif (!in_array($priority, $priorityOptions, true)) {
                $error = 'Выберите приоритет из списка.';
            } else {
                $dueDateSql = null;
                if ($dueDateRaw !== '') {
                    $dueDate = DateTime::createFromFormat('Y-m-d', $dueDateRaw);
                    if (!$dueDate) {
                        $error = 'Неверный формат даты срока исполнения.';
                    } else {
                        $dueDateSql = $dueDate->format('Y-m-d');
                    }
                }

                if ($error === null) {
                    $assignmentStmt = $db->prepare('SELECT assigned_to, assigned_role FROM application_assignments WHERE application_id = ?');
                    $assignmentStmt->execute([$applicationId]);
                    $assignment = $assignmentStmt->fetch(PDO::FETCH_ASSOC);

                    $isSupervisor = in_array($role, ['admin', 'supervisor'], true);
                    $isAssignedToUser = $assignment && (int)$assignment['assigned_to'] === $workerId;

                    if (!$isSupervisor && !$isAssignedToUser) {
                        $error = 'У вас нет прав для изменения назначения.';
                    } else {
                        $handled = false;

                        if ($isSupervisor && $assignedSelect !== '') {
                            $assignedId = (int)$assignedSelect;

                            if ($assignedId === 0) {
                                $deleteStmt = $db->prepare('DELETE FROM application_assignments WHERE application_id = ?');
                                $deleteStmt->execute([$applicationId]);
                                $message = 'Назначение снято, обращение возвращено в общий список.';
                                $handled = true;
                            } else {
                                $specStmt = $db->prepare("SELECT id, full_name, specialization FROM users WHERE id = ? AND role = 'specialist'");
                                $specStmt->execute([$assignedId]);
                                $specialist = $specStmt->fetch(PDO::FETCH_ASSOC);

                                if (!$specialist) {
                                    $error = 'Выберите специалиста из списка.';
                                } else {
                                    $roleLabel = $specialist['specialization']
                                        ? 'Специалист — ' . $specialist['specialization']
                                        : 'Специалист';
                                    upsertApplicationAssignment($db, $applicationId, $assignedId, $roleLabel, $priority, $dueDateSql);
                                    notifySpecialistAssignment($db, $applicationId, $assignedId);
                                    $message = 'Обращение назначено специалисту ' . $specialist['full_name'] . '.';
                                    $handled = true;
                                }
                            }
                        }

                        if ($error === null && !$handled) {
                            if (!$assignment) {
                                $error = 'Сначала назначьте обращение сотруднику.';
                            } else {
                                updateAssignmentAttributes($db, $applicationId, [
                                    'priority' => $priority,
                                    'due_date' => $dueDateSql,
                                ]);
                                $message = 'Параметры назначения обновлены.';
                            }
                        }
                    }
                }
            }
        } elseif ($action === 'self_assign') {
            $applicationId = (int)($_POST['application_id'] ?? 0);

            if ($applicationId <= 0) {
                $error = 'Некорректный идентификатор обращения.';
            } elseif (!in_array($role, ['case_manager', 'specialist', 'admin', 'supervisor'], true)) {
                $error = 'У вас нет прав для взятия обращения.';
            } else {
                $assignmentStmt = $db->prepare('SELECT assigned_to FROM application_assignments WHERE application_id = ?');
                $assignmentStmt->execute([$applicationId]);
                $existing = $assignmentStmt->fetch(PDO::FETCH_ASSOC);

                if ($existing && !empty($existing['assigned_to']) && (int)$existing['assigned_to'] !== $workerId) {
                    $error = 'Обращение уже назначено другому сотруднику.';
                } else {
                    $userStmt = $db->prepare('SELECT id, role, specialization FROM users WHERE id = ?');
                    $userStmt->execute([$workerId]);
                    $user = $userStmt->fetch(PDO::FETCH_ASSOC);

                    if (!$user) {
                        $error = 'Профиль сотрудника не найден.';
                    } else {
                        $roleLabel = 'Сотрудник';
                        if ($user['role'] === 'specialist') {
                            $roleLabel = $user['specialization']
                                ? 'Специалист — ' . $user['specialization']
                                : 'Специалист';
                        } elseif ($user['role'] === 'case_manager') {
                            $roleLabel = 'Кейс-менеджер';
                        } elseif ($user['role'] === 'front_office') {
                            $roleLabel = 'Сотрудник фронт-офиса';
                        }

                        upsertApplicationAssignment($db, $applicationId, $workerId, $roleLabel);
                        $message = 'Обращение взято в работу.';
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
                        'author_id' => $workerId,
                        'author_name' => $currentUser['full_name'] ?? null,
                        'author_email' => $currentUser['email'] ?? null,
                        'message' => $messageBody,
                    ], $fileInputs);

                    notifyCitizenAboutStaffMessage($db, $applicationId, $createdMessage);
                    $message = 'Ответ отправлен заявителю.';
                } catch (Throwable $e) {
                    $error = 'Не удалось отправить сообщение. Проверьте вложения и попробуйте снова.';
                }
            }
        }
    }
}

$query = 'SELECT a.*, aa.assigned_to, aa.assigned_role, aa.priority, aa.due_date, aa.assigned_at, '
    . 'u.full_name AS assigned_name FROM applications a'
    . ' LEFT JOIN application_assignments aa ON aa.application_id = a.id'
    . ' LEFT JOIN users u ON u.id = aa.assigned_to';
$conditions = [];
$params = [];

if ($statusFilter !== '') {
    $conditions[] = 'status = ?';
    $params[] = $statusFilter;
}

if ($search !== '') {
    $conditions[] = '(tracking_code LIKE ? OR applicant_name LIKE ?)';
    $params[] = "%" . $search . "%";
    $params[] = "%" . $search . "%";
}

if ($priorityFilter !== '') {
    $conditions[] = 'aa.priority = ?';
    $params[] = $priorityFilter;
}

if ($ownershipFilter === 'assigned') {
    $conditions[] = 'aa.application_id IS NOT NULL';
} elseif ($ownershipFilter === 'unassigned') {
    $conditions[] = 'aa.application_id IS NULL';
} elseif ($ownershipFilter === 'mine') {
    $conditions[] = 'aa.assigned_to = ?';
    $params[] = $workerId;
}

if ($overdueOnly) {
    $placeholders = implode(',', array_fill(0, count($resolvedStatuses), '?'));
    $conditions[] = "(aa.due_date IS NOT NULL AND aa.due_date < CURDATE() AND a.status NOT IN ({$placeholders}))";
    $params = array_merge($params, $resolvedStatuses);
}

if (!empty($conditions)) {
    $query .= ' WHERE ' . implode(' AND ', $conditions);
}

$query .= ' ORDER BY submitted_at DESC';
$stmt = $db->prepare($query);
$stmt->execute($params);
$applications = $stmt->fetchAll(PDO::FETCH_ASSOC);

$statusOptions = getApplicationStatusOptions();

$noteCounts = [];
if (!empty($applications)) {
    $noteCounts = fetchApplicationNoteCounts($db, array_map('intval', array_column($applications, 'id')));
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
    <title>Обращения граждан — Рабочая панель</title>
    <link rel="stylesheet" href="../css/worker_applications.css?v=<?= time(); ?>">
</head>
<body>
    <span class="particle" style="width: 14px; height: 14px; top: 16%; left: 12%; animation-delay: 0s;"></span>
    <span class="particle" style="width: 20px; height: 20px; top: 70%; left: 82%; animation-delay: 2s;"></span>
    <span class="particle" style="width: 9px; height: 9px; top: 40%; left: 30%; animation-delay: 4s;"></span>
    <span class="particle" style="width: 16px; height: 16px; top: 58%; left: 54%; animation-delay: 1s;"></span>
    <span class="particle" style="width: 7px; height: 7px; top: 26%; left: 74%; animation-delay: 3s;"></span>
    <span class="particle" style="width: 22px; height: 22px; top: 84%; left: 22%; animation-delay: 5s;"></span>

    <div class="page-wrapper">
        <header class="header">
            <h1>Обращения граждан</h1>
            <div class="header-links">
                <?php if ($role === 'admin'): ?>
                    <a href="admin_page.php">Панель администратора</a>
                <?php elseif ($role === 'supervisor'): ?>
                    <a href="supervisor_dashboard.php">Панель руководителя</a>
                <?php elseif ($role === 'front_office'): ?>
                    <a href="worker_page.php">Рабочая панель очереди</a>
                <?php elseif ($role === 'case_manager'): ?>
                    <span class="role-chip">Кейс-менеджер</span>
                <?php endif; ?>
                <a href="logout.php" style="margin-left: 12px;">Выйти</a>
            </div>
        </header>

        <main class="content">
            <?php if ($message): ?>
                <div class="message"><?= htmlspecialchars($message); ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="message" style="background: rgba(220,38,38,0.1); border-color: rgba(220,38,38,0.35); color: #b91c1c;">
                    <?= htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <form class="filters" method="get">
                <select name="status">
                    <option value="">Все статусы</option>
                    <?php foreach ($statusOptions as $option): ?>
                        <option value="<?= htmlspecialchars($option); ?>" <?= $statusFilter === $option ? 'selected' : ''; ?>><?= htmlspecialchars($option); ?></option>
                    <?php endforeach; ?>
                </select>

                <select name="priority">
                    <option value="">Все приоритеты</option>
                    <?php foreach ($priorityOptions as $option): ?>
                        <option value="<?= htmlspecialchars($option); ?>" <?= $priorityFilter === $option ? 'selected' : ''; ?>><?= htmlspecialchars($option); ?></option>
                    <?php endforeach; ?>
                </select>

                <select name="ownership">
                    <option value="">Назначение</option>
                    <option value="assigned" <?= $ownershipFilter === 'assigned' ? 'selected' : ''; ?>>Назначенные</option>
                    <option value="unassigned" <?= $ownershipFilter === 'unassigned' ? 'selected' : ''; ?>>Без назначения</option>
                    <option value="mine" <?= $ownershipFilter === 'mine' ? 'selected' : ''; ?>>Назначены мне</option>
                </select>

                <label class="overdue-filter">
                    <input type="checkbox" name="overdue" value="1" <?= $overdueOnly ? 'checked' : ''; ?>>
                    <span>Только просроченные</span>
                </label>

                <input type="text" name="search" placeholder="Поиск по ФИО или коду" value="<?= htmlspecialchars($search); ?>">
                <button type="submit">Применить</button>
                <a class="filters-reset" href="applications.php">Сбросить</a>
            </form>

            <?php if (empty($applications)): ?>
                <p>Пока нет заявлений по выбранным параметрам.</p>
            <?php endif; ?>

            <?php foreach ($applications as $application): ?>
                <article class="application-card">
                    <?php
                        $currentPriority = $application['priority'] ?? 'Средний';
                        if (!in_array($currentPriority, $priorityOptions, true)) {
                            $currentPriority = 'Средний';
                        }
                        $dueDateValue = $application['due_date'] ?? null;
                        $noteTotal = $noteCounts[(int)$application['id']] ?? 0;
                        $hasAssignment = !empty($application['assigned_to']);
                        $isAssignedToUser = $hasAssignment && (int)$application['assigned_to'] === $workerId;
                        $isOverdue = $dueDateValue && strtotime($dueDateValue) < strtotime('today')
                            && !in_array($application['status'], $resolvedStatuses, true);
                    ?>
                    <h2><?= htmlspecialchars($application['tracking_code']); ?></h2>
                    <div class="application-meta">
                        <span>Заявитель: <strong><?= htmlspecialchars($application['applicant_name']); ?></strong></span>
                        <?php if (!empty($application['applicant_phone'])): ?>
                            <span>Телефон: <?= htmlspecialchars($application['applicant_phone']); ?></span>
                        <?php endif; ?>
                        <?php if (!empty($application['applicant_email'])): ?>
                            <span>Email: <?= htmlspecialchars($application['applicant_email']); ?></span>
                        <?php endif; ?>
                        <?php if (!empty($application['service_category'])): ?>
                            <span>Услуга: <?= htmlspecialchars($application['service_category']); ?></span>
                        <?php endif; ?>
                        <span class="status-pill">Текущий статус: <?= htmlspecialchars($application['status']); ?></span>
                        <span>Обновлено: <?= date('d.m.Y H:i', strtotime($application['updated_at'])); ?></span>
                        <span>
                            Назначено: <strong><?= $application['assigned_name'] ? htmlspecialchars($application['assigned_name']) : 'Не назначено'; ?></strong>
                            <?php if (!empty($application['assigned_role'])): ?>
                                <em style="font-style: normal; font-size: 0.85em; opacity: 0.8;">(<?= htmlspecialchars($application['assigned_role']); ?>)</em>
                            <?php endif; ?>
                        </span>
                        <?php if (!empty($application['assigned_at'])): ?>
                            <span>Дата назначения: <?= date('d.m.Y H:i', strtotime($application['assigned_at'])); ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="assignment-tags">
                        <span class="badge priority <?= 'priority-' . mb_strtolower($currentPriority, 'UTF-8'); ?>">Приоритет: <?= htmlspecialchars($currentPriority); ?></span>
                        <span class="badge due-date <?= $isOverdue ? 'overdue' : ''; ?>">
                            <?= $dueDateValue ? 'Срок: ' . date('d.m.Y', strtotime($dueDateValue)) : 'Срок не установлен'; ?>
                        </span>
                        <?php if ($noteTotal > 0): ?>
                            <span class="badge notes">Заметок: <?= $noteTotal; ?></span>
                        <?php endif; ?>
                        <?php if (!$hasAssignment): ?>
                            <span class="badge unassigned">Ожидает назначения</span>
                        <?php elseif ($isOverdue): ?>
                            <span class="badge warning">Требует внимания</span>
                        <?php endif; ?>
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

                    <?php if (in_array($role, ['case_manager', 'specialist', 'admin', 'supervisor'], true) && !$hasAssignment): ?>
                        <form method="post" class="self-assign-form">
                            <input type="hidden" name="action" value="self_assign">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken); ?>">
                            <input type="hidden" name="application_id" value="<?= (int)$application['id']; ?>">
                            <button type="submit">Взять в работу</button>
                        </form>
                    <?php endif; ?>

                    <?php
                        $canManageAssignment = in_array($role, ['admin', 'supervisor'], true);
                        $canAdjustAssignment = $hasAssignment && ($canManageAssignment || $isAssignedToUser);
                    ?>
                    <?php if ($canManageAssignment || $canAdjustAssignment): ?>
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
                                <?php if ($canManageAssignment): ?>
                                    <label>
                                        <span>Ответственный</span>
                                        <select name="assigned_to">
                                            <option value="">Без изменений</option>
                                            <option value="0">Снять назначение</option>
                                            <?php foreach ($specialistDirectory as $specialist): ?>
                                                <option value="<?= (int)$specialist['id']; ?>" <?= (int)($application['assigned_to'] ?? 0) === (int)$specialist['id'] ? 'selected' : ''; ?>>
                                                    <?= htmlspecialchars($specialist['full_name']); ?>
                                                    <?php if (!empty($specialist['specialization'])): ?>
                                                        — <?= htmlspecialchars($specialist['specialization']); ?>
                                                    <?php endif; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                <?php endif; ?>
                            </div>
                            <button type="submit">Обновить параметры</button>
                        </form>
                    <?php endif; ?>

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
                        <textarea name="comment" placeholder="Комментарий для заявителя (необязательно)"></textarea>
                        <button type="submit">Сохранить обновление</button>
                    </form>
                </article>
            <?php endforeach; ?>
        </main>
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
