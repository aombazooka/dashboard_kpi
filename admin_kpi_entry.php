<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_role(['ADMIN']);

$pdo = db();
$u = current_user();
$userId = (int)($u['id'] ?? 0);

if ($userId <= 0) { flash_set('danger','ไม่พบผู้ใช้'); redirect('logout.php'); }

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
 * ✅ FY สำหรับ "การกรอก MONTHLY/H6/H12"
 * admin ไม่โดนล็อกเวลา แต่ยังใช้ helper นี้สำหรับ default ปีงบที่เปิดหน้า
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
  $fyAD = fy_ad_from_th($fyThai);
  $start = new DateTime(sprintf('%04d-10-01 00:00:00', $fyAD - 1));
  $end = new DateTime(sprintf('%04d-02-01 00:00:00', $fyAD));
  $end = $end->modify('last day of this month')->setTime(23,59,59);
  $key = "FY{$fyThai}-HALF";
  return [$start, $end, $key];
}

function full_period_fy(int $fyThai): array {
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
    if ($kind === 'HALF') {
      if ($fyThai === 2569) return "ครึ่งปีงบ {$fyThai} (รอบครึ่งปีงบ 1: 1 ก.พ.–20 เม.ย.)";
      return "ครึ่งปีงบ {$fyThai} (รอบครึ่งปีงบ: ต.ค.–ก.พ.)";
    }
    if ($kind === 'FULL') return "ปีงบ {$fyThai} (รอบปีงบ: ต.ค.–ก.ย.)";
  }
  return $periodKey;
}

/* =========================================================
   MONTHLY options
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
   reference labels only
========================================================= */
function h6_half_input_window_start_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-02-01 00:00:00', $fyAD));
}
function h6_half_input_window_end_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  if ($fyThai === 2569) {
    return new DateTime(sprintf('%04d-04-20 23:59:59', $fyAD));
  }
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
   KPI name resolver (ตามปีงบ)
========================================================= */
function kpi_name_by_fy(PDO $pdo, int $kpiId, int $fyThai): array {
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
    WHERE k.id=?
    LIMIT 1
  ");
  $st->execute([$fyThai, $fyThai, $fyThai, $kpiId]);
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
  redirect('admin_kpis_save.php');
}

