<?php
require '../includes/bootstrap.php';
$u = auth();
$d = body();
$role = $d['role'] ?? '';

if (!in_array($role, ['client','freelancer'])) {
    out(['ok' => false, 'message' => 'Choose client or freelancer mode.'], 422);
}
if ($u['role'] !== 'both' && $u['role'] !== $role) {
    out(['ok' => false, 'message' => 'This account is registered as ' . $u['role'] . ' only.'], 403);
}
$pdo->prepare("UPDATE users SET active_mode=? WHERE id=? AND (role='both' OR role=?)")
    ->execute([$role, $u['id'], $role]);
out(['ok' => true, 'message' => 'Mode changed.']);