<?php
require 'config.php';


$userCount = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($userCount === 0) {
    $pdo->prepare('INSERT INTO users (username, password_hash, full_name, role) VALUES (?, ?, ?, ?)')
        ->execute(['admin', password_hash('admin123', PASSWORD_DEFAULT), 'System Administrator', 'admin']);
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => $user['id'],
            'name' => $user['full_name'],
            'role' => $user['role'],
        ];
        $dest = [
            'student' => 'student.php',
            'signatory' => 'signatory.php',
            'adviser' => 'adviser.php',
            'admin' => 'admin.php',
        ][$user['role']] ?? 'index.php';
        header("Location: $dest");
        exit;
    } else {
       
        $pend = $pdo->prepare("SELECT status FROM registration_requests WHERE username = ? ORDER BY id DESC LIMIT 1");
        $pend->execute([$username]);
        $reqStatus = $pend->fetchColumn();

        if ($reqStatus === 'pending') {
            $error = 'Your registration is still pending administrator approval.';
        } elseif ($reqStatus === 'rejected') {
            $error = 'Your registration request was rejected. Please contact the administrator.';
        } else {
            $error = 'Invalid username or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>MNHS Clearance — Login</title>
<link rel="stylesheet" href="assets/style.css">
<style>
  body {
    margin: 0;
    padding: 0;
    min-height: 100vh;
    font-family: Arial, sans-serif;
  
    background: linear-gradient(rgba(22, 101, 52, 0.75), rgba(22, 101, 52, 0.75)), 
                url('MNHS.webp') no-repeat center center fixed;
    background-size: cover;
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
  }

  
  .login-header {
    text-align: center;
    margin-bottom: 1.5rem;
  }

  .login-header img {
    height: 75px;
    width: 75px;
    object-fit: contain;
    border-radius: 50%;
    background: #ffffff;
    padding: 3px;
    margin-bottom: 0.5rem;
    box-shadow: 0 4px 10px rgba(0, 0, 0, 0.3);
  }

  .login-header h1 {
    color: #ffffff;
    font-size: 1.75rem;
    margin: 0;
    font-weight: 700;
    text-shadow: 0 2px 4px rgba(0, 0, 0, 0.4);
  }

  .login-header p {
    color: #bbf7d0;
    font-size: 1rem;
    margin: 0.25rem 0 0 0;
    font-weight: 500;
  }

  /* Glassmorphism card style for login form */
  form.card.login {
    background: rgba(15, 23, 42, 0.85);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.15);
    border-radius: 12px;
    padding: 2rem;
    width: 100%;
    max-width: 400px;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.5);
    box-sizing: border-box;
  }

  form.card.login h1, 
  form.card.login p.muted {
    display: none;
  }

  form.card.login label {
    display: block;
    margin-bottom: 1rem;
    color: #f8fafc;
    font-size: 0.9rem;
    font-weight: 500;
  }

  form.card.login input {
    width: 100%;
    padding: 0.75rem;
    margin-top: 0.35rem;
    background: rgba(255, 255, 255, 0.1);
    border: 1px solid rgba(255, 255, 255, 0.2);
    border-radius: 6px;
    color: #ffffff;
    box-sizing: border-box;
  }

  form.card.login input:focus {
    outline: none;
    border-color: #4ade80;
    background: rgba(255, 255, 255, 0.15);
  }

  .pw {
    position: relative;
    display: flex;
    align-items: center;
  }

  .pw button {
    position: absolute;
    right: 10px;
    background: none;
    border: none;
    color: #94a3b8;
    cursor: pointer;
  }

  button.primary {
    width: 100%;
    padding: 0.75rem;
    background: #16a34a;
    color: white;
    border: none;
    border-radius: 6px;
    font-weight: bold;
    cursor: pointer;
    margin-top: 0.5rem;
    transition: background 0.2s;
  }

  button.primary:hover {
    background: #15803d;
  }

  .alert {
    background: rgba(239, 68, 68, 0.2);
    border: 1px solid #ef4444;
    color: #fca5a5;
    padding: 0.75rem;
    border-radius: 6px;
    margin-bottom: 1rem;
    font-size: 0.85rem;
  }

 
  .btn-register-modern {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    width: 100%;
    background: #ffffff;
    color: #166534;
    padding: 0.75rem;
    border-radius: 8px;
    text-decoration: none;
    font-weight: bold;
    font-size: 1rem;
    margin-top: 1rem;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    box-sizing: border-box;
    transition: background 0.2s, transform 0.1s;
  }

  .btn-register-modern:hover {
    background: #f0fdf4;
    transform: translateY(-1px);
  }

  .btn-register-modern svg {
    width: 22px;
    height: 22px;
    fill: #166534;
  }
</style>
</head>
<body>

 

  <div class="login-header">
    
    <img src="mnhs_logo.jpg" alt="MNHS Logo">
    <h1>Muntinlupa National High School</h1>
    <p>Senior High School Clearance Portal</p>
  </div>

  <form class="card login" method="post">
    <h1>MNHS Student Clearance</h1>
    <p class="muted">Muntinlupa National High School</p>
    <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
    <label>Username
      <input name="username" required autofocus>
    </label>
    <label>Password
      <div class="pw">
        <input type="password" name="password" id="pw" required>
        <button type="button" id="toggle" aria-label="Show password">👁</button>
      </div>
    </label>
    <button class="primary" type="submit">Log in</button>

    <a href="register.php" class="btn-register-modern">
      <svg viewBox="0 0 24 24"><path d="M15 14c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4zm-9-4V7H4v3H1v2h3v3h2v-3h3v-2H6zm9 2c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4z"/></svg>
      Register Account
    </a>
  </form>
<script src="assets/app.js"></script>
</body>
</html>