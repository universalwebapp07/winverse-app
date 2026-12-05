<?php
require_once __DIR__ . '/config.php';

function getPDO(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
            DB_USER,
            DB_PASS
        );
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }
    return $pdo;
}

function getOrCreateUser(PDO $pdo, string $chatId): array {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE chat_id = :chatId");
    $stmt->execute(['chatId' => $chatId]);
    $user = $stmt->fetch();

    if (!$user) {
        $insert = $pdo->prepare("
            INSERT INTO users (chat_id, username, balance, created_at, last_seen)
            VALUES (:chatId, :username, 0, NOW(), NOW())
        ");
        $insert->execute([
            'chatId'   => $chatId,
            'username' => 'user_' . $chatId,
        ]);
        $stmt->execute(['chatId' => $chatId]);
        $user = $stmt->fetch();
        $user['__is_new'] = true;
    } else {
        $user['__is_new'] = false;
        $pdo->prepare("UPDATE users SET last_seen = NOW() WHERE id = :id")
            ->execute(['id' => $user['id']]);
    }

    return $user;
}
