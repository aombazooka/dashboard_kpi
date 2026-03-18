<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_role(['STAFF']);

$pdo = db();
$u = current_user();
$deptId = (int)($u['department_id'] ?? 0);

if ($deptId <= 0) {
  flash_set('danger', 'ไม่พบทีมพัฒนาของผู้ใช้');
  redirect('logout.php');
}

$f = flash_get();
if (!function_exists('h')) {
  function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
}

/* =========================================================
   Helpers: fiscal year & (NEW) cutoff rule
   ✅ ปีงบ: ต.ค.–ก.ย.
   ✅ ครึ่งปีงบ (HALF): ต.ค.–ก.พ.
   ✅ NEW RULE:
      - 1–20 ต.ค. = ยังเป็น "ปีงบเดิม"
      - เริ่มปีงบใหม่ตั้งแต่ 21 ต.ค.
   ✅ ยกเลิกการแสดง 2 ปีงบซ้อนทับ (Overlap)

   ✅ UPDATE (ตามที่ขอ):
      - H6 รอบที่ 1 "เปิดกรอก" = 1 ก.พ. – 20 มี.ค.
      - H6 รอบที่ 2 "เปิดกรอก" = 1 ก.ย. – 20 ต.ค.
========================================================= */
function fy_th(DateTime $dt): int {
  $y = (int)$dt->format('Y');
  $m = (int)$dt->format('n');
  $d = (int)$dt->format('j');

  // ✅ ปีงบใหม่เริ่ม 21 ต.ค.
  if ($m > 10) {
    $fyAD = $y + 1;
  } elseif ($m === 10 && $d >= 21) {
    $fyAD = $y + 1;
  } else {
    $fyAD = $y;
  }

  return $fyAD + 543;
}
function fy_ad_from_th(int $fyThai): int { return $fyThai - 543; }

/** ✅ ยกเลิกช่วงซ้อนทับ: ไม่ต้องแสดง 2 ปีงบแล้ว */
function is_oct_overlap(DateTime $now): bool {
  return false;
}

/** เดือนทั้งหมดของ FY: ต.ค.(ปีก่อน) ... ก.ย.(ปีงบ) */
function months_of_fy(int $fyThai): array {
  $fyAD = fy_ad_from_th($fyThai);
  $start = new DateTime(sprintf('%04d-10-01 00:00:00', $fyAD - 1));
  $out = [];
  for ($i=0; $i<12; $i++) {
    $out[] = (clone $start)->modify("+{$i} month")->format('Y-m'); // YYYY-MM
  }
  return $out;
}

