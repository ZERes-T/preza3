<?php
session_start();
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/includes/application_helpers.php';
require_once __DIR__ . '/includes/notification_service.php';
require_once __DIR__ . '/includes/security.php';

ensureApplicationTables($db);

$errors = [];
$successMessage = null;
$notificationMessage = null;
$trackingCode = null;
$portalPath = null;
$csrfToken = getCsrfToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Сессия формы истекла. Обновите страницу и попробуйте снова.';
    }

    $name = trim($_POST['applicant_name'] ?? '');
    $phone = trim($_POST['applicant_phone'] ?? '');
    $email = trim($_POST['applicant_email'] ?? '');
    $service = trim($_POST['service_category'] ?? '');
    $description = trim($_POST['description'] ?? '');

    if ($name === '') {
        $errors[] = 'Укажите ФИО заявителя.';
    }

    if ($service === '') {
        $errors[] = 'Выберите направление обращения.';
    }

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Укажите корректный электронный адрес.';
    }

    if (empty($errors)) {
        try {
            $trackingCode = generateTrackingCode($db);
            $stmt = $db->prepare(
                'INSERT INTO applications (tracking_code, applicant_name, applicant_phone, applicant_email, service_category, description) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$trackingCode, $name, $phone, $email, $service, $description]);
            $applicationId = (int)$db->lastInsertId();

            $accessToken = assignApplicationAccessToken($db, $applicationId);
            if ($accessToken !== '') {
                $portalPath = getApplicationPortalPath($trackingCode, $accessToken);
            }

            $initialStatus = 'Получено';
            $comment = 'Заявление зарегистрировано и направлено специалисту для первичной проверки.';
            $historyStmt = $db->prepare(
                'INSERT INTO application_updates (application_id, status, comment) VALUES (?, ?, ?)'
            );
            $historyStmt->execute([$applicationId, $initialStatus, $comment]);

            $applicationData = [
                'id' => $applicationId,
                'tracking_code' => $trackingCode,
                'applicant_name' => $name,
                'applicant_email' => $email,
                'service_category' => $service,
                'access_token' => $accessToken ?? null,
            ];

            $notificationSent = sendSubmissionNotification($applicationData);

            if ($notificationSent) {
                $notificationMessage = 'На указанный email отправлено уведомление с кодом отслеживания.';
            } elseif ($email === '') {
                $notificationMessage = 'Чтобы получать уведомления на почту, добавьте адрес электронной почты.';
            } else {
                $notificationMessage = 'Не удалось отправить письмо на указанный адрес. Проверьте настройки почты.';
            }

            $successMessage = 'Заявление принято в работу.';
            $_POST = [];
        } catch (Throwable $e) {
            $errors[] = 'Не удалось сохранить данные. Попробуйте ещё раз или обратитесь в ближайший центр обслуживания.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Подать заявление — Портал обращений граждан</title>
    <link rel="stylesheet" href="css/forms.css?v=<?= time(); ?>">
</head>
<body>
    <span class="particle" style="width: 14px; height: 14px; top: 18%; left: 16%; animation-delay: 0s;"></span>
    <span class="particle" style="width: 20px; height: 20px; top: 70%; left: 82%; animation-delay: 2s;"></span>
    <span class="particle" style="width: 9px; height: 9px; top: 42%; left: 32%; animation-delay: 4s;"></span>
    <span class="particle" style="width: 16px; height: 16px; top: 58%; left: 52%; animation-delay: 1s;"></span>
    <span class="particle" style="width: 7px; height: 7px; top: 28%; left: 72%; animation-delay: 3s;"></span>
    <span class="particle" style="width: 22px; height: 22px; top: 84%; left: 20%; animation-delay: 5s;"></span>

    <div class="main-wrapper">
        <div class="card">
            <h1>Подать обращение</h1>
            <p class="subtitle">Заполните данные заявителя. После отправки вы получите уникальный код для отслеживания статуса.</p>

            <?php if (!empty($errors)): ?>
                <div class="alert error">
                    <?= implode('<br>', array_map('htmlspecialchars', $errors)); ?>
                </div>
            <?php endif; ?>

            <?php if ($successMessage && $trackingCode): ?>
                <div class="alert success">
                    <strong><?= htmlspecialchars($successMessage); ?></strong><br>
                    Код отслеживания: <span class="badge"><?= htmlspecialchars($trackingCode); ?></span> Сохраните его или отправьте себе на почту.
                    <?php if ($portalPath): ?>
                        <p style="margin-top: 8px;">Портал обращения: <a href="<?= htmlspecialchars($portalPath); ?>" target="_blank" rel="noopener">открыть страницу взаимодействия</a>. Ссылка содержит личный токен — не передавайте её посторонним.</p>
                    <?php endif; ?>
                    <?php if ($notificationMessage): ?>
                        <p style="margin-top: 8px; font-size: 0.95em;"><?= htmlspecialchars($notificationMessage); ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <form method="post" novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken); ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="applicant_name">ФИО заявителя *</label>
                        <input type="text" id="applicant_name" name="applicant_name" value="<?= htmlspecialchars($_POST['applicant_name'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="applicant_phone">Контактный телефон</label>
                        <input type="text" id="applicant_phone" name="applicant_phone" placeholder="+7 (___) ___-__-__" value="<?= htmlspecialchars($_POST['applicant_phone'] ?? ''); ?>">
                        <span class="helper-text">Укажем, если потребуется уточнить информацию.</span>
                    </div>
                    <div class="form-group">
                        <label for="applicant_email">Электронная почта</label>
                        <input type="email" id="applicant_email" name="applicant_email" value="<?= htmlspecialchars($_POST['applicant_email'] ?? ''); ?>">
                        <span class="helper-text">На этот адрес можно отправить уведомление с кодом отслеживания.</span>
                    </div>
                    <div class="form-group">
                        <label for="service_category">Услуга *</label>
                        <select id="service_category" name="service_category" required>
                            <option value="" disabled <?= empty($_POST['service_category'] ?? '') ? 'selected' : ''; ?>>Выберите направление</option>
                            <option value="Социальная поддержка" <?= (($_POST['service_category'] ?? '') === 'Социальная поддержка') ? 'selected' : ''; ?>>Социальная поддержка</option>
                            <option value="Регистрация недвижимости" <?= (($_POST['service_category'] ?? '') === 'Регистрация недвижимости') ? 'selected' : ''; ?>>Регистрация недвижимости</option>
                            <option value="Госуслуги для бизнеса" <?= (($_POST['service_category'] ?? '') === 'Госуслуги для бизнеса') ? 'selected' : ''; ?>>Госуслуги для бизнеса</option>
                            <option value="ЗАГС и семейные вопросы" <?= (($_POST['service_category'] ?? '') === 'ЗАГС и семейные вопросы') ? 'selected' : ''; ?>>ЗАГС и семейные вопросы</option>
                            <option value="Другое" <?= (($_POST['service_category'] ?? '') === 'Другое') ? 'selected' : ''; ?>>Другое</option>
                        </select>
                    </div>
                </div>
                <div class="form-group" style="margin-top: 16px;">
                    <label for="description">Опишите суть обращения</label>
                    <textarea id="description" name="description" placeholder="Расскажите, какую услугу необходимо получить. Какие документы уже подготовлены?"><?= htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                </div>

                <div class="actions">
                    <button type="submit">Отправить заявление</button>
                    <a href="index.php">Вернуться на главную</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
