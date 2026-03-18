<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_role(['ADMIN']);

$pdo = db();
$u = current_user();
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
   ช่วงอ้างอิงรอบ (แสดงผลเท่านั้น)
========================= */
function monthly_end_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-10-20 23:59:59', $fyAD));
}

function h6_half_window_start_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-02-01 00:00:00', $fyAD));
}
function h6_half_window_end_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);

  if ($fyThai === 2569) {
    return new DateTime(sprintf('%04d-04-20 23:59:59', $fyAD));
  }

  return new DateTime(sprintf('%04d-03-20 23:59:59', $fyAD));
}

function h6_full_window_start_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-09-01 00:00:00', $fyAD));
}
function h6_full_window_end_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-10-20 23:59:59', $fyAD));
}

function h12_window_start_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-09-01 00:00:00', $fyAD));
}
function h12_window_end_dt(int $fyThai): DateTime {
  $fyAD = fy_ad_from_th($fyThai);
  return new DateTime(sprintf('%04d-10-20 23:59:59', $fyAD));
}

/* =========================
   Time
========================= */
// $now = new DateTime('2026-04-21');
$now = new DateTime('now');

$fyNormal = fy_th($now);
$fyInput  = fy_input_for_nonrealtime($now);

$currentFY = $fyInput;
$prevFY    = $currentFY - 1;

$isOctOverlap = ((int)$now->format('n') === 10) && ((int)$now->format('j') <= 20);

