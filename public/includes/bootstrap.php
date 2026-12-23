<?php
// Common bootstrap: session, DB, JSON headers, auth helpers
session_start();
require_once __DIR__ . '/../config/config.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// Send JSON response and exit
function out($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

// Read JSON body or fallback to POST
function body() {
    $raw = file_get_contents('php://input');
    $json = json_decode($raw, true);
    return is_array($json) ? $json : $_POST;
}

// Require logged-in user
function auth() {
    global $pdo;
    if (empty($_SESSION['uid'])) {
        out(['ok' => false, 'message' => 'Please log in first.'], 401);
    }
    $s = $pdo->prepare('SELECT id,name,email,role,active_mode,status FROM users WHERE id=?');
    $s->execute([$_SESSION['uid']]);
    $u = $s->fetch();
    if (!$u || $u['status'] !== 'active') {
        session_destroy();
        out(['ok' => false, 'message' => 'Account unavailable.'], 401);
    }
    return $u;
}

// Escape HTML output
function esc($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

// Insert a notification for a user
function notify($userId, $type, $message) {
    global $pdo;
    $pdo->prepare('INSERT INTO notifications(user_id, type, message) VALUES(?,?,?)')
        ->execute([$userId, $type, $message]);
}