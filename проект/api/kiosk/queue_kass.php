<?php
session_start();
require_once '../../db_connect.php';
require_once __DIR__ . '/../../includes/queue_helpers.php';
ini_set('display_errors', 1);
error_reporting(E_ALL);
// echo "<pre>SESSION DATA:\n";
// print_r($_SESSION);
// echo "</pre>";
// Проверяем, есть ли user_id в сессии
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Получаем данные пользователя из базы
$query = $db->prepare("SELECT id, queue_id, queue_letter, full_code, telegram_id FROM queue_users WHERE id = ?");
$query->execute([$user_id]);
$user = $query->fetch();

if (!$user) {
    session_destroy();
    header("Location: index.php");
    exit();
}

$queue_id = $user['queue_id'];
$queueNumber = $user['full_code'];
$queue_letter = $user['queue_letter'] ?? '';
$telegram_id = $user['telegram_id'] ?? null;

// Считаем людей перед пользователем
$query = $db->prepare("SELECT COUNT(*) AS count FROM queue_users WHERE queue_id = ? AND full_code < ?");
$query->execute([$queue_id, $queueNumber]);
$count = $query->fetch()['count'] ?? 0;

// Генерируем ссылку на бота и QR-код
$botUsername = "TapQueueBot";
$safeLetter = queueLetterToAscii($queue_letter ?: mb_substr($queueNumber, 0, 1, 'UTF-8'));
$safeCode = $safeLetter . preg_replace('/[^0-9]/', '', mb_substr($queueNumber, 1));
$botLink = "https://t.me/{$botUsername}?start={$user_id}_{$safeCode}";
$qrCodeURL = "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=" . urlencode($botLink);

// Обработка кнопкт назад
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['Backk'])) {
    // Очистка сессии
    session_unset();
    session_destroy();
    header("Location: index.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Ваш номер</title>
    <link rel="stylesheet" href="../../css/queue_page_kass.css?v=<?= time(); ?>">
</head>
<body>
    <div id="exit-timer-display">30 сек</div>
    <div class="queue-container">
        <div class="canvas-wrapper">
            <canvas id="circleCanvas" width="100" height="100"></canvas>
            <div class="number-display"><?= htmlspecialchars($queueNumber) ?></div>
            <!-- <div class="numbere"><?= $botLink ?></div> -->
        </div>

        <p class="info-text">перед вами <span id="people-count"><?= $count ?></span> <?= ($count == 1 ? 'человек' : ($count >= 2 && $count <= 4 ? 'человека' : 'человек')) ?></p>
        <p>Отсканируйте QR-код, чтобы подключить уведомления в Telegram</p>

        <div id="qrcode-wrapper">
            <div id="qrcode"></div>
            <img src="/telegram.png" class="qr-logo" alt="Telegram">
        </div>

        <form method="post">
            <div class="buttons">
                <button type="submit" name="Backk" class="back" style="z-index: 9; position: relative;">🔙 Вернуться на главную</button>
                <!-- <button type="button" class="leave" onclick="leaveQueue()">Покинуть очередь</button> -->
            </div>
        </form>
    </div>

    <!-- Модалка бездействия -->
    <div id="idle-modal" class="modal" style="z-index: 10;">
        <div class="modal-content">
            <h2>Вы ещё с нами?</h2>
            <p>Вы будете возвращены на главную через <span id="idle-timer">15</span> сек...</p>
            <button onclick="acknowledge()">Да, я здесь!</button>
        </div>
    </div>

    <div id="signature-overlay">Made by N. Dmitry | о-П 923/1 | @deffsss</div>
    
    <script>
        function leaveQueue() {
            fetch("./leave_queue_kass.php", {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({ user_id: <?= json_encode($user_id) ?> })
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === "success") {
                    window.location.href = "index.php";
                } else {
                    alert("❌ Ошибка: " + data.message);
                }
            })
            .catch(err => {
                alert("❌ Ошибка соединения.");
                console.error(err);
            });
        }
    </script>

    <script>
        let countdownTimer;
        const idleTotal = 60;     // общее время бездействия
        const finalWarning = 15;  // за сколько секунд показать модалку
        let timeLeft = idleTotal;

        const timerDisplay = document.getElementById("exit-timer-display");
        const modal = document.getElementById("idle-modal");
        const modalTimer = document.getElementById("idle-timer");

        /////////////////////////////////////////////////////////////////////////
        function pluralPeople(n) {
            n = Math.abs(n);
            if (n % 10 === 1 && n % 100 !== 11) return 'человек';
            if (n % 10 >= 2 && n % 10 <= 4 && (n % 100 < 10 || n % 100 >= 20)) return 'человека';
            return 'человек';
        }

        // Обновим правильное склонение сразу
        document.addEventListener('DOMContentLoaded', () => {
            const countSpan = document.getElementById("people-count");
            if (countSpan) {
                const count = parseInt(countSpan.textContent);
                countSpan.nextSibling.textContent = " " + pluralPeople(count);
            }
        });///////////////////////////////////////////////////////////////////////

        function updateExitTimer(seconds) {
            if (timerDisplay) {
                timerDisplay.textContent = `До выхода: ${seconds} сек`;
            }
        }

        function resetIdleTimer() {
            clearInterval(countdownTimer);
            modal.style.display = "none";
            timeLeft = idleTotal;
            updateExitTimer(timeLeft);

            countdownTimer = setInterval(() => {
                timeLeft--;
                updateExitTimer(timeLeft);

                if (timeLeft === finalWarning) {
                    modal.style.display = "flex";
                }

                if (timeLeft <= finalWarning) {
                    modalTimer.textContent = timeLeft;
                }

                if (timeLeft <= 0) {
                    clearInterval(countdownTimer);
                    window.location.href = "index.php";
                }
            }, 1000);
        }

        // Сброс таймера при активности
        ["click", "keydown"].forEach(evt =>
            document.addEventListener(evt, resetIdleTimer)
        );

        // Кнопка в модалке
        function acknowledge() {
            resetIdleTimer();
        }

        // Старт таймера при загрузке
        resetIdleTimer();
        
    </script>
    <script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
    <script>
        const qrText = <?= json_encode($botLink) ?>;
        new QRCode(document.getElementById("qrcode"), {
            text: qrText,
            width: 200,
            height: 200,
            colorDark: "#6f5fff",
            colorLight: "#ffffff",
            correctLevel: QRCode.CorrectLevel.H
        });
    </script>
    <script src="../../js/script.js?v=<?= time(); ?>"></script>
</body>
</html>
