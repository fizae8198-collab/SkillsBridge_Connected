<?php
require '../includes/bootstrap.php';
$u = auth();
$method = $_SERVER['REQUEST_METHOD'];

// GET: list applications relevant to current user
if ($method === 'GET') {
    $sql = "SELECT a.*, p.title project_title, p.client_id, p.status project_status, u.name freelancer_name
            FROM applications a
            JOIN projects p ON p.id = a.project_id
            JOIN users u ON u.id = a.applicant_user_id
            WHERE a.applicant_user_id = ? OR p.client_id = ?
            ORDER BY a.created_at DESC";
    $s = $pdo->prepare($sql);
    $s->execute([$u['id'], $u['id']]);
    out(['ok' => true, 'applications' => $s->fetchAll()]);
}

$d = body();

// POST: freelancer applies to a project
if ($method === 'POST') {
    if (!in_array($u['role'], ['freelancer','both','admin']) || ($u['role'] === 'both' && $u['active_mode'] !== 'freelancer')) {
        out(['ok' => false, 'message' => 'Switch to Freelancer mode to apply.'], 403);
    }
    $pid = (int)($d['project_id'] ?? 0);
    $coverMessage = trim($d['cover_message'] ?? '');
    $expectedPrice = (float)($d['expected_price'] ?? 0);
    $s = $pdo->prepare("SELECT id, client_id, status, level, budget FROM projects WHERE id=? AND status='Open'");
    $s->execute([$pid]);
    $p = $s->fetch();
    if (!$p || (int)$p['client_id'] === (int)$u['id']) out(['ok' => false, 'message' => 'Project unavailable.'], 400);
    if ($coverMessage === '' || $expectedPrice <= 0 || $expectedPrice > (float)$p['budget']) {
        out(['ok' => false, 'message' => 'Add a proposal message and a positive offer no higher than the project budget.'], 422);
    }

    // Beginner-only projects restricted to Beginner profiles
    $s = $pdo->prepare('SELECT experience_level FROM profiles WHERE user_id=?');
    $s->execute([$u['id']]);
    $lev = $s->fetchColumn();
    if ($p['level'] === 'Beginner' && $lev !== 'Beginner') out(['ok' => false, 'message' => 'Reserved for beginners.'], 403);

    try {
        $s = $pdo->prepare('INSERT INTO applications(project_id, applicant_user_id, cover_message, expected_price, portfolio_link) VALUES(?,?,?,?,?)');
        $s->execute([$pid, $u['id'], $coverMessage, $expectedPrice, trim($d['portfolio_link'] ?? '')]);

        // Notify client about new application
        notify((int)$p['client_id'], 'new_application', 'New application received for project #' . $pid);

        out(['ok' => true, 'message' => 'Application submitted.']);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') out(['ok' => false, 'message' => 'Already applied.'], 409);
        out(['ok' => false, 'message' => 'Could not submit your application. Please try again.'], 500);
    }
}

// PATCH: client accepts/rejects/shortlists application
if ($method === 'PATCH') {
    $id = (int)($d['id'] ?? 0);
    $status = $d['status'] ?? '';
    if (!in_array($status, ['Shortlisted','Accepted','Rejected'])) out(['ok' => false, 'message' => 'Invalid status.'], 422);

    if (!in_array($u['role'], ['client','both','admin']) || ($u['role'] === 'both' && $u['active_mode'] !== 'client')) {
        out(['ok' => false, 'message' => 'Switch to Client mode to manage applications.'], 403);
    }

    $pdo->beginTransaction();
    try {
        $s = $pdo->prepare('SELECT a.project_id, a.applicant_user_id, a.expected_price, a.status application_status, p.client_id, p.status project_status, p.budget, p.freelancer_id FROM applications a JOIN projects p ON p.id=a.project_id WHERE a.id=? FOR UPDATE');
        $s->execute([$id]);
        $a = $s->fetch();
        if (!$a || (int)$a['client_id'] !== (int)$u['id']) {
            $pdo->rollBack();
            out(['ok' => false, 'message' => 'Not allowed.'], 403);
        }
        if (!in_array($a['application_status'], ['Pending','Shortlisted'], true)) {
            $pdo->rollBack();
            out(['ok' => false, 'message' => 'This application can no longer be changed.'], 409);
        }

        if ($status === 'Accepted') {
            if ($a['project_status'] !== 'Open' || $a['freelancer_id'] !== null) {
                $pdo->rollBack();
                out(['ok' => false, 'message' => 'This project is no longer available for hiring.'], 409);
            }
            $total = (float)$a['expected_price'] > 0 ? (float)$a['expected_price'] : (float)$a['budget'];
            if ($total < 2) {
                $pdo->rollBack();
                out(['ok' => false, 'message' => 'Project budget must be at least PKR 2 for the two payment stages.'], 422);
            }
            if ($total > (float)$a['budget']) {
                $pdo->rollBack();
                out(['ok' => false, 'message' => 'Freelancer offer is above the project budget. Agree a lower offer before hiring.'], 422);
            }
            $first = round($total / 2, 2);
            $second = round($total - $first, 2);

            $pdo->prepare('UPDATE applications SET status=? WHERE id=?')->execute([$status, $id]);
            $pdo->prepare("UPDATE projects SET freelancer_id=?, contract_amount=?, status='In Progress' WHERE id=?")
                ->execute([$a['applicant_user_id'], $total, $a['project_id']]);
            $pdo->prepare("UPDATE applications SET status='Rejected' WHERE project_id=? AND id<>? AND status IN ('Pending','Shortlisted')")
                ->execute([$a['project_id'], $id]);
            $pdo->prepare('INSERT INTO milestones(project_id, title, amount) VALUES(?,?,?),(?,?,?)')
                ->execute([$a['project_id'], 'First 50% - project start', $first, $a['project_id'], 'Final 50% - project completion', $second]);
            notify((int)$a['applicant_user_id'], 'application_accepted',
                'Your PKR ' . number_format($total, 2) . ' offer was accepted. The client must fund the first 50% before you start work.');
            notify((int)$u['id'], 'freelancer_hired',
                'Freelancer hired. Fund the first 50% milestone from your dashboard before work begins.');
        } else {
            $pdo->prepare('UPDATE applications SET status=? WHERE id=?')->execute([$status, $id]);
            if ($status === 'Rejected') {
                notify((int)$a['applicant_user_id'], 'application_rejected', 'Your application was rejected.');
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        out(['ok' => false, 'message' => 'Could not update application. Please try again.'], 500);
    }
    out(['ok' => true, 'message' => $status === 'Accepted'
        ? 'Freelancer hired. Two 50% payment milestones were created.'
        : 'Application updated.']);
}
out(['ok' => false, 'message' => 'Method not allowed.'], 405);