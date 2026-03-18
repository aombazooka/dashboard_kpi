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

/* =========================
   FY helpers (ปีงบ = ต.ค.–ก.ย.)
========================= */
function fy_th(DateTime $dt): int {
  $y = (int)$dt->format('Y');
  $m = (int)$dt->format('n');
  $fyAD = ($m >= 10) ? ($y + 1) : $y;
  return $fyAD + 543;
}
function fy_ad_from_th(int $fyThai): int { return $fyThai - 543; }

/**
 * ✅ ปีงบสำหรับ “การกรอก” (MONTHLY/H6/H12)
 * - 1–20 ต.ค. ให้ยังกรอกปีเดิม (FY-1)
 * - หลัง 21 ต.ค. ค่อยเปลี่ยนเป็นปีงบใหม่
 * * REALTIME ไม่ใช้ตัวนี้ (ใช้ปีงบปกติ)
 */
function fy_input_for_nonrealtime(DateTime $now): int {
  $fyNormal = fy_th($now);
  $m = (int)$now->format('n');
  $d = (int)$now->format('j');
  if ($m === 10 && $d <= 20) return $fyNormal - 1;
  return $fyNormal;
}

function th_date(DateTime $dt): string {
  $mNames = [1=>'ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
  $m = (int)$dt->format('n');
  $d = (int)$dt->format('j');
  $yTh = (int)$dt->format('Y') + 543;
  return $d . ' ' . ($mNames[$m] ?? (string)$m) . ' ' . $yTh;
}

function months_of_fy(int $fyThai): array {
  // FY Thai -> เดือนในปีงบ (ต.ค.–ก.ย.) รวม 12 เดือน
  $fyAD = fy_ad_from_th($fyThai);
  $start = new DateTime(sprintf('%04d-10-01 00:00:00', $fyAD - 1));
  $mNames = [1=>'ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
  $out = [];
  for ($i=0; $i<12; $i++) {
    $dt = (clone $start)->modify("+{$i} month");
    $key = $dt->format('Y-m');
    $out[] = [
      'key' => $key,
      'label' => ($mNames[(int)$dt->format('n')] ?? $key) . ' ' . ((int)$dt->format('Y') + 543),
    ];
  }
  return $out;
}

function badge_html(string $text, string $kind=''): string {
  $cls = 'badge';
  if ($kind === 'pass') $cls .= ' pass';
  if ($kind === 'fail') $cls .= ' fail';
  if ($kind === 'warn') $cls .= ' warn';
  return '<span class="'.$cls.'">'.h($text).'</span>';
}

function fy_th_from_year_month(string $ym): ?int {
  if (!preg_match('/^(\d{4})-(\d{2})$/', $ym, $m)) return null;
  $y = (int)$m[1];
  $mon = (int)$m[2];
  $fyAD = ($mon >= 10) ? ($y + 1) : $y;
  return $fyAD + 543;
}

/* =========================
   ✅ Windows ที่ “อนุญาตให้กรอก”
========================= */
function monthly_end_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-10-20 23:59:59', $fyAD)); // 20 ต.ค. ของ FYAD
}

/** ✅ H6 รอบ 1 (HALF): 1 ก.พ. – 20 มี.ค. (ปกติ)
    ✅ EXCEPTION: เฉพาะปีงบ 2569 ให้เปิดถึง 20 เม.ย. */
function h6_half_window_start_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-02-01 00:00:00', $fyAD));
}
function h6_half_window_end_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);

  // ✅ เฉพาะปีงบ 2569: รอบครึ่งปีงบประมาณเปิดให้กรอกถึง 20 ต.ค.
  if ($fyThai === 2569) {
    return new DateTime(sprintf('%04d-04-20 23:59:59', $fyAD));
  }

  // ค่าเดิม
  return new DateTime(sprintf('%04d-03-20 23:59:59', $fyAD));
}

/** ✅ H6 รอบ 2 (FULL): 1 ก.ย. – 20 ต.ค. */
function h6_full_window_start_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-09-01 00:00:00', $fyAD));
}
function h6_full_window_end_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-10-20 23:59:59', $fyAD));
}

