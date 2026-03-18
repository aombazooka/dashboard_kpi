<?php
declare(strict_types=1);

/**
 * db.php - PDO connection + common helpers
 * DB: ssr_kpi (MySQL/XAMPP)
 */

if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

function db(): PDO {
  static $pdo = null;
  if ($pdo instanceof PDO) return $pdo;

  $host = '127.0.0.1';
  $db   = 'ssr_kpi';
  $user = 'admin';
  $pass = 'admin'; // XAMPP ปกติว่าง
  $charset = 'utf8mb4';

  $dsn = "mysql:host={$host};dbname={$db};charset={$charset}";
  $opt = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
  ];
  $pdo = new PDO($dsn, $user, $pass, $opt);
  return $pdo;
}

function h(string $s): string {
  return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): never {
  header("Location: {$path}");
  exit;
}

function flash_set(string $type, string $msg): void {
  $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function flash_get(): ?array {
  $f = $_SESSION['flash'] ?? null;
  unset($_SESSION['flash']);
  return $f;
}
