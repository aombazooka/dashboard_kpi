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

function norm_text(string $s): string {
  $s = trim($s);
  $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
  return $s;
}
function is_valid_operator(string $op): bool {
  return in_array($op, ['>', '>=', '<', '<=', '='], true);
}
function uuid_v4(): string {
  $data = random_bytes(16);
  $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
  $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
  $hex = bin2hex($data);
  return sprintf('%s-%s-%s-%s-%s',
    substr($hex, 0, 8),
    substr($hex, 8, 4),
    substr($hex, 12, 4),
    substr($hex, 16, 4),
    substr($hex, 20, 12)
  );
}

/**
 * ✅ เช็คชื่อ KPI ห้ามซ้ำ "ภายในหน่วยงานเดียวกัน"
 * - $excludeId ใช้ตัดตัวเองตอนแก้ไข
 */
function kpi_name_exists_in_dept(PDO $pdo, string $kpiName, int $deptId, int $excludeId = 0): bool {
  $st = $pdo->prepare("
    SELECT 1
    FROM kpis
    WHERE department_id = ?
      AND kpi_name = ?
      AND id <> ?
    LIMIT 1
  ");
  $st->execute([$deptId, $kpiName, $excludeId]);
  return (bool)$st->fetchColumn();
}

$departments = $pdo->query("SELECT id, name FROM departments WHERE is_active=1 ORDER BY name ASC")
                   ->fetchAll(PDO::FETCH_ASSOC);

$id = (int)($_GET['id'] ?? 0);
$isEdit = $id > 0;

$kpi = [
  'kpi_name' => '',
  'unit' => '',
  'value_type' => 'COUNT',
  'tracking_type' => 'MONTHLY',
  'department_id' => 0,
  'is_active' => 1,
];

$thresholds = []; // [{id, threshold_key, threshold_name, pass_operator, half_value, full_value, is_active}]
$use_half = 1;
$use_full = 1;

$due = [
  'enabled' => 0,
  'due_day' => 5,
  'due_offset' => 'NEXT_PERIOD',
  'alert_before_days' => 3,
  'is_active' => 1,
];

if ($isEdit) {
  $st = $pdo->prepare("SELECT * FROM kpis WHERE id=? LIMIT 1");
  $st->execute([$id]);
  $row = $st->fetch(PDO::FETCH_ASSOC);
  if (!$row) {
    flash_set('danger', 'ไม่พบ KPI ที่ต้องการแก้ไข');
    redirect('admin_kpis.php');
  }
  $kpi = array_merge($kpi, $row);

  // ✅ โหลดเกณฑ์ "ทั้งหมด" (active+inactive) เพื่อให้เปิด/ปิดได้
  $t = $pdo->prepare("
    SELECT id, threshold_key, threshold_name, pass_operator, half_value, full_value, is_active
    FROM kpi_thresholds
    WHERE kpi_id=?
    ORDER BY id ASC
  ");
  $t->execute([$id]);
  $thresholds = $t->fetchAll(PDO::FETCH_ASSOC);

  // default flags จากข้อมูลเดิม (ดูเฉพาะเกณฑ์ที่ active)
  if ((string)$kpi['tracking_type'] === 'REALTIME') {
    $use_half = 0; $use_full = 0;
  } else {
    $use_half = 0; $use_full = 0;
    foreach ($thresholds as $th) {
      if ((int)($th['is_active'] ?? 1) !== 1) continue;
      if ($th['half_value'] !== null && $th['half_value'] !== '') $use_half = 1;
      if ($th['full_value'] !== null && $th['full_value'] !== '') $use_full = 1;
    }
    if (!$thresholds) { $use_half = 1; $use_full = 1; }
  }

  $d = $pdo->prepare("SELECT * FROM kpi_due_rules WHERE kpi_id=? LIMIT 1");
  $d->execute([$id]);
  $dr = $d->fetch(PDO::FETCH_ASSOC);
  if ($dr) {
    $due['enabled'] = 1;
    $due['due_day'] = (int)$dr['due_day'];
    $due['due_offset'] = (string)$dr['due_offset'];
    $due['alert_before_days'] = (int)$dr['alert_before_days'];
    $due['is_active'] = (int)$dr['is_active'];
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

  // ✅ อนุญาตให้แก้ไขได้เฉพาะ:
  // - ชื่อ KPI, หน่วยวัด, ประเภทค่า
  // - ข้อ 4 (เกณฑ์/เป้าหมาย) แก้ไขได้ทั้งหมด + เปิด/ปิดใช้งานแทนลบ
  // - ข้อ 5 Alert แก้ไขได้
  //
  // ❌ ห้ามแก้ไขในโหมด "แก้ไข KPI": department_id, tracking_type, รอบประเมิน, สถานะ KPI

  $kpi_name   = norm_text((string)($_POST['kpi_name'] ?? ''));
  $unit       = norm_text((string)($_POST['unit'] ?? ''));
  $value_type = (string)($_POST['value_type'] ?? 'COUNT');

  // ค่าที่ "ล็อก" ตอน edit
  $department_id = (int)($_POST['department_id'] ?? 0);
  $is_active     = (int)(($_POST['is_active'] ?? '1') === '1');
  $tracking_type = (string)($_POST['tracking_type'] ?? 'MONTHLY');
  $use_half      = (int)(($_POST['use_half'] ?? '0') === '1');
  $use_full      = (int)(($_POST['use_full'] ?? '0') === '1');

  if ($isEdit) {
    // ✅ บังคับใช้ค่าจาก DB (กันแก้ไขผ่านการแก้ HTML)
    $department_id = (int)$kpi['department_id'];
    $is_active     = (int)$kpi['is_active'];
    $tracking_type = (string)$kpi['tracking_type'];

    // รอบประเมิน: เอาตามกติกาเดิมของระบบจาก tracking_type
    if ($tracking_type === 'H6') { $use_half = 1; $use_full = 1; }
    elseif ($tracking_type === 'H12') { $use_half = 0; $use_full = 1; }
    elseif ($tracking_type === 'REALTIME') { $use_half = 0; $use_full = 0; }
    else {
      // MONTHLY: ไม่ให้แก้จากฟอร์ม (คงค่าที่เคยมีจากฐาน: คำนวณจาก thresholds active)
      $use_half = 0; $use_full = 0;
      // จะคำนวณใหม่จาก thresholds ด้านล่างอีกที (หลังรับค่า)
    }
  } else {
    // โหมดเพิ่มใหม่ ยังใช้ค่าจากฟอร์มได้ตามเดิม
    if ($tracking_type === 'H6') { $use_half = 1; $use_full = 1; }
    if ($tracking_type === 'H12') { $use_half = 0; $use_full = 1; }
    if ($tracking_type === 'REALTIME') { $use_half = 0; $use_full = 0; }
  }

  // ✅ รับ threshold แบบ indexed
  $th_key    = $_POST['th_key']    ?? [];
  $th_name   = $_POST['th_name']   ?? [];
  $th_op     = $_POST['th_op']     ?? [];
  $th_half   = $_POST['th_half']   ?? [];
  $th_full   = $_POST['th_full']   ?? [];
  $th_active = $_POST['th_active'] ?? []; // 1/0

  // Alert
  $due_enabled       = (int)(($_POST['due_enabled'] ?? '0') === '1');
  $due_day           = (int)($_POST['due_day'] ?? 5);
  $due_offset        = (string)($_POST['due_offset'] ?? 'NEXT_PERIOD');
  $alert_before_days = (int)($_POST['alert_before_days'] ?? 3);
  $due_is_active     = (int)(($_POST['due_is_active'] ?? '1') === '1');

  $errors = [];
  if ($kpi_name === '') $errors[] = 'กรุณากรอกชื่อตัวชี้วัด';
  if ($unit === '') $errors[] = 'กรุณากรอกหน่วยวัด';
  if (!in_array($value_type, ['COUNT','RATE'], true)) $errors[] = 'ประเภทค่าไม่ถูกต้อง';

  // สำหรับโหมดเพิ่มใหม่เท่านั้น ที่บังคับ dept/tracking
  if (!$isEdit) {
    if ($department_id <= 0) $errors[] = 'กรุณาเลือกทีมพัฒนา';
    if (!in_array($tracking_type, ['REALTIME','MONTHLY','H6','H12'], true)) $errors[] = 'การติดตามข้อมูลไม่ถูกต้อง';
    if ($tracking_type !== 'REALTIME') {
      if ($use_half===0 && $use_full===0) $errors[] = 'กรุณาติ๊กเลือกรอบประเมินอย่างน้อย 1 แบบ';
    }
  } else {
    // โหมดแก้ไข: tracking_type มาจาก DB เสมอ
    if (!in_array($tracking_type, ['REALTIME','MONTHLY','H6','H12'], true)) $errors[] = 'การติดตามข้อมูลไม่ถูกต้อง';
  }

  // ✅ ห้ามชื่อ KPI ซ้ำในหน่วยงานเดียวกัน
  if ($kpi_name !== '' && $department_id > 0) {
    $exclude = $isEdit ? $id : 0;
    if (kpi_name_exists_in_dept($pdo, $kpi_name, $department_id, $exclude)) {
      $errors[] = 'ชื่อตัวชี้วัดซ้ำในทีมพัฒนานี้ กรุณาใช้ชื่ออื่น';
    }
  }

  // หา max index
  $maxIdx = -1;
  foreach ([$th_key,$th_name,$th_op,$th_half,$th_full,$th_active] as $arr) {
    if (!is_array($arr) || !$arr) continue;
    $keys = array_keys($arr);
    $kmax = max(array_map('intval', $keys));
    if ($kmax > $maxIdx) $maxIdx = $kmax;
  }
  $n = $maxIdx + 1;

  $rows = [];
  $activeCount = 0;

  for ($i=0; $i<$n; $i++) {
    $key = trim((string)($th_key[$i] ?? ''));
    $name = norm_text((string)($th_name[$i] ?? ''));
    $op = (string)($th_op[$i] ?? '>=');
    $hv = trim((string)($th_half[$i] ?? ''));
    $fv = trim((string)($th_full[$i] ?? ''));

    $isThActive = (int)(($th_active[$i] ?? 1) == 1 ? 1 : 0);

    // ถ้าแถวใหม่ว่างหมด + ปิดใช้งาน -> ข้ามได้
    if ($key === '' && $name === '' && $hv === '' && $fv === '' && $isThActive === 0) {
      continue;
    }

    if ($key === '') $key = uuid_v4(); // แถวใหม่

    if (!is_valid_operator($op)) $errors[] = 'ตัวดำเนินการเกณฑ์ไม่ถูกต้อง';

    // ✅ validate เฉพาะแถวที่ "เปิดใช้งาน"
    $halfVal = null;
    $fullVal = null;

    if ($isThActive === 1) {
      $activeCount++;

      if ($name === '') $errors[] = 'กรุณากรอกชื่อเกณฑ์ให้ครบทุกแถวที่เปิดใช้งาน';

      if ($tracking_type !== 'REALTIME') {
        // โหมด edit: use_half/use_full อาจต้องคำนวณใหม่ตอน MONTHLY (ดูด้านล่าง)
        // ตอนนี้ให้ใช้ค่าที่คำนวณ/ล็อกไว้ก่อน
        if ($tracking_type === 'MONTHLY' && $isEdit) {
          // จะคำนวณ use_half/use_full หลังวนครบอีกทีจากค่า active จริง
          // ตอน validate ให้ยึดตามสิ่งที่ผู้ใช้กรอก (hv/fv) ว่ามี/ไม่มี
          // โดยบังคับว่าอย่างน้อยต้องมีตัวเลขอย่างใดอย่างหนึ่งในแถว
          if ($hv === '' && $fv === '') {
            $errors[] = 'เกณฑ์ที่เปิดใช้งาน (รายเดือน) ต้องมีค่าอย่างน้อย 1 ช่อง (รอบที่ 1 หรือ รอบที่ 2)';
          }
          if ($hv !== '' && !is_numeric($hv)) $errors[] = 'ค่าเกณฑ์ผ่าน (รอบที่ 1) ต้องเป็นตัวเลข';
          if ($fv !== '' && !is_numeric($fv)) $errors[] = 'ค่าเกณฑ์ผ่าน (รอบที่ 2) ต้องเป็นตัวเลข';

          $halfVal = ($hv !== '' && is_numeric($hv)) ? (float)$hv : null;
          $fullVal = ($fv !== '' && is_numeric($fv)) ? (float)$fv : null;
        } else {
          if ($use_half) {
            if ($hv === '' || !is_numeric($hv)) $errors[] = 'ต้องกรอกค่าเกณฑ์ผ่านรอบที่ 1 เป็นตัวเลข';
            else $halfVal = (float)$hv;
          }
          if ($use_full) {
            if ($fv === '' || !is_numeric($fv)) $errors[] = 'ต้องกรอกค่าเกณฑ์ผ่านรอบที่ 2 เป็นตัวเลข';
            else $fullVal = (float)$fv;
          }
          if (!$use_half) $halfVal = null;
          if (!$use_full) $fullVal = null;
        }
      } else {
        // REALTIME: กรอกได้/ไม่กรอกได้ (แต่ถ้าเปิดใช้งาน แนะนำให้มีอย่างน้อย 1 ค่า)
        if ($hv === '' && $fv === '') {
          $errors[] = 'เกณฑ์ที่เปิดใช้งาน (REALTIME) ต้องมีค่าอย่างน้อย 1 ช่อง';
        }
        if ($hv !== '' && !is_numeric($hv)) $errors[] = 'ค่าเกณฑ์ผ่าน (รอบที่ 1) ต้องเป็นตัวเลข';
        if ($fv !== '' && !is_numeric($fv)) $errors[] = 'ค่าเกณฑ์ผ่าน (รอบที่ 2) ต้องเป็นตัวเลข';

        $halfVal = ($hv !== '' && is_numeric($hv)) ? (float)$hv : null;
        $fullVal = ($fv !== '' && is_numeric($fv)) ? (float)$fv : null;
      }
    } else {
      // ปิดใช้งาน: เก็บค่าได้ แต่ไม่บังคับ required
      if ($hv !== '' && is_numeric($hv)) $halfVal = (float)$hv;
      if ($fv !== '' && is_numeric($fv)) $fullVal = (float)$fv;
    }

    $rows[] = [$key, $name, $op, $halfVal, $fullVal, $isThActive];
  }

  if ($activeCount === 0) {
    $errors[] = 'ต้องมีอย่างน้อย 1 เกณฑ์ที่เปิดใช้งาน';
  }

  // ✅ โหมด edit + MONTHLY: คำนวณ use_half/use_full ใหม่จากค่าเกณฑ์ที่ active จริง
  if ($isEdit && $tracking_type === 'MONTHLY') {
    $use_half = 0; $use_full = 0;
    foreach ($rows as $r) {
      [$key,$name,$op,$hv,$fv,$act] = $r;
      if ((int)$act !== 1) continue;
      if ($hv !== null) $use_half = 1;
      if ($fv !== null) $use_full = 1;
    }
    if ($use_half===0 && $use_full===0) {
      $errors[] = 'รายเดือน: เกณฑ์ที่เปิดใช้งานต้องมีค่าอย่างน้อย 1 ช่อง (รอบที่ 1 หรือ รอบที่ 2)';
    }
  }

  if ($due_enabled) {
    if ($due_day < 1 || $due_day > 31) $errors[] = 'ครบกำหนดวันที่ ต้องอยู่ระหว่าง 1-31';
    if (!in_array($due_offset, ['NEXT_PERIOD','END_PERIOD'], true)) $errors[] = 'อิงงวดไม่ถูกต้อง';
    if ($alert_before_days < 0 || $alert_before_days > 30) $errors[] = 'เตือนล่วงหน้า แนะนำ 0-30 วัน';
  }

  if ($errors) {
    flash_set('danger', implode(' • ', array_unique($errors)));
    redirect($isEdit ? ('admin_kpi_form.php?id='.$id) : 'admin_kpi_form.php');
  }

  try {
    $pdo->beginTransaction();

    if ($isEdit) {
      // ✅ แก้ไขได้เฉพาะ 3 ช่อง
      $pdo->prepare("
        UPDATE kpis
        SET kpi_name=?, unit=?, value_type=?
        WHERE id=? LIMIT 1
      ")->execute([$kpi_name, $unit, $value_type, $id]);
    } else {
      // โหมดเพิ่มใหม่: ใช้เหมือนเดิม
      $pdo->prepare("
        INSERT INTO kpis (kpi_name, unit, value_type, tracking_type, department_id, is_active)
        VALUES (?,?,?,?,?,?)
      ")->execute([$kpi_name, $unit, $value_type, $tracking_type, $department_id, $is_active]);
      $id = (int)$pdo->lastInsertId();
      $isEdit = true;
    }

    // ✅ upsert ตาม (kpi_id, threshold_key) + เซ็ต is_active ตามสวิตช์
    $up = $pdo->prepare("
      INSERT INTO kpi_thresholds
        (kpi_id, threshold_key, threshold_name, pass_operator, half_value, full_value, is_active, created_at, updated_at)
      VALUES
        (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
      ON DUPLICATE KEY UPDATE
        threshold_name = VALUES(threshold_name),
        pass_operator  = VALUES(pass_operator),
        half_value     = VALUES(half_value),
        full_value     = VALUES(full_value),
        is_active      = VALUES(is_active),
        updated_at     = NOW()
    ");

    $submittedKeys = [];
    foreach ($rows as $r) {
      [$key,$name,$op,$hv,$fv,$act] = $r;
      $submittedKeys[] = $key;
      $up->execute([$id, $key, $name, $op, $hv, $fv, (int)$act]);
    }

    // ✅ แถวที่ "หายไปจากฟอร์ม" ให้ปิดการใช้งาน (soft delete)
    if ($submittedKeys) {
      $placeholders = implode(',', array_fill(0, count($submittedKeys), '?'));
      $sql = "UPDATE kpi_thresholds SET is_active=0, updated_at=NOW()
              WHERE kpi_id=? AND threshold_key NOT IN ($placeholders)";
      $params = array_merge([$id], $submittedKeys);
      $pdo->prepare($sql)->execute($params);
    }

    // due rules
    if ($due_enabled) {
      $st = $pdo->prepare("SELECT id FROM kpi_due_rules WHERE kpi_id=? LIMIT 1");
      $st->execute([$id]);
      $rid = (int)($st->fetchColumn() ?: 0);

      if ($rid > 0) {
        $pdo->prepare("
          UPDATE kpi_due_rules
          SET due_day=?, due_offset=?, alert_before_days=?, is_active=?
          WHERE kpi_id=? LIMIT 1
        ")->execute([$due_day, $due_offset, $alert_before_days, $due_is_active, $id]);
      } else {
        $pdo->prepare("
          INSERT INTO kpi_due_rules (kpi_id, due_day, due_offset, alert_before_days, is_active)
          VALUES (?,?,?,?,?)
        ")->execute([$id, $due_day, $due_offset, $alert_before_days, $due_is_active]);
      }
    } else {
      $pdo->prepare("DELETE FROM kpi_due_rules WHERE kpi_id=?")->execute([$id]);
    }

    $pdo->commit();
    flash_set('success', 'บันทึก KPI เรียบร้อย');
    redirect('admin_kpis.php');

  } catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    flash_set('danger', 'บันทึกไม่สำเร็จ: '.$e->getMessage());
    redirect($isEdit ? ('admin_kpi_form.php?id='.$id) : 'admin_kpi_form.php');
  }
}

if (!$thresholds) {
  $thresholds = [[
    'id' => 0,
    'threshold_key' => '',
    'threshold_name' => '',
    'pass_operator' => '>=',
    'half_value' => null,
    'full_value' => null,
    'is_active' => 1
  ]];
}

$tt = (string)($kpi['tracking_type'] ?? 'MONTHLY');

// ✅ โหมด edit: ล็อกฟิลด์ที่ห้ามแก้
$lockMeta = $isEdit; // กำหนดตามที่ผู้ใช้ขอ "แก้ไขได้แค่..."
?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Admin • <?= $isEdit ? 'แก้ไข KPI' : 'เพิ่ม KPI' ?></title>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;600;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <style>
    /* ✅ Switch style (เหมือนปุ่มเปิด/ปิด) */
    .switch{
      position:relative;
      display:inline-block;
      width:54px;
      height:30px;
      vertical-align:middle;
    }
    .switch input{ opacity:0; width:0; height:0; }
    .slider{
      position:absolute; cursor:pointer;
      top:0; left:0; right:0; bottom:0;
      background:#cbd5e1;
      transition:.2s;
      border-radius:999px;
      border:1px solid rgba(0,0,0,.08);
    }
    .slider:before{
      position:absolute; content:"";
      height:24px; width:24px;
      left:3px; top:50%;
      transform:translateY(-50%);
      background:white;
      transition:.2s;
      border-radius:50%;
      box-shadow:0 1px 2px rgba(0,0,0,.2);
    }
    .switch input:checked + .slider{ background:#22c55e; }
    .switch input:checked + .slider:before{ transform:translate(24px, -50%); }
    .switchLabel{
      display:flex; gap:10px; align-items:center; justify-content:center;
      font-weight:600;
    }
    .dimRow{
      opacity:.55;
    }
    .readonlyHint{
      font-size:12px;
      color:#64748b;
      margin-top:6px;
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
    <div class="card-header">
      <div>
        <h1 class="card-title"><?= $isEdit ? 'แก้ไข KPI' : 'เพิ่ม KPI ใหม่' ?></h1>
        <div class="kpi-sub">H6 = ใช้ 2 รอบ • H12 = ใช้รอบปีงบ • MONTHLY = เลือกได้เอง • REALTIME = ไม่ใช้รอบประเมิน</div>
        <?php if ($isEdit): ?>
          <div class="readonlyHint">* โหมดแก้ไข: แก้ไขได้เฉพาะ <b>ชื่อ KPI / หน่วยวัด / ประเภทค่า</b> และ <b>ข้อ 4-5</b> (ตามที่กำหนด)</div>
        <?php endif; ?>
      </div>
      <a class="btn secondary" style="width:auto;" href="admin_kpis.php">← กลับหน้ารายการ</a>
    </div>

    <div class="card-body">
      <form method="post" id="kpiForm" style="display:grid; gap:14px; max-width:1100px;">

        <div class="kpi-tile">
          <div class="kpi-label" style="font-weight:900;color:#16553d;">1) ข้อมูลตัวชี้วัด</div>
          <div style="display:grid; gap:12px; margin-top:10px;">
            <div>
              <div class="kpi-label">ชื่อตัวชี้วัด</div>
              <input class="input" name="kpi_name" required value="<?= h((string)$kpi['kpi_name']) ?>">
            </div>

            <div class="form-row">
              <div>
                <div class="kpi-label">หน่วยวัด</div>
                <input class="input" name="unit" required value="<?= h((string)$kpi['unit']) ?>" placeholder="เช่น %, ครั้ง, ราย">
              </div>
              <div>
                <div class="kpi-label">ประเภทค่า</div>
                <select class="select" name="value_type">
                  <option value="COUNT" <?= ((string)$kpi['value_type']==='COUNT')?'selected':'' ?>>COUNT (จำนวน)</option>
                  <option value="RATE"  <?= ((string)$kpi['value_type']==='RATE')?'selected':'' ?>>RATE (อัตรา/%)</option>
                </select>
              </div>
            </div>

            <div class="form-row">
              <div>
                <div class="kpi-label">ทีมพัฒนาเจ้าของ KPI</div>

                <?php if ($lockMeta): ?>
                  <select class="select" name="department_id" disabled>
                    <?php foreach($departments as $d): ?>
                      <option value="<?= (int)$d['id'] ?>" <?= ((int)$kpi['department_id']===(int)$d['id'])?'selected':'' ?>>
                        <?= h((string)$d['name']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <input type="hidden" name="department_id" value="<?= (int)$kpi['department_id'] ?>">
                <?php else: ?>
                  <select class="select" name="department_id" required>
                    <option value="0">-- เลือกทีมพัฒนา --</option>
                    <?php foreach($departments as $d): ?>
                      <option value="<?= (int)$d['id'] ?>" <?= ((int)$kpi['department_id']===(int)$d['id'])?'selected':'' ?>>
                        <?= h((string)$d['name']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                <?php endif; ?>
              </div>

              <div>
                <div class="kpi-label">สถานะ KPI</div>

                <?php if ($lockMeta): ?>
                  <select class="select" name="is_active" disabled>
                    <option value="1" <?= ((int)$kpi['is_active']===1)?'selected':'' ?>>Active</option>
                    <option value="0" <?= ((int)$kpi['is_active']===0)?'selected':'' ?>>Inactive</option>
                  </select>
                  <input type="hidden" name="is_active" value="<?= (int)$kpi['is_active'] ?>">
                <?php else: ?>
                  <select class="select" name="is_active">
                    <option value="1" <?= ((int)$kpi['is_active']===1)?'selected':'' ?>>Active</option>
                    <option value="0" <?= ((int)$kpi['is_active']===0)?'selected':'' ?>>Inactive</option>
                  </select>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>

        <div class="kpi-tile">
          <div class="kpi-label" style="font-weight:900;color:#16553d;">2) การติดตามข้อมูล</div>
          <div class="kpi-sub">เลือกได้ 1 แบบ</div>

          <div style="display:flex; flex-direction:column; gap:10px; margin-top:10px;">
            <label style="display:flex; gap:10px; align-items:center; font-weight:600;">
              <input type="radio" name="tracking_pick" class="trackOne" value="REALTIME" <?= $tt==='REALTIME'?'checked':'' ?> <?= $lockMeta?'disabled':'' ?>>
              Real-time (กรอกเป็นเหตุการณ์)
            </label>
            <label style="display:flex; gap:10px; align-items:center; font-weight:600;">
              <input type="radio" name="tracking_pick" class="trackOne" value="MONTHLY" <?= $tt==='MONTHLY'?'checked':'' ?> <?= $lockMeta?'disabled':'' ?>>
              รายเดือน (กรอก summary ของเดือน)
            </label>
            <label style="display:flex; gap:10px; align-items:center; font-weight:600;">
              <input type="radio" name="tracking_pick" class="trackOne" value="H6" <?= $tt==='H6'?'checked':'' ?> <?= $lockMeta?'disabled':'' ?>>
              ราย 6 เดือน (กรอกได้ 2 รอบ: ครึ่งปี + ปีงบ)
            </label>
            <label style="display:flex; gap:10px; align-items:center; font-weight:600;">
              <input type="radio" name="tracking_pick" class="trackOne" value="H12" <?= $tt==='H12'?'checked':'' ?> <?= $lockMeta?'disabled':'' ?>>
              ราย 12 เดือน (กรอกเฉพาะรอบปีงบ)
            </label>
          </div>

          <input type="hidden" name="tracking_type" id="tracking_type" value="<?= h($tt) ?>">
        </div>

        <div class="kpi-tile" id="evalBox">
          <div class="kpi-label" style="font-weight:600;color:#16553d;">3) รอบประเมิน</div>
          <div class="kpi-sub">รอบที่ 1 = ต.ค.–ก.พ. • รอบที่ 2 = ต.ค.–ก.ย.</div>

          <div style="display:flex; gap:18px; flex-wrap:wrap; margin-top:10px;">
            <label style="display:flex; gap:8px; align-items:center; font-weight:600;">
              <input type="checkbox" id="use_half" name="use_half" value="1" <?= $use_half ? 'checked':'' ?> <?= $lockMeta?'disabled':'' ?>>
              ใช้รอบที่ 1 (ต.ค.–ก.พ.)
            </label>
            <label style="display:flex; gap:8px; align-items:center; font-weight:600;">
              <input type="checkbox" id="use_full" name="use_full" value="1" <?= $use_full ? 'checked':'' ?> <?= $lockMeta?'disabled':'' ?>>
              ใช้รอบที่ 2 (ต.ค.–ก.ย.)
            </label>
          </div>

          <div class="kpi-sub" style="margin-top:8px;">
            * H6 จะติ๊ก 2 รอบให้เอง • H12 จะติ๊กรอบปีงบให้เอง • REALTIME จะซ่อนส่วนนี้
          </div>

          <?php if ($lockMeta): ?>
            <div class="readonlyHint">* โหมดแก้ไข: ไม่อนุญาตให้เปลี่ยน “รอบประเมิน”</div>
          <?php endif; ?>
        </div>

        <div class="kpi-tile">
          <div class="form-row" style="align-items:center;">
            <div>
              <div class="kpi-label" style="font-weight:600;color:#16553d;">4) เกณฑ์ / เป้าหมาย</div>
              <div class="kpi-sub">แก้ไขได้โดยไม่ทำให้ข้อมูล staff หลุดลิ้งค์ (ใช้ threshold_key) • เปลี่ยน “ลบ” เป็น “เปิด/ปิดการใช้งาน”</div>
            </div>
            <button class="btn secondary" type="button" onclick="addTr()" style="width:auto;">+ เพิ่มเกณฑ์</button>
          </div>

          <div style="overflow:auto; margin-top:10px;">
            <table class="table" id="thTable" style="min-width:980px;">
              <thead>
                <tr>
                  <th style="width:40%;">ชื่อเกณฑ์ / เป้าหมาย</th>
                  <th style="width:12%;">ตัวดำเนินการ</th>
                  <th class="thHalf" style="width:16%;">ค่าเกณฑ์ผ่าน (รอบที่ 1)</th>
                  <th class="thFull" style="width:16%;">ค่าเกณฑ์ผ่าน (รอบที่ 2)</th>
                  <th style="width:16%; text-align:center;">ใช้งาน</th>
                </tr>
              </thead>
              <tbody id="thBody">
                <?php foreach($thresholds as $i => $th): ?>
                  <?php $isOn = ((int)($th['is_active'] ?? 1) === 1); ?>
                  <tr class="thRow <?= $isOn ? '' : 'dimRow' ?>" data-idx="<?= (int)$i ?>">
                    <input type="hidden" name="th_key[<?= (int)$i ?>]" value="<?= h((string)($th['threshold_key'] ?? '')) ?>">

                    <td><input class="input" name="th_name[<?= (int)$i ?>]" value="<?= h((string)$th['threshold_name']) ?>"></td>

                    <td>
                      <select class="select" name="th_op[<?= (int)$i ?>]">
                        <?php foreach(['>=','>','<=','<','='] as $op): ?>
                          <option value="<?= $op ?>" <?= ((string)$th['pass_operator']===$op)?'selected':'' ?>><?= $op ?></option>
                        <?php endforeach; ?>
                      </select>
                    </td>

                    <td class="thHalf"><input class="input" name="th_half[<?= (int)$i ?>]" value="<?= h((string)($th['half_value'] ?? '')) ?>"></td>
                    <td class="thFull"><input class="input" name="th_full[<?= (int)$i ?>]" value="<?= h((string)($th['full_value'] ?? '')) ?>"></td>

                    <td style="text-align:center;">
                      <div class="switchLabel">
                        <label class="switch" title="เปิด/ปิดการใช้งานเกณฑ์นี้">
                          <input type="checkbox" class="thActiveChk" name="th_active[<?= (int)$i ?>]" value="1" <?= $isOn ? 'checked':'' ?>>
                          <span class="slider"></span>
                        </label>
                        <span class="muted"><?= $isOn ? 'ON' : 'OFF' ?></span>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>

        <details class="kpi-tile" <?= $due['enabled'] ? 'open' : '' ?>>
          <summary style="cursor:pointer; font-weight:600; color:#16553d;">5) ตั้งวันแจ้งเตือนกรอก (Alert) — ตัวเลือกเสริม</summary>
          <div style="margin-top:12px; display:grid; gap:12px;">
            <label style="display:flex; gap:10px; align-items:center; font-weight:800;">
              <input type="checkbox" name="due_enabled" value="1" <?= $due['enabled'] ? 'checked':'' ?>>
              เปิดใช้งานการแจ้งเตือน
            </label>
            <div class="form-row">
              <div>
                <div class="kpi-label">ครบกำหนดวันที่</div>
                <input class="input" type="number" min="1" max="31" name="due_day" value="<?= (int)$due['due_day'] ?>">
              </div>
              <div>
                <div class="kpi-label">อิงงวด</div>
                <select class="select" name="due_offset">
                  <option value="NEXT_PERIOD" <?= $due['due_offset']==='NEXT_PERIOD'?'selected':'' ?>>เดือนถัดไป</option>
                  <option value="END_PERIOD"  <?= $due['due_offset']==='END_PERIOD'?'selected':'' ?>>เดือนสุดท้ายของงวด</option>
                </select>
              </div>
            </div>
            <div class="form-row">
              <div>
                <div class="kpi-label">เตือนล่วงหน้า (วัน)</div>
                <input class="input" type="number" min="0" max="30" name="alert_before_days" value="<?= (int)$due['alert_before_days'] ?>">
              </div>
              <div>
                <div class="kpi-label">สถานะ rule</div>
                <select class="select" name="due_is_active">
                  <option value="1" <?= ((int)$due['is_active']===1)?'selected':'' ?>>Active</option>
                  <option value="0" <?= ((int)$due['is_active']===0)?'selected':'' ?>>Inactive</option>
                </select>
              </div>
            </div>
          </div>
        </details>

        <div style="display:flex; gap:10px; justify-content:flex-end; flex-wrap:wrap;">
          <a class="btn secondary" style="width:auto; text-align:center;" href="admin_kpis.php">ยกเลิก</a>
          <button class="btn" type="submit" style="width:auto;">บันทึก</button>
        </div>

      </form>
    </div>
  </div>
</div>

<script>
function lockEval(halfLocked, fullLocked) {
  const half = document.getElementById('use_half');
  const full = document.getElementById('use_full');
  if (!half || !full) return;

  if (halfLocked !== null) half.checked = !!halfLocked;
  if (fullLocked !== null) full.checked = !!fullLocked;

  half.disabled = (halfLocked !== null) || half.disabled;
  full.disabled = (fullLocked !== null) || full.disabled;
}

function setTracking(val) {
  document.getElementById('tracking_type').value = val;

  const evalBox = document.getElementById('evalBox');
  const isRealtime = (val === 'REALTIME');
  if (evalBox) evalBox.style.display = isRealtime ? 'none' : '';

  if (val === 'H6') lockEval(true, true);
  else if (val === 'H12') lockEval(false, true);
  else if (val === 'MONTHLY') lockEval(null, null);
  else if (val === 'REALTIME') lockEval(false, false);

  toggleEvalColumns();
}

function toggleEvalColumns() {
  const tracking = document.getElementById('tracking_type').value;
  const isRealtime = (tracking === 'REALTIME');

  const useHalf = document.getElementById('use_half')?.checked;
  const useFull = document.getElementById('use_full')?.checked;

  const showHalf = isRealtime ? true : !!useHalf;
  const showFull = isRealtime ? true : !!useFull;

  document.querySelectorAll('.thHalf').forEach(el => el.style.display = showHalf ? '' : 'none');
  document.querySelectorAll('.thFull').forEach(el => el.style.display = showFull ? '' : 'none');
}

function nextThIndex() {
  const rows = document.querySelectorAll('#thBody tr.thRow');
  let max = -1;
  rows.forEach(r => {
    const idx = parseInt(r.getAttribute('data-idx') || '-1', 10);
    if (!isNaN(idx) && idx > max) max = idx;
  });
  return max + 1;
}

function addTr() {
  const body = document.getElementById('thBody');
  const idx = nextThIndex();

  const tr = document.createElement('tr');
  tr.className = 'thRow';
  tr.setAttribute('data-idx', String(idx));

  tr.innerHTML = `
    <input type="hidden" name="th_key[${idx}]" value="">
    <td><input class="input" name="th_name[${idx}]" placeholder="ชื่อเกณฑ์"></td>
    <td>
      <select class="select" name="th_op[${idx}]">
        <option value=">=" selected>>=</option>
        <option value=">">></option>
        <option value="<="><=</option>
        <option value="<"><</option>
        <option value="=">=</option>
      </select>
    </td>
    <td class="thHalf"><input class="input" name="th_half[${idx}]" placeholder="ตัวเลข"></td>
    <td class="thFull"><input class="input" name="th_full[${idx}]" placeholder="ตัวเลข"></td>
    <td style="text-align:center;">
      <div class="switchLabel">
        <label class="switch" title="เปิด/ปิดการใช้งานเกณฑ์นี้">
          <input type="checkbox" class="thActiveChk" name="th_active[${idx}]" value="1" checked>
          <span class="slider"></span>
        </label>
        <span class="muted">ON</span>
      </div>
    </td>
  `;
  body.appendChild(tr);
  wireSwitchRow(tr);
  toggleEvalColumns();
}

function wireSwitchRow(tr) {
  const chk = tr.querySelector('.thActiveChk');
  const label = tr.querySelector('.switchLabel .muted');
  if (!chk) return;

  const apply = () => {
    const on = chk.checked;
    tr.classList.toggle('dimRow', !on);
    if (label) label.textContent = on ? 'ON' : 'OFF';
  };

  chk.addEventListener('change', apply);
  apply();
}

document.querySelectorAll('#thBody tr.thRow').forEach(wireSwitchRow);

document.querySelectorAll('.trackOne').forEach(r => {
  r.addEventListener('change', () => setTracking(r.value));
});
document.getElementById('use_half')?.addEventListener('change', toggleEvalColumns);
document.getElementById('use_full')?.addEventListener('change', toggleEvalColumns);

// init
setTracking(document.getElementById('tracking_type').value);
</script>

</body>
</html>