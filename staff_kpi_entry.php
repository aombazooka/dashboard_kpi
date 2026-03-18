<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_role(['STAFF']);

$pdo = db();
$u = current_user();
$userId = (int)($u['id'] ?? 0);
$deptId = (int)($u['department_id'] ?? 0);

if ($userId <= 0) { flash_set('danger','ไม่พบผู้ใช้'); redirect('logout.php'); }
if ($deptId <= 0) { flash_set('danger','ไม่พบทีมพัฒนาของผู้ใช้'); redirect('logout.php'); }

$f = flash_get();

if (!function_exists('h')) {
  function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
}

/* =========================
   Thai date helpers (แสดงเป็น พ.ศ. + เดือนตัวอักษร)
========================= */
function thai_month_abbr(int $m): string {
  $thaiMonths = [1=>'ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
  return $thaiMonths[$m] ?? (string)$m;
}
function to_thai_year(int $adYear): int { return $adYear + 543; }

function th_month_label(string $ym): string {
  [$y, $m] = explode('-', $ym);
  $y = (int)$y; $m = (int)$m;
  return thai_month_abbr($m) . ' ' . to_thai_year($y);
}

function th_datetime_label(?string $dtStr, bool $withSeconds = true): string {
  if (!$dtStr) return '-';
  try { $dt = new DateTime($dtStr); } catch (Throwable $e) { return (string)$dtStr; }
  $d = (int)$dt->format('j');
  $m = (int)$dt->format('n');
  $y = to_thai_year((int)$dt->format('Y'));
  $time = $withSeconds ? $dt->format('H:i:s') : $dt->format('H:i');
  return sprintf('%d %s %d %s', $d, thai_month_abbr($m), $y, $time);
}

/* =========================
   FY helpers
   ✅ ปีงบ = ต.ค.–ก.ย.
========================= */
function fy_th_from_date(DateTime $dt): int {
  $y = (int)$dt->format('Y');
  $m = (int)$dt->format('n');
  $fyAD = ($m >= 10) ? ($y + 1) : $y;
  return $fyAD + 543;
}
function fy_ad_from_th(int $fyThai): int { return $fyThai - 543; }

function fy_start_end_ad(int $fyThai): array {
  $fyAD = fy_ad_from_th($fyThai);
  $start = new DateTime(sprintf('%04d-10-01 00:00:00', $fyAD - 1));
  $end   = new DateTime(sprintf('%04d-09-30 23:59:59', $fyAD));
  return [$start, $end];
}

/**
 * ✅ FY สำหรับ "การกรอก MONTHLY/H6/H12" (เลื่อนสลับปีงบไปหลัง 20 ต.ค.)
 * - 1–20 ต.ค. => ยังถือเป็นปีงบเดิม
 * - 21 ต.ค. เป็นต้นไป => ปีงบใหม่
 */
function fy_input_for_nonrealtime(DateTime $now): int {
  $fyNormal = fy_th_from_date($now);
  $m = (int)$now->format('n');
  $d = (int)$now->format('j');
  if ($m === 10 && $d <= 20) return $fyNormal - 1;
  return $fyNormal;
}

function month_period(string $ym): array {
  $start = new DateTime($ym . '-01 00:00:00');
  $end = (clone $start)->modify('last day of this month')->setTime(23,59,59);
  return [$start, $end, $ym];
}

function h6_half_period(int $fyThai): array {
  // ✅ ครึ่งปีงบ: ต.ค.–ก.พ.
  $fyAD = fy_ad_from_th($fyThai);
  $start = new DateTime(sprintf('%04d-10-01 00:00:00', $fyAD - 1));
  $end = new DateTime(sprintf('%04d-02-01 00:00:00', $fyAD));
  $end = $end->modify('last day of this month')->setTime(23,59,59);
  $key = "FY{$fyThai}-HALF";
  return [$start, $end, $key];
}

function full_period_fy(int $fyThai): array {
  // ✅ ปีงบ: ต.ค.–ก.ย.
  $fyAD = fy_ad_from_th($fyThai);
  $start = new DateTime(sprintf('%04d-10-01 00:00:00', $fyAD - 1));
  $end   = new DateTime(sprintf('%04d-09-30 23:59:59', $fyAD));
  $key = "FY{$fyThai}-FULL";
  return [$start, $end, $key];
}

function is_half_month(DateTime $periodStart): bool {
  $m = (int)$periodStart->format('n');
  return ($m >= 10 || $m <= 2);
}

function is_valid_operator(string $op): bool {
  return in_array($op, ['>', '>=', '<', '<=', '='], true);
}
function op_compare(float $value, string $op, float $pass): bool {
  return match($op) {
    '>'  => $value >  $pass,
    '>=' => $value >= $pass,
    '<'  => $value <  $pass,
    '<=' => $value <= $pass,
    '='  => abs($value - $pass) < 0.0000001,
    default => false,
  };
}

function period_key_label(string $periodType, string $periodKey): string {
  if ($periodType === 'MONTHLY') {
    if (preg_match('/^\d{4}-\d{2}$/', $periodKey)) {
      return 'เดือน ' . th_month_label($periodKey);
    }
    return 'เดือน ' . $periodKey;
  }
  if (preg_match('/^FY(\d{4})-(HALF|FULL)$/', $periodKey, $m)) {
    $fyThai = (int)$m[1];
    $kind = $m[2];
    // ✅ ปรับ label ให้ตรงกับ “ช่วงกรอก” ที่ใช้จริง
    if ($kind === 'HALF') {
      if ($fyThai === 2569) return "ครึ่งปีงบ {$fyThai} (รอบครึ่งปีงบ 1: 1 ก.พ.–20 ต.ค.)";
      return "ครึ่งปีงบ {$fyThai} (รอบครึ่งปีงบ: 1 ก.พ.–20 มี.ค.)";
    }
    if ($kind === 'FULL') return "ปีงบ {$fyThai} (รอบปีงบ 2: 1 ก.ย.–20 ต.ค.)";
  }
  return $periodKey;
}

/* =========================================================
   ✅ MONTHLY: Dropdown เดือนเฉพาะปีงบ "สำหรับการกรอก" เท่านั้น
========================================================= */
function fy_month_options(int $fyThai): array {
  $fyAD = fy_ad_from_th($fyThai);
  $start = new DateTime(sprintf('%04d-10-01 00:00:00', $fyAD - 1));
  $end   = new DateTime(sprintf('%04d-09-01 00:00:00', $fyAD));
  $out = [];
  $cur = clone $start;
  while ($cur <= $end) {
    $ym = $cur->format('Y-m');
    $out[$ym] = th_month_label($ym);
    $cur->modify('+1 month');
  }
  return $out;
}
function default_month_in_current_fy(DateTime $now, DateTime $fyStart, DateTime $fyEnd): string {
  $m = (clone $now)->modify('first day of this month')->setTime(0,0,0);
  if ($m < (clone $fyStart)->setTime(0,0,0)) $m = (clone $fyStart)->setTime(0,0,0);
  if ($m > (clone $fyEnd)->setTime(0,0,0))   $m = (clone $fyEnd)->setTime(0,0,0);
  return $m->format('Y-m');
}

/* =========================================================
   ✅ H6 window + helper
========================================================= */
function is_between_inclusive(DateTime $now, DateTime $start, DateTime $end): bool {
  return ($now >= $start) && ($now <= $end);
}
function h6_half_input_window_start_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-02-01 00:00:00', $fyAD));
}
function h6_half_input_window_end_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);

  // ✅ เฉพาะปีงบ 2569: รอบที่ 1 เปิดถึง 20 ต.ค.
  if ($fyThai === 2569) {
    return new DateTime(sprintf('%04d-04-20 23:59:59', $fyAD));
  }

  // ปีอื่น: ตามเดิม 20 มี.ค.
  return new DateTime(sprintf('%04d-03-20 23:59:59', $fyAD));
}
function h6_full_input_window_start_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-09-01 00:00:00', $fyAD));
}
function h6_full_input_window_end_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-10-20 23:59:59', $fyAD));
}

