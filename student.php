<?php
require 'config.php';
require_role('student');

$userId = (int)($_SESSION['user']['id'] ?? 0);
$period = active_period($pdo);

$student = null;
try {
    $stmt = $pdo->prepare(
        'SELECT st.id, st.user_id, st.lrn, st.grade_level, st.section, st.adviser_id,
                u.full_name, u.username, adv.full_name AS adviser_name
         FROM students st
         JOIN users u ON u.id = st.user_id
         LEFT JOIN users adv ON adv.id = st.adviser_id
         WHERE st.user_id = ?
         LIMIT 1'
    );
    $stmt->execute([$userId]);
    $student = $stmt->fetch();
} catch (PDOException $ex) {
    $student = null;
}

$records = [];
$clearedCount = 0;
$totalOffices = 0;

if ($student && $period) {
    try {
        $q = $pdo->prepare(
            'SELECT s.id AS signatory_id,
                    s.office_name,
                    u.full_name AS signatory_name,
                    COALESCE(r.status, \'pending\') AS status,
                    r.remarks,
                    r.updated_at
             FROM signatories s
             JOIN users u ON u.id = s.user_id
             LEFT JOIN clearance_records r
               ON r.signatory_id = s.id
              AND r.student_id = ?
              AND r.period_id = ?
             ORDER BY s.office_name ASC'
        );
        $q->execute([(int)$student['id'], (int)$period['id']]);
        $records = $q->fetchAll();

        $totalOffices = count($records);
        foreach ($records as $rec) {
            if (strtolower((string)($rec['status'] ?? '')) === 'cleared') {
                $clearedCount++;
            }
        }
    } catch (PDOException $ex) {
        $records = [];
    }
}

$allCleared = ($totalOffices > 0 && $clearedCount === $totalOffices);

/* Adviser-released printable certificate check */
$printableGranted = false;
$printableStatusLabel = 'Waiting for Adviser';

if ($student && $period) {
    $adviserUserId = (int)($student['adviser_id'] ?? 0);

    if ($adviserUserId > 0) {
        $queries = [
            'SELECT r.certificate_released
             FROM clearance_records r
             JOIN signatories s ON s.id = r.signatory_id
             WHERE r.student_id = ?
               AND r.period_id = ?
               AND s.user_id = ?
             LIMIT 1',
            'SELECT is_released
             FROM clearance_releases
             WHERE student_id = ?
               AND period_id = ?
               AND adviser_id = ?
             LIMIT 1',
        ];

        $checkedColumn = false;
        foreach ($queries as $sql) {
            try {
                $cStmt = $pdo->prepare($sql);
                $cStmt->execute([(int)$student['id'], (int)$period['id'], $adviserUserId]);
                $val = $cStmt->fetchColumn();
                if ($val !== false) {
                    $printableGranted = ((int)$val === 1);
                    $printableStatusLabel = $printableGranted ? 'Released by Adviser' : 'Pending Adviser Release';
                    $checkedColumn = true;
                    break;
                }
            } catch (PDOException $ex) {
                // Try next query/fallback
            }
        }

        if (!$checkedColumn) {
            $printableGranted = false;
            $printableStatusLabel = $allCleared ? 'Pending Adviser Release' : 'Waiting for Adviser';
        }
    } else {
        $printableGranted = false;
        $printableStatusLabel = 'No Adviser Assigned';
    }
} else {
    $printableGranted = false;
    $printableStatusLabel = '—';
}

$supportMsg = '';
$supportErr = '';
$myTickets = [];
$signatoryOffices = [];

try {
    $offStmt = $pdo->query('SELECT DISTINCT office_name FROM signatories ORDER BY office_name ASC');
    $signatoryOffices = $offStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
} catch (PDOException $ex) {
    $signatoryOffices = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_support') {
    $category = trim($_POST['category'] ?? 'Clearance Issue');
    $officeName = trim($_POST['office_name'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    try {
        if ($subject === '' || $message === '') {
            throw new RuntimeException('Please fill in both the subject and problem description.');
        }

        $lrnValue = (string)($student['lrn'] ?? ($_SESSION['user']['lrn'] ?? ''));

        $ins = $pdo->prepare(
            'INSERT INTO support_tickets (student_user_id, lrn, category, office_name, subject, message, status)
             VALUES (?, ?, ?, ?, ?, ?, \'Open\')'
        );
        $ins->execute([
            $userId,
            $lrnValue,
            $category !== '' ? $category : 'General',
            $officeName !== '' ? $officeName : null,
            $subject,
            $message,
        ]);
        $supportMsg = 'Your problem/support ticket has been submitted.';
    } catch (RuntimeException $ex) {
        $supportErr = $ex->getMessage();
    } catch (PDOException $ex) {
        $supportErr = 'Could not submit your ticket right now. Please check that the support_tickets table exists.';
    }
}

try {
    $tStmt = $pdo->prepare(
        'SELECT id, category, office_name, subject, message, status, admin_reply, created_at
         FROM support_tickets
         WHERE student_user_id = ?
         ORDER BY id DESC
         LIMIT 15'
    );
    $tStmt->execute([$userId]);
    $myTickets = $tStmt->fetchAll();
} catch (PDOException $ex) {
    $myTickets = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Student Dashboard — MNHS Clearance</title>
<link rel="stylesheet" href="assets/style.css">
<style>
  body {
    margin: 0;
    padding: 0;
    min-height: 100vh;
    font-family: system-ui, -apple-system, Arial, sans-serif;
    color: #ffffff;
    background: linear-gradient(rgba(22, 101, 52, 0.78), rgba(22, 101, 52, 0.78)),
                url('assets/MNHS.webp') no-repeat center center fixed;
    background-size: cover;
  }

  header.top {
    position: relative;
    z-index: 50;
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
  }

  .school-brand {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-weight: 700;
    font-size: 0.92rem;
    color: #ffffff;
  }

  .school-brand img {
    width: 28px;
    height: 28px;
    object-fit: contain;
    border-radius: 50%;
    background: #ffffff;
    padding: 2px;
  }

  .student-nav {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
  }

  .nav-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: rgba(15, 23, 42, 0.8);
    color: #f8fafc !important;
    border: 1px solid rgba(255, 255, 255, 0.22);
    padding: 6px 12px;
    border-radius: 8px;
    text-decoration: none;
    font-size: 0.86rem;
    font-weight: 600;
    transition: background 0.2s, border-color 0.2s;
  }

  .nav-btn:hover {
    background: rgba(30, 41, 59, 0.95);
    border-color: rgba(255, 255, 255, 0.45);
  }

  .nav-btn.primary-nav {
    background: #16a34a;
    border-color: #22c55e;
  }

  .nav-btn.primary-nav:hover {
    background: #15803d;
  }

  .nav-btn.logout-nav {
    background: rgba(153, 27, 27, 0.85);
    border-color: rgba(248, 113, 113, 0.45);
  }

  .nav-btn.logout-nav:hover {
    background: #991b1b;
  }

  .card {
    background: rgba(15, 23, 42, 0.85) !important;
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.15) !important;
    border-radius: 12px;
    padding: 20px;
    color: #ffffff !important;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.45);
  }

  .card h2,
  .card h3,
  .card p,
  .card label,
  .card th,
  .card td {
    color: #f8fafc !important;
  }

  .card input,
  .card select,
  .card textarea {
    background-color: rgba(15, 23, 42, 0.75) !important;
    border: 1px solid rgba(255, 255, 255, 0.22) !important;
    border-radius: 8px;
    color: #ffffff !important;
  }

  .card input::placeholder,
  .card textarea::placeholder {
    color: #94a3b8 !important;
  }

  .card select option {
    background: #0f172a;
    color: #ffffff;
  }

  .info-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 12px;
    margin-top: 12px;
  }

  .info-box {
    background: rgba(30, 41, 59, 0.65);
    border: 1px solid rgba(255, 255, 255, 0.12);
    border-radius: 10px;
    padding: 12px;
  }

  .info-label {
    display: block;
    font-size: 0.78rem;
    color: #94a3b8;
    margin-bottom: 4px;
  }

  .info-value {
    font-size: 0.98rem;
    font-weight: 700;
    color: #ffffff;
  }

  .print-link-btn {
    display: inline-block;
    margin-top: 6px;
    padding: 5px 10px;
    border-radius: 6px;
    background: #16a34a;
    color: #ffffff !important;
    text-decoration: none;
    font-size: 0.82rem;
    font-weight: 600;
  }

  .print-link-btn:hover {
    background: #15803d;
  }
</style>
</head>
<body>

<header class="top">
  <div class="school-brand">
    <img src="assets/mnhs_logo.jpg" alt="MNHS Logo">
    <span>Muntinlupa National High School — Student Portal</span>
  </div>

  <nav class="student-nav" aria-label="Student navigation">
    <a href="student.php" class="nav-btn primary-nav">My Clearance</a>
    <a href="logout.php" class="nav-btn logout-nav">Log out</a>
  </nav>

  <div>
    <span>Signed in as <strong><?= e($_SESSION['user']['name'] ?? 'Student') ?></strong></span>
  </div>
</header>

<main>
  <section class="card">
    <h2>Student Information</h2>
    <p>
      Clearance Period:
      <strong><?= $period ? 'SY ' . e($period['school_year']) : 'No active period open' ?></strong>
    </p>

    <?php if (!$student): ?>
      <div class="alert">No student profile is linked to this account yet. Please contact the administrator.</div>
    <?php else: ?>
      <div class="info-grid">
        <div class="info-box">
          <span class="info-label">Full Name</span>
          <span class="info-value"><?= e($student['full_name']) ?></span>
        </div>
        <div class="info-box">
          <span class="info-label">LRN</span>
          <span class="info-value"><?= e($student['lrn']) ?></span>
        </div>
        <div class="info-box">
          <span class="info-label">Grade &amp; Section</span>
          <span class="info-value">Grade <?= e((string)$student['grade_level']) ?> — <?= e((string)$student['section']) ?></span>
        </div>
        <div class="info-box">
          <span class="info-label">Class Adviser</span>
          <span class="info-value"><?= e($student['adviser_name'] ?? 'Unassigned') ?></span>
        </div>
        <div class="info-box">
          <span class="info-label">Progress</span>
          <span class="info-value"><?= $clearedCount ?> / <?= $totalOffices ?> Cleared</span>
        </div>
        <div class="info-box">
          <span class="info-label">Printable Certificate</span>
          <div class="info-value"><?= e($printableStatusLabel) ?></div>
          <?php if ($printableGranted && $period && file_exists(__DIR__ . '/certificate.php')): ?>
            <a href="certificate.php?period=<?= (int)$period['id'] ?>" class="print-link-btn">Open / Print Certificate</a>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <?php if ($student): ?>
    <section class="card">
      <h2>Signatory &amp; Office Clearance Status</h2>

      <?php if (!$period): ?>
        <p class="muted">There is currently no open clearance period. Check back once an administrator opens a period.</p>
      <?php elseif (!$records): ?>
        <p class="muted">No signatory offices or clearance records found for this period yet.</p>
      <?php else: ?>
        <?php if ($allCleared): ?>
          <div class="alert ok">All signatory offices have cleared your account for SY <?= e($period['school_year']) ?>.</div>
        <?php endif; ?>

        <table>
          <tr>
            <th>Office / Signatory</th>
            <th>Signatory Name</th>
            <th>Status</th>
            <th>Remarks</th>
            <th>Last Updated</th>
          </tr>
          <?php foreach ($records as $rec): ?>
            <?php
              $st = strtolower((string)($rec['status'] ?? 'pending'));
              $badgeClass = $st === 'cleared' ? 'cleared' : ($st === 'deficient' ? 'deficient' : 'pending');
            ?>
            <tr>
              <td><strong><?= e($rec['office_name']) ?></strong></td>
              <td><?= e($rec['signatory_name']) ?></td>
              <td><span class="badge <?= e($badgeClass) ?>"><?= e(ucfirst($st)) ?></span></td>
              <td><?= e($rec['remarks'] ?? '—') ?></td>
              <td><?= e($rec['updated_at'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </table>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <section class="card" id="support-problems">
    <h2>Support &amp; Problems</h2>
    <p class="muted">Report a clearance issue, incorrect remarks, or account problem directly to the administrator.</p>

    <?php if ($supportMsg): ?><div class="alert ok"><?= e($supportMsg) ?></div><?php endif; ?>
    <?php if ($supportErr): ?><div class="alert"><?= e($supportErr) ?></div><?php endif; ?>

    <form method="post" class="grid2" style="margin-bottom: 20px;">
      <input type="hidden" name="action" value="submit_support">

      <label>Category
        <select name="category" required>
          <option value="Clearance Issue">Clearance Issue</option>
          <option value="Deficiency / Remarks">Deficiency / Remarks</option>
          <option value="Account / Profile">Account / Profile</option>
          <option value="Other">Other</option>
        </select>
      </label>

      <label>Related Office (Optional)
        <select name="office_name">
          <option value="">— General / None —</option>
          <?php foreach ($signatoryOffices as $off): ?>
            <option value="<?= e($off) ?>"><?= e($off) ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label style="grid-column: 1 / -1;">Subject
        <input type="text" name="subject" placeholder="e.g. Already returned library book but still marked deficient" required>
      </label>

      <label style="grid-column: 1 / -1;">Problem Details
        <textarea name="message" rows="3" placeholder="Describe your problem clearly..." required style="width: 100%; padding: 10px;"></textarea>
      </label>

      <div>
        <button type="submit" class="primary">Submit Problem</button>
      </div>
    </form>

    <h3>My Submitted Tickets</h3>
    <table>
      <tr>
        <th>ID &amp; Date</th>
        <th>Topic</th>
        <th>Status</th>
        <th>Admin Reply</th>
      </tr>
      <?php if (!$myTickets): ?>
        <tr><td colspan="4" class="muted">No support tickets submitted yet.</td></tr>
      <?php else: ?>
        <?php foreach ($myTickets as $tk): ?>
          <?php
            $tkLower = strtolower((string)($tk['status'] ?? 'open'));
            $tkBadge = $tkLower === 'resolved' ? 'cleared' : ($tkLower === 'in review' ? 'pending' : 'deficient');
          ?>
          <tr>
            <td>
              <strong>#<?= (int)$tk['id'] ?></strong>
              <div class="muted"><?= e($tk['created_at'] ?? '') ?></div>
            </td>
            <td>
              <strong><?= e($tk['subject']) ?></strong>
              <div class="muted"><?= e($tk['category']) ?><?= !empty($tk['office_name']) ? ' · ' . e($tk['office_name']) : '' ?></div>
              <small><?= e($tk['message']) ?></small>
            </td>
            <td><span class="badge <?= e($tkBadge) ?>"><?= e($tk['status']) ?></span></td>
            <td><?= e($tk['admin_reply'] ?? '—') ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </table>
  </section>
</main>

</body>
</html>