<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

auth_bootstrap();

if (is_logged_in()) {
  $role = (string)($_SESSION['role'] ?? '');
  redirect($role === 'ADMIN' ? 'admin_kpis.php' : 'staff_dashboard.php');
}

$f = flash_get();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $username = trim((string)($_POST['username'] ?? ''));
  $password = (string)($_POST['password'] ?? '');

  if ($username === '' || $password === '') {
    $error = 'กรอก username และ password ให้ครบ';
  } else {
    $st = db()->prepare("SELECT id, username, password_hash, role, department_id, is_active
                         FROM users
                         WHERE username = ?
                         LIMIT 1");
    $st->execute([$username]);
    $user = $st->fetch();

    if (!$user || (int)$user['is_active'] !== 1 || !password_verify($password, (string)$user['password_hash'])) {
      $error = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
    } else {
      // Login success
      session_regenerate_id(true);
      $_SESSION['user_id'] = (int)$user['id'];
      $_SESSION['username'] = (string)$user['username'];
      $_SESSION['role'] = (string)$user['role'];
      $_SESSION['department_id'] = (int)$user['department_id'];
      $_SESSION['session_created_at'] = time();
      $_SESSION['last_activity_at'] = time();

      redirect(((string)$user['role'] === 'ADMIN') ? 'admin_kpis.php' : 'staff_dashboard.php');
    }
  }
}
?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login • SSR KPI</title>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;600;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <style>
  button, input, select, textarea{ font-family: "Prompt", sans-serif; }
  .btn{ font-family: "Prompt", sans-serif; font-weight:600; }
</style>
</head>
<body>
<?php require __DIR__ . '/navbar.php'; ?>

<div class="container">
  <div class="card" style="max-width:520px;margin:20px auto;">
    <div class="card-header">
      <h1 class="card-title">เข้าสู่ระบบ</h1>
      <span class="badge">ปลอดภัย • 30 นาที / 8 ชม.</span>
    </div>
    <div class="card-body">

      <?php if ($f): ?>
        <div class="alert <?= h($f['type']) ?>"><?= h($f['msg']) ?></div>
      <?php endif; ?>

      <?php if ($error): ?>
        <div class="alert danger"><?= h($error) ?></div>
      <?php endif; ?>

      <form method="post" autocomplete="off">
        <div style="display:grid; gap:10px;">
          <div>
            <div class="kpi-label">Username</div>
            <input class="input" name="username" value="<?= h($_POST['username'] ?? '') ?>" required>
          </div>
          <div>
            <div class="kpi-label">Password</div>
            <input class="input" type="password" name="password" required>
          </div>
          <button class="btn" type="submit">เข้าสู่ระบบ</button>
          <div class="kpi-sub">
            * Public dashboard เข้าได้ที่หน้าแรกโดยไม่ต้อง login
          </div>
        </div>
      </form>

    </div>
  </div>
</div>
</body>
</html>
