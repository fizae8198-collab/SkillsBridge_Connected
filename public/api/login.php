<?php
require '../includes/bootstrap.php';
$d = body();
$s = $pdo->prepare('SELECT id,name,email,password_hash,role,status FROM users WHERE email=?');
$s->execute([strtolower(trim($d['email'] ?? ''))]);
$u = $s->fetch();

// Verify password and account status
if (!$u || !password_verify($d['password'] ?? '', $u['password_hash']) || $u['status'] !== 'active') {
    out(['ok' => false, 'message' => 'Email or password is incorrect, or account is inactive.'], 401);
}
session_regenerate_id(true);
$_SESSION['uid'] = (int)$u['id'];
unset($u['password_hash'], $u['status']);
out(['ok' => true, 'user' => $u]);