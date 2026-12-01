<?php
declare(strict_types=1);

function log_support_activity(PDO $pdo, string $actionType, string $description): void {
    try {
        $actorId = isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;
        $actorUser = (string)($_SESSION['user']['username'] ?? $_SESSION['user']['name'] ?? 'system');
        $actorRole = (string)($_SESSION['user']['role'] ?? 'admin');

        $stmt = $pdo->prepare(
            'INSERT INTO activity_logs (actor_user_id, actor_username, actor_role, action_type, description)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$actorId, $actorUser, $actorRole, $actionType, $description]);
    } catch (PDOException $ex) {
        // Keep actions working even if activity_logs schema differs
    }
}

function handle_support_post(PDO $pdo, array $allowedStatuses = ['Open', 'In Review', 'Resolved']): ?string {
    if (($_POST['action'] ?? '') !== 'resolve_support') {
        return null;
    }

    $ticketId = (int)($_POST['ticket_id'] ?? 0);
    $status = trim($_POST['status'] ?? '');
    $reply = trim($_POST['admin_reply'] ?? '');

    if ($ticketId <= 0 || !in_array($status, $allowedStatuses, true)) {
        throw new RuntimeException('Select a valid support ticket and status.');
    }

    $stmt = $pdo->prepare(
        'UPDATE support_tickets
         SET status = ?, admin_reply = ?
         WHERE id = ?'
    );
    $stmt->execute([
        $status,
        $reply !== '' ? $reply : null,
        $ticketId
    ]);

    if ($stmt->rowCount() === 0) {
        $check = $pdo->prepare('SELECT id FROM support_tickets WHERE id = ?');
        $check->execute([$ticketId]);
        if (!$check->fetchColumn()) {
            throw new RuntimeException('Support ticket not found.');
        }
    }

    log_support_activity(
        $pdo,
        'RESOLVE_SUPPORT',
        "Updated support ticket #{$ticketId} to {$status}" . ($reply !== '' ? " (reply: {$reply})" : '') . '.'
    );

    return "Support ticket #{$ticketId} updated to {$status}.";
}

function fetch_support_tickets(PDO $pdo, string $statusFilter = '', int $limit = 30, string $officeFilter = ''): array {
    $allowed = ['Open', 'In Review', 'Resolved'];
    $sql = 'SELECT st.id, st.student_user_id, st.lrn, st.category, st.office_name,
                   st.subject, st.message, st.status, st.admin_reply, st.created_at,
                   u.full_name AS student_name, s.grade_level, s.section
            FROM support_tickets st
            LEFT JOIN users u ON u.id = st.student_user_id
            LEFT JOIN students s ON s.user_id = st.student_user_id';
    $params = [];
    $where = [];

    if ($statusFilter !== '' && in_array($statusFilter, $allowed, true)) {
        $where[] = 'st.status = ?';
        $params[] = $statusFilter;
    }

    if ($officeFilter !== '') {
        $where[] = '(st.office_name IS NULL OR st.office_name = \'\' OR LOWER(st.office_name) = LOWER(?) OR LOWER(st.office_name) LIKE LOWER(?))';
        $params[] = $officeFilter;
        $params[] = '%' . $officeFilter . '%';
    }

    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= ' ORDER BY FIELD(st.status, "Open", "In Review", "Resolved"), st.id DESC LIMIT ' . max(1, (int)$limit);

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}