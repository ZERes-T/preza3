<?php
session_start();
require_once 'db_connect.php';

// ✅ Выводим отладочную информацию (можно закомментировать после проверки)
// echo "<pre>SESSION DATA:\n";
// print_r($_SESSION);
// echo "</pre>";

// ✅ Проверяем, есть ли `user_id` в сессии
if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
    // Пробуем получить `user_id` из базы по `user_name`
    if (!empty($_SESSION['user_name'])) {
        $username = $_SESSION['user_name'];
        $query = $db->prepare("SELECT id FROM queue_users WHERE user_name = ?");
        $query->execute([$username]);
        $user = $query->fetch();

        if ($user) {
            $_SESSION['user_id'] = $user['id']; // Присваиваем ID в сессию
        }
    }
}

// 🛑 Если `user_id` всё ещё нет, перенаправляем на страницу входа
if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// ✅ Получаем данные пользователя по ID
$userQuery = $db->prepare("SELECT id, full_code, telegram_id, queue_id FROM queue_users WHERE id = ?");
$userQuery->execute([$user_id]);
$user = $userQuery->fetch();

if (!$user) {
    session_unset();        // очищаем сессию
    session_destroy();      // уничтожаем её
    header("Location: index.php");
    exit();
}

// ✅ Достаём нужные значения
$queueNumber = $user['full_code']; // например: "A001"
$queue_id = $user['queue_id'];
$telegram_id = $user['telegram_id'] ?? null;

// ✅ Считаем количество людей перед ним
$query = $db->prepare("SELECT COUNT(*) AS count FROM queue_users WHERE queue_id = ? AND full_code < ?");
$query->execute([$queue_id, $queueNumber]);
$count = $query->fetch()['count'] ?? 0;

// 🔗 Название бота
$botUsername = "TapQueueBot";
$safeCode = strtr($queueNumber, ['А'=>'A','Б'=>'B','В'=>'V','Г'=>'G','Д'=>'D']);

// 🔗 Генерируем ссылку с user_id и номером в очереди
$botLink = "https://t.me/{$botUsername}?start={$user_id}_{$safeCode}";

