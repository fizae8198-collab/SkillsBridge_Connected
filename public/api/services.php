<?php
require '../includes/bootstrap.php';
$u = auth();

// GET: list all active services
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $s = $pdo->query("SELECT sv.*, u.name seller_name, c.name category
                      FROM services sv
                      JOIN users u ON u.id=sv.user_id
                      JOIN categories c ON c.id=sv.category_id
                      WHERE sv.status='Active' ORDER BY sv.created_at DESC");
    out(['ok' => true, 'services' => $s->fetchAll()]);
}

$d = body();
// POST: freelancer creates a service
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!in_array($u['role'], ['freelancer','both','admin']) || ($u['role'] === 'both' && $u['active_mode'] !== 'freelancer')) {
        out(['ok' => false, 'message' => 'Switch to Freelancer mode to list services.'], 403);
    }
    $s = $pdo->prepare('INSERT INTO services(user_id, category_id, title, description, price, delivery_days) VALUES(?,(SELECT id FROM categories WHERE name=?),?,?,?,?)');
    $s->execute([$u['id'], $d['category'] ?? 'Web Development', trim($d['title'] ?? ''), trim($d['description'] ?? ''), (float)($d['price'] ?? 0), (int)($d['delivery_days'] ?? 1)]);
    out(['ok' => true, 'message' => 'Service added.']);
}
out(['ok' => false, 'message' => 'Method not allowed.'], 405);