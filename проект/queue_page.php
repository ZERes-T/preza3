<?php
session_start();
require_once 'db_connect.php';
require_once __DIR__ . '/includes/queue_helpers.php';

if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
    if (!empty($_SESSION['user_name'])) {
        $username = $_SESSION['user_name'];
        $query = $db->prepare("SELECT id FROM queue_users WHERE user_name = ?");
        $query->execute([$username]);
        $user = $query->fetch();

        if ($user) {
            $_SESSION['user_id'] = $user['id'];
        }
    }
}

if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$userQuery = $db->prepare("SELECT id, full_code, queue_letter, telegram_id, queue_id FROM queue_users WHERE id = ?");
$userQuery->execute([$user_id]);
$user = $userQuery->fetch();

if (!$user) {
    session_unset();
    session_destroy();
    header("Location: index.php");
    exit();
}

$queueNumber = $user['full_code'];
$queue_id = $user['queue_id'];
$queue_letter = $user['queue_letter'] ?? '';
$telegram_id = $user['telegram_id'] ?? null;

$query = $db->prepare("SELECT COUNT(*) AS count FROM queue_users WHERE queue_id = ? AND full_code < ?");
$query->execute([$queue_id, $queueNumber]);
$count = $query->fetch()['count'] ?? 0;

$botUsername = "TapQueueBot";
$safeLetter = queueLetterToAscii($queue_letter ?: mb_substr($queueNumber, 0, 1, 'UTF-8'));
$safeCode = $safeLetter . preg_replace('/[^0-9]/', '', mb_substr($queueNumber, 1));
$botLink = "https://t.me/{$botUsername}?start={$user_id}_{$safeCode}";

$queues = fetchQueueOverview($db);
$queueDetails = null;
foreach ($queues as $queue) {
    if ((int)$queue['id'] === (int)$queue_id) {
        $queueDetails = $queue;
        break;
    }
}

