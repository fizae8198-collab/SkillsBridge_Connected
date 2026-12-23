<?php
$isVercel = getenv('VERCEL') === '1';
$host = getenv('DB_HOST') ?: ($isVercel ? '' : '127.0.0.1');
$db = getenv('DB_NAME') ?: ($isVercel ? '' : 'skillsbridge');
$user = getenv('DB_USER') ?: ($isVercel ? '' : 'root');
$pass = getenv('DB_PASS');
$port = (int)(getenv('DB_PORT') ?: ($isVercel ? 3306 : 3307));

if ($pass === false && !$isVercel) {
    $pass = '';
}

if ($isVercel && (!$host || !$db || !$user || $pass === false)) {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'message' => 'Set DB_HOST, DB_NAME, DB_USER, DB_PASS, and DB_PORT in Vercel Environment Variables.'
    ]);
    exit;
}

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$db;charset=utf8mb4;port=$port",
        $user, $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );
} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'message' => 'Database connection failed. Check the DB_* environment variables for this deployment.'
    ]);
    exit;
}