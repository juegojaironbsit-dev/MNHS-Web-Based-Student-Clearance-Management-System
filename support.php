<?php
require 'config.php';
require 'support_helper.php';
require_role('admin');

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $supportMsg = handle_support_post($pdo);
        if ($supportMsg !== null) {
            $msg = $supportMsg;
        }
    } catch (RuntimeException $ex) {
        $err = $ex->getMessage();
    } catch (PDOException $ex) {
        $err = 'Database error while updating support ticket.';
    }
}

$supportFilter = trim((string)($_GET['support_status'] ?? ''));
$supportTickets = [];
try {
    $supportTickets = fetch_support_tickets($pdo, $supportFilter, 40);
} catch (PDOException $ex) {
    $supportTickets = [];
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
<title>Support Dashboard — MNHS Clearance</title>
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
  .school-brand { display: inline-flex; align-items: center; gap: 8px; font-weight: 700; font-size: 0.92rem; color: #ffffff; }
  .school-brand img { width: 28px; height: 28px; object-fit: contain; border-radius: 50%; background: #ffffff; padding: 2px; }
  .admin-nav { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 8px; }
  .nav-btn {
    display: inline-flex; align-items: center; gap: 6px;
    background: rgba(15, 23, 42, 0.8); color: #f8fafc !important;
    border: 1px solid rgba(255, 255, 255, 0.22); padding: 6px 12px; border-radius: 8px;
    text-decoration: none; font-size: 0.86rem; font-weight: 600;
  }
  .nav-btn:hover { background: rgba(30, 41, 59, 0.95); }
  .nav-btn.primary-nav { background: #2563eb; border-color: #3b82f6; }
  .nav-btn.logout-nav { background: rgba(153, 27, 27, 0.85); border-color: rgba(248, 113, 113, 0.45); }
  .pending-badge {
    background: #ef4444; color: #ffffff; padding: 1px 7px; border-radius: 999px;
    font-size: 0.75rem; font-weight: 700;
  }
  .card {
    background: rgba(15, 23, 42, 0.85) !important; backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.15) !important; border-radius: 12px;
    padding: 20px; color: #ffffff !important; box-shadow: 0 8px 32px rgba(0, 0, 0, 0.45);
  }
  .card h2, .card p, .card th, .card td { color: #f8fafc !important; }
  .card input, .card select {
    background-color: rgba(15, 23, 42, 0.75) !important;
    border: 1px solid rgba(255, 255, 255, 0.22) !important; color: #ffffff !important;
    border-radius: 6px; padding: 6px 10px;
  }
  .card select option { background: #0f172a; color: #ffffff; }
  .toolbar { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 12px; }
</style>
</head>
<body>

<header class="top">
  <div class="school-brand">
    <img src="assets/mnhs_logo.jpg" alt="MNHS Logo">
    <span>Muntinlupa National High School — Support</span>
  </div>
  <nav class="admin-nav">
    <a href="admin.php" class="nav-btn">Dashboard</a>
    <a href="requests.php" class="nav-btn">
      <span>Registrations</span>
      <?php if ($pendingCount > 0): ?><span class="pending-badge"><?= $pendingCount ?></span><?php endif; ?>
    </a>
    <a href="report.php" class="nav-btn">Reports</a>
    <a href="support.php" class="nav-btn primary-nav">Support</a>
    <a href="logs.php" class="nav-btn">Activity Logs</a>
    <a href="logout.php" class="nav-btn logout-nav">Log out</a>
  </nav>
  <div>Signed in as <strong><?= e($_SESSION['user']['name'] ?? 'Admin') ?></strong></div>
</header>

<main>
  <?php if ($msg): ?><div class="alert ok"><?= e($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert"><?= e($err) ?></div><?php endif; ?>

  <section class="card">
    <div class="toolbar">
      <h2 style="margin:0;">Student Problems &amp; Support</h2>
      <form method="get" class="inline" style="margin:0;">
        <select name="support_status" aria-label="Filter support tickets">
          <option value="">All statuses</option>
          <option value="Open" <?= $supportFilter === 'Open' ? 'selected' : '' ?>>Open</option>
          <option value="In Review" <?= $supportFilter === 'In Review' ? 'selected' : '' ?>>In Review</option>
          <option value="Resolved" <?= $supportFilter === 'Resolved' ? 'selected' : '' ?>>Resolved</option>
        </select>
        <button type="submit">Filter</button>
      </form>
    </div>

    <table>
      <tr><th>ID &amp; Date</th><th>Student</th><th>Problem</th><th>Update</th></tr>
      <?php if (!$supportTickets): ?>
        <tr><td colspan="4" class="muted">No support tickets found.</td></tr>
      <?php else: ?>
        <?php foreach ($supportTickets as $stTicket): ?>
          <?php
            $stLower = strtolower((string)$stTicket['status']);
            $stBadge = $stLower === 'resolved' ? 'cleared' : ($stLower === 'in review' ? 'pending' : 'deficient');
          ?>
          <tr>
            <td><strong>#<?= (int)$stTicket['id'] ?></strong><div class="muted"><?= e($stTicket['created_at']) ?></div></td>
            <td>
              <strong><?= e($stTicket['student_name'] ?? 'Student') ?></strong>
              <div class="muted">LRN: <?= e($stTicket['lrn']) ?></div>
            </td>
            <td>
              <span class="badge <?= e($stBadge) ?>"><?= e($stTicket['status']) ?></span>
              <div style="margin-top:4px;"><strong><?= e($stTicket['subject']) ?></strong></div>
              <small class="muted"><?= e($stTicket['message']) ?></small>
            </td>
            <td>
              <form method="post" style="display:grid; gap:6px; min-width:220px;">
                <input type="hidden" name="action" value="resolve_support">
                <input type="hidden" name="ticket_id" value="<?= (int)$stTicket['id'] ?>">
                <select name="status">
                  <option value="Open" <?= $stTicket['status'] === 'Open' ? 'selected' : '' ?>>Open</option>
                  <option value="In Review" <?= $stTicket['status'] === 'In Review' ? 'selected' : '' ?>>In Review</option>
                  <option value="Resolved" <?= $stTicket['status'] === 'Resolved' ? 'selected' : '' ?>>Resolved</option>
                </select>
                <input type="text" name="admin_reply" value="<?= e($stTicket['admin_reply'] ?? '') ?>" placeholder="Reply to student">
                <button type="submit" class="primary">Save</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </table>
  </section>
</main>
</body>
</html>