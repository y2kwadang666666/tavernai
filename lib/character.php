<?php
/**
 * SillyTavern V2 角色卡 导入 / 导出
 * 兼容：V2 {spec:"chara_card_v2", data:{...}} 与 V1 平铺 JSON
 */

// ================= 图片自动匹配 =================
/** 从媒体路径中取扩展名 */
function get_media_ext(string $path): string {
    if (!$path) return '';
    if (preg_match('/\.([a-zA-Z0-9_-]{2,15})(?:[?&]|$)/', $path, $m)) {
        return mb_strtolower($m[1] ?? '');
    }
    return '';
}

/** 从文件名取候选关键词：去掉扩展名后的 basename 全部分割（处理含空格/中文的文件名，取最后一个关键词） */
function char_name_key(string $charName): string {
    $s = trim((string)$charName);
    $s = str_replace(['：', ':', '。', '？', '？'], ' ', $s);
    $parts = preg_split('/[^a-zA-Z0-9_]+/', $s, -1, PREG_SPLIT_NO_EMPTY);
    $parts = array_filter($parts, 'strlen');
    if (!$parts) return $s;
    return mb_strtolower($parts[count($parts) - 1]);
}

/** 把角色名/卡片名规范化成可匹配的小写形式（去扩展名、压缩空白） */
function norm_image_name(string $s): string {
    $s = trim($s);
    $s = preg_replace('/\.[A-Za-z]{2,15}$/u', '', $s);
    $s = preg_replace('/\s+/u', ' ', $s);
    $s = trim($s, " \t\r\n\0\x0B/\\-_:");
    return mb_strtolower($s);
}

/** 从名字中拆出「足够长且有区分度」的 token：按非字母数字拆分，保留长度>=6
 *  且非纯数字的片段，并剔除常见通用词。>=6 保证该 token 是「专属词」
 *  （如 arlecchino/bakugokatsuki），可区分 damaria/damion 这类仅共享短子串的误匹配。 */
function core_tokens(string $s): array {
    static $stop = ['the', 'a', 'an', 'and', 'of', 'with', 'for', 'in', 'at', 'on', 'to', 'you', 'your', 'my', 'is', 'it', 'me', 'we', 'he', 'she', 'as', 'by', 'not', 'that', 'this', 'new', 'one', 'two', 'academy', 'captain', 'student', 'adventure'];
    $flat = preg_replace('/[^a-z0-9]/', ' ', mb_strtolower($s));
    $parts = preg_split('/\s+/', trim($flat), -1, PREG_SPLIT_NO_EMPTY);
    $out = [];
    foreach ($parts as $p) {
        if (strlen($p) < 6) continue;
        if (ctype_digit($p)) continue;
        if (in_array($p, $stop, true)) continue;
        if (!in_array($p, $out, true)) $out[] = $p;
    }
    return $out;
}

/** 读取角色卡 PNG/JSON 中嵌入的卡片 JSON（即导入时的权威 name 等字段） */
function read_source_card(array $row): ?array {
    $src = $row['source_card'] ?? '';
    if (!$src) return null;
    $src = str_replace('/', '\\', $src);
    if (!is_file($src)) return null;
    $ext = strtolower(pathinfo($src, PATHINFO_EXTENSION));
    if ($ext === 'png') {
        $j = card_from_png($src);
        return is_array($j) ? $j : null;
    }
    $j = json_decode((string)@file_get_contents($src), true);
    return is_array($j) ? $j : null;
}

/** 按角色名在候选目录里自动匹配图片：
   - 第 1 层（最权威）：角色卡内嵌 name（source_card 解析出的原始英文名）
     与目录内文件名做"全名规范化"比对——解决角色名被翻译成中文、
     而文件名仍为英文导致的失配。
   - 第 2 层：角色名关键词匹配（兼容无卡/无 source_card 的情形）。
   返回文件路径数组（绝对路径，最多 2 张：avatar + cover） */
