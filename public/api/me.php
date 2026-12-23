<?php
require '../includes/bootstrap.php';

try {
    $u = auth();

    // Load profile with user data
    $s = $pdo->prepare('SELECT p.*, u.name, u.email, u.role, u.active_mode
                        FROM profiles p JOIN users u ON u.id=p.user_id WHERE u.id=?');
    $s->execute([$u['id']]);
    $profile = $s->fetch();
    if (!$profile) {
        $profile = ['user_id' => $u['id'], 'skills' => []];
    }

    // Load skills
    $s = $pdo->prepare('SELECT s.name FROM skills s JOIN user_skills us ON us.skill_id=s.id WHERE us.user_id=?');
    $s->execute([$u['id']]);
    $profile['skills'] = array_column($s->fetchAll(), 'name');

    $u['active_mode'] = $u['active_mode'] ?? 'freelancer';

    // Load wallet
    $s = $pdo->prepare('SELECT balance, escrow_balance FROM wallets WHERE user_id=?');
    $s->execute([$u['id']]);
    $wallet = $s->fetch() ?: ['balance' => 0, 'escrow_balance' => 0];

    out(['ok' => true, 'user' => $u, 'profile' => $profile, 'wallet' => $wallet]);
} catch (PDOException $e) {
    error_log('Account data query failed: ' . $e->getMessage());
    out([
        'ok' => false,
        'message' => 'Account data could not be loaded. The database schema may be outdated; import database-upgrade.sql in phpMyAdmin.'
    ], 503);
}