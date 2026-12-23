<?php
require '../includes/bootstrap.php';
$d = body();
$msg = trim($d['message'] ?? '');
if (!$msg) out(['ok' => false, 'message' => 'Message is empty.'], 422);

// Simple keyword matching against FAQ table
try {
    $s = $pdo->query('SELECT keywords, answer FROM faq');
} catch (PDOException $e) {
    error_log('Chatbot FAQ query failed: ' . $e->getMessage());
    out(['ok' => false, 'message' => 'Chatbot FAQ data is not installed. Import database-upgrade.sql in phpMyAdmin, then try again.'], 503);
}
$best = null;
$bestScore = 0;
foreach ($s->fetchAll() as $row) {
    $score = 0;
    foreach (explode(',', $row['keywords']) as $kw) {
        if (stripos($msg, trim($kw)) !== false) $score++;
    }
    if ($score > $bestScore) { $bestScore = $score; $best = $row; }
}

if ($best) {
    out(['ok' => true, 'reply' => $best['answer']]);
}
out(['ok' => true, 'reply' => 'Sorry, I did not understand. You can ask about: payment, dispute, milestone, withdraw, register, apply, review.']);