/* =========================================================
   โหลด KPI (admin เข้าถึงได้ทุกหน่วยงาน)
========================================================= */
$st = $pdo->prepare("
  SELECT k.id, k.kpi_name, k.unit, k.tracking_type, k.department_id, d.name AS department_name
  FROM kpis k
  LEFT JOIN departments d ON d.id = k.department_id
  WHERE k.id=? AND k.is_active=1
  LIMIT 1
");
$st->execute([$kpiId]);
$selected = $st->fetch(PDO::FETCH_ASSOC);
if (!$selected) {
  flash_set('danger','ไม่พบ KPI หรือ KPI นี้ไม่เปิดใช้งาน');
  redirect('admin_kpis_save.php');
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
  redirect('admin_kpis_save.php');
}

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
// $now = new DateTime('2026-04-21');
$now = new DateTime('now');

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

/* =========================================================
   งวดที่เลือก
========================================================= */
$ref_period  = trim((string)($_GET['ref_period'] ?? $_POST['ref_period'] ?? ''));
$fy_selected = (int)($_GET['fy'] ?? $_POST['fy'] ?? $fyInput);
$eval_round  = strtoupper(trim((string)($_GET['round'] ?? $_POST['round'] ?? '')));

if ($tracking === 'MONTHLY') {
  $monthlyOptions = fy_month_options($fy_selected);
  if (!$monthlyOptions) {
    $fy_selected = $fyInput;
    $monthlyOptions = fy_month_options($fy_selected);
  }
  $defaultMonthly = default_month_in_current_fy($now, ...fy_start_end_ad($fy_selected));
  if (!preg_match('/^\d{4}-\d{2}$/', $ref_period) || !isset($monthlyOptions[$ref_period])) {
    $ref_period = $defaultMonthly;
  }
} else {
  $monthlyOptions = [];
  $defaultMonthly = '';
}

if ($tracking === 'H6') {
  if ($eval_round !== 'HALF' && $eval_round !== 'FULL') $eval_round = 'HALF';
}
if ($tracking === 'H12') {
  $eval_round = 'FULL';
}

/* =========================================================
   reference windows (แสดงผลอย่างเดียว)
========================================================= */
$halfStart = null; $halfEnd = null;
$fullStart = null; $fullEnd = null;

if ($tracking === 'H6') {
  $halfStart = h6_half_input_window_start_dt($fy_selected);
  $halfEnd   = h6_half_input_window_end_dt($fy_selected);
  $fullStart = h6_full_input_window_start_dt($fy_selected);
  $fullEnd   = h6_full_input_window_end_dt($fy_selected);
}

/* =========================================================
   คำนวณช่วงงวด
========================================================= */
$periodType = $tracking;
$ps = null; $pe = null; $pkey = '';

try {
  if ($tracking === 'MONTHLY') {
    [$ps, $pe, $pkey] = month_period($ref_period);

  } elseif ($tracking === 'H6') {
    if ($eval_round === 'HALF') {
      [$ps, $pe, $pkey] = h6_half_period($fy_selected);
    } else {
      [$ps, $pe, $pkey] = full_period_fy($fy_selected);
    }

  } elseif ($tracking === 'H12') {
    [$ps, $pe, $pkey] = full_period_fy($fy_selected);
  }

} catch (Throwable $e) {
  if ($tracking === 'MONTHLY') {
    [$fyStartTmp, $fyEndTmp] = fy_start_end_ad($fy_selected);
    $defaultMonthly = default_month_in_current_fy($now, $fyStartTmp, $fyEndTmp);
    $ref_period = $defaultMonthly;
    [$ps, $pe, $pkey] = month_period($ref_period);
  } elseif ($tracking === 'H6') {
    $eval_round = 'HALF';
    [$ps, $pe, $pkey] = h6_half_period($fy_selected);
  } elseif ($tracking === 'H12') {
    [$ps, $pe, $pkey] = full_period_fy($fy_selected);
    $eval_round = 'FULL';
  }
}

$selectedFY = $fy_selected;
if ($tracking === 'MONTHLY' && $ps instanceof DateTime) {
  $selectedFY = fy_th_from_date($ps);
} elseif ($tracking === 'REALTIME') {
  $selectedFY = $fyNormal;
}

[$kpiShowName, $kpiNameTagClass, $kpiNameTagText] = kpi_name_by_fy($pdo, $kpiId, $selectedFY);
$kpiBaseName = (string)($selected['kpi_name'] ?? '');
if ($kpiShowName === '') $kpiShowName = $kpiBaseName;

/* =========================================================
   ADMIN: กรอกได้ตลอดเวลา
========================================================= */
$canWrite = true;
$roundCanWrite = true;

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

  if ($action === 'save_summary') {
    if ($tracking === 'REALTIME') {
      flash_set('danger','KPI แบบ Real-time ต้องบันทึกเป็นเหตุการณ์');
      redirect('admin_kpi_entry.php?kpi_id='.$kpiId);
    }

    if ($tracking === 'MONTHLY') {
      $fy_selected = (int)($_POST['fy'] ?? $fy_selected);
      $monthlyOptions = fy_month_options($fy_selected);
      $ref_period = trim((string)($_POST['ref_period'] ?? $ref_period));

      if (!preg_match('/^\d{4}-\d{2}$/', $ref_period) || !isset($monthlyOptions[$ref_period])) {
        flash_set('danger','เดือนไม่ถูกต้อง');
        redirect('admin_kpi_entry.php?kpi_id='.$kpiId.'&fy='.$fy_selected);
      }
      [$ps, $pe, $pkey] = month_period($ref_period);
    }

    if ($tracking === 'H6') {
      $fy_selected = (int)($_POST['fy'] ?? $fy_selected);
      $eval_round = strtoupper(trim((string)($_POST['round'] ?? $eval_round)));
      if ($eval_round !== 'HALF' && $eval_round !== 'FULL') $eval_round = 'HALF';

      if ($eval_round === 'HALF') {
        [$ps, $pe, $pkey] = h6_half_period($fy_selected);
      } else {
        [$ps, $pe, $pkey] = full_period_fy($fy_selected);
      }
    }

    if ($tracking === 'H12') {
      $fy_selected = (int)($_POST['fy'] ?? $fy_selected);
      [$ps, $pe, $pkey] = full_period_fy($fy_selected);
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
        redirect('admin_kpi_entry.php?kpi_id='.$kpiId);
      }
      $clean[$tkey] = (float)$v;
    }
    if (!$clean) {
      flash_set('danger','ต้องกรอกอย่างน้อย 1 เกณฑ์');
      redirect('admin_kpi_entry.php?kpi_id='.$kpiId);
    }

    $clean2 = [];
    foreach ($clean as $tkey => $val) {
      if (isset($thByKey[$tkey])) $clean2[$tkey] = $val;
    }
    if (!$clean2) {
      flash_set('danger','เกณฑ์ที่กรอกไม่ถูกต้อง (ไม่พบใน KPI นี้)');
      redirect('admin_kpi_entry.php?kpi_id='.$kpiId);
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
        redirect('admin_kpi_entry.php?kpi_id='.$kpiId.'&fy='.$fy_selected.'&ref_period='.urlencode($ref_period));
      } elseif ($tracking === 'H6') {
        redirect('admin_kpi_entry.php?kpi_id='.$kpiId.'&fy='.$fy_selected.'&round='.$eval_round);
      } else {
        redirect('admin_kpi_entry.php?kpi_id='.$kpiId.'&fy='.$fy_selected);
      }

    } catch (Throwable $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      flash_set('danger','บันทึกไม่สำเร็จ: '.$e->getMessage());
      redirect('admin_kpi_entry.php?kpi_id='.$kpiId);
    }
  }

  if ($action === 'add_event') {
    if ($tracking !== 'REALTIME') {
      flash_set('danger','KPI นี้ไม่ใช่ Real-time');
      redirect('admin_kpi_entry.php?kpi_id='.$kpiId);
    }

    $thresholdId = (int)($_POST['threshold_id'] ?? 0);
    $dtStr = trim((string)($_POST['event_datetime'] ?? ''));
    $valStr = trim((string)($_POST['event_value'] ?? '1'));
    $detail = trim((string)($_POST['detail'] ?? ''));

    if ($thresholdId <= 0) {
      flash_set('danger','กรุณาเลือกเกณฑ์ของเหตุการณ์');
      redirect('admin_kpi_entry.php?kpi_id='.$kpiId);
    }

    $chk = $pdo->prepare("SELECT id, threshold_key FROM kpi_thresholds WHERE id=? AND kpi_id=? AND is_active=1 LIMIT 1");
    $chk->execute([$thresholdId, $kpiId]);
    $thRow = $chk->fetch(PDO::FETCH_ASSOC);
    if (!$thRow) {
      flash_set('danger','เกณฑ์ไม่ถูกต้อง');
      redirect('admin_kpi_entry.php?kpi_id='.$kpiId);
    }
    $tkey = (string)($thRow['threshold_key'] ?? '');

    if ($dtStr === '') { flash_set('danger','กรุณาเลือกวันเวลาเหตุการณ์'); redirect('admin_kpi_entry.php?kpi_id='.$kpiId); }
    if ($valStr === '' || !is_numeric($valStr)) { flash_set('danger','จำนวนต้องเป็นตัวเลข'); redirect('admin_kpi_entry.php?kpi_id='.$kpiId); }

    try { $dt = new DateTime($dtStr); }
    catch (Throwable $e) { flash_set('danger','วันเวลาไม่ถูกต้อง'); redirect('admin_kpi_entry.php?kpi_id='.$kpiId); }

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
      redirect('admin_kpi_entry.php?kpi_id='.$kpiId);

    } catch (Throwable $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      flash_set('danger','บันทึกไม่สำเร็จ: '.$e->getMessage());
      redirect('admin_kpi_entry.php?kpi_id='.$kpiId);
    }
  }

  flash_set('danger','คำสั่งไม่ถูกต้อง');
  redirect('admin_kpi_entry.php?kpi_id='.$kpiId);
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
    ORDER BY e.event_datetime DESC
    LIMIT 12
  ");
  try {
    $ev->execute([$kpiId]);
    $recentEvents = $ev->fetchAll(PDO::FETCH_ASSOC);
  } catch (Throwable $e) {
    $ev2 = $pdo->prepare("
      SELECT e.event_datetime, e.value, e.detail, t.threshold_name
      FROM kpi_realtime_events e
      JOIN kpi_thresholds t ON t.id = e.threshold_id
      WHERE e.kpi_id=?
      ORDER BY e.event_datetime DESC
      LIMIT 12
    ");
    $ev2->execute([$kpiId]);
    $recentEvents = $ev2->fetchAll(PDO::FETCH_ASSOC);
  }

  $sm = $pdo->prepare("
    SELECT s.month_key, s.sum_value, s.event_count, s.updated_at, s.threshold_id, t.threshold_name
    FROM kpi_realtime_monthly_summary s
    JOIN kpi_thresholds t
      ON t.kpi_id = s.kpi_id
     AND t.threshold_key = s.threshold_key
    WHERE s.kpi_id=?
    ORDER BY s.month_key DESC, s.threshold_id ASC
  ");
  try {
    $sm->execute([$kpiId]);
    $recentSummary = $sm->fetchAll(PDO::FETCH_ASSOC);
  } catch (Throwable $e) {
    $sm2 = $pdo->prepare("
      SELECT s.month_key, s.sum_value, s.event_count, s.updated_at, s.threshold_id, t.threshold_name
      FROM kpi_realtime_monthly_summary s
      JOIN kpi_thresholds t ON t.id = s.threshold_id
      WHERE s.kpi_id=?
      ORDER BY s.month_key DESC, s.threshold_id ASC
    ");
    $sm2->execute([$kpiId]);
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
    ORDER BY e.updated_at DESC, e.id DESC, t.id ASC
    LIMIT 12
  ");
  $q->execute([$kpiId]);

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
    return 'งวด: เดือน ' . th_month_label($ref_period) . ' • ปีงบ ' . $fy;
  }
  if ($tracking === 'H6') {
    $r = ($round === 'HALF') ? 'รอบครึ่งปีงบ (ต.ค.–ก.พ.)' : 'รอบปีงบ (ต.ค.–ก.ย.)';
    return 'งวด: ปีงบ ' . $fy . ' • ' . $r;
  }
  if ($tracking === 'H12') return 'งวด: ปีงบ ' . $fy . ' (ต.ค.–ก.ย.)';
  return '';
}

function target_value_for_row(array $th, string $tracking, DateTime $ps, string $round): array {
  if ($tracking === 'MONTHLY') {
    $useHalf = is_half_month($ps);
    return [$useHalf ? 'เป้าครึ่งปี' : 'เป้าปีงบ', $useHalf ? ($th['half_value'] ?? null) : ($th['full_value'] ?? null)];
  }
  if ($tracking === 'H6') {
    $useHalf = ($round === 'HALF');
    return [$useHalf ? 'เป้ารอบครึ่งปีงบ' : 'เป้ารอบปีงบ', $useHalf ? ($th['half_value'] ?? null) : ($th['full_value'] ?? null)];
  }
  return ['เป้าปีงบ', $th['full_value'] ?? null];
}

?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Admin • บันทึกผล KPI</title>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;600;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <style>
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
        <h1 class="card-title">บันทึกผล KPI (Admin)</h1>
        <div class="kpi-sub">ผู้ดูแลระบบสามารถกรอกข้อมูลได้ทุก KPI ทุกหน่วยงาน และทุกปีงบ</div>

        <div class="kpi-sub" style="margin-top:4px;">
          หน่วยงาน: <b><?= h((string)($selected['department_name'] ?? '-')) ?></b>
          <?php if (!empty($_GET['mock_date'])): ?>
            • <span style="color:#991b1b;font-weight:600;">TEST mock_date=<?= h((string)$_GET['mock_date']) ?></span>
          <?php endif; ?>
        </div>
      </div>

      <a class="btn secondary" style="width:auto;" href="admin_kpis_save.php">← กลับตารางสถานะ</a>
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
            • <b><?= h(period_label($tracking, $ref_period, $selectedFY, $eval_round)) ?></b>
          <?php endif; ?>
          <?php if ($kpiBaseName !== '' && $kpiBaseName !== $kpiShowName): ?>
            <div class="kpi-sub" style="margin-top:6px; color:#6b7280;">
              ชื่อฐาน: <?= h($kpiBaseName) ?>
            </div>
          <?php endif; ?>
        </div>

        <div class="kpi-sub" style="margin-top:8px; color:#065f46; font-weight:600;">
          * Admin สามารถบันทึก/แก้ไขข้อมูลได้ตลอดเวลา โดยไม่จำกัดช่วงกรอก
        </div>

        <?php if ($tracking === 'H6'): ?>
          <div class="kpi-sub" style="margin-top:6px; color:#1f2937; font-weight:600;">
            * ช่วงอ้างอิง:
            รอบครึ่งปีงบ <?= h(th_datetime_label($halfStart?->format('Y-m-d H:i:s'), false)) ?> – <?= h(th_datetime_label($halfEnd?->format('Y-m-d H:i:s'), false)) ?>
            • รอบปีงบ <?= h(th_datetime_label($fullStart?->format('Y-m-d H:i:s'), false)) ?> – <?= h(th_datetime_label($fullEnd?->format('Y-m-d H:i:s'), false)) ?>
          </div>
        <?php endif; ?>
      </div>

      <?php if ($tracking === 'REALTIME'): ?>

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
                <div class="kpi-sub">Admin สามารถบันทึกย้อนหลัง/ล่วงหน้าได้</div>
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

          <?php if (!$recentSummary): ?>
            <div class="kpi-sub" style="margin-top:8px;">ยังไม่มีข้อมูลสรุปรายเดือน</div>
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

        <?php $writeOk = true; ?>

        <div class="kpi-tile">
          <div class="form-row" style="align-items:center;">
            <div>
              <div class="kpi-label" style="color:#16553d;">เลือกงวดที่ต้องการดู/กรอก</div>
              <div class="kpi-sub"><?= h(period_label($tracking, $ref_period, $selectedFY, $eval_round)) ?></div>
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
            </div>
          </div>

          <form method="get" id="periodForm" class="period-form" style="margin-top:10px;">
            <input type="hidden" name="kpi_id" value="<?= (int)$kpiId ?>">

            <?php if ($tracking === 'MONTHLY'): ?>
              <div class="period-field">
                <div class="kpi-label">ปีงบ (พ.ศ.)</div>
                <select class="select" name="fy" required>
                  <?php for ($y = $fyInput + 2; $y >= $fyInput - 5; $y--): ?>
                    <option value="<?= (int)$y ?>" <?= ((int)$y === $fy_selected ? 'selected' : '') ?>><?= (int)$y ?></option>
                  <?php endfor; ?>
                </select>
                <div class="kpi-sub">Admin เลือกปีงบได้เอง</div>
              </div>

              <div class="period-field">
                <div class="kpi-label">เดือน</div>
                <select class="select" id="ref_period" name="ref_period" required>
                  <?php foreach ($monthlyOptions as $ym => $label): ?>
                    <option value="<?= h($ym) ?>" <?= ($ym === $ref_period ? 'selected' : '') ?>><?= h($label) ?></option>
                  <?php endforeach; ?>
                </select>
                <div class="kpi-sub">เลือกเดือนในปีงบที่ต้องการบันทึก</div>
              </div>

            <?php elseif ($tracking === 'H6'): ?>
              <div class="period-field">
                <div class="kpi-label">ปีงบ (พ.ศ.)</div>
                <select class="select" name="fy" required>
                  <?php for ($y = $fyInput + 2; $y >= $fyInput - 5; $y--): ?>
                    <option value="<?= (int)$y ?>" <?= ((int)$y === $fy_selected ? 'selected' : '') ?>><?= (int)$y ?></option>
                  <?php endfor; ?>
                </select>
                <div class="kpi-sub">Admin เลือกปีงบได้เอง</div>
              </div>

              <div class="period-field">
                <div class="kpi-label">รอบประเมิน</div>
                <select class="select" name="round" id="round">
                  <option value="HALF" <?= ($eval_round==='HALF'?'selected':'') ?>>รอบครึ่งปีงบ (ต.ค.–ก.พ.)</option>
                  <option value="FULL" <?= ($eval_round==='FULL'?'selected':'') ?>>รอบปีงบ (ต.ค.–ก.ย.)</option>
                </select>
                <div class="kpi-sub">Admin เลือกรอบได้ตลอด</div>
              </div>

            <?php else: ?>
              <div class="period-field">
                <div class="kpi-label">ปีงบ (พ.ศ.)</div>
                <select class="select" name="fy" required>
                  <?php for ($y = $fyInput + 2; $y >= $fyInput - 5; $y--): ?>
                    <option value="<?= (int)$y ?>" <?= ((int)$y === $fy_selected ? 'selected' : '') ?>><?= (int)$y ?></option>
                  <?php endfor; ?>
                </select>
                <div class="kpi-sub">Admin เลือกปีงบได้เอง</div>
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
              <input type="hidden" name="fy" value="<?= (int)$fy_selected ?>">
              <input type="hidden" name="ref_period" value="<?= h($ref_period) ?>">
            <?php elseif ($tracking === 'H6'): ?>
              <input type="hidden" name="fy" value="<?= (int)$fy_selected ?>">
              <input type="hidden" name="round" value="<?= h($eval_round) ?>">
            <?php else: ?>
              <input type="hidden" name="fy" value="<?= (int)$fy_selected ?>">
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
                    >
                  </div>
                </div>
              <?php endforeach; ?>
            </div>

            <div style="display:flex; gap:10px; flex-wrap:wrap;">
              <button class="btn" type="submit" style="width:auto;">บันทึกผล</button>
              <a class="btn secondary" style="width:auto;" href="admin_kpis_save.php">กลับหน้าตาราง</a>
            </div>
          </form>
        </div>

        <div class="kpi-tile">
          <div class="kpi-label" style="color:#16553d;">เหตุการณ์ล่าสุด</div>

          <?php if (!$recentActivity): ?>
            <div class="kpi-sub" style="margin-top:8px;">ยังไม่มีข้อมูลการกรอก</div>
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
  const periodForm = document.getElementById('periodForm');
  const round = document.getElementById('round');

  if (ref && periodForm) {
    ref.addEventListener('change', function(){
      periodForm.submit();
    });
  }

  if (round && periodForm) {
    round.addEventListener('change', function(){
      periodForm.submit();
    });
  }

  const fySelect = periodForm ? periodForm.querySelector('select[name="fy"]') : null;
  if (fySelect && periodForm) {
    fySelect.addEventListener('change', function(){
      periodForm.submit();
    });
  }
})();
</script>

</body>
</html>