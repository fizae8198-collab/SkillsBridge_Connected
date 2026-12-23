<?php
require '../includes/bootstrap.php';
$_SESSION = [];
session_destroy();
out(['ok' => true, 'message' => 'Logged out.']);