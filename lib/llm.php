<?php
/**
 * LLM 对接层
 * 支持：
 *  - openai  : OpenAI 兼容 chat/completions（llama.cpp server、OpenRouter、OpenAI、vLLM 等，均含 /v1）
 *  - ollama  : Ollama 原生 /api/chat（NDJSON 流）
 * 统一流式输出，通过回调逐 delta 推送。
 */

/** 规范化 base URL：去掉尾部斜杠 */
function llm_base(string $base): string {
    return rtrim(trim($base), '/');
}

function llm_chat_url(array $cfg): string {
    $base = llm_base($cfg['api_base']);
    if ($cfg['backend'] === 'ollama') {
        return $base . '/api/chat';
    }
    // OpenAI 兼容：base 已含 /v1 则直接拼，否则自动补 /v1
    if (preg_match('#/v1$#', $base)) return $base . '/chat/completions';
    return $base . '/v1/chat/completions';
}

/**
 * 探测后端类型与能力（自动，无需用户手动配置）
 * 通过 /v1/models（OpenAI 兼容）或 /api/tags（Ollama）的元数据识别：
 *   - vllm          : owned_by=vllm（含投机解码时不支持 min_p / logit_bias）
 *   - llamacpp      : owned_by=llama.cpp
 *   - ollama        : Ollama 原生 /api/tags
 *   - openai        : 其它 OpenAI 兼容（OpenAI/OpenRouter 等）
 * 返回：type / max_model_len / speculative / model_ids / raw_owner
 */
function llm_detect(array $cfg): array {
    static $cache = [];
    $base = llm_base($cfg['api_base']);
    $key  = ($cfg['backend'] ?? '') . '|' . $base . '|' . ($cfg['model'] ?? '');
    if (isset($cache[$key])) return $cache[$key];

    $res = [
        'type' => 'openai', 'max_model_len' => 0, 'speculative' => false,
        'model_ids' => [], 'raw_owner' => '', 'reachable' => false,
    ];
    $headers = [];
    if (($cfg['backend'] ?? '') !== 'ollama' && !empty($cfg['api_key'])) {
        $headers[] = 'Authorization: Bearer ' . $cfg['api_key'];
    }
    if (($cfg['backend'] ?? '') === 'ollama') {
        $url = $base . '/api/tags';
    } else {
        $url = preg_match('#/v1$#', $base) ? $base . '/models' : $base . '/v1/models';
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6,
        CURLOPT_HTTPHEADER => $headers,
        // 绕过系统代理：国内环境 http_proxy 会把 127.0.0.1 请求也代理出去导致探测失败
        CURLOPT_PROXY => '',
        CURLOPT_NOPROXY => '*',
    ]);
    $raw = curl_exec($ch);
    curl_close($ch);
    if (!is_string($raw) || $raw === '') return $cache[$key] = $res;
    $j = json_decode($raw, true);
    if (!is_array($j)) return $cache[$key] = $res;
    $res['reachable'] = true;

    if (($cfg['backend'] ?? '') === 'ollama' || isset($j['models'])) {
        $res['type'] = 'ollama';
        foreach (($j['models'] ?? []) as $m) {
            $res['model_ids'][] = $m['name'] ?? '';
        }
        return $cache[$key] = $res;
    }
    foreach (($j['data'] ?? []) as $m) {
        $id = $m['id'] ?? '';
        if ($id !== '') $res['model_ids'][] = $id;
        $owner = strtolower((string)($m['owned_by'] ?? ''));
        $mml   = (int)($m['max_model_len'] ?? 0);
        if ($mml > 0) $res['max_model_len'] = max($res['max_model_len'], $mml);
        // 只取与当前配置模型匹配的那条的 owner，避免多模型混淆
        if ($id !== '' && $id === ($cfg['model'] ?? '')) $res['raw_owner'] = $owner;
        elseif ($res['raw_owner'] === '') $res['raw_owner'] = $owner;
    }
    $owner = $res['raw_owner'];
    if ($owner === 'vllm') {
        $res['type'] = 'vllm';
    } elseif (strpos($owner, 'llama.cpp') !== false || strpos($owner, 'llamacpp') !== false) {
        $res['type'] = 'llamacpp';
    }
    // 投机解码探测：模型 id / root 路径含 MTP/draft/spec 特征
    $probe = strtolower(implode(' ', array_merge($res['model_ids'], [$cfg['model'] ?? ''])));
    if (preg_match('#(mtp|draft|speculative|spec-dec)#', $probe)) $res['speculative'] = true;
    return $cache[$key] = $res;
}

