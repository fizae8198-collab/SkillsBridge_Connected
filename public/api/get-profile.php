<?php
require '../includes/bootstrap.php';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) out(['ok' => false, 'message' => 'Invalid user ID.'], 400);

// Load user with profile
$sql = "SELECT u.name, u.email, u.role, p.bio, p.city, p.country, p.education, p.experience_level, p.github_url, p.portfolio_url
        FROM users u LEFT JOIN profiles p ON u.id = p.user_id
        WHERE u.id = ? AND u.status = 'active'";
$s = $pdo->prepare($sql);
$s->execute([$id]);
$user = $s->fetch();
if (!$user) out(['ok' => false, 'message' => 'User not found.'], 404);

// Load skills
$s = $pdo->prepare('SELECT s.name FROM skills s JOIN user_skills us ON us.skill_id=s.id WHERE us.user_id=?');
$s->execute([$id]);
$user['skills'] = array_column($s->fetchAll(), 'name');

// Load reviews received
$s = $pdo->prepare('SELECT r.rating, r.comment, u.name reviewer_name, r.created_at
                    FROM reviews r JOIN users u ON u.id=r.reviewer_id
                    WHERE r.reviewed_id=? ORDER BY r.created_at DESC');
$s->execute([$id]);
$user['reviews'] = $s->fetchAll();

out(['ok' => true, 'user' => $user]);