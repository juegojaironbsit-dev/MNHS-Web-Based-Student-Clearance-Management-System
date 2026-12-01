<?php
require 'config.php';

$advisers = $pdo->query("SELECT id, full_name FROM users WHERE role = 'adviser' ORDER BY full_name")->fetchAll();
$err = '';
$done = false;
$old = [
    'last_name' => '',
    'first_name' => '',
    'middle_name' => '',
    'full_name' => '',
    'username' => '',
    'lrn' => '',
    'grade_level' => '',
    'section' => '',
    'adviser_id' => ''
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($old as $k => $_) {
        $old[$k] = trim($_POST[$k] ?? '');
    }
    $pass = $_POST['password'] ?? '';
    $pass2 = $_POST['password2'] ?? '';
    $grade = (int)$old['grade_level'];
    $adviser = (int)$old['adviser_id'] ?: null;

    // Combine segmented name inputs into "Last, First Middle" format
    if ($old['last_name'] !== '' || $old['first_name'] !== '' || $old['middle_name'] !== '') {
        $old['full_name'] = $old['middle_name'] !== ''
            ? "{$old['last_name']}, {$old['first_name']} {$old['middle_name']}"
            : "{$old['last_name']}, {$old['first_name']}";
    }

    // Honeypot check to block automated spam submissions
    if (!empty($_POST['website'])) {
        $done = true;
    } elseif ($old['last_name'] === '' || $old['first_name'] === '' || $old['section'] === '') {
        $err = 'Please fill in your last name, first name, and section.';
    } elseif (!preg_match('/^[A-Za-z0-9_.-]{3,30}$/', $old['username'])) {
        $err = 'Username must be 3-30 characters: letters, numbers, dot, dash or underscore.';
    } elseif (!preg_match('/^\d{12}$/', $old['lrn'])) {
        $err = 'LRN must be exactly 12 numeric digits.';
    } elseif ($grade < 11 || $grade > 12) {
        $err = 'Registration is only open for Senior High School (Grade 11 and 12).';
    } elseif (strlen($pass) < 6) {
        $err = 'Password must be at least 6 characters.';
    } elseif ($pass !== $pass2) {
        $err = 'The two passwords do not match.';
    } else {
        // Ensure neither username nor 12-digit LRN already exists or is pending approval
        $c = $pdo->prepare(
            "SELECT
               (SELECT COUNT(*) FROM users WHERE username = :u1)
             + (SELECT COUNT(*) FROM registration_requests WHERE username = :u2 AND status = 'pending')
             + (SELECT COUNT(*) FROM students WHERE lrn = :l1)
             + (SELECT COUNT(*) FROM registration_requests WHERE lrn = :l2 AND status = 'pending')"
        );
        $c->execute([
            ':u1' => $old['username'],
            ':u2' => $old['username'],
            ':l1' => $old['lrn'],
            ':l2' => $old['lrn']
        ]);
        if ((int)$c->fetchColumn() > 0) {
            $err = 'That username or LRN is already registered or waiting for approval.';
        } else {
            $pdo->prepare(
                'INSERT INTO registration_requests (full_name, username, password_hash, lrn, grade_level, section, adviser_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $old['full_name'],
                $old['username'],
                password_hash($pass, PASSWORD_DEFAULT),
                $old['lrn'],
                $grade,
                $old['section'],
                $adviser,
            ]);
            $done = true;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>MNHS Clearance — Senior High Register</title>
<link rel="stylesheet" href="assets/style.css">
<style>
  body {
    margin: 0;
    padding: 0;
    min-height: 100vh;
    font-family: Arial, sans-serif;
    background: linear-gradient(rgba(22, 101, 52, 0.75), rgba(22, 101, 52, 0.75)), 
                url('assets/MNHS.webp') no-repeat center center fixed;
    background-size: cover;
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
  }
  .login-header { text-align: center; margin-bottom: 1.5rem; }
  .login-header img {
    height: 70px; width: 70px; object-fit: contain; border-radius: 50%;
    background: #ffffff; padding: 3px; margin-bottom: 0.5rem; box-shadow: 0 4px 10px rgba(0, 0, 0, 0.3);
  }
  .login-header h1 { color: #ffffff; font-size: 1.75rem; margin: 0; font-weight: 700; }
  .login-header p { color: #bbf7d0; font-size: 1rem; margin: 0.25rem 0 0 0; }
  form.card.login, div.card.login {
    background: rgba(15, 23, 42, 0.85);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.15);
    border-radius: 12px;
    padding: 2rem;
    width: 100%;
    max-width: 480px;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.5);
    box-sizing: border-box;
    color: #ffffff;
  }
  form.card.login h1, form.card.login p.muted, div.card.login h1, div.card.login p { display: none; }
  form.card.login label { display: block; margin-bottom: 0.85rem; color: #f8fafc; font-size: 0.9rem; font-weight: 500; }
  form.card.login input, form.card.login select {
    width: 100%; padding: 0.65rem; margin-top: 0.25rem;
    background: rgba(255, 255, 255, 0.1); border: 1px solid rgba(255, 255, 255, 0.2);
    border-radius: 6px; color: #ffffff; box-sizing: border-box;
  }
  form.card.login select option { background: #0f172a; color: #ffffff; }
  .name-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
  }
  @media (max-width: 520px) {
    .name-grid { grid-template-columns: 1fr; }
  }
  button.primary, a.btn.primary {
    display: block; width: 100%; padding: 0.75rem; background: #16a34a; color: white;
    border: none; border-radius: 6px; font-weight: bold; cursor: pointer; text-align: center;
    text-decoration: none; margin-top: 1rem; box-sizing: border-box;
  }
  button.primary:hover, a.btn.primary:hover { background: #15803d; }
  .alert {
    background: rgba(239, 68, 68, 0.2); border: 1px solid #ef4444; color: #fca5a5;
    padding: 0.75rem; border-radius: 6px; margin-bottom: 1rem; font-size: 0.85rem;
  }
  .back-link { text-align: center; margin-top: 1rem; }
  .back-link a { color: #86efac; text-decoration: none; font-size: 0.9rem; }
</style>
</head>
<body>

  <div class="login-header">
    <img src="assets/mnhs_logo.jpg" alt="MNHS Logo">
    <h1>Muntinlupa National High School</h1>
    <p>Senior High School Clearance Portal</p>
  </div>

  <?php if ($done): ?>
    <div class="card login" style="text-align: center;">
      <h1>Request sent</h1>
      <p style="display: block; color: #bbf7d0; margin-bottom: 1.5rem;">Your Senior High School registration is waiting for admin approval.</p>
      <a class="btn primary" href="index.php">Back to login</a>
    </div>
  <?php else: ?>
  <form class="card login" method="post" autocomplete="off">
    <?php if ($err): ?><div class="alert"><?= e($err) ?></div><?php endif; ?>

    <!-- Segmented name fields matching admin account creation -->
    <div class="name-grid">
      <label>Last name <input type="text" name="last_name" required value="<?= e($old['last_name']) ?>"></label>
      <label>First name <input type="text" name="first_name" required value="<?= e($old['first_name']) ?>"></label>
      <label>Middle name <input type="text" name="middle_name" value="<?= e($old['middle_name']) ?>"></label>
    </div>

    <!-- Strictly 12-digit numeric LRN input -->
    <label>LRN (12 digits)
      <input type="text" name="lrn" id="lrn-input" required maxlength="12" minlength="12" pattern="\d{12}" inputmode="numeric" value="<?= e($old['lrn']) ?>">
    </label>

    <label>Grade level
      <select name="grade_level" required>
        <option value="">— Select Grade Level —</option>
        <option value="11" <?= $old['grade_level'] === '11' ? 'selected' : '' ?>>Grade 11</option>
        <option value="12" <?= $old['grade_level'] === '12' ? 'selected' : '' ?>>Grade 12</option>
      </select>
    </label>
    <label>Section <input name="section" required value="<?= e($old['section']) ?>"></label>
    <label>Class adviser
      <select name="adviser_id">
        <option value="">— I don't know yet —</option>
        <?php foreach ($advisers as $a): ?>
          <option value="<?= (int)$a['id'] ?>" <?= (string)$a['id'] === $old['adviser_id'] ? 'selected' : '' ?>><?= e($a['full_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Username <input name="username" required value="<?= e($old['username']) ?>"></label>
    <label>Password (min 6) <input type="password" name="password" required minlength="6"></label>
    <label>Confirm password <input type="password" name="password2" required minlength="6"></label>

    <div style="position:absolute; left:-9999px;" aria-hidden="true">
      <input name="website" tabindex="-1" autocomplete="off">
    </div>

    <button class="primary" type="submit">Send registration</button>
    <div class="back-link">
      <a href="index.php">← Back to login</a>
    </div>
  </form>
  <?php endif; ?>

<script>
  // Restrict LRN input to digits only and cap at 12 characters
  const lrnInput = document.getElementById('lrn-input');
  if (lrnInput) {
    lrnInput.addEventListener('input', function () {
      this.value = this.value.replace(/\D/g, '').slice(0, 12);
    });
  }
</script>
</body>
</html>