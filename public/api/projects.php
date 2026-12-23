<?php
require '../includes/bootstrap.php';
$method = $_SERVER['REQUEST_METHOD'];

// GET: list open projects with skill match
if ($method === 'GET') {
    $u = null;
    if (!empty($_SESSION['uid'])) {
        $s = $pdo->prepare('SELECT id FROM users WHERE id=?');
        $s->execute([$_SESSION['uid']]);
        $u = $s->fetch();
    }

    $q = trim($_GET['q'] ?? '');
    $level = trim($_GET['level'] ?? '');

    $sql = "SELECT p.*, u.name client_name, GROUP_CONCAT(DISTINCT s.name) skills
            FROM projects p
            JOIN users u ON u.id = p.client_id
            LEFT JOIN project_skills ps ON ps.project_id = p.id
            LEFT JOIN skills s ON s.id = ps.skill_id
            WHERE p.status = 'Open'";
    $args = [];
    if ($q !== '') {
        $sql .= ' AND (p.title LIKE ? OR p.description LIKE ? OR s.name LIKE ?)';
        $args[] = "%$q%"; $args[] = "%$q%"; $args[] = "%$q%";
    }
    if ($level !== '') {
        $sql .= ' AND p.level = ?';
        $args[] = $level;
    }
    $sql .= ' GROUP BY p.id ORDER BY p.created_at DESC';

    $st = $pdo->prepare($sql);
    $st->execute($args);
    $items = $st->fetchAll();

    // Calculate match percentage for logged-in user
    foreach ($items as &$p) {
        if ($u) {
            $need = array_filter(explode(',', $p['skills'] ?? ''));
            if (count($need) > 0) {
                $in = implode(',', array_fill(0, count($need), '?'));
                $st2 = $pdo->prepare("SELECT COUNT(*) FROM user_skills us JOIN skills s ON s.id=us.skill_id WHERE us.user_id=? AND s.name IN ($in)");
                $st2->execute(array_merge([$u['id']], $need));
                $p['match_percent'] = (int)round($st2->fetchColumn() / count($need) * 100);
            } else {
                $p['match_percent'] = 0;
            }
        } else {
            $p['match_percent'] = null;
        }
    }
    out(['ok' => true, 'projects' => $items]);
}

// POST: create new project with optional file upload
if ($method === 'POST') {
    $u = auth();
    if (!in_array($u['role'], ['client','both','admin']) || ($u['role'] === 'both' && $u['active_mode'] !== 'client')) {
        out(['ok' => false, 'message' => 'Switch to Client mode to post projects.'], 403);
    }

    $title = trim($_POST['title'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $cat = trim($_POST['category'] ?? '');
    $budget = (float)($_POST['budget'] ?? 0);
    $level = $_POST['level'] ?? 'Beginner';
    $deadline = $_POST['deadline'] ?? null;

    if (!$title || !$desc || !$cat || $budget < 2) {
        out(['ok' => false, 'message' => 'Complete all required fields. The budget must be at least PKR 2.'], 422);
    }

    // Handle file upload
    $attachmentName = null;
    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
        $allowed = ['jpg','jpeg','png','pdf'];
        $ext = strtolower(pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed)) out(['ok' => false, 'message' => 'Only JPG, PNG, PDF allowed.'], 422);
        $uploadDir = '../uploads/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
        $newName = uniqid('proj_') . '.' . $ext;
        if (move_uploaded_file($_FILES['attachment']['tmp_name'], $uploadDir . $newName)) {
            $attachmentName = $newName;
        }
    }

    $pdo->beginTransaction();
    $s = $pdo->prepare("INSERT INTO projects(client_id, category_id, title, description, attachment, budget, deadline, level, status) VALUES(?,(SELECT id FROM categories WHERE name=?),?,?,?,?,?,?,'Open')");
    $s->execute([$u['id'], $cat, $title, $desc, $attachmentName, $budget, $deadline ?: null, $level]);
    $pid = (int)$pdo->lastInsertId();

    // Attach required skills
    foreach (array_unique(array_filter(array_map('trim', explode(',', $_POST['skills'] ?? '')))) as $name) {
        $pdo->prepare('INSERT INTO skills(name) VALUES(?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)')->execute([$name]);
        $sid = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT IGNORE INTO project_skills(project_id,skill_id) VALUES(?,?)')->execute([$pid, $sid]);
    }
    $pdo->commit();
    out(['ok' => true, 'message' => 'Project posted successfully.', 'project_id' => $pid]);
}

// PATCH: update project status
if ($method === 'PATCH') {
    $u = auth();
    $d = body();
    $id = (int)($d['id'] ?? 0);
    $status = $d['status'] ?? '';

    $s = $pdo->prepare('SELECT client_id, freelancer_id, status FROM projects WHERE id=?');
    $s->execute([$id]);
    $p = $s->fetch();
    if (!$p || ((int)$p['client_id'] !== (int)$u['id'] && (int)$p['freelancer_id'] !== (int)$u['id'])) {
        out(['ok' => false, 'message' => 'Not allowed.'], 403);
    }
    if (!in_array($status, ['In Progress','Submitted','Completed','Closed','Cancelled'])) {
        out(['ok' => false, 'message' => 'Invalid status.'], 422);
    }
    if ($status === 'Completed') {
        if ((int)$p['client_id'] !== (int)$u['id']) out(['ok' => false, 'message' => 'Only the client can complete the project.'], 403);
        $s = $pdo->prepare("SELECT COUNT(*), SUM(status NOT IN ('released','split')) FROM milestones WHERE project_id=?");
        $s->execute([$id]);
        $counts = $s->fetch(PDO::FETCH_NUM);
        if ((int)$counts[0] === 0 || (int)$counts[1] > 0) {
            out(['ok' => false, 'message' => 'Release every milestone before completing the project.'], 409);
        }
    } elseif ($status === 'Submitted') {
        if ((int)$p['freelancer_id'] !== (int)$u['id']) out(['ok' => false, 'message' => 'Only the hired freelancer can submit work.'], 403);
        $s = $pdo->prepare("SELECT COUNT(*) FROM milestones WHERE project_id=? AND status='submitted'");
        $s->execute([$id]);
        if ((int)$s->fetchColumn() === 0) out(['ok' => false, 'message' => 'Submit a funded milestone before changing project status.'], 409);
    } elseif ($status === 'Cancelled') {
        if ((int)$p['client_id'] !== (int)$u['id'] || $p['status'] !== 'Open' || $p['freelancer_id'] !== null) {
            out(['ok' => false, 'message' => 'Only an unassigned open project can be cancelled.'], 409);
        }
    } else {
        out(['ok' => false, 'message' => 'Project status is managed by hiring and milestone payments.'], 409);
    }
    $pdo->prepare('UPDATE projects SET status=? WHERE id=?')->execute([$status, $id]);
    out(['ok' => true, 'message' => 'Project status updated.']);
}

out(['ok' => false, 'message' => 'Method not allowed.'], 405);