/* =========================================================
   ✅ KPI name resolver (ตามปีงบ)
   - exact FY -> "ชื่อปีงบนี้"
   - latest <= FY -> "ชื่อปีล่าสุด"
   - none -> "ชื่อฐาน"
========================================================= */
function kpi_name_by_fy(PDO $pdo, int $kpiId, int $deptId, int $fyThai): array {
  $st = $pdo->prepare("
    SELECT
      k.kpi_name AS base_name,
      (SELECT kn2.display_name
        FROM kpi_names kn2
        WHERE kn2.kpi_id = k.id AND kn2.fiscal_year_th <= ?
        ORDER BY kn2.fiscal_year_th DESC
        LIMIT 1
      ) AS latest_name,
      (SELECT kn3.fiscal_year_th
        FROM kpi_names kn3
        WHERE kn3.kpi_id = k.id AND kn3.fiscal_year_th <= ?
        ORDER BY kn3.fiscal_year_th DESC
        LIMIT 1
      ) AS latest_fy,
      EXISTS(
        SELECT 1 FROM kpi_names knx
        WHERE knx.kpi_id = k.id AND knx.fiscal_year_th = ?
        LIMIT 1
      ) AS has_exact,
      EXISTS(
        SELECT 1 FROM kpi_names kny
        WHERE kny.kpi_id = k.id
        LIMIT 1
      ) AS has_any
    FROM kpis k
    WHERE k.id=? AND k.department_id=?
    LIMIT 1
  ");
  $st->execute([$fyThai, $fyThai, $fyThai, $kpiId, $deptId]);
  $r = $st->fetch(PDO::FETCH_ASSOC);
  if (!$r) return ['', 'tag gray', 'ชื่อฐาน'];

  $base = (string)($r['base_name'] ?? '');
  $latest = (string)($r['latest_name'] ?? '');
  $latestFy = (int)($r['latest_fy'] ?? 0);
  $hasExact = ((int)($r['has_exact'] ?? 0) === 1);
  $hasAny = ((int)($r['has_any'] ?? 0) === 1);

  $name = $base;
  $tagClass = 'tag gray';
  $tagText = 'ชื่อฐาน';

  if ($hasExact && $latest !== '') {
    $name = $latest;
    $tagClass = 'tag';
    $tagText = 'ชื่อปีงบนี้';
  } elseif ($hasAny && $latest !== '') {
    $name = $latest;
    $tagClass = 'tag blue';
    $tagText = ($latestFy > 0) ? ('ชื่อปีล่าสุด (พ.ศ. '.$latestFy.')') : 'ชื่อปีล่าสุด';
  }

  return [$name, $tagClass, $tagText];
}

/* =========================================================
   KPI ต้องเข้ามาด้วย kpi_id เท่านั้น
========================================================= */
$kpiId = (int)($_GET['kpi_id'] ?? $_POST['kpi_id'] ?? 0);
if ($kpiId <= 0) {
  flash_set('danger', 'กรุณาเลือก KPI จากหน้าตารางสถานะ');
  redirect('staff_kpis.php');
}

/* =========================================================
   โหลด KPI + ตรวจสิทธิ์หน่วยงาน
========================================================= */
$st = $pdo->prepare("
  SELECT id, kpi_name, unit, tracking_type
  FROM kpis
  WHERE id=? AND department_id=? AND is_active=1
  LIMIT 1
");
$st->execute([$kpiId, $deptId]);
$selected = $st->fetch(PDO::FETCH_ASSOC);
if (!$selected) {
  flash_set('danger','ไม่พบ KPI หรือไม่มีสิทธิ์เข้าถึง');
  redirect('staff_kpis.php');
}
$tracking = (string)$selected['tracking_type'];

/* =========================================================
   โหลดเกณฑ์
========================================================= */
$ths = $pdo->prepare("
  SELECT id, threshold_key, threshold_name, pass_operator, half_value, full_value
  FROM kpi_thresholds
  WHERE kpi_id=? AND is_active=1
  ORDER BY id ASC
");
$ths->execute([$kpiId]);
$thresholds = $ths->fetchAll(PDO::FETCH_ASSOC);
if (!$thresholds) {
  flash_set('danger','KPI นี้ยังไม่มีเกณฑ์ (ให้ ADMIN ไปกำหนดก่อน)');
  redirect('staff_kpis.php');
}

// map: threshold_key => row
$thByKey = [];
$thById  = [];
foreach ($thresholds as $trow) {
  $k = (string)($trow['threshold_key'] ?? '');
  if ($k !== '') $thByKey[$k] = $trow;
  $thById[(int)$trow['id']] = $trow;
}

/* =========================================================
   Time context + FY
========================================================= */
//$now = new DateTime('2026-04-21');
$now = new DateTime('now');

/* DEBUG: ทดลองเวลา เช่น ?mock_date=2026-10-15 */
if (!empty($_GET['mock_date'])) {
  $mock = trim((string)$_GET['mock_date']);
  if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $mock)) {
    $now = new DateTime($mock.' 12:00:00');
  }
}

$fyNormal = fy_th_from_date($now);
$fyInput  = fy_input_for_nonrealtime($now);

[$normalFYStart, $normalFYEnd] = fy_start_end_ad($fyNormal);
[$inputFYStart,  $inputFYEnd]  = fy_start_end_ad($fyInput);

$monthlyOptions = fy_month_options($fyInput);
$defaultMonthly = default_month_in_current_fy($now, $inputFYStart, $inputFYEnd);

/* =========================================================
   งวดที่เลือก
========================================================= */
$ref_period  = trim((string)($_GET['ref_period'] ?? $_POST['ref_period'] ?? ''));   // MONTHLY: YYYY-MM
$fy_selected = (int)($_GET['fy'] ?? $_POST['fy'] ?? $fyInput);                      // H6/H12: FY (พ.ศ.)
$eval_round  = strtoupper(trim((string)($_GET['round'] ?? $_POST['round'] ?? ''))); // H6: HALF/FULL

// ✅ LOCK: H6/H12 เลือกปีเก่าไม่ได้ (ใช้ FY สำหรับการกรอก)
if ($tracking === 'H6' || $tracking === 'H12') {
  $fy_selected = $fyInput;
}

// ✅ default & validate MONTHLY
if ($tracking === 'MONTHLY') {
  if (!preg_match('/^\d{4}-\d{2}$/', $ref_period) || !isset($monthlyOptions[$ref_period])) {
    $ref_period = $defaultMonthly;
  }
}

if ($tracking === 'H6') {
  if ($eval_round !== 'HALF' && $eval_round !== 'FULL') $eval_round = 'HALF';
}
if ($tracking === 'H12') {
  $eval_round = 'FULL';
}

/* =========================================================
   ✅ H6 round windows + auto switch round
========================================================= */
$halfStart = null; $halfEnd = null;
$fullStart = null; $fullEnd = null;
$halfWindowActive = false;
$fullWindowActive = false;

if ($tracking === 'H6') {
  $halfStart = h6_half_input_window_start_dt($fyInput);
  $halfEnd   = h6_half_input_window_end_dt($fyInput);
  $fullStart = h6_full_input_window_start_dt($fyInput);
  $fullEnd   = h6_full_input_window_end_dt($fyInput);

  $halfWindowActive = is_between_inclusive($now, $halfStart, $halfEnd);
  $fullWindowActive = is_between_inclusive($now, $fullStart, $fullEnd);

  // ✅ clamp/auto-switch "รอบ" ให้ตรงกับ window
  if ($eval_round === 'HALF' && !$halfWindowActive && $fullWindowActive) {
    $eval_round = 'FULL';
  } elseif ($eval_round === 'FULL' && !$fullWindowActive && $halfWindowActive) {
    $eval_round = 'HALF';
  }
}

/* =========================================================
   คำนวณช่วงงวด
========================================================= */
$periodType = $tracking;
$ps = null; $pe = null; $pkey = '';

try {
  if ($tracking === 'MONTHLY') {
    [$ps, $pe, $pkey] = month_period($ref_period);
    if ($ps < $inputFYStart || $ps > $inputFYEnd) {
      $ref_period = $defaultMonthly;
      [$ps, $pe, $pkey] = month_period($ref_period);
    }

  } elseif ($tracking === 'H6') {
    if ($eval_round === 'HALF') {
      [$ps, $pe, $pkey] = h6_half_period($fyInput);
    } else {
      [$ps, $pe, $pkey] = full_period_fy($fyInput);
    }

  } elseif ($tracking === 'H12') {
    [$ps, $pe, $pkey] = full_period_fy($fyInput);
  }

} catch (Throwable $e) {
  if ($tracking === 'MONTHLY') {
    $ref_period = $defaultMonthly;
    [$ps, $pe, $pkey] = month_period($ref_period);
  } elseif ($tracking === 'H6') {
    if ($fullWindowActive) {
      $eval_round = 'FULL';
      [$ps, $pe, $pkey] = full_period_fy($fyInput);
    } else {
      $eval_round = 'HALF';
      [$ps, $pe, $pkey] = h6_half_period($fyInput);
    }
  } elseif ($tracking === 'H12') {
    [$ps, $pe, $pkey] = full_period_fy($fyInput);
    $eval_round = 'FULL';
  }
}

// ปีงบของงวดที่เปิดดู
$selectedFY = $fyInput;
if ($tracking === 'MONTHLY' && $ps instanceof DateTime) {
  $selectedFY = fy_th_from_date($ps);
} elseif ($tracking === 'H6' || $tracking === 'H12') {
  $selectedFY = $fyInput;
} elseif ($tracking === 'REALTIME') {
  $selectedFY = $fyNormal;
}

// ✅ resolve ชื่อ KPI ตามปีงบของงวดที่เปิดดู/กรอก
[$kpiShowName, $kpiNameTagClass, $kpiNameTagText] = kpi_name_by_fy($pdo, $kpiId, $deptId, $selectedFY);
$kpiBaseName = (string)($selected['kpi_name'] ?? '');
if ($kpiShowName === '') $kpiShowName = $kpiBaseName;

// ✅ สิทธิ์เขียนระดับปีงบ
$canWrite = ($tracking === 'REALTIME')
  ? ($selectedFY === $fyNormal)
  : ($selectedFY === $fyInput);

// ✅ สิทธิ์เขียนระดับ "รอบ" (H6)
$roundCanWrite = $canWrite;
if ($tracking === 'H6') {
  if ($eval_round === 'HALF') {
    $roundCanWrite = $canWrite && $halfWindowActive;
  } else {
    $roundCanWrite = $canWrite && $fullWindowActive;
  }
}

/* =========================================================
   LOAD entry เดิมของงวดนี้ เพื่อ prefill
========================================================= */
$entryIdExisting = 0;
$prefill = [];
$existingResults = [];

if ($tracking !== 'REALTIME') {
  $find = $pdo->prepare("
    SELECT id
    FROM kpi_entries
    WHERE kpi_id=? AND period_type=? AND period_start=? AND period_end=?
    LIMIT 1
  ");
  $find->execute([$kpiId, $periodType, $ps->format('Y-m-d'), $pe->format('Y-m-d')]);
  $entryIdExisting = (int)($find->fetchColumn() ?: 0);

  if ($entryIdExisting > 0) {
    $pv = $pdo->prepare("SELECT threshold_key, value FROM kpi_entry_values WHERE entry_id=?");
    $pv->execute([$entryIdExisting]);
    while ($r = $pv->fetch(PDO::FETCH_ASSOC)) {
      $k = (string)($r['threshold_key'] ?? '');
      if ($k !== '') $prefill[$k] = (string)$r['value'];
    }

    $rs = $pdo->prepare("SELECT threshold_key, is_pass FROM kpi_entry_threshold_results WHERE entry_id=?");
    $rs->execute([$entryIdExisting]);
    while ($r = $rs->fetch(PDO::FETCH_ASSOC)) {
      $k = (string)($r['threshold_key'] ?? '');
      if ($k !== '') $existingResults[$k] = (int)$r['is_pass'];
    }
  }
}

/* =========================================================
   POST actions
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = (string)($_POST['action'] ?? '');

  // ===== SAVE SUMMARY =====
  if ($action === 'save_summary') {
    if ($tracking === 'REALTIME') {
      flash_set('danger','KPI แบบ Real-time ต้องบันทึกเป็นเหตุการณ์');
      redirect('staff_kpi_entry.php?kpi_id='.$kpiId);
    }

    if ($tracking === 'MONTHLY') {
      if (!preg_match('/^\d{4}-\d{2}$/', $ref_period) || !isset($monthlyOptions[$ref_period])) {
        flash_set('danger','เดือนไม่ถูกต้อง หรืออยู่นอกปีงบปัจจุบัน (ตามช่วงกรอก)');
        redirect('staff_kpi_entry.php?kpi_id='.$kpiId.'&ref_period='.urlencode($defaultMonthly));
      }
      if (!($ps instanceof DateTime) || $ps < $inputFYStart || $ps > $inputFYEnd) {
        flash_set('danger','ไม่อนุญาตให้บันทึกนอกปีงบปัจจุบัน (ตามช่วงกรอก)');
        redirect('staff_kpi_entry.php?kpi_id='.$kpiId.'&ref_period='.urlencode($defaultMonthly));
      }
    }

    // ✅ กันบันทึกย้อนหลัง/นอกช่วงที่เปิดให้กรอก
    if ($tracking === 'H6') {
      if (!$roundCanWrite) {
        if ($eval_round === 'HALF') {
          $msg = ($fyInput === 2569)
            ? 'ไม่อนุญาตให้บันทึกรอบครึ่งปีงบ  นอกช่วง 1 ก.พ. – 20 ต.ค. ของปีงบที่เปิดให้กรอก'
            : 'ไม่อนุญาตให้บันทึกรอบครึ่งปีงบ นอกช่วง 1 ก.พ. – 20 มี.ค. ของปีงบที่เปิดให้กรอก';
          flash_set('danger', $msg);
        } else {
          flash_set('danger','ไม่อนุญาตให้บันทึกรอบปีงบ นอกช่วง 1 ก.ย. – 20 ต.ค. ของปีงบที่เปิดให้กรอก');
        }
        redirect('staff_kpi_entry.php?kpi_id='.$kpiId.'&fy='.$fyInput.'&round='.$eval_round);
      }
    } else {
      if (!$canWrite) {
        flash_set('danger','ไม่อนุญาตให้บันทึก/แก้ไขย้อนหลัง (กรอกได้เฉพาะปีงบที่เปิดให้กรอกเท่านั้น)');
        if ($tracking === 'MONTHLY') {
          redirect('staff_kpi_entry.php?kpi_id='.$kpiId.'&ref_period='.urlencode($ref_period));
        } elseif ($tracking === 'H12') {
          redirect('staff_kpi_entry.php?kpi_id='.$kpiId.'&fy='.$fyInput);
        } else {
          redirect('staff_kpi_entry.php?kpi_id='.$kpiId);
        }
      }
    }

    $values = $_POST['values'] ?? [];
    if (!is_array($values)) $values = [];

    $clean = [];
    foreach ($values as $tkey => $v) {
      $tkey = trim((string)$tkey);
      $v = trim((string)$v);
      if ($tkey === '' || $v === '') continue;
      if (!is_numeric($v)) {
        flash_set('danger','ค่าที่กรอกต้องเป็นตัวเลข');
        redirect('staff_kpi_entry.php?kpi_id='.$kpiId);
      }
      $clean[$tkey] = (float)$v;
    }
    if (!$clean) {
      flash_set('danger','ต้องกรอกอย่างน้อย 1 เกณฑ์');
      redirect('staff_kpi_entry.php?kpi_id='.$kpiId);
    }

    $clean2 = [];
    foreach ($clean as $tkey => $val) {
      if (isset($thByKey[$tkey])) $clean2[$tkey] = $val;
    }
    if (!$clean2) {
      flash_set('danger','เกณฑ์ที่กรอกไม่ถูกต้อง (ไม่พบใน KPI นี้)');
      redirect('staff_kpi_entry.php?kpi_id='.$kpiId);
    }

    $useHalf = false;
    if ($periodType === 'MONTHLY') $useHalf = is_half_month($ps);
    if ($periodType === 'H6') $useHalf = ($eval_round === 'HALF');
    if ($periodType === 'H12') $useHalf = false;

    try {
      $pdo->beginTransaction();

      $find = $pdo->prepare("
        SELECT id
        FROM kpi_entries
        WHERE kpi_id=? AND period_type=? AND period_start=? AND period_end=?
        LIMIT 1
      ");
      $find->execute([$kpiId, $periodType, $ps->format('Y-m-d'), $pe->format('Y-m-d')]);
      $entryId = (int)($find->fetchColumn() ?: 0);

      $placeholder = 0.0000;

      if ($entryId > 0) {
        $pdo->prepare("
          UPDATE kpi_entries
          SET value=?, period_key=?, updated_at=NOW()
          WHERE id=? LIMIT 1
        ")->execute([$placeholder, $pkey, $entryId]);
      } else {
        $pdo->prepare("
          INSERT INTO kpi_entries
            (kpi_id, period_type, period_start, period_end, value, created_by, period_key, created_at, updated_at)
          VALUES
            (?,?,?,?,?,?,?,NOW(),NOW())
        ")->execute([$kpiId, $periodType, $ps->format('Y-m-d'), $pe->format('Y-m-d'), $placeholder, $userId, $pkey]);
        $entryId = (int)$pdo->lastInsertId();
      }

      $pdo->prepare("DELETE FROM kpi_entry_values WHERE entry_id=?")->execute([$entryId]);
      $pdo->prepare("DELETE FROM kpi_entry_threshold_results WHERE entry_id=?")->execute([$entryId]);

      $insVal = $pdo->prepare("
        INSERT INTO kpi_entry_values (entry_id, threshold_id, threshold_key, value, created_at, updated_at)
        VALUES (?,?,?,?,NOW(),NOW())
      ");
      $insRes = $pdo->prepare("
        INSERT INTO kpi_entry_threshold_results (entry_id, threshold_id, threshold_key, is_pass, created_at)
        VALUES (?,?,?,?,NOW())
      ");

      foreach ($clean2 as $tkey => $val) {
        $th = $thByKey[$tkey];
        $tid = (int)$th['id'];

        $insVal->execute([$entryId, $tid, $tkey, $val]);

        $op = (string)$th['pass_operator'];
        if (!is_valid_operator($op)) continue;

        $passVal = $useHalf ? $th['half_value'] : $th['full_value'];
        if ($passVal === null || $passVal === '') continue;

        $isPass = op_compare((float)$val, $op, (float)$passVal) ? 1 : 0;
        $insRes->execute([$entryId, $tid, $tkey, $isPass]);
      }

      $pdo->commit();
      flash_set('success','บันทึกผล KPI แล้ว');

      if ($tracking === 'MONTHLY') {
        redirect('staff_kpi_entry.php?kpi_id='.$kpiId.'&ref_period='.urlencode($ref_period));
      } elseif ($tracking === 'H6') {
        redirect('staff_kpi_entry.php?kpi_id='.$kpiId.'&fy='.$fyInput.'&round='.$eval_round);
      } else {
        redirect('staff_kpi_entry.php?kpi_id='.$kpiId.'&fy='.$fyInput);
      }

    } catch (Throwable $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      flash_set('danger','บันทึกไม่สำเร็จ: '.$e->getMessage());
      redirect('staff_kpi_entry.php?kpi_id='.$kpiId);
    }
  }

  // ===== REALTIME: add_event =====
  if ($action === 'add_event') {
    if ($tracking !== 'REALTIME') {
      flash_set('danger','KPI นี้ไม่ใช่ Real-time');
      redirect('staff_kpi_entry.php?kpi_id='.$kpiId);
    }

    $thresholdId = (int)($_POST['threshold_id'] ?? 0);
    $dtStr = trim((string)($_POST['event_datetime'] ?? ''));
    $valStr = trim((string)($_POST['event_value'] ?? '1'));
    $detail = trim((string)($_POST['detail'] ?? ''));

    if ($thresholdId <= 0) {
      flash_set('danger','กรุณาเลือกเกณฑ์ของเหตุการณ์');
      redirect('staff_kpi_entry.php?kpi_id='.$kpiId);
    }

    $chk = $pdo->prepare("SELECT id, threshold_key FROM kpi_thresholds WHERE id=? AND kpi_id=? AND is_active=1 LIMIT 1");
    $chk->execute([$thresholdId, $kpiId]);
    $thRow = $chk->fetch(PDO::FETCH_ASSOC);
    if (!$thRow) {
      flash_set('danger','เกณฑ์ไม่ถูกต้อง');
      redirect('staff_kpi_entry.php?kpi_id='.$kpiId);
    }
    $tkey = (string)($thRow['threshold_key'] ?? '');

    if ($dtStr === '') { flash_set('danger','กรุณาเลือกวันเวลาเหตุการณ์'); redirect('staff_kpi_entry.php?kpi_id='.$kpiId); }
    if ($valStr === '' || !is_numeric($valStr)) { flash_set('danger','จำนวนต้องเป็นตัวเลข'); redirect('staff_kpi_entry.php?kpi_id='.$kpiId); }

    try { $dt = new DateTime($dtStr); }
    catch (Throwable $e) { flash_set('danger','วันเวลาไม่ถูกต้อง'); redirect('staff_kpi_entry.php?kpi_id='.$kpiId); }

    // ✅ REALTIME ใช้ FY ปกติ
    if ($dt < $normalFYStart || $dt > $normalFYEnd) {
      flash_set('danger','ไม่อนุญาตให้บันทึกย้อนหลัง (บันทึกได้เฉพาะเหตุการณ์ในปีงบปัจจุบันเท่านั้น)');
      redirect('staff_kpi_entry.php?kpi_id='.$kpiId);
    }

    $val = (float)$valStr;
    $monthKey = $dt->format('Y-m');

    try {
      $pdo->beginTransaction();

      $pdo->prepare("
        INSERT INTO kpi_realtime_events (kpi_id, threshold_id, threshold_key, event_datetime, value, detail, created_by, created_at)
        VALUES (?,?,?,?,?,?,?,NOW())
      ")->execute([$kpiId, $thresholdId, ($tkey===''?null:$tkey), $dt->format('Y-m-d H:i:s'), $val, ($detail===''?null:$detail), $userId]);

      $pdo->prepare("
        INSERT INTO kpi_realtime_monthly_summary (kpi_id, threshold_id, threshold_key, month_key, sum_value, event_count, updated_at)
        VALUES (?, ?, ?, ?, ?, 1, NOW())
        ON DUPLICATE KEY UPDATE
          sum_value = sum_value + VALUES(sum_value),
          event_count = event_count + 1,
          updated_at = NOW()
      ")->execute([$kpiId, $thresholdId, ($tkey===''?'' : $tkey), $monthKey, $val]);

      $pdo->commit();
      flash_set('success','บันทึกเหตุการณ์แล้ว');
      redirect('staff_kpi_entry.php?kpi_id='.$kpiId);

    } catch (Throwable $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      flash_set('danger','บันทึกไม่สำเร็จ: '.$e->getMessage());
      redirect('staff_kpi_entry.php?kpi_id='.$kpiId);
    }
  }

  flash_set('danger','คำสั่งไม่ถูกต้อง');
  redirect('staff_kpi_entry.php?kpi_id='.$kpiId);
}

/* =========================================================
   REALTIME view data
========================================================= */
$recentEvents = [];
$recentSummary = [];
if ($tracking === 'REALTIME') {
  $ev = $pdo->prepare("
    SELECT e.event_datetime, e.value, e.detail, t.threshold_name
    FROM kpi_realtime_events e
    JOIN kpi_thresholds t
      ON t.kpi_id = e.kpi_id
     AND t.threshold_key = e.threshold_key
    WHERE e.kpi_id=?
      AND e.event_datetime BETWEEN ? AND ?
    ORDER BY e.event_datetime DESC
    LIMIT 12
  ");
  try {
    $ev->execute([
      $kpiId,
      $normalFYStart->format('Y-m-d H:i:s'),
      $normalFYEnd->format('Y-m-d H:i:s'),
    ]);
    $recentEvents = $ev->fetchAll(PDO::FETCH_ASSOC);
  } catch (Throwable $e) {
    $ev2 = $pdo->prepare("
      SELECT e.event_datetime, e.value, e.detail, t.threshold_name
      FROM kpi_realtime_events e
      JOIN kpi_thresholds t ON t.id = e.threshold_id
      WHERE e.kpi_id=?
        AND e.event_datetime BETWEEN ? AND ?
      ORDER BY e.event_datetime DESC
      LIMIT 12
    ");
    $ev2->execute([
      $kpiId,
      $normalFYStart->format('Y-m-d H:i:s'),
      $normalFYEnd->format('Y-m-d H:i:s'),
    ]);
    $recentEvents = $ev2->fetchAll(PDO::FETCH_ASSOC);
  }

  $fyStartYm = $normalFYStart->format('Y-m');
  $fyEndYm   = $normalFYEnd->format('Y-m');

  $sm = $pdo->prepare("
    SELECT s.month_key, s.sum_value, s.event_count, s.updated_at, s.threshold_id, t.threshold_name
    FROM kpi_realtime_monthly_summary s
    JOIN kpi_thresholds t
      ON t.kpi_id = s.kpi_id
     AND t.threshold_key = s.threshold_key
    WHERE s.kpi_id=?
      AND s.month_key BETWEEN ? AND ?
    ORDER BY s.month_key DESC, s.threshold_id ASC
  ");
  try {
    $sm->execute([$kpiId, $fyStartYm, $fyEndYm]);
    $recentSummary = $sm->fetchAll(PDO::FETCH_ASSOC);
  } catch (Throwable $e) {
    $sm2 = $pdo->prepare("
      SELECT s.month_key, s.sum_value, s.event_count, s.updated_at, s.threshold_id, t.threshold_name
      FROM kpi_realtime_monthly_summary s
      JOIN kpi_thresholds t ON t.id = s.threshold_id
      WHERE s.kpi_id=?
        AND s.month_key BETWEEN ? AND ?
      ORDER BY s.month_key DESC, s.threshold_id ASC
    ");
    $sm2->execute([$kpiId, $fyStartYm, $fyEndYm]);
    $recentSummary = $sm2->fetchAll(PDO::FETCH_ASSOC);
  }
}

/* =========================================================
   เหตุการณ์ล่าสุด (non realtime)
========================================================= */
$recentActivity = [];
if ($tracking !== 'REALTIME') {
  $q = $pdo->prepare("
    SELECT
      e.updated_at,
      e.period_type,
      e.period_key,
      t.threshold_name,
      v.value,
      e.period_start,
      e.period_end
    FROM kpi_entry_values v
    JOIN kpi_entries e ON e.id = v.entry_id
    JOIN kpi_thresholds t
      ON t.kpi_id = e.kpi_id
     AND t.threshold_key = v.threshold_key
    WHERE e.kpi_id = ?
      AND (
        (e.period_start BETWEEN ? AND ?)
        OR (e.period_end   BETWEEN ? AND ?)
      )
    ORDER BY e.updated_at DESC, e.id DESC, t.id ASC
    LIMIT 12
  ");
  $q->execute([
    $kpiId,
    $inputFYStart->format('Y-m-d'), $inputFYEnd->format('Y-m-d'),
    $inputFYStart->format('Y-m-d'), $inputFYEnd->format('Y-m-d'),
  ]);

  while ($r = $q->fetch(PDO::FETCH_ASSOC)) {
    $recentActivity[] = [
      'dt' => (string)$r['updated_at'],
      'threshold_name' => (string)$r['threshold_name'],
      'value' => (string)$r['value'],
      'detail' => period_key_label((string)$r['period_type'], (string)$r['period_key']),
    ];
  }
}

/* =========================================================
   สถานะ “กรอกครบ”
========================================================= */
$needCount = count($thresholds);
$filledCount = 0;
if ($tracking !== 'REALTIME' && $entryIdExisting > 0) {
  $q = $pdo->prepare("SELECT COUNT(*) FROM kpi_entry_values WHERE entry_id=?");
  $q->execute([$entryIdExisting]);
  $filledCount = (int)$q->fetchColumn();
}
$isComplete = ($tracking !== 'REALTIME' && $entryIdExisting > 0 && $filledCount >= $needCount);
$missingCount = max(0, $needCount - $filledCount);

function period_label(string $tracking, string $ref_period, int $fy, string $round): string {
  if ($tracking === 'MONTHLY') {
    return 'งวด: เดือน ' . th_month_label($ref_period) . ' (ปีงบที่เปิดให้กรอกเท่านั้น)';
  }
  if ($tracking === 'H6') {
    if ($round === 'HALF') {
      $r = ($fy === 2569) ? 'รอบครึ่งปีงบ(1 ก.พ.–20 ต.ค.)' : 'รอบครึ่งปีงบ (1 ก.พ.–20 มี.ค.)';
    } else {
      $r = 'รอบปีงบ (1 ก.ย.–20 ต.ค.)';
    }
    return 'งวด: ปีงบ ' . $fy . ' • ' . $r . ' (ปีงบที่เปิดให้กรอกเท่านั้น)';
  }
  if ($tracking === 'H12') return 'งวด: ปีงบ ' . $fy . ' (ต.ค.–ก.ย.) (ปีงบที่เปิดให้กรอกเท่านั้น)';
  return '';
}

function target_value_for_row(array $th, string $tracking, DateTime $ps, string $round): array {
  if ($tracking === 'MONTHLY') {
    $useHalf = is_half_month($ps);
    return [$useHalf ? 'เป้าครึ่งปี' : 'เป้าปีงบ', $useHalf ? ($th['half_value'] ?? null) : ($th['full_value'] ?? null)];
  }
  if ($tracking === 'H6') {
    $useHalf = ($round === 'HALF');
    return [$useHalf ? 'เป้ารอบครึ่งปีงบ' : 'เป้ารอบครึ่งปีงบ', $useHalf ? ($th['half_value'] ?? null) : ($th['full_value'] ?? null)];
  }
  return ['เป้าปีงบ', $th['full_value'] ?? null];
}

?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Staff • บันทึกผล KPI</title>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;600;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <style>
    /* ====== ปรับน้ำหนักตัวอักษรให้บางลง/สม่ำเสมอ ====== */
    .kpi-title-big{ font-size:20px; font-weight:600; line-height:1.2; margin:0; }
    .kpi-meta{ font-size:16px; margin-top:6px; color:#4b5563; font-weight:400; }

    .pill{
      display:inline-flex; align-items:center; gap:8px;
      padding:6px 10px; border-radius:999px;
      font-weight:600; font-size:13px;
      border:1px solid var(--line); background:#fff;
    }
    .pill.pass{ border-color:#b7e4c7; background:#ecfdf3; color:#14532d; }
    .pill.warn{ border-color:#fde68a; background:#fffbeb; color:#92400e; }
    .pill.fail{ border-color:#fecaca; background:#fef2f2; color:#991b1b; }

    .group-row td{
      background:#f3faf5;
      font-weight:600;
      color:#0f3d1a;
      border-top:2px solid rgba(47,107,0,.18);
    }

    /* ให้ข้อความหัวข้อ/ข้อความอธิบายบาลานซ์ */
    .kpi-label{ font-weight:600; }
    .kpi-sub{ font-weight:400; }
    b, strong{ font-weight:600; }

    .period-form{
      display:grid;
      grid-template-columns: minmax(260px, 1fr) minmax(260px, 1fr) auto;
      gap:10px;
      align-items:start;
    }
    .period-field{
      display:flex;
      flex-direction:column;
      min-width:0;
    }
    .period-field .kpi-sub{
      margin-top:6px;
      line-height:1.25;
    }
    .period-actions{
      display:flex;
      align-items:flex-start;
      justify-content:flex-end;
      padding-top:22px;
    }
    .period-actions .btn{
      width:auto !important;
      height:40px;
      white-space:nowrap;
    }
    @media (max-width: 720px){
      .period-form{ grid-template-columns: 1fr; }
      .period-actions{ padding-top:0; justify-content:stretch; }
      .period-actions .btn{ width:100% !important; }
    }

    /* ✅ tag แหล่งชื่อ KPI */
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
      vertical-align:middle;
    }
    .tag.blue{background:rgba(59,130,246,.10); color:#1d4ed8;}
    .tag.gray{background:rgba(0,0,0,.06); color:#374151;}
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
        <h1 class="card-title">บันทึกผล KPI</h1>
        <div class="kpi-sub">เข้าหน้านี้จาก “ตารางสถานะ” เพื่อกรอก KPI ที่เลือกเท่านั้น</div>

        <div class="kpi-sub" style="margin-top:4px;">
          <?php if ($tracking === 'REALTIME'): ?>
            ปีงบ (ตามปกติ): <b><?= (int)$fyNormal ?></b>
          <?php else: ?>
            ปีงบที่เปิดให้กรอก: <b><?= (int)$fyInput ?></b>
            <?php if ((int)$now->format('n') === 10 && (int)$now->format('j') <= 20): ?>
              • <span style="color:#92400e;font-weight:600;">(ช่วง 1–20 ต.ค. ยังให้กรอกปีงบเดิม)</span>
            <?php endif; ?>
          <?php endif; ?>

          <?php if (!empty($_GET['mock_date'])): ?>
            • <span style="color:#991b1b;font-weight:600;">TEST mock_date=<?= h((string)$_GET['mock_date']) ?></span>
          <?php endif; ?>
        </div>
      </div>

      <a class="btn secondary" style="width:auto;" href="staff_kpis.php">← กลับตารางสถานะ</a>
    </div>

    <div class="card-body" style="display:grid; gap:14px;">

      <div class="kpi-tile">
        <div class="kpi-title-big">
          <?= h($kpiShowName) ?>
          <span class="<?= h($kpiNameTagClass) ?>"><?= h($kpiNameTagText) ?></span>
        </div>

        <div class="kpi-meta">
          หน่วย: <b><?= h((string)$selected['unit']) ?></b>
          • ประเภทติดตาม: <b><?= h((string)$selected['tracking_type']) ?></b>
          <?php if ($tracking !== 'REALTIME'): ?>
            • <b><?= h(period_label($tracking, $ref_period, $fyInput, $eval_round)) ?></b>
          <?php endif; ?>
          <?php if ($kpiBaseName !== '' && $kpiBaseName !== $kpiShowName): ?>
            <div class="kpi-sub" style="margin-top:6px; color:#6b7280;">
              ชื่อฐาน: <?= h($kpiBaseName) ?>
            </div>
          <?php endif; ?>
        </div>

        <?php if ($tracking === 'REALTIME'): ?>
          <div class="kpi-sub" style="margin-top:8px; color:#b42318; font-weight:600;">
            * Real-time: บันทึก/แสดง “เหตุการณ์ล่าสุด” และ “สรุปรายเดือน” เฉพาะภายในปีงบปัจจุบันเท่านั้น (ต.ค.–ก.ย.)
          </div>
        <?php else: ?>
          <?php if (!$canWrite): ?>
            <div class="kpi-sub" style="margin-top:8px; color:#b42318; font-weight:600;">
              * โหมดอ่านอย่างเดียว: ตอนนี้ไม่ได้อยู่ในปีงบที่เปิดให้กรอก
            </div>
          <?php else: ?>
            <div class="kpi-sub" style="margin-top:8px; color:#065f46; font-weight:600;">
              * MONTHLY/H6/H12: กรอกปีงบเดิมได้ถึง 20 ต.ค. และปีงบใหม่เริ่มกรอกหลัง 21 ต.ค.
            </div>

            <?php if ($tracking === 'H6'): ?>
              <div class="kpi-sub" style="margin-top:6px; color:#1f2937; font-weight:600;">
                * H6 :
                รอบครึ่งปีงบ เปิดกรอก <?= h(th_datetime_label($halfStart?->format('Y-m-d H:i:s'), false)) ?> – <?= h(th_datetime_label($halfEnd?->format('Y-m-d H:i:s'), false)) ?>
                • รอบปีงบ เปิดกรอก <?= h(th_datetime_label($fullStart?->format('Y-m-d H:i:s'), false)) ?> – <?= h(th_datetime_label($fullEnd?->format('Y-m-d H:i:s'), false)) ?>
              </div>
            <?php endif; ?>
          <?php endif; ?>
        <?php endif; ?>
      </div>

      <?php if ($tracking === 'REALTIME'): ?>

        <!-- (ส่วน REALTIME เหมือนเดิม) -->
        <div class="kpi-tile">
          <div class="kpi-label" style="color:#16553d;">บันทึกเหตุการณ์ (Real-time)</div>

          <form method="post" style="margin-top:10px; display:grid; gap:12px; max-width:820px;">
            <input type="hidden" name="action" value="add_event">
            <input type="hidden" name="kpi_id" value="<?= (int)$kpiId ?>">

            <div class="form-row">
              <div>
                <div class="kpi-label">เกณฑ์ (ประเภทเหตุการณ์)</div>
                <select class="select" name="threshold_id" required>
                  <option value="">-- เลือกเกณฑ์ --</option>
                  <?php foreach($thresholds as $th): ?>
                    <option value="<?= (int)$th['id'] ?>"><?= h((string)$th['threshold_name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div>
                <div class="kpi-label">วันเวลาเกิดเหตุ</div>
                <input class="input" type="datetime-local" name="event_datetime" required>
                <div class="kpi-sub">บันทึกได้เฉพาะช่วงปีงบปัจจุบันเท่านั้น</div>
              </div>
            </div>

            <div class="form-row">
              <div>
                <div class="kpi-label">จำนวน (ครั้ง)</div>
                <input class="input" type="number" step="1" min="1" name="event_value" value="1" required>
              </div>
              <div></div>
            </div>

            <div>
              <div class="kpi-label">รายละเอียด (ไม่บังคับ)</div>
              <textarea class="input" name="detail" rows="3"></textarea>
            </div>

            <button class="btn" type="submit" style="width:auto;">บันทึกเหตุการณ์</button>
            <div class="kpi-sub">* Summary จะถูกสะสมเป็นรายเดือนเพื่อไปแสดงใน Dashboard</div>
          </form>
        </div>

        <div class="kpi-tile">
          <div class="kpi-label" style="color:#16553d;">สรุปรายเดือน (แยกตามเกณฑ์)</div>
          <div class="kpi-sub">แสดงเป็น “กลุ่มเดือน” และเรียงเกณฑ์ตามลำดับเดิมของเกณฑ์ (threshold_id ASC)</div>

          <?php if (!$recentSummary): ?>
            <div class="kpi-sub" style="margin-top:8px;">ยังไม่มีข้อมูลสรุปรายเดือนในปีงบปัจจุบัน</div>
          <?php else: ?>
            <div style="overflow:auto;margin-top:10px;">
              <table class="table" style="min-width:980px;">
                <thead>
                  <tr>
                    <th style="width:180px;">เดือน (พ.ศ.)</th>
                    <th>เกณฑ์</th>
                    <th style="width:140px;">ผลรวม</th>
                    <th style="width:130px;">จำนวนเหตุ</th>
                    <th style="width:240px;">อัปเดต (พ.ศ.)</th>
                  </tr>
                </thead>
                <tbody>
                  <?php
                    $curMonth = null;
                    foreach ($recentSummary as $r):
                      $mk = (string)($r['month_key'] ?? '');
                      if ($mk !== $curMonth):
                        $curMonth = $mk;
                  ?>
                    <tr class="group-row">
                      <td colspan="5">เดือน <?= h(th_month_label($curMonth)) ?></td>
                    </tr>
                  <?php endif; ?>

                    <tr>
                      <td style="font-weight:600;"><?= h(th_month_label($mk)) ?></td>
                      <td><?= h((string)($r['threshold_name'] ?? '')) ?></td>
                      <td><?= h((string)($r['sum_value'] ?? '0')) ?></td>
                      <td><?= h((string)($r['event_count'] ?? '0')) ?></td>
                      <td><?= h(th_datetime_label((string)($r['updated_at'] ?? ''), true)) ?></td>
                    </tr>

                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>

      <?php else: ?>

        <?php
          // ✅ เงื่อนไขเปิดกรอกจริง สำหรับฟอร์มนี้ (H6 ใช้ round window)
          $writeOk = ($tracking === 'H6') ? $roundCanWrite : $canWrite;
        ?>

        <div class="kpi-tile">
          <div class="form-row" style="align-items:center;">
            <div>
              <div class="kpi-label" style="color:#16553d;">เลือกงวดที่ต้องการดู/กรอก</div>
              <div class="kpi-sub"><?= h(period_label($tracking, $ref_period, $fyInput, $eval_round)) ?></div>

              <?php if ($tracking === 'H6' && !$roundCanWrite): ?>
                <div class="kpi-sub" style="margin-top:6px;color:#b42318;font-weight:600;">
                  * โหมดอ่านอย่างเดียว: รอบนี้อยู่นอกช่วงที่เปิดกรอก
                </div>
              <?php endif; ?>
            </div>

            <div style="display:flex; gap:8px; flex-wrap:wrap; justify-content:flex-end;">
              <?php if ($entryIdExisting > 0): ?>
                <?php if ($isComplete): ?>
                  <span class="pill pass">กรอกครบแล้ว</span>
                <?php else: ?>
                  <span class="pill warn">ยังไม่ครบ (ขาด <?= (int)$missingCount ?> เกณฑ์)</span>
                <?php endif; ?>
              <?php else: ?>
                <span class="pill fail">ยังไม่เคยบันทึกงวดนี้</span>
              <?php endif; ?>

              <?php if (!$writeOk): ?>
                <span class="pill fail">โหมดอ่านอย่างเดียว</span>
              <?php endif; ?>
            </div>
          </div>

          <form method="get" id="periodForm" class="period-form" style="margin-top:10px;">
            <input type="hidden" name="kpi_id" value="<?= (int)$kpiId ?>">

            <?php if ($tracking === 'MONTHLY'): ?>
              <div class="period-field">
                <div class="kpi-label">เดือน (ปีงบที่เปิดให้กรอกเท่านั้น)</div>
                <select class="select" id="ref_period" name="ref_period" required>
                  <?php foreach ($monthlyOptions as $ym => $label): ?>
                    <option value="<?= h($ym) ?>" <?= ($ym === $ref_period ? 'selected' : '') ?>><?= h($label) ?></option>
                  <?php endforeach; ?>
                </select>
                <div class="kpi-sub">เลือกได้เฉพาะ ต.ค.–ก.ย. ของปีงบที่เปิดให้กรอก (อนุญาตเดือนอนาคตในปีงบนี้)</div>
              </div>
              <div class="period-field"></div>

            <?php elseif ($tracking === 'H6'): ?>
              <input type="hidden" name="fy" value="<?= (int)$fyInput ?>">

              <div class="period-field">
                <div class="kpi-label">ปีงบ (พ.ศ.)</div>
                <input class="input" value="<?= (int)$fyInput ?>" disabled>
                <div class="kpi-sub">ล็อกปีงบที่เปิดให้กรอกเท่านั้น</div>
              </div>

              <div class="period-field">
                <div class="kpi-label">รอบประเมิน</div>
                <select class="select" name="round" id="round">
                  <?php
                    // ✅ selectable เฉพาะ "อยู่ใน window" เท่านั้น
                    $halfSelectable = $halfWindowActive;
                    $fullSelectable = $fullWindowActive;

                    $halfLabel = ($fyInput === 2569) ? '1 ก.พ.–20 ต.ค.' : '1 ก.พ.–20 มี.ค.';
                  ?>
                  <option value="HALF"
                    <?= ($eval_round==='HALF'?'selected':'') ?>
                    <?= $halfSelectable ? '' : 'disabled' ?>
                  >
                    รอบครึ่งปีงบ (<?= h($halfLabel) ?>)
                  </option>

                  <option value="FULL"
                    <?= ($eval_round==='FULL'?'selected':'') ?>
                    <?= $fullSelectable ? '' : 'disabled' ?>
                  >
                    รอบปีงบ (1 ก.ย.–20 ต.ค.)
                  </option>
                </select>

                <?php if ($eval_round === 'HALF' && !$halfSelectable): ?>
                  <div class="kpi-sub" style="color:#b42318;font-weight:600;">
                    * รอบครึ่งปีงบ เลือก/กรอกได้เฉพาะช่วง <?= h(($fyInput===2569) ? '1 ก.พ. – 20 ต.ค.' : '1 ก.พ. – 20 มี.ค.') ?>
                  </div>
                <?php elseif ($eval_round === 'FULL' && !$fullSelectable): ?>
                  <div class="kpi-sub" style="color:#b42318;font-weight:600;">
                    * รอบปีงบ เลือก/กรอกได้เฉพาะช่วง 1 ก.ย. – 20 ต.ค.
                  </div>
                <?php else: ?>
                  <div class="kpi-sub">
                    <?php if ($eval_round === 'HALF'): ?>
                      รอบครึ่งปีงบ เปิดกรอก <?= h(($fyInput===2569) ? '1 ก.พ. – 20 ต.ค.' : '1 ก.พ. – 20 มี.ค.') ?>
                    <?php else: ?>
                      รอบปีงบ เปิดกรอก 1 ก.ย. – 20 ต.ค.
                    <?php endif; ?>
                  </div>
                <?php endif; ?>
              </div>

            <?php else: /* H12 */ ?>
              <input type="hidden" name="fy" value="<?= (int)$fyInput ?>">

              <div class="period-field">
                <div class="kpi-label">ปีงบ (พ.ศ.)</div>
                <input class="input" value="<?= (int)$fyInput ?>" disabled>
                <div class="kpi-sub">ล็อกปีงบที่เปิดให้กรอกเท่านั้น</div>
              </div>
              <div class="period-field"></div>
            <?php endif; ?>

            <div class="period-actions">
              <button class="btn secondary" type="submit">ไปที่งวดนี้</button>
            </div>
          </form>
        </div>

        <div class="kpi-tile">
          <div class="kpi-label" style="color:#16553d;">กรอกผล (Summary)</div>
          <div class="kpi-sub">เว้นช่องได้ แต่ต้องกรอกอย่างน้อย 1 เกณฑ์ • บันทึกซ้ำงวดเดิม = ระบบแก้ไขของเดิม</div>

          <form method="post" style="margin-top:10px; display:grid; gap:12px;">
            <input type="hidden" name="action" value="save_summary">
            <input type="hidden" name="kpi_id" value="<?= (int)$kpiId ?>">

            <?php if ($tracking === 'MONTHLY'): ?>
              <input type="hidden" name="ref_period" value="<?= h($ref_period) ?>">
            <?php elseif ($tracking === 'H6'): ?>
              <input type="hidden" name="fy" value="<?= (int)$fyInput ?>">
              <input type="hidden" name="round" value="<?= h($eval_round) ?>">
            <?php else: ?>
              <input type="hidden" name="fy" value="<?= (int)$fyInput ?>">
            <?php endif; ?>

            <div style="display:grid; gap:10px;">
              <?php foreach($thresholds as $th): ?>
                <?php
                  $tkey = (string)($th['threshold_key'] ?? '');
                  [$targetLabel, $targetVal] = target_value_for_row($th, $tracking, $ps, $eval_round);
                  $op = (string)$th['pass_operator'];
                  $targetText = ($targetVal === null || $targetVal === '') ? '-' : (string)$targetVal;
                  $hasPass = ($tkey !== '' && isset($existingResults[$tkey]));
                  $pass = $hasPass ? ((int)$existingResults[$tkey] === 1) : null;
                ?>
                <div class="kpi-tile" style="padding:12px; border:1px solid var(--line); box-shadow:none;">
                  <div class="kpi-label" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                    <?= h((string)$th['threshold_name']) ?>
                    <?php if ($pass !== null): ?>
                      <span class="pill <?= $pass ? 'pass' : 'fail' ?>"><?= $pass ? 'ผ่าน' : 'ไม่ผ่าน' ?></span>
                    <?php endif; ?>
                  </div>

                  <div class="kpi-sub" style="margin-top:6px;">
                    เกณฑ์ผ่าน: <b><?= h($op) ?></b> • <?= h($targetLabel) ?>: <b><?= h($targetText) ?></b>
                  </div>

                  <div style="margin-top:10px; max-width:340px;">
                    <input
                      class="input"
                      type="number"
                      step="0.0001"
                      name="values[<?= h($tkey) ?>]"
                      value="<?= ($tkey !== '' && isset($prefill[$tkey])) ? h($prefill[$tkey]) : '' ?>"
                      placeholder="กรอกค่าของเกณฑ์นี้"
                      <?= $writeOk ? '' : 'disabled' ?>
                    >
                  </div>
                </div>
              <?php endforeach; ?>
            </div>

            <div style="display:flex; gap:10px; flex-wrap:wrap;">
              <?php if ($writeOk): ?>
                <button class="btn" type="submit" style="width:auto;">บันทึกผล</button>
              <?php else: ?>
                <span class="btn secondary" style="width:auto; opacity:.6; pointer-events:none;">บันทึกผล (ปิด)</span>
              <?php endif; ?>
              <a class="btn secondary" style="width:auto;" href="staff_kpis.php">กลับหน้าตาราง</a>
            </div>
          </form>
        </div>

        <div class="kpi-tile">
          <div class="kpi-label" style="color:#16553d;">เหตุการณ์ล่าสุด (เฉพาะปีงบที่เปิดให้กรอก)</div>
          <div class="kpi-sub">แสดง “การกรอกล่าสุด” (รายละเอียด = งวดที่บันทึก)</div>

          <?php if (!$recentActivity): ?>
            <div class="kpi-sub" style="margin-top:8px;">ยังไม่มีข้อมูลการกรอกในปีงบที่เปิดให้กรอก</div>
          <?php else: ?>
            <table class="table" style="margin-top:10px;">
              <thead>
                <tr>
                  <th style="width:220px;">วันเวลา (พ.ศ.)</th>
                  <th>เกณฑ์</th>
                  <th style="width:110px;">จำนวน</th>
                  <th>รายละเอียด</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach($recentActivity as $row): ?>
                  <tr>
                    <td><?= h(th_datetime_label((string)$row['dt'], true)) ?></td>
                    <td style="font-weight:600;"><?= h((string)$row['threshold_name']) ?></td>
                    <td><?= h((string)$row['value']) ?></td>
                    <td><?= h((string)$row['detail']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
        </div>

      <?php endif; ?>
    </div>
  </div>
</div>

<script>
(function(){
  const ref = document.getElementById('ref_period');
  if (ref) {
    ref.addEventListener('change', function(){
      const ym = ref.value; // YYYY-MM
      const url = new URL(window.location.href);
      url.searchParams.set('kpi_id', '<?= (int)$kpiId ?>');
      url.searchParams.set('ref_period', ym);
      window.location.href = url.toString();
    });
  }

  const round = document.getElementById('round');
  if (round) round.addEventListener('change', () => document.getElementById('periodForm')?.submit());
})();
</script>

</body>
</html>