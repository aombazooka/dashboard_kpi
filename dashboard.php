<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>KPI Dashboard System</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Thai:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    :root{
      --bg:#f4f7fb;
      --card:#ffffff;
      --text:#0f172a;
      --muted:#64748b;
      --border:#e5e7eb;

      --brand:#0b6b2a;
      --brand2:#0a7a2b;
      --brandDark:#07541f;

      --ok:#16a34a;
      --bad:#dc2626;
      --warn:#f59e0b;
      --info:#0ea5e9;
      --none:#cbd5e1;

      --radius:16px;
      --shadow:0 10px 30px rgba(2,6,23,.08);
      --shadow2:0 6px 16px rgba(2,6,23,.06);

      --gap:14px;
    }

    *{box-sizing:border-box}
    body{
      margin:0;
      font-family:"Noto Sans Thai", system-ui, -apple-system, Segoe UI, Roboto, Arial;
      background:var(--bg);
      color:var(--text);
    }
    a{color:inherit;text-decoration:none}
    button, input, select{font-family:inherit}

    /* ===== Topbar ===== */
    .topbar{
      background:linear-gradient(90deg,var(--brand),var(--brandDark));
      color:#fff;
      padding:14px 18px;
      position:sticky;top:0;z-index:50;
      box-shadow:0 10px 22px rgba(0,0,0,.12);
    }
    .topbar-inner{
      max-width:1280px;margin:0 auto;
      display:flex;align-items:center;justify-content:space-between;gap:12px;
    }
    .top-left{display:flex;align-items:center;gap:12px}
    .logo{
      width:36px;height:36px;border-radius:12px;
      background:rgba(255,255,255,.18);
      display:grid;place-items:center;
      font-weight:900;
      border:1px solid rgba(255,255,255,.25);
    }
    .title{font-weight:800;letter-spacing:.2px}
    .subtitle{font-size:12px;opacity:.9;margin-top:2px}
    .top-right{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
    .pill{
      background:rgba(255,255,255,.16);
      border:1px solid rgba(255,255,255,.22);
      padding:8px 10px;border-radius:999px;
      font-size:13px;
      display:flex;align-items:center;gap:8px;
    }
    .icon-btn{
      width:36px;height:36px;border-radius:12px;
      border:1px solid rgba(255,255,255,.22);
      background:rgba(255,255,255,.16);
      color:#fff;cursor:pointer;
      display:grid;place-items:center;
    }
    .icon-btn:hover{filter:brightness(.95)}

    /* ===== Page Layout ===== */
    .page{
      max-width:1280px;margin:16px auto 26px;padding:0 16px;
      display:grid;grid-template-columns: 260px 1fr;
      gap:var(--gap);
      align-items:start;
    }

    /* ===== Sidebar ===== */
    .sidebar{
      position:sticky; top:78px;
      align-self:start;
    }
    .side-card{
      background:var(--card);
      border:1px solid var(--border);
      border-radius:var(--radius);
      box-shadow:var(--shadow2);
      padding:12px;
    }
    .role-card{
      display:flex;gap:10px;align-items:center;
      padding:12px;border-radius:14px;
      border:1px solid var(--border);
      background:#fff;
      margin-bottom:10px;
    }
    .avatar{
      width:44px;height:44px;border-radius:14px;
      background:linear-gradient(135deg,#e9f7ee,#d9f1e2);
      border:1px solid rgba(11,107,42,.18);
      display:grid;place-items:center;
      font-weight:900;color:var(--brand);
    }
    .role-name{font-weight:800}
    .role-desc{font-size:12px;color:var(--muted);margin-top:2px;line-height:1.25}
    .role-card.active{
      border-color:rgba(11,107,42,.35);
      box-shadow:0 10px 20px rgba(11,107,42,.10);
    }

    /* ===== Main ===== */
    .main{
      display:flex;flex-direction:column;gap:var(--gap);
    }
    .panel{
      background:var(--card);
      border:1px solid var(--border);
      border-radius:var(--radius);
      box-shadow:var(--shadow);
    }

    /* ===== Filters Row ===== */
    .filters{
      padding:14px;
      display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between;
    }
    .filters-left,.filters-right{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
    .field{
      display:flex;gap:8px;align-items:center;
      padding:9px 10px;border-radius:12px;
      border:1px solid var(--border);
      background:#fff;
      min-height:40px;
    }
    .field label{font-size:13px;color:var(--muted)}
    .field select{
      border:none;outline:none;background:transparent;
      font-size:14px;min-width:120px;
      padding-right:6px;
    }
    .btn{
      border:none;cursor:pointer;
      padding:10px 14px;border-radius:12px;
      background:var(--brand2);color:#fff;font-weight:800;
      display:inline-flex;align-items:center;gap:8px;
      min-height:40px;
    }
    .btn:hover{filter:brightness(.96)}
    .btn.secondary{
      background:#fff;color:var(--brand2);
      border:1px solid rgba(11,107,42,.25);
    }
    .seg{
      padding:9px 10px;border:1px solid var(--border);
      border-radius:12px;background:#fff;display:flex;gap:10px;flex-wrap:wrap;
    }
    .seg .item{display:flex;gap:6px;align-items:center;font-size:14px}
    .seg input{accent-color: var(--brand2);}

    /* ===== Section Head ===== */
    .section-head{
      padding:14px 14px 0;
      display:flex;align-items:flex-end;justify-content:space-between;gap:10px;
    }
    .section-title{
      font-size:16px;font-weight:900;margin:0;
    }
    .section-note{
      font-size:12px;color:var(--muted);
    }

    /* ===== Stat Cards ===== */
    .stats{
      padding:12px 14px 14px;
      display:grid;grid-template-columns: repeat(6, 1fr);
      gap:12px;
    }
    .stat{
      border:1px solid var(--border);
      border-radius:14px;
      background:#fff;
      padding:12px;
      min-height:86px;
      position:relative;
      overflow:hidden;
    }
    .stat .k{font-size:12px;color:var(--muted);margin-bottom:8px}
    .stat .v{font-size:26px;font-weight:950;line-height:1.05}
    .stat .s{font-size:12px;color:var(--muted);margin-top:6px}
    .tag{
      position:absolute;top:10px;right:10px;
      font-size:11px;font-weight:800;
      padding:6px 9px;border-radius:999px;
      border:1px solid var(--border);
      background:#fff;
      color:var(--muted);
    }
    .stat.ok  .v{color:var(--ok)}
    .stat.bad .v{color:var(--bad)}
    .stat.warn .v{color:var(--warn)}
    .stat.info .v{color:var(--info)}

    /* ===== Snapshot Grid ===== */
    .snapshot{
      padding:14px;
      display:grid;
      grid-template-columns: 1.2fr 1fr 360px;
      gap:12px;
      align-items:stretch;
    }
    .box{
      border:1px solid var(--border);
      border-radius:14px;
      background:#fff;
      padding:12px;
      min-height:280px;
    }
    .box h3{
      margin:0 0 10px;
      font-size:14px;font-weight:900;
      display:flex;align-items:center;justify-content:space-between;gap:10px;
    }

    /* ===== Simple "Bar chart" placeholder ===== */
    .bars{margin-top:10px;display:flex;flex-direction:column;gap:10px}
    .bar-row{display:grid;grid-template-columns: 52px 1fr;gap:10px;align-items:center}
    .bar-label{font-size:13px;color:var(--muted);font-weight:800}
    .bar-track{
      height:14px;border-radius:999px;
      background:#eef2f7;border:1px solid #e7edf6;
      overflow:hidden;display:flex;
    }
    .bar-pass{background:rgba(22,163,74,.85)}
    .bar-fail{background:rgba(220,38,38,.85)}
    .bar-pend{background:rgba(245,158,11,.85)}
    .legend{display:flex;gap:12px;flex-wrap:wrap;margin-top:10px;font-size:12px;color:var(--muted)}
    .lg{display:flex;gap:6px;align-items:center}
    .sw{width:10px;height:10px;border-radius:999px;background:var(--none)}
    .sw.ok{background:rgba(22,163,74,.85)}
    .sw.bad{background:rgba(220,38,38,.85)}
    .sw.warn{background:rgba(245,158,11,.85)}
    .sw.none{background:var(--none)}

    /* ===== Heatmap ===== */
    .heatwrap{margin-top:10px;border:1px solid #f1f5f9;border-radius:12px;overflow:auto;max-height:240px}
    table{border-collapse:separate;border-spacing:0;width:100%}
    th,td{padding:10px 10px;font-size:13px;border-bottom:1px solid #f1f5f9;white-space:nowrap}
    th{position:sticky;top:0;background:#fbfdff;color:var(--muted);font-weight:900}
    .hm{
      display:inline-flex;align-items:center;gap:8px;
      padding:6px 10px;border-radius:999px;border:1px solid var(--border);
      font-weight:800;font-size:12px;
      background:#fff;
    }
    .dot{width:9px;height:9px;border-radius:999px;background:var(--none)}
    .hm.passed{border-color:rgba(22,163,74,.25);background:rgba(22,163,74,.06);color:var(--ok)}
    .hm.passed .dot{background:var(--ok)}
    .hm.failed{border-color:rgba(220,38,38,.25);background:rgba(220,38,38,.06);color:var(--bad)}
    .hm.failed .dot{background:var(--bad)}
    .hm.pending{border-color:rgba(245,158,11,.25);background:rgba(245,158,11,.08);color:var(--warn)}
    .hm.pending .dot{background:var(--warn)}
    .hm.notyet{border-color:rgba(148,163,184,.35);background:rgba(148,163,184,.10);color:var(--muted)}
    .hm.notyet .dot{background:var(--none)}

    /* ===== Donut placeholder ===== */
    .donut{
      margin:12px auto 6px;
      width:210px;height:210px;border-radius:999px;
      background: conic-gradient(
        rgba(22,163,74,.85) 0 58%,
        rgba(220,38,38,.85) 58% 76%,
        rgba(245,158,11,.85) 76% 100%
      );
      position:relative;
      box-shadow:0 10px 20px rgba(2,6,23,.08);
      border:1px solid rgba(2,6,23,.06);
    }
    .donut:after{
      content:"";
      position:absolute;inset:36px;
      background:#fff;border-radius:999px;
      border:1px solid rgba(2,6,23,.06);
    }
    .donut-center{
      position:absolute;inset:0;
      display:grid;place-items:center;
      z-index:2;
      font-weight:950;font-size:40px;color:var(--brand2);
      text-align:center;
    }
    .donut-center small{
      display:block;font-size:12px;color:var(--muted);font-weight:800;margin-top:6px
    }

    /* ===== KPI Table ===== */
    .tablewrap{padding:0 14px 14px}
    .kpi-table{
      border:1px solid #f1f5f9;border-radius:14px;overflow:auto;background:#fff;
    }
    .kpi-table table{min-width:980px}
    .chip{
      display:inline-flex;align-items:center;gap:6px;
      padding:7px 10px;border-radius:999px;border:1px solid var(--border);
      font-weight:900;font-size:12px;background:#fff;color:var(--muted);
    }
    .chip.rt{border-color:rgba(14,165,233,.25);background:rgba(14,165,233,.08);color:var(--info)}
    .chip.mo{border-color:rgba(11,107,42,.22);background:rgba(11,107,42,.07);color:var(--brand2)}
    .chip.s6{border-color:rgba(245,158,11,.25);background:rgba(245,158,11,.10);color:var(--warn)}
    .chip.y1{border-color:rgba(148,163,184,.35);background:rgba(148,163,184,.10);color:var(--muted)}

    .status{
      display:inline-flex;align-items:center;gap:8px;
      padding:7px 10px;border-radius:999px;
      font-weight:950;font-size:12px;border:1px solid var(--border);
      background:#fff;
    }
    .status.ok{border-color:rgba(22,163,74,.25);background:rgba(22,163,74,.06);color:var(--ok)}
    .status.bad{border-color:rgba(220,38,38,.25);background:rgba(220,38,38,.06);color:var(--bad)}
    .status.warn{border-color:rgba(245,158,11,.25);background:rgba(245,158,11,.10);color:var(--warn)}
    .status.notyet{border-color:rgba(148,163,184,.35);background:rgba(148,163,184,.10);color:var(--muted)}
    .status .dot{width:9px;height:9px;border-radius:999px;background:currentColor}

    .act{
      display:flex;gap:8px;flex-wrap:wrap;
    }
    .mini{
      border:none;cursor:pointer;
      padding:9px 10px;border-radius:12px;
      font-weight:900;font-size:12px;
      background:#fff;border:1px solid var(--border);
    }
    .mini.primary{
      background:var(--brand2);color:#fff;border-color:rgba(11,107,42,.25);
    }
    .mini.primary:hover{filter:brightness(.96)}
    .mini:hover{background:#f8fafc}

    /* ===== Responsive ===== */
    @media (max-width:1200px){
      .snapshot{grid-template-columns:1fr; }
    }
    @media (max-width:980px){
      .page{grid-template-columns:1fr;}
      .sidebar{position:relative;top:0}
      .stats{grid-template-columns: repeat(2, 1fr);}
    }
    @media (max-width:520px){
      .stats{grid-template-columns: 1fr;}
      .donut{width:190px;height:190px}
      .donut:after{inset:32px}
    }
  </style>
</head>

<body>

  <!-- Topbar -->
  <header class="topbar">
    <div class="topbar-inner">
      <div class="top-left">
        <div class="logo">K</div>
        <div>
          <div class="title">ระบบติดตามและรายงานผลตัวชี้วัด (KPI Dashboard System)</div>
          <div class="subtitle">Dashboard หน้าหลัก (รองรับ Director/Staff) — ปีงบ 1 ต.ค.–30 ก.ย.</div>
        </div>
      </div>

      <div class="top-right">
        <div class="pill">ปีงบ: <b>2567</b></div>
        <div class="pill">รอบประเมิน: <b>ครึ่งปี</b></div>
        <button class="icon-btn" title="แจ้งเตือน">🔔</button>
        <button class="icon-btn" title="บัญชีผู้ใช้">👤</button>
        <button class="icon-btn" title="ออกจากระบบ">⎋</button>
      </div>
    </div>
  </header>

  <div class="page">

    <!-- Sidebar (แสดงตาม Role / ตัวอย่างนี้เลือก Director) -->
    <aside class="sidebar">
      <div class="side-card">
        <div class="role-card">
          <div class="avatar">A</div>
          <div>
            <div class="role-name">Administrator</div>
            <div class="role-desc">จัดการผู้ใช้/หน่วยงาน<br>กำหนดสิทธิ์การใช้งาน</div>
          </div>
        </div>

        <div class="role-card">
          <div class="avatar">S</div>
          <div>
            <div class="role-name">Staff</div>
            <div class="role-desc">เพิ่ม/แก้ไข KPI ของหน่วยงาน<br>กรอกผลตามรอบติดตาม</div>
          </div>
        </div>

        <div class="role-card active">
          <div class="avatar">D</div>
          <div>
            <div class="role-name">Director</div>
            <div class="role-desc">ดู Dashboard / รายงานผล<br>ดูได้ทุกหน่วยงาน (อ่านอย่างเดียว)</div>
          </div>
        </div>
      </div>
    </aside>

    <!-- Main -->
    <main class="main">

      <!-- Filters Panel -->
      <section class="panel">
        <div class="filters">
          <div class="filters-left">
            <div class="field">
              <label>ปีงบ</label>
              <select>
                <option>2567 (2024)</option>
                <option>2568 (2025)</option>
                <option>2569 (2026)</option>
              </select>
            </div>

            <div class="field">
              <label>รอบประเมิน</label>
              <select>
                <option>ครึ่งปี (1 ต.ค.–31 มี.ค.)</option>
                <option>รอบปี (1 ต.ค.–30 ก.ย.)</option>
              </select>
            </div>

            <div class="field">
              <label>หน่วยงาน</label>
              <select>
                <option>ภาพรวมทุกหน่วยงาน</option>
                <option>ICC</option>
                <option>IM</option>
                <option>IT</option>
                <option>RM</option>
              </select>
            </div>

            <button class="btn">ค้นหา ➜</button>
            <button class="btn secondary">รีเซ็ต</button>
          </div>

          <div class="filters-right">
            <div class="seg" title="เลือกประเภท KPI (Tracking Frequency)">
              <label class="item"><input type="checkbox" checked> Real-time</label>
              <label class="item"><input type="checkbox" checked> รายเดือน</label>
              <label class="item"><input type="checkbox"> ราย 6 เดือน</label>
              <label class="item"><input type="checkbox"> ราย 12 เดือน</label>
            </div>
          </div>
        </div>

        <div class="section-head">
          <h2 class="section-title">สรุปภาพรวมการประเมิน (ก่อนเลือก Filter)</h2>
          <div class="section-note">อัปเดตล่าสุด: วันนี้ 10:45</div>
        </div>

        <!-- Executive Summary Cards -->
        <div class="stats">
          <div class="stat">
            <div class="tag">องค์กร</div>
            <div class="k">หน่วยงานทั้งหมด</div>
            <div class="v">8</div>
            <div class="s">รวมทั้งองค์กร</div>
          </div>

          <div class="stat info">
            <div class="tag">KPI</div>
            <div class="k">KPI ทั้งหมด (Active)</div>
            <div class="v">25</div>
            <div class="s">ใช้งาน 20 / ปิด 5</div>
          </div>

          <div class="stat">
            <div class="tag">รอบนี้</div>
            <div class="k">ประเมินแล้ว (Evaluated)</div>
            <div class="v">18</div>
            <div class="s">มี Summary แล้ว</div>
          </div>

          <div class="stat ok">
            <div class="tag">สถานะ</div>
            <div class="k">ผ่านเกณฑ์</div>
            <div class="v">11</div>
            <div class="s">จาก Evaluated</div>
          </div>

          <div class="stat bad">
            <div class="tag">สถานะ</div>
            <div class="k">ไม่ผ่านเกณฑ์</div>
            <div class="v">7</div>
            <div class="s">ควรติดตาม</div>
          </div>

          <div class="stat warn">
            <div class="tag">ข้อมูล</div>
            <div class="k">ระหว่างดำเนินการ / ค้างกรอก</div>
            <div class="v">6</div>
            <div class="s">ยังไม่มี Summary รอบนี้</div>
          </div>
        </div>
      </section>

      <!-- Section B: Organization Performance Snapshot -->
      <section class="panel">
        <div class="section-head">
          <h2 class="section-title">Section B: Organization Performance Snapshot</h2>
          <div class="section-note">ภาพรวมผลประเมินระดับหน่วยงาน + ความเสี่ยงตามประเภท KPI</div>
        </div>

        <div class="snapshot">

          <!-- B1: Stacked Bar (Placeholder) -->
          <div class="box">
            <h3>
              <span>เปรียบเทียบหน่วยงาน (ผ่าน/ไม่ผ่าน/ค้าง)</span>
              <span class="section-note">Stacked Bar</span>
            </h3>

            <!-- ตัวอย่างแท่งซ้อน (ปรับ % ได้ตามข้อมูลจริง) -->
            <div class="bars">
              <div class="bar-row">
                <div class="bar-label">ICC</div>
                <div class="bar-track" aria-label="ICC passed/fail/pending">
                  <div class="bar-pass" style="width:62%"></div>
                  <div class="bar-fail" style="width:18%"></div>
                  <div class="bar-pend" style="width:20%"></div>
                </div>
              </div>

              <div class="bar-row">
                <div class="bar-label">IM</div>
                <div class="bar-track">
                  <div class="bar-pass" style="width:55%"></div>
                  <div class="bar-fail" style="width:25%"></div>
                  <div class="bar-pend" style="width:20%"></div>
                </div>
              </div>

              <div class="bar-row">
                <div class="bar-label">IT</div>
                <div class="bar-track">
                  <div class="bar-pass" style="width:44%"></div>
                  <div class="bar-fail" style="width:36%"></div>
                  <div class="bar-pend" style="width:20%"></div>
                </div>
              </div>

              <div class="bar-row">
                <div class="bar-label">RM</div>
                <div class="bar-track">
                  <div class="bar-pass" style="width:58%"></div>
                  <div class="bar-fail" style="width:12%"></div>
                  <div class="bar-pend" style="width:30%"></div>
                </div>
              </div>
            </div>

            <div class="legend">
              <div class="lg"><span class="sw ok"></span> ผ่าน</div>
              <div class="lg"><span class="sw bad"></span> ไม่ผ่าน</div>
              <div class="lg"><span class="sw warn"></span> ระหว่างดำเนินการ/ค้าง</div>
            </div>

            <p class="section-note" style="margin:10px 0 0;">
              * ใช้ข้อมูลจาก <b>kpi_summaries</b> เทียบกับเกณฑ์ใน <b>kpi_criteria_versions</b> ตามรอบที่เลือก
            </p>
          </div>

          <!-- B2: Heatmap -->
          <div class="box">
            <h3>
              <span>Heatmap: หน่วยงาน × ประเภท KPI</span>
              <span class="section-note">Risk Matrix</span>
            </h3>

            <div class="heatwrap">
              <table>
                <thead>
                  <tr>
                    <th style="min-width:120px;">หน่วยงาน</th>
                    <th>Real-time</th>
                    <th>รายเดือน</th>
                    <th>6 เดือน</th>
                    <th>12 เดือน</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td style="font-weight:900;">ICC</td>
                    <td><span class="hm passed"><span class="dot"></span> ผ่าน</span></td>
                    <td><span class="hm pending"><span class="dot"></span> ค้าง</span></td>
                    <td><span class="hm passed"><span class="dot"></span> ผ่าน</span></td>
                    <td><span class="hm failed"><span class="dot"></span> ไม่ผ่าน</span></td>
                  </tr>
                  <tr>
                    <td style="font-weight:900;">IM</td>
                    <td><span class="hm passed"><span class="dot"></span> ผ่าน</span></td>
                    <td><span class="hm passed"><span class="dot"></span> ผ่าน</span></td>
                    <td><span class="hm pending"><span class="dot"></span> ค้าง</span></td>
                    <td><span class="hm passed"><span class="dot"></span> ผ่าน</span></td>
                  </tr>
                  <tr>
                    <td style="font-weight:900;">IT</td>
                    <td><span class="hm pending"><span class="dot"></span> ค้าง</span></td>
                    <td><span class="hm failed"><span class="dot"></span> ไม่ผ่าน</span></td>
                    <td><span class="hm passed"><span class="dot"></span> ผ่าน</span></td>
                    <td><span class="hm notyet"><span class="dot"></span> ยังไม่ถึงรอบ</span></td>
                  </tr>
                  <tr>
                    <td style="font-weight:900;">RM</td>
                    <td><span class="hm passed"><span class="dot"></span> ผ่าน</span></td>
                    <td><span class="hm passed"><span class="dot"></span> ผ่าน</span></td>
                    <td><span class="hm passed"><span class="dot"></span> ผ่าน</span></td>
                    <td><span class="hm pending"><span class="dot"></span> ค้าง</span></td>
                  </tr>
                </tbody>
              </table>
            </div>

            <p class="section-note" style="margin:10px 0 0;">
              สีสถานะ: ผ่าน / ไม่ผ่าน / ระหว่างดำเนินการ / ยังไม่ถึงรอบประเมิน
            </p>
          </div>

          <!-- B3: Overall Donut (Placeholder) -->
          <div class="box">
            <h3>
              <span>ความสำเร็จรวม (ทั้งองค์กร)</span>
              <span class="section-note">Donut</span>
            </h3>

            <div class="donut" aria-label="Overall donut chart"></div>
            <div class="donut-center">
              61%
              <small>Passed / Evaluated</small>
            </div>

            <div class="legend" style="justify-content:center;margin-top:14px">
              <div class="lg"><span class="sw ok"></span> ผ่าน (11)</div>
              <div class="lg"><span class="sw bad"></span> ไม่ผ่าน (7)</div>
              <div class="lg"><span class="sw warn"></span> ค้าง (6)</div>
            </div>

            <p class="section-note" style="margin:10px 0 0;">
              * KPI ราย 12 เดือน ในรอบครึ่งปี → แสดง “ยังไม่ประเมิน”
            </p>
          </div>

        </div>
      </section>

      <!-- KPI Detail Table (Director View) -->
      <section class="panel">
        <div class="section-head">
          <h2 class="section-title">รายการตัวชี้วัด (KPI) ตาม Filter ที่เลือก</h2>
          <div class="section-note">คลิก “ดูข้อมูล” เพื่อ drill-down รายละเอียด</div>
        </div>

        <div class="tablewrap">
          <div class="kpi-table">
            <table>
              <thead>
                <tr>
                  <th>หน่วยงาน</th>
                  <th>KPI</th>
                  <th>ตัวชี้วัด (KPI)</th>
                  <th>รอบติดตาม</th>
                  <th>ครึ่งปี</th>
                  <th>รอบปี</th>
                  <th>สถานะ</th>
                  <th style="min-width:180px;">จัดการ</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td style="font-weight:900;">ICC</td>
                  <td>KPI-102</td>
                  <td>จำนวนเหตุการณ์ที่เกิดขึ้น</td>
                  <td><span class="chip rt">REALTIME</span></td>
                  <td>14</td>
                  <td>—</td>
                  <td><span class="status bad"><span class="dot"></span> ไม่ผ่านเกณฑ์</span></td>
                  <td>
                    <div class="act">
                      <button class="mini">ดูข้อมูล</button>
                      <button class="mini primary">รายงาน</button>
                    </div>
                  </td>
                </tr>

                <tr>
                  <td style="font-weight:900;">RM</td>
                  <td>KPI-204</td>
                  <td>ความรวดเร็วการตอบสนอง</td>
                  <td><span class="chip mo">MONTHLY</span></td>
                  <td>89</td>
                  <td>91</td>
                  <td><span class="status ok"><span class="dot"></span> ผ่านเกณฑ์</span></td>
                  <td>
                    <div class="act">
                      <button class="mini">ดูข้อมูล</button>
                      <button class="mini primary">รายงาน</button>
                    </div>
                  </td>
                </tr>

                <tr>
                  <td style="font-weight:900;">IM</td>
                  <td>KPI-206</td>
                  <td>ระดับความพึงพอใจ</td>
                  <td><span class="chip s6">SIX_MONTH</span></td>
                  <td>2.6</td>
                  <td>—</td>
                  <td><span class="status warn"><span class="dot"></span> ระหว่างดำเนินการ</span></td>
                  <td>
                    <div class="act">
                      <button class="mini">ดูข้อมูล</button>
                      <button class="mini">ส่งเตือน</button>
                    </div>
                  </td>
                </tr>

                <tr>
                  <td style="font-weight:900;">IT</td>
                  <td>KPI-203</td>
                  <td>แก้ไขระบบภายใน SLA</td>
                  <td><span class="chip y1">TWELVE_MONTH</span></td>
                  <td>—</td>
                  <td>—</td>
                  <td><span class="status notyet"><span class="dot"></span> ยังไม่ถึงรอบประเมิน</span></td>
                  <td>
                    <div class="act">
                      <button class="mini">ดูข้อมูล</button>
                      <button class="mini">—</button>
                    </div>
                  </td>
                </tr>

              </tbody>
            </table>
          </div>
        </div>
      </section>

    </main>
  </div>

</body>
</html>
