<?php
require 'config.php';
require 'support_helper.php';
require_role('admin');

$msg = '';
$err = '';

$logFilter = trim((string)($_GET['log_type'] ?? ''));
$allowedFilters = ['CREATE_USER', 'OPEN_PERIOD', 'CLOSE_PERIOD', 'APPROVE_REG', 'REJECT_REG', 'RESOLVE_SUPPORT'];

$logs = [];
try {
    if ($logFilter !== '' && in_array($logFilter, $allowedFilters, true)) {
        $lStmt = $pdo->prepare(
            'SELECT actor_username, actor_role, action_type, description, created_at
             FROM activity_logs
             WHERE action_type = ?
             ORDER BY id DESC
             LIMIT 50'
        );
        $lStmt->execute([$logFilter]);
        $logs = $lStmt->fetchAll();
    } else {
        $logFilter = '';
        $logs = $pdo->query(
            'SELECT actor_username, actor_role, action_type, description, created_at
             FROM activity_logs
             ORDER BY id DESC
             LIMIT 50'
        )->fetchAll();
    }
} catch (PDOException $ex) {
    $err = 'Could not load activity logs.';
}

$pendingCount = 0;
try {
    $pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM registration_requests WHERE status = 'pending'")->fetchColumn();
} catch (PDOException $ex) {
    $pendingCount = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Activity Logs — MNHS Clearance</title>
<link rel="stylesheet" href="assets/style.css">
<style>
  body {
    margin: 0; padding: 0; min-height: 100vh;
    font-family: system-ui, -apple-system, Arial, sans-serif; color: #ffffff;
    background: linear-gradient(rgba(22, 101, 52, 0.78), rgba(22, 101, 52, 0.78)),
                url('assets/MNHS.webp') no-repeat center center fixed;
    background-size: cover;
  }
  header.top {
    position: relative; z-index: 50;
    display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px;
  }
  .school-brand {
    display: inline-flex; align-items: center; gap: 8px;
    font-weight: 700; font-size: 0.92rem; color: #ffffff;
  }
  .school-brand img {
    width: 28px; height: 28px; object-fit: contain; border-radius: 50%;
    background: #ffffff; padding: 2px;
  }
  .admin-nav { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 8px; }
  .nav-btn {
    display: inline-flex; align-items: center; gap: 6px;
    background: rgba(15, 23, 42, 0.8); color: #f8fafc !important;
    border: 1px solid rgba(255, 255, 255, 0.22); padding: 6px 12px; border-radius: 8px;
    text-decoration: none; font-size: 0.86rem; font-weight: 600; cursor: pointer;
    transition: background 0.2s, border-color 0.2s;
  }
  .nav-btn:hover { background: rgba(30, 41, 59, 0.95); border-color: rgba(255, 255, 255, 0.45); }
  .nav-btn.primary-nav { background: #2563eb; border-color: #3b82f6; }
  .nav-btn.primary-nav:hover { background: #1d4ed8; }
  .nav-btn.logout-nav { background: rgba(153, 27, 27, 0.85); border-color: rgba(248, 113, 113, 0.45); }
  .nav-btn.logout-nav:hover { background: #991b1b; }
  .pending-badge {
    background: #ef4444; color: #ffffff; padding: 1px 7px; border-radius: 999px;
    font-size: 0.75rem; font-weight: 700;
  }
  .admin-meta { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 10px; font-size: 0.88rem; }
  .card {
    background: rgba(15, 23, 42, 0.85) !important; backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.15) !important; border-radius: 12px;
    padding: 20px; color: #ffffff !important; box-shadow: 0 8px 32px rgba(0, 0, 0, 0.45);
  }
  .card h2, .card p, .card label, .card th, .card td { color: #f8fafc !important; }
  .card select {
    background-color: rgba(15, 23, 42, 0.75) !important;
    border: 1px solid rgba(255, 255, 255, 0.22) !important; color: #ffffff !important;
    border-radius: 6px; padding: 6px 10px;
  }
  .card select option { background: #0f172a; color: #ffffff; }
  .log-toolbar {
    display: flex; flex-wrap: wrap; justify-content: space-between;
    align-items: center; gap: 10px; margin-bottom: 12px;
  }
  .log-tag {
    display: inline-block; padding: 2px 8px; border-radius: 6px;
    font-size: 0.76rem; font-weight: 700;
    background: rgba(34, 197, 94, 0.2); border: 1px solid rgba(74, 222, 128, 0.4);
    color: #bbf7d0 !important;
  }
</style>
</head>
<body>

<header class="top">
  <div class="school-brand">
    <img src="assets/mnhs_logo.jpg" alt="MNHS Logo">
    <span>Muntinlupa National High School — Activity Logs</span>
  </div>
  <nav class="admin-nav" aria-label="Administrator navigation">
    <a href="admin.php" class="nav-btn">Dashboard</a>
    <a href="requests.php" class="nav-btn">
      <span>Registrations</span>
      <?php if ($pendingCount > 0): ?><span class="pending-badge"><?= $pendingCount ?></span><?php endif; ?>
    </a>
    <a href="report.php" class="nav-btn">Reports</a>
    <a href="support.php" class="nav-btn">Support</a>
    <a href="logs.php" class="nav-btn primary-nav">Activity Logs</a>
    <a href="logout.php" class="nav-btn logout-nav">Log out</a>
  </nav>
  <div class="admin-meta">
    <span>Signed in as <strong><?= e($_SESSION['user']['name'] ?? 'Admin') ?></strong></span>
  </div>
</header>

<main>
  <?php if ($msg): ?><div class="alert ok"><?= e($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert"><?= e($err) ?></div><?php endif; ?>

  <section class="card" id="activity-logs">
    <div class="log-toolbar">
      <h2 style="margin:0;">Activity Logs</h2>
      <form method="get" class="inline" style="margin:0;">
        <select name="log_type" aria-label="Filter activity logs">
          <option value="">All actions</option>
          <option value="CREATE_USER" <?= $logFilter === 'CREATE_USER' ? 'selected' : '' ?>>Create User</option>
          <option value="OPEN_PERIOD" <?= $logFilter === 'OPEN_PERIOD' ? 'selected' : '' ?>>Open Period</option>
          <option value="CLOSE_PERIOD" <?= $logFilter === 'CLOSE_PERIOD' ? 'selected' : '' ?>>Close Period</option>
          <option value="APPROVE_REG" <?= $logFilter === 'APPROVE_REG' ? 'selected' : '' ?>>Approve Registration</option>
          <option value="REJECT_REG" <?= $logFilter === 'REJECT_REG' ? 'selected' : '' ?>>Reject Registration</option>
          <option value="RESOLVE_SUPPORT" <?= $logFilter === 'RESOLVE_SUPPORT' ? 'selected' : '' ?>>Resolve Support</option>
        </select>
        <button type="submit">Filter</button>
      </form>
    </div>

    <table>
      <tr>
        <th>Timestamp</th>
        <th>User</th>
        <th>Action</th>
        <th>Details</th>
      </tr>
      <?php if (!$logs): ?>
        <tr><td colspan="4" class="muted">No activity logs recorded yet.</td></tr>
      <?php else: ?>
        <?php foreach ($logs as $row): ?>
          <tr>
            <td><?= e($row['created_at']) ?></td>
            <td>
              <?= e($row['actor_username']) ?>
              <?php if (!empty($row['actor_role'])): ?>
                <div class="muted"><small><?= e($row['actor_role']) ?></small></div>
              <?php endif; ?>
            </td>
            <td><span class="log-tag"><?= e($row['action_type']) ?></span></td>
            <td><?= e($row['description']) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </table>
  </section>
</main>
</body>
</html>