<?php
/**
 * 提示词组装：角色卡 + 世界书 + Persona + 摘要 + 历史 → OpenAI messages
 */

/** 替换 {{char}} / {{user}} 宏 */
function prompt_macros(string $text, string $charName, string $userName): string {
    $text = str_replace(['{{char}}', '{{Char}}'], $charName, $text);
    $text = str_replace(['{{user}}', '{{User}}'], $userName, $text);
    return $text;
}

/** 世界书匹配：扫描最近消息文本，命中关键词或 constant 的条目被注入 */
function prompt_worldinfo(PDO $db, int $uid, array $charIds, string $scanText): array {
    $in = implode(',', array_fill(0, count($charIds), '?'));
    $params = array_merge([$uid], $charIds);
    $sql = "SELECT * FROM worldinfo WHERE user_id = ? AND enabled = 1
            AND (character_id IS NULL OR character_id IN ($in))";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $hit = [];
    $scanLower = mb_strtolower(mb_substr($scanText, -6000));
    foreach ($stmt->fetchAll() as $book) {
        $entries = json_decode($book['entries'] ?: '[]', true) ?: [];
        foreach ($entries as $e) {
            if (empty($e['enabled']) && empty($e['constant'])) continue;
            if (!empty($e['constant'])) { $hit[] = $e['content']; continue; }
            $keys = $e['keys'] ?? [];
            foreach ($keys as $k) {
                if ($k === '' ) continue;
                $hay = !empty($e['caseSensitive']) ? $scanText : $scanLower;
                $needle = !empty($e['caseSensitive']) ? $k : mb_strtolower($k);
                if (mb_strpos($hay, $needle) !== false) { $hit[] = $e['content']; break; }
            }
        }
    }
    return array_values(array_unique($hit));
}

/** 估算 token 数（中英文混合粗估） */
function prompt_tokens(string $s): int {
    $cjk = preg_match_all('/[\x{4e00}-\x{9fff}]/u', $s);
    $rest = mb_strlen($s) - $cjk;
    return (int)($cjk * 1.2 + $rest / 4);
}

/**
 * 组装完整对话消息
 * $history: 数据库消息行 [{role, name, content}]
 * $chars: id => character 行（单聊只含一个；群聊含全部成员）
 * $speakerCharId: 本次生成所扮演的角色（群聊时）
 */