$telegramSubscribed = !empty($telegram_id);
$userEmail = $_SESSION['user_email'] ?? null;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (isset($_POST['leave_queue']) || isset($_POST['back']) || isset($_POST['enable_notifications'])) {
        session_destroy();
        session_unset();

        header("Location: index.php");
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ваш электронный талон</title>
    <link rel="stylesheet" href="css/forms.css?v=<?= time(); ?>">
    <link rel="stylesheet" href="css/queue_page.css?v=<?= time(); ?>">
</head>
<body class="queue-ticket-page">
    <span class="particle" style="width: 12px; height: 12px; top: 14%; left: 12%; animation-delay: 0s;"></span>
    <span class="particle" style="width: 18px; height: 18px; top: 68%; left: 78%; animation-delay: 2s;"></span>
    <span class="particle" style="width: 9px; height: 9px; top: 36%; left: 30%; animation-delay: 4s;"></span>
    <span class="particle" style="width: 15px; height: 15px; top: 58%; left: 52%; animation-delay: 1s;"></span>
    <span class="particle" style="width: 7px; height: 7px; top: 26%; left: 74%; animation-delay: 3s;"></span>
    <span class="particle" style="width: 20px; height: 20px; top: 84%; left: 18%; animation-delay: 5s;"></span>

    <div class="main-wrapper">
        <div class="card queue-ticket-card">
            <div class="ticket-header">
                <h1>Ваш электронный талон</h1>
                <p class="subtitle">Сохраняйте страницу открытой — мы обновим статус в момент приглашения к окну обслуживания.</p>
            </div>

            <div class="ticket-layout">
                <div class="ticket-visual">
                    <div class="ticket-circle">
                        <canvas id="circleCanvas" width="220" height="220"></canvas>
                        <div class="number-display"><?= htmlspecialchars($queueNumber ?? '—'); ?></div>
                    </div>
                    <?php if ($queue_letter): ?>
                        <div class="ticket-direction">Направление <?= htmlspecialchars(mb_strtoupper($queue_letter, 'UTF-8')); ?></div>
                    <?php endif; ?>
                </div>

                <div class="ticket-info">
                    <div class="queue-meta">
                        <p class="queue-position">Перед вами <strong id="people-count"><?= (int)$count; ?></strong> человек</p>
                        <?php if ($queueDetails): ?>
                            <p class="queue-summary">Всего ожидают: <strong><?= (int)($queueDetails['waiting'] ?? 0); ?></strong> · <?= htmlspecialchars($queueDetails['name']); ?></p>
                            <p class="queue-description"><?= htmlspecialchars($queueDetails['description'] ?? 'Приём ведётся профильными специалистами центра.'); ?></p>
                        <?php endif; ?>
                    </div>

                    <div id="status-container" class="status-panel">
                        <h2 id="status-header">⏳ Ожидайте вызова...</h2>
                        <p id="waiting-text" class="status-text">Мы уведомим вас, как только очередь подойдёт. Следите за экраном и звуковым сигналом.</p>
                        <p id="invited-text" class="status-text hidden">Пожалуйста, проследуйте к указанному кабинету.</p>
                        <p id="office-info" class="status-text" style="display: none;">➡ Кабинет: <strong id="client-office">—</strong></p>
                    </div>

                    <div class="notification-hint">
                        <h3>Получайте уведомления о приглашении</h3>
                        <p>Чтобы не пропустить вызов, подключите удобный способ оповещения. Мы пришлём сообщение сразу после приглашения.</p>
                        <?php if (!empty($userEmail)): ?>
                            <p class="hint-status">Письмо с талоном отправлено на <?= htmlspecialchars($userEmail); ?>.</p>
                        <?php endif; ?>
                        <?php if ($telegramSubscribed): ?>
                            <p class="hint-status">✅ Вы уже подписаны на уведомления в Telegram.</p>
                        <?php else: ?>
                            <p class="hint-status">Подключите Telegram-бота или включите уведомления браузера.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="actions ticket-actions">
                <form method="post" class="inline-form">
                    <button type="submit" name="back">Вернуться на портал</button>
                </form>
                <button type="button" class="notify" onclick="showNotificationPopup()">Опции уведомлений</button>
                <button type="button" class="leave" onclick="leaveQueue()">Покинуть очередь</button>
            </div>
        </div>
    </div>

    <div class="notification-popup" id="notificationPopup">
        <button type="button" class="popup-close" onclick="hideNotificationPopup()" aria-label="Закрыть">&times;</button>
        <h3>Способы уведомлений</h3>
        <p>Выберите удобный канал, чтобы получать информацию о приглашении к окну обслуживания.</p>
        <div class="popup-buttons">
            <?php if ($telegramSubscribed): ?>
                <span class="popup-info">✅ Telegram-уведомления уже активированы.</span>
            <?php else: ?>
                <a href="<?= htmlspecialchars($botLink); ?>" class="popup-link" target="_blank" rel="noopener">🔔 Подключить уведомления в Telegram</a>
            <?php endif; ?>
            <button type="button" class="popup-action" onclick="enableNotification('browser')">Включить в браузере</button>
        </div>
    </div>

    <div id="confirm-modal" class="modal">
        <div class="modal-content">
            <h2>Покинуть очередь?</h2>
            <p>Ваш талон будет аннулирован, и вернуться в очередь можно будет только оформив его заново.</p>
            <div class="modal-buttons">
                <button id="confirm-yes" class="confirm-btn">Да</button>
                <button id="confirm-no" class="cancel-btn" type="button">Нет</button>
            </div>
        </div>
    </div>
    <script id="canvasScript" src="js/script.js?v=<?= time(); ?>"></script>
    <script>
        const USER_ID = <?= json_encode($user_id); ?>;
    </script>
    <script src="js/main.js?v=<?= time(); ?>"></script>
</body>
</html>
