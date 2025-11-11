<?php
require_once 'db_connect.php';
require_once __DIR__ . '/includes/queue_helpers.php';

$queues = fetchQueueOverview($db);
$queueNames = [];
$order = [];

foreach ($queues as $queue) {
    $queueId = (int)$queue['id'];
    $queueNames[$queueId] = $queue['name'];
    $order[] = $queueId;
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Табло очереди</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="css/queue_status.css?v=<?= time(); ?>">
</head>
<body>
    <div class="container">
        <div class="queues-wrapper">
            <div class="queue-column" data-queue="waiting">
                <h2 class="queue-title">Ожидающие</h2>
                <ul class="waiting-list"><li class="empty">Загрузка...</li></ul>
            </div>

            <?php if (!empty($order)): ?>
                <?php foreach ($order as $queueId): ?>
                    <div class="queue-column" data-queue="<?= $queueId; ?>">
                        <h2 class="queue-title"><?= htmlspecialchars($queueNames[$queueId] ?? ('Очередь ' . $queueId)); ?></h2>
                        <ul class="called-list"><li class="empty">Загрузка...</li></ul>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="queue-column empty-state">
                    <h2 class="queue-title">Очереди не настроены</h2>
                    <p class="empty">Добавьте направления в разделе администрирования.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        const spokenClients = new Set();
        let selectedVoice = null;
        let queueOrder = <?= json_encode($order, JSON_UNESCAPED_UNICODE); ?>;

        function loadVoices() {
            const voices = speechSynthesis.getVoices();
            selectedVoice = voices.find(v => v.name.includes("Microsoft Dmitry Online")) ||
                            voices.find(v => v.lang === "ru-RU");
        }

        speechSynthesis.onvoiceschanged = loadVoices;
        loadVoices();

        function speakClient(client) {
            if (!selectedVoice) return;
            const msg = new SpeechSynthesisUtterance(`Номер ${client.position_number}. Кабинет ${client.office ?? '—'}.`);
            msg.voice = selectedVoice;
            msg.lang = "ru-RU";
            msg.rate = 1;
            speechSynthesis.speak(msg);
        }

        function updateQueueHTML(queues) {
            if (Array.isArray(queues.order) && queues.order.length) {
                queueOrder = queues.order;
            }

            const waitingList = document.querySelector('.queue-column[data-queue="waiting"] .waiting-list');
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

            queueOrder.forEach(queueId => {
                const queue = queues[queueId];
                const column = document.querySelector(`.queue-column[data-queue="${queueId}"]`);
                if (!column) {
                    return;
                }

                if (queue) {
                    column.querySelector('.queue-title').innerText = queue.name;
                }

                const list = column.querySelector('.called-list');
                list.innerHTML = "";

                if (queue && Array.isArray(queue.called) && queue.called.length > 0) {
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
                            <span class="location">➡ Кабинет ${client.office ?? '—'}</span>
                        `;
                        list.appendChild(li);
                    });
                } else {
                    list.innerHTML = '<li class="empty">Нет вызванных</li>';
                }
            });
        }

        function fetchQueueData() {
            fetch("api/get_queue_data.php")
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        updateQueueHTML(data.queues);
                    }
                })
                .catch(err => console.error("Ошибка загрузки:", err));
        }

        fetchQueueData();
        setInterval(fetchQueueData, 5000);
    </script>
</body>
</html>
