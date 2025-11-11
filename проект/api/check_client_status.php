<?php
session_start();
require_once '../db_connect.php';
header('Content-Type: application/json');

$user_id = $_SESSION['user_id'] ?? null;

if (!$user_id) {
    echo json_encode(['success' => false, 'error' => 'not_found']);
    exit;
}

$query = $db->prepare("
    SELECT status, called_by_worker,
           (SELECT office FROM users WHERE id = called_by_worker) AS office,
           (SELECT desk FROM users WHERE id = called_by_worker) AS desk
    FROM queue_users WHERE id = ?
");
$query->execute([$user_id]);
$client = $query->fetch(PDO::FETCH_ASSOC);

if (!$client) {
    echo json_encode(['success' => false, 'error' => 'not_found']);
    exit;
}

$isCalled = ($client['status'] === 'called' && !empty($client['called_by_worker']));

echo json_encode([
    'success' => $isCalled,
    'called' => $isCalled,
    'office' => $client['office'] ?? '—',
    'desk'   => $client['desk'] ?? '—'
]);
