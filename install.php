<?php
/**
 * TavernAI 一键安装：建库建表 + 创建默认账号 admin / admin123
 * 安装完成后请立即登录修改密码（或删除本文件）。
 */
require __DIR__ . '/config.php';

header('Content-Type: text/html; charset=utf-8');
$log = [];
$err = null;

try {
    // 连接服务器并建库
    $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $log[] = '✅ 连接 MySQL 成功（' . DB_HOST . ':' . DB_PORT . '）';
    $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $log[] = "✅ 数据库 `" . DB_NAME . "` 就绪";
    $pdo->exec('USE `' . DB_NAME . '`');

    // 建表
    $tables = [
'users' => "CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(64) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    persona_name VARCHAR(64) NOT NULL DEFAULT '',
    persona_desc TEXT,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

'settings' => "CREATE TABLE IF NOT EXISTS settings (
    user_id INT UNSIGNED NOT NULL,
    skey VARCHAR(64) NOT NULL,
    sval TEXT,
    PRIMARY KEY (user_id, skey)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

'characters' => "CREATE TABLE IF NOT EXISTS characters (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    name VARCHAR(128) NOT NULL,
    avatar VARCHAR(255) NOT NULL DEFAULT '',
    description MEDIUMTEXT,
    personality TEXT,
    scenario TEXT,
    first_message MEDIUMTEXT,
    alt_greetings LONGTEXT,
    example_dialogue TEXT,
    system_prompt TEXT,
    post_history TEXT,
    creator_notes TEXT,
    tags MEDIUMTEXT,
    favorite TINYINT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

'chats' => "CREATE TABLE IF NOT EXISTS chats (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    character_id INT UNSIGNED NULL,
    title VARCHAR(255) NOT NULL DEFAULT '',
    is_group TINYINT NOT NULL DEFAULT 0,
    members LONGTEXT,
    summary MEDIUMTEXT,
    last_speaker INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

'messages' => "CREATE TABLE IF NOT EXISTS messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    chat_id INT UNSIGNED NOT NULL,
    role VARCHAR(16) NOT NULL,
    name VARCHAR(128) NOT NULL DEFAULT '',
    content LONGTEXT,
    swipes LONGTEXT,
    swipe_id INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    INDEX idx_chat (chat_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

'worldinfo' => "CREATE TABLE IF NOT EXISTS worldinfo (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    character_id INT UNSIGNED NULL,
    title VARCHAR(255) NOT NULL DEFAULT '',
    entries LONGTEXT,
    enabled TINYINT NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    INDEX idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

'char_images' => "CREATE TABLE IF NOT EXISTS char_images (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    character_id INT UNSIGNED NOT NULL,
    path VARCHAR(255) NOT NULL,
    caption VARCHAR(512) NOT NULL DEFAULT '',
    sort INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    INDEX idx_char (character_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

'memories' => "CREATE TABLE IF NOT EXISTS memories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    chat_id INT UNSIGNED NOT NULL,
    content TEXT NOT NULL,
    source VARCHAR(16) NOT NULL DEFAULT 'manual',
    created_at DATETIME NOT NULL,
    INDEX idx_chat (chat_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
    foreach ($tables as $name => $sql) {
        $pdo->exec($sql);
        $log[] = "✅ 表 `$name` 就绪";
    }

    // 增量升级（老库补列，重复执行自动跳过）
    foreach ([
        "ALTER TABLE characters ADD COLUMN cover VARCHAR(255) NOT NULL DEFAULT '' AFTER avatar",
        "ALTER TABLE characters ADD COLUMN intro TEXT AFTER tags",
        "ALTER TABLE characters ADD COLUMN native_lang VARCHAR(16) NOT NULL DEFAULT '' AFTER tags",
        "ALTER TABLE characters ADD COLUMN source_card MEDIUMTEXT AFTER native_lang",
    ] as $up) {
        try { $pdo->exec($up); } catch (Throwable $e) { /* 列已存在 */ }
    }
    $log[] = '✅ 增量列检查完成（characters.cover / intro / native_lang / source_card）';

    // 默认账号
    $n = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($n === 0) {
        $pdo->prepare('INSERT INTO users (username, password_hash, created_at) VALUES (?, ?, NOW())')
            ->execute(['admin', password_hash('admin123', PASSWORD_DEFAULT)]);
        $log[] = '✅ 已创建默认账号 <b>admin / admin123</b>';
    } else {
        $log[] = 'ℹ️ 已有账号，跳过创建默认账号';
    }
    if (!is_dir(__DIR__ . '/uploads')) @mkdir(__DIR__ . '/uploads', 0777, true);
    $log[] = '✅ uploads 目录就绪';

    // ---- DEMO 种子角色（仅全新安装时写入，绝不影响已有用户的数据/配置/对话）----
    // 三重幂等保护，确保老库升级时绝不重复塞卡、不覆盖任何既有内容：
    //   1) 仅当 characters 表完全为空时才插入（已有角色 = 老库/有用户数据 → 直接跳过）
    //   2) 仅把 demo/ 目录里的 4 张 PNG 拷贝到 uploads/demo/（不覆盖已存在文件）
    //   3) 每张卡只写角色自身字段，不触碰 users/settings/chats/memories/worldinfo
    $seedFile = __DIR__ . '/demo_cards.php';
    if (is_file($seedFile)) {
        $existingChars = (int)$pdo->query('SELECT COUNT(*) FROM characters')->fetchColumn();
        if ($existingChars === 0) {
            // 先落盘头像：demo/ -> uploads/demo/（跳过已存在的，不覆盖）
            $demoDir = __DIR__ . '/demo';
            $upDir = __DIR__ . '/uploads/demo';
            if (!is_dir($upDir)) @mkdir($upDir, 0777, true);
            $copied = 0;
            if (is_dir($demoDir)) {
                foreach (glob($demoDir . '/*.png') as $src) {
                    $dst = $upDir . '/' . basename($src);
                    if (!is_file($dst)) { @copy($src, $dst) && $copied++; }
                }
            }
            // 再写角色卡
            $demoCards = include $seedFile;
            $uid = (int)$pdo->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();
            $ins = $pdo->prepare('INSERT INTO characters
                (user_id, name, avatar, cover, description, personality, scenario, first_message,
                 alt_greetings, example_dialogue, system_prompt, post_history, creator_notes,
                 tags, intro, native_lang, favorite, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');
            $inserted = 0;
            foreach ($demoCards as $c) {
                $ins->execute([
                    $uid, $c['name'], $c['avatar'], $c['cover'], $c['description'],
                    $c['personality'], $c['scenario'], $c['first_message'], $c['alt_greetings'],
                    $c['example_dialogue'], $c['system_prompt'], $c['post_history'],
                    $c['creator_notes'], $c['tags'], $c['intro'], $c['native_lang'], $c['favorite'],
                ]);
                $inserted++;
            }
            $log[] = "✅ 已写入 " . $inserted . " 张演示角色卡（2男2女，头像 " . $copied . " 张落盘到 uploads/demo/）";
        } else {
            $log[] = 'ℹ️ 检测到已有角色数据，跳过演示卡写入（保护现有内容）';
        }
    }

} catch (Throwable $e) {
    $err = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head><meta charset="utf-8"><title>TavernAI 安装</title>
<style>
body{background:#171310;color:#e8ddcc;font-family:"Microsoft YaHei",system-ui,sans-serif;display:flex;justify-content:center;padding:60px 20px}
.card{background:#221a14;border:1px solid #3d2f22;border-radius:14px;padding:32px;max-width:640px;width:100%}
h1{color:#d4a24e;font-size:22px;margin:0 0 18px}
li{margin:8px 0;font-size:14px}
.err{color:#ff7b6b;background:#3a201c;padding:12px;border-radius:8px;margin-top:14px;font-size:14px;word-break:break-all}
a.btn{display:inline-block;margin-top:22px;background:#d4a24e;color:#241a10;padding:10px 26px;border-radius:8px;text-decoration:none;font-weight:bold}
</style></head>
<body><div class="card">
<h1>🍺 TavernAI 安装程序</h1>
<?php if ($err): ?>
    <p>安装过程中遇到问题：</p><div class="err"><?= htmlspecialchars($err) ?></div>
    <p style="font-size:13px;color:#a89880">请检查 config.php 中的数据库配置，确认 MySQL 已启动后刷新重试。</p>
<?php else: ?>
    <ul><?php foreach ($log as $l) echo '<li>' . $l . '</li>'; ?></ul>
    <p style="font-size:13px;color:#a89880">安全提示：安装完成后建议删除 install.php，并修改默认密码。</p>
    <a class="btn" href="index.php">进入酒馆 →</a>
<?php endif; ?>
</div></body></html>
