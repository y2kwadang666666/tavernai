<?php
/**
 * 批量导入 SillyTavern 角色卡（.png 内嵌卡 / .json），PNG 同时存为头像+封面
 * 用法：php import_cards.php <目录> [用户ID=1]
 */
require __DIR__ . '/config.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/character.php';

if (!function_exists('card_from_png')) {
    // Fallback 保护（card_from_png 已在 character.php 中）
}

$dir  = rtrim($argv[1] ?? '', '/\\');
$uid  = (int)($argv[2] ?? 1);
if (!$dir || !is_dir($dir)) { fwrite(STDERR, "用法: php import_cards.php <目录> [用户ID]\n"); exit(1); }
if (!is_dir(UPLOAD_DIR)) @mkdir(UPLOAD_DIR, 0777, true);

$files = array_merge(
    glob($dir . '/*.png') ?: [],
    glob($dir . '/*.PNG') ?: [],
    glob($dir . '/*.json') ?: []
);
echo "扫描 " . count($files) . " 个文件...\n";

$ok = $dup = $fail = 0;

// 登记导入根目录到 media_roots（供图片代理读取）
$stmtRoot = db()->prepare('SELECT sval FROM settings WHERE user_id = ? AND skey = ?');
$stmtRoot->execute([$uid, 'media_roots']);
$roots = json_decode($stmtRoot->fetchColumn() ?: '[]', true) ?: [];
$rootDir = str_replace('\\', '/', $dir);
if (!in_array($rootDir, $roots, true)) {
    $roots[] = $rootDir;
    db()->prepare('INSERT INTO settings (user_id, skey, sval) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE sval = VALUES(sval)')
        ->execute([$uid, 'media_roots', json_encode($roots)]);
}

$stmtDup = db()->prepare('SELECT id FROM characters WHERE user_id = ? AND name = ?');
foreach ($files as $f) {
    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
    if ($ext === 'png') {
        $j = card_from_png($f);
    } else {
        $j = json_decode((string)@file_get_contents($f), true);
    }
    if (!is_array($j)) { $fail++; echo "  ✘ 解析失败: " . basename($f) . "\n"; continue; }
    $data = character_from_card($j);
    if ($data['name'] === '') { $fail++; echo "  ✘ 缺少 name: " . basename($f) . "\n"; continue; }

    $stmtDup->execute([$uid, $data['name']]);
    if ($stmtDup->fetch()) { $dup++; echo "  ○ 已存在跳过: {$data['name']}\n"; continue; }

    // PNG 直接引用原路径（前端经 media 代理读取，不复制文件）
    // 同时记录源卡路径，供「图片自动匹配」用卡内 name 作为权威匹配键
    $abs = str_replace('\\', '/', realpath($f) ?: $f);
    $data['source_card'] = $abs;
    // PNG 与 JSON 均设置 avatar/cover 指向源文件，
    // 使前端 media 代理能正确服务（存在→原图；不存在→SVG 占位图）
    $data['avatar'] = $abs;
    $data['cover']  = $abs;
    character_save(db(), $uid, $data, null);
    $ok++;
    echo "  ✔ 导入: {$data['name']}\n";
}
echo "\n完成：成功 $ok ｜ 跳过(重名) $dup ｜ 失败 $fail\n";