/** 该后端是否接受 min_p 参数（vLLM 投机解码明确不接受） */
function llm_accepts_min_p(array $cfg): bool {
    $detect = llm_detect($cfg);
    if ($detect['type'] === 'vllm' && $detect['speculative']) return false;
    if ($detect['type'] === 'vllm') {
        // 非投机解码的 vLLM 也常见不接受 min_p，保守起见同样跳过
        return false;
    }
    // 手动开关作为最终覆盖（向后兼容）
    if (!empty($cfg['no_min_p']) && (string)$cfg['no_min_p'] === '1') return false;
    return true;
}

/** 获取模型列表（用于设置页下拉；附带后端探测信息） */
function llm_models(array $cfg): array {
    $base = llm_base($cfg['api_base']);
    $headers = [];
    if ($cfg['backend'] !== 'ollama' && $cfg['api_key'] !== '') {
        $headers[] = 'Authorization: Bearer ' . $cfg['api_key'];
    }
    $url = $cfg['backend'] === 'ollama' ? $base . '/api/tags' : $base . '/models';
    if (!preg_match('#/v1$#', $base) && $cfg['backend'] !== 'ollama') {
        $url = $base . '/v1/models';
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    $body = curl_exec($ch);
    $err  = curl_error($ch);
    curl_close($ch);
    if ($body === false) json_exit(['error' => '无法连接后端: ' . $err], 502);
    $j = json_decode($body, true);
    $list = [];
    if ($cfg['backend'] === 'ollama' && isset($j['models'])) {
        foreach ($j['models'] as $m) $list[] = $m['name'];
    } elseif (isset($j['data'])) {
        foreach ($j['data'] as $m) $list[] = $m['id'];
    }
    $detect = llm_detect($cfg);
    return [
        'models'  => $list,
        'detect'  => [
            'type'           => $detect['type'],
            'speculative'    => $detect['speculative'],
            'max_model_len'  => $detect['max_model_len'],
            'accepts_min_p'  => llm_accepts_min_p($cfg),
            'reachable'      => $detect['reachable'],
        ],
    ];
}

/** 粗估 token 数：中文约 1 字/token，英文约 4 字符/token，留 10% 余量 */
function llm_estimate_tokens(string $s): int {
    $cjk = preg_match_all('/[\x{4e00}-\x{9fff}]/u', $s);
    $other = mb_strlen($s) - $cjk;
    return (int)(($cjk + $other / 3.5) * 1.1);
}

/**
 * 上下文预算保护：探测到后端 max_model_len 时，若输入超限则自动裁剪历史。
 * 保留 system 消息 + 最近的对话（从后往前丢弃旧消息），为回答预留 max_tokens 预算。
 * 返回 [messages, truncated, dropped]。
 */
function llm_fit_context(array $messages, array $cfg): array {
    $detect = llm_detect($cfg);
    $limit = (int)($detect['max_model_len'] ?? 0);
    if ($limit <= 0) return [$messages, false, 0];
    $reserve = (int)($cfg['max_tokens'] ?? 2048) + 256; // 给回答留空间
    $budget = $limit - $reserve;
    if ($budget < 512) $budget = (int)($limit * 0.8);

    $total = 0;
    foreach ($messages as $m) $total += llm_estimate_tokens((string)($m['content'] ?? ''));
    if ($total <= $budget) return [$messages, false, 0];

    // 分离 system 与对话；system 全保留（角色卡/提示词），裁剪对话历史
    $sys = []; $conv = [];
    foreach ($messages as $m) {
        if (($m['role'] ?? '') === 'system') $sys[] = $m; else $conv[] = $m;
    }
    $sysTokens = 0;
    foreach ($sys as $m) $sysTokens += llm_estimate_tokens((string)($m['content'] ?? ''));

    // system 本身就超限：截断最后一条 system（通常是角色卡），保留开头人格设定
    if ($sysTokens >= $budget) {
        $keep = (int)($budget * 0.9);
        $last = count($sys) - 1;
        if ($last >= 0) {
            $txt = (string)($sys[$last]['content'] ?? '');
            $sys[$last]['content'] = mb_substr($txt, 0, $keep) . "\n\n[...角色卡因上下文限制已自动截断...]";
            $sysTokens = $keep + 20;
        }
        return [$sys, true, count($conv)];
    }

    $kept = []; $used = $sysTokens;
    for ($i = count($conv) - 1; $i >= 0; $i--) {
        $t = llm_estimate_tokens((string)($conv[$i]['content'] ?? ''));
        if ($used + $t > $budget) break;
        $used += $t;
        array_unshift($kept, $conv[$i]);
    }
    $dropped = count($conv) - count($kept);
    return [array_merge($sys, $kept), $dropped > 0, $dropped];
}

/**
 * 流式对话。$messages 为 OpenAI 格式 [{role, content, name?}]
 * $onDelta(string $delta) 回调逐段推送；返回完整文本。
 * $cfg 可含 backend / api_base / api_key / model / temperature / max_tokens
 */
function llm_stream(array $messages, array $cfg, ?callable $onDelta = null): string {
    $isOllama = ($cfg['backend'] === 'ollama');
    $url = llm_chat_url($cfg);
    // 自动上下文裁剪：后端声明 max_model_len 且输入超限时生效
    [$messages, $wasTrimmed, $dropped] = llm_fit_context($messages, $cfg);
    if ($wasTrimmed && $onDelta) {
        $onDelta('[提示：上下文超过后端 ' . (llm_detect($cfg)['max_model_len'] ?: '模型') .
                 ' token 上限，已自动裁剪 ' . $dropped . ' 条历史消息]' . "\n\n");
    }

    if ($isOllama) {
        $body = [
            'model'    => $cfg['model'],
            'messages' => $messages,
            'stream'   => true,
            'options'  => [
                'temperature'    => (float)($cfg['temperature'] ?? 0.8),
                'num_predict'    => (int)($cfg['max_tokens'] ?? 512),
                'repeat_penalty' => (float)($cfg['repeat_penalty'] ?? 1.1),
                'repeat_last_n'  => (int)($cfg['repeat_last_n'] ?? 512),
                'top_k'          => (int)($cfg['top_k'] ?? 40),
                'top_p'          => (float)($cfg['top_p'] ?? 0.95),
                'min_p'          => (float)($cfg['min_p'] ?? 0.05),
            ],
        ];
    } else {
        $body = [
            'model'       => $cfg['model'],
            'messages'    => $messages,
            'temperature'    => (float)($cfg['temperature'] ?? 0.8),
            'max_tokens'     => (int)($cfg['max_tokens'] ?? 512),
            'repeat_penalty' => (float)($cfg['repeat_penalty'] ?? 1.1),
            'repeat_last_n'  => (int)($cfg['repeat_last_n'] ?? 512),
            'top_k'          => (int)($cfg['top_k'] ?? 40),
            'top_p'          => (float)($cfg['top_p'] ?? 0.95),
            'stream'         => true,
        ];
        // 自动探测后端：vLLM（尤其投机解码）不接受 min_p/logit_bias，自动跳过；
        // 手动 no_min_p=1 仍可作为兜底覆盖。对 llama.cpp/Ollama 无影响。
        if (llm_accepts_min_p($cfg)) {
            $body['min_p'] = (float)($cfg['min_p'] ?? 0.05);
        }
    }

    $headers = ['Content-Type: application/json', 'Accept: text/event-stream'];
    if (!$isOllama && $cfg['api_key'] !== '') {
        $headers[] = 'Authorization: Bearer ' . $cfg['api_key'];
    }

    $full = '';
    $buf  = '';
    $httpCode = 0;
    $errBuf = '';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 0,           // 流式不限时
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_PROXY          => '',          // 本地服务不走系统代理
        CURLOPT_NOPROXY        => '*',
        CURLOPT_WRITEFUNCTION  => function ($ch, $data) use (&$buf, &$full, &$errBuf, &$httpCode, $isOllama, $onDelta) {
            $httpCode = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $buf .= $data;
            while (($nl = strpos($buf, "\n")) !== false) {
                $line = trim(substr($buf, 0, $nl));
                $buf  = substr($buf, $nl + 1);
                if ($line === '' || $line === ': ping') continue;

                if ($isOllama) {
                    $j = json_decode($line, true);
                    if (!is_array($j)) continue;
                    if (isset($j['error'])) { $errBuf .= $j['error']; return -1; }
                    $delta = $j['message']['content'] ?? '';
                    if (($j['done'] ?? false) && $delta === '') return strlen($data);
                } else {
                    if (strpos($line, 'data:') !== 0) continue;
                    $payload = trim(substr($line, 5));
                    if ($payload === '[DONE]') return strlen($data);
                    $j = json_decode($payload, true);
                    if (!is_array($j)) continue;
                    if (isset($j['error'])) { $errBuf .= json_encode($j['error'], JSON_UNESCAPED_UNICODE); return -1; }
                    $delta = $j['choices'][0]['delta']['content'] ?? ($j['choices'][0]['text'] ?? '');
                }
                if ($delta !== '') {
                    $full .= $delta;
                    if ($onDelta) { $onDelta($delta); if (connection_aborted()) return -1; }
                }
            }
            return strlen($data);
        },
    ]);
    curl_exec($ch);
    if (curl_errno($ch) && $full === '') {
        $err = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('连接 AI 后端失败: ' . $err);
    }
    curl_close($ch);

    if ($httpCode >= 400 || $errBuf !== '') {
        $detail = $errBuf !== '' ? $errBuf : "HTTP {$httpCode}";
        throw new RuntimeException('AI 后端返回错误: ' . $detail);
    }
    return $full;
}

