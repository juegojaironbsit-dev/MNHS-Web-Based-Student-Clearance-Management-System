<?php
// TEMPORARY diagnostic page. Delete this file when you're done testing.
require 'config.php';

$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = trim($_POST['username'] ?? '');
    $p = $_POST['password'] ?? '';
    $stmt = $pdo->prepare('SELECT username, role, password_hash FROM users WHERE username = ?');
    $stmt->execute([$u]);
    $row = $stmt->fetch();
    if (!$row) {
        $result = "No user named '$u' exists in the users table.";
    } elseif (strlen($row['password_hash']) !== 60 || substr($row['password_hash'], 0, 7) !== '$2y$10$') {
        $result = "User found, but the stored password is not a valid hash (length "
            . strlen($row['password_hash']) . ").";
    } elseif (password_verify($p, $row['password_hash'])) {
        $result = "Password is CORRECT for '{$row['username']}' (role: {$row['role']}). "
            . "The database is fine; the problem is in index.php.";
    } else {
        $result = "User found and hash is valid, but this password does NOT match.";
    }
}
?>
<!DOCTYPE html>
<html><body style="font-family:sans-serif;max-width:420px;margin:60px auto">
  <h2>Login check</h2>
  <?php if ($result): ?><p style="padding:10px;background:#eee"><?= htmlspecialchars($result) ?></p><?php endif; ?>
  <form method="post">
    Username<br><input name="username" required><br><br>
    Password<br><input type="text" name="password" required><br><br>
    <button>Check</button>
  </form>
  <p><a href="register.php">Register as a student</a></p>
</body></html>