function resolve_char_images(int $charId, int $uid, string $charName, array $roots): array {
    $db = db();
    // 当前角色的 avatar/cover + source_card
    $c = $db->prepare('SELECT avatar, cover, source_card FROM characters WHERE id = ? AND user_id = ?');
    $c->execute([$charId, $uid]);
    $row = $c->fetch() ?: [];
    // 只从候选目录中匹配出的真实文件取 avatar/cover；
    // 不再预填角色当前的 avatar/cover（它们可能指向已移走的旧目录，
    // 若预填会因 count>=2 提前 break 导致不重新匹配）
    $candidates = [];

    // 收集目录内全部图片文件（basename → 绝对路径）
    $files = [];
    foreach ($roots as $root) {
        if (!is_dir($root)) continue;
        foreach (scandir($root) ?: [] as $f) {
            if ($f === '.' || $f === '..') continue;
            $fp = $root . '/' . $f;
            if (!is_file($fp)) continue;
            $ext = get_media_ext($f);
            if ($ext === '') continue;
            $abs = realpath($fp);
            if ($abs && !in_array($abs, $files, true)) $files[] = $abs;
        }
    }

    // 收集匹配键（按优先级）：
    //   1) 卡片内嵌 name（导入时最权威的原始名）
    //   2) 旧 avatar/cover 路径的 basename（角色卡文件被移动/重命名后，
    //      旧路径的 basename 仍是源卡文件名，可据此在新目录定位）
    //   3) 角色名关键词（兜底，兼容无卡/无 source_card 的情形）
    $keys = [];
    $card = read_source_card($row);
    if ($card) {
        $cn = norm_image_name((string)($card['name'] ?? ''));
        if ($cn !== '') $keys[] = $cn;
    }
    foreach (array_filter([$row['avatar'] ?? '', $row['cover'] ?? '']) as $old) {
        $bn = norm_image_name(basename(str_replace('/', '\\', (string)$old)));
        if ($bn !== '') $keys[] = $bn;
    }
    $kn = norm_image_name(char_name_key($charName));
    if ($kn !== '' && !in_array($kn, $keys, true)) $keys[] = $kn;

    // 规范化后的文件名索引（basename -> realpath 列表）
    $idx = [];
    foreach ($files as $abs) {
        $bn = norm_image_name(basename($abs));
        if ($bn !== '') $idx[$bn][] = $abs;
    }

    // 对每个键做「精确全名」与「前缀」两轮匹配，直到凑满 2 张。
    // 前缀匹配要求键长>=4：短键（1~3 字符，如转译名残留的 k/da）若做前缀
    // 会误配到以相同 2~3 字母开头的无关文件（如 damaria/damion 均以前缀 da
    // 命中，造成 669 阿卡丽 被错配）。短键只做精确匹配，长键才启用前缀。
    foreach ($keys as $k) {
        if (count($candidates) >= 2) break;
        $minPrefix = mb_strlen($k) >= 4;               // 短键禁用前缀轮
        foreach ($idx as $bn => $list) {
            $hit = ($bn === $k);                       // 精确
            if (!$hit && $minPrefix && mb_strlen($bn) > mb_strlen($k) && strncmp($bn, $k, mb_strlen($k)) === 0) $hit = true; // 前缀（仅长键）
            if ($hit) {
                foreach ($list as $abs) {
                    if (!in_array($abs, $candidates, true)) {
                        $candidates[] = $abs;
                        if (count($candidates) >= 2) break 3;
                    }
                }
            }
        }
    }

    // 第 4 层兜底（可选，最保守）：仅在前两轮仍未凑满 2 张时启用。
    // 要求该键与新文件共享「同一个足够长的专属 token」（core_tokens 长度>=6、
    // 非纯数字、且非通用词）。>=6 字符的共享 token 是强信号（如 arlecchino、
    // bakugokatsuki），可区分 damaria/damion 这类仅共享短子串(aria/daria)的误匹配。
    // 默认开启；若某批角色因「新旧文件名 token 集合不相交」而大量漏配、且可接受
    // 少量同音节误配，可保留；若要求零误配，把下方开关改为 false 即退回
    // 「精确全名 + 前缀」两层（matched 数会略降，但保证零假匹配）。
    $tokenFallback = true;
    if ($tokenFallback) {
        foreach ($keys as $k) {
            if (count($candidates) >= 2) break;
            $kToks = core_tokens($k);
            if (!$kToks) continue;                    // 该键无 >=6 的专属 token，跳过
            foreach ($idx as $bn => $list) {
                $nToks = core_tokens($bn);
                $nSet = array_flip($nToks);
                $shared = 0;
                foreach ($kToks as $tk) { if (isset($nSet[$tk])) { $shared++; break; } }
                if ($shared >= 1) {
                    foreach ($list as $abs) {
                        if (!in_array($abs, $candidates, true)) {
                            $candidates[] = $abs;
                            if (count($candidates) >= 2) break 3;
                        }
                    }
                }
            }
        }
    }
    // 按修改时间降序排序（不存在的旧路径排末尾）
    usort($candidates, function ($a, $b) {
        $ma = @filemtime($a); $mb = @filemtime($b);
        if ($ma === false) $ma = 0;
        if ($mb === false) $mb = 0;
        return $mb - $ma;
    });
    return array_slice($candidates, 0, 2);
}

