<?php
if (!function_exists('ensureSessionActive')) {
    function ensureSessionActive(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('Для работы CSRF-защиты требуется активная сессия.');
        }
    }
}

if (!function_exists('getCsrfToken')) {
    function getCsrfToken(): string
    {
        ensureSessionActive();

        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('verifyCsrfToken')) {
    function verifyCsrfToken(?string $token): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return false;
        }

        if (!is_string($token) || $token === '') {
            return false;
        }

        $sessionToken = $_SESSION['csrf_token'] ?? '';
        if (!is_string($sessionToken) || $sessionToken === '') {
            return false;
        }

        return hash_equals($sessionToken, $token);
    }
}

if (!function_exists('refreshCsrfToken')) {
    function refreshCsrfToken(): string
    {
        ensureSessionActive();

        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        return $_SESSION['csrf_token'];
    }
}
