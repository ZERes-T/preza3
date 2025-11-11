<?php
session_start();
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/includes/application_helpers.php';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(404);
    exit('Файл не найден.');
}

try {
    $file = fetchApplicationMessageFile($db, $id);
} catch (Throwable $e) {
    $file = null;
}

if (!$file) {
    http_response_code(404);
    exit('Файл не найден.');
}

$applicationId = (int)$file['application_id'];
$hasAccess = false;

if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
    $staffRoles = ['admin', 'supervisor', 'case_manager', 'specialist'];
    if (in_array($_SESSION['role'], $staffRoles, true)) {
        $hasAccess = true;
    }
}

if (!$hasAccess) {
    $code = trim($_GET['code'] ?? '');
    $token = trim($_GET['token'] ?? '');
    if ($code !== '' && $token !== '') {
        $application = findApplicationByAccessPair($db, $code, $token);
        if ($application && (int)$application['id'] === $applicationId) {
            $hasAccess = true;
        }
    }
}

if (!$hasAccess) {
    http_response_code(403);
    exit('Доступ запрещён.');
}

$path = getApplicationAttachmentPath($file);
if ($path === '' || !is_file($path)) {
    http_response_code(404);
    exit('Файл не найден.');
}

$filename = $file['original_name'] ?: ('attachment-' . $file['id']);
$mime = $file['mime_type'] ?: 'application/octet-stream';

header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"; filename*=UTF-8\'' . rawurlencode($filename));
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');

readfile($path);
exit;
