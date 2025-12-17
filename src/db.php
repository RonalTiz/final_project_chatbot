<?php
/**
 * Database helpers
 * Safe to include multiple times (require_once)
 */
require_once __DIR__ . '/json.php';
require_once __DIR__ . '/utf8.php';

function db(): PDO {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $cfg = require __DIR__ . '/config.php';

    $pdo = new PDO(
        $cfg['db_dsn'],
        $cfg['db_user'],
        $cfg['db_pass'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    return $pdo;
}

/**
 * Create a new conversation
 */
function create_conversation(?string $title = null): int {
    $pdo = db();
    $stmt = $pdo->prepare(
        "INSERT INTO conversations (title) VALUES (?)"
    );
    $stmt->execute([$title]);
    return (int)$pdo->lastInsertId();
}

/**
 * Log a message safely (UTF-8 clean)
 */
function log_message(
    int $conversationId,
    string $role,
    string $content,
    ?array $meta = null
): void {
    $pdo = db();

    // Ensure UTF-8 clean text
    $content = ensure_utf8($content);

    $metaJson = null;
    if ($meta !== null) {
        array_walk_recursive($meta, function (&$v) {
            if (is_string($v)) {
                $v = ensure_utf8($v);
            }
        });

        $metaJson = safe_json_encode($meta);


        if ($metaJson === false) {
            // Drop meta if it still fails
            $metaJson = null;
        }
    }

    $stmt = $pdo->prepare(
        "INSERT INTO messages (conversation_id, role, content, meta_json)
         VALUES (?, ?, ?, ?)"
    );

    $stmt->execute([
        $conversationId,
        $role,
        $content,
        $metaJson
    ]);
}

/**
 * Fetch messages for a conversation
 */
function get_messages(int $conversationId, int $limit = 100): array {
    $pdo = db();
    $stmt = $pdo->prepare(
        "SELECT role, content, meta_json, created_at
         FROM messages
         WHERE conversation_id = ?
         ORDER BY id ASC
         LIMIT ?"
    );

    $stmt->bindValue(1, $conversationId, PDO::PARAM_INT);
    $stmt->bindValue(2, $limit, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}
