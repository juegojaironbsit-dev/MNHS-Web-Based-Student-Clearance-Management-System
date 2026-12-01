<?php
require 'config.php';
require 'support_helper.php';
require_role('admin');

$uid = (int)($_SESSION['user']['id'] ?? 0);
$period = active_period($pdo);
$totalSignatories = (int)$pdo->query('SELECT COUNT(*) FROM signatories')->fetchColumn();
$msg = '';
$err = '';

function period_label(?array $period): string {
    if (!$period) {
        return '';
    }
    return (string)($period['quarter'] ?? $period['period_name'] ?? $period['name'] ?? $period['term'] ?? 'Active Period');
}

function generate_unique_username(PDO $pdo, string $baseName): string {
    $clean = strtolower((string)preg_replace('/[^a-zA-Z0-9]+/', '.', $baseName));
    $clean = trim($clean, '.');
    if ($clean === '') {
        $clean = 'staff';
    }
    $candidate = $clean;
    $suffix = 1;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
    while (true) {
        $stmt->execute([$candidate]);
        if ((int)$stmt->fetchColumn() === 0) {
            return $candidate;
        }
        $candidate = $clean . $suffix;
        $suffix++;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'create_user') {
            $fullName = trim((string)($_POST['full_name'] ?? ''));
            $password = (string)($_POST['password'] ?? '');
            $role = trim((string)($_POST['role'] ?? 'student'));
            $lrn = preg_replace('/\D/', '', (string)($_POST['lrn'] ?? ''));
            $courseSection = trim((string)($_POST['course_section'] ?? ''));
            $profId = (int)($_POST['prof_id'] ?? 0);

            $allowedRoles = ['student', 'adviser', 'librarian', 'registrar', 'admin'];

            if ($fullName === '' || $password === '' || !in_array($role, $allowedRoles, true)) {
                throw new RuntimeException('Please enter Name, Password, and a valid Role.');
            }

            if ($role === 'student') {
                if (strlen($lrn) !== 12) {
                    throw new RuntimeException('Student LRN must be exactly 12 digits.');
                }
                if ($courseSection === '') {
                    throw new RuntimeException('Please enter Course / Section for the student.');
                }
            }

            $pdo->beginTransaction();

            $username = ($role === 'student')
                ? $lrn
                : generate_unique_username($pdo, $fullName);

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $insUser = $pdo->prepare(
                'INSERT INTO users (full_name, username, password_hash, role) VALUES (?, ?, ?, ?)'
            );
            $insUser->execute([$fullName, $username, $hash, $role]);
            $newUserId = (int)$pdo->lastInsertId();

            if ($role === 'student') {
                $gradeLevel = '';
                $section = $courseSection;
                if (preg_match('/^(?:Grade\s*)?([0-9]{1,2})\s*[-–—:]\s*(.+)$/i', $courseSection, $m)) {
                    $gradeLevel = trim($m[1]);
                    $section = trim($m[2]);
                }

                $insStudent = $pdo->prepare(
                    'INSERT INTO students (user_id, lrn, grade_level, section, adviser_id) VALUES (?, ?, ?, ?, ?)'
                );
                $insStudent->execute([
                    $newUserId,
                    $lrn,
                    $gradeLevel,
                    $section,
                    $profId > 0 ? $profId : null
                ]);

                $newStudentId = (int)$pdo->lastInsertId();
                if ($period) {
                    $sigs = $pdo->query('SELECT id FROM signatories')->fetchAll(PDO::FETCH_COLUMN);
                    $insClearance = $pdo->prepare(
                        "INSERT IGNORE INTO clearance_records (student_id, signatory_id, period_id, status)
                         VALUES (?, ?, ?, 'pending')"
                    );
                    foreach ($sigs as $sigId) {
                        $insClearance->execute([$newStudentId, (int)$sigId, (int)$period['id']]);
                    }
                }
            } elseif (in_array($role, ['registrar', 'librarian'], true)) {
                $officeTitle = ucfirst($role);
                $chkSig = $pdo->prepare('SELECT id FROM signatories WHERE LOWER(office_name) = LOWER(?) LIMIT 1');
                $chkSig->execute([$role]);
                $existingSigId = $chkSig->fetchColumn();

                if ($existingSigId) {
                    $updSig = $pdo->prepare('UPDATE signatories SET user_id = ? WHERE id = ?');
                    $updSig->execute([$newUserId, (int)$existingSigId]);
                } else {
                    $insSig = $pdo->prepare('INSERT INTO signatories (user_id, office_name) VALUES (?, ?)');
                    $insSig->execute([$newUserId, $officeTitle]);
                }
            }

            log_support_activity(
                $pdo,
                'CREATE_USER',
                "Created {$role} account for {$fullName} (login: {$username})."
            );

            $pdo->commit();
            $msg = "Created {$role} account for {$fullName} (username: {$username}).";
        } elseif ($action === 'open_period') {
            $schoolYear = trim((string)($_POST['school_year'] ?? ''));
            $quarter = trim((string)($_POST['quarter'] ?? ''));

            if ($schoolYear === '') {
                throw new RuntimeException('Enter the School Year.');
            }

            $pdo->beginTransaction();
            $pdo->exec('UPDATE clearance_periods SET is_active = 0');
            $insPeriod = $pdo->prepare('INSERT INTO clearance_periods (school_year, is_active) VALUES (?, 1)');
            $insPeriod->execute([$schoolYear]);
            $newPeriodId = (int)$pdo->lastInsertId();

            $studentsList = $pdo->query('SELECT id FROM students')->fetchAll(PDO::FETCH_COLUMN);
            $sigsList = $pdo->query('SELECT id FROM signatories')->fetchAll(PDO::FETCH_COLUMN);
            $insRec = $pdo->prepare(
                "INSERT IGNORE INTO clearance_records (student_id, signatory_id, period_id, status)
                 VALUES (?, ?, ?, 'pending')"
            );
            foreach ($studentsList as $stId) {
                foreach ($sigsList as $sigId) {
                    $insRec->execute([(int)$stId, (int)$sigId, $newPeriodId]);
                }
            }

            $labelText = $quarter !== '' ? "{$quarter} (SY {$schoolYear})" : "SY {$schoolYear}";
            log_support_activity(
                $pdo,
                'OPEN_PERIOD',
                "Opened clearance period {$labelText}."
            );
            $pdo->commit();

            $period = active_period($pdo);
            $msg = "Opened clearance period {$labelText}.";
        } elseif ($action === 'close_period' && $period) {
            $pLabel = period_label($period);
            $pdo->beginTransaction();
            $stmtClose = $pdo->prepare('UPDATE clearance_periods SET is_active = 0 WHERE id = ?');
            $stmtClose->execute([(int)$period['id']]);
            log_support_activity(
                $pdo,
                'CLOSE_PERIOD',
                "Closed clearance period {$pLabel} (SY {$period['school_year']})."
            );
            $pdo->commit();

            $period = active_period($pdo);
            $msg = 'Active clearance period closed.';
        }
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $err = $ex->getMessage();
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $err = 'Database error while processing request.';
    }
}