/** 给单个角色自动匹配图片，更新 avatar/cover，返回匹配数量 */
function char_auto_match_single(PDO $db, int $uid, int $charId, array $roots): array {
    $stmt = $db->prepare('SELECT id, name FROM characters WHERE id = ? AND user_id = ?');
    $stmt->execute([$charId, $uid]);
    $row = $stmt->fetch();
    if (!$row) return ['id' => $charId, 'name' => '', 'avatar' => '', 'cover' => '', 'matched' => 0];
    $images = resolve_char_images($charId, $uid, $row['name'], $roots);
    if (!$images) {
        return ['id' => $charId, 'name' => $row['name'], 'avatar' => '', 'cover' => '', 'matched' => 0];
    }
    $avatar = $images[0];
    $cover = count($images) > 1 ? $images[1] : $images[0];
    $db->prepare('UPDATE characters SET avatar = ?, cover = ? WHERE id = ? AND user_id = ?')
        ->execute([$avatar, $cover, $charId, $uid]);
    return ['id' => $charId, 'name' => $row['name'], 'avatar' => $avatar, 'cover' => $cover, 'matched' => 1];
}

/** 批量自动匹配：接受 id= 或 ids= 参数（逗号分隔），对每个角色尝试匹配 */
function char_auto_match(PDO $db, int $uid, array $ids): array {
    $roots = [];
    // 从 media_roots 设置中获取
    $settings = settings_all($uid);
    $mr = json_decode($settings['media_roots'] ?? '[]', true) ?: [];
    foreach ($mr as $r) {
        if (is_string($r) && trim($r) !== '') {
            $rp = realpath($r);
            if ($rp && is_dir($rp)) $roots[] = $rp;
        }
    }
    // 也加入 auto_image_dir 的第一个目录（如果配置了）
    $dirVal = $settings['auto_image_dir'] ?? '[]';
    $dirArr = json_decode($dirVal, true) ?: [];
    if (count($dirArr) > 0 && is_string($dirArr[0])) {
        $rp = realpath($dirArr[0]);
        if ($rp && is_dir($rp) && !in_array($rp, $roots, true)) $roots[] = $rp;
    }
    $results = [];
    foreach ($ids as $id) {
        $id = (int)$id;
        if (!$id) continue;
        $res = char_auto_match_single($db, $uid, $id, $roots);
        $results[] = $res;
    }
    $matchedCount = count(array_filter($results, fn($r) => $r['matched']));
    return ['matched' => $matchedCount, 'total' => count($results), 'results' => $results];
}
function card_from_png(string $file): ?array {
    $data = @file_get_contents($file);
    if ($data === false || substr($data, 0, 8) !== "\x89PNG\r\n\x1a\n") return null;
    $pos = 8;
    $len = strlen($data);
    $candidates = [];
    while ($pos + 12 <= $len) {
        $size = unpack('N', substr($data, $pos, 4))[1];
        $type = substr($data, $pos + 4, 4);
        if ($type === 'tEXt' || $type === 'zTXt') {
            $chunk = substr($data, $pos + 8, $size);
            $nul = strpos($chunk, "\0");
            if ($nul !== false) {
                $key = substr($chunk, 0, $nul);
                if ($key === 'chara' || $key === 'ccv3') {
                    $payload = substr($chunk, $nul + 1);
                    if ($type === 'zTXt') $payload = substr($payload, 1); // 去掉压缩方法字节
                    $raw = $type === 'zTXt' ? @gzuncompress($payload) : base64_decode($payload);
                    if ($type === 'tEXt') $raw = base64_decode($payload);
                    $j = json_decode((string)$raw, true);
                    if (is_array($j)) $candidates[$key] = $j;
                }
            }
        }
        if ($type === 'IEND') break;
        $pos += 12 + $size;
    }
    if (isset($candidates['ccv3'])) return $candidates['ccv3'];
    if (isset($candidates['chara'])) {
        $j = $candidates['chara'];
        return isset($j['data']) && is_array($j['data']) ? array_merge($j, $j['data']) : $j;
    }
    return null;
}

/** 将任意 ST 卡片 JSON 归一化为本地 character 行 */
function character_from_card(array $j): array {
    // V2: 数据在 data 下；V1 平铺
    if (isset($j['data']) && is_array($j['data'])) $j = array_merge($j, $j['data']);
    $alt = $j['alternate_greetings'] ?? [];
    if (!is_array($alt)) $alt = [];
    $tags = $j['tags'] ?? [];
    if (!is_array($tags)) $tags = $tags ? [$tags] : [];

    return [
        'name'            => trim((string)($j['name'] ?? '')),
        'description'     => (string)($j['description'] ?? ''),
        'personality'     => (string)($j['personality'] ?? ''),
        'scenario'        => (string)($j['scenario'] ?? ''),
        'first_message'   => (string)($j['first_mes'] ?? $j['first_message'] ?? ''),
        'alt_greetings'   => json_encode(array_values(array_filter($alt, 'is_string')), JSON_UNESCAPED_UNICODE),
        'example_dialogue'=> (string)($j['mes_example'] ?? $j['example_dialogue'] ?? ''),
        'system_prompt'   => (string)($j['system_prompt'] ?? ''),
        'post_history'    => (string)($j['post_history_instructions'] ?? ''),
        'creator_notes'   => mb_substr((string)($j['creator_notes'] ?? ''), 0, 60000),
        'tags'            => mb_substr(json_encode(array_values(array_filter($tags, 'is_string')), JSON_UNESCAPED_UNICODE) ?: '[]', 0, 60000),
    ];
}

