<?php
session_start();
require_once '../db_connect.php';

if (empty($_SESSION['user_id']) || $_SESSION['role'] !== 'front_office') {
    header('Location: login.php');
    exit;
}

$worker_id = $_SESSION['user_id'];

// Получение очередей
$queues = $db->query("SELECT id, name FROM queues")->fetchAll(PDO::FETCH_ASSOC);

// Обработка отправки формы
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $queue_id = $_POST['queue_id'] ?? null;
    $office = $_POST['office'] ?? null;

    if ($queue_id && $office) {
        // Получаем название очереди
        $stmt = $db->prepare("SELECT name FROM queues WHERE id = ?");
        $stmt->execute([$queue_id]);
        $queue = $stmt->fetch();

        if ($queue) {
            $_SESSION['queue_id'] = $queue_id;
            $_SESSION['queue_name'] = $queue['name'];

            // Обновляем в users: office и queue_check
            $update = $db->prepare("UPDATE users SET office = ?, queue_check = 1 WHERE id = ?");
            $update->execute([$office, $worker_id]);

            header('Location: worker_page.php');
            exit;
        } else {
            $error = "Очередь не найдена";
        }
    } else {
        $error = "Выберите очередь и кабинет!";
    }
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Первичная настройка</title>
    <link rel="stylesheet" href="../css/select_queue.css?v=<?= time() ?>">
</head>
<body>
    <div class="select-queue-container">
        <h1>Выберите очередь и кабинет</h1>
        <?php if (!empty($error)): ?>
            <p class="error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>
        <form method="post">
            <select name="queue_id" required>
                <option value="" disabled selected>Выберите очередь</option>
                <?php foreach ($queues as $queue): ?>
                    <option value="<?= $queue['id'] ?>"><?= htmlspecialchars($queue['name']) ?></option>
                <?php endforeach; ?>
            </select>

            <select name="office" required>
                <option value="" disabled selected>Выберите кабинет</option>
                <option value="113">113</option>
                <option value="114">114</option>
                <option value="115">115</option>
                <!-- Можно расширить список -->
            </select>

            <button type="submit">Сохранить</button>
        </form>
    </div>
</body>
</html>