// ✅ Если пользователь уже подписан в Telegram, скрываем кнопку
$telegramButton = empty($telegram_id) 
    ? "<a href='{$botLink}' target='_blank'><button>📲 Подключить уведомления в Telegram</button></a>" 
    : "<p>✅ Вы уже подписаны на уведомления!</p>";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (isset($_POST['leave_queue']) || isset($_POST['back']) || isset($_POST['enable_notifications'])) {
        session_destroy(); // Удаляем сессию
        session_unset();
        
        // Перенаправление на главную страницу или другую нужную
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
    <title>Ваш номер</title>
    <link rel="stylesheet" href="css/queue_page.css?v=<?php echo time(); ?>">
</head>
<body>
    <div class="queue-container">
        <!-- Canvas с анимацией вокруг номера -->
        <div class="canvas-wrapper">
            <canvas id="circleCanvas" width="100" height="100"></canvas>
            <div class="number-display"><?= htmlspecialchars($queueNumber ?? '—') ?></div>
        </div>
        <p class="info-text">перед вами <span id="people-count"><?= $count ?></span> <?= ($count == 1 ? 'человек' : ($count >= 2 && $count <= 4 ? 'человека' : 'человек')) ?></p>
        
        <div id="status-container">
            <h2 id="status-header" style="color: blue;">⏳ Ожидайте вызова...</h2>
            <p id="office-info" style="display: none;">➡ Кабинет: <strong id="client-office">—</strong></p>
                <p id="desk-info" style="display: none;">📌 Стол: <strong id="client-desk">—</strong></p>
        </div>

    </p>

        <div class="buttons">
            <form method="post"><button type="submit" name="back" class="back">🔙 Вернуться</button></form>
            <button type="submit" name="enable_notifications" class="notify">🔔 Включить уведомления</button>
            <button onclick="sendBrowserNotification('Тест', 'Это пробное уведомление')">📢 Тест уведомления</button>
            <button type="button" class="leave" onclick="leaveQueue()">🚪 Покинуть очередь</button>

        </div>
        <div class="notification-popup" id="notificationPopup">
            <p>Где включить уведомления?</p>
            <div class="popup-buttons">
                <a href="<?= $botLink ?>" class="tg-btn" target="_blank">🔔 Подключить уведомления в Telegram</a>
                
                <button onclick="enableNotification('browser')">Браузер</button>
            </div>
        </div>
    </div>

    <!-- Модальное окно подтверждения -->
    <div id="confirm-modal" class="modal">
        <div class="modal-content">
            <h2>Вы уверены, что хотите покинуть очередь?</h2>
            <div class="modal-buttons">
                <button id="confirm-yes" class="confirm-btn">Да</button>
                <button id="confirm-no" class="cancel-btn">Нет</button>
            </div>
        </div>
    </div>

    <script id="canvasScript" src="js/script.js?v=<?php echo time(); ?>"></script>
    <script>
        const USER_ID = <?= json_encode($user_id) ?>;
    </script>
    
    <script>
    function switchCanvasScript(newScript) {
        const oldScript = document.getElementById("canvasScript");
        if (oldScript) oldScript.remove();

        const script = document.createElement("script");
        script.id = "canvasScript";
        script.src = newScript + "?v=" + Date.now();
        document.body.appendChild(script);
    }
    </script>

    <script>
        let lastStatus = null;

        function applyClientCalledUI(data) {
            const statusHeader = document.getElementById("status-header");
            const officeInfo = document.getElementById("office-info");
            const deskInfo = document.getElementById("desk-info");
            const officeElement = document.getElementById("client-office");
            const deskElement = document.getElementById("client-desk");

            statusHeader.innerHTML = "✅ Вас пригласили!";
            statusHeader.style.color = "green";
            officeElement.innerText = data.office;
            deskElement.innerText = data.desk;
            officeInfo.style.display = "block";
            deskInfo.style.display = "block";

            switchCanvasScript("js/greenCanvas.js");
        }

        function applyClientWaitingUI() {
            const statusHeader = document.getElementById("status-header");
            const officeInfo = document.getElementById("office-info");
            const deskInfo = document.getElementById("desk-info");

            statusHeader.innerHTML = "⏳ Ожидайте вызова...";
            statusHeader.style.color = "blue";
            officeInfo.style.display = "none";
            deskInfo.style.display = "none";

            switchCanvasScript("js/script.js");
        }

        function sendNotificationOnce(data) {
            const alreadyNotified = localStorage.getItem("notified_status") === "true";
            if (!alreadyNotified) {
                sendBrowserNotification("📣 Вас пригласили!", `Кабинет: ${data.office} | Стол: ${data.desk}`);
                localStorage.setItem("notified_status", "true");
            }
        }

        function checkClientStatus() {
            fetch('api/check_client_status.php')
                .then(response => response.json())
                .then(data => {
                    if (data.error === "not_found") {
                        // 🔁 Если пользователя удалили — редирект на главную
                        window.location.href = "index.php";
                        return;
                    }

                    if (data.success) {
                        applyClientCalledUI(data); // вызываешь отрисовку только если success
                    }

                    const isCalled = data.called === true;

                    if (isCalled && lastStatus !== "called") {
                        applyClientCalledUI(data);
                        sendNotificationOnce(data);
                        lastStatus = "called";
                    } else if (!isCalled && lastStatus !== "waiting") {
                        applyClientWaitingUI();
                        localStorage.removeItem("notified_status");
                        lastStatus = "waiting";
                    }
                })
                .catch(error => console.error("❌ Ошибка запроса:", error));
        }

        // 🔄 Обновляем при загрузке
        document.addEventListener("DOMContentLoaded", function () {
            checkClientStatus();                    // первичная проверка
            setInterval(checkClientStatus, 5000);   // фоновая проверка
        });
    </script>
    <script src="js/main.js?v=<?php echo time(); ?>"></script>
</body>
</html>
