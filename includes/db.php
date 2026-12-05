<?php

define('BOT_TOKEN', '9127145773:AAFPNhOW_SW5hF9IhwR37tFpdAD9J9HFgoI');

$host   = 'sql305.infinityfree.com';
$dbName = 'if0_43614771_winverse';
$dbUser = "if0_43614771";
$dbPass = "ys0tBpk0BoCsIe";

try {

    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbName;charset=utf8mb4",
        $dbUser,
        $dbPass
    );

    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

} catch (PDOException $e) {

    header('Content-Type: application/json');
    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Database connection failed.',
    ]);

    exit();

}
