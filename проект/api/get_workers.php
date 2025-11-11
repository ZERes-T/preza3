<?php
header('Content-Type: application/json');
require_once '../db_connect.php';

$query = $db->query("SELECT id, user_name AS name FROM users WHERE role = 'front_office'");
$workers = $query->fetchAll(PDO::FETCH_ASSOC);

echo json_encode($workers);
