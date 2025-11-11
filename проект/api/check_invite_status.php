<?php
session_start();
require_once __DIR__ . '/../db_connect.php';

header('Content-Type: application/json');

// Запрос к БД на поиск вызванного клиента
$query = $db->prepare("
    SELECT w.office, w.desk 
    FROM workers w 
    JOIN queue_users q ON q.worker_id = w.id 
    WHERE q.status = 'invited' 
    LIMIT 1
");
$query->execute();
$result = $query->fetch(PDO::FETCH_ASSOC);

// Проверяем, есть ли данные
if ($result) {
    $_SESSION['office_number'] = $result['office'] ?? 'Не указан';
    $_SESSION['desk_number'] = $result['desk'] ?? 'Не указан';

    echo "DEBUG: office=" . $_SESSION['office_number'] . ", desk=" . $_SESSION['desk_number'] . "\n"; // ✅ Отладка
    echo json_encode([
        "success" => true,
        "invited" => true,
        "office" => $_SESSION['office_number'],
        "desk" => $_SESSION['desk_number']
    ]);
} else {
    echo json_encode(["success" => false, "error" => "Клиент не вызван"]);
}

?>