function prompt_build(array $char, array $chars, array $user, array $chat, array $history,
                      array $settings, array $wiHits, ?array $speakerChar = null, array $memories = []): array {
    $charName = $char['name'];
    $userName = ($user['persona_name'] ?? '') !== '' ? $user['persona_name'] : 'User';
    $isGroup  = !empty($chat['is_group']);

    // 统一空值兜底（DB 列可能为 NULL）
    foreach (['description','personality','scenario','first_message','example_dialogue',
              'system_prompt','post_history','avatar','cover','intro'] as $k) {
        $char[$k] = $char[$k] ?? '';
    }
    foreach ($chars as $cid => $c) {
        foreach (['description','personality','scenario','system_prompt','post_history','avatar'] as $k) {
            $chars[$cid][$k] = $c[$k] ?? '';
        }
    }
    $chat['summary'] = $chat['summary'] ?? '';
    $user['persona_desc'] = $user['persona_desc'] ?? '';

    $sys = [];

    // ---- 角色卡 system ----
    if ($isGroup) {
        $block = "This is a group roleplay chat with multiple characters. The user is {$userName}.\n";
        foreach ($chars as $c) {
            $block .= "\n### Character: {$c['name']}\n";
            if ($c['description'])   $block .= $c['description'] . "\n";
            if ($c['personality'])   $block .= 'Personality: ' . $c['personality'] . "\n";
            if ($c['scenario'])      $block .= 'Scenario: ' . $c['scenario'] . "\n";
        }
        $sp = $speakerChar['name'] ?? $charName;
        $block .= "\nIMPORTANT: Reply ONLY as \"{$sp}\" this turn. Speak in first person as {$sp}. Do not speak for other characters or the user.";
        $sys[] = $block;
    } else {
        if ($char['system_prompt'] !== '') {
            $sys[] = prompt_macros($char['system_prompt'], $charName, $userName);
        } else {
            $b = "You are \"{$charName}\" in an immersive roleplay. Stay in character at all times.";
            if ($char['description']) $b .= "\n\n" . $char['description'];
            if ($char['personality']) $b .= "\n\nPersonality: " . $char['personality'];
            if ($char['scenario'])    $b .= "\n\nScenario: " . $char['scenario'];
            $sys[] = prompt_macros($b, $charName, $userName);
        }
    }

    // ---- 世界书 ----
    foreach ($wiHits as $w) $sys[] = "[Lore] " . prompt_macros($w, $charName, $userName);

    // ---- 用户 Persona ----
    if ($user['persona_desc'] !== '') {
        $sys[] = "[{$userName}'s persona] " . prompt_macros($user['persona_desc'], $charName, $userName);
    }

    // ---- 长期记忆：滚动摘要 ----
    if ($chat['summary'] !== '') {
        $sys[] = "[Summary of earlier events] " . prompt_macros($chat['summary'], $charName, $userName);
    }

    // ---- 长期记忆：关键事实清单（聊久不忘的兜底；仅作背景，不得凌驾最新剧情） ----
    if ($memories) {
        $mlist = implode("\n", array_map(fn($m) => '- ' . prompt_macros($m, $charName, $userName), $memories));
        $sys[] = "[Key memories / established facts]\n以下是此前剧情中已确立的事实（人物关系、事件、约定、设定）。"
               . "请在扮演中自然延续这些事实；但如果与最新对话冲突，**以最新对话为准**（用户可能有意修改剧情）。"
               . "不要在回复中复述本清单。\n" . $mlist;
    }

    // ---- 剧情引导权：始终属于用户最新消息 ----
    $lang = trim($settings['lang'] ?? '') ?: '中文';
    $sys[] = "[Language] 无论角色卡或历史消息使用何种语言，你的所有回复（对话、旁白、动作描写）必须始终使用 {$lang} 输出；专有名词可保留原文。";
    $sys[] = "[Roleplay note] 用户随时可能通过新消息引导或改变剧情走向，请始终以最新对话为准；"
           . "摘要与记忆仅作背景参考。保持沉浸式扮演，不要跳出角色总结或解释上述设定。"
           . "回复请充分展开：用多个自然段进行叙事，包含动作、神态、环境与心理描写。"
           . "重要：在一次回复中把当前这个动作/场景/过程完整写完，从起因写到结果，"
           . "不要中途切断、不要分次挤牙膏式输出；完成后可停在一个自然的互动点，等待用户回应。"
           . "不要过早收尾或替用户做决定。";

    // ---- 示例对话 ----
    if (!$isGroup && $char['example_dialogue'] !== '') {
        $sys[] = "[Example dialogue for style reference (do not repeat verbatim)]\n"
               . prompt_macros($char['example_dialogue'], $charName, $userName);
    }

    $messages = [['role' => 'system', 'content' => implode("\n\n", $sys)]];

    // ---- 历史（按 token 预算从后往前裁剪） ----
    $budget = (int)($settings['max_context'] ?? 4096);
    $budget -= prompt_tokens($messages[0]['content']);
    $picked = [];
    $used = 0;
    for ($i = count($history) - 1; $i >= 0; $i--) {
        $m = $history[$i];
        $t = prompt_tokens($m['content']) + 8;
        if ($used + $t > $budget && $picked) break;
        array_unshift($picked, $m);
        $used += $t;
    }

    foreach ($picked as $m) {
        $content = prompt_macros($m['content'], $charName, $userName);
        if ($isGroup && $m['role'] !== 'user') $content = ($m['name'] ?: '') . ': ' . $content;
        $msg = ['role' => $m['role'] === 'assistant' ? 'assistant' : 'user', 'content' => $content];
        if ($isGroup && $m['role'] !== 'user') $msg['name'] = preg_replace('/\s+/', '_', $m['name'] ?: 'char');
        if ($isGroup && $m['role'] === 'user' && $userName !== 'User') $msg['name'] = preg_replace('/\s+/', '_', $userName);
        $messages[] = $msg;
    }

    // ---- Post-history / 语言要求：附加到最后一条 user 消息尾部 ----
    // （llama.cpp 的 Jinja 模板不允许历史之后出现 system 消息，会 500；
    //   附加到末条 user 消息是等效的高权重注入方式）
    $tail = [];
    if (!$isGroup && $char['post_history'] !== '') {
        $tail[] = prompt_macros($char['post_history'], $charName, $userName);
    }
    $lang2 = trim($settings['lang'] ?? '') ?: '中文';
    $tail[] = "[System note] 不管上一条消息使用什么语言，你本轮回复必须 100% 使用 " . $lang2 . "（" . strtoupper($lang2) . " ONLY）。";
    $lastIdx = count($messages) - 1;
    if ($lastIdx >= 0 && $messages[$lastIdx]['role'] === 'user') {
        $messages[$lastIdx]['content'] .= "\n\n" . implode("\n\n", $tail);
    } else {
        $messages[] = ['role' => 'user', 'content' => implode("\n\n", $tail)];
    }

    return $messages;
}

/** 摘要生成提示词 */
function prompt_summary(array $chat, array $history, string $userName, string $lang = '中文'): array {
    $text = '';
    foreach ($history as $m) {
        $who = $m['role'] === 'user' ? $userName : ($m['name'] ?: 'AI');
        $text .= $who . ': ' . mb_substr($m['content'], 0, 800) . "\n";
    }
    $prev = $chat['summary'] !== '' ? "已有摘要（请在其上继续补充更新）：\n" . $chat['summary'] . "\n\n" : '';
    $sys = "You are a story summarizer. Summarize the roleplay conversation below into concise plot notes in {$lang} (300字以内)，保留关键事件、人物关系、重要伏笔。只输出摘要正文。";
    return [
        ['role' => 'system', 'content' => $sys],
        ['role' => 'user', 'content' => $prev . "对话内容：\n" . mb_substr($text, -12000)],
    ];
}