/**
 * Non-streaming chat (stream: false) — returns the complete JSON response.
 * For scenarios that need a full JSON body (e.g. character_generate).
 * Unlike llm_stream, does not walk NDJSON/SSE frames.
 */
function llm_chat_nonstream(array $messages, array $cfg): string {
    $isOllama = ($cfg['backend'] === 'ollama');
    $url = llm_chat_url($cfg);
    [$messages, ,] = llm_fit_context($messages, $cfg);

    if ($isOllama) {
        $body = [
            'model'    => $cfg['model'],
            'messages' => $messages,
            'stream'   => false,
            'options'  => [
                'temperature' => (float)($cfg['temperature'] ?? 0.8),
                'num_predict' => (int)($cfg['max_tokens'] ?? 512),
            ],
        ];
    } else {
        $body = [
            'model'       => $cfg['model'],
            'messages'    => $messages,
            'temperature' => (float)($cfg['temperature'] ?? 0.8),
            'max_tokens'  => (int)($cfg['max_tokens'] ?? 512),
            'stream'      => false,
        ];
    }

    $headers = ['Content-Type: application/json'];
    if (!$isOllama && $cfg['api_key'] !== '') {
        $headers[] = 'Authorization: Bearer ' . $cfg['api_key'];
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        CURLOPT_TIMEOUT        => 300,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    $resp = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($curlErr !== '') {
        throw new RuntimeException('连接 AI 后端失败: ' . $curlErr);
    }
    if ($httpCode >= 400) {
        throw new RuntimeException('AI 后端返回错误: HTTP ' . $httpCode . ' ' . $resp);
    }

    $j = json_decode($resp, true);
    if (!is_array($j)) {
        throw new RuntimeException('AI 响应解析失败: ' . mb_substr($resp, 0, 200));
    }

    if ($isOllama) {
        $content = $j['message']['content'] ?? '';
    } else {
        $content = $j['choices'][0]['message']['content'] ?? ($j['choices'][0]['text'] ?? '');
    }

    return $content;
}
