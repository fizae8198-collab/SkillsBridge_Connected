<?php
require '../includes/bootstrap.php';
$u = auth();
// List projects where user is client or freelancer, with application counts
$s = $pdo->prepare('SELECT p.*, (SELECT COUNT(*) FROM applications a WHERE a.project_id=p.id) application_count
                    FROM projects p
                    WHERE p.client_id=? OR p.freelancer_id=?
                    ORDER BY p.created_at DESC');
$s->execute([$u['id'], $u['id']]);
out(['ok' => true, 'projects' => $s->fetchAll()]);