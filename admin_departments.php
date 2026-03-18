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

function normalize_dept_name(string $s): string {
  $s = trim($s);
  $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
  return $s;
}

/* ===================== Pagination ===================== */
$perPage = 6;
$page = (int)($_GET['page'] ?? $_POST['page'] ?? 1);
if ($page < 1) $page = 1;

/* ===================== ACTIONS (POST) ===================== */
$action = (string)($_POST['action'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

  $returnPage = (int)($_POST['page'] ?? 1);
  if ($returnPage < 1) $returnPage = 1;

  // ADD
  if ($action === 'add') {
    $name = normalize_dept_name((string)($_POST['name'] ?? ''));
    if ($name === '') {
      flash_set('danger', 'กรุณากรอกชื่อทีมพัฒนา');
      redirect('admin_departments.php?page='.$returnPage);
    }

    try {
      $st = $pdo->prepare("INSERT INTO departments (name, is_active) VALUES (?, 1)");
      $st->execute([$name]);
      flash_set('success', 'เพิ่มทีมพัฒนาเรียบร้อย');
    } catch (Throwable $e) {
      flash_set('danger', 'เพิ่มไม่สำเร็จ: ชื่อทีมพัฒนาอาจซ้ำ');
    }
    redirect('admin_departments.php?page='.$returnPage);
  }

  // UPDATE
  if ($action === 'update') {
    $id = (int)($_POST['id'] ?? 0);
    $name = normalize_dept_name((string)($_POST['name'] ?? ''));

    if ($id <= 0) {
      flash_set('danger', 'ไม่พบรหัสทีมพัฒนา');
      redirect('admin_departments.php?page='.$returnPage);
    }
    if ($name === '') {
      flash_set('danger', 'กรุณากรอกชื่อทีมพัฒนา');
      redirect('admin_departments.php?page='.$returnPage);
    }

    try {
      $st = $pdo->prepare("UPDATE departments SET name=?, updated_at=NOW() WHERE id=? LIMIT 1");
      $st->execute([$name, $id]);
      flash_set('success', 'แก้ไขชื่อทีมพัฒนาเรียบร้อย');
    } catch (Throwable $e) {
      flash_set('danger', 'แก้ไขไม่สำเร็จ: ชื่อทีมพัฒนาอาจซ้ำ');
    }
    redirect('admin_departments.php?page='.$returnPage);
  }

  // TOGGLE
  if ($action === 'toggle') {
    $id = (int)($_POST['id'] ?? 0);

    if ($id <= 0) {
      flash_set('danger', 'ไม่พบรหัสทีมพัฒนา');
      redirect('admin_departments.php?page='.$returnPage);
    }

    $st = $pdo->prepare("SELECT is_active FROM departments WHERE id=? LIMIT 1");
    $st->execute([$id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
      flash_set('danger', 'ไม่พบทีมพัฒนา');
      redirect('admin_departments.php?page='.$returnPage);
    }

    $new = ((int)$row['is_active'] === 1) ? 0 : 1;
    $pdo->prepare("UPDATE departments SET is_active=?, updated_at=NOW() WHERE id=? LIMIT 1")
        ->execute([$new, $id]);

    flash_set('success', $new === 1 ? 'เปิดใช้งานทีมพัฒนาแล้ว' : 'ปิดใช้งานทีมพัฒนาแล้ว');
    redirect('admin_departments.php?page='.$returnPage);
  }

  flash_set('danger', 'คำสั่งไม่ถูกต้อง');
  redirect('admin_departments.php?page='.$returnPage);
}

/* ===================== LOAD DATA ===================== */
$total = (int)$pdo->query("SELECT COUNT(*) FROM departments")->fetchColumn();
$totalPages = max(1, (int)ceil($total / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;

$stDeps = $pdo->prepare("
  SELECT id, name, is_active, created_at, updated_at
  FROM departments
  ORDER BY name ASC
  LIMIT :limit OFFSET :offset
");
$stDeps->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stDeps->bindValue(':offset', $offset, PDO::PARAM_INT);
$stDeps->execute();
$deps = $stDeps->fetchAll(PDO::FETCH_ASSOC);

$activeCount = (int)$pdo->query("SELECT COUNT(*) FROM departments WHERE is_active=1")->fetchColumn();

/* ===================== Pagination Helper ===================== */
function page_url(int $p): string {
  return 'admin_departments.php?page=' . $p;
}
function render_pagination(int $page, int $totalPages): string {
  if ($totalPages <= 1) return '';

  $html = '<div style="display:flex; gap:8px; align-items:center; justify-content:flex-end; flex-wrap:wrap; margin-top:14px;">';

  if ($page > 1) {
    $html .= '<a class="btn secondary" style="width:auto;" href="'.h(page_url($page-1)).'">← ก่อนหน้า</a>';
  } else {
    $html .= '<span class="btn secondary" style="width:auto; opacity:.5; pointer-events:none;">← ก่อนหน้า</span>';
  }

  $window = 2;
  $pages = [];
  $pages[] = 1;
  for ($i = max(2, $page - $window); $i <= min($totalPages - 1, $page + $window); $i++) $pages[] = $i;
  if ($totalPages > 1) $pages[] = $totalPages;

  $pages = array_values(array_unique($pages));
  sort($pages);

  $prev = 0;
  foreach ($pages as $p) {
    if ($prev && $p > $prev + 1) $html .= '<span class="kpi-sub" style="padding:0 6px;">…</span>';

    if ($p === $page) {
      $html .= '<span class="badge pass" style="padding:8px 10px;">'.(int)$p.'</span>';
    } else {
      $html .= '<a class="badge" style="text-decoration:none; padding:8px 10px;" href="'.h(page_url($p)).'">'.(int)$p.'</a>';
    }
    $prev = $p;
  }

  if ($page < $totalPages) {
    $html .= '<a class="btn secondary" style="width:auto;" href="'.h(page_url($page+1)).'">ถัดไป →</a>';
  } else {
    $html .= '<span class="btn secondary" style="width:auto; opacity:.5; pointer-events:none;">ถัดไป →</span>';
  }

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
  <title>Admin • จัดการทีมพัฒนา</title>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;600;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">

  <!-- ✅ Popup CSS (ย้ายไป style.css ได้) -->
  <style>
  /* ===== Modal (Popup) ===== */
  .modal{
    position: fixed;
    inset: 0;
    z-index: 9999;
    display: none;
  }
  .modal.open{ display:block; }

  .modal-backdrop{
    position:absolute;
    inset:0;
    background: rgba(15, 23, 42, .35);
    backdrop-filter: blur(2px);
  }

  .modal-card{
    position:relative;
    max-width:560px;
    width:calc(100% - 32px);
    margin:10vh auto;
    background: var(--card);
    border:1px solid var(--line);
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    padding:16px 18px;
  }

  .modal-header{
    display:flex;
    align-items:flex-start;
    justify-content:space-between;
    gap:12px;
    padding-bottom:12px;
    border-bottom:1px solid var(--line);
  }

  .modal-card form{
    max-height:60vh;
    overflow:auto;
  }

  @media (max-width:520px){
    .modal-card{ margin:6vh auto; }
  }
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
        <h1 class="card-title">จัดการหน่วยงาน (Departments)</h1>
        <div class="kpi-sub">ไม่ลบหน่วยงานเพื่อป้องกันปัญหา FK (ผู้ใช้/ตัวชี้วัดผูกอยู่)</div>
      </div>

      <div style="display:flex; gap:10px; align-items:center;">
        <span class="badge">Active <?= (int)$activeCount ?> / <?= (int)$total ?></span>
        <button class="btn" type="button" style="width:auto;" onclick="openAddModal()">+ เพิ่มหน่วยงาน</button>
      </div>
    </div>

    <div class="card-body">

      <table class="table">
        <thead>
          <tr>
            <th style="width:70px;">#</th>
            <th>หน่วยงาน</th>
            <th style="width:170px;">สถานะ</th>
            <th style="width:180px;">การจัดการ</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($deps as $d): ?>
          <?php $isActive = ((int)$d['is_active'] === 1); ?>
          <tr>
            <td><?= (int)$d['id'] ?></td>
            <td>
              <div style="font-weight:600;"><?= h((string)$d['name']) ?></div>
              <div class="kpi-sub" style="margin-top:4px;">
                สร้าง: <?= h((string)$d['created_at']) ?> • แก้ไข: <?= h((string)$d['updated_at']) ?>
              </div>
            </td>

            <td>
              <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                <?= $isActive ? '<span class="badge pass">Active</span>' : '<span class="badge fail">Inactive</span>' ?>

                <!-- Toggle like KPI (คุณมี CSS tgl ใน style.css แล้ว) -->
                <form method="post" style="margin:0;">
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                  <input type="hidden" name="page" value="<?= (int)$page ?>">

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
                <!-- ✅ FIX: onclick ต้องครอบด้วย single quote กันชื่อที่มี " ทำให้พัง -->
                <button
                  class="btn secondary"
                  type="button"
                  style="width:auto;"
                  onclick='openEditModal(<?= (int)$d["id"] ?>, <?= json_encode((string)$d["name"], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                  แก้ไข
                </button>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>

        <?php if (!$deps): ?>
          <tr><td colspan="4" class="kpi-sub">ยังไม่มีทีมพัฒนาในระบบ</td></tr>
        <?php endif; ?>
        </tbody>
      </table>

      <?= render_pagination($page, $totalPages) ?>

    </div>
  </div>

</div>

<!-- ===================== MODAL: ADD ===================== -->
<div id="deptAddModal" class="modal" aria-hidden="true">
  <div class="modal-backdrop" onclick="closeAllModals()"></div>
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="deptAddTitle">
    <div class="modal-header">
      <div>
        <div id="deptAddTitle" class="card-title" style="margin:0;">เพิ่มทีมพัฒนา</div>
        <div class="kpi-sub">ใส่ชื่อทีมพัฒนา เช่น “ห้องฉุกเฉิน (ER)”</div>
      </div>
      <button class="btn secondary" type="button" style="width:auto;" onclick="closeAllModals()">ปิด</button>
    </div>

    <form method="post" style="margin-top:12px; display:grid; gap:12px;">
      <input type="hidden" name="action" value="add">
      <input type="hidden" name="page" value="<?= (int)$page ?>">
      <input class="input" name="name" placeholder="ชื่อทีมพัฒนา" required>
      <div style="display:flex; gap:10px; justify-content:flex-end; flex-wrap:wrap;">
        <button class="btn secondary" type="button" style="width:auto;" onclick="closeAllModals()">ยกเลิก</button>
        <button class="btn" type="submit" style="width:auto;">บันทึก</button>
      </div>
    </form>
  </div>
</div>

<!-- ===================== MODAL: EDIT ===================== -->
<div id="deptEditModal" class="modal" aria-hidden="true">
  <div class="modal-backdrop" onclick="closeAllModals()"></div>
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="deptEditTitle">
    <div class="modal-header">
      <div>
        <div id="deptEditTitle" class="card-title" style="margin:0;">แก้ไขทีมพัฒนา</div>
        <div class="kpi-sub">เปลี่ยนชื่อทีมพัฒนา (ไม่ลบ)</div>
      </div>
      <button class="btn secondary" type="button" style="width:auto;" onclick="closeAllModals()">ปิด</button>
    </div>

    <form method="post" style="margin-top:12px; display:grid; gap:12px;">
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="id" id="edit_id" value="0">
      <input type="hidden" name="page" value="<?= (int)$page ?>">
      <input class="input" name="name" id="edit_name" value="" required>

      <div style="display:flex; gap:10px; justify-content:flex-end; flex-wrap:wrap;">
        <button class="btn secondary" type="button" style="width:auto;" onclick="closeAllModals()">ยกเลิก</button>
        <button class="btn" type="submit" style="width:auto;">บันทึกการแก้ไข</button>
      </div>
    </form>
  </div>
</div>

<script>
function openAddModal() {
  const m = document.getElementById('deptAddModal');
  if (!m) return;
  m.classList.add('open');
  m.setAttribute('aria-hidden', 'false');
  setTimeout(() => m.querySelector('input[name="name"]')?.focus(), 50);
}

function openEditModal(id, name) {
  const idEl = document.getElementById('edit_id');
  const nameEl = document.getElementById('edit_name');
  if (idEl) idEl.value = String(id || 0);
  if (nameEl) nameEl.value = (name ?? '');
  const m = document.getElementById('deptEditModal');
  if (!m) return;
  m.classList.add('open');
  m.setAttribute('aria-hidden', 'false');
  setTimeout(() => nameEl?.focus(), 50);
}

function closeAllModals() {
  document.querySelectorAll('.modal').forEach(m => {
    m.classList.remove('open');
    m.setAttribute('aria-hidden', 'true');
  });
}

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') closeAllModals();
});
</script>

</body>
</html>
