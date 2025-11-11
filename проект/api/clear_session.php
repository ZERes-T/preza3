<?php
session_start();
$_SESSION = []; // или session_unset();
session_destroy();

// (опционально) Удаляем cookie сессии, если используется
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}
?>
<script>
    window.close(); // ❌ НЕ сработает, если вкладка была открыта вручную
</script>