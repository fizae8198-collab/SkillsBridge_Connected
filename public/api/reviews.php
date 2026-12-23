<?php
require '../includes/bootstrap.php';
$u = auth();
$d = body();

// GET: list all reviews
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $s = $pdo->prepare('SELECT r.*, u.name reviewer_name FROM reviews r JOIN users u ON u.id=r.reviewer_id ORDER BY r.created_at DESC');
    $s->execute();
    out(['ok' => true, 'reviews' => $s->fetchAll()]);
}

// POST: create review for completed project
$pid = (int)($d['project_id'] ?? 0);
$rating = (int)($d['rating'] ?? 0);
$comment = trim($d['comment'] ?? '');

$s = $pdo->prepare("SELECT client_id, freelancer_id, status FROM projects WHERE id=?");
$s->execute([$pid]);
$p = $s->fetch();
if (!$p || $p['status'] !== 'Completed' || !in_array($u['id'], [(int)$p['client_id'], (int)$p['freelancer_id']]) || $rating < 1 || $rating > 5) {
    out(['ok' => false, 'message' => 'Only project participants can review a completed project.'], 403);
}
$reviewee = $u['id'] == (int)$p['client_id'] ? (int)$p['freelancer_id'] : (int)$p['client_id'];

try {
    $pdo->prepare('INSERT INTO reviews(project_id,reviewer_id,reviewed_id,rating,comment) VALUES(?,?,?,?,?)')
        ->execute([$pid, $u['id'], $reviewee, $rating, $comment]);
    out(['ok' => true, 'message' => 'Review submitted.']);
} catch (PDOException $e) {
    out(['ok' => false, 'message' => 'You have already reviewed this project.'], 409);
}