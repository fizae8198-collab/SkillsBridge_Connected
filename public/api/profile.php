<?php
require '../includes/bootstrap.php';
$u = auth();
$d = body();
$level = $d['experience_level'] ?? 'Beginner';

if (!in_array($level, ['Beginner','Intermediate','Expert'])) {
    out(['ok' => false, 'message' => 'Invalid experience level.'], 422);
}

// Update profile fields
$pdo->prepare('UPDATE profiles SET bio=?,city=?,country=?,education=?,experience_level=?,github_url=?,portfolio_url=? WHERE user_id=?')
    ->execute([
        trim($d['bio'] ?? ''), trim($d['city'] ?? ''), trim($d['country'] ?? ''),
        trim($d['education'] ?? ''), $level,
        trim($d['github_url'] ?? ''), trim($d['portfolio_url'] ?? ''),
        $u['id']
    ]);

// Replace skills
$names = array_unique(array_filter(array_map('trim', explode(',', $d['skills'] ?? ''))));
$pdo->beginTransaction();
$pdo->prepare('DELETE FROM user_skills WHERE user_id=?')->execute([$u['id']]);

foreach ($names as $name) {
    $pdo->prepare('INSERT INTO skills(name) VALUES(?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)')->execute([$name]);
    $sid = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT IGNORE INTO user_skills(user_id,skill_id) VALUES(?,?)')->execute([$u['id'], $sid]);
}
$pdo->commit();
out(['ok' => true, 'message' => 'Profile saved.']);