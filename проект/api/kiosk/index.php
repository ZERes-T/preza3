<?php
session_start();
require_once '../../db_connect.php';
require_once __DIR__ . '/../../includes/queue_helpers.php';

$queues = fetchQueueOverview($db);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Электронная очередь</title>
    <link rel="stylesheet" href="../../css/kiosk.css?v=<?= time(); ?>">
</head>
<body>
    <div class="container kiosk-intake">
        <div class="form-wrapper">
            <h1>Добро пожаловать!</h1>
            <p>Пожалуйста, введите ваше имя, контактные данные и выберите нужное направление, чтобы занять очередь.</p>
            <form id="queue-form" action="../../api/kiosk/join_queue_kass.php" method="POST">
                <input type="text" id="name" name="name" placeholder=" Введите ваше имя" required>
                <input type="tel" id="phone" name="phone" placeholder=" +7 (___) ___-__-__" maxlength="18" required>
                <input type="email" id="email" name="email" placeholder=" name@example.com" required>
                <div id="queue-container" class="queue-list hidden">
                    <ul class="queue-list" id="queueList">
                        <?php foreach ($queues as $queue): ?>
                            <li class="queue-item"
                                data-id="<?= (int)$queue['id']; ?>"
                                data-letter="<?= htmlspecialchars($queue['letter']); ?>"
                                data-waiting="<?= (int)$queue['waiting']; ?>">
                                <span class="checkmark"></span>
                                <div class="queue-item-body">
                                    <strong><?= htmlspecialchars($queue['name']); ?></strong>
                                    <span class="queue-meta">Очередь <?= htmlspecialchars($queue['letter'] ?? '—'); ?> · ожидают <?= (int)$queue['waiting']; ?></span>
                                    <span class="queue-description"><?= htmlspecialchars($queue['description'] ?? 'Приём по данному направлению ведётся специалистами центра.'); ?></span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <input type="hidden" name="queue_id" id="selectedQueue">
                    <button type="submit" disabled id="submit-button">Занять очередь</button>
                </div>
            </form>
            <div id="warning-popup" style="display:none; position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; padding: 20px; box-shadow: 0px 4px 6px rgba(0, 0, 0, 0.1); text-align: center;">
                <p>⏳ Вы ещё здесь?</p>
                <button onclick="resetIdleTimer()" style="background: #6b83ff; cursor: pointer;">Да</button>
                <p id="countdown-text" style="font-size: 12px; text-align: center; color: gray;"></p>
            </div>
        </div>
    </div>

    <div class="particle" style="width: 8px; height: 8px; top: 15%; left: 10%; animation-delay: 0s;"></div>
    <div class="particle" style="width: 12px; height: 12px; top: 70%; left: 85%; animation-delay: 2s;"></div>
    <div class="particle" style="width: 6px; height: 6px; top: 40%; left: 25%; animation-delay: 4s;"></div>
    <div class="particle" style="width: 10px; height: 10px; top: 60%; left: 60%; animation-delay: 1s;"></div>
    <div class="particle" style="width: 5px; height: 5px; top: 30%; left: 75%; animation-delay: 3s;"></div>
    <div class="particle" style="width: 15px; height: 15px; top: 80%; left: 15%; animation-delay: 5s;"></div>

    <div id="signature-overlay">Made by N. Dmitry | о-П 923/1 | @deffsss</div>
    <script src="../../js/kiosk.js?v=<?= time(); ?>"></script>
</body>
</html>
