<?php
session_start();
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/includes/application_helpers.php';
require_once __DIR__ . '/includes/queue_helpers.php';

ensureApplicationTables($db);

$code = trim($_GET['code'] ?? ($_POST['code'] ?? ''));
$application = null;
$timeline = [];
$error = null;

if ($code !== '') {
    $stmt = $db->prepare('SELECT * FROM applications WHERE tracking_code = ?');
    $stmt->execute([$code]);
    $application = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($application) {
        $timelineStmt = $db->prepare(
            'SELECT au.status, au.comment, au.created_at, u.full_name
             FROM application_updates au
             LEFT JOIN users u ON u.id = au.updated_by
             WHERE au.application_id = ?
             ORDER BY au.created_at ASC'
        );
        $timelineStmt->execute([$application['id']]);
        $timeline = $timelineStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($timeline as &$event) {
            $event['display_name'] = $event['full_name'] ? shortStaffName($event['full_name']) : 'Система портала';
        }
        unset($event);
    } else {
        $error = 'Заявление с указанным кодом не найдено.';
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Отследить статус — Портал обращений граждан</title>
    <link rel="stylesheet" href="css/forms.css?v=<?= time(); ?>">
</head>
<body>
    <span class="particle" style="width: 14px; height: 14px; top: 18%; left: 14%; animation-delay: 0s;"></span>
    <span class="particle" style="width: 20px; height: 20px; top: 68%; left: 80%; animation-delay: 2s;"></span>
    <span class="particle" style="width: 9px; height: 9px; top: 44%; left: 34%; animation-delay: 4s;"></span>
    <span class="particle" style="width: 16px; height: 16px; top: 56%; left: 54%; animation-delay: 1s;"></span>
    <span class="particle" style="width: 7px; height: 7px; top: 26%; left: 74%; animation-delay: 3s;"></span>
    <span class="particle" style="width: 22px; height: 22px; top: 82%; left: 22%; animation-delay: 5s;"></span>

    <div class="main-wrapper">
        <div class="card">
            <h1>Статус обращения</h1>
            <p class="subtitle">Введите код, который был сформирован при подаче заявления. История обновлений отображается в хронологическом порядке.</p>

            <?php if ($error): ?>
                <div class="alert error"><?= htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <form method="post" class="form-grid" style="margin-bottom: 20px;">
                <div class="form-group" style="grid-column: 1 / -1;">
                    <label for="code">Код отслеживания</label>
                    <input type="text" id="code" name="code" placeholder="REQ-230101-XXXXXX" value="<?= htmlspecialchars($code); ?>" required>
                    <span class="helper-text">Скопируйте код из письма или сохранённого уведомления.</span>
                </div>
                <div class="actions" style="grid-column: 1 / -1; justify-content: flex-start;">
                    <button type="submit">Проверить статус</button>
                    <a href="submit_application.php">Подать новое обращение</a>
                </div>
            </form>

            <?php if ($application): ?>
                <div class="tracking-result">
                    <div class="application-meta">
                        <span class="badge">Статус: <?= htmlspecialchars($application['status']); ?></span>
                        <span>Заявитель: <strong><?= htmlspecialchars($application['applicant_name']); ?></strong></span>
                        <?php if (!empty($application['service_category'])): ?>
                            <span>Услуга: <?= htmlspecialchars($application['service_category']); ?></span>
                        <?php endif; ?>
                        <span>Подано: <?= date('d.m.Y H:i', strtotime($application['submitted_at'])); ?></span>
                    </div>

                    <?php if (!empty($application['description'])): ?>
                        <p><?= nl2br(htmlspecialchars($application['description'])); ?></p>
                    <?php endif; ?>

                    <?php if ($timeline): ?>
                        <div class="timeline">
                            <?php foreach ($timeline as $item): ?>
                                <div class="timeline-item">
                                    <strong><?= htmlspecialchars($item['status']); ?></strong>
                                    <span class="helper-text">
                                        <?= date('d.m.Y H:i', strtotime($item['created_at'])); ?>
                                        — <?= htmlspecialchars($item['display_name'] ?? 'Сотрудник'); ?>
                                    </span>
                                    <?php if (!empty($item['comment'])): ?>
                                        <div><?= nl2br(htmlspecialchars($item['comment'])); ?></div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <p class="helper-text" style="margin-top: 12px;">Для передачи документов и переписки со специалистами перейдите в <a href="application_portal.php?code=<?= urlencode($application['tracking_code']); ?>">личный портал обращения</a> и укажите токен доступа из письма.</p>
                    <?php else: ?>
                        <div class="alert success">Обращение зарегистрировано, ожидает обработки специалистом.</div>
                    <?php endif; ?>
                </div>
            <?php elseif ($code !== '' && !$error): ?>
                <div class="alert error">История по заявлению пока отсутствует.</div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
