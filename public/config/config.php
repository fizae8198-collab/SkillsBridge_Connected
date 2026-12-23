<?php
$host = '127.0.0.1'; 
$db   = 'skillsbridge';
$user = 'root';
$pass = '';
$port = 3307; // <--- Yahan dhyan do!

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
    die('Database connection failed: ' . $e->getMessage());
}