/** ✅ H12: 1 ก.ย. – 20 ต.ค. */
function h12_window_start_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-09-01 00:00:00', $fyAD));
}
function h12_window_end_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-10-20 23:59:59', $fyAD));
}

function is_between_inclusive(DateTime $now, DateTime $start, DateTime $end): bool {
  return ($now >= $start) && ($now <= $end);
}

/* =========================
   Time
========================= */
//$now = new DateTime('2026-04-21');
$now = new DateTime('now');

$fyNormal = fy_th($now);                    // ✅ ปีงบตามนิยามปกติ (REALTIME ใช้ตัวนี้)
$fyInput  = fy_input_for_nonrealtime($now); // ✅ ปีงบสำหรับการกรอก MONTHLY/H6/H12 (เลื่อนถึง 20 ต.ค.)

$currentFY = $fyInput;  // ✅ หน้านี้แสดง/กรอง “ปีงบที่กรอกได้” เป็นหลัก
$prevFY    = $currentFY - 1;

// ช่วงซ้อนทับ 1–20 ต.ค. (สำหรับ non-realtime)
$isOctOverlap = ((int)$now->format('n') === 10) && ((int)$now->format('j') <= 20);

/* =========================================================
   FY dropdown
========================================================= */
$fyOptions = [];
$fyOptions[$currentFY] = true;
if ($isOctOverlap) $fyOptions[$prevFY] = true;
$fyOptions[$fyNormal] = true;

/* =========================================================
   KPI ids ของหน่วยงาน (ใช้สำหรับค้นหา period_key ย้อนหลัง)
========================================================= */
$stIds = $pdo->prepare("SELECT id FROM kpis WHERE department_id=?");
$stIds->execute([$deptId]);
$kpiIds = array_map(fn($r)=>(int)$r['id'], $stIds->fetchAll(PDO::FETCH_ASSOC));