/* =========================================================
   โหลดหน่วยงานสำหรับ filter
========================================================= */
$departments = [];
$stDept = $pdo->query("
  SELECT id, name
  FROM departments
  ORDER BY name ASC
");
$departments = $stDept->fetchAll(PDO::FETCH_ASSOC);

$selectedDeptId = isset($_GET['department_id']) ? (int)($_GET['department_id']) : 0;

$validDeptIds = array_map(fn($r) => (int)$r['id'], $departments);
if ($selectedDeptId !== 0 && !in_array($selectedDeptId, $validDeptIds, true)) {
  $selectedDeptId = 0;
}

/* =========================================================
   FY dropdown
========================================================= */
$fyOptions = [];
$fyOptions[$currentFY] = true;
if ($isOctOverlap) $fyOptions[$prevFY] = true;
$fyOptions[$fyNormal] = true;

/* =========================================================
   KPI ids ที่ใช้หา period_key ย้อนหลัง
========================================================= */
$sqlKpiIdsForFy = "
  SELECT id
  FROM kpis
";
$paramsKpiIdsForFy = [];

if ($selectedDeptId > 0) {
  $sqlKpiIdsForFy .= " WHERE department_id = ?";
  $paramsKpiIdsForFy[] = $selectedDeptId;
}

$stIds = $pdo->prepare($sqlKpiIdsForFy);
$stIds->execute($paramsKpiIdsForFy);
$allKpiIdsForFy = array_map(fn($r)=>(int)$r['id'], $stIds->fetchAll(PDO::FETCH_ASSOC));

if ($allKpiIdsForFy) {
  $inKpi = implode(',', array_fill(0, count($allKpiIdsForFy), '?'));

  $stPk = $pdo->prepare("
    SELECT DISTINCT period_key
    FROM kpi_entries
    WHERE kpi_id IN ($inKpi)
  ");
  $stPk->execute($allKpiIdsForFy);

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
   KPI list + ชื่อ KPI ตามปีงบที่เลือก
========================================================= */
$sqlKpis = "
  SELECT
    k.id,
    k.department_id,
    d.name AS department_name,
    k.kpi_name AS base_name,
    k.unit,
    k.tracking_type,
    k.is_active,

    COALESCE(
      (
        SELECT kn2.display_name
        FROM kpi_names kn2
        WHERE kn2.kpi_id = k.id
          AND kn2.fiscal_year_th <= ?
        ORDER BY kn2.fiscal_year_th DESC
        LIMIT 1
      ),
      k.kpi_name
    ) AS show_name,

    EXISTS(
      SELECT 1
      FROM kpi_names knx
      WHERE knx.kpi_id = k.id
        AND knx.fiscal_year_th = ?
      LIMIT 1
    ) AS has_exact,

    EXISTS(
      SELECT 1
      FROM kpi_names kny
      WHERE kny.kpi_id = k.id
      LIMIT 1
    ) AS has_any

  FROM kpis k
  LEFT JOIN departments d ON d.id = k.department_id
";

$paramsKpis = [$fy, $fy];

if ($selectedDeptId > 0) {
  $sqlKpis .= " WHERE k.department_id = ?";
  $paramsKpis[] = $selectedDeptId;
}

$sqlKpis .= " ORDER BY k.is_active DESC, d.name ASC, show_name ASC";

$stKpis = $pdo->prepare($sqlKpis);
$stKpis->execute($paramsKpis);
$kpiList = $stKpis->fetchAll(PDO::FETCH_ASSOC);

$kpiIds = [];
if ($kpiList) {
  $kpiIds = array_map(fn($r)=>(int)$r['id'], $kpiList);
}

/* =========================================================
   เตรียม months / entriesMap ของปีที่เลือก
========================================================= */
$monthsFY = months_of_fy($fy);
$monthKeysInFY = array_map(fn($x)=>$x['key'], $monthsFY);

// ใช้เพื่อไม่ให้เดือนอนาคตขึ้นว่ายังไม่กรอก
$lastCompleteMonth = (clone $now)
  ->modify('first day of this month')
  ->modify('+1 month')
  ->modify('-1 month')
  ->format('Y-m');

$entriesMap = []; // [kpi_id][period_key] => true

if ($kpiIds) {
  $inKpi = implode(',', array_fill(0, count($kpiIds), '?'));

  // MONTHLY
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

  // H6/H12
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
  <title>Admin • จัดการบันทึก KPI</title>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;600;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <style>
    *{box-sizing:border-box;}

    .container{
      width:100%;
      max-width:1120px;
      margin:0 auto;
      padding:0 16px;
    }

    .card-header{
      display:flex;
      align-items:flex-start;
      justify-content:space-between;
      gap:12px;
      flex-wrap:wrap;
    }

    .card-header form{
      display:flex;
      gap:10px;
      align-items:center;
      flex-wrap:wrap;
      max-width:100%;
    }

    .card-header .select,
    .card-header .btn{
      max-width:100%;
    }

    .table-wrap{
      width:100%;
      max-width:100%;
      overflow-x:auto;
      overflow-y:hidden;
      -webkit-overflow-scrolling:touch;
    }

    .admin-kpi-table{
      width:100%;
      min-width:980px;
      table-layout:fixed;
      border-collapse:separate;
      border-spacing:0;
    }

    .table th,
    .table td{
      font-weight:400;
      vertical-align:middle;
      overflow-wrap:anywhere;
      word-wrap:break-word;
    }

    .table th{font-weight:600;}
    .badge{font-weight:600;}
    .kpi-name{font-weight:600;}
    .kpi-track{font-weight:400; color:#6b7280;}
    .hint-red{font-weight:600;}
    .hint-green{font-weight:600;}
    .btn{font-weight:600;}
    .btn.secondary{font-weight:600;}
    b,strong{font-weight:600;}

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

    @media (max-width: 900px){
      .container{
        padding:0 12px;
      }
      .card-header form{
        width:100%;
      }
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
        <h1 class="card-title">จัดการบันทึก KPI (Admin)</h1>
        <div class="kpi-sub">
          ผู้ดูแลระบบสามารถบันทึกข้อมูลได้ทุก KPI และทุกหน่วยงาน โดยไม่จำกัดช่วงเวลา
        </div>
        <div class="kpi-sub" style="margin-top:4px;">
          ตารางสถานะการกรอก • ปีงบ = ต.ค.–ก.ย. • ครึ่งปีงบ = ต.ค.–ก.พ.
        </div>
      </div>

      <form method="get">
        <span class="kpi-sub">หน่วยงาน</span>
        <select class="select" name="department_id" style="width:auto; min-width:220px;">
          <option value="0">ทุกหน่วยงาน</option>
          <?php foreach ($departments as $d): ?>
            <option value="<?= (int)$d['id'] ?>" <?= ((int)$d['id'] === $selectedDeptId) ? 'selected' : '' ?>>
              <?= h((string)$d['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>

        <span class="kpi-sub">ปีงบ (พ.ศ.)</span>
        <select class="select" name="fy" style="width:auto;">
          <?php foreach ($fyYears as $x): ?>
            <option value="<?= (int)$x ?>" <?= ((int)$x === $fy) ? 'selected' : '' ?>>
              <?= (int)$x ?>
            </option>
          <?php endforeach; ?>
        </select>

        <button class="btn secondary" style="width:auto;" type="submit">แสดง</button>
      </form>
    </div>

    <div class="card-body">
      <div class="table-wrap">
        <table class="table admin-kpi-table">
          <thead>
            <tr>
              <th style="width:18%;">หน่วยงาน</th>
              <th style="width:26%;">ชื่อตัวชี้วัด</th>
              <th style="width:10%;">ประเภท</th>
              <th style="width:10%;">สถานะ</th>
              <th style="width:26%;">ผลติดตาม</th>
              <th style="width:10%;">รายละเอียด</th>
            </tr>
          </thead>
          <tbody>
          <?php if (!$kpiList): ?>
            <tr><td colspan="6" class="kpi-sub">ยังไม่มี KPI</td></tr>
          <?php endif; ?>

          <?php foreach ($kpiList as $k): ?>
            <?php
              $kid = (int)$k['id'];

              $showName = (string)($k['show_name'] ?? '');
              $baseName = (string)($k['base_name'] ?? '');
              $deptName = (string)($k['department_name'] ?? '-');
              $track = (string)($k['tracking_type']);
              $active = ((int)$k['is_active'] === 1);

              $hasExact = ((int)($k['has_exact'] ?? 0) === 1);
              $hasAny   = ((int)($k['has_any'] ?? 0) === 1);

              $tagText  = 'ชื่อฐาน';
              $tagClass = 'tag gray';
              if ($hasExact) { $tagText='ชื่อปีงบนี้'; $tagClass='tag'; }
              elseif ($hasAny) { $tagText='ชื่อปีล่าสุด'; $tagClass='tag blue'; }

              $statusBadge = $active ? badge_html('ใช้งาน','pass') : badge_html('ปิดใช้งาน','warn');

              $detailUrl = 'admin_kpi_detail.php?kpi_id=' . $kid . '&fy=' . $fy;
              $entryUrlBase  = 'admin_kpi_entry.php?kpi_id=' . $kid;

              // ✅ ADMIN: กรอกได้ตลอดเวลา
              $canWrite = false;
              $canWriteHalf = false;
              $canWriteFull = false;

              $wsHalf = null; $weHalf = null; $wsFull = null; $weFull = null;
              $ws = null; $we = null;

              if (!$active) {
                $canWrite = false;
              } else {
                if ($track === 'REALTIME') {
                  $canWrite = true;

                } elseif ($track === 'MONTHLY') {
                  $canWrite = true;

                } elseif ($track === 'H6') {
                  $wsHalf = h6_half_window_start_dt($fy);
                  $weHalf = h6_half_window_end_dt($fy);
                  $wsFull = h6_full_window_start_dt($fy);
                  $weFull = h6_full_window_end_dt($fy);

                  $canWriteHalf = true;
                  $canWriteFull = true;
                  $canWrite = true;

                } elseif ($track === 'H12') {
                  $ws = h12_window_start_dt($fy);
                  $we = h12_window_end_dt($fy);
                  $canWrite = true;
                }
              }

              if (!$active) {
                $resultHtml = '<span class="kpi-sub">—</span>';

              } elseif ($track === 'REALTIME') {
                $resultHtml = $canWrite
                  ? '<a class="btn secondary" style="width:auto;" href="'.h($entryUrlBase).'">บันทึกข้อมูล</a>'
                  : '<span class="kpi-sub">—</span>';

              } elseif ($track === 'MONTHLY') {
                $missing = [];
                foreach ($monthsFY as $m) {
                  $mk = $m['key'];

                  if ($mk > $lastCompleteMonth) continue;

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
                        ? '<a class="btn secondary" style="width:auto;" href="'.h($entryUrlBase.'&fy='.$fy).'">บันทึกข้อมูล</a>'
                        : ''
                      )
                    . '</div>';
                }

              } elseif ($track === 'H6') {
                $halfKey = 'FY'.$fy.'-HALF';
                $fullKey = 'FY'.$fy.'-FULL';

                $halfHas = !empty($entriesMap[$kid][$halfKey]);
                $fullHas = !empty($entriesMap[$kid][$fullKey]);

                $halfLabel = 'รอบครึ่งปีงบประมาณ (ต.ค.-ก.พ.)';
                $fullLabel = 'รอบปีงบประมาณ (ต.ค.-ก.ย.)';

                $halfLine = '<div class="kpi-sub">• '.$halfLabel.': '
                  . ($halfHas ? badge_html('กรอกแล้ว','pass') : badge_html('ยังไม่กรอก','warn'))
                  . ' <a class="btn secondary" style="width:auto;margin-left:8px;" href="'.h($entryUrlBase.'&fy='.$fy.'&round=HALF').'">บันทึก</a>'
                  . '</div>';

                $fullLine = '<div class="kpi-sub">• '.$fullLabel.': '
                  . ($fullHas ? badge_html('กรอกแล้ว','pass') : badge_html('ยังไม่กรอก','warn'))
                  . ' <a class="btn secondary" style="width:auto;margin-left:8px;" href="'.h($entryUrlBase.'&fy='.$fy.'&round=FULL').'">บันทึก</a>'
                  . '</div>';

                $wsHalfTxt = ($wsHalf instanceof DateTime) ? th_date($wsHalf) : '-';
                $weHalfTxt = ($weHalf instanceof DateTime) ? th_date($weHalf) : '-';
                $wsFullTxt = ($wsFull instanceof DateTime) ? th_date($wsFull) : '-';
                $weFullTxt = ($weFull instanceof DateTime) ? th_date($weFull) : '-';

                $resultHtml =
                  '<div style="display:grid; gap:6px;">'
                  . $halfLine
                  . $fullLine
                  . '<div class="kpi-sub" style="opacity:.85;">* ช่วงอ้างอิงรอบ: '.h($wsHalfTxt).' – '.h($weHalfTxt).' · รอบปีงบประมาณ: '.h($wsFullTxt).' – '.h($weFullTxt).'</div>'
                  . '</div>';

              } elseif ($track === 'H12') {
                $fullKey = 'FY'.$fy.'-FULL';

                $ws = h12_window_start_dt($fy);
                $we = h12_window_end_dt($fy);

                $wsTxt = th_date($ws);
                $weTxt = th_date($we);

                $has = !empty($entriesMap[$kid][$fullKey]);

                $line = '<div class="kpi-sub">• รอบปีงบประมาณ (ต.ค.–ก.ย.): '
                  . ($has ? badge_html('กรอกแล้ว','pass') : badge_html('ยังไม่กรอก','warn'))
                  . ' <a class="btn secondary" style="width:auto;margin-left:8px;" href="'.h($entryUrlBase.'&fy='.$fy).'">บันทึก</a>'
                  . '</div>';

                $resultHtml =
                  '<div style="display:grid; gap:6px;">'
                  . $line
                  . '<div class="kpi-sub" style="opacity:.85;">* ช่วงอ้างอิงรอบ: '.h($wsTxt).' – '.h($weTxt).'</div>'
                  . '</div>';

              } else {
                $resultHtml = '<span class="kpi-sub">—</span>';
              }
            ?>
            <tr>
              <td><?= h($deptName) ?></td>
              <td class="kpi-name">
                <?= h($showName !== '' ? $showName : $baseName) ?>
                <span class="<?= h($tagClass) ?>"><?= h($tagText) ?></span>
              </td>
              <td>
                <div><?= h($track) ?></div>
                <?php if (!empty($k['unit'])): ?>
                  <div class="kpi-sub"><?= h((string)$k['unit']) ?></div>
                <?php endif; ?>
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
      </div>

      <div class="kpi-sub" style="margin-top:10px;">
        <br>* Admin สามารถบันทึกข้อมูลย้อนหลัง/ล่วงหน้าได้ตามสิทธิ์ที่กำหนดในหน้านี้
        <br>* MONTHLY: แสดงรายการเดือนที่ยังไม่กรอกเฉพาะเดือนที่ถึงรอบแล้ว
        <br>* H6: มี 2 รอบ คือ รอบครึ่งปีงบประมาณ (HALF) และรอบปีงบประมาณ (FULL)
        <br>* H12: ใช้รอบปีงบประมาณ (FULL)
        <br>* Real-time: กรอกได้ตามเหตุการณ์จริง
      </div>
    </div>
  </div>

</div>
</body>
</html>