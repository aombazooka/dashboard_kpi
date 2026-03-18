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
   Thai display helpers (พ.ศ.)
========================= */
function thai_month_abbr(int $m): string {
  $names = [1=>'ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
  return $names[$m] ?? (string)$m;
}
function to_thai_year(int $ad): int { return $ad + 543; }

function th_month_label(string $ym): string {
  if (!preg_match('/^\d{4}-\d{2}$/', $ym)) return $ym;
  $y = (int)substr($ym, 0, 4);
  $m = (int)substr($ym, 5, 2);
  return thai_month_abbr($m) . ' ' . to_thai_year($y);
}
function th_date_label(string $dateStr): string {
  if ($dateStr === '') return '-';
  try { $dt = new DateTime($dateStr); } catch (Throwable $e) { return $dateStr; }
  $d = (int)$dt->format('j');
  $m = (int)$dt->format('n');
  $y = to_thai_year((int)$dt->format('Y'));
  return sprintf('%d %s %d', $d, thai_month_abbr($m), $y);
}
function th_datetime_label(string $dtStr, bool $withSeconds=true): string {
  if ($dtStr === '') return '-';
  try { $dt = new DateTime($dtStr); } catch (Throwable $e) { return $dtStr; }
  $d = (int)$dt->format('j');
  $m = (int)$dt->format('n');
  $y = to_thai_year((int)$dt->format('Y'));
  $t = $withSeconds ? $dt->format('H:i:s') : $dt->format('H:i');
  return sprintf('%d %s %d %s', $d, thai_month_abbr($m), $y, $t);
}

/* =========================
   Fiscal year helpers
   ✅ ปีงบ: ต.ค.–ก.ย.
   ✅ ครึ่งปีงบ/half target: ต.ค.–ก.พ.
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

/* =========================
   ✅ Overlap edit rule
   - ปีงบใหม่: เริ่มแก้ไข 1 ต.ค.
   - ปีงบเดิม: ยังแก้ไขได้ถึง 30 ต.ค.
========================= */
function writable_fys(DateTime $now, int $cutoffDay = 30): array {
  $currentFY = fy_th_from_date($now);
  $prevFY = $currentFY - 1;

  $isOctOverlap = ((int)$now->format('n') === 10) && ((int)$now->format('j') <= $cutoffDay);
  return $isOctOverlap ? [$currentFY, $prevFY] : [$currentFY];
}
function can_edit_fy(?int $fyOfRow, DateTime $now, int $cutoffDay = 30): bool {
  if ($fyOfRow === null) return false;
  return in_array($fyOfRow, writable_fys($now, $cutoffDay), true);
}

/* =========================
   KPI logic helpers
========================= */
function is_half_month(DateTime $periodStart): bool {
  $m = (int)$periodStart->format('n');
  return ($m >= 10 || $m <= 2); // ต.ค.–ก.พ.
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

function period_label(string $periodType, string $periodKey): string {
  if ($periodType === 'MONTHLY') {
    return 'เดือน ' . th_month_label($periodKey);
  }
  if (preg_match('/^FY(\d{4})-(HALF|FULL)$/', $periodKey, $m)) {
    $fyThai = (int)$m[1];
    $kind = $m[2];

    if ($periodType === 'H6') {
      if ($kind === 'HALF') return "ปีงบ {$fyThai} • รอบครึ่งปีงบ (ต.ค.–ก.พ.)";
      if ($kind === 'FULL') return "ปีงบ {$fyThai} • รอบปีงบ (ต.ค.–ก.ย.)";
    }
    if ($periodType === 'H12') {
      if ($kind === 'FULL') return "ปีงบ {$fyThai} (ต.ค.–ก.ย.)";
      return "ปีงบ {$fyThai} (ไม่ควรมีรอบ HALF สำหรับ H12)";
    }
    if ($kind === 'HALF') return "ครึ่งปีงบ {$fyThai} (ต.ค.–ก.พ.)";
    if ($kind === 'FULL') return "ปีงบ {$fyThai} (ต.ค.–ก.ย.)";
  }
  return $periodKey;
}

function badge(string $text, string $kind=''): string {
  $cls = 'badge';
  if ($kind === 'pass') $cls .= ' pass';
  if ($kind === 'fail') $cls .= ' fail';
  if ($kind === 'warn') $cls .= ' warn';
  return '<span class="'.$cls.'">'.h($text).'</span>';
}

/** rebuild summary for (kpi_id, threshold_id, month_key) from events table */
function rebuild_realtime_summary(PDO $pdo, int $kpiId, int $thresholdId, string $monthKey): void {
  if (!preg_match('/^\d{4}-\d{2}$/', $monthKey)) return;

  $start = new DateTime($monthKey . '-01 00:00:00');
  $end = (clone $start)->modify('last day of this month')->setTime(23,59,59);

  $q = $pdo->prepare("
    SELECT COALESCE(SUM(value),0) AS sum_value, COUNT(*) AS event_count
    FROM kpi_realtime_events
    WHERE kpi_id=? AND threshold_id=?
      AND event_datetime BETWEEN ? AND ?
  ");
  $q->execute([
    $kpiId, $thresholdId,
    $start->format('Y-m-d H:i:s'),
    $end->format('Y-m-d H:i:s')
  ]);
  $row = $q->fetch(PDO::FETCH_ASSOC);

  $sum = (float)($row['sum_value'] ?? 0);
  $cnt = (int)($row['event_count'] ?? 0);

  if ($cnt <= 0) {
    $pdo->prepare("
      DELETE FROM kpi_realtime_monthly_summary
      WHERE kpi_id=? AND threshold_id=? AND month_key=?
    ")->execute([$kpiId, $thresholdId, $monthKey]);
    return;
  }

  $pdo->prepare("
    INSERT INTO kpi_realtime_monthly_summary (kpi_id, threshold_id, month_key, sum_value, event_count, updated_at)
    VALUES (?,?,?,?,?,NOW())
    ON DUPLICATE KEY UPDATE
      sum_value=VALUES(sum_value),
      event_count=VALUES(event_count),
      updated_at=NOW()
  ")->execute([$kpiId, $thresholdId, $monthKey, $sum, $cnt]);
}

/* =========================
   Params
========================= */
$kpiId   = (int)($_GET['kpi_id'] ?? $_POST['kpi_id'] ?? 0);
$entryId = (int)($_GET['entry_id'] ?? $_POST['entry_id'] ?? 0); // used only to open popup via ajax
$eventId = (int)($_GET['event_id'] ?? $_POST['event_id'] ?? 0); // used only to open popup via ajax
$ajax    = (string)($_GET['ajax'] ?? $_POST['ajax'] ?? '');     // 'entry_form' | 'event_form'

/*
  ✅ fyView: ปีงบที่ใช้ "แสดงชื่อ KPI" (มาจากหน้าตารางสถานะ)
  - ถ้าไม่ส่งมา (0) ให้ default เป็นปีงบปัจจุบัน
*/
$fyView = (int)($_GET['fy_view'] ?? 0);
if ($fyView <= 0) {
  // รองรับกรณีคุณส่งเป็น fy มาจากหน้าตารางสถานะ
  $fyView = (int)($_GET['fy'] ?? 0);
}

/* ✅ Filters (ของตารางรายการ)
   - fyFilter: ใช้กรอง list (0 = ทุกปีงบ)
   - ymFilter: ใช้เฉพาะ REALTIME (0 = ทุกเดือน)
*/
$fyFilter = (int)($_GET['fy_filter'] ?? 0);
$ymFilter = (string)($_GET['ym'] ?? '0');

/* ✅ backward compatible:
   ถ้าเดิมระบบเรียก fy เป็นตัวกรองรายการอยู่แล้ว ให้ถือ fy เป็น fyFilter
   แต่ตอนนี้เรารับ fyView จาก fy_view ก่อน หากไม่มีจึงค่อย fallback
*/
if ($fyFilter <= 0) {
  // ถ้ามีการเรียกหน้าแบบเดิม ?fy=2569 ตั้งใจให้เป็นตัวกรองรายการ
  // เราจะถือว่า fyFilter = fy (เฉพาะเมื่อไม่ได้ส่ง fy_filter มา)
  // แต่ถ้า fy ถูกใช้เป็น fyView ไปแล้ว ก็ยังโอเค (กรอง = ปีนั้นด้วย)
  $fyFilter = (int)($_GET['fy'] ?? 0);
}
if ($ymFilter !== '0' && !preg_match('/^\d{4}-\d{2}$/', $ymFilter)) $ymFilter = '0';

/* ✅ Pagination */
$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = 10;
$offset   = ($page - 1) * $perPage;

if ($kpiId <= 0) {
  flash_set('danger', 'กรุณาเลือก KPI จากหน้าตารางสถานะ');
  redirect('staff_kpis.php');
}

/* =========================
   Now / FY context
========================= */
//$now = new DateTime('2026-10-31');
$now = new DateTime('now');

$currentFY = fy_th_from_date($now);
$currentFYAD = fy_ad_from_th($currentFY);

if ($fyView <= 0) $fyView = $currentFY;

$writableFYs = writable_fys($now, 30);
$isOctOverlap = (count($writableFYs) === 2);
$prevFY = $currentFY - 1;

/* =========================
   Load KPI (dept only) + ✅ show_name by fyView
========================= */
$st = $pdo->prepare("
  SELECT
    k.id,
    k.kpi_name AS base_name,
    k.unit,
    k.tracking_type,
    k.is_active,
    k.department_id,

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
  WHERE k.id=? AND k.department_id=?
  LIMIT 1
");
$st->execute([$fyView, $fyView, $kpiId, $deptId]);
$selected = $st->fetch(PDO::FETCH_ASSOC);

if (!$selected) {
  flash_set('danger','ไม่พบ KPI หรือไม่มีสิทธิ์เข้าถึง');
  redirect('staff_kpis.php');
}

$isActive = ((int)$selected['is_active'] === 1);
$trackingType = (string)$selected['tracking_type'];

/* ✅ ชื่อที่ใช้แสดงตามปีงบ */
$showName = (string)($selected['show_name'] ?? '');
$baseName = (string)($selected['base_name'] ?? '');

$hasExact = ((int)($selected['has_exact'] ?? 0) === 1);
$hasAny   = ((int)($selected['has_any'] ?? 0) === 1);

$tagText  = 'ชื่อฐาน';
$tagClass = 'tag gray';
if ($hasExact) { $tagText='ชื่อปีงบนี้'; $tagClass='tag'; }
elseif ($hasAny) { $tagText='ชื่อปีล่าสุด'; $tagClass='tag blue'; }

/* ✅ keep fyView ไปหน้ากรอกด้วย */
$entryUrl = 'staff_kpi_entry.php?kpi_id='.(int)$selected['id'].'&fy='.(int)$fyView;

/* =========================
   ✅ เงื่อนไขเปิดปุ่ม "ไปหน้ากรอก"
========================= */
$canGoEntry = $isActive;
$goHint = '';

if ($canGoEntry && ($trackingType === 'H6' || $trackingType === 'H12')) {
  if ($trackingType === 'H6') {
    $openStart = new DateTime(sprintf('%04d-03-01 00:00:00', $currentFYAD));
    $openEnd   = new DateTime(sprintf('%04d-10-30 23:59:59', $currentFYAD));
    $goHint = 'เปิดกรอกช่วง 1 มี.ค.–30 ต.ค. (ของปีงบนี้)';
  } else {
    $openStart = new DateTime(sprintf('%04d-09-01 00:00:00', $currentFYAD));
    $openEnd   = new DateTime(sprintf('%04d-10-30 23:59:59', $currentFYAD));
    $goHint = 'เปิดกรอกช่วง 1 ก.ย.–30 ต.ค. (ของปีงบนี้)';
  }
  if ($now < $openStart || $now > $openEnd) $canGoEntry = false;
}

/* =========================
   thresholds (active)
========================= */
$totalThresholds = 0;
$tCount = $pdo->prepare("SELECT COUNT(*) FROM kpi_thresholds WHERE kpi_id=? AND is_active=1");
$tCount->execute([(int)$selected['id']]);
$totalThresholds = (int)$tCount->fetchColumn();

$thresholds = [];
$t = $pdo->prepare("
  SELECT id, threshold_name, pass_operator, half_value, full_value
  FROM kpi_thresholds
  WHERE kpi_id=? AND is_active=1
  ORDER BY id ASC
");
$t->execute([(int)$selected['id']]);
$thresholds = $t->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   Helper: get FY of entry/event
========================= */
function entry_fy(?array $entryRow): ?int {
  if (!$entryRow) return null;
  $pt = (string)($entryRow['period_type'] ?? '');
  $pk = (string)($entryRow['period_key'] ?? '');
  try {
    if ($pt === 'MONTHLY' && preg_match('/^\d{4}-\d{2}$/', $pk)) {
      $dt = new DateTime($pk . '-01 00:00:00');
      return fy_th_from_date($dt);
    }
    if (preg_match('/FY(\d{4})/', $pk, $m)) return (int)$m[1];
  } catch (Throwable $e) {}
  return null;
}
function event_fy(?array $eventRow): ?int {
  if (!$eventRow) return null;
  try {
    $dt = new DateTime((string)($eventRow['event_datetime'] ?? ''));
    return fy_th_from_date($dt);
  } catch (Throwable $e) {}
  return null;
}

/* =========================
   ✅ REALTIME: FY list + Month options (month limited by FY)
========================= */
$fyYearsRealtime = [];
$monthOptions = [];

if ($trackingType === 'REALTIME') {
  // FY list from events
  try {
    $qfy = $pdo->prepare("
      SELECT DISTINCT DATE_FORMAT(event_datetime, '%Y-%m-01') AS d
      FROM kpi_realtime_events
      WHERE kpi_id=?
      ORDER BY d DESC
      LIMIT 600
    ");
    $qfy->execute([(int)$selected['id']]);
    $set = [];
    while ($r = $qfy->fetch(PDO::FETCH_ASSOC)) {
      $d = (string)($r['d'] ?? '');
      if ($d === '') continue;
      $fy = fy_th_from_date(new DateTime($d));
      $set[$fy] = true;
    }
    $fyYearsRealtime = array_keys($set);
    rsort($fyYearsRealtime);
  } catch (Throwable $e) {
    $fyYearsRealtime = [];
  }

  // month options: if choose fy -> only months in that fy (and only months that exist in events)
  try {
    $where = "WHERE kpi_id=?";
    $params = [(int)$selected['id']];

    if ($fyFilter > 0) {
      [$fs, $fe] = fy_start_end_ad($fyFilter);
      $where .= " AND event_datetime BETWEEN ? AND ?";
      $params[] = $fs->format('Y-m-d H:i:s');
      $params[] = $fe->format('Y-m-d H:i:s');
    }

    $qmo = $pdo->prepare("
      SELECT DISTINCT DATE_FORMAT(event_datetime, '%Y-%m') AS ym
      FROM kpi_realtime_events
      $where
      ORDER BY ym DESC
      LIMIT 240
    ");
    $qmo->execute($params);

    $tmp = [];
    while ($r = $qmo->fetch(PDO::FETCH_ASSOC)) {
      $ym = (string)($r['ym'] ?? '');
      if ($ym !== '') $tmp[] = $ym;
    }
    $monthOptions = $tmp;
  } catch (Throwable $e) {
    $monthOptions = [];
  }

  // ✅ validate ym belongs to selected fy (ถ้า fyFilter>0)
  if ($fyFilter > 0 && $ymFilter !== '0') {
    try {
      [$fs, $fe] = fy_start_end_ad($fyFilter);
      $ymStart = $fs->format('Y-m');
      $ymEnd   = $fe->format('Y-m');
      if (!($ymFilter >= $ymStart && $ymFilter <= $ymEnd)) {
        $ymFilter = '0';
      }
    } catch (Throwable $e) {
      $ymFilter = '0';
    }
  }
}

/* =========================
   SERVER-SIDE: POST actions
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ajax === '') {
  $action = (string)($_POST['action'] ?? '');

  if (!$isActive) {
    flash_set('danger','KPI นี้ถูกปิดใช้งาน ไม่อนุญาตให้แก้ไข/บันทึก');
    redirect('staff_kpi_detail.php?kpi_id='.$kpiId.'&fy_view='.$fyView.'&fy_filter='.$fyFilter.'&ym='.urlencode((string)$ymFilter));
  }

  // ===== Edit non-realtime entry =====
  if ($action === 'save_entry') {
    $kpiIdPost = (int)($_POST['kpi_id'] ?? 0);
    $entryIdPost = (int)($_POST['entry_id'] ?? 0);

    if ($kpiIdPost <= 0 || $entryIdPost <= 0) {
      flash_set('danger','พารามิเตอร์ไม่ถูกต้อง');
      redirect('staff_kpi_detail.php?kpi_id='.$kpiId.'&fy_view='.$fyView);
    }

    $st2 = $pdo->prepare("SELECT id, tracking_type, is_active FROM kpis WHERE id=? AND department_id=? LIMIT 1");
    $st2->execute([$kpiIdPost, $deptId]);
    $k = $st2->fetch(PDO::FETCH_ASSOC);
    if (!$k) { flash_set('danger','ไม่พบ KPI'); redirect('staff_kpi_detail.php?kpi_id='.$kpiId.'&fy_view='.$fyView); }
    if ((int)$k['is_active'] !== 1) { flash_set('danger','KPI ถูกปิดใช้งาน'); redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView); }
    if ((string)$k['tracking_type'] === 'REALTIME') {
      flash_set('danger','KPI แบบ Real-time แก้ไขจากหน้าเหตุการณ์');
      redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView);
    }

    $en = $pdo->prepare("
      SELECT id, period_type, period_start, period_end, period_key
      FROM kpi_entries
      WHERE id=? AND kpi_id=?
      LIMIT 1
    ");
    $en->execute([$entryIdPost, $kpiIdPost]);
    $entry = $en->fetch(PDO::FETCH_ASSOC);
    if (!$entry) {
      flash_set('danger','ไม่พบงวดนี้');
      redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView);
    }

    $entryFY = entry_fy($entry);
    if (!can_edit_fy($entryFY, $now, 30)) {
      flash_set('danger','อนุญาตแก้ไขได้เฉพาะปีงบที่เปิดให้แก้ไข (ปีเก่าอ่านอย่างเดียว)');
      redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView.'&fy_filter='.($entryFY ?? 0));
    }

    $periodType = (string)$entry['period_type'];
    $periodKey  = (string)$entry['period_key'];
    $ps = new DateTime((string)$entry['period_start'] . ' 00:00:00');

    $useHalf = false;
    if ($periodType === 'MONTHLY') {
      $useHalf = is_half_month($ps);
    } elseif ($periodType === 'H6') {
      $useHalf = (bool)preg_match('/-HALF$/', $periodKey);
    } elseif ($periodType === 'H12') {
      $useHalf = false;
    }

    $ths = $pdo->prepare("
      SELECT id, pass_operator, half_value, full_value, threshold_name
      FROM kpi_thresholds
      WHERE kpi_id=? AND is_active=1
      ORDER BY id ASC
    ");
    $ths->execute([$kpiIdPost]);
    $thRows = $ths->fetchAll(PDO::FETCH_ASSOC);
    if (!$thRows) {
      flash_set('danger','KPI นี้ไม่มีเกณฑ์');
      redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView);
    }
    $thMap = [];
    foreach ($thRows as $trow) $thMap[(int)$trow['id']] = $trow;

    $values = $_POST['values'] ?? [];
    if (!is_array($values)) $values = [];

    $clean = [];
    foreach ($values as $tid => $v) {
      $tid = (int)$tid;
      $v = trim((string)$v);
      if ($v === '') continue;
      if (!is_numeric($v)) {
        flash_set('danger','ค่าที่กรอกต้องเป็นตัวเลข');
        redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView);
      }
      if (!isset($thMap[$tid])) continue;
      $clean[$tid] = (float)$v;
    }
    if (!$clean) {
      flash_set('danger','ต้องกรอกอย่างน้อย 1 เกณฑ์');
      redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView);
    }

    try {
      $pdo->beginTransaction();

      $pdo->prepare("UPDATE kpi_entries SET value=0.0000, updated_at=NOW() WHERE id=? LIMIT 1")
          ->execute([$entryIdPost]);

      $pdo->prepare("DELETE FROM kpi_entry_values WHERE entry_id=?")->execute([$entryIdPost]);
      $pdo->prepare("DELETE FROM kpi_entry_threshold_results WHERE entry_id=?")->execute([$entryIdPost]);

      $insVal = $pdo->prepare("
        INSERT INTO kpi_entry_values (entry_id, threshold_id, value, created_at, updated_at)
        VALUES (?,?,?,NOW(),NOW())
      ");
      $insRes = $pdo->prepare("
        INSERT INTO kpi_entry_threshold_results (entry_id, threshold_id, is_pass, created_at)
        VALUES (?,?,?,NOW())
      ");

      foreach ($clean as $tid => $val) {
        $insVal->execute([$entryIdPost, $tid, $val]);

        $th = $thMap[$tid];
        $op = (string)$th['pass_operator'];
        if (!is_valid_operator($op)) continue;

        $passVal = $useHalf ? $th['half_value'] : $th['full_value'];
        if ($passVal === null || $passVal === '') continue;

        $isPass = op_compare((float)$val, $op, (float)$passVal) ? 1 : 0;
        $insRes->execute([$entryIdPost, $tid, $isPass]);
      }

      $pdo->commit();
      flash_set('success','บันทึกการแก้ไขงวดแล้ว');
      redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView.'&fy_filter='.($entryFY ?? 0).'&page='.max(1, (int)($_GET['page'] ?? 1)));

    } catch (Throwable $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      flash_set('danger','บันทึกไม่สำเร็จ: '.$e->getMessage());
      redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView);
    }
  }

  // ===== Edit realtime event =====
  if ($action === 'save_event') {
    $kpiIdPost = (int)($_POST['kpi_id'] ?? 0);
    $eventIdPost = (int)($_POST['event_id'] ?? 0);
    $thresholdIdNew = (int)($_POST['threshold_id'] ?? 0);
    $dtStr = trim((string)($_POST['event_datetime'] ?? ''));
    $valStr = trim((string)($_POST['event_value'] ?? ''));
    $detail = trim((string)($_POST['detail'] ?? ''));

    if ($kpiIdPost <= 0 || $eventIdPost <= 0) {
      flash_set('danger','พารามิเตอร์ไม่ถูกต้อง');
      redirect('staff_kpi_detail.php?kpi_id='.$kpiId.'&fy_view='.$fyView.'&fy_filter='.$fyFilter.'&ym='.urlencode((string)$ymFilter));
    }

    $st3 = $pdo->prepare("SELECT id, tracking_type, is_active FROM kpis WHERE id=? AND department_id=? LIMIT 1");
    $st3->execute([$kpiIdPost, $deptId]);
    $k = $st3->fetch(PDO::FETCH_ASSOC);
    if (!$k) { flash_set('danger','ไม่พบ KPI'); redirect('staff_kpi_detail.php?kpi_id='.$kpiId.'&fy_view='.$fyView); }
    if ((int)$k['is_active'] !== 1) { flash_set('danger','KPI ถูกปิดใช้งาน'); redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView); }
    if ((string)$k['tracking_type'] !== 'REALTIME') {
      flash_set('danger','KPI นี้ไม่ใช่ Real-time');
      redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView);
    }

    if ($thresholdIdNew <= 0) {
      flash_set('danger','กรุณาเลือกเกณฑ์');
      redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView);
    }
    if ($dtStr === '') {
      flash_set('danger','กรุณาเลือกวันเวลา');
      redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView);
    }
    if ($valStr === '' || !is_numeric($valStr)) {
      flash_set('danger','จำนวนต้องเป็นตัวเลข');
      redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView);
    }

    try { $dtNew = new DateTime($dtStr); }
    catch (Throwable $e) {
      flash_set('danger','วันเวลาไม่ถูกต้อง');
      redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView);
    }

    $fyNew = fy_th_from_date($dtNew);
    if (!can_edit_fy($fyNew, $now, 30)) {
      flash_set('danger','แก้ไขเหตุการณ์ได้เฉพาะปีงบที่เปิดให้แก้ไขเท่านั้น');
      redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView);
    }

    $chk = $pdo->prepare("SELECT id FROM kpi_thresholds WHERE id=? AND kpi_id=? AND is_active=1 LIMIT 1");
    $chk->execute([$thresholdIdNew, $kpiIdPost]);
    if (!$chk->fetchColumn()) {
      flash_set('danger','เกณฑ์ไม่ถูกต้อง');
      redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView);
    }

    $oldQ = $pdo->prepare("
      SELECT id, threshold_id, event_datetime
      FROM kpi_realtime_events
      WHERE id=? AND kpi_id=?
      LIMIT 1
    ");
    $oldQ->execute([$eventIdPost, $kpiIdPost]);
    $old = $oldQ->fetch(PDO::FETCH_ASSOC);
    if (!$old) {
      flash_set('danger','ไม่พบเหตุการณ์นี้');
      redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView);
    }

    $thresholdIdOld = (int)($old['threshold_id'] ?? 0);
    $dtOld = new DateTime((string)$old['event_datetime']);
    $monthOld = $dtOld->format('Y-m');
    $monthNew = $dtNew->format('Y-m');

    try {
      $pdo->beginTransaction();

      $pdo->prepare("
        UPDATE kpi_realtime_events
        SET threshold_id=?, event_datetime=?, value=?, detail=?
        WHERE id=? LIMIT 1
      ")->execute([
        $thresholdIdNew,
        $dtNew->format('Y-m-d H:i:s'),
        (float)$valStr,
        ($detail===''?null:$detail),
        $eventIdPost
      ]);

      if ($thresholdIdOld > 0) {
        rebuild_realtime_summary($pdo, $kpiIdPost, $thresholdIdOld, $monthOld);
      }
      rebuild_realtime_summary($pdo, $kpiIdPost, $thresholdIdNew, $monthNew);

      if ($thresholdIdOld === $thresholdIdNew && $monthOld !== $monthNew) {
        rebuild_realtime_summary($pdo, $kpiIdPost, $thresholdIdNew, $monthOld);
        rebuild_realtime_summary($pdo, $kpiIdPost, $thresholdIdNew, $monthNew);
      }

      $pdo->commit();
      flash_set('success','บันทึกการแก้ไขเหตุการณ์แล้ว');
      redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView.'&fy_filter='.$fyFilter.'&ym='.urlencode((string)$ymFilter));

    } catch (Throwable $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      flash_set('danger','บันทึกไม่สำเร็จ: '.$e->getMessage());
      redirect('staff_kpi_detail.php?kpi_id='.$kpiIdPost.'&fy_view='.$fyView);
    }
  }

  flash_set('danger','คำสั่งไม่ถูกต้อง');
  redirect('staff_kpi_detail.php?kpi_id='.$kpiId.'&fy_view='.$fyView);
}

/* =========================
   AJAX: popup forms (return HTML fragment)
========================= */
if ($ajax === 'entry_form') {
  header('Content-Type: text/html; charset=utf-8');

  $entryIdAjax = (int)($_GET['entry_id'] ?? 0);
  if ($entryIdAjax <= 0) { echo '<div class="kpi-sub">ไม่พบรายการ</div>'; exit; }

  $one = $pdo->prepare("
    SELECT id, kpi_id, period_type, period_key, period_start, period_end, updated_at
    FROM kpi_entries
    WHERE id=? AND kpi_id=?
    LIMIT 1
  ");
  $one->execute([$entryIdAjax, (int)$selected['id']]);
  $entryRow = $one->fetch(PDO::FETCH_ASSOC);
  if (!$entryRow) { echo '<div class="kpi-sub">ไม่พบงวดนี้</div>'; exit; }

  $entryFY = entry_fy($entryRow);
  $canEdit = ($isActive && can_edit_fy($entryFY, $now, 30));

  $entryValues = [];
  $entryResults = [];

  $pv = $pdo->prepare("SELECT threshold_id, value FROM kpi_entry_values WHERE entry_id=?");
  $pv->execute([(int)$entryRow['id']]);
  while ($r = $pv->fetch(PDO::FETCH_ASSOC)) {
    $entryValues[(int)$r['threshold_id']] = (string)$r['value'];
  }

  $rs = $pdo->prepare("SELECT threshold_id, is_pass FROM kpi_entry_threshold_results WHERE entry_id=?");
  $rs->execute([(int)$entryRow['id']]);
  while ($r = $rs->fetch(PDO::FETCH_ASSOC)) {
    $entryResults[(int)$r['threshold_id']] = (int)$r['is_pass'];
  }

  $label = period_label((string)$entryRow['period_type'], (string)$entryRow['period_key']);
  ?>
  <div style="display:grid; gap:10px;">
    <div>
      <div class="kpi-label" style="font-weight:600;color:#16553d; font-size:16px;">
        <?= h($label) ?>
      </div>
      <div class="kpi-sub">
        อัปเดตล่าสุด: <?= h(th_datetime_label((string)$entryRow['updated_at'], true)) ?>
        <?php if ($entryFY !== null): ?> • ปีงบ: <b><?= (int)$entryFY ?></b><?php endif; ?>
      </div>
      <?php if (!$canEdit): ?>
        <div class="kpi-sub" style="margin-top:6px; color:#b42318; font-weight:600;">
          โหมดอ่านอย่างเดียว (แก้ไขได้เฉพาะปีงบที่เปิดให้แก้ไขเท่านั้น<?= !$isActive ? ' • KPI ปิดใช้งาน' : '' ?>)
        </div>
      <?php endif; ?>
    </div>

    <form method="post" id="popupEntryForm" style="display:grid; gap:12px;">
      <input type="hidden" name="action" value="save_entry">
      <input type="hidden" name="kpi_id" value="<?= (int)$selected['id'] ?>">
      <input type="hidden" name="entry_id" value="<?= (int)$entryRow['id'] ?>">

      <div class="kpi-sub">กรอกค่าแยกตามเกณฑ์ (เว้นช่องได้ แต่ต้องกรอกอย่างน้อย 1 ช่อง)</div>

      <div style="display:grid; gap:10px;">
        <?php foreach($thresholds as $th): $tid=(int)$th['id']; ?>
          <div class="kpi-tile" style="padding:12px; border:1px solid var(--line); box-shadow:none;">
            <div class="kpi-label" style="font-weight:650; display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
              <?= h((string)$th['threshold_name']) ?>
              <?php if (isset($entryResults[$tid])): ?>
                <?php $pass = ((int)$entryResults[$tid] === 1); ?>
                <span class="badge <?= $pass ? 'pass' : 'fail' ?>"><?= $pass ? 'ผ่าน' : 'ไม่ผ่าน' ?></span>
              <?php endif; ?>
            </div>

            <div style="margin-top:8px; max-width:320px;">
              <input class="input" type="number" step="0.0001"
                name="values[<?= $tid ?>]"
                value="<?= isset($entryValues[$tid]) ? h($entryValues[$tid]) : '' ?>"
                placeholder="กรอกค่าของเกณฑ์นี้"
                <?= $canEdit ? '' : 'disabled' ?>>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <div style="display:flex; gap:10px; flex-wrap:wrap; justify-content:flex-end;">
        <?php if ($canEdit): ?>
          <button class="btn" type="submit" style="width:auto;">บันทึกการแก้ไข</button>
        <?php else: ?>
          <span class="btn secondary" style="width:auto; opacity:.6; pointer-events:none;">บันทึกการแก้ไข (ปิด)</span>
        <?php endif; ?>
        <button type="button" class="btn secondary" style="width:auto;" onclick="closePopup()">ปิด</button>
      </div>
    </form>
  </div>
  <?php
  exit;
}

if ($ajax === 'event_form') {
  header('Content-Type: text/html; charset=utf-8');

  $eventIdAjax = (int)($_GET['event_id'] ?? 0);
  if ($eventIdAjax <= 0) { echo '<div class="kpi-sub">ไม่พบรายการ</div>'; exit; }

  $one = $pdo->prepare("
    SELECT e.id, e.kpi_id, e.event_datetime, e.value, e.detail, e.threshold_id
    FROM kpi_realtime_events e
    WHERE e.id=? AND e.kpi_id=?
    LIMIT 1
  ");
  $one->execute([$eventIdAjax, (int)$selected['id']]);
  $eventRow = $one->fetch(PDO::FETCH_ASSOC);
  if (!$eventRow) { echo '<div class="kpi-sub">ไม่พบเหตุการณ์นี้</div>'; exit; }

  $eventFY = event_fy($eventRow);
  $canEdit = ($isActive && can_edit_fy($eventFY, $now, 30));

  $dtLocal = '';
  try { $dtLocal = (new DateTime((string)$eventRow['event_datetime']))->format('Y-m-d\TH:i'); } catch (Throwable $e) {}

  ?>
  <div style="display:grid; gap:10px;">
    <div>
      <div class="kpi-label" style="font-weight:600;color:#16553d; font-size:16px;">
        แก้ไขเหตุการณ์ #<?= (int)$eventRow['id'] ?>
      </div>
      <div class="kpi-sub">
        วันเวลา: <?= h(th_datetime_label((string)$eventRow['event_datetime'], true)) ?>
        <?php if ($eventFY !== null): ?> • ปีงบ: <b><?= (int)$eventFY ?></b><?php endif; ?>
      </div>
      <?php if (!$canEdit): ?>
        <div class="kpi-sub" style="margin-top:6px; color:#b42318; font-weight:600;">
          โหมดอ่านอย่างเดียว (แก้ไขได้เฉพาะปีงบที่เปิดให้แก้ไขเท่านั้น<?= !$isActive ? ' • KPI ปิดใช้งาน' : '' ?>)
        </div>
      <?php endif; ?>
    </div>

    <form method="post" id="popupEventForm" style="display:grid; gap:12px; max-width:860px;">
      <input type="hidden" name="action" value="save_event">
      <input type="hidden" name="kpi_id" value="<?= (int)$selected['id'] ?>">
      <input type="hidden" name="event_id" value="<?= (int)$eventRow['id'] ?>">

      <div class="form-row">
        <div>
          <div class="kpi-label">เกณฑ์</div>
          <select class="select" name="threshold_id" required <?= $canEdit ? '' : 'disabled' ?>>
            <option value="">-- เลือกเกณฑ์ --</option>
            <?php foreach($thresholds as $th): ?>
              <option value="<?= (int)$th['id'] ?>" <?= ((int)$eventRow['threshold_id']===(int)$th['id'])?'selected':'' ?>>
                <?= h((string)$th['threshold_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <div class="kpi-label">วันเวลา</div>
          <input class="input" type="datetime-local" name="event_datetime" required
                 value="<?= h($dtLocal) ?>" <?= $canEdit ? '' : 'disabled' ?>>
        </div>
      </div>

      <div class="form-row">
        <div>
          <div class="kpi-label">จำนวน</div>
          <input class="input" type="number" step="1" min="1" name="event_value" required
                 value="<?= h((string)$eventRow['value']) ?>" <?= $canEdit ? '' : 'disabled' ?>>
        </div>
        <div></div>
      </div>

      <div>
        <div class="kpi-label">รายละเอียด</div>
        <textarea class="input" name="detail" rows="3" <?= $canEdit ? '' : 'disabled' ?>><?= h((string)$eventRow['detail']) ?></textarea>
      </div>

      <div style="display:flex; gap:10px; flex-wrap:wrap; justify-content:flex-end;">
        <?php if ($canEdit): ?>
          <button class="btn" type="submit" style="width:auto;">บันทึกการแก้ไข</button>
        <?php else: ?>
          <span class="btn secondary" style="width:auto; opacity:.6; pointer-events:none;">บันทึกการแก้ไข (ปิด)</span>
        <?php endif; ?>
        <button type="button" class="btn secondary" style="width:auto;" onclick="closePopup()">ปิด</button>
      </div>
    </form>
  </div>
  <?php
  exit;
}

/* =========================
   Build FY list for NON-REALTIME dropdown
========================= */
$fyList = [];
$fyList[$currentFY] = true;

if ($trackingType !== 'REALTIME') {
  try {
    $qfy = $pdo->prepare("
      SELECT DISTINCT period_type, period_key, period_start
      FROM kpi_entries
      WHERE kpi_id=?
      ORDER BY period_start DESC
      LIMIT 600
    ");
    $qfy->execute([(int)$selected['id']]);
    while ($r = $qfy->fetch(PDO::FETCH_ASSOC)) {
      $pt = (string)($r['period_type'] ?? '');
      $pk = (string)($r['period_key'] ?? '');
      if ($pt === 'MONTHLY' && preg_match('/^\d{4}-\d{2}$/', $pk)) {
        $fyList[fy_th_from_date(new DateTime($pk.'-01'))] = true;
      } elseif (preg_match('/FY(\d{4})/', $pk, $m)) {
        $fyList[(int)$m[1]] = true;
      } else {
        $ps = (string)($r['period_start'] ?? '');
        if ($ps !== '') $fyList[fy_th_from_date(new DateTime($ps))] = true;
      }
    }
  } catch (Throwable $e) {}
}

$fyYears = array_keys($fyList);
rsort($fyYears);

/* =========================
   LOAD VIEW DATA + Pagination
========================= */
$entries = [];
$events = [];
$summary = [];

$totalRows = 0;
$totalPages = 1;

if ($trackingType === 'REALTIME') {
  // Summary filters: fy + ym
  $sumWhere = "WHERE s.kpi_id=?";
  $sumParams = [(int)$selected['id']];

  if ($fyFilter > 0) {
    [$fs, $fe] = fy_start_end_ad($fyFilter);
    $sumWhere .= " AND s.month_key BETWEEN ? AND ?";
    $sumParams[] = $fs->format('Y-m');
    $sumParams[] = $fe->format('Y-m');
  }
  if ($ymFilter !== '0') {
    $sumWhere .= " AND s.month_key = ?";
    $sumParams[] = $ymFilter;
  }

  $sm = $pdo->prepare("
    SELECT s.month_key, s.sum_value, s.event_count, s.updated_at, s.threshold_id, t.threshold_name
    FROM kpi_realtime_monthly_summary s
    JOIN kpi_thresholds t ON t.id = s.threshold_id
    $sumWhere
    ORDER BY s.month_key DESC, s.threshold_id ASC
    LIMIT 240
  ");
  $sm->execute($sumParams);
  $summary = $sm->fetchAll(PDO::FETCH_ASSOC);

  // Events filters: fy + ym
  $evWhere = "WHERE e.kpi_id=?";
  $evParams = [(int)$selected['id']];

  if ($fyFilter > 0) {
    [$fs, $fe] = fy_start_end_ad($fyFilter);
    $evWhere .= " AND e.event_datetime BETWEEN ? AND ?";
    $evParams[] = $fs->format('Y-m-d H:i:s');
    $evParams[] = $fe->format('Y-m-d H:i:s');
  }
  if ($ymFilter !== '0') {
    $mStart = new DateTime($ymFilter . '-01 00:00:00');
    $mEnd = (clone $mStart)->modify('last day of this month')->setTime(23,59,59);
    $evWhere .= " AND e.event_datetime BETWEEN ? AND ?";
    $evParams[] = $mStart->format('Y-m-d H:i:s');
    $evParams[] = $mEnd->format('Y-m-d H:i:s');
  }

  $cnt = $pdo->prepare("SELECT COUNT(*) FROM kpi_realtime_events e $evWhere");
  $cnt->execute($evParams);
  $totalRows = (int)$cnt->fetchColumn();
  $totalPages = max(1, (int)ceil($totalRows / $perPage));

  $ev = $pdo->prepare("
    SELECT e.id, e.event_datetime, e.value, e.detail, e.threshold_id, t.threshold_name
    FROM kpi_realtime_events e
    JOIN kpi_thresholds t ON t.id = e.threshold_id
    $evWhere
    ORDER BY e.event_datetime DESC
    LIMIT $perPage OFFSET $offset
  ");
  $ev->execute($evParams);
  $events = $ev->fetchAll(PDO::FETCH_ASSOC);

} else {
  $where = "WHERE e.kpi_id=?";
  $params = [(int)$selected['id']];

  if ($fyFilter > 0) {
    [$fs, $fe] = fy_start_end_ad($fyFilter);
    $where .= " AND (
      (e.period_type='MONTHLY' AND e.period_start BETWEEN ? AND ?)
      OR
      (e.period_type<>'MONTHLY' AND e.period_key LIKE ?)
    )";
    $params[] = $fs->format('Y-m-d');
    $params[] = $fe->format('Y-m-d');
    $params[] = "FY{$fyFilter}%";
  }

  $cnt = $pdo->prepare("SELECT COUNT(*) FROM kpi_entries e $where");
  $cnt->execute($params);
  $totalRows = (int)$cnt->fetchColumn();
  $totalPages = max(1, (int)ceil($totalRows / $perPage));

  $en = $pdo->prepare("
    SELECT
      e.id, e.period_type, e.period_key, e.period_start, e.updated_at,
      COALESCE(COUNT(DISTINCT v.threshold_id),0) AS filled_count
    FROM kpi_entries e
    LEFT JOIN kpi_entry_values v ON v.entry_id = e.id
    $where
    GROUP BY e.id, e.period_type, e.period_key, e.period_start, e.updated_at
    ORDER BY e.updated_at DESC, e.id DESC
    LIMIT $perPage OFFSET $offset
  ");
  $en->execute($params);
  $entries = $en->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Staff • รายละเอียด KPI</title>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;600;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <style>
    /* ✅ ลดความหนาโดยรวม (เหมือนที่คุณขอ “ยังหนาไป”) */
    .badge{display:inline-flex;align-items:center;gap:6px;padding:5px 10px;border-radius:999px;font-weight:600;font-size:12px;border:1px solid var(--line);background:#fff;}
    .badge.pass{border-color:#b7e4c7;background:#ecfdf3;color:#14532d;}
    .badge.fail{border-color:#fecaca;background:#fef2f2;color:#991b1b;}
    .badge.warn{border-color:#fde68a;background:#fffbeb;color:#92400e;}

    .card-title{font-weight:650;}
    .kpi-label{font-weight:600;}
    .kpi-sub{font-weight:400;}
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

    /* Popup */
    .popup-overlay{
      display:none; position:fixed; inset:0; background:rgba(0,0,0,.45);
      z-index:9999; padding:24px;
    }
    .popup-box{
      width:980px; max-width:98%; margin:40px auto; background:#fff; border-radius:14px;
      box-shadow:0 20px 60px rgba(0,0,0,.18);
      border:1px solid rgba(0,0,0,.08);
      overflow:hidden;
    }
    .popup-head{
      display:flex; justify-content:space-between; align-items:center; gap:12px;
      padding:14px 16px; background:#f8fafc; border-bottom:1px solid var(--line);
    }
    .popup-title{font-weight:650; color:#0f172a;}
    .popup-close{
      border:none; background:#fff; border:1px solid var(--line); border-radius:10px;
      width:36px; height:36px; cursor:pointer; font-weight:650;
    }
    .popup-body{padding:16px;}

    /* Pagination */
    .pager{
      display:flex;
      gap:8px;
      flex-wrap:wrap;
      margin-top:12px;
      align-items:center;
      justify-content:center;
    }
    .pager-link{
      display:inline-flex;
      align-items:center;
      justify-content:center;
      min-width:36px;
      height:36px;
      padding:0 12px;
      border-radius:999px;
      border:1px solid var(--line);
      background:#fff;
      color:#111;
      font-weight:600;
      text-decoration:none;
      cursor:pointer;
    }
    .pager-link:hover{ filter:brightness(.98); }
    .pager-link.active{ background:#16a34a; color:#fff; border-color:#16a34a; }
    .pager-link.disabled{ opacity:.45; pointer-events:none; }

    /* group row */
    .group-row td{
      background:#f3faf5;
      font-weight:650;
      color:#0f3d1a;
      border-top:2px solid rgba(47,107,0,.18);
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
    <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap;">
      <div>
        <h1 class="card-title" style="margin-bottom:6px;">
          <?= h($showName !== '' ? $showName : $baseName) ?>
          <span class="<?= h($tagClass) ?>"><?= h($tagText) ?></span>
        </h1>
        <div class="kpi-sub">
          หน่วย: <?= h((string)$selected['unit']) ?> • ประเภทติดตาม: <b><?= h((string)$trackingType) ?></b>
          • กำลังดูปีงบ (ชื่อ KPI): <b><?= (int)$fyView ?></b>
          • ปีงบปัจจุบัน: <b><?= (int)$currentFY ?></b>
          <?php if ($isOctOverlap): ?>
            • <span style="color:#027a48;font-weight:600;">ช่วงซ้อนทับ 1–30 ต.ค.: แก้ไขได้ทั้งปีงบ <?= (int)$prevFY ?> และ <?= (int)$currentFY ?></span>
          <?php endif; ?>
          <?php if (!$isActive): ?>
            • <span style="color:#b42318;font-weight:600;">(ปิดใช้งาน)</span>
          <?php endif; ?>
        </div>
        <?php if ($trackingType === 'H6' || $trackingType === 'H12'): ?>
          <div class="kpi-sub" style="margin-top:4px;">
            <?= h($goHint) ?>
          </div>
        <?php endif; ?>
      </div>

      <div style="display:flex; gap:10px; flex-wrap:wrap;">
        <a class="btn secondary" style="width:auto;" href="staff_kpis.php">← กลับตารางสถานะ</a>

        <a class="btn <?= ($canGoEntry ? '' : 'secondary') ?>"
           style="width:auto; <?= ($canGoEntry ? '' : 'pointer-events:none; opacity:.6;') ?>"
           href="<?= h($entryUrl) ?>">ไปหน้ากรอก</a>
      </div>
    </div>

    <div class="card-body" style="display:grid; gap:14px;">

      <?php if (!$isActive): ?>
        <div class="kpi-tile">
          <div class="kpi-sub">
            KPI นี้ถูกปิดใช้งาน: ยังดูข้อมูลย้อนหลังได้ แต่ไม่อนุญาตให้แก้ไข/บันทึกเพิ่ม
          </div>
        </div>
      <?php endif; ?>

      <!-- Filter -->
      <div class="kpi-tile">
        <div class="kpi-label" style="color:#16553d;">ตัวกรอง</div>

        <?php if ($trackingType === 'REALTIME'): ?>
          <form method="get" id="filterRealtimeForm" style="margin-top:8px; display:flex; gap:10px; flex-wrap:wrap; align-items:end;">
            <input type="hidden" name="kpi_id" value="<?= (int)$kpiId ?>">
            <input type="hidden" name="page" value="1">
            <input type="hidden" name="fy_view" value="<?= (int)$fyView ?>">

            <div style="min-width:240px;">
              <div class="kpi-sub" style="margin-bottom:6px;">ปีงบ (กรองรายการ)</div>
              <select class="select" name="fy_filter" id="fySelect">
                <option value="0" <?= $fyFilter===0?'selected':'' ?>>ทุกปีงบ</option>
                <?php
                  $fys = $fyYearsRealtime ?: [$currentFY];
                  foreach($fys as $fy):
                ?>
                  <option value="<?= (int)$fy ?>" <?= ($fyFilter===(int)$fy?'selected':'') ?>><?= (int)$fy ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div style="min-width:240px;">
              <div class="kpi-sub" style="margin-bottom:6px;">เดือน</div>
              <select class="select" name="ym" id="ymSelect">
                <option value="0" <?= $ymFilter==='0'?'selected':'' ?>>ทุกเดือน</option>
                <?php foreach($monthOptions as $ym): ?>
                  <option value="<?= h($ym) ?>" <?= ($ymFilter===$ym?'selected':'') ?>>
                    <?= h(th_month_label($ym)) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <button class="btn secondary" style="width:auto;">ค้นหา</button>

            <div class="kpi-sub" style="margin-left:auto;">
              * ดูย้อนหลังได้ทุกปีงบ/เดือน • แก้ไขได้เฉพาะปีงบที่เปิดให้แก้ไข (<?= $isOctOverlap ? 'ช่วง 1–30 ต.ค. แก้ได้ 2 ปีงบ' : 'ปกติแก้ได้ปีงบปัจจุบัน' ?>)
            </div>
          </form>
        <?php else: ?>
          <form method="get" style="margin-top:8px; display:flex; gap:10px; flex-wrap:wrap; align-items:end;">
            <input type="hidden" name="kpi_id" value="<?= (int)$kpiId ?>">
            <input type="hidden" name="fy_view" value="<?= (int)$fyView ?>">
            <div style="min-width:240px;">
              <div class="kpi-sub" style="margin-bottom:6px;">ปีงบ (กรองรายการ)</div>
              <select class="select" name="fy_filter">
                <option value="0" <?= $fyFilter===0?'selected':'' ?>>ทุกปีงบ</option>
                <?php foreach($fyYears as $fy): ?>
                  <option value="<?= (int)$fy ?>" <?= ($fyFilter===(int)$fy?'selected':'') ?>><?= (int)$fy ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <button class="btn secondary" style="width:auto;">ค้นหา</button>

            <div class="kpi-sub" style="margin-left:auto;">
              * ดูย้อนหลังได้ทุกปีงบ • แก้ไขได้เฉพาะปีงบที่เปิดให้แก้ไข (<?= $isOctOverlap ? 'ช่วง 1–30 ต.ค. แก้ได้ 2 ปีงบ' : 'ปกติแก้ได้ปีงบปัจจุบัน' ?>)
            </div>
          </form>
        <?php endif; ?>
      </div>

      <?php if ($trackingType === 'REALTIME'): ?>

        <div class="kpi-tile">
          <div class="kpi-label" style="color:#16553d;">สรุปรายเดือน (แยกตามเกณฑ์)</div>
          <div class="kpi-sub">จัดกลุ่มตามเดือน และเรียงเกณฑ์เหมือนหน้ากรอก</div>

          <?php if (!$summary): ?>
            <div class="kpi-sub" style="margin-top:8px;">ยังไม่มีข้อมูลสรุป</div>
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
                    foreach($summary as $s):
                      $mk = (string)($s['month_key'] ?? '');
                      if ($mk !== $curMonth):
                        $curMonth = $mk;
                  ?>
                    <tr class="group-row">
                      <td colspan="5">เดือน <?= h(th_month_label($curMonth)) ?></td>
                    </tr>
                  <?php endif; ?>

                    <tr>
                      <td style="font-weight:600;"><?= h(th_month_label($mk)) ?></td>
                      <td><?= h((string)$s['threshold_name']) ?></td>
                      <td><?= h((string)$s['sum_value']) ?></td>
                      <td><?= h((string)$s['event_count']) ?></td>
                      <td><?= h(th_datetime_label((string)$s['updated_at'], true)) ?></td>
                    </tr>

                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>

        <div class="kpi-tile">
          <div class="kpi-label" style="color:#16553d;">เหตุการณ์ (มี Pagination)</div>
          <div class="kpi-sub">กด “ดู/แก้ไข” เพื่อเปิด Pop-up</div>

          <?php if (!$events): ?>
            <div class="kpi-sub" style="margin-top:8px;">ยังไม่มีเหตุการณ์</div>
          <?php else: ?>
            <table class="table" style="margin-top:10px;">
              <thead>
                <tr>
                  <th style="width:260px;">วันเวลา (พ.ศ.)</th>
                  <th>เกณฑ์</th>
                  <th style="width:100px;">จำนวน</th>
                  <th>รายละเอียด</th>
                  <th style="width:120px; text-align:center;">จัดการ</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach($events as $ev): ?>
                  <?php
                    $fyEv = fy_th_from_date(new DateTime((string)$ev['event_datetime']));
                    $editable = ($isActive && can_edit_fy($fyEv, $now, 30));
                    $isWritableFY = in_array($fyEv, $writableFYs, true);
                  ?>
                  <tr>
                    <td style="font-weight:600;">
                      <?= h(th_datetime_label((string)$ev['event_datetime'], true)) ?>
                      <?php if (!$isWritableFY): ?>
                        <span class="badge warn" style="margin-left:8px;">ปีเก่า • อ่านอย่างเดียว</span>
                      <?php endif; ?>
                    </td>
                    <td style="font-weight:600;"><?= h((string)$ev['threshold_name']) ?></td>
                    <td><?= h((string)$ev['value']) ?></td>
                    <td><?= h((string)$ev['detail']) ?></td>
                    <td style="text-align:center;">
                      <button
                        class="btn secondary openPopupEvent"
                        style="width:auto;padding:6px 10px; <?= $isActive ? '' : 'opacity:.6; pointer-events:none;' ?>"
                        data-event-id="<?= (int)$ev['id'] ?>"
                        data-readonly="<?= $editable ? '0' : '1' ?>"
                      >ดู/แก้ไข</button>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>

            <div class="pager">
              <?php
                $fyQS = '&fy_filter='.(int)$fyFilter;
                $ymQS = '&ym='.urlencode((string)$ymFilter);
                $viewQS = '&fy_view='.(int)$fyView;
              ?>

              <?php if ($page > 1): ?>
                <a class="pager-link" href="?kpi_id=<?= (int)$kpiId ?><?= $viewQS ?><?= $fyQS ?><?= $ymQS ?>&page=<?= $page-1 ?>">« ก่อนหน้า</a>
              <?php else: ?>
                <span class="pager-link disabled">« ก่อนหน้า</span>
              <?php endif; ?>

              <?php for($i=1;$i<=$totalPages;$i++): ?>
                <?php if ($i === $page): ?>
                  <span class="pager-link active"><?= $i ?></span>
                <?php else: ?>
                  <a class="pager-link" href="?kpi_id=<?= (int)$kpiId ?><?= $viewQS ?><?= $fyQS ?><?= $ymQS ?>&page=<?= $i ?>"><?= $i ?></a>
                <?php endif; ?>
              <?php endfor; ?>

              <?php if ($page < $totalPages): ?>
                <a class="pager-link" href="?kpi_id=<?= (int)$kpiId ?><?= $viewQS ?><?= $fyQS ?><?= $ymQS ?>&page=<?= $page+1 ?>">ถัดไป »</a>
              <?php else: ?>
                <span class="pager-link disabled">ถัดไป »</span>
              <?php endif; ?>
            </div>

          <?php endif; ?>
        </div>

      <?php else: ?>

        <div class="kpi-tile">
          <div class="kpi-label" style="color:#16553d;">รายการที่เคยกรอก (มี Pagination)</div>
          <div class="kpi-sub">
            <?php if ($totalThresholds > 0): ?>
              เกณฑ์ที่ต้องกรอกทั้งหมด: <b><?= (int)$totalThresholds ?></b> เกณฑ์
            <?php else: ?>
              ยังไม่มีเกณฑ์ (threshold) ของ KPI นี้
            <?php endif; ?>
          </div>

          <?php if (!$entries): ?>
            <div class="kpi-sub" style="margin-top:8px;">ยังไม่มีการกรอก</div>
          <?php else: ?>
            <table class="table" style="margin-top:10px;">
              <thead>
                <tr>
                  <th>งวดที่กรอก</th>
                  <th style="width:220px;">สถานะการกรอก</th>
                  <th style="width:210px;">อัปเดต (พ.ศ.)</th>
                  <th style="width:140px; text-align:center;">จัดการ</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach($entries as $e): ?>
                  <?php
                    $label = period_label((string)$e['period_type'], (string)$e['period_key']);
                    $filled = (int)($e['filled_count'] ?? 0);
                    $missing = max(0, $totalThresholds - $filled);

                    if ($totalThresholds <= 0) {
                      $statusHtml = badge('ยังไม่มีเกณฑ์','warn');
                    } elseif ($missing === 0) {
                      $statusHtml = badge('กรอกครบแล้ว','pass');
                    } else {
                      $statusHtml = badge('ยังไม่กรอก '.$missing.' เกณฑ์','warn');
                    }

                    $rowFY = null;
                    if ((string)$e['period_type'] === 'MONTHLY') {
                      $rowFY = fy_th_from_date(new DateTime((string)$e['period_start']));
                    } else {
                      if (preg_match('/FY(\d{4})/', (string)$e['period_key'], $m)) $rowFY = (int)$m[1];
                    }

                    $editable = ($isActive && can_edit_fy($rowFY, $now, 30));
                    $isWritableFY = ($rowFY !== null && in_array($rowFY, $writableFYs, true));
                  ?>
                  <tr>
                    <td style="font-weight:600;">
                      <?= h($label) ?>
                      <?php if ($rowFY !== null && !$isWritableFY): ?>
                        <span class="badge warn" style="margin-left:8px;">ปีเก่า • อ่านอย่างเดียว</span>
                      <?php endif; ?>
                    </td>
                    <td><?= $statusHtml ?></td>
                    <td><?= h(th_datetime_label((string)$e['updated_at'], true)) ?></td>
                    <td style="text-align:center;">
                      <button
                        class="btn secondary openPopupEntry"
                        style="width:auto;padding:6px 10px; <?= $isActive ? '' : 'opacity:.6; pointer-events:none;' ?>"
                        data-entry-id="<?= (int)$e['id'] ?>"
                        data-readonly="<?= $editable ? '0' : '1' ?>"
                      >ดู/แก้ไข</button>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>

            <div class="pager">
              <?php
                $viewQS = '&fy_view='.(int)$fyView;
                $fyQS = '&fy_filter='.(int)$fyFilter;
              ?>

              <?php if ($page > 1): ?>
                <a class="pager-link" href="?kpi_id=<?= (int)$kpiId ?><?= $viewQS ?><?= $fyQS ?>&page=<?= $page-1 ?>">« ก่อนหน้า</a>
              <?php else: ?>
                <span class="pager-link disabled">« ก่อนหน้า</span>
              <?php endif; ?>

              <?php for($i=1;$i<=$totalPages;$i++): ?>
                <?php if ($i === $page): ?>
                  <span class="pager-link active"><?= $i ?></span>
                <?php else: ?>
                  <a class="pager-link" href="?kpi_id=<?= (int)$kpiId ?><?= $viewQS ?><?= $fyQS ?>&page=<?= (int)$i ?>"><?= (int)$i ?></a>
                <?php endif; ?>
              <?php endfor; ?>

              <?php if ($page < $totalPages): ?>
                <a class="pager-link" href="?kpi_id=<?= (int)$kpiId ?><?= $viewQS ?><?= $fyQS ?>&page=<?= $page+1 ?>">ถัดไป »</a>
              <?php else: ?>
                <span class="pager-link disabled">ถัดไป »</span>
              <?php endif; ?>
            </div>

          <?php endif; ?>
        </div>

      <?php endif; ?>

    </div>
  </div>
</div>

<div class="popup-overlay" id="popup">
  <div class="popup-box">
    <div class="popup-head">
      <div class="popup-title" id="popupTitle">ดู/แก้ไข</div>
      <button class="popup-close" onclick="closePopup()">✕</button>
    </div>
    <div class="popup-body" id="popupBody">
      กำลังโหลด...
    </div>
  </div>
</div>

<script>
function openPopup(title){
  document.getElementById('popupTitle').textContent = title;
  document.getElementById('popupBody').innerHTML = 'กำลังโหลด...';
  document.getElementById('popup').style.display = 'block';
}
function closePopup(){
  document.getElementById('popup').style.display = 'none';
}
document.getElementById('popup').addEventListener('click', (e)=>{
  if (e.target.id === 'popup') closePopup();
});

document.querySelectorAll('.openPopupEntry').forEach(btn=>{
  btn.addEventListener('click', async ()=>{
    const entryId = btn.dataset.entryId;
    openPopup('ดู/แก้ไขงวดที่กรอก');
    const url = new URL(window.location.href);
    url.searchParams.set('ajax','entry_form');
    url.searchParams.set('entry_id', entryId);
    url.searchParams.set('kpi_id', '<?= (int)$kpiId ?>');

    const html = await fetch(url.toString(), { credentials:'same-origin' }).then(r=>r.text());
    document.getElementById('popupBody').innerHTML = html;
  });
});

document.querySelectorAll('.openPopupEvent').forEach(btn=>{
  btn.addEventListener('click', async ()=>{
    const eventId = btn.dataset.eventId;
    openPopup('ดู/แก้ไขเหตุการณ์');
    const url = new URL(window.location.href);
    url.searchParams.set('ajax','event_form');
    url.searchParams.set('event_id', eventId);
    url.searchParams.set('kpi_id', '<?= (int)$kpiId ?>');

    const html = await fetch(url.toString(), { credentials:'same-origin' }).then(r=>r.text());
    document.getElementById('popupBody').innerHTML = html;
  });
});

/* ✅ เปลี่ยน "เดือน" -> submit + page=1
   ✅ เปลี่ยน "ปีงบ" -> reset เดือนเป็น "ทุกเดือน" แล้ว submit + page=1
*/
(function(){
  const form = document.getElementById('filterRealtimeForm');
  const fy = document.getElementById('fySelect');
  const ym = document.getElementById('ymSelect');
  if (!form || !fy || !ym) return;

  ym.addEventListener('change', ()=> form.submit());

  fy.addEventListener('change', ()=>{
    ym.value = '0';
    form.submit();
  });
})();
</script>

</body>
</html>