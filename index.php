<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
$pdo = db();

// ✅ คุณมี navbar ของคุณเองอยู่แล้ว (ไม่ทำซ้ำ)
if (is_file(__DIR__ . '/navbar.php')) {
  include __DIR__ . '/navbar.php';
}

/* =========================
   Helpers
   ✅ ปีงบของระบบนี้:
   - ปีงบ: ต.ค. – ก.ย.
   - ครึ่งปีงบ (สำหรับ half_value): ต.ค. – ก.พ.
========================= */
function fiscal_year_th_from_ad(int $adYear, int $month): int {
  $fyAD = ($month >= 10) ? ($adYear + 1) : $adYear;
  return $fyAD + 543;
}
function fiscal_year_th(DateTime $dt): int {
  return fiscal_year_th_from_ad((int)$dt->format('Y'), (int)$dt->format('n'));
}

/** ✅ ปีงบสิ้นสุด ก.ย. */
function fy_bounds_ad(int $fyThai): array {
  $fyAD = $fyThai - 543;
  $start = new DateTime(sprintf('%04d-10-01 00:00:00', $fyAD - 1));
  $end   = new DateTime(sprintf('%04d-09-30 23:59:59', $fyAD));
  return [$start, $end];
}

/** ✅ เดือนในปีงบ (ต.ค. -> ก.ย.) รูปแบบ YYYY-MM */
function fy_month_keys(int $fyThai): array {
  [$start, $end] = fy_bounds_ad($fyThai);
  $keys = [];
  $d = new DateTime($start->format('Y-m-01'));
  $endMonth = $end->format('Y-m');
  while (true) {
    $keys[] = $d->format('Y-m');
    if ($d->format('Y-m') === $endMonth) break;
    $d->modify('+1 month');
  }
  return $keys;
}