function th_month_label(string $ym): string {
  if (!preg_match('/^\d{4}-\d{2}$/', $ym)) return $ym;
  [$y, $m] = explode('-', $ym);
  $y = (int)$y; $m = (int)$m;
  $mNames = [1=>'ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
  $thY = $y + 543;
  return ($mNames[$m] ?? $ym) . ' ' . $thY;
}

function days_between(DateTime $a, DateTime $b): int {
  $a0 = new DateTime($a->format('Y-m-d'));
  $b0 = new DateTime($b->format('Y-m-d'));
  return (int)$a0->diff($b0)->format('%r%a');
}

function clamp_day_to_month(int $year, int $month, int $day): int {
  $last = (int)(new DateTime(sprintf('%04d-%02d-01', $year, $month)))->modify('last day of this month')->format('j');
  return max(1, min($day, $last));
}

/* ===== windows เปิดให้กรอก ตามกติกาของคุณ =====
   ✅ ยัง “กรอกปีเก่าได้ถึง 20 ต.ค.” เหมือนเดิม
   ✅ และ “เริ่มปีใหม่ 21 ต.ค.” ตาม fy_th()
*/
function monthly_open_end(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-10-20 23:59:59', $fyAD)); // ✅ รายเดือนกรอกได้ถึง 20 ต.ค. ของปีงบนี้
}

/**
 * ✅ H6 แยกหน้าต่างตามรอบ (ตามที่กำหนด)
 * รอบที่ 1 (HALF): 1 ก.พ. 00:00 – 20 มี.ค. 23:59
 * รอบที่ 2 (FULL): 1 ก.ย. 00:00 – 20 ต.ค. 23:59
 */
function h6_half_open_start(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-02-01 00:00:00', $fyAD));
}
function h6_half_open_end(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-03-20 23:59:59', $fyAD));
}
function h6_full_open_start(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-09-01 00:00:00', $fyAD));
}
function h6_full_open_end(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-10-20 23:59:59', $fyAD));
}

function h12_open_start(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-09-01 00:00:00', $fyAD)); // ✅ H12 เริ่ม 1 ก.ย.
}
function h12_open_end(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-10-20 23:59:59', $fyAD)); // ✅ ถึง 20 ต.ค.
}

/**
 * คำนวณวันครบกำหนดจาก rule
 * - $periodType: MONTHLY | H6 | H12
 * - $periodKey:
 *   - MONTHLY: YYYY-MM (เดือนที่สรุป)
 *   - H6: FYxxxx-HALF หรือ FYxxxx-FULL
 *   - H12: FYxxxx-FULL
 */
function due_date_for_period(string $periodType, int $fyThai, string $periodKey, ?array $rule): ?DateTime {
  if (!$rule) return null;

  $due_day = (int)($rule['due_day'] ?? 5);
  $due_offset = (string)($rule['due_offset'] ?? 'NEXT_PERIOD'); // NEXT_PERIOD | END_PERIOD
  $fyAD = fy_ad_from_th($fyThai);

  if ($periodType === 'MONTHLY') {
    if (!preg_match('/^\d{4}-\d{2}$/', $periodKey)) return null;
    [$y, $m] = array_map('intval', explode('-', $periodKey));

    if ($due_offset === 'END_PERIOD') {
      $dd = clamp_day_to_month($y, $m, $due_day);
      return new DateTime(sprintf('%04d-%02d-%02d 00:00:00', $y, $m, $dd));
    }

    // NEXT_PERIOD => เดือนถัดไป
    $dt = new DateTime(sprintf('%04d-%02d-01 00:00:00', $y, $m));
    $dt->modify('+1 month');
    $ny = (int)$dt->format('Y'); $nm = (int)$dt->format('m');
    $dd = clamp_day_to_month($ny, $nm, $due_day);
    return new DateTime(sprintf('%04d-%02d-%02d 00:00:00', $ny, $nm, $dd));
  }

  // H6 / H12:
  $isHalf = str_ends_with($periodKey, '-HALF');
  $endMonth = $isHalf ? 2 : 9;
  $endYear = $fyAD;

  if ($due_offset === 'END_PERIOD') {
    $dd = clamp_day_to_month($endYear, $endMonth, $due_day);
    return new DateTime(sprintf('%04d-%02d-%02d 00:00:00', $endYear, $endMonth, $dd));
  }

  // NEXT_PERIOD => เดือนถัดจากสิ้นงวด
  $dt = new DateTime(sprintf('%04d-%02d-01 00:00:00', $endYear, $endMonth));
  $dt->modify('+1 month');
  $ny = (int)$dt->format('Y'); $nm = (int)$dt->format('m');
  $dd = clamp_day_to_month($ny, $nm, $due_day);
  return new DateTime(sprintf('%04d-%02d-%02d 00:00:00', $ny, $nm, $dd));
}

/* =========================================================
   Time context
========================================================= */
//$now = new DateTime('2025-01-04');
$now = new DateTime('now');

// ✅ ยกเลิก overlap แสดงปีเดียวเสมอ
$isOverlap = false;

// FY ตามนิยามใหม่
$fyByDef = fy_th($now);

// คงตัวแปรไว้ให้ไม่พังที่อื่น
$fyOld = $fyByDef - 1;
$fyNew = $fyByDef;

// ✅ แสดงปีเดียว
$fyToShow = [$fyByDef];

/* =========================================================
   Load KPI of department
========================================================= */
$kpis = $pdo->prepare("
  SELECT id, kpi_name, unit, tracking_type, is_active
  FROM kpis
  WHERE department_id=?
  ORDER BY is_active DESC, kpi_name ASC
");
$kpis->execute([$deptId]);
$kpiList = $kpis->fetchAll(PDO::FETCH_ASSOC);

/* =========================================================
   Due rules map
========================================================= */
$dueMap = []; // [kpi_id] => rule
if ($kpiList) {
  $ids = array_map(fn($r)=>(int)$r['id'], $kpiList);
  $in = implode(',', array_fill(0, count($ids), '?'));
  $st = $pdo->prepare("
    SELECT kpi_id, due_day, due_offset, alert_before_days, is_active
    FROM kpi_due_rules
    WHERE kpi_id IN ($in) AND is_active=1
  ");
  $st->execute($ids);
  while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
    $dueMap[(int)$r['kpi_id']] = $r;
  }
}

/* =========================================================
   Prepare keys to fetch entries for FY we will show
========================================================= */
$allKeys = [];
$fyMeta = []; // per FY: monthsToCheck, lastCompleteMonth label

$globalLastCompleteMonth = (clone $now)->modify('first day of this month')->modify('-1 month')->format('Y-m');

foreach ($fyToShow as $fyX) {
  $months = months_of_fy($fyX);

  // รายเดือน: เช็คถึงเดือนก่อนหน้า (global) แต่ต้องเป็นเดือนใน FY นั้นจริง ๆ
  $monthsToCheck = [];
  foreach ($months as $mk) {
    if ($mk <= $globalLastCompleteMonth) $monthsToCheck[] = $mk;
  }

  $fyMeta[$fyX] = [
    'monthsToCheck' => $monthsToCheck,
    'lastCompleteMonth' => $globalLastCompleteMonth,
  ];

  // ✅ MONTHLY ใช้ monthsToCheck (แต่จะประมวลผลทีละเดือนใน build_alerts_for_fy)
  $allKeys = array_merge($allKeys, $monthsToCheck, ['FY'.$fyX.'-HALF', 'FY'.$fyX.'-FULL']);
}

$allKeys = array_values(array_unique($allKeys));

/* =========================================================
   Entries map (ดึง period_key ที่เกี่ยวข้องทั้งหมดของ FY ที่จะแสดง)
========================================================= */
$entriesMap = []; // [kpi_id][period_key] => updated_at
if ($kpiList && $allKeys) {
  $ids = array_map(fn($r)=>(int)$r['id'], $kpiList);
  $in = implode(',', array_fill(0, count($ids), '?'));
  $in2 = implode(',', array_fill(0, count($allKeys), '?'));

  $sql = "
    SELECT kpi_id, period_key, updated_at
    FROM kpi_entries
    WHERE kpi_id IN ($in) AND period_key IN ($in2)
  ";
  $params = array_merge($ids, $allKeys);
  $stE = $pdo->prepare($sql);
  $stE->execute($params);
  while ($r = $stE->fetch(PDO::FETCH_ASSOC)) {
    $entriesMap[(int)$r['kpi_id']][(string)$r['period_key']] = (string)$r['updated_at'];
  }
}

/* =========================================================
   Build alerts for one FY
   ✅ ปรับตามที่ขอ:
      - H6/H12 ใช้ due rule เป็นหลัก (ไม่ผูก window เปิดกรอก)
      - “ยังไม่ถึงช่วงเตือน” ก็ยังแสดงใน “ยังไม่กรอก”
========================================================= */
function build_alerts_for_fy(
  int $fyThai,
  DateTime $now,
  array $kpiList,
  array $entriesMap,
  array $dueMap,
  array $monthsToCheck
): array {
  $alerts_overdue = [];
  $alerts_due_soon = [];
  $alerts_missing = [];
  $needInput = 0;
  $totalActive = 0;

  $monthlyEnd = monthly_open_end($fyThai);

  foreach ($kpiList as $k) {
    $kid = (int)$k['id'];
    $track = (string)$k['tracking_type'];
    $active = ((int)$k['is_active'] === 1);

    if (!$active) continue;
    $totalActive++;

    $rule = $dueMap[$kid] ?? null;
    $alertBefore = (int)($rule['alert_before_days'] ?? 0);

    // ===== MONTHLY (แยกเดือนต่อเดือน) =====
    if ($track === 'MONTHLY') {
      if ($now > $monthlyEnd) continue;

      foreach ($monthsToCheck as $mk) {
        $has = !empty($entriesMap[$kid][$mk]);
        if ($has) continue;

        $needInput++;

        $dueDt = due_date_for_period('MONTHLY', $fyThai, $mk, $rule);
        $days = $dueDt ? days_between($now, $dueDt) : null;

        $payload = [
          'kpi_name' => (string)$k['kpi_name'],
          'track' => 'MONTHLY',
          'period' => 'ค้างเดือน ' . th_month_label($mk),
          'oldest_key' => $mk,
          'due' => $dueDt ? $dueDt->format('d/m/Y') : null,
          'days' => $days,
          'rule_on' => $rule ? 1 : 0,
        ];

        if ($dueDt) {
          if ($days < 0) $alerts_overdue[] = $payload;
          else if ($alertBefore > 0 && $days <= $alertBefore) $alerts_due_soon[] = $payload;
          else $alerts_missing[] = $payload; // ✅ ยังไม่ถึงช่วงเตือนก็อยู่ missing
        } else {
          $alerts_missing[] = $payload;
        }
      }
      continue;
    }

    // ===== REALTIME =====
    if ($track === 'REALTIME') continue;

    // ===== H6 (ใช้ due rule เป็นหลัก ไม่ผูก window) =====
    if ($track === 'H6') {
      $halfKey = 'FY'.$fyThai.'-HALF';
      $fullKey = 'FY'.$fyThai.'-FULL';

      $checkOne = function(string $pkey, string $label) use (
        $kid, $k, $fyThai, $now, $entriesMap, $rule, $alertBefore,
        &$needInput, &$alerts_overdue, &$alerts_due_soon, &$alerts_missing
      ): void {
        $has = !empty($entriesMap[$kid][$pkey]);
        if ($has) return;

        $needInput++;

        $dueDt = due_date_for_period('H6', $fyThai, $pkey, $rule);
        $days = $dueDt ? days_between($now, $dueDt) : null;

        $payload = [
          'kpi_name' => (string)$k['kpi_name'],
          'track' => 'H6',
          'period' => $label,
          'oldest_key' => $pkey,
          'due' => $dueDt ? $dueDt->format('d/m/Y') : null,
          'days' => $days,
          'rule_on' => $rule ? 1 : 0,
        ];

        if ($dueDt) {
          if ($days < 0) $alerts_overdue[] = $payload;
          else if ($alertBefore > 0 && $days <= $alertBefore) $alerts_due_soon[] = $payload;
          else $alerts_missing[] = $payload; // ✅ ยังไม่ถึงช่วงเตือนก็อยู่ missing
        } else {
          $alerts_missing[] = $payload;
        }
      };

      $checkOne($halfKey, 'รอบครึ่งปีงบ (1 ก.พ.–20 มี.ค.)');
      $checkOne($fullKey, 'รอบปีงบ (1 ก.ย.–20 ต.ค.)');
      continue;
    }

    // ===== H12 (ใช้ due rule เป็นหลัก ไม่ผูก window) =====
    if ($track === 'H12') {
      $pkey = 'FY'.$fyThai.'-FULL';
      $has = !empty($entriesMap[$kid][$pkey]);
      if ($has) continue;

      $needInput++;

      $dueDt = due_date_for_period('H12', $fyThai, $pkey, $rule);
      $days = $dueDt ? days_between($now, $dueDt) : null;

      $payload = [
        'kpi_name' => (string)$k['kpi_name'],
        'track' => 'H12',
        'period' => 'รอบปีงบ (ต.ค.–ก.ย.)',
        'oldest_key' => $pkey,
        'due' => $dueDt ? $dueDt->format('d/m/Y') : null,
        'days' => $days,
        'rule_on' => $rule ? 1 : 0,
      ];

      if ($dueDt) {
        if ($days < 0) $alerts_overdue[] = $payload;
        else if ($alertBefore > 0 && $days <= $alertBefore) $alerts_due_soon[] = $payload;
        else $alerts_missing[] = $payload; // ✅ ยังไม่ถึงช่วงเตือนก็อยู่ missing
      } else {
        $alerts_missing[] = $payload;
      }
      continue;
    }
  }

  usort($alerts_overdue, fn($a,$b)=> ($a['days'] ?? 0) <=> ($b['days'] ?? 0));
  usort($alerts_due_soon, fn($a,$b)=> ($a['days'] ?? 9999) <=> ($b['days'] ?? 9999));
  usort($alerts_missing, fn($a,$b)=> strcmp((string)$a['kpi_name'], (string)$b['kpi_name']));

  return [
    'totalActive' => $totalActive,
    'needInput' => $needInput,
    'overdue' => $alerts_overdue,
    'dueSoon' => $alerts_due_soon,
    'missing' => $alerts_missing,
  ];
}

function alert_table(array $rows): string {
  if (!$rows) return '<div class="kpi-sub">— ไม่มีรายการ —</div>';

  $html = '<div style="overflow:auto;margin-top:10px;">';
  $html .= '<table class="table" style="min-width:900px;">';
  $html .= '<thead><tr>'
    . '<th style="width:38%;">KPI</th>'
    . '<th style="width:12%;">ประเภท</th>'
    . '<th>งวด/สถานะ</th>'
    . '<th style="width:14%;">ครบกำหนด</th>'
    . '<th style="width:12%;">เหลือ/เกิน</th>'
    . '</tr></thead><tbody>';

  foreach ($rows as $r) {
    $due = $r['due'] ? h((string)$r['due']) : '<span class="kpi-sub">ไม่ได้ตั้ง rule</span>';
    $days = $r['days'];
    if ($days === null) $dtext = '<span class="kpi-sub">—</span>';
    else if ($days < 0) $dtext = '<span style="color:#b91c1c;font-weight:600;">เกิน '.h((string)abs((int)$days)).' วัน</span>';
    else $dtext = '<span style="color:#065f46;font-weight:600;">เหลือ '.h((string)(int)$days).' วัน</span>';

    $html .= '<tr>'
      . '<td style="font-weight:600;">'.h((string)$r['kpi_name']).'</td>'
      . '<td>'.h((string)$r['track']).'</td>'
      . '<td>'.h((string)$r['period']).'</td>'
      . '<td>'.$due.'</td>'
      . '<td>'.$dtext.'</td>'
      . '</tr>';
  }

  $html .= '</tbody></table></div>';
  return $html;
}

/* =========================================================
   Compute alerts for each FY to show
========================================================= */
$fyBlocks = []; // [fy => data]
foreach ($fyToShow as $fyX) {
  $monthsToCheck = $fyMeta[$fyX]['monthsToCheck'] ?? [];
  $fyBlocks[$fyX] = build_alerts_for_fy($fyX, $now, $kpiList, $entriesMap, $dueMap, $monthsToCheck);
}

?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Staff • Dashboard</title>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;600;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <style>
    /* ===== ปรับ font-weight ให้บางลง/อ่านง่ายขึ้น ===== */
    .stat-row{display:flex;gap:10px;flex-wrap:wrap}
    .stat{flex:1;min-width:220px;border:1px solid var(--line);border-radius:14px;padding:12px;background:#fff}
    .stat .n{font-size:26px;font-weight:600}
    .stat .t{color:#4b5563;font-weight:400;margin-top:2px}

    /* ลดความหนาของตัวหนาในบอดี้โดยรวม */
    b, strong{font-weight:600}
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
        <h1 class="card-title">Dashboard แจ้งตือน</h1>
        <div class="kpi-sub">
          ปีงบสำหรับแจ้งเตือน: <b><?= (int)$fyByDef ?></b>
          <br>• กติกา: วันที่ <b>1–20 ต.ค.</b> ยังแสดงเป็น “ปีงบเดิม” และแสดงปีงบใหม่วันที่ <b>21 ต.ค.</b>
          <br>• รายเดือน: แสดงรายการ “ค้างรายเดือน” แบบแยกทีละเดือน จนถึง <?= h(th_month_label($globalLastCompleteMonth)) ?> (เฉพาะเดือนที่อยู่ในปีงบที่แสดง)
        </div>
      </div>
    </div>

    <div class="card-body" style="display:grid;gap:14px;">

      <?php foreach ($fyToShow as $fyX): ?>
        <?php
          $b = $fyBlocks[$fyX];
          $monthsToCheck = $fyMeta[$fyX]['monthsToCheck'] ?? [];
          $lastCompleteMonth = $fyMeta[$fyX]['lastCompleteMonth'] ?? $globalLastCompleteMonth;
        ?>

        <div class="kpi-tile" style="border:2px solid rgba(0,0,0,.06);">
          <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-end;">
            <div>
              <div class="kpi-label" style="font-weight:600;color:#0f172a;">
                ปีงบ <span style="color:#16553d;"><?= (int)$fyX ?></span>
              </div>
              <div class="kpi-sub" style="margin-top:4px;">
                <?php if ($monthsToCheck): ?>
                  รายเดือนเช็คเดือนในปีงบนี้ถึง <?= h(th_month_label($lastCompleteMonth)) ?>
                <?php else: ?>
                  รายเดือน: ยังไม่มีเดือนในปีงบนี้ที่ต้องเช็ค (เดือนก่อนหน้าไม่อยู่ในปีงบนี้)
                <?php endif; ?>
              </div>
            </div>

            <!-- ✅ ไม่ใช้แท็ก badge แล้ว -->
            <div class="kpi-sub" style="text-align:right;">
              KPI Active: <b><?= (int)$b['totalActive'] ?></b>
              <br>
              <?php if ((int)$b['needInput'] > 0): ?>
                ต้องกรอก: <b style="color:#92400e;"><?= (int)$b['needInput'] ?></b>
              <?php else: ?>
                <b style="color:#065f46;">ไม่มีรายการต้องกรอก</b>
              <?php endif; ?>
            </div>
          </div>

          <div class="stat-row" style="margin-top:12px;">
            <div class="stat">
              <div class="n"><?= (int)count($b['overdue']) ?></div>
              <div class="t">เลยกำหนด</div>
            </div>
            <div class="stat">
              <div class="n"><?= (int)count($b['dueSoon']) ?></div>
              <div class="t">ใกล้ถึงกำหนด</div>
            </div>
            <div class="stat">
              <div class="n"><?= (int)count($b['missing']) ?></div>
              <div class="t">ยังไม่กรอก</div>
            </div>
          </div>

          <div class="kpi-tile" style="margin-top:12px;">
            <div class="kpi-label" style="font-weight:600;color:#991b1b;">เลยกำหนด</div>
            <div class="kpi-sub">* ถ้า KPI ไม่ได้ตั้ง Alert rule จะไม่สามารถคำนวณวันครบกำหนดได้</div>
            <?= alert_table($b['overdue']) ?>
          </div>

          <div class="kpi-tile">
            <div class="kpi-label" style="font-weight:600;color:#92400e;">ใกล้ถึงกำหนด</div>
            <?= alert_table($b['dueSoon']) ?>
          </div>

          <div class="kpi-tile">
            <div class="kpi-label" style="font-weight:600;color:#16553d;">ยังไม่กรอก</div>
            <?= alert_table($b['missing']) ?>
          </div>

          <div class="kpi-sub" style="margin-top:8px;">
            หมายเหตุ (ปีงบ <?= (int)$fyX ?>):
            <br>• รายเดือน: กรอก/แก้ไขได้ถึง <b>20 ต.ค.</b> ของปีงบนี้
            <br>• H6 รอบครึ่งปีงบ: เปิดให้กรอก <b>1 ก.พ.–20 มี.ค.</b> ของปีงบนี้
            <br>• H6 รอบปีงบ: เปิดให้กรอก <b>1 ก.ย.–20 ต.ค.</b> ของปีงบนี้
            <br>• H12: เปิดให้กรอก <b>1 ก.ย.–20 ต.ค.</b> ของปีงบนี้
          </div>
        </div>

      <?php endforeach; ?>

      <div class="kpi-sub">
        หมายเหตุรวม:
        <br>• หน้า Dashboard นี้เป็น “หน้าแจ้งเตือน” เท่านั้น
      </div>

    </div>
  </div>

</div>
</body>
</html>