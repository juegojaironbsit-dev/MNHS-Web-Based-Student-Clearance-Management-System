<?php
require 'config.php';
require_role('admin');

$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'reject') {
            $pdo->prepare("UPDATE registration_requests SET status = 'rejected' WHERE id = ? AND status = 'pending'")
                ->execute([$id]);
            $msg = 'Request rejected.';
        } elseif ($action === 'approve') {
            $pdo->beginTransaction();
            $s = $pdo->prepare("SELECT * FROM registration_requests WHERE id = ? AND status = 'pending' FOR UPDATE");
            $s->execute([$id]);
            $r = $s->fetch();
            if (!$r) {
                throw new RuntimeException('That request was already handled.');
            }
            $adviser = (int)($_POST['adviser_id'] ?? 0) ?: null;

            $pdo->prepare('INSERT INTO users (username, password_hash, full_name, role) VALUES (?, ?, ?, ?)')
                ->execute([$r['username'], $r['password_hash'], $r['full_name'], 'student']);
            $uid = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO students (user_id, lrn, grade_level, section, adviser_id) VALUES (?, ?, ?, ?, ?)')
                ->execute([$uid, $r['lrn'], $r['grade_level'], $r['section'], $adviser]);
            $pdo->prepare("UPDATE registration_requests SET status = 'approved' WHERE id = ?")->execute([$id]);
            $pdo->commit();
            $msg = "Approved. '{$r['username']}' can now log in.";
        }
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $err = $ex->getMessage();
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $err = $ex->getCode() === '23000'
            ? 'Cannot approve: that username or LRN is already used by another account. Reject this request.'
            : 'Database error.';
    }
}

$advisers = $pdo->query("SELECT id, full_name FROM users WHERE role = 'adviser' ORDER BY full_name")->fetchAll();
$pending = $pdo->query("SELECT * FROM registration_requests WHERE status = 'pending' ORDER BY created_at")->fetchAll();
$history = $pdo->query("SELECT full_name, username, status, created_at FROM registration_requests WHERE status <> 'pending' ORDER BY id DESC LIMIT 15")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Registration Requests</title>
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
  .card p,
  .card th,
  .card td {
    color: #f8fafc !important;
  }

  .card input,
  .card select {
    background-color: rgba(15, 23, 42, 0.75) !important;
    border: 1px solid rgba(255, 255, 255, 0.22) !important;
    color: #ffffff !important;
  }

  .card input::placeholder {
    color: #94a3b8 !important;
  }

  .card input:focus,
  .card select:focus {
    outline: none;
    border-color: #4ade80;
    background-color: rgba(15, 23, 42, 0.9) !important;
  }

  .card input:-webkit-autofill,
  .card input:-webkit-autofill:hover,
  .card input:-webkit-autofill:focus,
  .card select:-webkit-autofill {
    -webkit-text-fill-color: #ffffff !important;
    -webkit-box-shadow: 0 0 0 1000px rgba(15, 23, 42, 0.9) inset !important;
    transition: background-color 5000s ease-in-out 0s;
  }

  .card select option {
    background: #0f172a;
    color: #ffffff;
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
</style>
</head>
<body>
<header class="top">
  <strong>Registration requests</strong>
  <span>
    <a href="admin.php">← Back to admin</a> · <a href="logout.php">Log out</a>
    <span class="school-brand" style="margin-left: 10px;">
      <img src="assets/mnhs_logo.jpg" alt="MNHS Logo">
      <span>Muntinlupa National High School</span>
    </span>
  </span>
</header>
<main>
  <?php if ($msg): ?><div class="alert ok"><?= e($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert"><?= e($err) ?></div><?php endif; ?>

  <section class="card">
    <h2>Waiting for approval (<?= count($pending) ?>)</h2>
    <?php if (!$pending): ?><p class="muted">No pending requests.</p><?php else: ?>
    <table>
      <tr><th>Name</th><th>LRN</th><th>Grade/Section</th><th>Username</th><th>Adviser / Action</th></tr>
      <?php foreach ($pending as $r): ?>
        <tr>
          <td><?= e($r['full_name']) ?></td>
          <td><?= e($r['lrn']) ?></td>
          <td><?= e($r['grade_level'] . ' - ' . $r['section']) ?></td>
          <td><?= e($r['username']) ?></td>
          <td>
            <form method="post" class="inline">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <select name="adviser_id">
                <option value="">— no adviser —</option>
                <?php foreach ($advisers as $a): ?>
                  <option value="<?= (int)$a['id'] ?>" <?= (int)$a['id'] === (int)$r['adviser_id'] ? 'selected' : '' ?>><?= e($a['full_name']) ?></option>
                <?php endforeach; ?>
              </select>
              <button name="action" value="approve" class="primary">Approve</button>
              <button name="action" value="reject" class="warn">Reject</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Recent decisions</h2>
    <table>
      <tr><th>Name</th><th>Username</th><th>Result</th></tr>
      <?php foreach ($history as $r): ?>
        <tr>
          <td><?= e($r['full_name']) ?></td>
          <td><?= e($r['username']) ?></td>
          <td><span class="badge <?= $r['status'] === 'approved' ? 'cleared' : 'deficient' ?>"><?= e(ucfirst($r['status'])) ?></span></td>
        </tr>
      <?php endforeach; ?>
    </table>
  </section>
</main>
</body>
</html>