<?php
/**
 * TavernAI - 本地角色扮演聊天站（PHP + MySQL）
 *
 * 配置来源优先级：
 *   1. 进程环境变量（docker / systemd / php-fpm 注入）
 *   2. 同目录下的 .env 文件（KEY=VALUE 每行一条）
 *   3. 内置默认值（127.0.0.1:3306 / tavern_ai / 空账号，仅供本地快速体验）
 *
 * 首次部署：复制 .env.example 为 .env，按你的数据库填写。
 * 注意：.env 含敏感信息，已加入 .gitignore，请勿提交到版本库。
 */

// ---- 解析 .env（轻量实现，不引入 dotenv 依赖） ----
function _tavern_load_env($file) {
    if (!is_file($file) || !is_readable($file)) return;
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
        $pos = strpos($line, '=');
        $key = trim(substr($line, 0, $pos));
        $val = trim(substr($line, $pos + 1));
        // 去掉成对的引号
        if (strlen($val) >= 2 && ($val[0] === '"' || $val[0] === "'") && substr($val, -1) === $val[0]) {
            $val = substr($val, 1, -1);
        }
        if (!array_key_exists($key, $_ENV) && getenv($key) === false) {
            putenv("$key=$val");
            $_ENV[$key] = $val;
        }
    }
}
_tavern_load_env(__DIR__ . '/.env');

function _tavern_cfg($key, $default) {
    $v = getenv($key);
    if ($v === false || $v === null || $v === '') {
        $v = isset($_ENV[$key]) && $_ENV[$key] !== '' ? $_ENV[$key] : $default;
    }
    return $v;
}

define('DB_HOST', _tavern_cfg('DB_HOST', '127.0.0.1'));
define('DB_PORT', (int) _tavern_cfg('DB_PORT', '3306'));
define('DB_NAME', _tavern_cfg('DB_NAME', 'tavern_ai'));
define('DB_USER', _tavern_cfg('DB_USER', 'root'));
define('DB_PASS', _tavern_cfg('DB_PASS', ''));

define('UPLOAD_DIR', __DIR__ . '/uploads');
define('APP_NAME', _tavern_cfg('APP_NAME', 'TavernAI'));
define('APP_VERSION', '1.0.0');

date_default_timezone_set(_tavern_cfg('APP_TIMEZONE', 'Asia/Shanghai'));