if ($kpiIds) {
  $inKpi = implode(',', array_fill(0, count($kpiIds), '?'));

  $stPk = $pdo->prepare("
    SELECT DISTINCT period_key
    FROM kpi_entries
    WHERE kpi_id IN ($inKpi)
  ");
  $stPk->execute($kpiIds);

  while ($r = $stPk->fetch(PDO::FETCH_ASSOC)) {
    $pk = (string)($r['period_key'] ?? '');
    if ($pk === '') continue;

    if (preg_match('/^FY(\d{4})-(HALF|FULL)$/', $pk, $m)) {
      $fyOptions[(int)$m[1]] = true;
      continue;
    }

    $fyFromYm = fy_th_from_year_month($pk);
    if ($fyFromYm !== null) {
      $fyOptions[$fyFromYm] = true;
      continue;
    }
  }
}

$fyYears = array_keys($fyOptions);
sort($fyYears);
$fyYears = array_reverse($fyYears);

$fy = (int)($_GET['fy'] ?? $currentFY);
if (!isset($fyOptions[$fy])) $fy = $currentFY;

/* =========================================================
   ✅ KPI ของหน่วยงาน + ชื่อ KPI ตามปีงบที่เลือก
   - show_name = ชื่อ "ล่าสุด <= ปีที่เลือก" (kpi_names) -> fallback เป็นชื่อฐาน
   - has_exact = ปีนี้มี record หรือไม่
   - has_any   = เคยมี record ใน kpi_names หรือไม่
========================================================= */
$stKpis = $pdo->prepare("
  SELECT
    k.id,
    k.kpi_name AS base_name,
    k.unit,
    k.tracking_type,
    k.is_active,

    COALESCE(
      (SELECT kn2.display_name
       FROM kpi_names kn2
       WHERE kn2.kpi_id = k.id AND kn2.fiscal_year_th <= ?
       ORDER BY kn2.fiscal_year_th DESC
       LIMIT 1),
      k.kpi_name
    ) AS show_name,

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
  WHERE k.department_id=?
  ORDER BY k.is_active DESC, show_name ASC
");
$stKpis->execute([$fy, $fy, $deptId]);
$kpiList = $stKpis->fetchAll(PDO::FETCH_ASSOC);

$kpiIds = [];
if ($kpiList) $kpiIds = array_map(fn($r)=>(int)$r['id'], $kpiList);

/* =========================================================
   เตรียม months / entriesMap ของปีที่เลือก
========================================================= */
$monthsFY = months_of_fy($fy);
$monthKeysInFY = array_map(fn($x)=>$x['key'], $monthsFY);

// รายเดือน: FY ปัจจุบัน ใช้ logic เดิม (grace 1 เดือน) เพื่อไม่เช็ค “เดือนปัจจุบัน”
$lastCompleteMonth = (clone $now)
  ->modify('first day of this month')
  ->modify('+1 month')
  ->modify('-1 month')
  ->format('Y-m');

// map ของ entries
$entriesMap = []; // [kpi_id][period_key] => true

if ($kpiIds) {
  $inKpi = implode(',', array_fill(0, count($kpiIds), '?'));

  // MONTHLY entries ของ FY ที่เลือก (period_key = YYYY-MM)
  $inMonth = implode(',', array_fill(0, count($monthKeysInFY), '?'));
  $sql = "
    SELECT kpi_id, period_key
    FROM kpi_entries
    WHERE kpi_id IN ($inKpi)
      AND period_key IN ($inMonth)
  ";
  $params = array_merge($kpiIds, $monthKeysInFY);
  $st = $pdo->prepare($sql);
  $st->execute($params);
  while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
    $entriesMap[(int)$r['kpi_id']][(string)$r['period_key']] = true;
  }

  // H6/H12 entries
  $halfKey = 'FY'.$fy.'-HALF';
  $fullKey = 'FY'.$fy.'-FULL';
  $sql2 = "
    SELECT kpi_id, period_key
    FROM kpi_entries
    WHERE kpi_id IN ($inKpi)
      AND period_key IN (?,?)
  ";
  $params2 = array_merge($kpiIds, [$halfKey, $fullKey]);
  $st2 = $pdo->prepare($sql2);
  $st2->execute($params2);
  while ($r = $st2->fetch(PDO::FETCH_ASSOC)) {
    $entriesMap[(int)$r['kpi_id']][(string)$r['period_key']] = true;
  }
}
?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Staff • KPI ของทีมพัฒนา</title>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;600;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <style>
    /* =========================
       ลดความหนา font-weight (เหมือนที่ปรับไฟล์อื่น)
    ========================= */
    .badge{font-weight:600;}
    .table th{font-weight:600;}
    .table td{font-weight:400;}
    .kpi-name{font-weight:600;}
    .kpi-track{font-weight:400; color:#6b7280;}
    .hint-red{font-weight:600;}
    .hint-green{font-weight:600;}
    .btn{font-weight:600;}
    .btn.secondary{font-weight:600;}
    b,strong{font-weight:600;}

    /* ✅ tag แสดงแหล่งชื่อ KPI */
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
        <h1 class="card-title">KPI ของทีมพัฒนา</h1>
        <div class="kpi-sub">
          ตารางสถานะการกรอก • ปีงบ = ต.ค.–ก.ย. • ครึ่งปีงบ = ต.ค.–ก.พ.
          <?php if ($isOctOverlap): ?>
            • <span class="kpi-sub hint-green" style="color:#027a48;">
              ช่วง 1–20 ต.ค.: รายเดือน/H6/H12 ของปีงบเดิม <?= (int)$currentFY ?> ยัง “ต่อเวลา” ได้ถึง 20 ต.ค. และปีงบใหม่เริ่มกรอกหลัง 21 ต.ค.
            </span>
          <?php endif; ?>
        </div>
        <div class="kpi-sub" style="margin-top:4px;">
          * หมายเหตุ: Real-time สามารถกรอกข้อมูลเมื่อมีเหตุได้ตลอด (ไม่ผูกกับปีงบที่เลือก)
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
      <table class="table" style="min-width:860px;">
        <thead>
          <tr>
            <th style="width:40%;">ชื่อตัวชี้วัด</th>
            <th style="width:12%;">สถานะ</th>
            <th>ผลติดตาม</th>
            <th style="width:10%;">รายละเอียด</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$kpiList): ?>
          <tr><td colspan="4" class="kpi-sub">ยังไม่มี KPI ในทีมพัฒนานี้</td></tr>
        <?php endif; ?>

        <?php foreach ($kpiList as $k): ?>
          <?php
            $kid = (int)$k['id'];

            // ✅ ใช้ชื่อ KPI ตามปีงบที่เลือก
            $showName = (string)($k['show_name'] ?? '');
            $baseName = (string)($k['base_name'] ?? '');

            $track = (string)$k['tracking_type'];
            $active = ((int)$k['is_active'] === 1);

            $hasExact = ((int)($k['has_exact'] ?? 0) === 1);
            $hasAny   = ((int)($k['has_any'] ?? 0) === 1);

            // tag แสดงแหล่งชื่อ
            $tagText  = 'ชื่อฐาน';
            $tagClass = 'tag gray';
            if ($hasExact) { $tagText='ชื่อปีงบนี้'; $tagClass='tag'; }
            elseif ($hasAny) { $tagText='ชื่อปีล่าสุด'; $tagClass='tag blue'; }

            $statusBadge = $active ? badge_html('ใช้งาน','pass') : badge_html('ปิดใช้งาน','warn');

            $detailUrl = 'staff_kpi_detail.php?kpi_id=' . $kid . '&fy=' . $fy;
            $entryUrlBase  = 'staff_kpi_entry.php?kpi_id=' . $kid;

            // ✅ คุมสิทธิ์ “กรอก” ตามประเภท + ปีที่เลือก
            $canWrite = false;
            $readOnlyHint = '';

            // ✅ สำหรับ H6 แยกสิทธิ์ตามรอบ
            $canWriteHalf = false;
            $canWriteFull = false;
            $wsHalf = null; $weHalf = null; $wsFull = null; $weFull = null;

            if (!$active) {
              $canWrite = false;
              $readOnlyHint = '';
            } else {
              if ($track === 'REALTIME') {
                $canWrite = true;

              } elseif ($track === 'MONTHLY') {
                $canWrite = ($fy === $currentFY) || ($isOctOverlap && $fy === $prevFY);
                if (!$canWrite) $readOnlyHint = '(ดูย้อนหลังได้ • ห้ามบันทึกย้อนหลัง)';

              } elseif ($track === 'H6') {
                $wsHalf = h6_half_window_start_dt($fy);
                $weHalf = h6_half_window_end_dt($fy);
                $wsFull = h6_full_window_start_dt($fy);
                $weFull = h6_full_window_end_dt($fy);

                $canWriteHalf = is_between_inclusive($now, $wsHalf, $weHalf);
                $canWriteFull = is_between_inclusive($now, $wsFull, $weFull);

                $canWrite = $canWriteHalf || $canWriteFull;

                if (!$canWrite) {
                  if ($now < $wsHalf) $readOnlyHint = 'ยังไม่ถึงรอบ • เริ่มกรอกได้ '.th_date($wsHalf);
                  elseif ($now < $wsFull) $readOnlyHint = 'ยังไม่ถึงรอบที่ 2 • เริ่มกรอกได้ '.th_date($wsFull);
                  else $readOnlyHint = '(อ่านอย่างเดียว • เลยช่วงกรอกแล้ว)';
                }

              } elseif ($track === 'H12') {
                $ws = h12_window_start_dt($fy);
                $we = h12_window_end_dt($fy);
                $canWrite = is_between_inclusive($now, $ws, $we);
                if (!$canWrite) {
                  if ($now < $ws) $readOnlyHint = 'ยังไม่ถึงรอบ • เริ่มกรอกได้ '.th_date($ws);
                  else $readOnlyHint = '(อ่านอย่างเดียว • เลยช่วงกรอกแล้ว)';
                }
              }
            }

            if (!$active) {
              $resultHtml = '<span class="kpi-sub">—</span>';

            } elseif ($track === 'REALTIME') {
              $resultHtml = $canWrite
                ? '<a class="btn secondary" style="width:auto;" href="'.h($entryUrlBase).'">บันทึกข้อมูล</a>'
                : '<span class="kpi-sub">'.h($readOnlyHint).'</span>';

            } elseif ($track === 'MONTHLY') {
              $missing = [];
              foreach ($monthsFY as $m) {
                $mk = $m['key'];

                if ($fy === $currentFY && $mk > $lastCompleteMonth) continue;

                $has = !empty($entriesMap[$kid][$mk]);
                if (!$has) $missing[] = $m['label'];
              }

              if (!$missing) {
                $resultHtml = badge_html('กรอกครบแล้ว','pass');
              } else {
                $count = count($missing);
                $listShort = implode(', ', array_slice($missing, 0, 3));
                if ($count > 3) $listShort .= ' …';

                $resultHtml =
                  '<div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">'
                  . '<span class="kpi-sub">ยังไม่ได้บันทึก <b>'.$count.'</b> เดือน: '.h($listShort).'</span>'
                  . ($canWrite
                      ? '<a class="btn secondary" style="width:auto;" href="'.h($entryUrlBase).'">บันทึกข้อมูล</a>'
                      : '<span class="kpi-sub hint-red" style="color:#b42318;">'.h($readOnlyHint).'</span>'
                    )
                  . '</div>';
              }

            } elseif ($track === 'H6') {
              $halfKey = 'FY'.$fy.'-HALF';
              $fullKey = 'FY'.$fy.'-FULL';

              $halfHas = !empty($entriesMap[$kid][$halfKey]);
              $fullHas = !empty($entriesMap[$kid][$fullKey]);

              $inHalf = ($wsHalf instanceof DateTime && $weHalf instanceof DateTime) ? is_between_inclusive($now, $wsHalf, $weHalf) : false;
              $inFull = ($wsFull instanceof DateTime && $weFull instanceof DateTime) ? is_between_inclusive($now, $wsFull, $weFull) : false;

              // label ให้ตรงกับ "ช่วงกรอก" ใหม่
              $halfLabel = 'รอบครึ่งปีงบประมาณ (ต.ค.-ก.พ.)';
              $fullLabel = 'รอบปีงบประมาณ (ต.ค.-ก.ย.)';

              if (!$inHalf) {
                if ($wsHalf instanceof DateTime && $now < $wsHalf) {
                  $halfLine = '<div class="kpi-sub">• '.$halfLabel.': <span class="hint-red" style="color:#b42318;">ยังไม่ถึงรอบ • เริ่มกรอกได้ '.h(th_date($wsHalf)).'</span></div>';
                } else {
                  $halfLine = '<div class="kpi-sub">• '.$halfLabel.': <span class="hint-red" style="color:#b42318;">(อ่านอย่างเดียว • เลยช่วงกรอกแล้ว)</span></div>';
                }
              } else {
                $halfLine = '<div class="kpi-sub">• '.$halfLabel.': '
                  . ($halfHas ? badge_html('กรอกแล้ว','pass') : badge_html('ยังไม่กรอก','warn'))
                  . ' <a class="btn secondary" style="width:auto;margin-left:8px;" href="'.h($entryUrlBase.'&fy='.$fy.'&round=HALF').'">บันทึก</a>'
                  . '</div>';
              }

              if (!$inFull) {
                if ($wsFull instanceof DateTime && $now < $wsFull) {
                  $fullLine = '<div class="kpi-sub">• '.$fullLabel.': <span class="hint-red" style="color:#b42318;">ยังไม่ถึงรอบ • เริ่มกรอกได้ '.h(th_date($wsFull)).'</span></div>';
                } else {
                  $fullLine = '<div class="kpi-sub">• '.$fullLabel.': <span class="hint-red" style="color:#b42318;">(อ่านอย่างเดียว • เลยช่วงกรอกแล้ว)</span></div>';
                }
              } else {
                $fullLine = '<div class="kpi-sub">• '.$fullLabel.': '
                  . ($fullHas ? badge_html('กรอกแล้ว','pass') : badge_html('ยังไม่กรอก','warn'))
                  . ' <a class="btn secondary" style="width:auto;margin-left:8px;" href="'.h($entryUrlBase.'&fy='.$fy.'&round=FULL').'">บันทึก</a>'
                  . '</div>';
              }

              $wsHalfTxt = ($wsHalf instanceof DateTime) ? th_date($wsHalf) : '-';
              $weHalfTxt = ($weHalf instanceof DateTime) ? th_date($weHalf) : '-';
              $wsFullTxt = ($wsFull instanceof DateTime) ? th_date($wsFull) : '-';
              $weFullTxt = ($weFull instanceof DateTime) ? th_date($weFull) : '-';

              $resultHtml =
                '<div style="display:grid; gap:6px;">'
                . $halfLine
                . $fullLine
                . '<div class="kpi-sub" style="opacity:.85;">*สามารถเปิดกรอก รอบครึ่งปีงบประมาณ : '.h($wsHalfTxt).' – '.h($weHalfTxt).' · รอบปีงบประมาณ: '.h($wsFullTxt).' – '.h($weFullTxt).'</div>'
                . '</div>';

            } elseif ($track === 'H12') {
              $fullKey = 'FY'.$fy.'-FULL';

              $ws = h12_window_start_dt($fy);
              $we = h12_window_end_dt($fy);

              $wsTxt = th_date($ws);
              $weTxt = th_date($we);

              $inWindow = is_between_inclusive($now, $ws, $we);
              $has = !empty($entriesMap[$kid][$fullKey]);

              if (!$inWindow) {
                if ($now < $ws) {
                  $line = '<div class="kpi-sub">• รอบปีงบประมาณ (ต.ค.–ก.ย.): <span class="hint-red" style="color:#b42318;">ยังไม่ถึงรอบ • เริ่มกรอกได้ '.h($wsTxt).'</span></div>';
                } else {
                  $line = '<div class="kpi-sub">• รอบปีงบประมาณ (ต.ค.–ก.ย.): <span class="hint-red" style="color:#b42318;">(อ่านอย่างเดียว • เลยช่วงกรอกแล้ว)</span></div>';
                }
              } else {
                $line = '<div class="kpi-sub">• รอบปีงบประมาณ (ต.ค.–ก.ย.): '
                  . ($has ? badge_html('กรอกแล้ว','pass') : badge_html('ยังไม่กรอก','warn'))
                  . ' <a class="btn secondary" style="width:auto;margin-left:8px;" href="'.h($entryUrlBase.'&fy='.$fy).'">บันทึก</a>'
                  . '</div>';
              }

              $resultHtml =
                '<div style="display:grid; gap:6px;">'
                . $line
                . '<div class="kpi-sub" style="opacity:.85;">* สามารถเปิดกรอก : '.h($wsTxt).' – '.h($weTxt).'</div>'
                . '</div>';

            } else {
              $resultHtml = '<span class="kpi-sub">—</span>';
            }
          ?>
          <tr>
            <td class="kpi-name">
              <?= h($showName !== '' ? $showName : $baseName) ?>
              <span class="<?= h($tagClass) ?>"><?= h($tagText) ?></span>
              <div class="kpi-sub kpi-track"><?= h($track) ?></div>
            </td>
            <td><?= $statusBadge ?></td>
            <td><?= $resultHtml ?></td>
            <td style="text-align:center;">
              <a class="btn secondary" style="width:auto;" href="<?= h($detailUrl) ?>">ดู</a>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>

      <div class="kpi-sub" style="margin-top:10px;">
        <br>* รายเดือน “ต่อเวลา” ได้ถึง 20 ต.ค. ของปีงบนั้น (และปีงบใหม่เริ่มกรอกหลัง 21 ต.ค.)
        <br>* H6: รอบครึ่งปีงบประมาณ กรอกได้ 1 ก.พ. – 20 มี.ค. | รอบปีงบประมาณ กรอกได้ 1 ก.ย. – 20 ต.ค. (ของปีงบนั้น)
        <br>* H12: กรอกได้ 1 ก.ย. – 20 ต.ค. ของปีงบนั้น
        <br>* Real-time: กรอกได้ตามเหตุการณ์จริง “ตลอดเวลา”
      </div>
    </div>
  </div>

</div>
</body>
</html>