<?php
require '../includes/bootstrap.php';
$u = auth();
$method = $_SERVER['REQUEST_METHOD'];

// GET: list milestones for a project
if ($method === 'GET') {
    $pid = (int)($_GET['project_id'] ?? 0);
    if ($pid <= 0) out(['ok' => false, 'message' => 'project_id required.'], 400);
    $s = $pdo->prepare('SELECT client_id, freelancer_id, budget, contract_amount FROM projects WHERE id=?');
    $s->execute([$pid]);
    $p = $s->fetch();
    if (!$p || ((int)$p['client_id'] !== (int)$u['id'] && (int)$p['freelancer_id'] !== (int)$u['id'])) {
        out(['ok' => false, 'message' => 'You are not a participant in this project.'], 403);
    }
    $s = $pdo->prepare('SELECT * FROM milestones WHERE project_id=? ORDER BY id ASC');
    $s->execute([$pid]);
    out(['ok' => true, 'milestones' => $s->fetchAll()]);
}

$d = body();

// POST: client creates a milestone
if ($method === 'POST') {
    $pid = (int)($d['project_id'] ?? 0);
    $s = $pdo->prepare('SELECT client_id, freelancer_id, budget, contract_amount FROM projects WHERE id=?');
    $s->execute([$pid]);
    $p = $s->fetch();
    if (!$p || (int)$p['client_id'] !== (int)$u['id']) out(['ok' => false, 'message' => 'Only client can create milestones.'], 403);
    if (!$p['freelancer_id']) out(['ok' => false, 'message' => 'Hire a freelancer first.'], 400);

    $title = trim($d['title'] ?? '');
    $amount = (float)($d['amount'] ?? 0);
    if ($title === '' || $amount <= 0) out(['ok' => false, 'message' => 'Milestone title and a positive amount are required.'], 422);
    $s = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM milestones WHERE project_id=?');
    $s->execute([$pid]);
    $contractAmount = $p['contract_amount'] !== null ? (float)$p['contract_amount'] : (float)$p['budget'];
    if ((float)$s->fetchColumn() + $amount > $contractAmount) {
        out(['ok' => false, 'message' => 'Milestones cannot exceed the project budget.'], 422);
    }
    $pdo->prepare('INSERT INTO milestones(project_id, title, amount, due_date) VALUES(?,?,?,?)')
        ->execute([$pid, $title, $amount, $d['due_date'] ?? null]);
    out(['ok' => true, 'message' => 'Milestone created.', 'milestone_id' => $pdo->lastInsertId()]);
}

// PATCH: freelancer submits completed work for a milestone
if ($method === 'PATCH') {
    $mid = (int)($d['milestone_id'] ?? 0);
    $s = $pdo->prepare('SELECT m.*, p.freelancer_id, p.client_id FROM milestones m JOIN projects p ON p.id=m.project_id WHERE m.id=?');
    $s->execute([$mid]);
    $m = $s->fetch();
    if (!$m) out(['ok' => false, 'message' => 'Milestone not found.'], 404);
    if ((int)$m['freelancer_id'] !== (int)$u['id']) out(['ok' => false, 'message' => 'Only hired freelancer can submit.'], 403);
    if ($m['status'] !== 'funded') out(['ok' => false, 'message' => 'Milestone not funded by client yet.'], 400);

    $pdo->prepare('UPDATE milestones SET status="submitted" WHERE id=?')->execute([$mid]);
    $pdo->prepare('UPDATE projects SET status="Submitted" WHERE id=?')->execute([$m['project_id']]);

    // Notify client that work was submitted
    notify((int)$m['client_id'], 'work_submitted', 'Freelancer submitted work for milestone #' . $mid . '. Review and approve.');

    out(['ok' => true, 'message' => 'Work submitted. Waiting for client approval.']);
}

out(['ok' => false, 'message' => 'Method not allowed.'], 405);