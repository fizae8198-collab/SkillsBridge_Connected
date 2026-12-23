<?php
require '../includes/bootstrap.php';
$method = $_SERVER['REQUEST_METHOD'];
$d = body();

// GET: list portfolio items for a user
if ($method === 'GET') {
    $userId = (int)($_GET['user_id'] ?? 0);
    if ($userId <= 0) out(['ok' => false, 'message' => 'User ID required.'], 400);
    $s = $pdo->prepare('SELECT * FROM portfolio_items WHERE user_id=? ORDER BY created_at DESC');
    $s->execute([$userId]);
    out(['ok' => true, 'items' => $s->fetchAll()]);
}

// POST: add portfolio item for logged-in user
if ($method === 'POST') {
    $u = auth();
    $title = trim($d['title'] ?? '');
    $desc = trim($d['description'] ?? '');
    $link = trim($d['link'] ?? '');
    if (!$title) out(['ok' => false, 'message' => 'Title is required.'], 422);
    $s = $pdo->prepare('INSERT INTO portfolio_items(user_id, title, description, link) VALUES(?,?,?,?)');
    $s->execute([$u['id'], $title, $desc, $link]);
    out(['ok' => true, 'message' => 'Portfolio item added successfully!']);
}
out(['ok' => false, 'message' => 'Method not allowed.'], 405);