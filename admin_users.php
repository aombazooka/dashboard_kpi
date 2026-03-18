<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_role(['ADMIN']);

$pdo = db();
$f = flash_get();

if (!function_exists('h')) {
  function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
}

function normalize_username(string $s): string {
  $s = trim($s);
  $s = strtolower($s);
  $s = preg_replace('/[^a-z0-9_\.\-]/', '', $s) ?? $s;
  return $s;
}

function build_qs(array $params): string {
  $clean = [];
  foreach ($params as $k => $v) {
    if ($v === null) continue;
    if (is_string($v) && $v === '') continue;
    if (is_int($v) && $v === 0 && in_array($k, ['dept'], true)) continue;
    $clean[$k] = $v;
  }
  $qs = http_build_query($clean);
  return $qs ? ('?'.$qs) : '';
}

/* =========================
   LOOKUPS
========================= */
$departments = $pdo->query("
  SELECT id, name
  FROM departments
  WHERE is_active = 1
  ORDER BY name ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   FILTERS (GET)
========================= */
$q    = trim((string)($_GET['q'] ?? ''));
$dept = (int)($_GET['dept'] ?? 0);

/* =========================
   PAGINATION (GET)
========================= */
$perPage = 10;
$page = (int)($_GET['page'] ?? $_POST['page'] ?? 1);
if ($page < 1) $page = 1;

/* =========================
   ACTIONS (POST)
========================= */
$action = (string)($_POST['action'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $returnPage = (int)($_POST['page'] ?? 1);
  if ($returnPage < 1) $returnPage = 1;

  $returnQ    = trim((string)($_POST['q'] ?? ''));
  $returnDept = (int)($_POST['dept'] ?? 0);

  $returnUrl = 'admin_users.php' . build_qs([
    'q' => $returnQ,
    'dept' => $returnDept,
    'page' => $returnPage
  ]);

  /* ---------- ADD USER ---------- */
  if ($action === 'add') {
    $username = normalize_username((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $role     = (string)($_POST['role'] ?? 'STAFF');
    $deptId   = (int)($_POST['department_id'] ?? 0);

    if ($username === '') {
      flash_set('danger', 'กรุณากรอก username (อังกฤษ/ตัวเลขเท่านั้น)');
      redirect($returnUrl);
    }
    if ($password === '' || strlen($password) < 6) {
      flash_set('danger', 'รหัสผ่านต้องมีอย่างน้อย 6 ตัวอักษร');
      redirect($returnUrl);
    }
    if (!in_array($role, ['ADMIN', 'STAFF'], true)) {
      flash_set('danger', 'Role ไม่ถูกต้อง');
      redirect($returnUrl);
    }

    $departmentId = null;
    if ($role === 'STAFF') {
      if ($deptId <= 0) {
        flash_set('danger', 'ผู้ใช้ STAFF ต้องเลือกทีมพัฒนา');
        redirect($returnUrl);
      }
      $departmentId = $deptId;
    }

    $st = $pdo->prepare("SELECT id FROM users WHERE username=? LIMIT 1");
    $st->execute([$username]);
    if ($st->fetchColumn()) {
      flash_set('danger', 'username นี้ถูกใช้แล้ว');
      redirect($returnUrl);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    $ins = $pdo->prepare("
      INSERT INTO users (username, password_hash, role, department_id, is_active, created_at, updated_at)
      VALUES (?, ?, ?, ?, 1, NOW(), NOW())
    ");
    $ins->execute([$username, $hash, $role, $departmentId]);

    flash_set('success', 'เพิ่มผู้ใช้เรียบร้อย');
    redirect($returnUrl);
  }

  /* ---------- UPDATE USER (✅ เพิ่มแก้ username ได้) ---------- */
  if ($action === 'update') {
    $id = (int)($_POST['id'] ?? 0);

    // ✅ รับ username ใหม่
    $newUsernameRaw = (string)($_POST['username'] ?? '');
    $newUsername = normalize_username($newUsernameRaw);

    $role = (string)($_POST['role'] ?? 'STAFF');
    $deptId = (int)($_POST['department_id'] ?? 0);

    if ($id <= 0) {
      flash_set('danger', 'ไม่พบรหัสผู้ใช้');
      redirect($returnUrl);
    }

    if ($newUsername === '') {
      flash_set('danger', 'กรุณากรอก username (อังกฤษ/ตัวเลขเท่านั้น)');
      redirect($returnUrl);
    }

    if (!in_array($role, ['ADMIN', 'STAFF'], true)) {
      flash_set('danger', 'Role ไม่ถูกต้อง');
      redirect($returnUrl);
    }

    // โหลดข้อมูลเดิม (เพื่อเช็คความถูกต้อง/ใช้เปรียบเทียบ)
    $st = $pdo->prepare("SELECT id, username, role FROM users WHERE id=? LIMIT 1");
    $st->execute([$id]);
    $old = $st->fetch(PDO::FETCH_ASSOC);
    if (!$old) {
      flash_set('danger', 'ไม่พบผู้ใช้');
      redirect($returnUrl);
    }

    // ✅ เช็ค username ซ้ำ (ยกเว้นตัวเอง)
    $dup = $pdo->prepare("SELECT id FROM users WHERE username=? AND id<>? LIMIT 1");
    $dup->execute([$newUsername, $id]);
    if ($dup->fetchColumn()) {
      flash_set('danger', 'username นี้ถูกใช้แล้ว');
      redirect($returnUrl);
    }

    $departmentId = null;
    if ($role === 'STAFF') {
      if ($deptId <= 0) {
        flash_set('danger', 'ผู้ใช้ STAFF ต้องเลือกทีมพัฒนา');
        redirect($returnUrl);
      }
      $departmentId = $deptId;
    }

    // ✅ กันกรณีแก้ role ของบัญชีที่กำลังใช้งานอยู่ให้ไม่หลุดจาก ADMIN
    $currentAdminId = (int)($_SESSION['user_id'] ?? 0);
    if ($id === $currentAdminId && $role !== 'ADMIN') {
      flash_set('danger', 'ไม่อนุญาตให้เปลี่ยน role ของบัญชีที่กำลังใช้งานอยู่');
      redirect($returnUrl);
    }

    // ✅ อัปเดต username + role + department_id
    $up = $pdo->prepare("
      UPDATE users
      SET username=?, role=?, department_id=?, updated_at=NOW()
      WHERE id=? LIMIT 1
    ");
    $up->execute([$newUsername, $role, $departmentId, $id]);

    flash_set('success', 'บันทึกการแก้ไขผู้ใช้เรียบร้อย');
    redirect($returnUrl);
  }

  /* ---------- RESET PASSWORD ---------- */
  if ($action === 'reset_password') {
    $id = (int)($_POST['id'] ?? 0);
    $newPass = (string)($_POST['new_password'] ?? '');

    if ($id <= 0) {
      flash_set('danger', 'ไม่พบรหัสผู้ใช้');
      redirect($returnUrl);
    }
    if ($newPass === '' || strlen($newPass) < 6) {
      flash_set('danger', 'รหัสผ่านใหม่ต้องมีอย่างน้อย 6 ตัวอักษร');
      redirect($returnUrl);
    }

    $hash = password_hash($newPass, PASSWORD_DEFAULT);
    $up = $pdo->prepare("UPDATE users SET password_hash=?, updated_at=NOW() WHERE id=? LIMIT 1");
    $up->execute([$hash, $id]);

    flash_set('success', 'รีเซ็ตรหัสผ่านเรียบร้อย');
    redirect($returnUrl);
  }

  /* ---------- TOGGLE ACTIVE ---------- */
  if ($action === 'toggle') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
      flash_set('danger', 'ไม่พบรหัสผู้ใช้');
      redirect($returnUrl);
    }

    $currentAdminId = (int)($_SESSION['user_id'] ?? 0);
    if ($id === $currentAdminId) {
      flash_set('danger', 'ไม่สามารถปิดการใช้งานบัญชีที่กำลังใช้งานอยู่');
      redirect($returnUrl);
    }

    $st = $pdo->prepare("SELECT is_active FROM users WHERE id=? LIMIT 1");
    $st->execute([$id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
      flash_set('danger', 'ไม่พบผู้ใช้');
      redirect($returnUrl);
    }

    $new = ((int)$row['is_active'] === 1) ? 0 : 1;
    $up = $pdo->prepare("UPDATE users SET is_active=?, updated_at=NOW() WHERE id=? LIMIT 1");
    $up->execute([$new, $id]);

    flash_set('success', $new === 1 ? 'เปิดใช้งานผู้ใช้แล้ว' : 'ปิดใช้งานผู้ใช้แล้ว');
    redirect($returnUrl);
  }

  flash_set('danger', 'คำสั่งไม่ถูกต้อง');
  redirect($returnUrl);
}

/* =========================
   LOAD USERS (FILTER + PAGED)
========================= */
$where = [];
$params = [];

if ($q !== '') {
  $where[] = "u.username LIKE ?";
  $params[] = "%{$q}%";
}
if ($dept > 0) {
  $where[] = "u.department_id = ?";
  $params[] = $dept;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$stTotal = $pdo->prepare("
  SELECT COUNT(*)
  FROM users u
  $whereSql
");
$stTotal->execute($params);
$total = (int)$stTotal->fetchColumn();

$totalPages = max(1, (int)ceil($total / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;

$stUsers = $pdo->prepare("
  SELECT
    u.id, u.username, u.role, u.department_id, u.is_active, u.created_at, u.updated_at,
    d.name AS department_name
  FROM users u
  LEFT JOIN departments d ON d.id = u.department_id
  $whereSql
  ORDER BY u.role ASC, u.username ASC
  LIMIT $perPage OFFSET $offset
");
$stUsers->execute($params);
$users = $stUsers->fetchAll(PDO::FETCH_ASSOC);

$activeCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE is_active=1")->fetchColumn();

/* =========================
   PAGINATION RENDER
========================= */
function page_url(int $p, string $q, int $dept): string {
  return 'admin_users.php' . build_qs([
    'q' => $q,
    'dept' => $dept,
    'page' => $p
  ]);
}
function render_pagination(int $page, int $totalPages, string $q, int $dept): string {
  if ($totalPages <= 1) return '';

  $html = '<div class="pagination" style="display:flex; gap:8px; align-items:center; justify-content:flex-end; flex-wrap:wrap; margin-top:14px;">';

  if ($page > 1) $html .= '<a class="btn secondary" style="width:auto;" href="'.h(page_url($page-1, $q, $dept)).'">← ก่อนหน้า</a>';
  else $html .= '<span class="btn secondary" style="width:auto; opacity:.5; pointer-events:none;">← ก่อนหน้า</span>';

  $window = 2;
  $pages = [1];
  for ($i=max(2, $page-$window); $i<=min($totalPages-1, $page+$window); $i++) $pages[] = $i;
  if ($totalPages > 1) $pages[] = $totalPages;

  $pages = array_values(array_unique($pages));
  sort($pages);

  $prev = 0;
  foreach ($pages as $p) {
    if ($prev && $p > $prev + 1) $html .= '<span class="kpi-sub" style="padding:0 6px;">…</span>';
    if ($p === $page) $html .= '<span class="badge pass" style="padding:8px 10px;">'.(int)$p.'</span>';
    else $html .= '<a class="badge" style="text-decoration:none; padding:8px 10px;" href="'.h(page_url($p, $q, $dept)).'">'.(int)$p.'</a>';
    $prev = $p;
  }

  if ($page < $totalPages) $html .= '<a class="btn secondary" style="width:auto;" href="'.h(page_url($page+1, $q, $dept)).'">ถัดไป →</a>';
  else $html .= '<span class="btn secondary" style="width:auto; opacity:.5; pointer-events:none;">ถัดไป →</span>';

  $html .= '<span class="kpi-sub" style="margin-left:8px;">หน้า '.(int)$page.' / '.(int)$totalPages.'</span>';
  $html .= '</div>';

  return $html;
}
?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Admin • จัดการผู้ใช้</title>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;600;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">

  <!-- ✅ CSS POPUP -->
  <style>
    .modal{ position:fixed; inset:0; z-index:9999; display:none; }
    .modal.open{ display:block; }
    .modal-backdrop{
      position:absolute; inset:0;
      background: rgba(15, 23, 42, .35);
      backdrop-filter: blur(2px);
    }
    .modal-card{
      position:relative;
      max-width:560px;
      width: calc(100% - 32px);
      margin: 10vh auto;
      background: var(--card);
      border:1px solid var(--line);
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      padding: 16px 18px;
    }
    .modal-header{
      display:flex; align-items:flex-start; justify-content:space-between;
      gap:12px; padding-bottom:12px;
      border-bottom:1px solid var(--line);
    }
    .modal-card form{ max-height:60vh; overflow:auto; }
    @media (max-width:520px){ .modal-card{ margin:6vh auto; } }
  </style>
</head>
<body>
<?php require __DIR__ . '/navbar.php'; ?>

<div class="container">

  <?php if ($f): ?>
    <div class="alert <?= h($f['type']) ?>"><?= h($f['msg']) ?></div>
  <?php endif; ?>

  <div class="card">
    <div class="card-header" style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;">
      <div>
        <h1 class="card-title">จัดการผู้ใช้ (Users)</h1>
        <div class="kpi-sub">STAFF ต้องเลือกทีมพัฒนา • ADMIN ไม่มีทีมพัฒนา</div>
      </div>

      <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
        <span class="badge">Active <?= (int)$activeCount ?> / <?= (int)$total ?></span>
        <button class="btn" type="button" style="width:auto;" id="btnOpenAdd">+ เพิ่มผู้ใช้</button>
      </div>
    </div>

    <div class="card-body">

      <!-- Search -->
      <form method="get" style="display:flex; gap:10px; align-items:end; flex-wrap:wrap; margin-bottom:12px;">
        <div style="min-width:260px; flex:1;">
          <div class="kpi-label">ค้นหาตาม Username</div>
          <input class="input" name="q" value="<?= h($q) ?>" placeholder="เช่น staff01">
        </div>
        <div style="min-width:260px; flex:1;">
          <div class="kpi-label">กรองตามทีมพัฒนา (เฉพาะ STAFF)</div>
          <select class="select" name="dept">
            <option value="0">-- ทุกทีมพัฒนา --</option>
            <?php foreach ($departments as $d): ?>
              <option value="<?= (int)$d['id'] ?>" <?= $dept===(int)$d['id'] ? 'selected' : '' ?>>
                <?= h((string)$d['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <button class="btn" type="submit" style="width:auto;">ค้นหา</button>
        <a class="btn secondary" href="admin_users.php" style="width:auto; text-align:center;">ล้าง</a>
      </form>

      <table class="table">
        <thead>
          <tr>
            <th style="width:70px;">#</th>
            <th>Username</th>
            <th style="width:120px;">Role</th>
            <th>ทีมพัฒนา</th>
            <th style="width:170px;">สถานะ</th>
            <th style="width:220px;">การจัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $urow): ?>
            <?php $isActive = ((int)$urow['is_active'] === 1); ?>
            <tr>
              <td><?= (int)$urow['id'] ?></td>
              <td>
                <div style="font-weight:600;"><?= h((string)$urow['username']) ?></div>
                <div class="kpi-sub" style="margin-top:4px;">
                  สร้าง: <?= h((string)$urow['created_at']) ?> • แก้ไข: <?= h((string)$urow['updated_at']) ?>
                </div>
              </td>
              <td><span class="badge"><?= h((string)$urow['role']) ?></span></td>
              <td>
                <?php if ((string)$urow['role'] === 'ADMIN'): ?>
                  <span class="kpi-sub">— (ไม่มีทีมพัฒนา)</span>
                <?php else: ?>
                  <?= h((string)($urow['department_name'] ?? 'ไม่พบทีมพัฒนา')) ?>
                <?php endif; ?>
              </td>

              <td>
                <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                  <?= $isActive ? '<span class="badge pass">Active</span>' : '<span class="badge fail">Inactive</span>' ?>

                  <form method="post" style="margin:0;">
                    <input type="hidden" name="action" value="toggle">
                    <input type="hidden" name="id" value="<?= (int)$urow['id'] ?>">
                    <input type="hidden" name="page" value="<?= (int)$page ?>">
                    <input type="hidden" name="q" value="<?= h($q) ?>">
                    <input type="hidden" name="dept" value="<?= (int)$dept ?>">

                    <label class="tgl-wrap" title="<?= $isActive ? 'คลิกเพื่อปิดใช้งาน' : 'คลิกเพื่อเปิดใช้งาน' ?>">
                      <span class="tgl">
                        <input type="checkbox" <?= $isActive ? 'checked' : '' ?> onchange="this.form.submit()">
                        <span class="track"><span class="thumb"></span></span>
                      </span>
                      <span class="tgl-text"><?= $isActive ? 'ON' : 'OFF' ?></span>
                    </label>
                  </form>
                </div>
              </td>

              <td>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                  <button
                    class="btn secondary btnEditUser"
                    type="button"
                    style="width:auto;"
                    data-id="<?= (int)$urow['id'] ?>"
                    data-username="<?= h((string)$urow['username']) ?>"
                    data-role="<?= h((string)$urow['role']) ?>"
                    data-dept="<?= (int)($urow['department_id'] ?? 0) ?>"
                  >แก้ไข</button>

                  <button
                    class="btn secondary btnResetUser"
                    type="button"
                    style="width:auto;"
                    data-id="<?= (int)$urow['id'] ?>"
                    data-username="<?= h((string)$urow['username']) ?>"
                  >รีเซ็ต</button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>

          <?php if (!$users): ?>
            <tr><td colspan="6" class="kpi-sub">ไม่พบผู้ใช้ตามเงื่อนไข</td></tr>
          <?php endif; ?>
        </tbody>
      </table>

      <?= render_pagination($page, $totalPages, $q, $dept) ?>

    </div>
  </div>

</div>

<!-- ===================== MODAL: ADD ===================== -->
<div id="userAddModal" class="modal" aria-hidden="true">
  <div class="modal-backdrop" onclick="closeAllModals()"></div>
  <div class="modal-card" role="dialog" aria-modal="true">
    <div class="modal-header">
      <div>
        <div class="card-title" style="margin:0;">เพิ่มผู้ใช้</div>
        <div class="kpi-sub">STAFF ต้องเลือกทีมพัฒนา • ADMIN ไม่ต้องมีทีมพัฒนา</div>
      </div>
      <button class="btn secondary" type="button" style="width:auto;" onclick="closeAllModals()">ปิด</button>
    </div>

    <form method="post" style="margin-top:12px; display:grid; gap:12px;">
      <input type="hidden" name="action" value="add">
      <input type="hidden" name="page" value="<?= (int)$page ?>">
      <input type="hidden" name="q" value="<?= h($q) ?>">
      <input type="hidden" name="dept" value="<?= (int)$dept ?>">

      <div class="form-row">
        <div>
          <div class="kpi-label">Username</div>
          <input class="input" name="username" placeholder="เช่น staff01" required>
          <div class="kpi-sub">* ระบบจะกรองให้เหลือ a-z 0-9 _ . -</div>
        </div>
        <div>
          <div class="kpi-label">Password</div>
          <input class="input" type="password" name="password" placeholder="อย่างน้อย 6 ตัว" required>
        </div>
      </div>

      <div class="form-row">
        <div>
          <div class="kpi-label">Role</div>
          <select class="select" name="role" id="roleAdd">
            <option value="STAFF" selected>STAFF</option>
            <option value="ADMIN">ADMIN</option>
          </select>
        </div>
        <div id="deptWrapAdd">
          <div class="kpi-label">ทีมพัฒนา (สำหรับ STAFF)</div>
          <select class="select" name="department_id" id="deptAdd">
            <option value="0">-- เลือกทีมพัฒนา --</option>
            <?php foreach ($departments as $d): ?>
              <option value="<?= (int)$d['id'] ?>"><?= h((string)$d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div style="display:flex; gap:10px; justify-content:flex-end; flex-wrap:wrap;">
        <button class="btn secondary" type="button" style="width:auto;" onclick="closeAllModals()">ยกเลิก</button>
        <button class="btn" type="submit" style="width:auto;">บันทึก</button>
      </div>
    </form>
  </div>
</div>

<!-- ===================== MODAL: EDIT ===================== -->
<div id="userEditModal" class="modal" aria-hidden="true">
  <div class="modal-backdrop" onclick="closeAllModals()"></div>
  <div class="modal-card" role="dialog" aria-modal="true">
    <div class="modal-header">
      <div>
        <div class="card-title" style="margin:0;">แก้ไขผู้ใช้</div>
        <div class="kpi-sub" id="editSub">—</div>
      </div>
      <button class="btn secondary" type="button" style="width:auto;" onclick="closeAllModals()">ปิด</button>
    </div>

    <form method="post" style="margin-top:12px; display:grid; gap:12px;">
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="id" id="edit_id" value="0">
      <input type="hidden" name="page" value="<?= (int)$page ?>">
      <input type="hidden" name="q" value="<?= h($q) ?>">
      <input type="hidden" name="dept" value="<?= (int)$dept ?>">

      <!-- ✅ เพิ่ม Username ให้แก้ได้ -->
      <div>
        <div class="kpi-label">Username</div>
        <input class="input" name="username" id="edit_username" placeholder="เช่น staff01" required>
        <div class="kpi-sub">* ระบบจะกรองให้เหลือ a-z 0-9 _ . -</div>
      </div>

      <div class="form-row">
        <div>
          <div class="kpi-label">Role</div>
          <select class="select" name="role" id="roleEdit">
            <option value="STAFF">STAFF</option>
            <option value="ADMIN">ADMIN</option>
          </select>
        </div>

        <div id="deptWrapEdit">
          <div class="kpi-label">ทีมพัฒนา (สำหรับ STAFF)</div>
          <select class="select" name="department_id" id="deptEdit">
            <option value="0">-- เลือกทีมพัฒนา --</option>
            <?php foreach ($departments as $d): ?>
              <option value="<?= (int)$d['id'] ?>"><?= h((string)$d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div style="display:flex; gap:10px; justify-content:flex-end; flex-wrap:wrap;">
        <button class="btn secondary" type="button" style="width:auto;" onclick="closeAllModals()">ยกเลิก</button>
        <button class="btn" type="submit" style="width:auto;">บันทึกการแก้ไข</button>
      </div>
    </form>
  </div>
</div>

<!-- ===================== MODAL: RESET PASSWORD ===================== -->
<div id="userResetModal" class="modal" aria-hidden="true">
  <div class="modal-backdrop" onclick="closeAllModals()"></div>
  <div class="modal-card" role="dialog" aria-modal="true">
    <div class="modal-header">
      <div>
        <div class="card-title" style="margin:0;">รีเซ็ตรหัสผ่าน</div>
        <div class="kpi-sub" id="resetSub">—</div>
      </div>
      <button class="btn secondary" type="button" style="width:auto;" onclick="closeAllModals()">ปิด</button>
    </div>

    <form method="post" style="margin-top:12px; display:grid; gap:12px;">
      <input type="hidden" name="action" value="reset_password">
      <input type="hidden" name="id" id="reset_id" value="0">
      <input type="hidden" name="page" value="<?= (int)$page ?>">
      <input type="hidden" name="q" value="<?= h($q) ?>">
      <input type="hidden" name="dept" value="<?= (int)$dept ?>">

      <div>
        <div class="kpi-label">รหัสผ่านใหม่</div>
        <input class="input" type="password" name="new_password" placeholder="อย่างน้อย 6 ตัว" required>
        <div class="kpi-sub">* รีเซ็ตแล้วจะใช้รหัสผ่านใหม่ทันที</div>
      </div>

      <div style="display:flex; gap:10px; justify-content:flex-end; flex-wrap:wrap;">
        <button class="btn secondary" type="button" style="width:auto;" onclick="closeAllModals()">ยกเลิก</button>
        <button class="btn" type="submit" style="width:auto;">รีเซ็ต</button>
      </div>
    </form>
  </div>
</div>

<script>
function openModal(id){
  const m = document.getElementById(id);
  if(!m) return;
  m.classList.add('open');
  m.setAttribute('aria-hidden','false');
}
function closeAllModals(){
  document.querySelectorAll('.modal').forEach(m => {
    m.classList.remove('open');
    m.setAttribute('aria-hidden','true');
  });
}
function toggleDeptAdd(){
  const role = document.getElementById('roleAdd')?.value;
  const wrap = document.getElementById('deptWrapAdd');
  const sel  = document.getElementById('deptAdd');
  if(!wrap || !sel) return;
  if(role === 'ADMIN'){
    wrap.style.display = 'none';
    sel.value = '0';
  }else{
    wrap.style.display = 'block';
  }
}
function toggleDeptEdit(){
  const role = document.getElementById('roleEdit')?.value;
  const wrap = document.getElementById('deptWrapEdit');
  const sel  = document.getElementById('deptEdit');
  if(!wrap || !sel) return;
  if(role === 'ADMIN'){
    wrap.style.display = 'none';
    sel.value = '0';
  }else{
    wrap.style.display = 'block';
  }
}

// open add
document.getElementById('btnOpenAdd')?.addEventListener('click', () => {
  openModal('userAddModal');
  toggleDeptAdd();
  setTimeout(() => document.querySelector('#userAddModal input[name="username"]')?.focus(), 50);
});

// bind role change
document.getElementById('roleAdd')?.addEventListener('change', toggleDeptAdd);
document.getElementById('roleEdit')?.addEventListener('change', toggleDeptEdit);

// edit/reset
document.addEventListener('click', (e) => {
  const t = e.target;
  if(!(t instanceof Element)) return;

  if(t.matches('.btnEditUser')){
    const id = t.getAttribute('data-id') || '0';
    const username = t.getAttribute('data-username') || '';
    const role = t.getAttribute('data-role') || 'STAFF';
    const dept = t.getAttribute('data-dept') || '0';

    document.getElementById('edit_id').value = id;
    document.getElementById('editSub').textContent = 'กำลังแก้ไข: ' + (username || '-');
    document.getElementById('edit_username').value = username;

    document.getElementById('roleEdit').value = role;
    document.getElementById('deptEdit').value = String(dept);

    openModal('userEditModal');
    toggleDeptEdit();
    setTimeout(() => document.getElementById('edit_username')?.focus(), 50);
  }

  if(t.matches('.btnResetUser')){
    const id = t.getAttribute('data-id') || '0';
    const username = t.getAttribute('data-username') || '-';

    document.getElementById('reset_id').value = id;
    document.getElementById('resetSub').textContent = 'ผู้ใช้: ' + username;

    openModal('userResetModal');
    setTimeout(() => document.querySelector('#userResetModal input[name="new_password"]')?.focus(), 50);
  }
});

// esc close
document.addEventListener('keydown', (e) => {
  if(e.key === 'Escape') closeAllModals();
});

// init
toggleDeptAdd();
toggleDeptEdit();
</script>

</body>
</html>