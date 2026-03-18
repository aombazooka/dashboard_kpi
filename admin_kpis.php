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

function tracking_label(string $t): string {
  return match($t) {
    'REALTIME' => 'Real-time',
    'MONTHLY'  => 'รายเดือน',
    'H6'       => 'ราย 6 เดือน',
    'H12'      => 'ราย 12 เดือน',
    default    => $t
  };
}

/* ===================== Filters (Search + Department) ===================== */
$q = trim((string)($_GET['q'] ?? $_POST['q'] ?? ''));
$dept = (int)($_GET['dept'] ?? $_POST['dept'] ?? 0);
if ($dept < 0) $dept = 0;

// dropdown departments
$departments = $pdo->query("SELECT id, name FROM departments WHERE is_active=1 ORDER BY name ASC")
                   ->fetchAll(PDO::FETCH_ASSOC);

// build WHERE
$where = [];
$params = [];

if ($q !== '') {
  $where[] = "k.kpi_name LIKE :q";
  $params[':q'] = '%' . $q . '%';
}
if ($dept > 0) {
  $where[] = "k.department_id = :dept";
  $params[':dept'] = $dept;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

/* ===================== Pagination ===================== */
$perPage = 5;
$page = (int)($_GET['page'] ?? $_POST['page'] ?? 1);
if ($page < 1) $page = 1;

// total (with filters)
$stTotal = $pdo->prepare("SELECT COUNT(*) FROM kpis k $whereSql");
foreach ($params as $k => $v) {
  $stTotal->bindValue($k, $v, ($k === ':dept') ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stTotal->execute();
$total = (int)$stTotal->fetchColumn();

$totalPages = max(1, (int)ceil($total / $perPage));
if ($page > $totalPages) $page = $totalPages;

$offset = ($page - 1) * $perPage;

/* ===================== Toggle KPI ===================== */
$action = (string)($_POST['action'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'toggle') {
  $id = (int)($_POST['id'] ?? 0);
  $returnPage = (int)($_POST['page'] ?? 1);
  if ($returnPage < 1) $returnPage = 1;

  if ($id <= 0) {
    flash_set('danger', 'ไม่พบรหัส KPI');
    redirect('admin_kpis.php?page='.$returnPage.'&q='.urlencode($q).'&dept='.$dept);
  }

  $st = $pdo->prepare("SELECT is_active FROM kpis WHERE id=? LIMIT 1");
  $st->execute([$id]);
  $row = $st->fetch(PDO::FETCH_ASSOC);

  if (!$row) {
    flash_set('danger', 'ไม่พบ KPI');
    redirect('admin_kpis.php?page='.$returnPage.'&q='.urlencode($q).'&dept='.$dept);
  }

  $new = ((int)$row['is_active'] === 1) ? 0 : 1;
  $pdo->prepare("UPDATE kpis SET is_active=? WHERE id=? LIMIT 1")->execute([$new, $id]);

  flash_set('success', $new ? 'เปิดใช้งาน KPI แล้ว' : 'ปิดใช้งาน KPI แล้ว');
  redirect('admin_kpis.php?page='.$returnPage.'&q='.urlencode($q).'&dept='.$dept);
}

/* ===================== Load KPIs (paged + filtered) ===================== */
$sqlList = "
  SELECT
    k.id, k.kpi_name, k.unit, k.value_type, k.tracking_type, k.is_active,
    d.name AS department_name,
    (SELECT COUNT(*) FROM kpi_thresholds t WHERE t.kpi_id=k.id AND t.is_active=1) AS th_count
  FROM kpis k
  JOIN departments d ON d.id = k.department_id
  $whereSql
  ORDER BY d.name ASC, k.kpi_name ASC
  LIMIT :limit OFFSET :offset
";
$stList = $pdo->prepare($sqlList);
foreach ($params as $k => $v) {
  $stList->bindValue($k, $v, ($k === ':dept') ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stList->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stList->bindValue(':offset', $offset, PDO::PARAM_INT);
$stList->execute();
$kpis = $stList->fetchAll(PDO::FETCH_ASSOC);

/* ===================== Pagination Helper ===================== */
function page_url(int $p, string $q, int $dept): string {
  $qs = ['page' => $p];
  if ($q !== '') $qs['q'] = $q;
  if ($dept > 0) $qs['dept'] = (string)$dept;
  return 'admin_kpis.php?' . http_build_query($qs);
}
function render_pagination(int $page, int $totalPages, string $q, int $dept): string {
  if ($totalPages <= 1) return '';

  $html = '<div style="display:flex; gap:8px; align-items:center; justify-content:flex-end; flex-wrap:wrap; margin-top:14px;">';

  if ($page > 1) $html .= '<a class="btn secondary" style="width:auto;" href="'.h(page_url($page-1, $q, $dept)).'">← ก่อนหน้า</a>';
  else $html .= '<span class="btn secondary" style="width:auto; opacity:.5; pointer-events:none;">← ก่อนหน้า</span>';

  $window = 2;
  $pages = [1];
  for ($i=max(2, $page-$window); $i<=min($totalPages-1, $page+$window); $i++) $pages[] = $i;
  if ($totalPages > 1) $pages[] = $totalPages;

  $pages = array_values(array_unique($pages));
  sort($pages);

  $prev = 0;
  foreach ($pages as $p) {
    if ($prev && $p > $prev + 1) $html .= '<span class="kpi-sub" style="padding:0 6px;">…</span>';
    if ($p === $page) $html .= '<span class="badge pass" style="padding:8px 10px;">'.(int)$p.'</span>';
    else $html .= '<a class="badge" style="text-decoration:none; padding:8px 10px;" href="'.h(page_url($p, $q, $dept)).'">'.(int)$p.'</a>';
    $prev = $p;
  }

  if ($page < $totalPages) $html .= '<a class="btn secondary" style="width:auto;" href="'.h(page_url($page+1, $q, $dept)).'">ถัดไป →</a>';
  else $html .= '<span class="btn secondary" style="width:auto; opacity:.5; pointer-events:none;">ถัดไป →</span>';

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
  <title>Admin • รายการ KPI</title>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;600;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css">
</head>
<body>
<?php require __DIR__ . '/navbar.php'; ?>

<div class="container">

  <?php if ($f): ?>
    <div class="alert <?= h($f['type']) ?>"><?= h($f['msg']) ?></div>
  <?php endif; ?>

  <div class="card">

    <!-- ✅ Header แบบหน้า Users -->
    <div class="card-header" style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;">
      <div>
        <h1 class="card-title" style="margin:0;">รายการ KPI</h1>
        <div class="kpi-sub">ค้นหา/กรองตามชื่อ KPI และทีมพัฒนา • เปิด/ปิดการใช้งานได้</div>
      </div>

      <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
        <span class="badge">ทั้งหมด <?= (int)$total ?></span>
        <a class="btn" style="width:auto;" href="admin_kpi_form.php">+ เพิ่ม KPI</a>
      </div>
    </div>

    <div class="card-body">

      <!-- ✅ Filter bar: ค้นหาชื่อ + หน่วยงาน -->
      <form method="get" style="display:flex; gap:10px; align-items:end; flex-wrap:wrap; margin-bottom:12px;">
        <div style="min-width:280px; flex:1;">
          <div class="kpi-label">ค้นหาตามชื่อตัวชี้วัด</div>
          <input
            class="input"
            type="text"
            name="q"
            placeholder="ค้นหาชื่อตัวชี้วัด..."
            value="<?= h($q) ?>"
          >
        </div>

        <div style="min-width:280px; flex:1;">
          <div class="kpi-label">กรองตามทีมพัฒนา</div>
          <select class="select" name="dept">
            <option value="0">-- ทุกทีมพัฒนา --</option>
            <?php foreach ($departments as $d): ?>
              <option value="<?= (int)$d['id'] ?>" <?= ((int)$dept === (int)$d['id']) ? 'selected' : '' ?>>
                <?= h((string)$d['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <button class="btn" type="submit" style="width:auto;">ค้นหา</button>

        <?php if ($q !== '' || $dept > 0): ?>
          <a class="btn secondary" style="width:auto; text-align:center;" href="admin_kpis.php">ล้าง</a>
        <?php endif; ?>
      </form>

      <table class="table">
        <thead>
          <tr>
            <th style="width:70px;">#</th>
            <th>หน่วยงาน</th>
            <th>ตัวชี้วัด</th>
            <th style="width:130px;">ติดตาม</th>
            <th style="width:90px;">หน่วย</th>
            <th style="width:90px;">ประเภท</th>
            <th style="width:120px;">เกณฑ์</th>
            <th style="width:170px;">สถานะ</th>
            <th style="width:200px;">การจัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($kpis as $k): ?>
            <?php $active = ((int)$k['is_active'] === 1); ?>
            <tr>
              <td><?= (int)$k['id'] ?></td>
              <td><?= h((string)$k['department_name']) ?></td>
              <td style="font-weight:600;"><?= h((string)$k['kpi_name']) ?></td>
              <td><span class="badge"><?= h(tracking_label((string)$k['tracking_type'])) ?></span></td>
              <td><?= h((string)$k['unit']) ?></td>
              <td><?= h((string)$k['value_type']) ?></td>
              <td>
                <?= ((int)$k['th_count'] > 0)
                  ? '<span class="badge pass">'.(int)$k['th_count'].' รายการ</span>'
                  : '<span class="badge warn">ไม่มี</span>' ?>
              </td>

              <td>
                <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                  <?= $active ? '<span class="badge pass">Active</span>' : '<span class="badge fail">Inactive</span>' ?>

                  <form method="post" style="margin:0;">
                    <input type="hidden" name="action" value="toggle">
                    <input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
                    <input type="hidden" name="page" value="<?= (int)$page ?>">
                    <input type="hidden" name="q" value="<?= h($q) ?>">
                    <input type="hidden" name="dept" value="<?= (int)$dept ?>">

                    <label class="tgl-wrap" title="<?= $active ? 'คลิกเพื่อปิดใช้งาน' : 'คลิกเพื่อเปิดใช้งาน' ?>">
                      <span class="tgl">
                        <input type="checkbox" <?= $active ? 'checked' : '' ?> onchange="this.form.submit()">
                        <span class="track"><span class="thumb"></span></span>
                      </span>
                      <span class="tgl-text"><?= $active ? 'ON' : 'OFF' ?></span>
                    </label>
                  </form>
                </div>
              </td>

              <td>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                  <a class="btn secondary" style="width:auto;" href="admin_kpi_form.php?id=<?= (int)$k['id'] ?>">แก้ไข</a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>

          <?php if (!$kpis): ?>
            <tr><td colspan="9" class="kpi-sub">ไม่พบข้อมูลตามเงื่อนไขที่ค้นหา</td></tr>
          <?php endif; ?>
        </tbody>
      </table>

      <?= render_pagination($page, $totalPages, $q, $dept) ?>

      <div class="kpi-sub" style="margin-top:10px;">
        * เกณฑ์ต้องมีอย่างน้อย 1 รายการ และช่อง “เกณฑ์ผ่าน” จะขึ้นตามรอบประเมินที่ติ๊ก (ครึ่งปี/ปีงบ)
      </div>
    </div>
  </div>

</div>
</body>
</html>