/** 本地 character 行 → ST V2 导出 JSON */
function character_to_card(array $c): array {
    return [
        'spec' => 'chara_card_v2',
        'spec_version' => '2.0',
        'data' => [
            'name'                       => $c['name'],
            'description'                => $c['description'],
            'personality'                => $c['personality'],
            'scenario'                   => $c['scenario'],
            'first_mes'                  => $c['first_message'],
            'mes_example'                => $c['example_dialogue'],
            'creator_notes'              => $c['creator_notes'],
            'system_prompt'              => $c['system_prompt'],
            'post_history_instructions'  => $c['post_history'],
            'alternate_greetings'        => json_decode($c['alt_greetings'] ?: '[]', true) ?: [],
            'tags'                       => json_decode($c['tags'] ?: '[]', true) ?: [],
            'creator'                    => 'TavernAI local',
            'character_version'          => '1.0',
            'extensions'                 => new stdClass(),
        ],
    ];
}

/** 保存角色（插入或更新），返回完整行 */
function character_save(PDO $db, int $uid, array $data, ?int $id = null): array {
    $fields = ['name','description','personality','scenario','first_message','alt_greetings',
               'example_dialogue','system_prompt','post_history','creator_notes','tags','avatar','cover','intro','native_lang','source_card'];
    if ($id) {
        $sets = implode(', ', array_map(fn($f) => "$f = ?", $fields));
        $vals = [];
        foreach ($fields as $f) $vals[] = $data[$f] ?? '';
        $vals[] = $id; $vals[] = $uid;
        $db->prepare("UPDATE characters SET $sets, updated_at = NOW() WHERE id = ? AND user_id = ?")->execute($vals);
        return character_get($db, $uid, $id);
    }
    $cols = implode(', ', array_merge($fields, ['user_id', 'created_at', 'updated_at']));
    $ph   = implode(', ', array_fill(0, count($fields) + 1, '?')) . ', NOW(), NOW()';
    $vals = [];
    foreach ($fields as $f) $vals[] = $data[$f] ?? '';
    $vals[] = $uid;
    $db->prepare("INSERT INTO characters ($cols) VALUES ($ph)")->execute($vals);
    return character_get($db, $uid, (int)$db->lastInsertId());
}

