<?php
require 'config.php';
require_role('student');

$stmt = $pdo->prepare(
    'SELECT st.id, st.lrn, st.grade_level, st.section
     FROM students st WHERE st.user_id = ?'
);
$stmt->execute([$_SESSION['user']['id']]);
$student = $stmt->fetch();
$period = active_period($pdo);


$q = $pdo->prepare(
    'SELECT s.office_name, r.status, r.updated_at
     FROM signatories s
     LEFT JOIN clearance_records r
       ON r.signatory_id = s.id AND r.student_id = ? AND r.period_id = ?'
);
$q->execute([$student['id'] ?? 0, $period['id'] ?? 0]);
$rows = $q->fetchAll();
$all = $rows && !array_filter($rows, fn($r) => $r['status'] !== 'cleared');


$ap = $pdo->prepare('SELECT COUNT(*) FROM adviser_approvals WHERE student_id = ? AND period_id = ?');
$ap->execute([$student['id'] ?? 0, $period['id'] ?? 0]);
$approved = (int)$ap->fetchColumn() > 0;

if (!$all || !$approved) { http_response_code(403); exit('Clearance not yet complete.'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Clearance Certificate</title>
<link rel="stylesheet" href="assets/style.css">
<style>
  body.cert-page {
    background: #ffffff !important;
    color: #1c2630 !important;
  }
  .cert-logo {
    width: 80px;
    height: 80px;
    object-fit: contain;
    margin-bottom: 8px;
  }
  .cert th {
    color: #1c2630;
    border-bottom: 2px solid #cbd5e1;
  }
  .cert td {
    color: #1c2630;
    border-bottom: 1px solid #e2e8f0;
  }
</style>
</head>
<body class="cert-page">
  <div class="cert">
    <img src="assets/mnhs_logo.jpg" alt="MNHS Logo" class="cert-logo">
    <h1>Certificate of Clearance</h1>
    <p><strong>Muntinlupa National High School</strong></p>
    <p>This certifies that <strong><?= e($_SESSION['user']['name']) ?></strong>
       (LRN <?= e($student['lrn']) ?>), Grade <?= e($student['grade_level']) ?> – <?= e($student['section']) ?>,
       has been cleared by all offices for SY <?= e($period['school_year']) ?>.</p>
    <table>
      <tr><th>Office</th><th>Cleared on</th></tr>
      <?php foreach ($rows as $r): ?>
        <tr><td><?= e($r['office_name']) ?></td><td><?= e(date('M d, Y', strtotime($r['updated_at']))) ?></td></tr>
      <?php endforeach; ?>
    </table>
    <p class="muted">Issued <?= date('F d, Y') ?></p>
    <button class="primary no-print" onclick="window.print()">Print / Save as PDF</button>
  </div>
</body>
</html>