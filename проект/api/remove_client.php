<?php
require_once '../db_connect.php';

header("Content-Type: application/json");

$data = json_decode(file_get_contents("php://input"), true);
$client_id = $data['client_id'] ?? null;

if (!$client_id) {
    echo json_encode(["success" => false, "error" => "ID клиента не передан"]);
    exit;
}

try {
    $deleteQuery = $db->prepare("DELETE FROM queue_users WHERE id = ?");
    $deleteQuery->execute([$client_id]);

    if ($deleteQuery->rowCount() > 0) {
        echo json_encode(["success" => true]);
    } else {
        echo json_encode(["success" => false, "error" => "Клиент не найден"]);
    }
} catch (Exception $e) {
    echo json_encode(["success" => false, "error" => $e->getMessage()]);
}
?>
