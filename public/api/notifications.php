<?php
require '../includes/bootstrap.php';
$u = auth();

// GET: list notifications for current user
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $s = $pdo->prepare('SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 30');
    $s->execute([$u['id']]);
    out(['ok' => true, 'notifications' => $s->fetchAll()]);
}

// POST: mark all notifications as read
$d = body();
if (!empty($d['mark_read'])) {
    $pdo->prepare('UPDATE notifications SET is_read=1 WHERE user_id=?')->execute([$u['id']]);
    out(['ok' => true, 'message' => 'Marked as read.']);
}
out(['ok' => false, 'message' => 'Invalid request.'], 400);