$profs = [];
try {
    $profs = $pdo->query("SELECT id, full_name FROM users WHERE role IN ('adviser', 'registrar', 'librarian', 'admin') ORDER BY full_name")->fetchAll();
} catch (PDOException $ex) {
    $profs = [];
}

$pendingCount = 0;
try {
    $pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM registration_requests WHERE status = 'pending'")->fetchColumn();
} catch (PDOException $ex) {
    $pendingCount = 0;
}

$studentProgress = [];
if ($period) {
    try {
        $q = $pdo->prepare(
            "SELECT st.id, st.lrn, u.full_name, st.grade_level, st.section,
                (SELECT COUNT(*) FROM clearance_records r WHERE r.student_id = st.id AND r.period_id = ? AND r.status = 'cleared') AS cleared,
                (SELECT COUNT(*) FROM clearance_records r WHERE r.student_id = st.id AND r.period_id = ? AND r.status = 'deficient') AS deficient,
                (SELECT COUNT(*) FROM adviser_approvals a WHERE a.student_id = st.id AND a.period_id = ?) AS approved
             FROM students st
             JOIN users u ON u.id = st.user_id
             ORDER BY st.grade_level, st.section, u.full_name
             LIMIT 30"
        );
        $q->execute([(int)$period['id'], (int)$period['id'], (int)$period['id']]);
        $studentProgress = $q->fetchAll();
    } catch (PDOException $ex) {
        $studentProgress = [];
    }
}

