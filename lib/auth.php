<?php
/** 认证与会话 */

function auth_current_user(): ?array {
    if (empty($_SESSION['uid'])) return null;
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['uid']]);
    $u = $stmt->fetch();
    return $u ?: null;
}

function auth_login(string $username, string $password): ?array {
    $stmt = db()->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $u = $stmt->fetch();
    if ($u && password_verify($password, $u['password_hash'])) {
        $_SESSION['uid'] = (int)$u['id'];
        return $u;
    }
    return null;
}

function auth_register(string $username, string $password): array {
    if (mb_strlen($username) < 2 || mb_strlen($password) < 4) {
        json_exit(['error' => '用户名至少2字符，密码至少4字符'], 400);
    }
    $stmt = db()->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute([$username]);
    if ($stmt->fetch()) json_exit(['error' => '用户名已存在'], 400);
    $stmt = db()->prepare('INSERT INTO users (username, password_hash, created_at) VALUES (?, ?, NOW())');
    $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
    $_SESSION['uid'] = (int)db()->lastInsertId();
    return auth_current_user();
}

/** 出厂默认设置（唯一权威来源，供 settings_all 与 settings_defaults 复用） */
function settings_defaults(): array {
    return [
        'backend'       => 'openai',          // openai=OpenAI兼容(llama.cpp/OpenRouter等) | ollama=Ollama原生
        'api_base'      => 'http://127.0.0.1:8080',
        'api_key'       => '',
        'model'         => '',
        'temperature'   => '0.7',             // 角色扮演稳定值：0.7 兼顾创造与抗复读
        'repeat_penalty'=> '1.12',            // 重复惩罚：抑制复读循环（1.0=关闭；1.05~1.2 常用）
        'repeat_last_n' => '1024',            // 惩罚回顾窗口：长回复需覆盖足够长度
        'top_k'         => '40',              // 截断长尾采样（经典值）
        'top_p'         => '0.92',            // 核采样：与 top_k 配合更稳
        'min_p'         => '0.05',            // 最小概率阈值（过滤低概率候选）
        'no_min_p'      => '0',               // 1=不发送 min_p（vLLM 投机解码不支持该参数时用）
        'max_tokens'    => '2048',            // 单次回复上限：默认放开，保证写完一个完整过程
        'max_context'   => '131072',          // 上下文预算：256K 模型默认 128K（留回复余量），基本不裁剪
        'auto_summary'  => '1',               // 默认开启：滚动摘要兜底长期记忆
        'summary_every' => '16',
        'group_turn'    => 'roundrobin',      // roundrobin | random
        'theme'         => 'tavern',          // 场景主题：tavern|bedroom|hotel|office|forest|city
        'bg_custom'     => '',                // 自定义背景图（覆盖主题场景）
        'media_roots'   => '[]',              // 允许图片代理读取的导入根目录（JSON 数组）
        'auto_image_dir'=> '[]',             // 默认图片目录（JSON 数组，取第一个），用于角色头像/封面自动匹配
        'lang'          => '中文',            // 默认输出语言：注入所有对话/摘要/记忆
        'translate_lang'=> 'ZH-CN',           // 卡片翻译目标语言：任意语言名或代码（如 ZH-CN / English / 日本語 / français）
        'font_size'     => '16',              // 聊天正文字号 px（12-26）
    ];
}

/** 按用户读取全部设置（key=>value），合并默认值 */
function settings_all(int $uid): array {
    $defaults = settings_defaults();
    $stmt = db()->prepare('SELECT skey, sval FROM settings WHERE user_id = ?');
    $stmt->execute([$uid]);
    foreach ($stmt->fetchAll() as $r) $defaults[$r['skey']] = $r['sval'];
    return $defaults;
}

function settings_save(int $uid, array $kv): void {
    $stmt = db()->prepare('INSERT INTO settings (user_id, skey, sval) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE sval = VALUES(sval)');
    foreach ($kv as $k => $v) {
        if (!is_string($k) || strlen($k) > 60) continue;
        $stmt->execute([$uid, $k, (string)$v]);
    }
}
