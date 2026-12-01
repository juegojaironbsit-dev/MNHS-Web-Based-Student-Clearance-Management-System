<?php
require 'config.php';
require_role('adviser');

$uid = (int)$_SESSION['user']['id'];
$period = active_period($pdo);
$total = (int)$pdo->query('SELECT COUNT(*) FROM signatories')->fetchColumn();
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $period) {
    $sid = (int)($_POST['student_id'] ?? 0);
    $action = $_POST['action'] ?? 'approve';

    $own = $pdo->prepare('SELECT COUNT(*) FROM students WHERE id = ? AND adviser_id = ?');
    $own->execute([$sid, $uid]);
    $isOwnStudent = (int)$own->fetchColumn() === 1;

    // Remove an existing final adviser approval without logging a remove action
    if ($action === 'remove') {
        if ($isOwnStudent) {
            $del = $pdo->prepare('DELETE FROM adviser_approvals WHERE student_id = ? AND period_id = ? AND adviser_id = ?');
            $del->execute([$sid, (int)$period['id'], $uid]);
            $msg = 'Final approval removed.';
        } else {
            $err = 'Student not found under your advisory.';
        }
    } else {
        // Verify all signatory offices have cleared the advisee before granting final approval
        $cl = $pdo->prepare("SELECT COUNT(*) FROM clearance_records WHERE student_id = ? AND period_id = ? AND status = 'cleared'");
        $cl->execute([$sid, (int)$period['id']]);

        if ($isOwnStudent && $total > 0 && (int)$cl->fetchColumn() === $total) {
            $pdo->prepare('INSERT IGNORE INTO adviser_approvals (student_id, period_id, adviser_id) VALUES (?, ?, ?)')
                ->execute([$sid, (int)$period['id'], $uid]);
            $msg = 'Final approval recorded.';
        } else {
            $err = 'This student cannot be approved yet (not all offices have cleared them).';
        }
    }
}

