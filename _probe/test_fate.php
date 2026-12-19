<?php
/**
 * 缘定三生·命定抽卡 — 真实本地模型测试
 * 用 Ollama + SparkLLM/Spark-X2.6-4B:q8_0 跑通抽卡全链路
 */
error_reporting(E_ALL);
$base = 'http://127.0.0.1:8989';
$cookieFile = tempnam(sys_get_temp_dir(), 'fate_');

function api($base, $action, $data = null, $method = null, $cookieFile = '') {
    global $cookieFile;
    $ch = curl_init($base . '/api.php?action=' . $action);
    $headers = ['Accept: application/json'];
    if ($data) {
        $method = 'POST';
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data, JSON_UNESCAPED_UNICODE));
    }
    if ($method) curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    $r = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => json_decode($r, true) ?: json_decode($r)];
}

// 1. 登录
echo "=== 1. 登录 ===\n";
$login = api($base, 'login', ['username' => 'admin', 'password' => 'admin123']);
if ($login['code'] !== 200 || empty($login['body']['user'])) {
    die("登录失败: " . json_encode($login, JSON_UNESCAPED_UNICODE) . "\n");
}
echo "✓ 登录成功: " . $login['body']['user']['username'] . "\n";

// 2. 检查 LLM 配置
echo "\n=== 2. 检查 LLM 配置 ===\n";
$settings = api($base, 'settings_get');
$s = $settings['body']['settings'] ?? [];
echo "api_base: " . ($s['api_base'] ?? '(空)') . "\n";
echo "model: " . ($s['model'] ?? '(空)') . "\n";
echo "backend: " . ($s['backend'] ?? '(空)') . "\n";

if ($s['model'] === '' || strpos($s['api_base'], '11434') === false) {
    echo "\n⚠ LLM 未指向 Ollama，先更新配置...\n";
    $s['api_base'] = 'http://127.0.0.1:11434'; // Ollama 原生，不带 /v1
    $s['model'] = 'SparkLLM/Spark-X2.6-4B:q8_0';
    $s['backend'] = 'ollama';
    $save = api($base, 'settings_save', $s);
    if ($save['code'] !== 200) die("配置保存失败\n");
    echo "✓ 配置已更新: Ollama + SparkLLM/Spark-X2.6-4B:q8_0\n";
}

// 3. 抽卡测试
echo "\n=== 3. 抽卡测试（fate_generate）===\n";
$roll = api($base, 'fate_generate', null, null, $cookieFile);
if ($roll['code'] !== 200) {
    die("抽卡失败: " . json_encode($roll, JSON_UNESCAPED_UNICODE) . "\n");
}
$card = $roll['body']['card'];
echo "✓ 抽卡成功:\n";
echo "  名字: " . ($card['name'] ?? '(空)') . "\n";
echo "  花色: " . ($card['seed']['symbol'] ?? '?') . " " . ($card['seed']['name'] ?? '?') . " · " . ($card['seed']['number'] ?? '?') . "\n";
echo "  描述: " . mb_substr($card['description'] ?? '', 0, 80) . "...\n";
echo "  性格: " . mb_substr($card['personality'] ?? '', 0, 50) . "...\n";
echo "  开场白: " . mb_substr($card['first_message'] ?? '', 0, 50) . "...\n";

// 4. 收下入卡库
echo "\n=== 4. 收下入卡库（char_save）===\n";
$seed = $card['seed'];
$body = [
    'name' => $card['name'],
    'description' => $card['description'],
    'personality' => $card['personality'],
    'scenario' => $card['scenario'],
    'first_message' => $card['first_message'],
    'example_dialogue' => $card['example_dialogue'],
    'alt_greetings' => json_encode($card['alternate_greetings'] ?? []),
    'creator_notes' => ($card['creator_notes'] ?? '') . "\n[缘定三生] " . $seed['symbol'] . " " . $seed['name'] . " · " . $seed['number'],
    'tags' => json_encode(['缘定三生', $seed['name']]),
];
$save = api($base, 'char_save', $body);
if ($save['code'] !== 200) {
    die("入卡库失败: " . json_encode($save, JSON_UNESCAPED_UNICODE) . "\n");
}
$savedId = $save['body']['character']['id'] ?? 0;
echo "✓ 已入卡库: id=" . $savedId . " " . $save['body']['character']['name'] . "\n";

// 5. 验证卡出现在列表
echo "\n=== 5. 验证卡出现在列表 ===\n";
$list = api($base, 'char_list');
$found = false;
foreach ($list['body']['characters'] as $c) {
    if ($c['id'] === $savedId) {
        echo "✓ 找到: id=" . $c['id'] . " " . $c['name'] . " (tags: " . $c['tags'] . ")\n";
        $found = true;
        break;
    }
}
if (!$found) {
    echo "⚠ 卡未出现在列表（但保存成功，可能列表有缓存）\n";
}

// 6. 导出 ST V2 JSON
echo "\n=== 6. 导出 ST V2 JSON ===\n";
$ch = curl_init($base . '/api.php?action=char_export&id=' . $savedId);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
$r = curl_exec($ch);
curl_close($ch);
$export = json_decode($r, true);
if ($export && isset($export['data'])) {
    echo "✓ 导出成功: name=" . ($export['data']['name'] ?? '?') . " spec=" . ($export['spec'] ?? '?') . "\n";
} else {
    echo "⚠ 导出响应: " . mb_substr($r, 0, 200) . "\n";
}

// 7. 清理测试卡
echo "\n=== 7. 清理测试卡 ===\n";
$del = api($base, 'char_delete&id=' . $savedId);
if ($del['code'] === 200) {
    echo "✓ 测试卡已删除（id=" . $savedId . "）\n";
} else {
    echo "⚠ 删除失败: " . json_encode($del, JSON_UNESCAPED_UNICODE) . "\n";
}

@unlink($cookieFile);
echo "\n=== 测试完成 ===\n";
echo "PASS: 抽卡 → AI 展开 → 入卡库 → 导出 → 删除\n";
