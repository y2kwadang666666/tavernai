<?php
/**
 * 批量 AI 翻译角色卡（CLI，可断点续跑）
 * 用法：php batch_translate.php [用户ID=1] [目标语言留空=读设置]
 * 逻辑：native_lang 非空 → 跳过；内容检测已是目标语言 → 标记 native_lang 后跳过；其余逐张调用 character_translate()
 * 进度写 stdout 与 _batch_translate.log；失败不影响后续，重跑即续
 */
require __DIR__ . '/config.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/character.php';
require __DIR__ . '/lib/llm.php';

set_time_limit(0);
ignore_user_abort(false);

$uid = (int)($argv[1] ?? 1);
$logFile = __DIR__ . '/_batch_translate.log';
function blog(string $msg): void {
    global $logFile;
    $line = '[' . date('m-d H:i:s') . '] ' . $msg;
    echo $line . "\n";
    @file_put_contents($logFile, $line . "\n", FILE_APPEND);
}

$settings = settings_all($uid);
if ($settings['model'] === '') { blog('✗ 未配置模型，退出'); exit(1); }
$target = trim($settings['lang'] ?? '中文') ?: '中文';
blog("=== 批量翻译启动：目标语言 [{$target}]，模型 [{$settings['model']}] ===");

$stmt = db()->prepare('SELECT id, name, native_lang, description, first_message FROM characters WHERE user_id = ? ORDER BY id ASC');
$stmt->execute([$uid]);
$rows = $stmt->fetchAll();

$todo = []; $skipNative = 0; $markZh = 0;
$upd = db()->prepare('UPDATE characters SET native_lang = ? WHERE id = ?');
foreach ($rows as $r) {
    if (trim((string)($r['native_lang'] ?? '')) !== '') { $skipNative++; continue; }
    $sample = trim((string)($r['description'] ?? '') . "\n" . (string)($r['first_message'] ?? ''));
    if ($sample === '') { continue; } // 空内容留给下次（不标记，等导入补全）
    if (detect_lang($sample) === $target) { $upd->execute([$target, $r['id']]); $markZh++; continue; }
    $todo[] = ['id' => (int)$r['id'], 'name' => $r['name']];
}
$done = (int)db()->query("SELECT COUNT(*) FROM characters WHERE user_id = {$uid} AND native_lang = " . db()->quote($target))->fetchColumn();
blog("总计 " . count($rows) . " 张：母语卡跳过 {$skipNative}，已是{$target}标记 {$markZh}，待翻译 " . count($todo) . " 张（已完成标记累计 {$done}）");

$ok = $fail = 0;
foreach ($todo as $i => $item) {
    blog(sprintf('(%d/%d) ▶ %s (id=%d)', $i + 1, count($todo), $item['name'], $item['id']));
    $doneCard = false;
    for ($attempt = 1; $attempt <= 2 && !$doneCard; $attempt++) {
        try {
            db_keepalive(); // LLM 调用可能很长，先保活连接
            $r = character_translate(db(), $uid, $item['id'], $settings);
            if (isset($r['status']) && str_starts_with($r['status'], 'skipped')) {
                blog('  ○ 跳过：' . $r['status']);
            } else {
                $ok++;
                blog('  ✔ ' . ($r['name'] ?? '') . " 累计成功 {$ok}");
            }
            $doneCard = true;
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, '2006') || str_contains($msg, 'gone away') || str_contains($msg, '2013')) {
                db(true); // 掉线重建，进入下一次尝试
                blog('  ↻ 连接断开已重连，重试本卡');
                continue;
            }
            if ($attempt === 1) { blog('  ↻ 第1次失败（' . $msg . '），重试一次'); continue; }
            $fail++;
            blog('  ✕ 失败：' . $msg);
        }
    }
    if (!$doneCard) $fail = $fail ?: 1; // 保守计数（已在循环内累加则不变）
    if ($fail > 50 && $fail > $ok * 2) { blog('✗ 失败过多，中止（检查 AI 后端/MySQL），重跑本脚本续传'); exit(2); }
}
blog("=== 完成：本轮成功 {$ok}，失败 {$fail} ===");