// Fetch advisees along with office clearance counts and final approval status
$students = [];
if ($period) {
    $q = $pdo->prepare(
        "SELECT st.id, u.full_name, st.grade_level, st.section,
            (SELECT COUNT(*) FROM clearance_records r WHERE r.student_id = st.id AND r.period_id = ? AND r.status = 'cleared') AS cleared,
            (SELECT COUNT(*) FROM clearance_records r WHERE r.student_id = st.id AND r.period_id = ? AND r.status = 'deficient') AS deficient,
            (SELECT COUNT(*) FROM adviser_approvals a WHERE a.student_id = st.id AND a.period_id = ?) AS approved
         FROM students st
         JOIN users u ON u.id = st.user_id
         WHERE st.adviser_id = ?
         ORDER BY st.grade_level, st.section, u.full_name"
    );
    $q->execute([(int)$period['id'], (int)$period['id'], (int)$period['id'], $uid]);
    $students = $q->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Adviser Portal</title>
<link rel="stylesheet" href="assets/style.css">
<style>
  body {
    margin: 0; padding: 0; min-height: 100vh; font-family: Arial, sans-serif; color: #ffffff;
    background: linear-gradient(rgba(15, 23, 42, 0.85), rgba(15, 23, 42, 0.85)), url('assets/MNHS.webp') no-repeat center center fixed;
    background-size: cover;
  }
  header.top {
    background: rgba(15, 23, 42, 0.95); padding: 0.75rem 2rem; display: flex;
    justify-content: space-between; align-items: center; border-bottom: 1px solid rgba(255, 255, 255, 0.1);
  }
  .brand { display: flex; align-items: center; gap: 0.85rem; }
  .brand img { height: 42px; width: 42px; object-fit: contain; border-radius: 50%; background: #ffffff; padding: 2px; }
  .brand-text { display: flex; flex-direction: column; line-height: 1.2; }
  .brand-title { font-size: 1.05rem; font-weight: bold; color: #ffffff; }
  .brand-subtitle { font-size: 0.85rem; color: #4ade80; }
  .top-right { display: flex; align-items: center; gap: 0.85rem; }
  .school-right { display: flex; align-items: center; gap: 0.65rem; }
  .school-right img { height: 38px; width: 38px; object-fit: contain; border-radius: 50%; background: #ffffff; padding: 2px; }
  .school-right-text { display: flex; flex-direction: column; text-align: right; line-height: 1.15; }
  .school-right-title { font-size: 0.9rem; font-weight: bold; color: #ffffff; }
  .school-right-sub { font-size: 0.78rem; color: #4ade80; }
  header.top a { color: #60a5fa; text-decoration: none; }
  main { max-width: 1100px; margin: 2rem auto; padding: 0 1rem; }
  .card {
    background: rgba(30, 41, 59, 0.85); backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 12px; padding: 1.5rem; margin-bottom: 1.5rem;
  }
  .card h2 { margin-top: 0; color: #f8fafc; font-size: 1.25rem; border-bottom: 1px solid rgba(255, 255, 255, 0.1); padding-bottom: 0.75rem; }
  .alert.ok { background: rgba(22, 101, 52, 0.8); border: 1px solid #4ade80; color: #bbf7d0; padding: 0.75rem; border-radius: 8px; margin-bottom: 1.5rem; }
  .alert { background: rgba(239, 68, 68, 0.2); border: 1px solid #ef4444; color: #fca5a5; padding: 0.75rem; border-radius: 8px; margin-bottom: 1.5rem; }
  .bar.small {
    background: rgba(255, 255, 255, 0.2); height: 8px; border-radius: 4px; overflow: hidden;
    width: 120px; display: inline-block; vertical-align: middle; margin-right: 8px;
  }
  .fill { background: #22c55e; height: 100%; }
  table { width: 100%; border-collapse: collapse; margin-top: 0.5rem; }
  th, td { padding: 0.85rem; text-align: left; border-bottom: 1px solid rgba(255, 255, 255, 0.1); vertical-align: middle; }
  th { color: #94a3b8; font-weight: 600; font-size: 0.9rem; }
  .badge { padding: 0.25rem 0.6rem; border-radius: 6px; font-size: 0.8rem; font-weight: bold; text-transform: capitalize; }
  .badge.cleared { background: #166534; color: #4ade80; border: 1px solid #22c55e; }
  .badge.deficient { background: #7f1d1d; color: #fca5a5; border: 1px solid #ef4444; }
  .badge:not(.cleared):not(.deficient) { background: #334155; color: #cbd5e1; border: 1px solid #475569; }
  form.inline { display: inline-flex; gap: 0.5rem; align-items: center; }
  button.primary { background: #16a34a; color: white; border: none; padding: 0.5rem 1rem; border-radius: 6px; font-weight: bold; cursor: pointer; }
  button.primary:hover { background: #15803d; }
  button.remove-btn { background: #475569; color: #f8fafc; border: 1px solid rgba(255, 255, 255, 0.2); padding: 0.5rem 0.85rem; border-radius: 6px; font-weight: bold; cursor: pointer; }
  button.remove-btn:hover { background: #334155; }
  .muted { color: #94a3b8; }
</style>
</head>
<body>

<header class="top">
  <div class="brand">
    <img src="assets/mnhs_logo.jpg" alt="MNHS Logo">
    <div class="brand-text">
      <span class="brand-title">Class Adviser<?= $period ? ' — SY ' . e($period['school_year']) : '' ?></span>
      <span class="brand-subtitle">Muntinlupa National High School</span>
    </div>
  </div>
  <div class="top-right">
    <span><?= e($_SESSION['user']['name']) ?> · <a href="logout.php">Log out</a></span>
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
  <?php if ($msg): ?><div class="alert ok"><?= e($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert"><?= e($err) ?></div><?php endif; ?>
  <?php if (!$period): ?><div class="alert">No active clearance period. Ask the administrator to open one.</div><?php endif; ?>

  <section class="card">
    <h2>My Advisees</h2>
    <?php if (!$students): ?><p class="muted">No advisees assigned to you yet.</p><?php else: ?>
    <table>
      <tr><th>Name</th><th>Grade/Section</th><th>Progress</th><th>Status</th><th>Action</th></tr>
      <?php foreach ($students as $s):
        $pct = $total ? round(($s['cleared'] / $total) * 100) : 0;
        $ready = $total > 0 && (int)$s['cleared'] === $total;
      ?>
        <tr>
          <td><?= e($s['full_name']) ?></td>
          <td><?= e('Grade ' . $s['grade_level'] . ' - ' . $s['section']) ?></td>
          <td>
            <div class="bar small"><div class="fill" style="width: <?= $pct ?>%"></div></div>
            <?= (int)$s['cleared'] ?>/<?= $total ?> offices
            <?php if ($s['deficient'] > 0): ?><span class="badge deficient"><?= (int)$s['deficient'] ?> deficient</span><?php endif; ?>
          </td>
          <td>
            <?php if ($s['approved']): ?><span class="badge cleared">Approved</span>
            <?php elseif ($ready): ?><span class="badge">Ready for approval</span>
            <?php else: ?><span class="badge">In progress</span><?php endif; ?>
          </td>
          <td>
            <?php if ($s['approved']): ?>
              <form method="post" class="inline" data-once>
                <input type="hidden" name="student_id" value="<?= (int)$s['id'] ?>">
                <button type="submit" name="action" value="remove" class="remove-btn">Remove</button>
              </form>
            <?php elseif ($ready): ?>
              <form method="post" class="inline" data-once>
                <input type="hidden" name="student_id" value="<?= (int)$s['id'] ?>">
                <button type="submit" name="action" value="approve" class="primary">Give final approval</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
    <?php endif; ?>
  </section>
</main>
<script src="assets/app.js"></script>
</body>
</html>