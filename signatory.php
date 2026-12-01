<?php
require 'config.php';
require_role('signatory');

$uid = (int)$_SESSION['user']['id'];
$period = active_period($pdo);
$msg = '';
$err = '';

$signatory = null;
try {
    $sStmt = $pdo->prepare(
        'SELECT s.id, s.user_id, s.office_name, u.full_name, u.username
         FROM signatories s
         JOIN users u ON u.id = s.user_id
         WHERE s.user_id = ?
         LIMIT 1'
    );
    $sStmt->execute([$uid]);
    $signatory = $sStmt->fetch();
} catch (PDOException $ex) {
    $signatory = null;
}

$officeName = trim((string)($signatory['office_name'] ?? ''));
if ($officeName === '') {
    $officeName = ucfirst((string)($_SESSION['user']['username'] ?? 'Signatory'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $period) {
    $sid = (int)($_POST['student_id'] ?? 0);
    $action = $_POST['action'] ?? 'approve';

    if (!$signatory) {
        $err = 'No signatory office profile is linked to this account.';
    } elseif ($action === 'reply_support') {
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        $ticketStatus = trim($_POST['ticket_status'] ?? 'In Review');
        $replyText = trim($_POST['reply'] ?? '');
        $allowedTicketStatuses = ['Open', 'In Review', 'Resolved'];

        if ($ticketId <= 0 || !in_array($ticketStatus, $allowedTicketStatuses, true)) {
            $err = 'Select a valid support ticket and status.';
        } else {
            try {
                $updTk = $pdo->prepare(
                    'UPDATE support_tickets
                     SET status = ?, admin_reply = ?
                     WHERE id = ?'
                );
                $updTk->execute([$ticketStatus, $replyText !== '' ? $replyText : null, $ticketId]);
                $msg = "Support ticket #{$ticketId} updated to {$ticketStatus}.";
            } catch (PDOException $ex) {
                $err = 'Could not update support ticket.';
            }
        }
    } else {
        $chkStudent = $pdo->prepare('SELECT COUNT(*) FROM students WHERE id = ?');
        $chkStudent->execute([$sid]);
        $isValidStudent = (int)$chkStudent->fetchColumn() === 1;

        if (!$isValidStudent) {
            $err = 'Student not found.';
        } elseif ($action === 'remove') {
            $del = $pdo->prepare('DELETE FROM clearance_records WHERE student_id = ? AND signatory_id = ? AND period_id = ?');
            $del->execute([$sid, (int)$signatory['id'], (int)$period['id']]);
            $msg = 'Clearance record removed.';
        } else {
            $status = strtolower(trim($_POST['status'] ?? 'cleared'));
            $remarks = trim($_POST['remarks'] ?? '');
            $allowed = ['pending', 'cleared', 'deficient'];

            if (!in_array($status, $allowed, true)) {
                $status = 'cleared';
            }

            $chk = $pdo->prepare('SELECT id FROM clearance_records WHERE student_id = ? AND signatory_id = ? AND period_id = ? LIMIT 1');
            $chk->execute([$sid, (int)$signatory['id'], (int)$period['id']]);
            $existingId = $chk->fetchColumn();

            if ($existingId) {
                $upd = $pdo->prepare('UPDATE clearance_records SET status = ?, remarks = ?, updated_at = NOW() WHERE id = ?');
                $upd->execute([$status, $remarks !== '' ? $remarks : null, (int)$existingId]);
            } else {
                $ins = $pdo->prepare('INSERT INTO clearance_records (student_id, signatory_id, period_id, status, remarks, updated_at) VALUES (?, ?, ?, ?, ?, NOW())');
                $ins->execute([$sid, (int)$signatory['id'], (int)$period['id'], $status, $remarks !== '' ? $remarks : null]);
            }
            $msg = "Clearance updated ({$status}).";
        }
    }
}

$students = [];
$clearedCount = 0;
if ($signatory && $period) {
    $q = $pdo->prepare(
        "SELECT st.id, u.full_name, st.grade_level, st.section,
            r.id AS record_id,
            COALESCE(r.status, 'pending') AS status,
            r.remarks
         FROM students st
         JOIN users u ON u.id = st.user_id
         LEFT JOIN clearance_records r
           ON r.student_id = st.id
          AND r.signatory_id = ?
          AND r.period_id = ?
         ORDER BY st.grade_level, st.section, u.full_name"
    );
    $q->execute([(int)$signatory['id'], (int)$period['id']]);
    $students = $q->fetchAll();

    foreach ($students as $row) {
        if (strtolower((string)$row['status']) === 'cleared') {
            $clearedCount++;
        }
    }
}
$totalStudents = count($students);

$officeTickets = [];
try {
    $tkStmt = $pdo->prepare(
        'SELECT t.id, t.lrn, t.category, t.office_name, t.subject, t.message,
                t.status, t.admin_reply, t.created_at,
                u.full_name AS student_name, st.grade_level, st.section
         FROM support_tickets t
         LEFT JOIN users u ON u.id = t.student_user_id
         LEFT JOIN students st ON st.user_id = t.student_user_id
         WHERE t.office_name IS NULL
            OR t.office_name = \'\'
            OR LOWER(t.office_name) = LOWER(?)
            OR LOWER(t.office_name) LIKE LOWER(?)
         ORDER BY t.id DESC
         LIMIT 25'
    );
    $tkStmt->execute([$officeName, '%' . $officeName . '%']);
    $officeTickets = $tkStmt->fetchAll();
} catch (PDOException $ex) {
    $officeTickets = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($officeName) ?> Portal</title>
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
  select.row-sel, input.row-rem {
    background: rgba(15, 23, 42, 0.85); color: #ffffff;
    border: 1px solid rgba(255, 255, 255, 0.2); border-radius: 6px; padding: 0.42rem 0.6rem;
  }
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
      <span class="brand-title"><?= e($officeName) ?><?= $period ? ' — SY ' . e($period['school_year']) : '' ?></span>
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
  <?php if (!$signatory): ?><div class="alert">No signatory office is linked to this account.</div><?php endif; ?>
  <?php if (!$period): ?><div class="alert">No active clearance period. Ask the administrator to open one.</div><?php endif; ?>

  <section class="card">
    <h2><?= e($officeName) ?> — Students (<?= $clearedCount ?>/<?= $totalStudents ?> cleared)</h2>
    <?php if (!$students): ?><p class="muted">No students found for this clearance period.</p><?php else: ?>
    <table>
      <tr><th>Name</th><th>Grade/Section</th><th>Progress</th><th>Status</th><th>Action</th></tr>
      <?php foreach ($students as $s):
        $cur = strtolower((string)$s['status']);
        $isCleared = $cur === 'cleared';
        $isDeficient = $cur === 'deficient';
        $pct = $isCleared ? 100 : ($isDeficient ? 50 : 0);
      ?>
        <tr>
          <td><?= e($s['full_name']) ?></td>
          <td><?= e('Grade ' . $s['grade_level'] . ' - ' . $s['section']) ?></td>
          <td>
            <div class="bar small"><div class="fill" style="width: <?= $pct ?>%"></div></div>
            <?= $isCleared ? '1/1' : '0/1' ?> cleared
          </td>
          <td>
            <span class="badge <?= $isCleared ? 'cleared' : ($isDeficient ? 'deficient' : '') ?>">
              <?= e(ucfirst($cur)) ?>
            </span>
            <?php if (!empty($s['remarks'])): ?>
              <div class="muted"><small><?= e($s['remarks']) ?></small></div>
            <?php endif; ?>
          </td>
          <td>
            <form method="post" class="inline" data-once>
              <input type="hidden" name="student_id" value="<?= (int)$s['id'] ?>">
              <select name="status" class="row-sel">
                <option value="pending" <?= $cur === 'pending' ? 'selected' : '' ?>>Pending</option>
                <option value="cleared" <?= $cur === 'cleared' ? 'selected' : '' ?>>Cleared</option>
                <option value="deficient" <?= $cur === 'deficient' ? 'selected' : '' ?>>Deficient</option>
              </select>
              <input type="text" name="remarks" value="<?= e($s['remarks'] ?? '') ?>" placeholder="Remarks" class="row-rem">
              <button type="submit" name="action" value="approve" class="primary">Save</button>
              <?php if (!empty($s['record_id'])): ?>
                <button type="submit" name="action" value="remove" class="remove-btn">Remove</button>
              <?php endif; ?>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
    <?php endif; ?>
  </section>

  <section class="card" id="support-problems">
    <h2>Student Problems &amp; Support</h2>
    <?php if (!$officeTickets): ?>
      <p class="muted">No student problem tickets for <?= e($officeName) ?> right now.</p>
    <?php else: ?>
      <table>
        <tr><th>ID &amp; Date</th><th>Student</th><th>Problem</th><th>Update / Reply</th></tr>
        <?php foreach ($officeTickets as $tk):
          $tkSt = (string)($tk['status'] ?? 'Open');
          $tkBadge = strtolower($tkSt) === 'resolved' ? 'cleared' : (strtolower($tkSt) === 'in review' ? '' : 'deficient');
        ?>
          <tr>
            <td>
              <strong>#<?= (int)$tk['id'] ?></strong>
              <div class="muted"><small><?= e($tk['created_at'] ?? '') ?></small></div>
            </td>
            <td>
              <strong><?= e($tk['student_name'] ?? 'Student') ?></strong>
              <?php if (!empty($tk['lrn'])): ?><div class="muted"><small>LRN: <?= e($tk['lrn']) ?></small></div><?php endif; ?>
              <?php if (!empty($tk['grade_level']) || !empty($tk['section'])): ?>
                <div class="muted"><small>Grade <?= e((string)$tk['grade_level']) ?> - <?= e((string)$tk['section']) ?></small></div>
              <?php endif; ?>
            </td>
            <td>
              <span class="badge <?= e($tkBadge) ?>"><?= e($tkSt) ?></span>
              <div style="margin-top:4px;"><strong><?= e($tk['subject'] ?? '') ?></strong></div>
              <div class="muted"><small><?= e($tk['category'] ?? '') ?><?= !empty($tk['office_name']) ? ' · ' . e($tk['office_name']) : '' ?></small></div>
              <div><small><?= e($tk['message'] ?? '') ?></small></div>
            </td>
            <td>
              <form method="post" style="display:grid; gap:6px; min-width:220px;" data-once>
                <input type="hidden" name="action" value="reply_support">
                <input type="hidden" name="ticket_id" value="<?= (int)$tk['id'] ?>">
                <select name="ticket_status" class="row-sel">
                  <option value="Open" <?= $tkSt === 'Open' ? 'selected' : '' ?>>Open</option>
                  <option value="In Review" <?= $tkSt === 'In Review' ? 'selected' : '' ?>>In Review</option>
                  <option value="Resolved" <?= $tkSt === 'Resolved' ? 'selected' : '' ?>>Resolved</option>
                </select>
                <input type="text" name="reply" value="<?= e($tk['admin_reply'] ?? '') ?>" placeholder="Reply to student" class="row-rem" style="width:100%;">
                <button type="submit" class="primary">Save reply</button>
              </form>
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