<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
auth_bootstrap();

$u = current_user();
?>
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;600;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="navbar.css">

<div class="navbar">
  <div class="nav-inner">

    <!-- LOGO -->
    <a class="brand" href="index.php">
      <span class="brand-dot"></span>
      <span>SSR KPI</span>
    </a>

    <!-- MENU -->
    <div class="nav-links">

      <?php if (!$u): ?>
        <!-- ยังไม่ login -->
        <a class="nav-link" href="index.php">หน้าแรก</a>
      <?php endif; ?>

      <?php if ($u && $u['role'] === 'ADMIN'): ?>
        <a class="nav-link" href="admin_kpis.php">KPI</a>
        <a class="nav-link" href="admin_departments.php">ทีมพัฒนา</a>
        <a class="nav-link" href="admin_users.php">ผู้ใช้</a>
        <a class="nav-link" href="admin_kpis_save.php">บันทึกผล KPI</a>

      <?php elseif ($u && $u['role'] === 'STAFF'): ?>
        <a class="nav-link" href="staff_dashboard.php">Dashboard ทีมพัฒนา</a>
        <a class="nav-link" href="staff_kpis.php">บันทึกผล KPI</a>
        <a class="nav-link" href="staff_name_kpis.php">แก้ไขชื่อ KPI</a>

      <?php elseif ($u && $u['role'] === 'DIRECTOR'): ?>
        <a class="nav-link" href="director_dashboard.php">Dashboard ผู้บริหาร</a>
      <?php endif; ?>

    </div>

    <!-- USER -->
    <div class="nav-right">
      <?php if ($u): ?>
        <div class="user-pill">
          <?= h($u['username']) ?> • <?= h($u['role']) ?>
        </div>
        <a class="nav-link" href="logout.php">ออกจากระบบ</a>
      <?php else: ?>
        <a class="nav-link" href="login.php">เข้าสู่ระบบ</a>
      <?php endif; ?>
    </div>

  </div>
</div>
