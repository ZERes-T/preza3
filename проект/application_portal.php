<?php
session_start();
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/includes/application_helpers.php';
require_once __DIR__ . '/includes/notification_service.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/queue_helpers.php';

ensureApplicationTables($db);

$trackingCode = trim($_GET['code'] ?? ($_POST['tracking_code'] ?? ''));
$accessToken = trim($_GET['token'] ?? ($_POST['access_token'] ?? ''));
$csrfToken = getCsrfToken();

$application = null;
$timeline = [];
$messages = [];
$errors = [];
$successMessage = null;
$highlightedMessageId = null;

if (isset($_SESSION['portal_success'])) {
    $successMessage = (string)$_SESSION['portal_success'];
    unset($_SESSION['portal_success']);
}

if (isset($_SESSION['portal_highlight'])) {
    $highlightedMessageId = (int)$_SESSION['portal_highlight'];
    unset($_SESSION['portal_highlight']);
}

if ($trackingCode !== '' && $accessToken !== '') {
    $application = findApplicationByAccessPair($db, $trackingCode, $accessToken);
    if ($application) {
        $timeline = fetchApplicationTimeline($db, (int)$application['id']);
        $messages = fetchApplicationMessages($db, (int)$application['id']);
    } else {
        $errors[] = 'Обращение с указанными реквизитами не найдено. Проверьте код и токен доступа из письма.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_message') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Сессия формы истекла. Обновите страницу и попробуйте снова.';
    } elseif (!$application) {
        $errors[] = 'Не удалось определить обращение. Загрузите страницу по защищённой ссылке из письма.';
    } else {
        $authorName = trim($_POST['author_name'] ?? ($application['applicant_name'] ?? ''));
        $authorEmail = trim($_POST['author_email'] ?? ($application['applicant_email'] ?? ''));
        $messageText = trim($_POST['message_body'] ?? '');
        $fileInputs = isset($_FILES['attachments']) ? normalizeUploadedFilesArray($_FILES['attachments']) : [];

        if ($authorEmail !== '' && !filter_var($authorEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Укажите корректный адрес электронной почты.';
        }

        if (empty($errors)) {
            try {
                $createdMessage = createApplicationMessage($db, [
                    'application_id' => (int)$application['id'],
                    'direction' => 'citizen',
                    'author_name' => $authorName,
                    'author_email' => $authorEmail,
                    'message' => $messageText,
                ], $fileInputs);

                if ($authorEmail !== '' && (empty($application['applicant_email']) || $application['applicant_email'] !== $authorEmail)) {
                    $updateStmt = $db->prepare('UPDATE applications SET applicant_email = ? WHERE id = ?');
                    $updateStmt->execute([$authorEmail, (int)$application['id']]);
                    $application['applicant_email'] = $authorEmail;
                }

                if ($authorName !== '' && $authorName !== $application['applicant_name']) {
                    $updateName = $db->prepare('UPDATE applications SET applicant_name = ? WHERE id = ?');
                    $updateName->execute([$authorName, (int)$application['id']]);
                    $application['applicant_name'] = $authorName;
                }

                notifyStaffAboutCitizenMessage($db, (int)$application['id'], $createdMessage);

                $_SESSION['portal_success'] = 'Сообщение отправлено специалистам. Мы уведомим вас по почте, когда поступит ответ.';
                $_SESSION['portal_highlight'] = (int)($createdMessage['id'] ?? 0);

                $redirectUrl = sprintf(
                    'application_portal.php?code=%s&token=%s#conversation',
                    rawurlencode($trackingCode),
                    rawurlencode($accessToken)
                );

                header('Location: ' . $redirectUrl);
                exit;
            } catch (Throwable $e) {
                $errors[] = 'Не удалось отправить сообщение. Попробуйте ещё раз.';
            }
        }
    }
}

$portalTitle = 'Портал обращения';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($portalTitle); ?> — Портал обращений граждан</title>
    <link rel="stylesheet" href="css/forms.css?v=<?= time(); ?>">
