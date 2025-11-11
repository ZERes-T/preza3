<?php
session_start();
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/queue_helpers.php';
require_once __DIR__ . '/includes/notification_service.php';

$queues = fetchQueueOverview($db);
$queueIndex = [];
foreach ($queues as $queue) {
    $queueIndex[(int)$queue['id']] = $queue;
}

if (!function_exists('describeQueueLoad')) {
    function describeQueueLoad(int $waiting): string
    {
        if ($waiting <= 0) {
            return 'Окна свободны — приходите в удобное время';
        }

        if ($waiting <= 3) {
            return 'Небольшая очередь, обслуживание начнётся быстро';
        }

        if ($waiting <= 6) {
            return 'Средняя загруженность — закладывайте немного времени';
        }

        return 'Высокая нагрузка, возможна увеличенная длительность ожидания';
    }
}

$errors = [];
$csrfToken = getCsrfToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Не удалось подтвердить запрос. Обновите страницу и попробуйте снова.';
    }

    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $queueId = isset($_POST['queue_id']) ? (int)$_POST['queue_id'] : 0;

    if ($name === '') {
        $errors[] = 'Укажите фамилию и имя заявителя.';
    }

    if ($phone === '' || preg_match('/\d{10,}/', preg_replace('/\D+/', '', $phone)) !== 1) {
        $errors[] = 'Введите контактный телефон для уведомлений.';
    }

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Укажите корректный адрес электронной почты.';
    }

    if ($queueId <= 0 || !isset($queueIndex[$queueId])) {
        $errors[] = 'Выберите направление для личного приёма.';
    }

    if (empty($errors)) {
        try {
            $ticket = createQueueTicket($db, $queueId, $name, $phone, $email);
            $_SESSION['user_id'] = $ticket['id'];
            $_SESSION['user_name'] = $name;
            $_SESSION['phone'] = $phone;
            if ($email !== '') {
                $_SESSION['user_email'] = $email;
                $queueMeta = $queueIndex[$queueId] ?? [];
                sendQueueTicketNotification($ticket, $queueMeta, $email, $name);
            }

            header('Location: queue_page.php');
            exit;
        } catch (Throwable $e) {
            $errors[] = 'Не удалось оформить талон: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Запись на личный приём</title>
    <link rel="stylesheet" href="css/forms.css?v=<?= time(); ?>">
</head>
<body class="booking-page">
    <span class="particle" style="width: 14px; height: 14px; top: 12%; left: 8%; animation-delay: 0s;"></span>
    <span class="particle" style="width: 20px; height: 20px; top: 74%; left: 72%; animation-delay: 2s;"></span>
    <span class="particle" style="width: 9px; height: 9px; top: 32%; left: 28%; animation-delay: 4s;"></span>
    <span class="particle" style="width: 16px; height: 16px; top: 56%; left: 54%; animation-delay: 1s;"></span>
    <span class="particle" style="width: 7px; height: 7px; top: 24%; left: 76%; animation-delay: 3s;"></span>
    <span class="particle" style="width: 22px; height: 22px; top: 82%; left: 18%; animation-delay: 5s;"></span>

    <div class="main-wrapper">
        <div class="card booking-card">
            <h1>Запись на личный приём</h1>
            <p class="subtitle">Выберите направление обслуживания, укажите контактные данные и получите электронный талон без очереди.</p>

            <?php if ($errors): ?>
                <div class="alert error">
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?= htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="post" class="form-grid" id="booking-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken); ?>">
                <div class="form-group" style="grid-column: 1 / -1;">
                    <label for="name">Фамилия и имя</label>
                    <input type="text" id="name" name="name" value="<?= htmlspecialchars($_POST['name'] ?? ''); ?>" required>
                </div>
                <div class="form-group" style="grid-column: 1 / -1;">
                    <label for="phone">Контактный телефон</label>
                    <input type="tel" id="phone" name="phone" placeholder="+7 (___) ___-__-__" value="<?= htmlspecialchars($_POST['phone'] ?? ''); ?>" required>
                    <span class="helper-text">Укажем номер в SMS или звонке, когда подойдёт ваша очередь.</span>
                </div>
                <div class="form-group" style="grid-column: 1 / -1;">
                    <label for="email">Электронная почта</label>
                    <input type="email" id="email" name="email" placeholder="name@example.com" value="<?= htmlspecialchars($_POST['email'] ?? ''); ?>">
                    <span class="helper-text">На этот адрес отправим электронный талон и уведомления о статусе.</span>
                </div>

                <div class="form-group" style="grid-column: 1 / -1;">
                    <label>Направление обслуживания</label>
                    <div class="queue-picker">
                        <?php foreach ($queues as $queue): ?>
                            <button type="button"
                                    class="queue-option<?= (isset($_POST['queue_id']) && (int)$_POST['queue_id'] === (int)$queue['id']) ? ' selected' : ''; ?>"
                                    data-queue="<?= (int)$queue['id']; ?>">
                                <div class="queue-option-head">
                                    <span class="queue-letter"><?= htmlspecialchars($queue['letter']); ?></span>
                                    <div class="queue-text">
                                        <span class="queue-name"><?= htmlspecialchars($queue['name']); ?></span>
                                        <span class="queue-description"><?= htmlspecialchars($queue['description'] ?? 'Приём по данному направлению ведётся специалистами центра.'); ?></span>
                                        <span class="queue-load"><?= htmlspecialchars(describeQueueLoad((int)$queue['waiting'])); ?></span>
                                    </div>
                                    <span class="queue-badge">
                                        <span class="badge-value"><?= (int)$queue['waiting']; ?></span>
                                        <span class="badge-label">в ожидании</span>
                                    </span>
                                </div>
                                <div class="queue-option-foot">
                                    <span>Код направления&nbsp;<?= htmlspecialchars($queue['letter']); ?></span>
                                    <span class="foot-divider"></span>
                                    <span>Последнее обновление&nbsp;<?= date('H:i'); ?></span>
                                </div>
                            </button>
                        <?php endforeach; ?>
                        <input type="hidden" name="queue_id" id="queue_id" value="<?= htmlspecialchars($_POST['queue_id'] ?? ''); ?>">
                    </div>
                    <span class="helper-text">Количество ожидающих обновляется в реальном времени.</span>
                </div>

                <div class="actions" style="grid-column: 1 / -1; justify-content: flex-start;">
                    <button type="submit">Получить талон</button>
                    <a href="queue_status.php" class="link">Посмотреть очередь</a>
                    <a href="submit_application.php" class="link">Подать обращение онлайн</a>
                </div>
            </form>
        </div>
    </div>

    <script>
        const queueButtons = document.querySelectorAll('.queue-option');
        const queueInput = document.getElementById('queue_id');

        queueButtons.forEach(button => {
            button.addEventListener('click', () => {
                queueButtons.forEach(btn => btn.classList.remove('selected'));
                button.classList.add('selected');
                queueInput.value = button.dataset.queue;
            });
        });

        const phoneInput = document.getElementById('phone');
        phoneInput.addEventListener('input', (event) => {
            let digits = event.target.value.replace(/\D/g, '');
            if (digits.startsWith('8')) {
                digits = '7' + digits.slice(1);
            }

            let formatted = '+7';
            if (digits.length > 1) formatted += ' (' + digits.substring(1, 4);
            if (digits.length >= 4) formatted += ') ' + digits.substring(4, 7);
            if (digits.length >= 7) formatted += '-' + digits.substring(7, 9);
            if (digits.length >= 9) formatted += '-' + digits.substring(9, 11);

            event.target.value = formatted;
        });
    </script>
</body>
</html>
