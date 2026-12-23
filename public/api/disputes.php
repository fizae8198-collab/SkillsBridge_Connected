<?php
require '../includes/bootstrap.php';
$u = auth();
$method = $_SERVER['REQUEST_METHOD'];

// GET: list disputes for current user
if ($method === 'GET') {
    $s = $pdo->prepare('SELECT d.*, p.title project_title, u.name opener_name
                        FROM disputes d
                        JOIN projects p ON p.id=d.project_id
                        JOIN users u ON u.id=d.opened_by
                        WHERE p.client_id=? OR p.freelancer_id=?
                        ORDER BY d.created_at DESC');
    $s->execute([$u['id'], $u['id']]);
    out(['ok' => true, 'disputes' => $s->fetchAll()]);
}

// POST: open a new dispute
if ($method === 'POST') {
    $d = body();
    $pid = (int)($d['project_id'] ?? 0);
    $mid = (int)($d['milestone_id'] ?? 0) ?: null;
    $reason = trim($d['reason'] ?? '');
    $evidence = trim($d['evidence'] ?? '');
    if (!$pid || !$reason) out(['ok' => false, 'message' => 'project_id and reason required.'], 422);

    $s = $pdo->prepare('SELECT client_id, freelancer_id FROM projects WHERE id=?');
    $s->execute([$pid]);
    $p = $s->fetch();
    if (!$p || ((int)$p['client_id'] !== (int)$u['id'] && (int)$p['freelancer_id'] !== (int)$u['id'])) {
        out(['ok' => false, 'message' => 'You are not a participant in this project.'], 403);
    }

    if ($mid) {
        $s = $pdo->prepare("SELECT status FROM milestones WHERE id=? AND project_id=?");
        $s->execute([$mid, $pid]);
        $milestoneStatus = $s->fetchColumn();
        if (!in_array($milestoneStatus, ['funded','submitted'], true)) {
            out(['ok' => false, 'message' => 'A dispute can only be opened on a funded or submitted milestone.'], 409);
        }
        $s = $pdo->prepare("SELECT COUNT(*) FROM disputes WHERE milestone_id=? AND status='open'");
        $s->execute([$mid]);
        if ((int)$s->fetchColumn() > 0) out(['ok' => false, 'message' => 'This milestone already has an open dispute.'], 409);
    }

    $pdo->beginTransaction();
    try {
        if ($mid) {
            $pdo->prepare('UPDATE milestones SET status="disputed" WHERE id=? AND project_id=?')
                ->execute([$mid, $pid]);
        }
        $pdo->prepare('INSERT INTO disputes(project_id, milestone_id, opened_by, reason, evidence) VALUES(?,?,?,?,?)')
            ->execute([$pid, $mid, $u['id'], $reason, $evidence ?: null]);

        $otherId = ((int)$p['client_id'] === (int)$u['id']) ? (int)$p['freelancer_id'] : (int)$p['client_id'];
        if ($otherId) notify($otherId, 'dispute_opened', 'A dispute was opened on project #' . $pid);
        notify((int)$u['id'], 'dispute_opened', 'Your dispute was submitted for project #' . $pid);
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        out(['ok' => false, 'message' => 'Could not open dispute. Please try again.'], 500);
    }

    out(['ok' => true, 'message' => 'Dispute opened. Admin will review shortly.']);
}

out(['ok' => false, 'message' => 'Method not allowed.'], 405);