</head>
<body class="application-portal">
    <span class="particle" style="width: 14px; height: 14px; top: 16%; left: 12%; animation-delay: 0s;"></span>
    <span class="particle" style="width: 20px; height: 20px; top: 70%; left: 82%; animation-delay: 2s;"></span>
    <span class="particle" style="width: 9px; height: 9px; top: 40%; left: 30%; animation-delay: 4s;"></span>
    <span class="particle" style="width: 16px; height: 16px; top: 58%; left: 54%; animation-delay: 1s;"></span>
    <span class="particle" style="width: 7px; height: 7px; top: 26%; left: 74%; animation-delay: 3s;"></span>
    <span class="particle" style="width: 22px; height: 22px; top: 84%; left: 22%; animation-delay: 5s;"></span>

    <div class="main-wrapper">
        <div class="card portal-card">
            <h1>Личный портал обращения</h1>
            <p class="subtitle">Общайтесь с командой обработки заявления, передавайте уточнения и прикладывайте документы.</p>

            <?php if (!empty($errors)): ?>
                <div class="alert error">
                    <?= implode('<br>', array_map('htmlspecialchars', $errors)); ?>
                </div>
            <?php endif; ?>

            <?php if ($successMessage): ?>
                <div class="alert success">
                    <?= htmlspecialchars($successMessage); ?>
                </div>
            <?php endif; ?>

            <?php if (!$application): ?>
                <form method="get" class="form-grid portal-access-form">
                    <div class="form-group">
                        <label for="code">Код отслеживания</label>
                        <input type="text" id="code" name="code" placeholder="REQ-230101-XXXXXX" required>
                    </div>
                    <div class="form-group">
                        <label for="token">Токен доступа</label>
                        <input type="text" id="token" name="token" placeholder="64-символьный токен из письма" required>
                    </div>
                    <div class="actions" style="grid-column: 1 / -1;">
                        <button type="submit">Открыть портал</button>
                        <a href="track_application.php">Проверить статус</a>
                    </div>
                </form>
            <?php else: ?>
                <section class="portal-summary">
                    <div>
                        <span class="badge">Код: <?= htmlspecialchars($application['tracking_code']); ?></span>
                        <h2><?= htmlspecialchars($application['service_category'] ?: 'Обращение гражданина'); ?></h2>
                        <p><strong>Заявитель:</strong> <?= htmlspecialchars($application['applicant_name']); ?></p>
                        <p><strong>Текущий статус:</strong> <?= htmlspecialchars($application['status']); ?></p>
                        <p><strong>Подано:</strong> <?= date('d.m.Y H:i', strtotime($application['submitted_at'])); ?></p>
                    </div>
                    <div class="portal-actions">
                        <a class="ghost" href="track_application.php?code=<?= urlencode($application['tracking_code']); ?>">Страница статуса</a>
                        <a class="ghost" href="submit_application.php">Подать новое обращение</a>
                    </div>
                </section>

                <?php if (!empty($application['description'])): ?>
                    <div class="portal-description">
                        <h3>Описание обращения</h3>
                        <p><?= nl2br(htmlspecialchars($application['description'])); ?></p>
                    </div>
                <?php endif; ?>

                <div class="portal-columns">
                    <section class="portal-conversation" id="conversation">
                        <header>
                            <h3>Переписка</h3>
                            <p>Отправьте уточнения или прикрепите документы. Специалисты ответят в этом разделе и уведомят вас по почте.</p>
                        </header>

                        <?php if ($messages): ?>
                            <div class="conversation-thread" id="portal-thread">
                                <?php foreach ($messages as $message): ?>
                                    <?php
                                        $isCitizen = ($message['direction'] ?? 'citizen') === 'citizen';
                                        $authorLabel = $isCitizen
                                            ? ($message['author_name'] ?: $application['applicant_name'] ?: 'Вы')
                                            : ($message['full_name'] ? shortStaffName($message['full_name']) : ($message['author_name'] ?: 'Сотрудник портала'));
                                        $timestamp = date('d.m.Y H:i', strtotime($message['created_at']));
                                        $attachments = $message['attachments'] ?? [];
                                        $initial = mb_strtoupper(mb_substr($authorLabel, 0, 1, 'UTF-8') ?: '•', 'UTF-8');
                                        $bubbleClasses = 'conversation-message ' . ($isCitizen ? 'from-citizen' : 'from-staff');
                                        if ($highlightedMessageId && (int)$message['id'] === $highlightedMessageId) {
                                            $bubbleClasses .= ' recent';
                                        }
                                    ?>
                                    <article class="<?= $bubbleClasses; ?>" data-message-id="<?= (int)$message['id']; ?>">
                                        <span class="author-avatar" aria-hidden="true"><?= htmlspecialchars($initial); ?></span>
                                        <div class="message-content">
                                            <div class="message-meta">
                                                <span class="author"><?= htmlspecialchars($authorLabel); ?></span>
                                                <span class="time"><?= htmlspecialchars($timestamp); ?></span>
                                            </div>
                                            <?php if (!empty($message['message'])): ?>
                                                <div class="message-body"><?= nl2br(htmlspecialchars($message['message'])); ?></div>
                                            <?php else: ?>
                                                <div class="message-body muted">Сообщение без текста.</div>
                                            <?php endif; ?>
                                            <?php if ($attachments): ?>
                                                <ul class="attachments">
                                                    <?php foreach ($attachments as $file): ?>
                                                        <li>
                                                            <span class="attachment-icon" aria-hidden="true">📎</span>
                                                            <a href="download_application_file.php?id=<?= (int)$file['id']; ?>&code=<?= urlencode($application['tracking_code']); ?>&token=<?= urlencode($accessToken); ?>">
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
                            <div class="alert info">Переписка пока отсутствует. Задайте вопрос или отправьте документы через форму ниже.</div>
                        <?php endif; ?>

                        <form method="post" class="portal-form" id="message-form" enctype="multipart/form-data">
                            <input type="hidden" name="action" value="send_message">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken); ?>">
                            <input type="hidden" name="tracking_code" value="<?= htmlspecialchars($trackingCode); ?>">
                            <input type="hidden" name="access_token" value="<?= htmlspecialchars($accessToken); ?>">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label for="author_name">Как к вам обращаться</label>
                                    <input type="text" id="author_name" name="author_name" value="<?= htmlspecialchars($_POST['author_name'] ?? ($application['applicant_name'] ?? '')); ?>" placeholder="ФИО или краткое имя">
                                </div>
                                <div class="form-group">
                                    <label for="author_email">Email для уведомлений</label>
                                    <input type="email" id="author_email" name="author_email" value="<?= htmlspecialchars($_POST['author_email'] ?? ($application['applicant_email'] ?? '')); ?>" placeholder="example@mail.ru">
                                    <span class="helper-text">На этот адрес придёт уведомление, когда специалисты ответят.</span>
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="message_body">Сообщение</label>
                                <textarea id="message_body" name="message_body" placeholder="Опишите, что необходимо уточнить или какие документы прилагаете." required><?= htmlspecialchars($_POST['message_body'] ?? ''); ?></textarea>
                            </div>
                            <div class="form-group">
                                <label for="attachments">Вложения</label>
                                <input type="file" id="attachments" name="attachments[]" multiple>
                                <span class="helper-text">До 10 МБ, поддерживаются изображения, PDF и офисные документы.</span>
                            </div>
                            <div class="actions">
                                <button type="submit">Отправить сообщение</button>
                                <a href="index.php">На главную</a>
                            </div>
                        </form>
                    </section>

                    <aside class="portal-timeline">
                        <h3>История обработки</h3>
                        <?php if ($timeline): ?>
                            <ul>
                                <?php foreach ($timeline as $event): ?>
                                    <?php
                                        $displayName = $event['full_name'] ? shortStaffName($event['full_name']) : 'Система портала';
                                    ?>
                                    <li>
                                        <strong><?= htmlspecialchars($event['status']); ?></strong>
                                        <span class="time"><?= date('d.m.Y H:i', strtotime($event['created_at'])); ?> — <?= htmlspecialchars($displayName); ?></span>
                                        <?php if (!empty($event['comment'])): ?>
                                            <p><?= nl2br(htmlspecialchars($event['comment'])); ?></p>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <p>История обновлений пока отсутствует. После проверки специалисты опубликуют информацию о статусе.</p>
                        <?php endif; ?>
                    </aside>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const thread = document.querySelector('#portal-thread');
            if (thread) {
                thread.scrollTop = thread.scrollHeight;
            }
        });
    </script>
</body>
</html>
