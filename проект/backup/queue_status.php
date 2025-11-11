<?php
require_once 'db_connect.php';
session_start();

// Получаем все данные по четырём очередям
$query = $db->query("
    SELECT
        q.id AS queue_id,
        q.name AS queue_name,
        u.id AS user_id,
        u.user_name,
        u.full_code AS position_number,
        u.called_by_worker,
        w.office,
        w.desk,
        u.status
    FROM queue_users u
    JOIN queues q ON u.queue_id = q.id
    LEFT JOIN users w ON u.called_by_worker = w.id
    WHERE q.id IN (1, 2, 3, 4)
    ORDER BY u.queue_id, u.called_by_worker DESC, u.queue_number ASC
");

$queue_data = $query->fetchAll(PDO::FETCH_ASSOC);

// Группируем данные по очередям
$queues = [
    'waiting' => ['name' => 'Ожидающие', 'users' => []],
    1 => ['name' => 'Консультация/Подача документов по записи', 'called' => []],
    2 => ['name' => 'Консультация/Подача документов без записи', 'called' => []],
    3 => ['name' => 'Подписание документов первично', 'called' => []],
    4 => ['name' => 'Донесение документов', 'called' => []]
];

$calledUserIds = [];
foreach ($queue_data as $row) {
    if ($row['called_by_worker'] && in_array($row['status'], ['called', 'notified'])) {
        $queues[$row['queue_id']]['called'][] = $row;
        $calledUserIds[$row['user_id']] = true;
    }
    }

// Только те, кто НЕ был вызван
foreach ($queue_data as $row) {
    if (!isset($calledUserIds[$row['user_id']]) && $row['status'] === 'waiting') {
        $queues['waiting']['users'][] = $row;
    }
}

?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Табло очереди</title>
    <link rel="stylesheet" href="css/queue_status.css?v=<?= time(); ?>">
</head>
<body>
    <div class="container">
        <div class="queues-wrapper">
            <!-- Панель ожидания -->
            <div class="queue-column" data-queue="waiting">
                <h2 class="queue-title">Ожидающие</h2>
                <ul class="waiting-list">
                    <?php if (!empty($queues['waiting']['users'])): ?>
                        <?php foreach ($queues['waiting']['users'] as $user): ?>
                            <li class="queue-item">
                                <span class="position"><?= htmlspecialchars($user['position_number']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <li class="empty">Ожидающих нет</li>
                    <?php endif; ?>
                </ul>
            </div>

            <!-- Очереди вызванных -->
            <?php foreach ([1, 2, 3, 4] as $queue_id): ?>
                <div class="queue-column" data-queue="<?= $queue_id ?>">
                    <h2 class="queue-title"><?= htmlspecialchars($queues[$queue_id]['name']) ?></h2>
                    <ul class="called-list">
                        <?php if (!empty($queues[$queue_id]['called'])): ?>
                            <?php foreach ($queues[$queue_id]['called'] as $user): ?>
                                <li class="queue-item">
                                    <span class="position"><?= htmlspecialchars($user['position_number']) ?></span>
                                    <span class="location">➡ Кабинет <?= htmlspecialchars($user['office'] ?? '—') ?>, Стол <?= htmlspecialchars($user['desk'] ?? '—') ?></span>
                                </li>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <li class="empty">Нет вызванных</li>
                        <?php endif; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <script>
        const spokenClients = new Set();
        let selectedVoice = null;

        function loadVoices() {
            const voices = speechSynthesis.getVoices();
            selectedVoice = voices.find(v => v.name.includes("Microsoft Dmitry Online") && v.lang === "ru-RU") || voices.find(v => v.lang === "ru-RU");
        }

        speechSynthesis.onvoiceschanged = loadVoices;
        loadVoices();

        function speakClient(client) {
            if (!selectedVoice) return;
            const msg = new SpeechSynthesisUtterance(`Номер ${client.position_number}. Кабинет ${client.office}. Стол ${client.desk}.`);
            msg.voice = selectedVoice;
            msg.lang = "ru-RU";
            msg.rate = 1;
            speechSynthesis.speak(msg);
        }

        function updateQueueHTML(queues) {
            // Обновляем панель "Ожидающие"
            const waitingColumn = document.querySelector('.queue-column[data-queue="waiting"]');
            if (waitingColumn && queues.waiting && queues.waiting.users) {
                const waitingList = waitingColumn.querySelector(".waiting-list");
                waitingList.innerHTML = "";

                if (queues.waiting.users.length > 0) {
                    queues.waiting.users.forEach(user => {
                        const li = document.createElement("li");
                        li.className = "queue-item";
                        li.innerHTML = `<span class="position">${user.position_number}</span>`;
                        waitingList.appendChild(li);
                    });
                } else {
                    waitingList.innerHTML = '<li class="empty">Ожидающих нет</li>';
                }
            }

            // 🔁 Обновляем очереди 1–4
            Object.entries(queues).forEach(([queueId, queue]) => {
                if (queueId === "waiting") return;

                const column = document.querySelector(`.queue-column[data-queue="${queueId}"]`);
                if (!column) return;

                const calledList = column.querySelector(".called-list");
                if (calledList) {
                    calledList.innerHTML = "";

                    if (queue.called && queue.called.length > 0) {
                        queue.called.forEach(client => {
                            const key = `${client.user_id}_${queueId}`;
                            if (!spokenClients.has(key)) {
                                speakClient(client);
                                spokenClients.add(key);
                            }

                            const li = document.createElement("li");
                            li.className = "queue-item";
                            li.innerHTML = `
                                <span class="position">${client.position_number}</span>
                                <span class="location">➡ Кабинет ${client.office ?? '—'}, Стол ${client.desk ?? '—'}</span>
                            `;
                            calledList.appendChild(li);
                        });
                    } else {
                        calledList.innerHTML = '<li class="empty">Нет вызванных</li>';
                    }
                }
            });
        }

        function fetchQueueData() {
            fetch("api/get_queue_data.php")
                .then(res => res.json())
                .then(data => {
                    if (data.success && data.queues) {
                        updateQueueHTML(data.queues); // 💥 именно здесь происходит обновление всех панелей
                    }
                })
                .catch(err => console.error("❌ Ошибка загрузки очереди:", err));
        }

        // 🔁 Обновление каждые 5 секунд
        setInterval(fetchQueueData, 5000);

        // 🔁 Первичная загрузка
        fetchQueueData();
    </script>

</body>
</html>
