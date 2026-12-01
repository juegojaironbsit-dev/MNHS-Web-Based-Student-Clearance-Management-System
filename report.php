<?php
require 'config.php';
require_role('admin');

$periods = $pdo->query('SELECT * FROM clearance_periods ORDER BY id DESC')->fetchAll();
$pid = (int)($_GET['period'] ?? 0);
if (!$pid) {
    $act = active_period($pdo);
    $pid = (int)($act['id'] ?? ($periods[0]['id'] ?? 0));
}
$period = null;
foreach ($periods as $p) {
    if ((int)$p['id'] === $pid) {
        $period = $p;
    }
}

$offices = [];
$students = [];
$studentTotal = (int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
$officeTotal = (int)$pdo->query('SELECT COUNT(*) FROM signatories')->fetchColumn();

$pendingCount = 0;
try {
    $pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM registration_requests WHERE status = 'pending'")->fetchColumn();
} catch (PDOException $ex) {
    $pendingCount = 0;
}

if ($period) {
    $o = $pdo->prepare(
        "SELECT s.office_name,
           COALESCE(SUM(r.status = 'cleared'), 0) AS cleared,
           COALESCE(SUM(r.status = 'deficient'), 0) AS deficient
         FROM signatories s
         LEFT JOIN clearance_records r ON r.signatory_id = s.id AND r.period_id = ?
         GROUP BY s.id, s.office_name
         ORDER BY s.office_name"
    );
    $o->execute([$pid]);
    $offices = $o->fetchAll();

    $s = $pdo->prepare(
        "SELECT u.full_name, st.lrn, st.grade_level, st.section, ad.full_name AS adviser,
           (SELECT COUNT(*) FROM clearance_records r WHERE r.student_id = st.id AND r.period_id = ? AND r.status = 'cleared') AS cleared,
           (SELECT COUNT(*) FROM clearance_records r WHERE r.student_id = st.id AND r.period_id = ? AND r.status = 'deficient') AS deficient,
           (SELECT COUNT(*) FROM adviser_approvals a WHERE a.student_id = st.id AND a.period_id = ?) AS approved
         FROM students st
         JOIN users u ON u.id = st.user_id
         LEFT JOIN users ad ON ad.id = st.adviser_id
         ORDER BY st.grade_level, st.section, u.full_name"
    );
    $s->execute([$pid, $pid, $pid]);
    $students = $s->fetchAll();
}
$completed = count(array_filter($students, fn($r) => (int)$r['approved'] > 0));
$periodTitle = $period ? (string)($period['quarter'] ?? $period['period_name'] ?? $period['name'] ?? '') : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Clearance Report — MNHS Clearance</title>
<link rel="stylesheet" href="assets/style.css">
<style>
  body {
    margin: 0; padding: 0; min-height: 100vh; font-family: Arial, sans-serif; color: #ffffff;
    background: linear-gradient(rgba(15, 23, 42, 0.85), rgba(15, 23, 42, 0.85)), url('assets/MNHS.webp') no-repeat center center fixed;
    background-size: cover;
  }
  header.top {
    background: rgba(15, 23, 42, 0.95); padding: 0.75rem 2rem; display: flex; flex-wrap: wrap;
    justify-content: space-between; align-items: center; gap: 1rem;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1); position: relative; z-index: 50;
  }
  .brand { display: flex; align-items: center; gap: 0.85rem; }
  .brand img { height: 42px; width: 42px; object-fit: contain; border-radius: 50%; background: #ffffff; padding: 2px; }
  .brand-text { display: flex; flex-direction: column; line-height: 1.2; }
  .brand-title { font-size: 1.05rem; font-weight: bold; color: #ffffff; }
  .brand-subtitle { font-size: 0.85rem; color: #4ade80; }
  .admin-nav { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 0.5rem; }
  .nav-btn {
    display: inline-flex; align-items: center; gap: 0.4rem;
    background: rgba(30, 41, 59, 0.9); color: #f8fafc;
    border: 1px solid rgba(255, 255, 255, 0.18); padding: 0.45rem 0.8rem; border-radius: 6px;
    text-decoration: none; font-size: 0.85rem; font-weight: bold;
  }
  .nav-btn:hover { background: #334155; }
  .nav-btn.primary-nav { background: #16a34a; border-color: #22c55e; color: #ffffff; }
  .nav-btn.primary-nav:hover { background: #15803d; }
  .nav-btn.logout-nav { background: rgba(127, 29, 29, 0.85); border-color: rgba(239, 68, 68, 0.45); color: #fecaca; }
  .nav-btn.logout-nav:hover { background: #991b1b; }
  .pending-badge {
    background: #ef4444; color: #ffffff; padding: 0.1rem 0.45rem; border-radius: 999px;
    font-size: 0.75rem; font-weight: bold;
  }
  .top-right { display: flex; align-items: center; gap: 0.85rem; }
  .school-right { display: flex; align-items: center; gap: 0.65rem; }
  .school-right img { height: 38px; width: 38px; object-fit: contain; border-radius: 50%; background: #ffffff; padding: 2px; }
  .school-right-text { display: flex; flex-direction: column; text-align: right; line-height: 1.15; }
  .school-right-title { font-size: 0.9rem; font-weight: bold; color: #ffffff; }
  .school-right-sub { font-size: 0.78rem; color: #4ade80; }
  main { max-width: 1100px; margin: 2rem auto; padding: 0 1rem; }
  .card {
    background: rgba(30, 41, 59, 0.85); backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 12px; padding: 1.5rem; margin-bottom: 1.5rem;
  }
  .card h2 {
    margin-top: 0; color: #f8fafc; font-size: 1.25rem;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1); padding-bottom: 0.75rem;
  }
  .alert { background: rgba(239, 68, 68, 0.2); border: 1px solid #ef4444; color: #fca5a5; padding: 0.75rem; border-radius: 8px; margin-bottom: 1.5rem; }
  form.inline { display: inline-flex; flex-wrap: wrap; gap: 0.5rem; align-items: center; }
  select, button {
    background: rgba(15, 23, 42, 0.85); color: #ffffff;
    border: 1px solid rgba(255, 255, 255, 0.2); border-radius: 6px; padding: 0.5rem 0.75rem; font-weight: bold;
  }
  select option { background: #0f172a; color: #ffffff; }
  button { cursor: pointer; }
  button.primary { background: #16a34a; border-color: #22c55e; color: #ffffff; }
  button.primary:hover { background: #15803d; }
  table { width: 100%; border-collapse: collapse; margin-top: 0.5rem; }
  th, td { padding: 0.85rem; text-align: left; border-bottom: 1px solid rgba(255, 255, 255, 0.1); vertical-align: middle; }
  th { color: #94a3b8; font-weight: 600; font-size: 0.9rem; }
  .badge { padding: 0.25rem 0.6rem; border-radius: 6px; font-size: 0.8rem; font-weight: bold; }
  .badge.cleared { background: #166534; color: #4ade80; border: 1px solid #22c55e; }
  .muted { color: #94a3b8; }

  @media print {
    body {
      background: #ffffff !important;
      color: #0f172a !important;
    }
    header.top,
    .no-print {
      display: none !important;
    }
    main {
      max-width: 100% !important;
      margin: 0 !important;
      padding: 0 !important;
    }
    .card {
      background: #ffffff !important;
      color: #0f172a !important;
      border: 1px solid #cbd5e1 !important;
      backdrop-filter: none !important;
      box-shadow: none !important;
      break-inside: avoid;
      margin-bottom: 12px !important;
    }
    .card h2,
    .card p,
    .card th,
    .card td,
    .muted {
      color: #0f172a !important;
    }
    th, td {
      border-bottom: 1px solid #cbd5e1 !important;
    }
    .badge.cleared {
      background: #dcfce7 !important;
      color: #166534 !important;
      border-color: #16a34a !important;
    }
  }
</style>
</head>
<body>

<header class="top">
  <div class="brand">
    <img src="assets/mnhs_logo.jpg" alt="MNHS Logo">
    <div class="brand-text">
      <span class="brand-title">Clearance Report</span>
      <span class="brand-subtitle">Muntinlupa National High School</span>
    </div>
  </div>

  <nav class="admin-nav" aria-label="Administrator navigation">
    <a href="admin.php" class="nav-btn">Dashboard</a>
    <a href="requests.php" class="nav-btn">
      <span>Registrations</span>
      <?php if ($pendingCount > 0): ?><span class="pending-badge"><?= $pendingCount ?></span><?php endif; ?>
    </a>
    <a href="report.php" class="nav-btn primary-nav">Reports</a>
    <a href="support.php" class="nav-btn">Support</a>
    <a href="logs.php" class="nav-btn">Activity Logs</a>
    <a href="logout.php" class="nav-btn logout-nav">Log out</a>
  </nav>

  <div class="top-right">
    <span><?= e($_SESSION['user']['name'] ?? 'Admin') ?></span>
    <div class="school-right">
      <div class="school-right-text">
        <span class="school-right-title">Muntinlupa National</span>
        <span class="school-right-sub">High School</span>
      </div>
      <img src="assets/mnhs_logo.jpg" alt="MNHS Logo">
    </div>
  </div>
</header>

<main>
  <section class="card no-print">
    <form method="get" class="inline">
      <select name="period">
        <?php foreach ($periods as $p): ?>
          <?php $pLabel = (string)($p['quarter'] ?? $p['period_name'] ?? $p['name'] ?? ''); ?>
          <option value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === $pid ? 'selected' : '' ?>>
            SY <?= e($p['school_year']) ?><?= $pLabel !== '' ? ' — ' . e($pLabel) : '' ?><?= !empty($p['is_active']) ? ' (open)' : '' ?>
          </option>
        <?php endforeach; ?>
      </select>
      <button type="submit">Show</button>
      <button type="button" class="primary" onclick="window.print()">Print / Save as PDF</button>
    </form>
  </section>

  <?php if (!$period): ?>
    <div class="alert">No clearance period yet. Create one on the admin page.</div>
  <?php else: ?>
    <section class="card">
      <h2>Muntinlupa National High School — Clearance Summary, SY <?= e($period['school_year']) ?><?= $periodTitle !== '' ? ' (' . e($periodTitle) . ')' : '' ?></h2>
      <p>Fully completed (all offices + adviser approval): <strong><?= $completed ?></strong> of <strong><?= $studentTotal ?></strong> students.</p>
      <p class="muted">Generated <?= date('F d, Y g:i A') ?></p>
    </section>

    <section class="card">
      <h2>By office</h2>
      <table>
        <tr><th>Office</th><th>Cleared</th><th>Deficient</th><th>Pending</th></tr>
        <?php foreach ($offices as $r): ?>
          <tr>
            <td><?= e($r['office_name']) ?></td>
            <td><?= (int)$r['cleared'] ?></td>
            <td><?= (int)$r['deficient'] ?></td>
            <td><?= max(0, $studentTotal - (int)$r['cleared'] - (int)$r['deficient']) ?></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </section>

    <section class="card">
      <h2>By student</h2>
      <table>
        <tr><th>Name</th><th>LRN</th><th>Grade/Section</th><th>Adviser</th><th>Offices cleared</th><th>Deficiencies</th><th>Adviser approval</th></tr>
        <?php foreach ($students as $r): ?>
          <tr>
            <td><?= e($r['full_name']) ?></td>
            <td><?= e($r['lrn']) ?></td>
            <td><?= e($r['grade_level'] . ' - ' . $r['section']) ?></td>
            <td><?= e($r['adviser'] ?? '—') ?></td>
            <td><?= (int)$r['cleared'] ?>/<?= $officeTotal ?></td>
            <td><?= (int)$r['deficient'] ?></td>
            <td><span class="badge <?= (int)$r['approved'] > 0 ? 'cleared' : '' ?>"><?= (int)$r['approved'] > 0 ? 'Approved' : 'Not yet' ?></span></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </section>
  <?php endif; ?>
</main>
</body>
</html>