$activeLabel = period_label($period);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin Dashboard — MNHS Clearance</title>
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
  header.top a { color: #60a5fa; text-decoration: none; }
  main { max-width: 1100px; margin: 2rem auto; padding: 0 1rem; }
  .card {
    background: rgba(30, 41, 59, 0.85); backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 12px; padding: 1.5rem; margin-bottom: 1.5rem;
  }
  .card h2 {
    margin-top: 0; color: #f8fafc; font-size: 1.25rem;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1); padding-bottom: 0.75rem;
  }
  .alert.ok { background: rgba(22, 101, 52, 0.8); border: 1px solid #4ade80; color: #bbf7d0; padding: 0.75rem; border-radius: 8px; margin-bottom: 1.5rem; }
  .alert { background: rgba(239, 68, 68, 0.2); border: 1px solid #ef4444; color: #fca5a5; padding: 0.75rem; border-radius: 8px; margin-bottom: 1.5rem; }
  .form-grid {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    gap: 0.85rem; margin-top: 0.75rem; align-items: end;
  }
  .field { display: flex; flex-direction: column; gap: 0.35rem; }
  .field label { font-size: 0.85rem; color: #cbd5e1; font-weight: bold; }
  .field input, .field select {
    background: rgba(15, 23, 42, 0.8); color: #ffffff;
    border: 1px solid rgba(255, 255, 255, 0.2); border-radius: 6px; padding: 0.55rem 0.7rem;
  }
  .field select option { background: #0f172a; color: #ffffff; }
  .student-only { display: none; }
  .student-only.active { display: flex; }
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
  form.inline { display: inline-flex; flex-wrap: wrap; gap: 0.5rem; align-items: center; }
  button.primary { background: #16a34a; color: white; border: none; padding: 0.55rem 1rem; border-radius: 6px; font-weight: bold; cursor: pointer; }
  button.primary:hover { background: #15803d; }
  button.remove-btn { background: #475569; color: #f8fafc; border: 1px solid rgba(255, 255, 255, 0.2); padding: 0.55rem 0.85rem; border-radius: 6px; font-weight: bold; cursor: pointer; }
  button.remove-btn:hover { background: #334155; }
  .muted { color: #94a3b8; }
</style>
</head>
<body>

<header class="top">
  <div class="brand">
    <img src="assets/mnhs_logo.jpg" alt="MNHS Logo">
    <div class="brand-text">
      <span class="brand-title">Administrator<?= $period ? ' — ' . e($activeLabel) . (isset($period['school_year']) ? ' (SY ' . e((string)$period['school_year']) . ')' : '') : '' ?></span>
      <span class="brand-subtitle">Muntinlupa National High School</span>
    </div>
  </div>

  <nav class="admin-nav" aria-label="Administrator navigation">
    <a href="admin.php" class="nav-btn primary-nav">Dashboard</a>
    <a href="requests.php" class="nav-btn">
      <span>Registrations</span>
      <?php if ($pendingCount > 0): ?><span class="pending-badge"><?= $pendingCount ?></span><?php endif; ?>
    </a>
    <a href="report.php" class="nav-btn">Reports</a>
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
  <?php if ($msg): ?><div class="alert ok"><?= e($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert"><?= e($err) ?></div><?php endif; ?>

  <section class="card">
    <h2>Clearance Period</h2>
    <?php if ($period): ?>
      <p>
        Active Period: <strong><?= e($activeLabel) ?></strong>
        <?php if (!empty($period['school_year'])): ?>— SY <strong><?= e((string)$period['school_year']) ?></strong><?php endif; ?>
      </p>
      <form method="post" class="inline" data-once>
        <input type="hidden" name="action" value="close_period">
        <button type="submit" class="remove-btn">Close Active Period</button>
      </form>
    <?php else: ?>
      <p class="muted">No active clearance period right now. Open one below so students and signatories can process clearances.</p>
      <form method="post" class="inline" data-once>
        <input type="hidden" name="action" value="open_period">
        <input type="text" name="school_year" placeholder="e.g. 2026-2027" required>
        <input type="text" name="quarter" placeholder="e.g. 1st Quarter / Final (optional)">
        <button type="submit" class="primary">Open Period</button>
      </form>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Add User Account</h2>
    <form method="post" data-once>
      <input type="hidden" name="action" value="create_user">
      <div class="form-grid">
        <div class="field">
          <label for="role">Role</label>
          <select id="role" name="role" required>
            <option value="student">Student</option>
            <option value="adviser">Adviser</option>
            <option value="librarian">Librarian</option>
            <option value="registrar">Registrar</option>
            <option value="admin">Admin</option>
          </select>
        </div>

        <div class="field">
          <label for="full_name">Name</label>
          <input type="text" id="full_name" name="full_name" placeholder="Full name" required>
        </div>

        <div class="field student-only" id="field_lrn">
          <label for="lrn">LRN (12 digits)</label>
          <input type="text" id="lrn" name="lrn" maxlength="12" pattern="\d{12}" inputmode="numeric" placeholder="12-digit LRN">
        </div>

        <div class="field student-only" id="field_course_section">
          <label for="course_section">Course / Section</label>
          <input type="text" id="course_section" name="course_section" placeholder="e.g. Grade 12 - GAS or STEM">
        </div>

        <div class="field student-only" id="field_prof">
          <label for="prof_id">Prof</label>
          <select id="prof_id" name="prof_id">
            <option value="0">Select Prof</option>
            <?php foreach ($profs as $p): ?>
              <option value="<?= (int)$p['id'] ?>"><?= e($p['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" placeholder="Password" required>
        </div>
      </div>

      <div style="margin-top: 1rem;">
        <button type="submit" class="primary">Add User</button>
      </div>
    </form>
  </section>

  <section class="card">
    <h2>Student Clearance Overview</h2>
    <?php if (!$period): ?>
      <p class="muted">Open an active clearance period to view student clearance progress.</p>
    <?php elseif (!$studentProgress): ?>
      <p class="muted">No student records found yet.</p>
    <?php else: ?>
      <table>
        <tr><th>Student</th><th>Course / Section</th><th>Progress</th><th>Status</th></tr>
        <?php foreach ($studentProgress as $sp):
          $pct = $totalSignatories ? round(((int)$sp['cleared'] / $totalSignatories) * 100) : 0;
          $ready = $totalSignatories > 0 && (int)$sp['cleared'] === $totalSignatories;
          $sectionDisplay = trim(($sp['grade_level'] !== '' ? 'Grade ' . $sp['grade_level'] . ' - ' : '') . $sp['section']);
        ?>
          <tr>
            <td>
              <strong><?= e($sp['full_name']) ?></strong>
              <?php if (!empty($sp['lrn'])): ?><div class="muted"><small>LRN: <?= e($sp['lrn']) ?></small></div><?php endif; ?>
            </td>
            <td><?= e($sectionDisplay) ?></td>
            <td>
              <div class="bar small"><div class="fill" style="width: <?= $pct ?>%"></div></div>
              <?= (int)$sp['cleared'] ?>/<?= $totalSignatories ?> offices
              <?php if ((int)$sp['deficient'] > 0): ?><span class="badge deficient"><?= (int)$sp['deficient'] ?> deficient</span><?php endif; ?>
            </td>
            <td>
              <?php if ((int)$sp['approved'] > 0): ?><span class="badge cleared">Approved</span>
              <?php elseif ($ready): ?><span class="badge">Ready for approval</span>
              <?php else: ?><span class="badge">In progress</span><?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </table>
    <?php endif; ?>
  </section>
</main>

<script>
(function () {
  const roleSelect = document.getElementById('role');
  const studentFields = document.querySelectorAll('.student-only');
  const lrnInput = document.getElementById('lrn');
  const courseInput = document.getElementById('course_section');

  function toggleStudentFields() {
    const isStudent = roleSelect && roleSelect.value === 'student';
    studentFields.forEach((el) => {
      el.classList.toggle('active', isStudent);
    });
    if (lrnInput) {
      lrnInput.required = isStudent;
    }
    if (courseInput) {
      courseInput.required = isStudent;
    }
  }

  if (lrnInput) {
    lrnInput.addEventListener('input', function () {
      this.value = this.value.replace(/\D/g, '').slice(0, 12);
    });
  }

  if (roleSelect) {
    roleSelect.addEventListener('change', toggleStudentFields);
    toggleStudentFields();
  }
})();
</script>
<script src="assets/app.js"></script>
</body>
</html>