<?php
declare(strict_types=1);

/**
 * auth.php
 * Session + Authentication + Security
 *
 * ✔ Idle timeout 30 นาที
 * ✔ Max session 8 ชั่วโมง
 * ✔ กัน Undefined array key
 * ✔ กัน session เพี้ยน
 */

require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

/* =========================
   CONFIG
========================= */

const IDLE_TIMEOUT_SECONDS = 30 * 60;   // 30 นาที
const MAX_SESSION_SECONDS  = 8 * 60 * 60; // 8 ชั่วโมง

/* =========================
   BOOTSTRAP SESSION
========================= */

function auth_bootstrap(): void {

  if (session_status() === PHP_SESSION_NONE) {
    session_start();
  }

  // ยังไม่ login ไม่ต้องเช็ค timeout
  if (empty($_SESSION['user_id'])) {
    return;
  }

  $now = time();

  $created = (int)($_SESSION['session_created_at'] ?? 0);
  $last    = (int)($_SESSION['last_activity_at'] ?? 0);

  // ถ้าไม่มีค่า ให้ตั้งใหม่
  if ($created <= 0) {
    $_SESSION['session_created_at'] = $now;
    $created = $now;
  }

  if ($last <= 0) {
    $_SESSION['last_activity_at'] = $now;
    $last = $now;
  }

  /* =========================
     ABSOLUTE TIMEOUT 8 ชม.
  ========================= */
  if (($now - $created) > MAX_SESSION_SECONDS) {
    auth_logout_with_msg('หมดเวลาการใช้งานครบ 8 ชั่วโมง กรุณาเข้าสู่ระบบใหม่');
  }

  /* =========================
     IDLE TIMEOUT 30 นาที
  ========================= */
  if (($now - $last) > IDLE_TIMEOUT_SECONDS) {
    auth_logout_with_msg('ไม่มีการใช้งานเกิน 30 นาที ระบบออกจากระบบอัตโนมัติ');
  }

  /* =========================
     กัน session เพี้ยน
  ========================= */
  if (empty($_SESSION['role']) || empty($_SESSION['username'])) {
    auth_logout_with_msg('เซสชันไม่สมบูรณ์ กรุณาเข้าสู่ระบบใหม่');
  }

  // อัปเดต activity
  $_SESSION['last_activity_at'] = $now;
}

/* =========================
   LOGIN CHECK
========================= */

function is_logged_in(): bool {
  return !empty($_SESSION['user_id']);
}

/* =========================
   REQUIRE LOGIN
========================= */

function require_login(): void {
  auth_bootstrap();

  if (!is_logged_in()) {
    flash_set('warning', 'กรุณาเข้าสู่ระบบ');
    redirect('login.php');
  }
}

/* =========================
   REQUIRE ROLE
========================= */

function require_role(array $roles): void {
  require_login();

  $role = (string)($_SESSION['role'] ?? '');

  if (!in_array($role, $roles, true)) {
    flash_set('danger', 'ไม่มีสิทธิ์เข้าถึงหน้านี้');
    redirect('index.php');
  }
}

/* =========================
   CURRENT USER
========================= */

function current_user(): ?array {

  if (!is_logged_in()) {
    return null;
  }

  return [
    'id' => (int)($_SESSION['user_id'] ?? 0),
    'username' => (string)($_SESSION['username'] ?? ''),
    'role' => (string)($_SESSION['role'] ?? ''),
    'department_id' => (int)($_SESSION['department_id'] ?? 0),
  ];
}

/* =========================
   LOGOUT + MESSAGE
========================= */

function auth_logout_with_msg(string $msg): never {

  // ล้าง session
  $_SESSION = [];

  // ลบ cookie session
  if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
      session_name(),
      '',
      time() - 42000,
      $params["path"],
      $params["domain"],
      (bool)$params["secure"],
      (bool)$params["httponly"]
    );
  }

  session_destroy();

  // สร้าง session ใหม่เพื่อ flash
  session_start();
  flash_set('warning', $msg);

  redirect('login.php');
}