function month_key_to_th_short(string $ym): string {
  $mm = (int)substr($ym, 5, 2);
  $mth = ['','ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
  return $mth[$mm] ?? $ym;
}

/** ✅ ครึ่งปีงบ = ต.ค.–ก.พ. */
function is_half_period_month_key(string $ym): bool {
  $m = (int)substr($ym, 5, 2);
  return ($m >= 10 || $m <= 2); // ต.ค.-ธ.ค. + ม.ค.-ก.พ.
}

function track_label_short(string $t): string {
  return match($t) {
    'REALTIME' => 'real-time',
    'MONTHLY'  => 'รายเดือน',
    'H6'       => 'ราย 6 เดือน',
    'H12'      => 'ราย 1 ปี',
    default    => $t,
  };
}
function passByOperator(string $op, ?float $actual, ?float $target): ?bool {
  if ($actual === null || $target === null) return null;
  return match($op) {
    '>'  => $actual >  $target,
    '>=' => $actual >= $target,
    '<'  => $actual <  $target,
    '<=' => $actual <= $target,
    '='  => abs($actual - $target) < 1e-9,
    default => null
  };
}
function fmt_num(?float $v): string {
  if ($v === null) return '-';
  $s = number_format($v, 2, '.', '');
  $s = rtrim(rtrim($s, '0'), '.');
  return $s === '' ? '0' : $s;
}

/* =========================
   ✅ NEW: ตรวจว่ามีตารางไหม (กันระบบพังถ้ายังไม่ได้สร้าง kpi_names)
========================= */
function table_exists(PDO $pdo, string $table): bool {
  $st = $pdo->prepare("
    SELECT COUNT(*)
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = ?
  ");
  $st->execute([$table]);
  return ((int)$st->fetchColumn()) > 0;
}

/* =========================
   ✅ Donut helpers
========================= */
function period_future_cutoff_dates(int $fyThai): array {
  $fyAD = $fyThai - 543;

  $halfEnd = new DateTime(sprintf('%04d-03-01 00:00:00', $fyAD));
  $halfEnd->modify('-1 second'); // 28/29 ก.พ. 23:59:59

  $fullEnd = new DateTime(sprintf('%04d-09-30 23:59:59', $fyAD));
  $start   = new DateTime(sprintf('%04d-10-01 00:00:00', $fyAD - 1));

  return [$start, $halfEnd, $fullEnd];
}

/* =========================
   ✅ KPI Pro (Mode C) - H6 Active Periods
========================= */
function pro_h6_active_periods(
  PDO $pdo,
  int $kpiId,
  string $fyStartDate,
  string $fyEndDate,
  int $fyThai,
  DateTime $now
): array {
  [, $halfEnd, ] = period_future_cutoff_dates($fyThai);
  if ($now < $halfEnd) return ['HALF'];
  return ['HALF', 'FULL'];
}

function is_future_slot(string $tracking, string $pkey, int $fyThai, array $fyMonths, DateTime $now): bool {
  [, $halfEnd, $fullEnd] = period_future_cutoff_dates($fyThai);

  if ($tracking === 'MONTHLY' || $tracking === 'REALTIME') {
    $nowKey = $now->format('Y-m');
    return ($pkey > $nowKey);
  }

  if ($tracking === 'H6') {
    if ($pkey === 'HALF') return $now < $halfEnd;
    if ($pkey === 'FULL') return $now < $fullEnd;
    return false;
  }

  if ($tracking === 'H12') {
    return $now < $fullEnd;
  }

  return false;
}

/* =========================
   ปีงบ: ดึงจากฐานข้อมูลว่ามีของปีไหนบ้าง
========================= */
$fyOptions = [];

$sqlFyEntries = "
  SELECT DISTINCT
    (CASE WHEN MONTH(period_start) >= 10
      THEN YEAR(period_start) + 1 + 543
      ELSE YEAR(period_start) + 543
    END) AS fy_th
  FROM kpi_entries
  WHERE period_start IS NOT NULL
";
foreach ($pdo->query($sqlFyEntries)->fetchAll(PDO::FETCH_COLUMN) as $fy) {
  $fyOptions[(int)$fy] = (int)$fy;
}

$sqlFyRt = "
  SELECT DISTINCT
    (CASE WHEN CAST(SUBSTRING(month_key,6,2) AS UNSIGNED) >= 10
      THEN CAST(SUBSTRING(month_key,1,4) AS UNSIGNED) + 1 + 543
      ELSE CAST(SUBSTRING(month_key,1,4) AS UNSIGNED) + 543
    END) AS fy_th
  FROM kpi_realtime_monthly_summary
  WHERE month_key IS NOT NULL AND month_key <> ''
";
foreach ($pdo->query($sqlFyRt)->fetchAll(PDO::FETCH_COLUMN) as $fy) {
  $fyOptions[(int)$fy] = (int)$fy;
}

$fyOptions = array_values($fyOptions);
rsort($fyOptions);

$fySelected = (int)($_GET['fy'] ?? 0);
if ($fySelected <= 0) {
  $fySelected = $fyOptions[0] ?? fiscal_year_th(new DateTime('now'));
} else {
  if (!in_array($fySelected, $fyOptions, true)) {
    $fySelected = $fyOptions[0] ?? fiscal_year_th(new DateTime('now'));
  }
}

$fyThai = $fySelected;
[$fyStart, $fyEnd] = fy_bounds_ad($fyThai);
$fyStartDate = $fyStart->format('Y-m-d');
$fyEndDate   = $fyEnd->format('Y-m-d');
$fyMonths    = fy_month_keys($fyThai);

/* =========================
   Filters
========================= */
$deptId = (int)($_GET['dept'] ?? 0);

$trackSel = $_GET['track'] ?? ['REALTIME','MONTHLY','H6','H12'];
if (!is_array($trackSel)) $trackSel = ['REALTIME','MONTHLY','H6','H12'];
$allowed = ['REALTIME','MONTHLY','H6','H12'];
$trackSel = array_values(array_intersect($trackSel, $allowed));
if (!$trackSel) $trackSel = $allowed;

$isFiltered = ($deptId > 0);

/* =========================
   Dropdown data
========================= */
$departments = $pdo->query("SELECT id, name FROM departments WHERE is_active=1 ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   KPI list under scope (dept + tracking)
   ✅ NEW: ใช้ชื่อ KPI ตามปีงบ (kpi_names) ถ้ามี
========================= */
$params = [];
$where = " WHERE k.is_active=1 ";
if ($deptId > 0) { $where .= " AND k.department_id=? "; $params[] = $deptId; }
if (count($trackSel) < 4) {
  $in = implode(',', array_fill(0, count($trackSel), '?'));
  $where .= " AND k.tracking_type IN ($in) ";
  foreach ($trackSel as $t) $params[] = $t;
}

$hasKpiNames = table_exists($pdo, 'kpi_names');

if ($hasKpiNames) {
  // ✅ ชื่อแสดงผลตามปีงบ: COALESCE(kn.display_name, k.kpi_name) AS kpi_name
$st = $pdo->prepare("
  SELECT
    k.id,
    COALESCE(kn_last.display_name, k.kpi_name) AS kpi_name,
    k.kpi_name AS base_kpi_name,
    k.unit, k.value_type, k.tracking_type, k.department_id,
    d.name AS dept_name
  FROM kpis k
  JOIN departments d ON d.id = k.department_id

  LEFT JOIN kpi_names kn_last
    ON kn_last.kpi_id = k.id
   AND kn_last.fiscal_year_th = (
      SELECT MAX(kn2.fiscal_year_th)
      FROM kpi_names kn2
      WHERE kn2.kpi_id = k.id
        AND kn2.fiscal_year_th <= ?
   )

  {$where}
  ORDER BY d.name ASC, COALESCE(kn_last.display_name, k.kpi_name) ASC
");
$st->execute(array_merge([(int)$fyThai], $params));
} else {
  // fallback: ใช้ชื่อฐานปกติ
  $st = $pdo->prepare("
    SELECT k.id, k.kpi_name, k.unit, k.value_type, k.tracking_type, k.department_id, d.name AS dept_name
    FROM kpis k
    JOIN departments d ON d.id = k.department_id
    {$where}
    ORDER BY d.name ASC, k.kpi_name ASC
  ");
  $st->execute($params);
}

$kpis = $st->fetchAll(PDO::FETCH_ASSOC);
$kpiIds = array_map(fn($r)=>(int)$r['id'], $kpis);

/* thresholds per KPI */
$thresholdsByKpi = [];
if ($kpiIds) {
  $in = implode(',', array_fill(0, count($kpiIds), '?'));
  $st = $pdo->prepare("
    SELECT id, kpi_id, threshold_name, pass_operator, half_value, full_value
    FROM kpi_thresholds
    WHERE is_active=1 AND kpi_id IN ($in)
    ORDER BY kpi_id ASC, id ASC
  ");
  $st->execute($kpiIds);
  foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $t) {
    $thresholdsByKpi[(int)$t['kpi_id']][] = $t;
  }
}

/* =========================================================
   ดึงข้อมูลรายปีงบ + “ทุกงวดที่ไม่ผ่าน”
========================================================= */
function get_year_values_and_fails(
  PDO $pdo,
  array $kpi,
  array $thresholds,
  array $fyMonths,
  string $fyStartDate,
  string $fyEndDate,
  int $fyThai,
  DateTime $now
): array {
  $tracking = (string)$kpi['tracking_type'];
  $kid = (int)$kpi['id'];

  $requiredRaw = [];
  if ($tracking === 'H6') $requiredRaw = ['HALF','FULL'];
  elseif ($tracking === 'H12') $requiredRaw = ['FY'];
  else $requiredRaw = $fyMonths;

  $required = [];
  foreach ($requiredRaw as $pkey) {
    $pk = (string)$pkey;
    if (!is_future_slot($tracking, $pk, $fyThai, $fyMonths, $now)) {
      $required[] = $pk;
    }
  }

  if ($tracking === 'H6') {
    $required = pro_h6_active_periods($pdo, $kid, $fyStartDate, $fyEndDate, $fyThai, $now);
  }

  $values = [];

  if ($tracking === 'REALTIME') {
    if ($required) {
      $minM = $required[0];
      $maxM = $required[count($required)-1];
      $st = $pdo->prepare("
        SELECT month_key, threshold_id, sum_value
        FROM kpi_realtime_monthly_summary
        WHERE kpi_id=? AND month_key BETWEEN ? AND ?
      ");
      $st->execute([$kid, $minM, $maxM]);
      foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $mk = (string)$r['month_key'];
        $tid = (int)$r['threshold_id'];
        $values[$mk][$tid] = is_null($r['sum_value']) ? null : (float)$r['sum_value'];
      }
    }
  } elseif ($tracking === 'MONTHLY') {
    $st = $pdo->prepare("
      SELECT id, period_key
      FROM kpi_entries
      WHERE kpi_id=? AND period_type='MONTHLY'
        AND period_start BETWEEN ? AND ?
    ");
    $st->execute([$kid, $fyStartDate, $fyEndDate]);
    $entries = $st->fetchAll(PDO::FETCH_ASSOC);

    if ($entries) {
      $pkeyByEntry = [];
      $entryIds = [];
      foreach ($entries as $e) {
        $eid = (int)$e['id'];
        $entryIds[] = $eid;
        $pkeyByEntry[$eid] = (string)$e['period_key'];
      }
      $in = implode(',', array_fill(0, count($entryIds), '?'));
      $st2 = $pdo->prepare("SELECT entry_id, threshold_id, value FROM kpi_entry_values WHERE entry_id IN ($in)");
      $st2->execute($entryIds);
      foreach ($st2->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $eid = (int)$r['entry_id'];
        $tid = (int)$r['threshold_id'];
        $pkey = $pkeyByEntry[$eid] ?? '';
        if ($pkey !== '') $values[$pkey][$tid] = is_null($r['value']) ? null : (float)$r['value'];
      }
    }
  } elseif ($tracking === 'H6') {
    $st = $pdo->prepare("
      SELECT id, period_key, period_start
      FROM kpi_entries
      WHERE kpi_id=? AND period_type='H6'
        AND period_start BETWEEN ? AND ?
      ORDER BY period_start DESC
    ");
    $st->execute([$kid, $fyStartDate, $fyEndDate]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    $eidHalf = 0; $eidFull = 0;
    foreach ($rows as $r) {
      $pk = (string)$r['period_key'];
      if ($eidHalf === 0 && stripos($pk, '-HALF') !== false) $eidHalf = (int)$r['id'];
      if ($eidFull === 0 && stripos($pk, '-FULL') !== false) $eidFull = (int)$r['id'];
      if ($eidHalf && $eidFull) break;
    }

    if ($eidHalf) {
      $st2 = $pdo->prepare("SELECT threshold_id, value FROM kpi_entry_values WHERE entry_id=?");
      $st2->execute([$eidHalf]);
      foreach ($st2->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $values['HALF'][(int)$r['threshold_id']] = is_null($r['value']) ? null : (float)$r['value'];
      }
    }
    if ($eidFull) {
      $st2 = $pdo->prepare("SELECT threshold_id, value FROM kpi_entry_values WHERE entry_id=?");
      $st2->execute([$eidFull]);
      foreach ($st2->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $values['FULL'][(int)$r['threshold_id']] = is_null($r['value']) ? null : (float)$r['value'];
      }
    }
  } else { // H12
    $st = $pdo->prepare("
      SELECT id
      FROM kpi_entries
      WHERE kpi_id=? AND period_type='H12'
        AND period_start BETWEEN ? AND ?
      ORDER BY period_start DESC LIMIT 1
    ");
    $st->execute([$kid, $fyStartDate, $fyEndDate]);
    $eid = (int)($st->fetchColumn() ?: 0);
    if ($eid) {
      $st2 = $pdo->prepare("SELECT threshold_id, value FROM kpi_entry_values WHERE entry_id=?");
      $st2->execute([$eid]);
      foreach ($st2->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $values['FY'][(int)$r['threshold_id']] = is_null($r['value']) ? null : (float)$r['value'];
      }
    }
  }

  $nowKey = $now->format('Y-m');
  $getActual = function(string $pkey, int $tid) use ($tracking, $values, $nowKey): ?float {
    if ($tracking === 'H12') return $values['FY'][$tid] ?? null;

    if ($tracking === 'REALTIME') {
      if ($pkey <= $nowKey) {
        $v = $values[$pkey][$tid] ?? null;
        return ($v === null) ? 0.0 : (float)$v;
      }
      return null;
    }

    if ($tracking === 'H6') return $values[$pkey][$tid] ?? null;
    return $values[$pkey][$tid] ?? null;
  };

  $fails = [];
  foreach ($thresholds as $t) {
    $tid = (int)$t['id'];
    $thName = (string)$t['threshold_name'];
    $op  = (string)$t['pass_operator'];
    $halfT = is_null($t['half_value']) ? null : (float)$t['half_value'];
    $fullT = is_null($t['full_value']) ? null : (float)$t['full_value'];

    foreach ($required as $pkey) {
      $actual = $getActual((string)$pkey, $tid);

      if ($actual === null) continue;

      $target = $fullT;
      if ($tracking === 'H6') $target = ($pkey === 'HALF') ? $halfT : $fullT;
      elseif ($tracking === 'H12') $target = $fullT;
      else $target = is_half_period_month_key((string)$pkey) ? $halfT : $fullT;

      $res = passByOperator($op, (float)$actual, $target);
      if ($res === false) {
        $periodLabel = '';
        if ($tracking === 'MONTHLY' || $tracking === 'REALTIME') $periodLabel = 'เดือน '.$pkey;
        elseif ($tracking === 'H6') $periodLabel = ($pkey==='HALF') ? 'ครึ่งปีงบ' : 'ปีงบ';
        else $periodLabel = 'ปีงบ';

        $fails[] = [
          'dept' => (string)$kpi['dept_name'],
          'kpi_id' => $kid,
          'kpi' => (string)$kpi['kpi_name'],
          'tracking' => $tracking,
          'period' => $periodLabel,
          'threshold_id' => $tid,
          'threshold' => $thName,
          'op' => $op,
          'actual' => (float)$actual,
          'target' => $target,
        ];
      }
    }
  }

  return ['required'=>$required, 'values'=>$values, 'fails'=>$fails];
}

function year_status_for_kpi(
  PDO $pdo,
  array $kpi,
  array $thresholds,
  array $fyMonths,
  string $fyStartDate,
  string $fyEndDate,
  int $fyThai,
  DateTime $now
): array {
  $tracking = (string)$kpi['tracking_type'];
  if (!$thresholds) {
    return [
      'kpi_status'=>'PENDING',
      'pass'=>0,'fail'=>0,'pending'=>0,'total'=>0,
      'fails'=>[],
    ];
  }

  $pack = get_year_values_and_fails($pdo, $kpi, $thresholds, $fyMonths, $fyStartDate, $fyEndDate, $fyThai, $now);
  $required = $pack['required'];
  $values = $pack['values'];
  $fails = $pack['fails'];

  if (!$required || count($required) === 0) {
    return [
      'kpi_status' => 'PENDING',
      'pass' => 0,
      'fail' => 0,
      'pending' => count($thresholds),
      'total' => count($thresholds),
      'fails' => [],
    ];
  }

  $nowKey = $now->format('Y-m');
  $getActual = function(string $pkey, int $tid) use ($tracking, $values, $nowKey): ?float {
    if ($tracking === 'H12') return $values['FY'][$tid] ?? null;

    if ($tracking === 'REALTIME') {
      if ($pkey <= $nowKey) {
        $v = $values[$pkey][$tid] ?? null;
        return ($v === null) ? 0.0 : (float)$v;
      }
      return null;
    }

    if ($tracking === 'H6') return $values[$pkey][$tid] ?? null;
    return $values[$pkey][$tid] ?? null;
  };

  $pass = 0; $fail = 0; $pending = 0;

  foreach ($thresholds as $t) {
    $tid = (int)$t['id'];
    $op  = (string)$t['pass_operator'];
    $halfT = is_null($t['half_value']) ? null : (float)$t['half_value'];
    $fullT = is_null($t['full_value']) ? null : (float)$t['full_value'];

    $anyMissing = false;
    $anyFail = false;

    foreach ($required as $pkey) {
      $actual = $getActual((string)$pkey, $tid);

      if ($actual === null) { $anyMissing = true; continue; }

      $target = $fullT;
      if ($tracking === 'H6') $target = ($pkey === 'HALF') ? $halfT : $fullT;
      elseif ($tracking === 'H12') $target = $fullT;
      else $target = is_half_period_month_key((string)$pkey) ? $halfT : $fullT;

      $res = passByOperator($op, (float)$actual, $target);
      if ($res === false) $anyFail = true;
    }

    if ($anyFail) $fail++;
    elseif ($anyMissing) $pending++;
    else $pass++;
  }

  $total = count($thresholds);
  $failRatio = ($total > 0) ? ($fail / $total) : 0.0;
  $passRatio = ($total > 0) ? ($pass / $total) : 0.0;

  $FAIL_RATIO_CUTOFF = 0.50;
  $PASS_RATIO_CUTOFF = 0.80;

  $status = 'PENDING';
  if ($failRatio >= $FAIL_RATIO_CUTOFF) {
    $status = 'FAIL';
  } elseif ($passRatio >= $PASS_RATIO_CUTOFF && $fail === 0) {
    $status = 'PASS';
  } else {
    $status = 'PENDING';
  }

  return [
    'kpi_status' => $status,
    'pass' => $pass,
    'fail' => $fail,
    'pending' => $pending,
    'total' => $total,
    'fails' => $fails,
  ];
}

function year_perf_counts(
  PDO $pdo,
  array $kpi,
  array $thresholds,
  array $fyMonths,
  string $fyStartDate,
  string $fyEndDate,
  int $fyThai,
  DateTime $now
): array {
  $tracking = (string)$kpi['tracking_type'];
  if (!$thresholds) return ['pass'=>0,'fail'=>0,'filled'=>0];

  $pack = get_year_values_and_fails($pdo, $kpi, $thresholds, $fyMonths, $fyStartDate, $fyEndDate, $fyThai, $now);
  $required = $pack['required'];
  $values = $pack['values'];

  $nowKey = $now->format('Y-m');
  $getActual = function(string $pkey, int $tid) use ($tracking, $values, $nowKey): ?float {
    if ($tracking === 'H12') return $values['FY'][$tid] ?? null;

    if ($tracking === 'REALTIME') {
      if ($pkey <= $nowKey) {
        $v = $values[$pkey][$tid] ?? null;
        return ($v === null) ? 0.0 : (float)$v;
      }
      return null;
    }

    if ($tracking === 'H6') return $values[$pkey][$tid] ?? null;
    return $values[$pkey][$tid] ?? null;
  };

  $pass = 0; $fail = 0; $filled = 0;

  foreach ($thresholds as $t) {
    $tid = (int)$t['id'];
    $op  = (string)$t['pass_operator'];
    $halfT = is_null($t['half_value']) ? null : (float)$t['half_value'];
    $fullT = is_null($t['full_value']) ? null : (float)$t['full_value'];

    foreach ($required as $pkey) {
      $actual = $getActual((string)$pkey, $tid);
      if ($actual === null) continue;

      $filled++;

      $target = $fullT;
      if ($tracking === 'H6') $target = ($pkey === 'HALF') ? $halfT : $fullT;
      elseif ($tracking === 'H12') $target = $fullT;
      else $target = is_half_period_month_key((string)$pkey) ? $halfT : $fullT;

      $res = passByOperator($op, (float)$actual, $target);
      if ($res === true) $pass++;
      elseif ($res === false) $fail++;
    }
  }

  return ['pass'=>$pass,'fail'=>$fail,'filled'=>$filled];
}

function year_threshold_period_counts(PDO $pdo, array $kpi, array $thresholds, array $fyMonths, string $fyStartDate, string $fyEndDate, int $fyThai, DateTime $now): array {
  $tracking = (string)$kpi['tracking_type'];
  if (!$thresholds) return ['pass'=>0,'fail'=>0,'pending'=>0,'total'=>0,'filled'=>0];

  $pack = get_year_values_and_fails($pdo, $kpi, $thresholds, $fyMonths, $fyStartDate, $fyEndDate, $fyThai, $now);
  $required = $pack['required'];
  $values   = $pack['values'];

  $pass = 0; $fail = 0; $pending = 0; $filled = 0; $total = 0;

  foreach ($thresholds as $t) {
    $tid = (int)$t['id'];
    $op  = (string)$t['pass_operator'];
    $halfT = is_null($t['half_value']) ? null : (float)$t['half_value'];
    $fullT = is_null($t['full_value']) ? null : (float)$t['full_value'];

    foreach ($required as $pkeyRaw) {
      $pkey = (string)$pkeyRaw;

      if ($tracking === 'H12') {
        $actual = $values['FY'][$tid] ?? null;
      } else {
        $actual = $values[$pkey][$tid] ?? null;
      }

      if ($tracking === 'REALTIME' && $actual === null) {
        continue;
      }

      $isFuture = is_future_slot($tracking, $pkey, $fyThai, $fyMonths, $now);

      if ($actual === null && $isFuture) {
        continue;
      }

      $total++;

      if ($actual === null) {
        $pending++;
        continue;
      }

      $filled++;

      $target = $fullT;
      if ($tracking === 'H6') {
        $target = ($pkey === 'HALF') ? $halfT : $fullT;
      } elseif ($tracking === 'H12') {
        $target = $fullT;
      } else {
        $target = is_half_period_month_key($pkey) ? $halfT : $fullT;
      }

      $res = passByOperator($op, (float)$actual, $target);
      if ($res === true) $pass++;
      elseif ($res === false) $fail++;
      else $pending++;
    }
  }

  return ['pass'=>$pass,'fail'=>$fail,'pending'=>$pending,'total'=>$total,'filled'=>$filled];
}

/* =========================
   KPI Card Builder (FILTERED)
========================= */
function build_kpi_card(PDO $pdo, array $kpi, array $thresholds, int $fyThai, array $fyMonths, string $fyStartDate, string $fyEndDate, DateTime $now): array {
  $tracking = (string)$kpi['tracking_type'];

  if ($tracking === 'H6') {
    $labelsUi  = ["ครึ่งปีงบ {$fyThai}", "ปีงบ {$fyThai}"];
    $labelsRaw = ['HALF','FULL'];
  } elseif ($tracking === 'H12') {
    $fyList = range($fyThai - 4, $fyThai);
    $labelsRaw = $fyList;
    $labelsUi  = array_map(fn($y) => "ปีงบ {$y}", $fyList);
  } else {
    $labelsRaw = $fyMonths;
    $labelsUi  = array_map(fn($ym)=>month_key_to_th_short($ym), $fyMonths);
  }

  $series = [];
  foreach ($thresholds as $t) {
    $series[(int)$t['id']] = array_fill(0, count($labelsRaw), null);
  }

  if ($tracking === 'REALTIME') {
    $minM = $fyMonths[0];
    $maxM = $fyMonths[count($fyMonths)-1];

    $st = $pdo->prepare("
      SELECT threshold_id, month_key, sum_value
      FROM kpi_realtime_monthly_summary
      WHERE kpi_id=? AND month_key BETWEEN ? AND ?
    ");
    $st->execute([(int)$kpi['id'], $minM, $maxM]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
      $tid=(int)$r['threshold_id']; $mk=(string)$r['month_key'];
      $idx = array_search($mk, $labelsRaw, true);
      if ($idx !== false && array_key_exists($tid, $series)) $series[$tid][$idx] = (float)$r['sum_value'];
    }

    $nowKey = $now->format('Y-m');
    $nowIdx = -1;
    for ($i=0; $i<count($labelsRaw); $i++) {
      if ((string)$labelsRaw[$i] <= $nowKey) $nowIdx = $i;
    }
    if ($nowIdx >= 0) {
      foreach ($thresholds as $t) {
        $tid = (int)$t['id'];
        for ($i=0; $i<=$nowIdx; $i++) {
          if ($series[$tid][$i] === null) $series[$tid][$i] = 0.0;
        }
      }
    }
  }

  if ($tracking === 'MONTHLY') {
    $st = $pdo->prepare("
      SELECT id, period_key
      FROM kpi_entries
      WHERE kpi_id=? AND period_type='MONTHLY'
        AND period_start BETWEEN ? AND ?
      ORDER BY period_start ASC
    ");
    $st->execute([(int)$kpi['id'], $fyStartDate, $fyEndDate]);
    $entries = $st->fetchAll(PDO::FETCH_ASSOC);

    if ($entries) {
      $entryIds = array_map(fn($x)=>(int)$x['id'], $entries);
      $pkeyByEntry = [];
      foreach ($entries as $e) $pkeyByEntry[(int)$e['id']] = (string)$e['period_key'];

      $in = implode(',', array_fill(0, count($entryIds), '?'));
      $st2 = $pdo->prepare("SELECT entry_id, threshold_id, value FROM kpi_entry_values WHERE entry_id IN ($in)");
      $st2->execute($entryIds);

      foreach ($st2->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $eid=(int)$r['entry_id']; $tid=(int)$r['threshold_id'];
        $pkey = $pkeyByEntry[$eid] ?? '';
        $idx = ($pkey==='') ? false : array_search($pkey, $labelsRaw, true);
        if ($idx !== false && array_key_exists($tid, $series)) $series[$tid][$idx] = (float)$r['value'];
      }
    }
  }

  if ($tracking === 'H6') {
    $st = $pdo->prepare("
      SELECT id, period_key, period_start
      FROM kpi_entries
      WHERE kpi_id=? AND period_type='H6'
        AND period_start BETWEEN ? AND ?
      ORDER BY period_start ASC
    ");
    $st->execute([(int)$kpi['id'], $fyStartDate, $fyEndDate]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    $eidHalf = 0;
    $eidFull = 0;
    foreach ($rows as $r) {
      $pk = (string)$r['period_key'];
      if (stripos($pk, '-HALF') !== false) $eidHalf = (int)$r['id'];
      if (stripos($pk, '-FULL') !== false) $eidFull = (int)$r['id'];
    }

    foreach ([[$eidHalf,0], [$eidFull,1]] as [$eid,$idx]) {
      if ((int)$eid <= 0) continue;
      $st2 = $pdo->prepare("SELECT threshold_id, value FROM kpi_entry_values WHERE entry_id=?");
      $st2->execute([(int)$eid]);
      foreach ($st2->fetchAll(PDO::FETCH_ASSOC) as $vr) {
        $tid = (int)$vr['threshold_id'];
        if (array_key_exists($tid, $series)) $series[$tid][$idx] = (float)$vr['value'];
      }
    }
  }

  if ($tracking === 'H12') {
    $fyList = range($fyThai - 4, $fyThai);
    foreach ($fyList as $idx => $fyY) {
      [$yStart, $yEnd] = fy_bounds_ad((int)$fyY);
      $yStartDate = $yStart->format('Y-m-d');
      $yEndDate   = $yEnd->format('Y-m-d');

      $st = $pdo->prepare("
        SELECT id
        FROM kpi_entries
        WHERE kpi_id=? AND period_type='H12'
          AND period_start BETWEEN ? AND ?
        ORDER BY period_start DESC
        LIMIT 1
      ");
      $st->execute([(int)$kpi['id'], $yStartDate, $yEndDate]);
      $eid = (int)($st->fetchColumn() ?: 0);
      if ($eid <= 0) continue;

      $st2 = $pdo->prepare("SELECT threshold_id, value FROM kpi_entry_values WHERE entry_id=?");
      $st2->execute([$eid]);
      foreach ($st2->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $tid = (int)$r['threshold_id'];
        if (array_key_exists($tid, $series)) $series[$tid][$idx] = (float)$r['value'];
      }
    }
  }

  $targetSeries = [];
  foreach ($thresholds as $t) {
    $tid = (int)$t['id'];
    $op  = (string)$t['pass_operator'];
    $halfT = is_null($t['half_value']) ? null : (float)$t['half_value'];
    $fullT = is_null($t['full_value']) ? null : (float)$t['full_value'];

    $arr = array_fill(0, count($labelsRaw), null);

    if ($tracking === 'H6') {
      $arr[0] = $halfT;
      $arr[1] = $fullT;
    } elseif ($tracking === 'H12') {
      for ($i=0; $i<count($labelsRaw); $i++) $arr[$i] = $fullT;
    } else {
      for ($i=0; $i<count($labelsRaw); $i++) {
        $mk = (string)$labelsRaw[$i];
        $arr[$i] = is_half_period_month_key($mk) ? $halfT : $fullT;
      }
    }

    $targetSeries[$tid] = ['op'=>$op, 'data'=>$arr];
  }

  $latestIdx = -1;
  if ($tracking === 'REALTIME') {
    $nowKey = $now->format('Y-m');
    for ($i=count($labelsRaw)-1; $i>=0; $i--) {
      if ((string)$labelsRaw[$i] <= $nowKey) { $latestIdx = $i; break; }
    }
  } elseif ($tracking === 'MONTHLY') {
    $nowKey = $now->format('Y-m');
    for ($i=count($labelsRaw)-1; $i>=0; $i--) {
      if ((string)$labelsRaw[$i] > $nowKey) continue;
      $any=false;
      foreach ($thresholds as $t) {
        $tid=(int)$t['id'];
        if (($series[$tid][$i] ?? null) !== null) { $any=true; break; }
      }
      if ($any) { $latestIdx=$i; break; }
    }
  } elseif ($tracking === 'H6') {
    for ($i=count($labelsRaw)-1; $i>=0; $i--) {
      $any=false;
      foreach ($thresholds as $t) {
        $tid=(int)$t['id'];
        if (($series[$tid][$i] ?? null) !== null) { $any=true; break; }
      }
      if ($any) { $latestIdx=$i; break; }
    }
  } else {
    $latestIdx = count($labelsRaw) - 1;
  }

  $latestLabel = ($latestIdx>=0) ? ($labelsUi[$latestIdx] ?? '-') : 'ยังไม่มีข้อมูล';

  if ($tracking === 'H12' && $latestIdx >= 0) {
    $hasAnyThisFY = false;
    foreach ($thresholds as $t) {
      $tid = (int)$t['id'];
      if (($series[$tid][$latestIdx] ?? null) !== null) { $hasAnyThisFY = true; break; }
    }
    if (!$hasAnyThisFY) $latestLabel = 'ยังไม่มีข้อมูล';
  }

  $overall = ['total'=>count($thresholds),'pass'=>0,'fail'=>0,'pending'=>0];
  $thRows = [];

  foreach ($thresholds as $t) {
    $tid=(int)$t['id'];
    $name=(string)$t['threshold_name'];
    $op=(string)$t['pass_operator'];
    $halfT = is_null($t['half_value']) ? null : (float)$t['half_value'];
    $fullT = is_null($t['full_value']) ? null : (float)$t['full_value'];

    $val = ($latestIdx>=0) ? ($series[$tid][$latestIdx] ?? null) : null;
    $val = ($val===null ? null : (float)$val);

    $targetUsed = $fullT;
    if ($tracking === 'H6') {
      $targetUsed = ($latestIdx===0) ? $halfT : $fullT;
    } elseif ($tracking === 'REALTIME' || $tracking === 'MONTHLY') {
      if ($latestIdx >= 0) {
        $mk = (string)$labelsRaw[$latestIdx];
        $targetUsed = is_half_period_month_key($mk) ? $halfT : $fullT;
      }
    } else {
      $targetUsed = $fullT;
    }

    $res = passByOperator($op, $val, $targetUsed);

    if ($res===true) $overall['pass']++;
    elseif ($res===false) $overall['fail']++;
    else $overall['pending']++;

    $thRows[] = [
      'id'=>$tid,
      'name'=>$name,
      'op'=>$op,
      'half_target'=>$halfT,
      'full_target'=>$fullT,
      'target_used'=>$targetUsed,
      'latest_value'=>$val,
      'is_pass'=>$res,
    ];
  }

  $year = year_status_for_kpi($pdo, $kpi, $thresholds, $fyMonths, $fyStartDate, $fyEndDate, $fyThai, $now);
  $pf = year_perf_counts($pdo, $kpi, $thresholds, $fyMonths, $fyStartDate, $fyEndDate, $fyThai, $now);
  $successPct = ($pf['filled'] > 0) ? round(($pf['pass'] / $pf['filled']) * 100, 1) : null;

  return [
    'kpi'=>[
      'id'=>(int)$kpi['id'],
      'name'=>(string)$kpi['kpi_name'], // ✅ ตอนนี้คือชื่อแสดงผลตามปีงบแล้ว
      'unit'=>(string)$kpi['unit'],
      'dept'=>(string)$kpi['dept_name'],
      'tracking'=>$tracking,
      'tracking_label'=>track_label_short($tracking),
    ],
    'labels_ui'=>$labelsUi,
    'series'=>$series,
    'target_series'=>$targetSeries,
    'thresholds'=>$thRows,
    'overall'=>$overall,
    'latest_label'=>$latestLabel,
    'year'=>$year,
    'perf'=>[
      'filled'=>$pf['filled'],
      'pass'=>$pf['pass'],
      'fail'=>$pf['fail'],
      'success_pct'=>$successPct,
    ],
  ];
}

/* =========================
   OVERVIEW (ก่อน Filter)
========================= */
$overview = [
  'kpi_total'=>count($kpis),
  'kpi_pass'=>0,
  'kpi_fail'=>0,
  'kpi_pending'=>0,
];

$deptAgg = [];
$orgDonut = ['pass'=>0,'fail'=>0,'pending'=>0];

$failKpiGroup = [];
$now = new DateTime('2026/03/04');
//$now = new DateTime('now');

/* ✅ ==== NEW: "ข้อมูลอัปเดตล่าสุดเมื่อ..." แบบทั้งองค์กร (ดึงจาก 3 ตารางหลัก) ==== */
function column_exists(PDO $pdo, string $table, string $column): bool {
  $st = $pdo->prepare("
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = ?
      AND COLUMN_NAME = ?
  ");
  $st->execute([$table, $column]);
  return ((int)$st->fetchColumn()) > 0;
}
function max_datetime_string(?string $a, ?string $b): ?string {
  if (!$a && !$b) return null;
  if ($a && !$b) return $a;
  if (!$a && $b) return $b;
  return (strtotime($a) >= strtotime($b)) ? $a : $b;
}

$lastUpdateStr = null;

// 1) kpi_entry_values: updated_at (หรือ created_at ถ้าไม่มี)
if (column_exists($pdo, 'kpi_entry_values', 'updated_at')) {
  $x = (string)($pdo->query("SELECT MAX(updated_at) FROM kpi_entry_values")->fetchColumn() ?: '');
  $lastUpdateStr = max_datetime_string($lastUpdateStr, $x !== '' ? $x : null);
} elseif (column_exists($pdo, 'kpi_entry_values', 'created_at')) {
  $x = (string)($pdo->query("SELECT MAX(created_at) FROM kpi_entry_values")->fetchColumn() ?: '');
  $lastUpdateStr = max_datetime_string($lastUpdateStr, $x !== '' ? $x : null);
}

// 2) kpi_realtime_monthly_summary: updated_at (หรือ created_at)
if (column_exists($pdo, 'kpi_realtime_monthly_summary', 'updated_at')) {
  $x = (string)($pdo->query("SELECT MAX(updated_at) FROM kpi_realtime_monthly_summary")->fetchColumn() ?: '');
  $lastUpdateStr = max_datetime_string($lastUpdateStr, $x !== '' ? $x : null);
} elseif (column_exists($pdo, 'kpi_realtime_monthly_summary', 'created_at')) {
  $x = (string)($pdo->query("SELECT MAX(created_at) FROM kpi_realtime_monthly_summary")->fetchColumn() ?: '');
  $lastUpdateStr = max_datetime_string($lastUpdateStr, $x !== '' ? $x : null);
}

// 3) kpi_realtime_events: created_at (ถ้าไม่มี ให้ใช้ event_datetime)
if (column_exists($pdo, 'kpi_realtime_events', 'created_at')) {
  $x = (string)($pdo->query("SELECT MAX(created_at) FROM kpi_realtime_events")->fetchColumn() ?: '');
  $lastUpdateStr = max_datetime_string($lastUpdateStr, $x !== '' ? $x : null);
} elseif (column_exists($pdo, 'kpi_realtime_events', 'event_datetime')) {
  $x = (string)($pdo->query("SELECT MAX(event_datetime) FROM kpi_realtime_events")->fetchColumn() ?: '');
  $lastUpdateStr = max_datetime_string($lastUpdateStr, $x !== '' ? $x : null);
}

// สุดท้ายกันพัง: ถ้าไม่มีเลย แสดงเวลาตอนโหลดหน้า
if (!$lastUpdateStr) {
  $lastUpdateStr = $now->format('Y-m-d H:i:s');
}

$lastUpdateDt = new DateTime($lastUpdateStr);
$lastUpdateDt->setTimezone(new DateTimeZone('Asia/Bangkok'));
$lastUpdateThaiYear = (int)$lastUpdateDt->format('Y') + 543;
$lastUpdateText = $lastUpdateDt->format('d/m/') . $lastUpdateThaiYear . ' ' . $lastUpdateDt->format('H:i') . ' น.';

foreach ($kpis as $k) {
  $kid=(int)$k['id'];
  $ths = $thresholdsByKpi[$kid] ?? [];

  $ys = year_status_for_kpi($pdo, $k, $ths, $fyMonths, $fyStartDate, $fyEndDate, $fyThai, $now);

  if ($ys['kpi_status'] === 'PASS') { $overview['kpi_pass']++; }
  elseif ($ys['kpi_status'] === 'FAIL') { $overview['kpi_fail']++; }
  else { $overview['kpi_pending']++; }

  $tp = year_threshold_period_counts($pdo, $k, $ths, $fyMonths, $fyStartDate, $fyEndDate, $fyThai, $now);
  $orgDonut['pass']    += (int)$tp['pass'];
  $orgDonut['fail']    += (int)$tp['fail'];
  $orgDonut['pending'] += (int)$tp['pending'];

  if ((string)$k['tracking_type'] !== 'REALTIME') {
    $pf = year_perf_counts($pdo, $k, $ths, $fyMonths, $fyStartDate, $fyEndDate, $fyThai, $now);

    $deptName = (string)$k['dept_name'];
    if (!isset($deptAgg[$deptName])) $deptAgg[$deptName] = ['filled'=>0,'pass'=>0];
    $deptAgg[$deptName]['filled'] += (int)$pf['filled'];
    $deptAgg[$deptName]['pass']   += (int)$pf['pass'];
  }

  if (!$isFiltered && !empty($ys['fails'])) {
    $gkey = $kid;
    if (!isset($failKpiGroup[$gkey])) {
      $failKpiGroup[$gkey] = [
        'dept' => (string)$k['dept_name'],
        'kpi'  => (string)$k['kpi_name'], // ✅ ชื่อแสดงผลตามปีงบ
        'tracking' => (string)$k['tracking_type'],
        'items' => []
      ];
    }
    foreach ($ys['fails'] as $r) {
      $failKpiGroup[$gkey]['items'][] = $r;
    }
  }
}

$deptLabels = array_keys($deptAgg);
$deptPerc = [];
foreach ($deptLabels as $dn) {
  $filled = (int)$deptAgg[$dn]['filled'];
  $pass   = (int)$deptAgg[$dn]['pass'];
  $deptPerc[] = ($filled > 0) ? (int)round(($pass/$filled)*100, 0) : 0;
}

$rtMonthLabelsUi = array_map(fn($ym)=>month_key_to_th_short($ym), $fyMonths);

$rtKpiMeta = [];
foreach ($kpis as $k) {
  if ((string)$k['tracking_type'] === 'REALTIME') {
    $rtKpiMeta[(int)$k['id']] = (string)$k['kpi_name']; // ✅ ชื่อแสดงผลตามปีงบ
  }
}

$rtMonthlyByKpi = [];
foreach ($rtKpiMeta as $kid => $kname) {
  $m = [];
  foreach ($fyMonths as $mk) $m[$mk] = 0.0;
  $rtMonthlyByKpi[$kid] = [
    'id' => (int)$kid,
    'name' => (string)$kname,
    'map' => $m,
  ];
}

if (!empty($rtKpiMeta)) {
  $minM = $fyMonths[0];
  $maxM = $fyMonths[count($fyMonths)-1];

  $rtIds = array_keys($rtKpiMeta);
  $in = implode(',', array_fill(0, count($rtIds), '?'));

  $sqlRtByKpiMonth = "
    SELECT kpi_id, month_key, COALESCE(SUM(sum_value),0) AS total_sum_value
    FROM kpi_realtime_monthly_summary
    WHERE month_key BETWEEN ? AND ?
      AND kpi_id IN ($in)
    GROUP BY kpi_id, month_key
    ORDER BY kpi_id ASC, month_key ASC
  ";
  $st = $pdo->prepare($sqlRtByKpiMonth);
  $st->execute(array_merge([$minM, $maxM], $rtIds));

  foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $kid = (int)$row['kpi_id'];
    $mk  = (string)$row['month_key'];
    if (isset($rtMonthlyByKpi[$kid]['map'][$mk])) {
      $rtMonthlyByKpi[$kid]['map'][$mk] = (float)$row['total_sum_value'];
    }
  }
}

foreach ($rtMonthlyByKpi as $kid => $pack) {
  $yearTotal = 0.0;
  foreach ($pack['map'] as $v) $yearTotal += (float)$v;
  if ($yearTotal <= 0.0) unset($rtMonthlyByKpi[$kid]);
}

foreach ($rtMonthlyByKpi as $kid => $pack) {
  $rtMonthlyByKpi[$kid]['values'] = array_values($pack['map']);
  unset($rtMonthlyByKpi[$kid]['map']);
}

$failKpis = array_values($failKpiGroup);
usort($failKpis, fn($a,$b)=>count($b['items']) <=> count($a['items']));

/* =========================
   FILTERED cards
========================= */
$filteredCards = [];
$kpiTotal = 0; $kpiPass = 0; $kpiFail = 0; $kpiPending = 0;

if ($isFiltered) {
  foreach ($kpis as $k) {
    $kid = (int)$k['id'];
    $ths = $thresholdsByKpi[$kid] ?? [];
    $filteredCards[] = build_kpi_card($pdo, $k, $ths, $fyThai, $fyMonths, $fyStartDate, $fyEndDate, $now);
  }

  $statusOrder = ['PASS'=>0,'FAIL'=>1,'PENDING'=>2];
  $trackOrder  = ['REALTIME'=>0,'MONTHLY'=>1,'H6'=>2,'H12'=>3];

  usort($filteredCards, function($a, $b) use ($statusOrder, $trackOrder) {
    $sa = (string)($a['year']['kpi_status'] ?? 'PENDING');
    $sb = (string)($b['year']['kpi_status'] ?? 'PENDING');
    $oa = $statusOrder[$sa] ?? 99;
    $ob = $statusOrder[$sb] ?? 99;
    if ($oa !== $ob) return $oa <=> $ob;

    $ta = (string)($a['kpi']['tracking'] ?? '');
    $tb = (string)($b['kpi']['tracking'] ?? '');
    $toa = $trackOrder[$ta] ?? 99;
    $tob = $trackOrder[$tb] ?? 99;
    if ($toa !== $tob) return $toa <=> $tob;

    $na = (string)($a['kpi']['name'] ?? '');
    $nb = (string)($b['kpi']['name'] ?? '');
    return strcasecmp($na, $nb);
  });

  $kpiTotal = count($filteredCards);
  foreach ($filteredCards as $c) {
    $stt = (string)$c['year']['kpi_status'];
    if ($stt === 'PASS') $kpiPass++;
    elseif ($stt === 'FAIL') $kpiFail++;
    else $kpiPending++;
  }
}

?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>KPI Dashboard</title>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<!-- ✅ NEW: แสดงตัวเลขบนกราฟ (ไม่ต้อง hover) -->
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2"></script>

<!-- ✅ ปรับ: โหลด weight ที่ใช้จริง (300/400/500/600/700) -->
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="navbar.css">
<style>
  :root{
  --green:#2f6b00;
  --green-2:#4ade80;
  --border:#2f6b00;
  --bg:#f4f6f7;
  --card:#ffffff;
  --muted:#6b7280;
  --line:#d7e0dd;
  --font: 'Prompt', sans-serif;

  --ok:#16a34a;
  --okBg:#ecfdf3;
  --bad:#dc2626;
  --badBg:#fef2f2;
  --wait:#f59e0b;
  --waitBg:#fffbeb;
}

  *{box-sizing:border-box}
  body{
    margin:0;
    background:var(--bg);
    font-family: "Prompt", sans-serif;
    font-weight:400;
    -webkit-font-smoothing: antialiased;
    -moz-osx-font-smoothing: grayscale;
    text-rendering: optimizeLegibility;
    letter-spacing: .1px;
  }
  .wrap{max-width:1100px;margin:18px auto;padding:0 12px}

  .filterRow{
    display:grid;
    grid-template-columns: 1fr 1fr 280px;
    gap:12px;
    align-items:center;
    margin-bottom:14px;
  }
  .field{display:flex;gap:10px;align-items:center;justify-content:center}
  .field label{font-size:13px;font-weight:500;white-space:nowrap}
  select{height:34px;border:1px solid #cbd5e1;border-radius:8px;padding:0 10px;background:#fff;min-width:260px}
  .btn{height:34px;border:0;border-radius:8px;background:var(--green);color:#fff;font-weight:600;padding:0 16px;cursor:pointer}

  .types{
    border:2px solid var(--border);
    border-radius:10px;
    padding:10px 12px;
    background:#fff;
  }
  .types .head{font-weight:500;font-size:13px;margin-bottom:6px}
  .types .item{display:flex;gap:8px;align-items:center;margin:6px 0;font-size:13px}
  .types .item input{transform:translateY(1px)}

  .stats4{
    display:grid;
    grid-template-columns: repeat(4, 1fr);
    gap:12px;
    margin-bottom:14px;
  }
  .stats3{
    display:grid;
    grid-template-columns: repeat(4, 1fr);
    gap:12px;
    margin:12px 0 14px;
  }
  .stat{
    border:2px solid var(--border);
    border-radius:12px;
    background:var(--card);
    padding:14px 16px;
    display:flex;
    align-items:center;
    justify-content:space-between;
    min-height:74px;
  }
  .stat .t{font-weight:500;font-size:13px;color:#0f172a}
  .stat .n{font-weight:600;font-size:34px;line-height:1}
  .stat .u{font-size:12px;color:var(--muted);margin-left:8px}

  .mid{
    display:grid;
    grid-template-columns: 1.4fr 1fr;
    gap:12px;
    margin-bottom:14px;
  }
  .card{
    border:2px solid var(--border);
    border-radius:12px;
    background:#fff;
    padding:12px;
  }
  .cardTitle{
    font-weight:500;
    font-size:13px;
    margin-bottom:8px;
    color:#0f172a;
    line-height:1.45;
  }

  /* ✅ default */
  .chartBox{height:220px}

  .failHint{font-size:12px;color:var(--muted);margin:-2px 0 10px;line-height:1.45}
  details.kpiBox{
    border:1px solid rgba(0,0,0,.12);
    border-radius:12px;
    padding:10px;
    background:#fff;
  }
  details.kpiBox summary{
    cursor:pointer;
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    font-weight:500;
    list-style:none;
    line-height:1.45;
  }
  details.kpiBox summary::-webkit-details-marker{display:none}
  .kpiSub{margin-top:8px;display:flex;flex-direction:column;gap:8px}
  .mini{
    padding:8px 10px;
    border-radius:10px;
    border:1px solid rgba(0,0,0,.10);
    background:#fff;
    font-size:12px;
  }
  .mini .m1{font-weight:500}
  .mini .m2{color:#334155;margin-top:4px;line-height:1.45}
  .pill{
    display:inline-block;
    padding:4px 10px;
    border-radius:999px;
    font-size:12px;
    font-weight:500;
    border:1px solid rgba(0,0,0,.12);
    background:#fff;
    white-space:nowrap;
  }
  .pill.fail{background:var(--badBg);color:var(--bad);border-color:rgba(220,38,38,.18)}
  .pill.track{background:#eef6ff;color:#0b4aa2}
  .muted{color:var(--muted);font-size:12px;line-height:1.45}

  .kpiCard{
    border:2px solid var(--border);
    border-radius:14px;
    background:#fff;
    padding:12px;
    margin:14px 0;
    position:relative;
    overflow:hidden;
  }
  .kpiCard .title{
    text-align:center;
    font-weight:500;
    margin:6px 0 10px;
    line-height:1.55;
    font-size:15px;
    color:#0f172a;
  }

  .kpiCard.status-pass{ border-left:10px solid var(--ok); }
  .kpiCard.status-fail{ border-left:10px solid var(--bad); }
  .kpiCard.status-pending{ border-left:10px solid var(--wait); }

  .kpiCard.status-pass::before,
  .kpiCard.status-fail::before,
  .kpiCard.status-pending::before{
    content:'';
    position:absolute;
    inset:-2px -2px -2px -2px;
    pointer-events:none;
    opacity:.55;
  }
  .kpiCard.status-pass::before{
    background:linear-gradient(90deg, rgba(22,163,74,.10) 0%, rgba(22,163,74,0) 55%);
  }
  .kpiCard.status-fail::before{
    background:linear-gradient(90deg, rgba(220,38,38,.10) 0%, rgba(220,38,38,0) 55%);
  }
  .kpiCard.status-pending::before{
    background:linear-gradient(90deg, rgba(245,158,11,.11) 0%, rgba(245,158,11,0) 55%);
  }

  .pillStatus{
    display:inline-flex;
    align-items:center;
    gap:8px;
    padding:5px 12px;
    border-radius:999px;
    font-size:12px;
    font-weight:500;
    border:1px solid rgba(0,0,0,.10);
    background:#fff;
    vertical-align:middle;
    margin-left:8px;
  }
  .pillStatus.pass{ color:#14532d; background:var(--okBg); border-color:rgba(22,163,74,.18); }
  .pillStatus.fail{ color:#7f1d1d; background:var(--badBg); border-color:rgba(220,38,38,.18); }
  .pillStatus.wait{ color:#92400e; background:var(--waitBg); border-color:rgba(245,158,11,.22); }
  .pillDot{
    width:8px;height:8px;border-radius:50%;
    background:#111;
  }
  .pillStatus.pass .pillDot{ background:var(--ok); }
  .pillStatus.fail .pillDot{ background:var(--bad); }
  .pillStatus.wait .pillDot{ background:var(--wait); }

  .kpiCard .main{
    display:grid;
    grid-template-columns: 1fr 360px;
    gap:12px;
    align-items:stretch;
    position:relative;
    z-index:1;
  }
  .badge{
    display:inline-block;
    padding:4px 10px;
    border-radius:999px;
    font-size:12px;
    font-weight:500;
    background:#e5f6da;
    color:#14532d;
    border:1px solid rgba(0,0,0,.08);
  }

  .kpi-summary{
    border:2px solid var(--border);
    border-radius:16px;
    overflow:hidden;
    background:#fff;
    display:flex;
    flex-direction:column;
    height:100%;
    position:relative;
    z-index:1;
  }
  .kpi-summary-head{
    background:rgba(0,0,0,.02);
    padding:10px 14px;
    font-weight:600;
    font-size:15px;
    border-bottom:2px solid var(--border);
    display:flex;
    justify-content:space-between;
    align-items:center;
  }

  .kpiCard.status-pass .kpi-summary-head{ background:linear-gradient(90deg, rgba(22,163,74,.10), rgba(22,163,74,0)); }
  .kpiCard.status-fail .kpi-summary-head{ background:linear-gradient(90deg, rgba(220,38,38,.10), rgba(220,38,38,0)); }
  .kpiCard.status-pending .kpi-summary-head{ background:linear-gradient(90deg, rgba(245,158,11,.12), rgba(245,158,11,0)); }

  .kpi-summary-body{
    padding:14px;
    display:flex;
    flex-direction:column;
    gap:10px;
    font-size:13px;
    line-height:1.55;
    color:#111827;
  }
  .success-box{
    background:#fff;
    border:1px solid rgba(0,0,0,.12);
    border-radius:12px;
    padding:10px;
  }
  .success-title{font-size:12px;color:#475569;}
  .success-value{font-size:26px;font-weight:600;margin-top:4px;color:#0f172a;}
  .threshold-item{
    background:#fff;
    border:1px solid rgba(0,0,0,.12);
    border-radius:12px;
    padding:10px;
    margin-bottom:8px;
  }
  .threshold-top{
    display:flex;
    justify-content:space-between;
    align-items:center;
    margin-bottom:6px;
    gap:10px;
  }
  .threshold-name{font-weight:500;line-height:1.35;color:#0f172a}
  .tbadge{
    padding:4px 10px;
    border-radius:999px;
    font-size:12px;
    font-weight:500;
    flex:0 0 auto;
  }
  .tbadge.pass{background:#c8e6c9;color:#1b5e20;}
  .tbadge.fail{background:#ffcdd2;color:#b71c1c;}
  .tbadge.wait{background:#ffe0b2;color:#e65100;}
  .threshold-meta{
    font-size:12px;
    color:#334155;
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:8px;
    line-height:1.55;
  }
  .threshold-meta b{font-weight:500;color:#0f172a}

  .legendBox{
    border:1px solid rgba(0,0,0,.12);
    border-radius:10px;
    background:#fff;
    padding:10px 12px;
    margin-bottom:10px;
  }
  .legendTitle{
    font-weight:600;
    font-size:12px;
    color:#0f172a;
    margin-bottom:8px;
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:10px;
  }
  .legendList{
    max-height:88px;
    overflow:auto;
    display:flex;
    flex-direction:column;
    gap:6px;
  }
  .legendRow{
    display:grid;
    grid-template-columns: 1fr auto;
    gap:10px;
    align-items:center;
    font-size:12px;
  }
  .legendName{
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
    max-width:520px;
  }
  .legendMarks{display:flex;gap:10px;align-items:center;}
  .mark{display:flex;gap:6px;align-items:center;color:#334155;font-size:11px;white-space:nowrap;}
  .swatch{width:16px;height:10px;border-radius:4px;border:1px solid rgba(0,0,0,.12);}
  .dash{width:22px;height:0;border-top:3px dashed #111;opacity:.8;}

  @media (max-width: 980px){
    .filterRow{grid-template-columns:1fr;gap:10px}
    .mid{grid-template-columns:1fr}
    .kpiCard .main{grid-template-columns:1fr}
    .stats4,.stats3{grid-template-columns:1fr}
    .field{justify-content:flex-start}
    select{min-width:100%}
    .chartBox{height:240px}
  }

  select{width:100%;min-width:0;max-width:100%;}
  .btn{min-height:40px;padding:0 18px;}

  .cardTitle,
  .kpiCard .title{word-break:break-word;}

  .legendList{max-height:120px;}
  .chartBox{ height:240px; }

  @media (max-width: 1024px){
    .wrap{max-width:980px}
    .filterRow{ grid-template-columns: 1fr 1fr; }
    .types{ grid-column:1 / span 2; }
    .field{ justify-content:flex-start; }
    .mid{ grid-template-columns:1fr; }
  }

  @media (max-width: 820px){
    .wrap{padding:0 10px}
    .stats4, .stats3{ grid-template-columns: repeat(2, 1fr); }
    .stat .n{font-size:30px}
    .card{padding:10px}
    .chartBox{height:260px}
    .kpiCard .main{ grid-template-columns:1fr; }
  }

  @media (max-width: 560px){
    body{font-size:14px}
    .stats4, .stats3{ grid-template-columns: 1fr; }
    .filterRow{ grid-template-columns:1fr; gap:10px; }
    .types{ padding:10px; }
    .stat{ padding:12px 14px; min-height:70px; }
    .stat .t{font-size:12px}
    .stat .n{font-size:28px}
    .chartBox{height:280px}
    .kpiCard{padding:10px}
    .kpiCard .title{font-size:14px}
    .threshold-meta{ grid-template-columns:1fr; }
    .mini{font-size:12px}
    .pill{font-size:11px}
  }

  @media (max-width: 360px){
    .btn{width:100%}
    .legendName{max-width:220px}
  }

  .card{ overflow:hidden; }
  .mid{ overflow:hidden; }

  .chartBox{
    position:relative;
    width:100%;
    max-width:100%;
    overflow:hidden;
  }

  .chartBox canvas{
    display:block;
    width:100% !important;
    max-width:100% !important;
    height:100% !important;
  }

  html, body{ overflow-x:hidden; }

  .filterPanel{
    border:1px solid rgba(0,0,0,.12);
    border-radius:16px;
    background: rgba(255,255,255,.72);
    backdrop-filter: blur(8px);
    padding:12px 14px;
    margin-bottom:14px;
  }

  .filterHead{
    display:flex;
    align-items:flex-end;
    justify-content:space-between;
    gap:12px;
    padding-bottom:10px;
    margin-bottom:12px;
    border-bottom:1px dashed rgba(0,0,0,.14);
  }
  .filterTitle{font-weight:600;font-size:14px;color:#0f172a}
  .filterSub{font-size:12px;color:var(--muted);margin-top:2px}
  .filterMeta{font-size:12px;color:#334155;line-height:1.45}
  .filterMeta .metaRow{display:block}

  .filterGrid{
    display:grid;
    grid-template-columns: 1fr 1fr 360px;
    gap:12px;
    align-items:stretch;
  }

  .field2{
    background:#fff;
    border:1px solid rgba(0,0,0,.10);
    border-radius:14px;
    padding:10px 12px;
    display:flex;
    flex-direction:column;
    gap:8px;
  }
  .field2 label{
    font-size:12px;
    font-weight:500;
    color:#0f172a;
  }
  .field2 select{
    height:40px;
    width:100%;
    min-width:0;
    border:1px solid #cbd5e1;
    border-radius:12px;
    padding:0 12px;
    background:#fff;
  }

  .types2{
    background:#fff;
    border:1px solid rgba(0,0,0,.10);
    border-radius:14px;
    padding:10px 12px;
    display:flex;
    flex-direction:column;
    gap:10px;
  }
  .types2 .head{
    font-weight:500;
    font-size:12px;
    color:#0f172a;
  }

  .typeGrid{
    display:grid;
    grid-template-columns: 1fr 1fr;
    gap:8px;
  }
  .typeItem{
    display:flex;
    align-items:center;
    gap:10px;
    padding:10px 10px;
    border-radius:12px;
    border:1px solid rgba(0,0,0,.10);
    background:#fff;
    font-size:13px;
    font-weight:400;
    cursor:pointer;
    user-select:none;
  }
  .typeItem:hover{ background:#f7faf7; }
  .typeItem input{ width:18px; height:18px; }

  .filterActions{
    margin-top:12px;
    padding-top:12px;
    border-top:1px dashed rgba(0,0,0,.14);
  }
  .actionLeft{
    display:flex;
    align-items:center;
    gap:12px;
    flex-wrap:wrap;
  }

  .btn2{
    height:40px;
    border:0;
    border-radius:12px;
    background:var(--green);
    color:#fff;
    font-weight:600;
    padding:0 18px;
    cursor:pointer;
  }
  .btn2 { display:none; }
  .btn2:hover{ filter:brightness(0.95); }
  .helper{ font-size:12px; color:var(--muted); }

  @media (max-width: 1024px){
    .filterGrid{ grid-template-columns: 1fr; }
    .filterHead{ flex-direction:column; align-items:flex-start; }
    .typeGrid{ grid-template-columns: 1fr 1fr; }
  }
  @media (max-width: 520px){
    .typeGrid{ grid-template-columns: 1fr; }
    .btn2{ width:100%; }
    .actionLeft{ width:100%; }
  }
</style>
</head>

<body>
<div class="wrap">

<form id="filterForm" method="get" class="filterPanel">

  <div class="filterHead">
    <div>
      <div class="filterTitle">ตัวกรอง Dashboard</div>
      <div class="filterSub">เลือกปีงบ / ทีมพัฒนาคุณภาพ / ประเภทตัวชี้วัด</div>
    </div>

    <!-- ✅ เพิ่มแสดงข้อมูลอัปเดตล่าสุด -->
    <div class="filterMeta">
      <span class="metaRow">ปีงบที่เลือก: <b><?= (int)$fyThai ?></b></span>
      <span class="metaRow">ข้อมูลอัปเดตล่าสุดเมื่อ: <b><?= htmlspecialchars($lastUpdateText, ENT_QUOTES, 'UTF-8') ?></b></span>
    </div>
  </div>

  <div class="filterGrid">
    <div class="field2">
      <label>ปีงบประมาณ</label>
      <select name="fy">
        <?php if (!$fyOptions): ?>
          <option value="<?= (int)$fyThai ?>" selected><?= (int)$fyThai ?></option>
        <?php else: ?>
          <?php foreach($fyOptions as $fy): ?>
            <option value="<?= (int)$fy ?>" <?= ((int)$fyThai === (int)$fy) ? 'selected' : '' ?>>
              <?= (int)$fy ?>
            </option>
          <?php endforeach; ?>
        <?php endif; ?>
      </select>
    </div>

    <div class="field2">
      <label>ทีมพัฒนาคุณภาพ</label>
      <select name="dept">
        <option value="0" <?= $deptId===0?'selected':'' ?>>ทุกทีมพัฒนาคุณภาพ</option>
        <?php foreach($departments as $d): ?>
          <option value="<?= (int)$d['id'] ?>" <?= $deptId===(int)$d['id']?'selected':'' ?>>
            <?= htmlspecialchars((string)$d['name'], ENT_QUOTES, 'UTF-8') ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="types2">
      <div class="head">แสดงตัวชี้วัด</div>

      <div class="typeGrid">
        <?php foreach(['REALTIME'=>'Real time','MONTHLY'=>'รายเดือน','H6'=>'ราย 6 เดือน','H12'=>'ราย 1 ปี'] as $val=>$txt): ?>
          <label class="typeItem">
            <input type="checkbox" name="track[]" value="<?= $val ?>" <?= in_array($val,$trackSel,true)?'checked':'' ?>>
            <span><?= $txt ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="filterActions">
    <div class="actionLeft">
      <button type="submit" class="btn2">ค้นหา</button>
      <div class="helper">* เลือกทีมพัฒนาคุณภาพแล้วจะแสดงเป็นการ์ดตามตัวชี้วัด</div>
    </div>
  </div>

</form>

  <?php if (!$isFiltered): ?>
    <div class="stats4">
      <div class="stat"><div class="t">ตัวชี้วัดทั้งหมด </div><div><span class="n"><?= (int)$overview['kpi_total'] ?></span><span class="u">รายการ</span></div></div>
      <div class="stat"><div class="t">ตัวชี้วัดที่ผ่านเป้าหมาย </div><div><span class="n"><?= (int)$overview['kpi_pass'] ?></span><span class="u">รายการ</span></div></div>
      <div class="stat"><div class="t">ตัวชี้วัดที่ไม่ผ่านเป้าหมาย </div><div><span class="n"><?= (int)$overview['kpi_fail'] ?></span><span class="u">รายการ</span></div></div>
      <div class="stat"><div class="t">ตัวชี้วัดระหว่างติดตาม </div><div><span class="n"><?= (int)$overview['kpi_pending'] ?></span><span class="u">รายการ</span></div></div>
    </div>

    <div class="mid">
      <div class="card">
        <div class="cardTitle">เปรียบเทียบทีมพัฒนาคุณภาพ (% เป้าหมายที่ผ่านของทีมพัฒนาคุณภาพ / เป้าหมายที่กรอกแล้วของทีมพัฒนาคุณภาพ)</div>

        <!-- ✅ FIX: ใส่ id ให้ wrapper เพื่อปรับความสูงตามจำนวนทีมพัฒนาคุณภาพ -->
        <div class="chartBox" id="deptBarWrap"><canvas id="deptBar"></canvas></div>
      </div>
      <div class="card">
        <div class="cardTitle" style="text-align:center">สรุปสถานะเป้าหมายของทีมพัฒนาคุณภาพ</div>
        <div class="failHint" style="text-align:center">นับตาม “เป้าหมายตัวชี้วัด×จำนวนเป้าหมายที่ต้องบันทึก” (ทีมที่ผ่านเป้าหมาย/ทีมที่ไม่ผ่านเป้าหมาย/ทีมไม่บันทึก) · “ค้าง” ไม่นับงวดอนาคต</div>
        <div class="chartBox"><canvas id="orgDonut"></canvas></div>
      </div>
    </div>

    <?php if (empty($rtMonthlyByKpi)): ?>
      <div class="card" style="margin-top:12px">
        <div class="cardTitle">ตัวชี้วัด Realtime — รวมค่าเหตุการณ์รายเดือน  <?= (int)$fyThai ?></div>
        <div class="muted">ไม่มีตัวชี้วัด แบบ Realtime ที่มีเหตุจริงในปีงบนี้</div>
      </div>
    <?php else: ?>
      <?php foreach ($rtMonthlyByKpi as $rt): ?>
        <?php $cid = "rtMonthlyBar_" . (int)$rt['id']; ?>
        <div class="card" style="margin-top:12px">
          <div class="cardTitle">
            ตัวชี้วัด Realtime: <?= htmlspecialchars((string)$rt['name'], ENT_QUOTES, 'UTF-8') ?>
            — รวมค่าเหตุการณ์รายเดือน (ปีงบ <?= (int)$fyThai ?>)
          </div>
          <div class="failHint">· รวมทุกเหตุการณ์ของตัวชี้วัดนี้ต่อเดือน · ถ้าไม่มีเหตุ = 0</div>
          <div class="chartBox"><canvas id="<?= htmlspecialchars($cid, ENT_QUOTES, 'UTF-8') ?>"></canvas></div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>

    <div class="card" style="margin-top:12px">
      <div class="cardTitle">รายการ “ไม่ผ่าน” (จัดกลุ่มตามตัวชี้วัด · ปีงบ <?= (int)$fyThai ?>)</div>
      <div class="failHint">แสดง: ทีมพัฒนาคุณภาพ · ชื่อตัวชี้วัด · เป้าหมาย · งวด/เดือน · ผลเทียบเป้าหมาย (เฉพาะที่ “มีผลแล้ว” และไม่ผ่าน)</div>

      <?php if (!$failKpis): ?>
        <div class="muted">ไม่มีรายการไม่ผ่านในปีงบนี้</div>
      <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:10px">
          <?php foreach ($failKpis as $g): ?>
            <details class="kpiBox">
              <summary>
                <span>
                  <?= htmlspecialchars($g['dept'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($g['kpi'], ENT_QUOTES, 'UTF-8') ?>
                  <span class="pill track" style="margin-left:8px"><?= htmlspecialchars(track_label_short((string)$g['tracking']), ENT_QUOTES, 'UTF-8') ?></span>
                </span>
                <span class="pill fail">ไม่ผ่าน <?= count($g['items']) ?> งวด</span>
              </summary>

              <div class="kpiSub">
                <?php foreach ($g['items'] as $it): ?>
                  <div class="mini">
                    <div class="m1">
                      <?= htmlspecialchars((string)$it['threshold'], ENT_QUOTES, 'UTF-8') ?>
                      <span style="color:#64748b">·</span>
                      <?= htmlspecialchars((string)$it['period'], ENT_QUOTES, 'UTF-8') ?>
                    </div>
                    <div class="m2">
                      ผล: <b><?= htmlspecialchars(fmt_num($it['actual']), ENT_QUOTES, 'UTF-8') ?></b>
                      เป้าหมาย<?= htmlspecialchars((string)$it['op'], ENT_QUOTES, 'UTF-8') ?> <b><?= htmlspecialchars(fmt_num($it['target']), ENT_QUOTES, 'UTF-8') ?></b>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            </details>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <script>
      // ✅ Register datalabels plugin (แสดงตัวเลขบนกราฟ)
      if (window.Chart && window.ChartDataLabels) {
        Chart.register(ChartDataLabels);
      }

      // ===========================
      // ✅ Datalabels utils (ใช้ร่วมทุกกราฟ)
      // ===========================
      const DL_FMT = (value, opt={}) => {
        if (value === null || typeof value === 'undefined') return '';
        const n = Number(value);
        if (!isFinite(n)) return '';
        if (opt.hideZero && Math.abs(n) < 1e-12) return '';
        if (Math.abs(n - Math.round(n)) < 1e-9) return String(Math.round(n));
        return n.toFixed(2).replace(/\.00$/,'').replace(/(\.\d)0$/,'$1');
      };
      const DL_INT = (value, opt={}) => {
        if (value === null || typeof value === 'undefined') return '';
        const n = Number(value);
        if (!isFinite(n)) return '';
        if (opt.hideZero && Math.abs(n) < 1e-12) return '';
        return String(Math.round(n)); // realtime = เหตุ => จำนวนเต็ม
      };
      const DL_COMMON = {
        clamp: true,
        clip: false,
        font: { size: 11, weight: '600' }
      };

      const deptLabels = <?= json_encode($deptLabels, JSON_UNESCAPED_UNICODE) ?>;
      const deptPerc   = <?= json_encode($deptPerc, JSON_UNESCAPED_UNICODE) ?>;

      const PASTEL = [
        '#A7C7E7', '#F7C6C7', '#C1E1C1', '#FFE5B4', '#D7C0F7',
        '#BFEAF5', '#FFD6E8', '#E2F0CB', '#FDE2E4', '#CDE7F0',
        '#EBD8C3', '#D4F0F0', '#FAD9C1', '#E4C1F9', '#C7F9CC',
        '#FFB3C6', '#BEE3BA', '#FFC79C', '#CEC2EB', '#9DD8D4',
        '#C0E4F6', '#FEFFB5', '#A9B5E3', '#C6D9BB', '#AF80C0'
      ];
      function pastelColors(n){
        return Array.from({length:n}, (_,i)=> PASTEL[i % PASTEL.length]);
      }

      // ✅ NEW: ปรับความสูงกราฟเปรียบเทียบทีมพัฒนาคุณภาพตามจำนวนทีม (กันแท่งเบียด)
      const wrap = document.getElementById('deptBarWrap');
      if (wrap) {
        wrap.style.height = Math.max(260, 120 + deptLabels.length * 26) + 'px';
      }

      // ✅ เปรียบเทียบทีม: เลข "อยู่ในแท่ง"
      new Chart(document.getElementById('deptBar'), {
        type: 'bar',
        data: {
          labels: deptLabels,
          datasets: [{
            label: '% ผ่าน',
            data: deptPerc,
            backgroundColor: pastelColors(deptLabels.length),
            borderColor: 'rgba(0,0,0,0.08)',
            borderWidth: 1,
            borderRadius: 8,
            datalabels: {
              ...DL_COMMON,
              anchor: 'center',
              align: 'center',
              formatter: (v)=> DL_FMT(v) + '%'
            }
          }]
        },
        options: {
          indexAxis: 'y',
          responsive: true,
          maintainAspectRatio: false,
          layout: { padding: { top: 14, right: 16, bottom: 6, left: 6 } },
          plugins: {
            legend: { display: false },
            datalabels: { ...DL_COMMON, anchor:'center', align:'center' }
          },
          scales: { x: { beginAtZero: true, max: 100 } }
        }
      });

      // ✅ donut: เลข "อยู่กลางชิ้น"
      const org = <?= json_encode($orgDonut, JSON_UNESCAPED_UNICODE) ?>;
      new Chart(document.getElementById('orgDonut'), {
        type: 'doughnut',
        data: {
          labels: ['เป้าหมายที่ผ่าน', 'เป้าหมายไม่ผ่าน', 'เป้าหมายที่ทีมยังไม่บันทึกข้อมูล'],
          datasets: [{
            data: [org.pass, org.fail, org.pending],
            backgroundColor: ['#C1E1C1', '#F7C6C7', '#FFE5B4'],
            borderColor: '#ffffff',
            borderWidth: 2,
            datalabels: {
              ...DL_COMMON,
              anchor: 'center',
              align: 'center',
              formatter: (v)=> DL_FMT(v)
            }
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          layout: { padding: { top: 10, right: 10, bottom: 10, left: 10 } },
          plugins: {
            legend: { position: 'bottom' },
            datalabels: { ...DL_COMMON, anchor:'center', align:'center' }
          }
        }
      });

      // ✅ realtime bar: กันเลขหายตอนชนเพดาน + ซ่อน 0 + จำนวนเต็ม
      const RT_MONTH_LABELS = <?= json_encode($rtMonthLabelsUi, JSON_UNESCAPED_UNICODE) ?>;
      const RT_BY_KPI = <?= json_encode($rtMonthlyByKpi, JSON_UNESCAPED_UNICODE) ?>;

      if (RT_BY_KPI) {
        Object.values(RT_BY_KPI).forEach(rt => {
          const canvasId = 'rtMonthlyBar_' + rt.id;
          const el = document.getElementById(canvasId);
          if (!el) return;

          new Chart(el, {
            type: 'bar',
            data: {
              labels: RT_MONTH_LABELS,
              datasets: [{
                label: 'รวมค่า (sum_value)',
                data: rt.values || [],
                backgroundColor: pastelColors(RT_MONTH_LABELS.length),
                borderColor: 'rgba(0,0,0,0.08)',
                borderWidth: 1,
                borderRadius: 8,
                datalabels: {
                  ...DL_COMMON,
                  anchor:'end',
                  align:'end',
                  offset: 6,
                  formatter: (v)=> DL_INT(v, { hideZero: true })
                }
              }]
            },
            options: {
              responsive: true,
              maintainAspectRatio: false,
              layout: { padding: { top: 22, right: 12, bottom: 8, left: 8 } }, // ✅ กันโดนตัด
              plugins: {
                legend: { display: false },
                datalabels: { ...DL_COMMON }
              },
              scales: {
                y: {
                  beginAtZero: true,
                  grace: '15%' // ✅ headroom กันชนเพดาน
                }
              }
            }
          });
        });
      }
    </script>

  <?php else: ?>
    <div class="stats3">
      <div class="stat"><div class="t">ตัวชี้วัดทั้งหมด</div><div><span class="n"><?= (int)$kpiTotal ?></span><span class="u">รายการ</span></div></div>
      <div class="stat"><div class="t">ผ่าน (ปีงบ)</div><div><span class="n"><?= (int)$kpiPass ?></span><span class="u">รายการ</span></div></div>
      <div class="stat"><div class="t">ไม่ผ่าน (ปีงบ)</div><div><span class="n"><?= (int)$kpiFail ?></span><span class="u">รายการ</span></div></div>
      <div class="stat"><div class="t">ยังไม่มีผล (ปีงบ)</div><div><span class="n"><?= (int)$kpiPending ?></span><span class="u">รายการ</span></div></div>
    </div>

    <?php if (!$filteredCards): ?>
      <div class="card"><div class="muted">ไม่พบตัวชี้วัดของทีมพัฒนาคุณภาพนี้</div></div>
    <?php else: ?>
      <?php foreach($filteredCards as $c): ?>
        <?php
          $cid = (int)$c['kpi']['id'];
          $canvasId = "chart_" . $cid;

          $successPct = $c['perf']['success_pct'];
          $filled = (int)$c['perf']['filled'];
          $pFilled = (int)$c['perf']['pass'];
          $fFilled = (int)$c['perf']['fail'];

          $kpiStatus = (string)($c['year']['kpi_status'] ?? 'PENDING');
          $statusClass = match($kpiStatus){
            'PASS' => 'status-pass',
            'FAIL' => 'status-fail',
            default => 'status-pending'
          };
          $statusChipClass = match($kpiStatus){
            'PASS' => 'pass',
            'FAIL' => 'fail',
            default => 'wait'
          };
          $statusChipText = match($kpiStatus){
            'PASS' => 'ผ่าน',
            'FAIL' => 'ไม่ผ่าน',
            default => 'ยังไม่มีผล'
          };
        ?>
        <div class="kpiCard <?= htmlspecialchars($statusClass, ENT_QUOTES, 'UTF-8') ?>">
          <div class="title">
            ตัวชี้วัด : <?= htmlspecialchars($c['kpi']['name'], ENT_QUOTES, 'UTF-8') ?>
            <span class="badge" style="margin-left:8px;"><?= htmlspecialchars($c['kpi']['tracking_label'], ENT_QUOTES, 'UTF-8') ?></span>
            <span class="pillStatus <?= htmlspecialchars($statusChipClass, ENT_QUOTES, 'UTF-8') ?>">
              <span class="pillDot"></span>
              <?= htmlspecialchars($statusChipText, ENT_QUOTES, 'UTF-8') ?>
            </span>
          </div>

          <div class="main">
            <div class="card" style="position:relative;z-index:1;">
              <div class="cardTitle"><?= htmlspecialchars($c['kpi']['dept'], ENT_QUOTES, 'UTF-8') ?> · หน่วย: <?= htmlspecialchars($c['kpi']['unit'], ENT_QUOTES, 'UTF-8') ?></div>

              <div class="legendBox" id="legend_<?= (int)$cid ?>">
                <div class="legendTitle">
                  <span>คำอธิบายเส้น/สี</span>
                  <span class="muted">ผลจริง + เป้าหมาย</span>
                </div>
                <div class="legendList"></div>
              </div>

              <div style="height:260px">
                <canvas id="<?= htmlspecialchars($canvasId, ENT_QUOTES, 'UTF-8') ?>"></canvas>
              </div>

              <div class="muted" style="margin-top:8px">
                * กราฟยังคงแบบเดิม: REALTIME/รายเดือน = แสดงรายเดือน · H6/H12 = แสดงตามงวด/ปี
              </div>
            </div>

            <div class="kpi-summary">
              <div class="kpi-summary-head">
                <span>สรุปผล</span>
                <span>ปีงบ <?= (int)$fyThai ?></span>
              </div>

              <div class="kpi-summary-body">

                <div class="success-box">
                  <div class="success-title">เปอร์เซ็นความสำเร็จ (เป้าหมายผ่านที่มีผลแล้ว / เป้าหมายที่บันทึกแล้ว)</div>
                  <div class="success-value"><?= $successPct===null ? '-' : htmlspecialchars((string)$successPct, ENT_QUOTES, 'UTF-8').'%' ?></div>
                  <div class="muted" style="margin-top:6px">
                    มีผลแล้ว <?= $filled ?> งวด · ผ่าน <?= $pFilled ?> · ไม่ผ่าน <?= $fFilled ?>
                  </div>
                </div>

                <div style="font-weight:600;margin-top:6px;color:#0f172a">รายละเอียดเป้าหมาย (ค่าล่าสุด)</div>

                <?php foreach($c['thresholds'] as $t): ?>
                  <?php
                    $isPass = $t['is_pass'];
                    $badge = ($isPass===true) ? 'pass' : (($isPass===false) ? 'fail' : 'wait');
                    $badgeText = ($isPass===true) ? 'ผ่าน' : (($isPass===false) ? 'ไม่ผ่าน' : 'ยังไม่มีข้อมูล');

                    if ($c['kpi']['tracking'] === 'H6') {
                      $targetText = "ครึ่งปีงบ: ".fmt_num($t['half_target'])." | ปีงบ: ".fmt_num($t['full_target'])." (".$t['op'].")";
                    } elseif ($c['kpi']['tracking'] === 'REALTIME' || $c['kpi']['tracking'] === 'MONTHLY') {
                      $targetText =
                        "เป้าหมายที่ใช้เทียบ (งวดล่าสุด): ".fmt_num($t['target_used'])
                        ." | ครึ่งปีงบ: ".fmt_num($t['half_target'])
                        ." | ปีงบ: ".fmt_num($t['full_target'])
                        ." (".$t['op'].")";
                    } else {
                      $targetText = "เป้าหมาย: ".fmt_num($t['full_target'])." (".$t['op'].")";
                    }

                    $latestValText = fmt_num($t['latest_value']);
                  ?>
                  <div class="threshold-item">
                    <div class="threshold-top">
                      <div class="threshold-name"><?= htmlspecialchars($t['name'], ENT_QUOTES, 'UTF-8') ?></div>
                      <div class="tbadge <?= htmlspecialchars($badge, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($badgeText, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <div class="threshold-meta">
                      <div><?= htmlspecialchars($targetText, ENT_QUOTES, 'UTF-8') ?></div>
                      <div>ค่าล่าสุด: <b><?= htmlspecialchars($latestValText, ENT_QUOTES, 'UTF-8') ?></b></div>
                    </div>
                  </div>
                <?php endforeach; ?>

              </div>
            </div>

          </div>
        </div>
      <?php endforeach; ?>

      <script>
        // ✅ Register datalabels plugin (แสดงตัวเลขบนกราฟ)
        if (window.Chart && window.ChartDataLabels) {
          Chart.register(ChartDataLabels);
        }

        // ✅ shared utils (เหมือนหน้า overview)
        const DL_FMT = (value, opt={}) => {
          if (value === null || typeof value === 'undefined') return '';
          const n = Number(value);
          if (!isFinite(n)) return '';
          if (opt.hideZero && Math.abs(n) < 1e-12) return '';
          if (Math.abs(n - Math.round(n)) < 1e-9) return String(Math.round(n));
          return n.toFixed(2).replace(/\.00$/,'').replace(/(\.\d)0$/,'$1');
        };
        const DL_INT = (value, opt={}) => {
          if (value === null || typeof value === 'undefined') return '';
          const n = Number(value);
          if (!isFinite(n)) return '';
          if (opt.hideZero && Math.abs(n) < 1e-12) return '';
          return String(Math.round(n));
        };
        const DL_COMMON = {
          clamp: true,
          clip: false,
          font: { size: 11, weight: '600' }
        };

        const PASTEL = [
          '#A7C7E7', '#F7C6C7', '#C1E1C1', '#FFE5B4', '#D7C0F7',
          '#BFEAF5', '#FFD6E8', '#E2F0CB', '#FDE2E4', '#CDE7F0',
          '#EBD8C3', '#D4F0F0', '#FAD9C1', '#d8a3f7', '#C7F9CC',
          '#FFB3C6', '#BEE3BA', '#FFC79C', '#CEC2EB', '#9DD8D4',
          '#C0E4F6', '#FEFFB5', '#A9B5E3', '#C6D9BB', '#AF80C0'
        ];

        const KPI_CARDS = <?= json_encode($filteredCards, JSON_UNESCAPED_UNICODE) ?>;

        function pickMainType(c){
          if (c.kpi.tracking === 'H6' || c.kpi.tracking === 'H12') return 'bar';
          return (c.labels_ui.length < 3) ? 'bar' : 'line';
        }

        function renderLegendHtml(c, chart){
          const box = document.getElementById('legend_' + c.kpi.id);
          if (!box) return;
          const list = box.querySelector('.legendList');
          if (!list) return;

          list.innerHTML = '';
          c.thresholds.forEach((t, i) => {
            const actualDs = chart.data.datasets[i*2];

            let color = '#111';
            if (actualDs && actualDs.type === 'bar') {
              color = Array.isArray(actualDs.backgroundColor)
                ? (actualDs.backgroundColor[0] || '#111')
                : (actualDs.backgroundColor || '#111');
            } else {
              color = (actualDs && (actualDs.borderColor || actualDs.backgroundColor)) || '#111';
            }

            const row = document.createElement('div');
            row.className = 'legendRow';

            const name = document.createElement('div');
            name.className = 'legendName';
            name.title = t.name;
            name.textContent = t.name;

            const marks = document.createElement('div');
            marks.className = 'legendMarks';

            const m1 = document.createElement('div');
            m1.className = 'mark';
            m1.innerHTML = `<span class="swatch" style="background:${color}"></span><span>ผลจริง</span>`;

            const m2 = document.createElement('div');
            m2.className = 'mark';
            m2.innerHTML = `<span class="dash"></span><span>เป้าหมาย</span>`;

            marks.appendChild(m1);
            marks.appendChild(m2);

            row.appendChild(name);
            row.appendChild(marks);
            list.appendChild(row);
          });
        }

        KPI_CARDS.forEach(c => {
          const el = document.getElementById('chart_' + c.kpi.id);
          if (!el) return;

          const labels = c.labels_ui;
          const mainType = pickMainType(c);
          const datasets = [];

          c.thresholds.forEach((t, i) => {
            const key = String(t.id);
            const actualArr = (c.series && c.series[key]) ? c.series[key] : [];

            const pastel = PASTEL[i % PASTEL.length];

            if (mainType === 'bar') {
              datasets.push({
                type:'bar',
                label:t.name,
                data:actualArr,
                backgroundColor: pastel,
                borderColor: 'rgba(0,0,0,0.08)',
                borderWidth: 1,
                borderRadius: 8,
                datalabels: {
                  ...DL_COMMON,
                  anchor:'end',
                  align:'end',
                  offset: 6,
                  formatter: (v)=> (c.kpi.tracking === 'REALTIME')
                    ? DL_INT(v, { hideZero: true })
                    : DL_FMT(v)
                }
              });
            } else {
              datasets.push({
                type:'line',
                label:t.name,
                data:actualArr,
                spanGaps:true,
                tension:0.25,
                borderColor: pastel,
                pointRadius: 3,
                datalabels: {
                  ...DL_COMMON,
                  anchor: 'end',
                  align: 'top',
                  offset: 4,
                  formatter: (v)=> (c.kpi.tracking === 'REALTIME')
                    ? DL_INT(v, { hideZero: true })
                    : DL_FMT(v)
                }
              });
            }

            const tgt = (c.target_series && c.target_series[key]) ? c.target_series[key] : null;
            datasets.push({
              type: 'line',
              label: 'เป้าหมาย',
              data: (tgt && Array.isArray(tgt.data)) ? tgt.data : [],
              spanGaps: true,
              tension: 0,
              pointRadius: 0,
              borderDash: [6,6],
              borderColor: 'rgba(17,17,17,0.65)',
              // ✅ ไม่ต้องโชว์ตัวเลขบนเส้นเป้าหมาย (กันรก)
              datalabels: { display: false }
            });
          });

          const chart = new Chart(el, {
            data: { labels, datasets },
            options: {
              responsive: true,
              maintainAspectRatio: false,
              interaction: { mode: 'index', intersect: false },
              // ✅ กันเลขหายด้านบนทุกกราฟในหน้า filtered
              layout: { padding: { top: 26, right: 14, bottom: 10, left: 10 } },
              plugins: {
                legend: { display: false },
                tooltip: { enabled: true },
                datalabels: { ...DL_COMMON }
              },
              scales: {
                y: {
                  beginAtZero: true,
                  grace: '18%' // ✅ headroom กันชนเพดาน
                }
              }
            }
          });

          renderLegendHtml(c, chart);
        });
      </script>

    <?php endif; ?>
  <?php endif; ?>

</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('filterForm');
  if (!form) return;

  const controls = form.querySelectorAll('select, input[type="checkbox"], input[type="radio"]');

  let timer = null;
  const submitSoon = () => {
    clearTimeout(timer);
    timer = setTimeout(() => form.submit(), 120);
  };

  controls.forEach(el => {
    if (el.tagName === 'SELECT') {
      el.addEventListener('change', () => form.submit());
      return;
    }
    el.addEventListener('change', submitSoon);
  });
});
</script>
</body>
</html>