<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_role(['STAFF']);

$pdo = db();
$u = current_user();
$deptId = (int)($u['department_id'] ?? 0);
$userId = (int)($u['id'] ?? 0);

if ($deptId <= 0) {
  flash_set('danger', 'ไม่พบทีมพัฒนาของผู้ใช้');
  redirect('logout.php');
}
$f = flash_get();

if (!function_exists('h')) {
  function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
}

/* =========================
   FY helpers (ปีงบ = ต.ค.–ก.ย.)
========================= */
function fy_th(DateTime $dt): int {
  $y = (int)$dt->format('Y');
  $m = (int)$dt->format('n');
  $fyAD = ($m >= 10) ? ($y + 1) : $y;
  return $fyAD + 543;
}

function badge_html(string $text, string $kind=''): string {
  $cls = 'badge';
  if ($kind === 'pass') $cls .= ' pass';
  if ($kind === 'fail') $cls .= ' fail';
  if ($kind === 'warn') $cls .= ' warn';
  return '<span class="'.$cls.'">'.h($text).'</span>';
}

/* =========================================================
   Helper: ดึงชื่อ "ล่าสุด <= ปีที่เลือก" (fallback -> base)
========================================================= */
function latest_name_upto_fy(PDO $pdo, int $kpiId, int $fyThai): ?string {
  $st = $pdo->prepare("
    SELECT display_name
    FROM kpi_names
    WHERE kpi_id = ? AND fiscal_year_th <= ?
    ORDER BY fiscal_year_th DESC
    LIMIT 1
  ");
  $st->execute([$kpiId, $fyThai]);
  $name = (string)($st->fetchColumn() ?: '');
  return ($name !== '') ? $name : null;
}

/* =========================================================
   AJAX: GET KPI (โหลดข้อมูลลง Popup)
   - ถ้าปีนี้ยังไม่มีชื่อ -> ใช้ชื่อปีล่าสุด (<= fy) มาเติม
   - ส่ง flag needs_seed เพื่อให้ JS auto-seed บันทึกปีนี้ทันที
========================================================= */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'get') {
  header('Content-Type: application/json; charset=utf-8');

  $id = (int)($_GET['id'] ?? 0);
  $fy = (int)($_GET['fy'] ?? 0);
  if ($id <= 0 || $fy <= 0) {
    echo json_encode(['ok'=>false,'message'=>'พารามิเตอร์ไม่ถูกต้อง']);
    exit;
  }

  $st = $pdo->prepare("
    SELECT
      k.id,
      k.kpi_name AS base_name,
      k.unit,
      k.tracking_type,
      k.is_active,
      kn.display_name AS exact_name
    FROM kpis k
    LEFT JOIN kpi_names kn
      ON kn.kpi_id = k.id AND kn.fiscal_year_th = ?
    WHERE k.id = ? AND k.department_id = ?
    LIMIT 1
  ");
  $st->execute([$fy, $id, $deptId]);
  $row = $st->fetch(PDO::FETCH_ASSOC);

  if (!$row) {
    echo json_encode(['ok'=>false,'message'=>'ไม่พบ KPI หรือไม่มีสิทธิ์']);
    exit;
  }

  $baseName  = (string)($row['base_name'] ?? '');
  $exactName = (string)($row['exact_name'] ?? '');

  $latestName = latest_name_upto_fy($pdo, (int)$row['id'], $fy) ?? '';
  if ($latestName === '') $latestName = $baseName;

  $hasExact = ($exactName !== '');
  $showName = $hasExact ? $exactName : $latestName;

  echo json_encode([
    'ok'=>true,
    'data'=>[
      'id'=>(int)$row['id'],
      'fy'=>$fy,
      'name'=>$showName,
      'base_name'=>$baseName,
      'exact_name'=>$exactName,
      'latest_name'=>$latestName,
      'has_exact'=>$hasExact,
      'needs_seed'=>(!$hasExact), // ✅ ถ้าไม่มี record ปีนี้ -> ให้ seed ทันที
      'unit'=>(string)($row['unit'] ?? ''),
      'tracking_type'=>(string)($row['tracking_type'] ?? ''),
      'is_active'=>(int)($row['is_active'] ?? 0),
    ]
  ]);
  exit;
}

/* =========================================================
   AJAX: SEED (สร้างชื่อปีนี้ทันที ถ้ายังไม่มี)
   - ใช้ชื่อที่ส่งมา (มักเป็น "ชื่อปีล่าสุด")
   - ถ้ามีอยู่แล้ว ไม่ทำอะไร (idempotent)
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['ajax'] ?? '') === 'seed') {
  header('Content-Type: application/json; charset=utf-8');

  $id = (int)($_POST['id'] ?? 0);
  $fy = (int)($_POST['fy'] ?? 0);
  $name = trim((string)($_POST['name'] ?? ''));

  if ($id <= 0 || $fy <= 0) {
    echo json_encode(['ok'=>false,'message'=>'พารามิเตอร์ไม่ถูกต้อง']);
    exit;
  }
  if ($name === '' || mb_strlen($name) > 255) {
    echo json_encode(['ok'=>false,'message'=>'ชื่อ KPI ไม่ถูกต้อง']);
    exit;
  }

  // สิทธิ์
  $stOwn = $pdo->prepare("SELECT id, kpi_name FROM kpis WHERE id=? AND department_id=? LIMIT 1");
  $stOwn->execute([$id, $deptId]);
  $base = $stOwn->fetch(PDO::FETCH_ASSOC);
  if (!$base) {
    echo json_encode(['ok'=>false,'message'=>'ไม่พบ KPI หรือไม่มีสิทธิ์']);
    exit;
  }

  // ถ้ามี record ปีนี้แล้ว -> ไม่ต้อง seed
  $stHas = $pdo->prepare("SELECT COUNT(*) FROM kpi_names WHERE kpi_id=? AND fiscal_year_th=?");
  $stHas->execute([$id, $fy]);
  $exists = (int)$stHas->fetchColumn();

  if ($exists > 0) {
    echo json_encode(['ok'=>true,'message'=>'มีชื่อปีนี้แล้ว', 'data'=>['seeded'=>false]]);
    exit;
  }

  // ✅ insert (ปีนี้)
  $stIns = $pdo->prepare("
    INSERT INTO kpi_names (kpi_id, fiscal_year_th, display_name, updated_by, updated_at)
    VALUES (?, ?, ?, ?, NOW())
  ");
  $stIns->execute([$id, $fy, $name, ($userId > 0 ? $userId : null)]);

  echo json_encode(['ok'=>true,'message'=>'seeded', 'data'=>['seeded'=>true]]);
  exit;
}

/* =========================================================
   AJAX: UPDATE KPI NAME by FY (บันทึกชื่อของ "ปีนี้")
   ✅ ปรับ: ไม่ลบ override แม้ชื่อเท่าชื่อฐาน (เพื่อให้ “ปีนี้” มี record ชัดเจน)
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['ajax'] ?? '') === 'update') {
  header('Content-Type: application/json; charset=utf-8');

  $id = (int)($_POST['id'] ?? 0);
  $fy = (int)($_POST['fy'] ?? 0);
  $name = trim((string)($_POST['name'] ?? ''));

  if ($id <= 0 || $fy <= 0) {
    echo json_encode(['ok'=>false,'message'=>'พารามิเตอร์ไม่ถูกต้อง']);
    exit;
  }
  if ($name === '') {
    echo json_encode(['ok'=>false,'message'=>'กรุณากรอกชื่อ KPI']);
    exit;
  }
  if (mb_strlen($name) > 255) {
    echo json_encode(['ok'=>false,'message'=>'ชื่อ KPI ยาวเกิน 255 ตัวอักษร']);
    exit;
  }

  // ตรวจสิทธิ์ว่า KPI นี้เป็นของหน่วยงานตัวเอง
  $stOld = $pdo->prepare("SELECT id, kpi_name FROM kpis WHERE id=? AND department_id=? LIMIT 1");
  $stOld->execute([$id, $deptId]);
  $base = $stOld->fetch(PDO::FETCH_ASSOC);

  if (!$base) {
    echo json_encode(['ok'=>false,'message'=>'ไม่พบ KPI หรือไม่มีสิทธิ์']);
    exit;
  }

  // ✅ upsert (เก็บ record ปีนี้เสมอ)
  $stUp = $pdo->prepare("
    INSERT INTO kpi_names (kpi_id, fiscal_year_th, display_name, updated_by, updated_at)
    VALUES (?, ?, ?, ?, NOW())
    ON DUPLICATE KEY UPDATE
      display_name = VALUES(display_name),
      updated_by   = VALUES(updated_by),
      updated_at   = NOW()
  ");
  $stUp->execute([$id, $fy, $name, ($userId > 0 ? $userId : null)]);

  echo json_encode([
    'ok'=>true,
    'message'=>'บันทึกแล้ว',
    'data'=>[
      'id'=>$id,
      'fy'=>$fy,
      'name'=>$name,
      'has_exact'=>true
    ]
  ]);
  exit;
}

/* =========================================================
   AJAX: DELETE (ลบชื่อของปีที่เลือก เผื่ออยากย้อนกลับ)
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['ajax'] ?? '') === 'delete') {
  header('Content-Type: application/json; charset=utf-8');

  $id = (int)($_POST['id'] ?? 0);
  $fy = (int)($_POST['fy'] ?? 0);
  if ($id <= 0 || $fy <= 0) {
    echo json_encode(['ok'=>false,'message'=>'พารามิเตอร์ไม่ถูกต้อง']);
    exit;
  }

  $stOwn = $pdo->prepare("SELECT id, kpi_name FROM kpis WHERE id=? AND department_id=? LIMIT 1");
  $stOwn->execute([$id, $deptId]);
  $base = $stOwn->fetch(PDO::FETCH_ASSOC);
  if (!$base) {
    echo json_encode(['ok'=>false,'message'=>'ไม่พบ KPI หรือไม่มีสิทธิ์']);
    exit;
  }

  $stDel = $pdo->prepare("DELETE FROM kpi_names WHERE kpi_id=? AND fiscal_year_th=?");
  $stDel->execute([$id, $fy]);

  // ชื่อที่ควรแสดงต่อ (fallback เป็นชื่อปีล่าสุด <= fy หรือ base)
  $latest = latest_name_upto_fy($pdo, $id, $fy) ?? (string)$base['kpi_name'];

  echo json_encode([
    'ok'=>true,
    'message'=>'ลบชื่อปีนี้แล้ว',
    'data'=>[
      'id'=>$id,
      'fy'=>$fy,
      'name'=>$latest,
      'has_exact'=>false
    ]
  ]);
  exit;
}

/* =========================================================
   PAGE: list KPI + เลือกปีงบ
   ✅ ปรับ: show_name = ชื่อ "ล่าสุด <= ปีที่เลือก" (ไม่งั้นปีใหม่จะโชว์ชื่อฐานจนกว่าจะกดแก้)
   ✅ มี tag แยก 3 แบบ:
      - ชื่อปีงบนี้ (มี exact)
      - ชื่อปีล่าสุด (ไม่มี exact แต่มีอดีต)
      - ชื่อฐาน (ไม่มีใน kpi_names เลย)
========================================================= */

//$now = new DateTime('2026/10/20');
$now = new DateTime('now');
$currentFY = fy_th($now);

// ตัวเลือกปีงบ: ปีนี้ + ปีที่แล้ว + ปีหน้า
$fyYears = [$currentFY + 1, $currentFY, $currentFY - 1];
$fyYears = array_values(array_unique($fyYears));
rsort($fyYears);

$fy = (int)($_GET['fy'] ?? $currentFY);
if (!in_array($fy, $fyYears, true)) $fy = $currentFY;

$stKpis = $pdo->prepare("
  SELECT
    k.id,
    k.kpi_name AS base_name,
    k.unit, k.tracking_type, k.is_active,

    /* ชื่อที่แสดง: ล่าสุด <= ปีที่เลือก */
    COALESCE(
      (SELECT kn2.display_name
       FROM kpi_names kn2
       WHERE kn2.kpi_id = k.id AND kn2.fiscal_year_th <= ?
       ORDER BY kn2.fiscal_year_th DESC
       LIMIT 1),
      k.kpi_name
    ) AS show_name,

    /* มี record ของปีนี้หรือไม่ */
    EXISTS(
      SELECT 1 FROM kpi_names knx
      WHERE knx.kpi_id = k.id AND knx.fiscal_year_th = ?
      LIMIT 1
    ) AS has_exact,

    /* เคยมี record ใน kpi_names มาก่อนหรือไม่ */
    EXISTS(
      SELECT 1 FROM kpi_names kny
      WHERE kny.kpi_id = k.id
      LIMIT 1
    ) AS has_any
  FROM kpis k
  WHERE k.department_id=?
  ORDER BY k.is_active DESC, show_name ASC
");
$stKpis->execute([$fy, $fy, $deptId]);
$kpiList = $stKpis->fetchAll(PDO::FETCH_ASSOC);

?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Staff • แก้ไขชื่อ KPI ตามปีงบ</title>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;600;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <style>
    .badge{font-weight:600;}
    .table th{font-weight:600;}
    .table td{font-weight:400;}
    .kpi-name{font-weight:600;}
    .kpi-track{font-weight:400; color:#6b7280;}
    .btn{font-weight:600;}
    .btn.secondary{font-weight:600;}
    b,strong{font-weight:600;}

    .hint{font-size:13px;color:#6b7280;margin-top:6px;}
    .tag{
      display:inline-block;
      font-size:12px;
      padding:3px 8px;
      border-radius:999px;
      background:rgba(2,122,72,.10);
      color:#027a48;
      font-weight:600;
      margin-left:8px;
      white-space:nowrap;
    }
    .tag.blue{
      background:rgba(59,130,246,.10);
      color:#1d4ed8;
    }
    .tag.gray{
      background:rgba(0,0,0,.06);
      color:#374151;
    }

    /* Modal */
    .modal-backdrop{position:fixed; inset:0; background:rgba(0,0,0,.45); display:none; z-index:999;}
    .modal{position:fixed; inset:0; display:none; align-items:center; justify-content:center; padding:16px; z-index:1000;}
    .modal-card{width:min(720px,100%); background:#fff; border-radius:16px; border:1px solid rgba(0,0,0,.08); box-shadow:0 20px 60px rgba(0,0,0,.25); overflow:hidden;}
    .modal-head{display:flex; align-items:flex-start; justify-content:space-between; gap:12px; padding:14px 16px; border-bottom:1px solid rgba(0,0,0,.08);}
    .modal-title{font-weight:700; font-size:18px; margin:0;}
    .modal-sub{margin-top:2px; font-size:13px; color:#6b7280;}
    .modal-x{border:none; background:transparent; font-size:24px; line-height:1; cursor:pointer; padding:2px 8px; color:#374151;}
    .modal-body{padding:14px 16px;}
    .field{display:flex; flex-direction:column; gap:6px; margin-bottom:12px;}
    .field label{font-size:13px; color:#374151;}
    .input{width:100%; padding:10px 12px; border-radius:12px; border:1px solid rgba(0,0,0,.15); outline:none; font-family:inherit; font-size:15px;}
    .input:focus{border-color: rgba(2,122,72,.7); box-shadow:0 0 0 3px rgba(2,122,72,.12);}
    .modal-foot{padding:12px 16px; border-top:1px solid rgba(0,0,0,.08); display:flex; justify-content:space-between; gap:10px; flex-wrap:wrap;}
    .msg{font-size:13px; margin-top:6px;}
    .msg.err{color:#b42318; font-weight:600;}
    .msg.ok{color:#027a48; font-weight:600;}
    .meta-row{display:flex; gap:10px; flex-wrap:wrap; margin-top:6px;}
    .chip{display:inline-block; font-size:12px; padding:3px 8px; border-radius:999px; background:rgba(0,0,0,.04); color:#374151;}
    .btn.danger{background:#b42318;}
    .btn.danger:hover{filter:brightness(.95);}
    .btn.secondary{background:#fff; border:1px solid rgba(0,0,0,.15); color:#111;}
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
        <h1 class="card-title">แก้ไขชื่อ KPI ตามปีงบ</h1>
        <div class="kpi-sub">
          เลือกปีงบ แล้วแก้ “ชื่อที่แสดงผล” ของปีงบนั้น •
          <b>ถ้าปีนี้ยังไม่มีชื่อ ระบบจะดึงชื่อปีล่าสุดมาให้ และบันทึกปีนี้อัตโนมัติ</b>
        </div>
        <div class="hint">
          * ป้ายกำกับ: “ชื่อปีงบนี้” = มีการแก้ไขชื่อปีนี้แล้ว • “ชื่อปีล่าสุด” = ยังไม่มีการแก้ไขชื่อปีนี้ แต่จะใช้ชื่อของปีก่อน • “ชื่อฐาน” = ยังไม่เคยตั้งชื่อแยกปีงบ
        </div>
      </div>

      <form method="get" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
        <span class="kpi-sub">ปีงบ (พ.ศ.)</span>
        <select class="select" name="fy" style="width:auto;">
          <?php foreach ($fyYears as $x): ?>
            <option value="<?= (int)$x ?>" <?= ((int)$x===$fy)?'selected':'' ?>><?= (int)$x ?></option>
          <?php endforeach; ?>
        </select>
        <button class="btn secondary" style="width:auto;" type="submit">แสดง</button>
      </form>
    </div>

    <div class="card-body">
      <table class="table" style="min-width:900px;">
        <thead>
          <tr>
            <th style="width:48%;">ชื่อ KPI ที่แสดง (ปีงบ <?= (int)$fy ?>)</th>
            <th style="width:12%;">สถานะ</th>
            <th style="width:16%;">ประเภท</th>
            <th style="width:12%;">หน่วย</th>
            <th style="width:12%; text-align:center;">จัดการ</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$kpiList): ?>
          <tr><td colspan="5" class="kpi-sub">ยังไม่มี KPI ในทีมพัฒนานี้</td></tr>
        <?php endif; ?>

        <?php foreach ($kpiList as $k): ?>
          <?php
            $kid = (int)$k['id'];
            $show = (string)$k['show_name'];
            $base = (string)$k['base_name'];
            $hasExact = ((int)$k['has_exact'] === 1);
            $hasAny = ((int)$k['has_any'] === 1);
            $unit = (string)($k['unit'] ?? '');
            $track = (string)$k['tracking_type'];
            $active = ((int)$k['is_active'] === 1);
            $statusBadge = $active ? badge_html('ใช้งาน','pass') : badge_html('ปิดใช้งาน','warn');

            // tag
            $tagText = 'ชื่อฐาน';
            $tagClass = 'tag gray';
            if ($hasExact) { $tagText = 'ชื่อปีงบนี้'; $tagClass = 'tag'; }
            elseif ($hasAny) { $tagText = 'ชื่อปีล่าสุด'; $tagClass = 'tag blue'; }
          ?>
          <tr>
            <td class="kpi-name">
              <span id="kpi-name-<?= $kid ?>"><?= h($show) ?></span>
              <span class="<?= h($tagClass) ?>" id="kpi-tag-<?= $kid ?>"><?= h($tagText) ?></span>

              <div class="kpi-sub kpi-track">
                • ชื่อฐาน: <?= h($base) ?>
              </div>
            </td>
            <td><?= $statusBadge ?></td>
            <td class="kpi-sub"><?= h($track) ?></td>
            <td class="kpi-sub"><?= h($unit !== '' ? $unit : '—') ?></td>
            <td style="text-align:center;">
              <button
                type="button"
                class="btn secondary js-edit-kpi"
                style="width:auto;"
                data-id="<?= $kid ?>"
                data-fy="<?= (int)$fy ?>"
              >แก้ชื่อ</button>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>

      <div class="kpi-sub" style="margin-top:10px;">
        * แนะนำให้ Dashboard/รายงาน ใช้ “ชื่อปีงบนี้” ก่อน และ fallback เป็น “ชื่อปีล่าสุด ≤ ปีที่เลือก” แล้วค่อย fallback เป็นชื่อฐาน
      </div>
    </div>
  </div>

</div>

<!-- ===== Modal ===== -->
<div class="modal-backdrop" id="kpiBackdrop"></div>
<div class="modal" id="kpiModal" aria-hidden="true">
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="kpiModalTitle">
    <div class="modal-head">
      <div>
        <div class="modal-title" id="kpiModalTitle">แก้ไขชื่อ KPI</div>
        <div class="modal-sub" id="kpiModalSub">—</div>
        <div class="meta-row" id="kpiMetaRow" style="display:none;">
          <span class="chip" id="chipType"></span>
          <span class="chip" id="chipStatus"></span>
          <span class="chip" id="chipUnit"></span>
          <span class="chip" id="chipFY"></span>
        </div>
      </div>
      <button type="button" class="modal-x" id="kpiClose" aria-label="ปิด">×</button>
    </div>

    <form id="kpiForm">
      <div class="modal-body">
        <input type="hidden" id="kpiId" name="id" value="">
        <input type="hidden" id="kpiFy" name="fy" value="">

        <div class="field">
          <label for="kpiNameInput">ชื่อ KPI สำหรับปีงบนี้</label>
          <input class="input" type="text" id="kpiNameInput" name="name" maxlength="255" required>
          <div class="hint" id="baseHint"></div>
        </div>

        <div class="msg" id="kpiMsg"></div>
      </div>

      <div class="modal-foot">
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
          <button type="button" class="btn danger" style="width:auto; display:none;" id="kpiDelete">ลบชื่อปีนี้</button>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap; justify-content:flex-end;">
          <button type="button" class="btn secondary" style="width:auto;" id="kpiCancel">ยกเลิก</button>
          <button type="submit" class="btn" style="width:auto;" id="kpiSave">บันทึก</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
(function(){
  const backdrop = document.getElementById('kpiBackdrop');
  const modal = document.getElementById('kpiModal');
  const btnClose = document.getElementById('kpiClose');
  const btnCancel = document.getElementById('kpiCancel');
  const form = document.getElementById('kpiForm');

  const idEl = document.getElementById('kpiId');
  const fyEl = document.getElementById('kpiFy');
  const nameEl = document.getElementById('kpiNameInput');
  const msgEl = document.getElementById('kpiMsg');
  const subEl = document.getElementById('kpiModalSub');
  const baseHint = document.getElementById('baseHint');

  const metaRow = document.getElementById('kpiMetaRow');
  const chipType = document.getElementById('chipType');
  const chipStatus = document.getElementById('chipStatus');
  const chipUnit = document.getElementById('chipUnit');
  const chipFY = document.getElementById('chipFY');

  const btnSave = document.getElementById('kpiSave');
  const btnDelete = document.getElementById('kpiDelete');

  function openModal(){
    backdrop.style.display = 'block';
    modal.style.display = 'flex';
    modal.setAttribute('aria-hidden','false');
  }
  function closeModal(){
    backdrop.style.display = 'none';
    modal.style.display = 'none';
    modal.setAttribute('aria-hidden','true');
  }
  function setMsg(text, kind){
    msgEl.textContent = text || '';
    msgEl.className = 'msg' + (kind ? (' ' + kind) : '');
  }

  backdrop.addEventListener('click', closeModal);
  btnClose.addEventListener('click', closeModal);
  btnCancel.addEventListener('click', closeModal);
  document.addEventListener('keydown', (e)=>{
    if (e.key === 'Escape' && modal.style.display === 'flex') closeModal();
  });

  async function postForm(payload){
    const fd = new FormData();
    Object.keys(payload).forEach(k => fd.append(k, payload[k]));
    const res = await fetch('', { method:'POST', body: fd, credentials:'same-origin' });
    return await res.json();
  }

  async function loadKpi(id, fy){
    setMsg('กำลังโหลด...', '');
    btnSave.disabled = true;
    btnDelete.style.display = 'none';
    metaRow.style.display = 'none';
    baseHint.textContent = '';

    const res = await fetch(`?ajax=get&id=${encodeURIComponent(id)}&fy=${encodeURIComponent(fy)}`, { credentials:'same-origin' });
    const j = await res.json();

    if (!j.ok){
      setMsg(j.message || 'โหลดข้อมูลไม่สำเร็จ', 'err');
      btnSave.disabled = false;
      return;
    }

    const d = j.data;
    idEl.value = d.id;
    fyEl.value = d.fy;
    nameEl.value = d.name || '';
    subEl.textContent = `KPI ID: ${d.id}`;

    chipType.textContent = `ประเภท: ${d.tracking_type || '-'}`;
    chipStatus.textContent = `สถานะ: ${parseInt(d.is_active,10) === 1 ? 'ใช้งาน' : 'ปิดใช้งาน'}`;
    chipUnit.textContent = `หน่วย: ${d.unit ? d.unit : '—'}`;
    chipFY.textContent = `ปีงบ: ${d.fy}`;
    metaRow.style.display = 'flex';

    // hint: อธิบายแหล่งที่มา
    const hasExact = !!d.has_exact;
    const base = d.base_name || '';
    const latest = d.latest_name || base;
    baseHint.textContent =
      `ชื่อฐาน: ${base}` +
      (hasExact
        ? ' • (ปีนี้มีชื่อแล้ว)'
        : ` • (ปีนี้ยังไม่มีชื่อ → ใช้ชื่อปีล่าสุด: ${latest} และระบบจะบันทึกปีนี้อัตโนมัติ)`);

    // ถ้ามี record ปีนี้แล้ว -> เปิดปุ่มลบ
    btnDelete.style.display = hasExact ? 'inline-block' : 'none';

    setMsg('', '');
    btnSave.disabled = false;
    setTimeout(()=>nameEl.focus(), 0);

    // ✅ AUTO-SEED: ถ้าปีนี้ยังไม่มี record -> seed ทันทีด้วยชื่อที่แสดง
    if (d.needs_seed) {
      try{
        await postForm({ ajax:'seed', id:String(d.id), fy:String(d.fy), name:(d.name || '') });
        // seed สำเร็จแล้ว: ให้ปุ่มลบโผล่ (เพราะตอนนี้ปีนี้มี record แล้ว)
        btnDelete.style.display = 'inline-block';

        // ปรับ tag ในตารางให้เป็น "ชื่อปีงบนี้" ทันที
        const tag = document.getElementById(`kpi-tag-${d.id}`);
        if (tag){
          tag.textContent = 'ชื่อปีงบนี้';
          tag.className = 'tag';
        }
      }catch(e){
        // ไม่ต้องรบกวน user มาก
      }
    }
  }

  document.querySelectorAll('.js-edit-kpi').forEach(btn=>{
    btn.addEventListener('click', async ()=>{
      const id = btn.getAttribute('data-id');
      const fy = btn.getAttribute('data-fy');
      openModal();
      await loadKpi(id, fy);
    });
  });

  btnDelete.addEventListener('click', async ()=>{
    const id = (idEl.value || '').trim();
    const fy = (fyEl.value || '').trim();
    if (!id || !fy) return;

    setMsg('กำลังลบชื่อปีนี้...', '');
    btnDelete.disabled = true;
    btnSave.disabled = true;

    const j = await postForm({ ajax:'delete', id, fy });

    if (!j.ok){
      setMsg(j.message || 'ลบไม่สำเร็จ', 'err');
      btnDelete.disabled = false;
      btnSave.disabled = false;
      return;
    }

    // อัปเดตชื่อในตารางทันที
    const nameSpan = document.getElementById(`kpi-name-${id}`);
    if (nameSpan) nameSpan.textContent = j.data.name;

    // tag หลังลบ: กลายเป็น "ชื่อปีล่าสุด" (เพราะยังมีของปีก่อน) หรือ "ชื่อฐาน"
    const tag = document.getElementById(`kpi-tag-${id}`);
    if (tag){
      tag.textContent = 'ชื่อปีล่าสุด';
      tag.className = 'tag blue';
    }

    // ใน modal ให้ใช้ชื่อที่ fallback มา
    nameEl.value = j.data.name || '';
    btnDelete.style.display = 'none';

    setMsg('ลบชื่อปีนี้แล้ว', 'ok');
    setTimeout(()=>{
      btnDelete.disabled = false;
      btnSave.disabled = false;
    }, 250);
  });

  form.addEventListener('submit', async (e)=>{
    e.preventDefault();

    const id = (idEl.value || '').trim();
    const fy = (fyEl.value || '').trim();
    const newName = (nameEl.value || '').trim();

    if (!newName){
      setMsg('กรุณากรอกชื่อ KPI', 'err');
      nameEl.focus();
      return;
    }

    setMsg('กำลังบันทึก...', '');
    btnSave.disabled = true;
    btnDelete.disabled = true;

    const j = await postForm({ ajax:'update', id, fy, name:newName });

    if (!j.ok){
      setMsg(j.message || 'บันทึกไม่สำเร็จ', 'err');
      btnSave.disabled = false;
      btnDelete.disabled = false;
      return;
    }

    // อัปเดตชื่อในตารางทันที
    const nameSpan = document.getElementById(`kpi-name-${id}`);
    if (nameSpan) nameSpan.textContent = j.data.name;

    // tag เป็น "ชื่อปีงบนี้" เสมอหลัง save
    const tag = document.getElementById(`kpi-tag-${id}`);
    if (tag){
      tag.textContent = 'ชื่อปีงบนี้';
      tag.className = 'tag';
    }

    // เปิดปุ่มลบได้ (เพราะปีนี้มี record แล้ว)
    btnDelete.style.display = 'inline-block';

    setMsg('บันทึกแล้ว', 'ok');

    setTimeout(()=>{
      btnSave.disabled = false;
      btnDelete.disabled = false;
      closeModal();
    }, 450);
  });
})();
</script>

</body>
</html>