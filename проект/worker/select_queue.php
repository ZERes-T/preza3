<?php
session_start();
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
require_once '../db_connect.php';

// Если пользователь не авторизован
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Обработка выбора очереди
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $queue_id = $_POST['queue_id'] ?? null;

    if ($queue_id) {
        $_SESSION['queue_id'] = $queue_id;

        // Получение имени очереди для отображения
        $stmt = $db->prepare("SELECT name FROM queues WHERE id = ?");
        $stmt->execute([$queue_id]);
        $queue = $stmt->fetch();

        if ($queue) {
            $_SESSION['queue_name'] = $queue['name'];
            header('Location: worker_page.php');
            exit;
        }
    } else {
        $error = "Выберите очередь!";
    }
}

// Получение доступных очередей
$queues = $db->query("SELECT id, name FROM queues")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Выбор очереди</title>
    <link rel="stylesheet" href="../css/select_queue.css?v=<?php echo time(); ?>">
</head>
<body>
    <div class="select-queue-container">
        <h1>Выберите очередь</h1>
        <?php if (!empty($error)): ?>
            <p class="error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>
        <form method="post">
            <select name="queue_id" required>
                <option value="" disabled selected>Выберите очередь</option>
                <?php foreach ($queues as $queue): ?>
                    <option class="select-queue" value="<?= htmlspecialchars($queue['id']) ?>"><?= htmlspecialchars($queue['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit">Подтвердить</button>
        </form>
    </div>
</body>
</html>
