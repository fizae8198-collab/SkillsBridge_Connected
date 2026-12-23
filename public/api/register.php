<?php
require '../includes/bootstrap.php';
$d = body();
$name = trim($d['name'] ?? '');
$email = strtolower(trim($d['email'] ?? ''));
$pw = $d['password'] ?? '';
$role = $d['role'] ?? 'both';

// Validate input
if (strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pw) < 8 || !in_array($role, ['client','freelancer','both'])) {
    out(['ok' => false, 'message' => 'Enter a name, valid email and password (8+ characters).'], 422);
}

try {
    $pdo->beginTransaction();
    $active_mode = ($role === 'client') ? 'client' : 'freelancer';

    $s = $pdo->prepare('INSERT INTO users(name, email, password_hash, role, active_mode) VALUES(?,?,?,?,?)');
    $s->execute([$name, $email, password_hash($pw, PASSWORD_DEFAULT), $role, $active_mode]);

    $id = (int)$pdo->lastInsertId();
    // Create empty profile and wallet for new user
    $pdo->prepare('INSERT INTO profiles(user_id) VALUES(?)')->execute([$id]);
    $pdo->prepare('INSERT INTO wallets(user_id) VALUES(?)')->execute([$id]);

    $pdo->commit();
    session_regenerate_id(true);
    $_SESSION['uid'] = $id;
    out(['ok' => true, 'message' => 'Account created.']);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    out(['ok' => false, 'message' => $e->getCode() === '23000' ? 'Email already registered.' : 'Could not create account.'], 400);
}