function character_get(PDO $db, int $uid, int $id): ?array {
    $stmt = $db->prepare('SELECT * FROM characters WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $uid]);
    return $stmt->fetch() ?: null;
}

function character_list(PDO $db, int $uid): array {
    $stmt = $db->prepare('SELECT id, name, avatar, cover, intro, tags, favorite, creator_notes, created_at, updated_at FROM characters WHERE user_id = ? ORDER BY favorite DESC, updated_at DESC');
    $stmt->execute([$uid]);
    return $stmt->fetchAll();
}

/** 角色图库：批量插入图片 */
function character_add_images(PDO $db, int $charId, array $paths): void {
    $q = $db->prepare('SELECT COALESCE(MAX(sort), 0) FROM char_images WHERE character_id = ?');
    $q->execute([$charId]);
    $sort = (int)$q->fetchColumn();
    $stmt = $db->prepare('INSERT INTO char_images (character_id, path, sort, created_at) VALUES (?, ?, ?, NOW())');
    foreach ($paths as $p) $stmt->execute([$charId, $p, ++$sort]);
}

// ================= 语言检测与 AI 翻译 =================

/** 粗略语言检测：按 CJK 字符与拉丁字母占比返回 '中文' | 'English' | ''（空文本） */
function detect_lang(string $text): string {
    $text = trim($text);
    if ($text === '') return '';
    $cjk = 0;
    if (preg_match_all('/[\x{3040}-\x{30ff}\x{3400}-\x{4dbf}\x{4e00}-\x{9fff}\x{ac00}-\x{d7af}]/u', $text, $m)) $cjk = count($m[0]);
    $lat = 0;
    if (preg_match_all('/[A-Za-z]/', $text, $m2)) $lat = count($m2[0]);
    return $cjk >= $lat ? '中文' : 'English';
}

/**
 * 把用户填写的目标语言（名称或代码）归一化为 detect_lang() 的口径，仅用于「是否已翻译」比对。
 * 翻译提示词本身仍使用用户填写的原字符串，交给模型自行理解任意语言名/代码。
 * 例：ZH-CN / zh / zh-hans / 中文 / Chinese → '中文'；EN / en-us / English / 英语 → 'English'；
 *     其余（日本語 / français / …）原样返回，detect_lang 不会误判为已翻译。
 */
function normalize_lang(string $s): string {
    $s = trim($s);
    if ($s === '') return '';
    $low = strtolower($s);
    if (in_array($low, ['zh', 'zh-cn', 'zh-hans', 'zh-cn', 'cn', '中文', '简体中文', '汉语', 'chinese'], true)) return '中文';
    if (in_array($low, ['en', 'en-us', 'en-gb', 'english', '英语', '英文'], true)) return 'English';
    return $s;
}

/** 读取卡片翻译目标语言：优先独立的 translate_lang，回退旧行为 lang */
function translate_target(array $settings): string {
    $raw = trim((string)($settings['translate_lang'] ?? ''));
    if ($raw === '') $raw = trim((string)($settings['lang'] ?? '中文'));
    return $raw !== '' ? $raw : '中文';
}

/**
 * 用 AI 后端把一张卡的文本字段翻译成目标语言（$settings['translate_lang']，回退 lang）。
 * native_lang 非空视为「母语卡」直接跳过；翻译成功后 native_lang = 归一化后的目标语言，防止重复翻译。
 */
function character_translate(PDO $db, int $uid, int $charId, array $settings): array {
    $stmt = $db->prepare('SELECT * FROM characters WHERE id = ? AND user_id = ?');
    $stmt->execute([$charId, $uid]);
    $c = $stmt->fetch();
    if (!$c) throw new RuntimeException('角色不存在', 404);

    $target = translate_target($settings);          // 用户填写的原字符串，直接进提示词
    $targetKey = normalize_lang($target) ?: $target; // 归一化后的值，用于 native_lang 去重
    $nl = trim((string)($c['native_lang'] ?? ''));
    if ($nl !== '') return ['status' => 'skipped_native', 'name' => $c['name'], 'native_lang' => $nl];

    // 组装待翻译字段
    $alts = json_decode($c['alt_greetings'] ?? '[]', true);
    if (!is_array($alts)) $alts = [];
    $fields = [
        'name'            => (string)$c['name'],
        'description'     => (string)($c['description'] ?? ''),
        'personality'     => (string)($c['personality'] ?? ''),
        'scenario'        => (string)($c['scenario'] ?? ''),
        'first_message'   => (string)($c['first_message'] ?? ''),
        'example_dialogue'=> (string)($c['example_dialogue'] ?? ''),
        'creator_notes'   => (string)($c['creator_notes'] ?? ''),
        'alternate_greetings' => array_values(array_filter(array_map('strval', $alts), fn($s) => trim($s) !== '')),
    ];
    $toTranslate = array_filter($fields, fn($v) => is_string($v) ? trim($v) !== '' : count($v) > 0);
    if (!$toTranslate) return ['status' => 'skipped_empty', 'name' => $c['name']];

    $payload = json_encode($toTranslate, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $messages = [
        ['role' => 'system', 'content' =>
            "You are a professional translation engine for AI roleplay character cards.\n"
            . "Translate every value in the user's JSON into {$target}. Keep:\n"
            . "- placeholders like {{user}} / {{char}} unchanged\n"
            . "- proper nouns acceptable in the target language\n"
            . "- the roleplay tone, format markers (*actions*, quotes, markdown) and line breaks\n"
            . "- JSON structure identical: same keys, array lengths. No extra keys, no comments.\n"
            . "Output ONLY the translated JSON object, nothing else."],
        ['role' => 'user', 'content' => $payload],
    ];
    $cfg = $settings;
    $cfg['temperature'] = '0.2';
    $cfg['max_tokens']  = '8192';
    $raw = llm_stream($messages, $cfg);

    // 提取 JSON（容忍 ```json 围栏）
    $raw = trim($raw);
    if (preg_match('/```(?:json)?\s*(.+?)\s*```/s', $raw, $mm)) $raw = $mm[1];
    $s = strpos($raw, '{'); $e = strrpos($raw, '}');
    if ($s === false || $e === false || $e <= $s) throw new RuntimeException('AI 未返回有效 JSON');
    $out = json_decode(substr($raw, $s, $e - $s + 1), true);
    if (!is_array($out)) throw new RuntimeException('AI 返回的 JSON 解析失败');

    // 写回数据库（只写 AI 实际返回的字段）
    $map = ['name' => 'name', 'description' => 'description', 'personality' => 'personality',
            'scenario' => 'scenario', 'first_message' => 'first_message',
            'example_dialogue' => 'example_dialogue', 'creator_notes' => 'creator_notes'];
    $sets = []; $vals = [];
    foreach ($map as $jk => $col) {
        if (isset($out[$jk]) && is_string($out[$jk]) && trim($out[$jk]) !== '') { $sets[] = "$col = ?"; $vals[] = $out[$jk]; }
    }
    if (isset($out['alternate_greetings']) && is_array($out['alternate_greetings']) && $out['alternate_greetings']) {
        $sets[] = 'alt_greetings = ?';
        $vals[] = json_encode(array_values(array_map('strval', $out['alternate_greetings'])), JSON_UNESCAPED_UNICODE);
    }
    if (!$sets) throw new RuntimeException('AI 返回中不含任何可写入字段');
    $sets[] = 'native_lang = ?'; $vals[] = $targetKey;
    $vals[] = $charId; $vals[] = $uid;
    $db->prepare('UPDATE characters SET ' . implode(', ', $sets) . ', updated_at = NOW() WHERE id = ? AND user_id = ?')->execute($vals);
    return ['status' => 'ok', 'name' => $out['name'] ?? $c['name'], 'fields' => count($sets) - 1];
}

// ================= 缘定三生·命定抽卡生成器 =================

/**
 * 从 LLM 原始输出中提取并解析 JSON 对象（容忍 ```json 围栏 + 首尾大括号 + 尾逗号）。
 * 用途：character_generate 分 2 次调 LLM，每次返回的原始文本都用本函数提取 JSON。
 */
function extractJson(string $raw): array {
    $raw = trim($raw);
    // 1. 去掉 markdown 围栏
    if (preg_match('/```(?:json)?\s*(.+?)\s*```/s', $raw, $mm)) $raw = $mm[1];
    // 2. 找第一个 { 和最后一个 }
    $s = strpos($raw, '{'); $e = strrpos($raw, '}');
    if ($s === false || $e === false || $e <= $s) throw new RuntimeException('AI 未返回有效 JSON（找不到大括号）');
    $jsonStr = substr($raw, $s, $e - $s + 1);
    // 3. 尝试解析
    $out = json_decode($jsonStr, true);
    if (!is_array($out)) {
        // 4. 容错：去尾逗号
        $fixed = preg_replace('/,\s*([}\]])/', '$1', $jsonStr);
        $out = json_decode($fixed, true);
        if (!is_array($out)) throw new RuntimeException('AI 返回的 JSON 解析失败（容错后仍失败）');
    }
    return $out;
}
/**
 * 根据随机种子（花色×数字）调用本地 LLM 展开成完整角色卡。
 *
 * 用途：「缘定三生」抽卡功能的后端生成引擎。用户点「抽一缘」→ 前端随机抽一个
 * 花色（8 选 1）+ 数字（1~99999）→ 调本函数 → 本地 LLM 按种子展开成一张
 * 全新原创角色卡（name/description/personality/scenario/first_message/
 * example_dialogue/creator_notes/alternate_greetings）→ 返回卡对象（先不写库，
 * 等用户点「收下」才调 character_save 落库）。
 *
 * 实现原理（照 character_translate:395 范式）：
 * 1. 读 settings_all($uid) 拿 LLM 配置（api_base/model/backend，用户日常聊天/翻译用同一个）
 * 2. 组 prompt：system 强制「只输出 ST V2 JSON」+ user 给种子（花色名/符号/数字/剧情提示）
 * 3. llm_stream 非流式调本地模型（llama.cpp/Ollama/vLLM 全支持）
 * 4. 容错解析 JSON（容忍 ```json 围栏 + 首尾大括号提取）
 * 5. 校验字段（name/description 必填，其余可选）
 * 6. 返回卡对象（含 seed 元数据：suit/symbol/number，供牌面渲染 + 落库时存 extra）
 *
 * 关联模块：
 * - 种子池：data/seed_packs/suits.json（8 花色 + 数字范围 + 剧情提示）
 * - LLM 调用：lib/llm.php:211 llm_stream()
 * - 落库：lib/character.php:315 character_save()（用户点「收下」才调）
 * - 导出：lib/character.php:291 character_to_card()（导出 ST V2 JSON）
 * - 牌面渲染：assets/app.js「缘定三生」组件（花色符号 + 数字 + 角色信息）
 *
 * 不碰：世界书链路（prompt.php:14/99）、3896 现有角色库、现有 prompt 组装
 * 铁律：生成走真实本地模型（非 mock），小模型 Q4 友好（非流式 + 强制 JSON）
 */
function character_generate(PDO $db, int $uid, array $seed, array $settings): array {
    $suit = $seed['suit'] ?? null;
    $number = (int)($seed['number'] ?? 0);
    if (!$suit || $number < 1) throw new RuntimeException('种子参数无效', 400);

    // 从种子池读花色详情
    $suitsPath = dirname(__DIR__) . '/data/seed_packs/suits.json';
    if (!is_file($suitsPath)) throw new RuntimeException('种子池不存在', 500);
    $suitsData = json_decode((string)file_get_contents($suitsPath), true);
    if (!is_array($suitsData) || empty($suitsData['suits'])) throw new RuntimeException('种子池格式错误', 500);
    $suitObj = null;
    foreach ($suitsData['suits'] as $s) {
        if ($s['id'] === $suit) { $suitObj = $s; break; }
    }
    if (!$suitObj) throw new RuntimeException('花色不存在', 400);

    // 分 2 次调 LLM（适配 4B 小模型：每次只生成 3 字段，降低输出复杂度）
    // 第 1 次：核心 3 字段（name/description/personality）
    // 第 2 次：扩展 3 字段（scenario/first_message/example_dialogue），带第 1 次上下文
    $seedHint = $suitObj['hint'] ?? '';
    $cfg = $settings;
    $cfg['temperature'] = '0.9'; // 高随机性，每次展开不同
    $cfg['max_tokens']  = '4096';

    // ===== 第 1 次调用：核心字段 =====
    $messages1 = [
        ['role' => 'system', 'content' =>
            "你是角色扮演角色卡生成器。根据种子生成一个原创角色，只输出 JSON。\n"
            . "JSON 格式（必须包含这 3 个字段）:\n"
            . "{\n"
            . "  \"name\": \"角色名(2-12字)\",\n"
            . "  \"description\": \"身份外貌背景(100-300字)\",\n"
            . "  \"personality\": \"性格说话风格(50-200字)\"\n"
            . "}\n"
            . "规则: 只输出 JSON，以{开头以}结尾，不要任何其它文字。语言: 中文。"],
        ['role' => 'user', 'content' =>
            "种子: " . $suitObj['name'] . "（" . $seedHint . "）, 数字=" . $number . "\n"
            . "生成一个独特的角色，只输出 JSON。"],
    ];
    $raw1 = llm_chat_nonstream($messages1, $cfg);
    $out1 = extractJson($raw1);
    if (empty($out1['name']) || empty($out1['description'])) throw new RuntimeException('AI 第 1 次调用返回缺少 name 或 description');

    // ===== 第 2 次调用：扩展字段（带第 1 次上下文）=====
    $ctx = "角色名: " . $out1['name'] . "\n描述: " . $out1['description'] . "\n性格: " . $out1['personality'];
    $messages2 = [
        ['role' => 'system', 'content' =>
            "你是角色扮演角色卡生成器。根据已有角色信息，补充生成以下 3 个字段，只输出 JSON。\n"
            . "JSON 格式（必须包含这 3 个字段）:\n"
            . "{\n"
            . "  \"scenario\": \"故事背景世界观(50-150字)\",\n"
            . "  \"first_message\": \"开场白含动作描写*...*(50-300字)\",\n"
            . "  \"example_dialogue\": \"示例对话含{{user}}/{{char}}占位符(100-400字)\"\n"
            . "}\n"
            . "规则: 只输出 JSON，以{开头以}结尾，不要任何其它文字。语言: 中文。"],
        ['role' => 'user', 'content' =>
            "已有角色:\n" . $ctx . "\n\n"
            . "种子: " . $suitObj['name'] . "（" . $seedHint . "）, 数字=" . $number . "\n"
            . "请补充 scenario、first_message、example_dialogue 三个字段，只输出 JSON。"],
    ];
    $raw2 = llm_chat_nonstream($messages2, $cfg);
    $out2 = extractJson($raw2);

    // 合并两次结果
    $out = array_merge($out1, $out2);

    // 校验必填字段
    if (empty($out['name']) || empty($out['description'])) throw new RuntimeException('AI 返回缺少 name 或 description');

    // 返回卡对象（先不写库，等用户点「收下」才 character_save）
    $card = [
        'name'            => (string)$out['name'],
        'description'     => (string)($out['description'] ?? ''),
        'personality'     => (string)($out['personality'] ?? ''),
        'scenario'        => (string)($out['scenario'] ?? ''),
        'first_message'   => (string)($out['first_message'] ?? ''),
        'example_dialogue'=> (string)($out['example_dialogue'] ?? ''),
        'creator_notes'   => (string)($out['creator_notes'] ?? ''),
        'alternate_greetings' => array_values(array_filter(array_map('strval', $out['alternate_greetings'] ?? []), fn($s) => trim($s) !== '')),
        'seed'            => [
            'suit'   => $suitObj['id'],
            'symbol' => $suitObj['symbol'],
            'name'   => $suitObj['name'],
            'color'  => $suitObj['color'],
            'number' => $number,
        ],
    ];
    return $card;
}

// ================= 世界书（魔法书）导入 =================
/**
 * 解析世界书文件 → 归一化 entries 数组。
 *
 * 用途：把外部世界书（SillyTavern 世界书 / 本系统导出 / 简易 CSV）导入为本系统
 * worldinfo 表的 entries 结构。导入后的世界书由 prompt_worldinfo()（lib/prompt.php:14）
 * 在对话时扫描关键词/常驻位注入 [Lore] 提示词，是"魔法书"生效的唯一链路。
 *
 * 支持的输入（$text 为文件原始文本，$ext 为扩展名小写）：
 *   1. SillyTavern 世界书（.json / .wld）——标准格式，条目位于 data.entries：
 *        { "name": "书名", "entries": [
 *            { "key": "关键词1, 关键词2", "content": "注入内容",
 *              "constant": false, "enabled": true, "order": 0 } ] }
 *      字段映射（兼容 ST 多版本命名）：
 *        keys   <- key / keys / keywords        （字符串"逗号分隔"或数组均可）
 *        content<- content / content / comment  （注入正文，缺失则跳过该条）
 *        constant<- constant（true 时无需关键词常驻注入）
 *        enabled <- enabled（缺省 true）
 *      兼容两种包裹：顶层直接 {entries:[]}，或 {data:{entries:[]}}。
 *   2. 本系统导出格式——{entries: [{keys:[...], content, constant, enabled}]}
 *      （keys 已是数组，直接透传）。
 *   3. 简易 CSV（.csv，无表头）——每行: 关键词(逗号分隔,可空) <TAB> 注入内容
 *      用制表符分隔以避免与关键词内部的逗号冲突。
 *
 * 返回：[title, entries]
 *   title   : 书名（ST 取 name；CSV 默认 "导入世界书"）
 *   entries : [{keys:[...], content:string, constant:bool, enabled:bool}]
 *   entries 中 content 为空的条目被剔除（无内容的世界书条目无意义）。
 * 关联：写入由 api.php 的 wi_import 调 worldinfo_insert() 完成（本文件下方）。
 * 不可破坏：本函数只读解析、不改任何已有表结构；prompt_worldinfo() 对 entries 的
 *   消费口径（keys 数组 / content / constant / enabled）与本函数输出完全一致。
 */
function worldinfo_from_text(string $text, string $ext): array {
    $title = '导入世界书';
    $entries = [];

    if ($ext === 'csv') {
        // 简易 CSV：每行 "关键词<TAB>内容"，关键词逗号分隔、可空
        foreach (preg_split('/\r?\n/', $text) as $line) {
            $line = trim($line);
            if ($line === '') continue;
            $pos = strpos($line, "\t");
            $keysStr = $pos !== false ? substr($line, 0, $pos) : '';
            $content = $pos !== false ? substr($line, $pos + 1) : $line;
            $content = trim($content);
            if ($content === '') continue;
            $keys = array_values(array_filter(array_map('trim', explode(',', $keysStr)), fn($s) => $s !== ''));
            $entries[] = ['keys' => $keys, 'content' => $content,
                          'constant' => $keys === [] ? true : false, 'enabled' => true];
        }
        return [$title, $entries];
    }

    // .json / .wld / 其它：按 JSON 解析
    $j = json_decode($text, true);
    if (!is_array($j)) throw new RuntimeException('解析失败：不是有效的 JSON 世界书', 400);

    // 兼容包裹层：{data:{...}} / 顶层平铺
    if (isset($j['data']) && is_array($j['data'])) $j = array_merge($j, $j['data']);
    $title = trim((string)($j['name'] ?? $j['title'] ?? $title));
    if ($title === '') $title = '导入世界书';

    $rawEntries = $j['entries'] ?? [];
    if (!is_array($rawEntries)) $rawEntries = [];
    foreach ($rawEntries as $e) {
        if (!is_array($e)) continue;
        // keys：兼容 string("a, b") / array / 别名 key|keys|keywords
        $keysRaw = $e['keys'] ?? $e['key'] ?? $e['keywords'] ?? [];
        if (is_string($keysRaw)) {
            $keys = array_filter(array_map('trim', explode(',', $keysRaw)), fn($s) => $s !== '');
        } else {
            $keys = array_values(array_filter(array_map('strval', is_array($keysRaw) ? $keysRaw : [$keysRaw]),
                                              fn($s) => trim($s) !== ''));
        }
        // content：兼容 content / comment 别名
        $content = trim((string)($e['content'] ?? $e['comment'] ?? ''));
        if ($content === '') continue; // 无内容条目无意义，剔除
        $entries[] = [
            'keys'     => array_values($keys),
            'content'  => $content,
            'constant' => !empty($e['constant']),
            'enabled'  => empty($e['enabled']) ? false : true,
        ];
    }
    return [$title, $entries];
}

/** 写入 worldinfo 行（导入/共用），返回完整行 */
function worldinfo_insert(PDO $db, int $uid, string $title, array $entries, ?int $charId = null, int $enabled = 1): array {
    $db->prepare('INSERT INTO worldinfo (user_id, character_id, title, entries, enabled, created_at)
                  VALUES (?, ?, ?, ?, ?, NOW())')
        ->execute([$uid, $charId, $title,
            json_encode(array_values($entries), JSON_UNESCAPED_UNICODE), $enabled]);
    $stmt = $db->prepare('SELECT * FROM worldinfo WHERE id = ?');
    $stmt->execute([(int)$db->lastInsertId()]);
    $row = $stmt->fetch();
    return $row ?: ['id' => (int)$db->lastInsertId(), 'title' => $title];
}
