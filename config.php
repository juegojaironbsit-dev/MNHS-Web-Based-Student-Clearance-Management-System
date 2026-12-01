<?php

session_start();

$pdo = new PDO(
    'mysql:host=localhost;dbname=mnhs_clearance;charset=utf8mb4',
    'root',
    '',
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);

function require_role(string $role): void {
    if (empty($_SESSION['user']) || $_SESSION['user']['role'] !== $role) {
        header('Location: index.php');
        exit;
    }
}

function e($s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function active_period(PDO $pdo): ?array {
    $row = $pdo->query('SELECT * FROM clearance_periods WHERE is_active = 1 LIMIT 1')->fetch();
    return $row ?: null;
}
