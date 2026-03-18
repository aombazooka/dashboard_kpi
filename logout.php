<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$_SESSION = [];
if (ini_get("session.use_cookies")) {
  $params = session_get_cookie_params();
  setcookie(session_name(), '', time() - 42000,
    $params["path"], $params["domain"],
    (bool)$params["secure"], (bool)$params["httponly"]
  );
}
session_destroy();

session_start();
flash_set('success', 'ออกจากระบบแล้ว');
redirect('login.php');
