<?php
/** 数据库连接（PDO 单例）。db(true) 强制重建连接（用于 2006 掉线自愈） */
function db(bool $forceNew = false): PDO {
    static $pdo = null;
    if ($pdo === null || $forceNew) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        // 会话级调大空闲超时（服务端默认 120s，长 LLM 调用期间连接会被踢）
        try { $pdo->exec('SET SESSION wait_timeout = 28800'); } catch (Throwable $e) { /* 忽略 */ }
    }
    return $pdo;
}

/** 保活：连接失效则自动重建 */
function db_keepalive(): void {
    try { db()->query('SELECT 1'); }
    catch (Throwable $e) { db(true); }
}

function json_exit($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function read_json_body(): array {
    $raw = file_get_contents('php://input');
    $j = json_decode($raw, true);
    return is_array($j) ? $j : [];
}
