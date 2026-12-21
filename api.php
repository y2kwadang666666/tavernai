<?php
/**
 * TavernAI API 单入口（REST + SSE）
 * 所有请求: api.php?action=<name>
 */
session_start();
require __DIR__ . '/config.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/llm.php';
require __DIR__ . '/lib/prompt.php';
require __DIR__ . '/lib/character.php';

if (!is_dir(UPLOAD_DIR)) @mkdir(UPLOAD_DIR, 0777, true);

$action = $_GET['action'] ?? ($_POST['action'] ?? '');
$public = ['login', 'register', 'me'];
if (!in_array($action, $public, true)) {
    if (!auth_current_user()) json_exit(['error' => '未登录或会话已过期'], 401);
}
$user = auth_current_user();
$uid  = $user ? (int)$user['id'] : 0;

switch ($action) {

// ================= 认证 =================
case 'me':
    json_exit(['user' => $user ? [
        'id' => (int)$user['id'], 'username' => $user['username'],
        'persona_name' => $user['persona_name'], 'persona_desc' => $user['persona_desc'],
    ] : null]);
    // no break

case 'login': {
    $b = read_json_body();
    $u = auth_login(trim($b['username'] ?? ''), (string)($b['password'] ?? ''));
    if (!$u) json_exit(['error' => '用户名或密码错误'], 401);
    json_exit(['user' => ['id' => (int)$u['id'], 'username' => $u['username'],
        'persona_name' => $u['persona_name'], 'persona_desc' => $u['persona_desc']]]);
    // no break
}

case 'register': {
    $b = read_json_body();
    $u = auth_register(trim($b['username'] ?? ''), (string)($b['password'] ?? ''));
    json_exit(['user' => ['id' => (int)$u['id'], 'username' => $u['username'],
        'persona_name' => '', 'persona_desc' => '']]);
    // no break
}

case 'logout':
    session_destroy();
    json_exit(['ok' => true]);
    // no break

case 'persona_save': {
    $b = read_json_body();
    db()->prepare('UPDATE users SET persona_name = ?, persona_desc = ? WHERE id = ?')
        ->execute([trim($b['persona_name'] ?? ''), (string)($b['persona_desc'] ?? ''), $uid]);
    json_exit(['ok' => true]);
    // no break
}

case 'password_change': {
    $b = read_json_body();
    $old = (string)($b['old_password'] ?? '');
    $new = (string)($b['new_password'] ?? '');
    if (mb_strlen($new) < 4) json_exit(['error' => '新密码至少 4 个字符'], 400);
    if (!password_verify($old, $user['password_hash'])) json_exit(['error' => '当前密码错误'], 400);
    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
    json_exit(['ok' => true]);
    // no break
}

// ================= 设置 =================
case 'settings_get':
    json_exit(['settings' => settings_all($uid)]);
    // no break

case 'settings_save':
    settings_save($uid, read_json_body());
    json_exit(['settings' => settings_all($uid)]);
    // no break

case 'settings_defaults':
    json_exit(['defaults' => settings_defaults()]);
    // no break

case 'models':
    json_exit(llm_models(settings_all($uid)));
    // no break

// ================= 角色卡 =================
case 'char_list':
    json_exit(['characters' => character_list(db(), $uid)]);
    // no break

case 'char_get': {
    $c = character_get(db(), $uid, (int)($_GET['id'] ?? 0));
    if (!$c) json_exit(['error' => '角色不存在'], 404);
    json_exit(['character' => $c]);
    // no break
}

case 'char_save': {
    $b = read_json_body();
    $id = isset($b['id']) ? (int)$b['id'] : null;
    if (trim($b['name'] ?? '') === '') json_exit(['error' => '角色名不能为空'], 400);
    $c = character_save(db(), $uid, $b, $id);
    json_exit(['character' => $c]);
    // no break
}

case 'char_delete':
    db()->prepare('DELETE FROM characters WHERE id = ? AND user_id = ?')
        ->execute([(int)($_GET['id'] ?? 0), $uid]);
    json_exit(['ok' => true]);
    // no break

case 'char_batch_delete': {
    $ids = explode(',', $_GET['ids'] ?? '');
    $ids = array_filter(array_map('intval', $ids));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare("DELETE FROM characters WHERE id IN ($placeholders) AND user_id = ?");
    $params = array_merge($ids, [$uid]);
    $stmt->execute($params);
    json_exit(['deleted' => count($ids), 'ok' => true]);
    // no break
}

case 'char_lang_report': {
    // 统计各卡内容语言，供批量翻译使用（目标语言独立于聊天默认语言）
    $settings = settings_all($uid);
    $target = translate_target($settings);              // 用户填写的原字符串
    $targetKey = normalize_lang($target) ?: $target;    // 归一化后仅用于比对
    $stmt = db()->prepare('SELECT id, name, native_lang, description, first_message FROM characters WHERE user_id = ?');
    $stmt->execute([$uid]);
    $rows = $stmt->fetchAll();
    $pending = []; $already = 0; $native = 0; $empty = 0;
    foreach ($rows as $r) {
        $sample = trim((string)($r['description'] ?? '') . "\n" . (string)($r['first_message'] ?? ''));
        if ($sample === '') { $empty++; continue; }
        $nl = trim((string)($r['native_lang'] ?? ''));
        if ($nl !== '' && normalize_lang($nl) === $targetKey) { $native++; continue; } // 已是目标语言的母语卡，跳过
        if (detect_lang($sample) === $targetKey) { $already++; continue; }
        $pending[] = ['id' => (int)$r['id'], 'name' => $r['name'], 'from' => detect_lang($sample)];
    }
    json_exit(['target' => $target, 'targetKey' => $targetKey, 'total' => count($rows), 'pending' => $pending,
               'already' => $already, 'native' => $native, 'empty' => $empty]);
    // no break
}

case 'char_translate': {
    $settings = settings_all($uid);
    if ($settings['model'] === '') json_exit(['error' => '请先在设置中配置模型'], 400);
    set_time_limit(0);
    try {
        json_exit(character_translate(db(), $uid, (int)($_GET['id'] ?? 0), $settings));
    } catch (RuntimeException $e) {
        json_exit(['error' => $e->getMessage()], $e->getCode() >= 400 ? $e->getCode() : 500);
    }
    // no break
}

// ================= Fate Three-Lives (card draw) =================
case 'fate_generate': {
    // Roll a random seed (suit + number), then expand it into a character card
    $settings = settings_all($uid);
    if ($settings['model'] === '') json_exit(['error' => '请先在设置中配置模型'], 400);
    set_time_limit(0);
    try {
        $seed = ['suit' => (string)($_GET['suit'] ?? ''), 'number' => (int)($_GET['number'] ?? 0)];
        if (!$seed['suit']) {
            // Client did not pass a seed: roll one server-side
            $suitsPath = __DIR__ . '/data/seed_packs/suits.json';
            $suitsData = json_decode((string)file_get_contents($suitsPath), true);
            $suits = $suitsData['suits'] ?? [];
            if (!$suits) throw new RuntimeException('种子池为空', 500);
            $seed['suit'] = $suits[array_rand($suits)]['id'];
        }
        if ($seed['number'] < 1) {
            $seed['number'] = random_int(1, 99999);
        }
        $card = character_generate(db(), $uid, $seed, $settings);
        json_exit(['card' => $card]);
    } catch (RuntimeException $e) {
        json_exit(['error' => $e->getMessage()], $e->getCode() >= 400 ? $e->getCode() : 500);
    }
    // no break
}

case 'char_fav': {
    $id = (int)($_GET['id'] ?? 0);
    db()->prepare('UPDATE characters SET favorite = 1 - favorite WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
    json_exit(['ok' => true]);
    // no break
}

case 'char_auto_match': {
    $b = read_json_body();
    if (isset($b['ids'])) {
        $ids = json_decode($b['ids'], true) ?: [];
    } else {
        $ids = explode(',', $_GET['ids'] ?? '');
    }
    $ids = array_filter(array_map('intval', $ids));
    if (!$ids) {
        $b2 = read_json_body();
        $ids = json_decode($b2['ids'] ?? '', true) ?: [];
        $ids = array_filter(array_map('intval', $ids));
    }
    $result = char_auto_match(db(), $uid, $ids);
    json_exit($result);
    // no break
}

case 'char_import': {
    // 支持 .json 文本 或 .png 内嵌卡（自动把图片存为头像+封面）
    $avatarPath = '';
    if (!empty($_FILES['file']['tmp_name'])) {
        $ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
        if ($ext === 'png') {
            $j = card_from_png($_FILES['file']['tmp_name']);
            $name = 'card_' . time() . '_' . bin2hex(random_bytes(4)) . '.png';
            if (!is_dir(UPLOAD_DIR)) @mkdir(UPLOAD_DIR, 0777, true);
            if (move_uploaded_file($_FILES['file']['tmp_name'], UPLOAD_DIR . '/' . $name)) {
                $avatarPath = 'uploads/' . $name;
            }
        } else {
            $text = file_get_contents($_FILES['file']['tmp_name']);
            $j = json_decode($text, true);
        }
    } else {
        $text = $_POST['json'] ?? (read_json_body()['json'] ?? '');
        $j = json_decode($text, true);
    }
    if (!is_array($j)) json_exit(['error' => '解析失败：不是有效的 SillyTavern 卡片（JSON 或 PNG）'], 400);
    $data = character_from_card($j);
    if ($data['name'] === '') json_exit(['error' => '卡片缺少 name 字段'], 400);
    $data['avatar'] = $avatarPath;
    if ($avatarPath) $data['cover'] = $avatarPath;
    $c = character_save(db(), $uid, $data, null);
    json_exit(['character' => $c]);
    // no break
}

case 'char_export': {
    $c = character_get(db(), $uid, (int)($_GET['id'] ?? 0));
    if (!$c) json_exit(['error' => '角色不存在'], 404);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . rawurlencode($c['name']) . '.json"');
    echo json_encode(character_to_card($c), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
    // no break
}

case 'upload_avatar': {
    if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) json_exit(['error' => '上传失败'], 400);
    $ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'])) json_exit(['error' => '仅支持图片格式'], 400);
    $name = 'av_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    move_uploaded_file($_FILES['file']['tmp_name'], UPLOAD_DIR . '/' . $name);
    json_exit(['path' => 'uploads/' . $name]);
    // no break
}

// ================= 会话 =================
case 'chat_list': {
    $stmt = db()->prepare(
        "SELECT c.*, ch.name AS char_name, ch.avatar AS char_avatar
         FROM chats c LEFT JOIN characters ch ON ch.id = c.character_id
         WHERE c.user_id = ? ORDER BY c.updated_at DESC");
    $stmt->execute([$uid]);
    json_exit(['chats' => $stmt->fetchAll()]);
    // no break
}

case 'chat_create': {
    $b = read_json_body();
    $isGroup = !empty($b['is_group']);
    $members = array_map('intval', $b['members'] ?? []);
    $charId = (int)($b['character_id'] ?? 0);
    if (!$isGroup && !$charId) json_exit(['error' => '缺少 character_id'], 400);
    if ($isGroup && count($members) < 2) json_exit(['error' => '群聊至少选择2个角色'], 400);
    // 校验角色归属
    foreach ($members as $mid) {
        if ($mid && !character_get(db(), $uid, $mid)) json_exit(['error' => '角色不存在'], 400);
    }
    if ($charId && !character_get(db(), $uid, $charId)) json_exit(['error' => '角色不存在'], 400);
    $stmt = db()->prepare('INSERT INTO chats (user_id, character_id, title, is_group, members, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, NOW(), NOW())');
    $title = $isGroup ? '群聊 ' . date('m-d H:i') : '';
    $stmt->execute([$uid, $isGroup ? null : $charId, $title, $isGroup ? 1 : 0,
        json_encode($isGroup ? $members : [$charId], JSON_UNESCAPED_UNICODE)]);
    $chatId = (int)db()->lastInsertId();

    // 插入开场白（单聊取 first_message；群聊取第一个角色的）
    $starterId = $isGroup ? $members[0] : $charId;
    $starter = character_get(db(), $uid, $starterId);
    if ($starter && $starter['first_message'] !== '') {
        db()->prepare('INSERT INTO messages (chat_id, role, name, content, swipes, created_at) VALUES (?, ?, ?, ?, ?, NOW())')
            ->execute([$chatId, 'assistant', $starter['name'], $starter['first_message'],
                json_encode([$starter['first_message']], JSON_UNESCAPED_UNICODE)]);
    }
    json_exit(['chat_id' => $chatId]);
    // no break
}

case 'chat_get': {
    $chatId = (int)($_GET['id'] ?? 0);
    $stmt = db()->prepare('SELECT * FROM chats WHERE id = ? AND user_id = ?');
    $stmt->execute([$chatId, $uid]);
    $chat = $stmt->fetch();
    if (!$chat) json_exit(['error' => '会话不存在'], 404);
    $stmt = db()->prepare('SELECT * FROM messages WHERE chat_id = ? ORDER BY id ASC');
    $stmt->execute([$chatId]);
    $msgs = $stmt->fetchAll();
    // 成员角色信息
    $members = json_decode($chat['members'] ?: '[]', true) ?: [];
    $chars = [];
    foreach ($members as $mid) {
        $c = character_get(db(), $uid, (int)$mid);
        if ($c) $chars[$mid] = ['id' => (int)$c['id'], 'name' => $c['name'], 'avatar' => $c['avatar'],
                                 'description' => $c['description'], 'personality' => $c['personality'],
                                 'scenario' => $c['scenario'], 'system_prompt' => $c['system_prompt'],
                                 'post_history' => $c['post_history'], 'example_dialogue' => $c['example_dialogue']];
    }
    $chat['members_parsed'] = $members;
    $chat['chars'] = array_values($chars);
    json_exit(['chat' => $chat, 'messages' => $msgs]);
    // no break
}

case 'chat_rename': {
    $b = read_json_body();
    db()->prepare('UPDATE chats SET title = ? WHERE id = ? AND user_id = ?')
        ->execute([trim($b['title'] ?? ''), (int)($b['id'] ?? 0), $uid]);
    json_exit(['ok' => true]);
    // no break
}

case 'chat_delete':
    $id = (int)($_GET['id'] ?? 0);
    db()->prepare('SELECT id FROM chats WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
    db()->prepare('DELETE FROM messages WHERE chat_id = ?')->execute([$id]);
    db()->prepare('DELETE FROM chats WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
    json_exit(['ok' => true]);
    // no break

// ================= 消息 =================
case 'msg_edit': {
    $b = read_json_body();
    $stmt = db()->prepare('SELECT m.*, c.user_id FROM messages m JOIN chats c ON c.id = m.chat_id WHERE m.id = ?');
    $stmt->execute([(int)($b['id'] ?? 0)]);
    $m = $stmt->fetch();
    if (!$m || (int)$m['user_id'] !== $uid) json_exit(['error' => '消息不存在'], 404);
    db()->prepare('UPDATE messages SET content = ? WHERE id = ?')->execute([(string)($b['content'] ?? ''), $m['id']]);
    // 同步 swipes 当前位
    $sw = json_decode($m['swipes'] ?: '[]', true) ?: [];
    if ($sw && isset($sw[$m['swipe_id']])) $sw[$m['swipe_id']] = $b['content'];
    db()->prepare('UPDATE messages SET swipes = ? WHERE id = ?')->execute([json_encode($sw, JSON_UNESCAPED_UNICODE), $m['id']]);
    json_exit(['ok' => true]);
    // no break
}

// 编辑消息并截断其后所有消息，供前端随后调用 chat_regenerate 重新生成
case 'msg_rewrite': {
    $b = read_json_body();
    $stmt = db()->prepare('SELECT m.*, c.user_id FROM messages m JOIN chats c ON c.id = m.chat_id WHERE m.id = ?');
    $stmt->execute([(int)($b['id'] ?? 0)]);
    $m = $stmt->fetch();
    if (!$m || (int)$m['user_id'] !== $uid) json_exit(['error' => '消息不存在'], 404);
    $content = (string)($b['content'] ?? '');
    if (trim($content) === '') json_exit(['error' => '消息内容不能为空'], 400);
    // 保存编辑
    db()->prepare('UPDATE messages SET content = ? WHERE id = ?')->execute([$content, $m['id']]);
    $sw = json_decode($m['swipes'] ?: '[]', true) ?: [];
    if ($sw && isset($sw[$m['swipe_id']])) $sw[$m['swipe_id']] = $content;
    db()->prepare('UPDATE messages SET swipes = ? WHERE id = ?')->execute([json_encode($sw, JSON_UNESCAPED_UNICODE), $m['id']]);
    // 截断该消息之后的所有消息（重新生成从这里开始）
    db()->prepare('DELETE FROM messages WHERE chat_id = ? AND id > ?')->execute([$m['chat_id'], $m['id']]);
    json_exit(['ok' => true, 'deleted_after' => true]);
    // no break
}

case 'msg_delete': {
    $id = (int)($_GET['id'] ?? 0);
    $stmt = db()->prepare('SELECT m.*, c.user_id FROM messages m JOIN chats c ON c.id = m.chat_id WHERE m.id = ?');
    $stmt->execute([$id]);
    $m = $stmt->fetch();
    if (!$m || (int)$m['user_id'] !== $uid) json_exit(['error' => '消息不存在'], 404);
    db()->prepare('DELETE FROM messages WHERE id = ?')->execute([$id]);
    json_exit(['ok' => true]);
    // no break
}

case 'msg_swipe': {
    $b = read_json_body();
    $stmt = db()->prepare('SELECT m.*, c.user_id FROM messages m JOIN chats c ON c.id = m.chat_id WHERE m.id = ?');
    $stmt->execute([(int)($b['id'] ?? 0)]);
    $m = $stmt->fetch();
    if (!$m || (int)$m['user_id'] !== $uid) json_exit(['error' => '消息不存在'], 404);
    $sw = json_decode($m['swipes'] ?: '[]', true) ?: [$m['content']];
    $n = count($sw);
    $dir = (int)($b['dir'] ?? 1);
    $newIdx = (($m['swipe_id'] + $dir) % $n + $n) % $n;
    db()->prepare('UPDATE messages SET swipe_id = ?, content = ? WHERE id = ?')
        ->execute([$newIdx, $sw[$newIdx], $m['id']]);
    json_exit(['swipe_id' => $newIdx, 'count' => $n, 'content' => $sw[$newIdx]]);
    // no break
}

case 'upload_bg': {
    if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) json_exit(['error' => '上传失败'], 400);
    $ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp'])) json_exit(['error' => '仅支持图片格式'], 400);
    $name = 'bg_' . time() . '.' . $ext;
    move_uploaded_file($_FILES['file']['tmp_name'], UPLOAD_DIR . '/' . $name);
    settings_save($uid, ['bg_custom' => 'uploads/' . $name]);
    json_exit(['path' => 'uploads/' . $name]);
    // no break
}

case 'media': {
    // 图片代理：允许 uploads/ 与已登记的导入根目录（media_roots）
    $p = $_GET['p'] ?? '';
    $real = realpath($p);
    $roots = [realpath(UPLOAD_DIR)];
    $mr = json_decode(settings_all($uid)['media_roots'] ?? '[]', true);
    // 兼容历史脏数据：media_roots 曾被双重编码（JSON 字符串套 JSON 数组），需再解一层
    if (is_string($mr)) $mr = json_decode($mr, true);
    if (!is_array($mr)) $mr = [];
    foreach ($mr as $r) { $rr = realpath($r); if ($rr) $roots[] = $rr; }
    $allowed = false;
    if ($real) foreach ($roots as $root) {
        if ($root && strpos($real, $root) === 0) { $allowed = true; break; }
    }
    $ext = strtolower(pathinfo($real ?: '', PATHINFO_EXTENSION));
    if (!$allowed || !in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'])) {
        // 文件不存在或不在允许目录 → 返回 SVG 占位图（而非 403 纯文本），
        // 浏览器 <img> 能正常渲染，避免断图图标
        if ($real === false || !$allowed) {
            header('Content-Type: image/svg+xml');
            header('Cache-Control: public, max-age=3600');
            echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120">'
                .'<rect width="120" height="120" rx="8" fill="#2b211a"/>'
                .'<circle cx="60" cy="46" r="18" fill="#d4a24e" opacity=".35"/>'
                .'<path d="M30 96 Q30 72 60 72 Q90 72 90 96" fill="#d4a24e" opacity=".22"/>'
                .'<text x="60" y="112" text-anchor="middle" font-size="11" fill="#d4a24e" opacity=".7" font-family="sans-serif">无图</text>'
                .'</svg>';
            exit;
        }
        http_response_code(403); exit('forbidden');
    }
    header('Content-Type: image/' . ($ext === 'jpg' ? 'jpeg' : $ext));
    header('Cache-Control: public, max-age=86400');
    readfile($real);
    exit;
    // no break
}

// ================= 世界书 =================
case 'wi_list': {
    $stmt = db()->prepare('SELECT * FROM worldinfo WHERE user_id = ? ORDER BY id DESC');
    $stmt->execute([$uid]);
    json_exit(['books' => $stmt->fetchAll()]);
    // no break
}

case 'wi_save': {
    $b = read_json_body();
    $id = isset($b['id']) ? (int)$b['id'] : null;
    $title = trim($b['title'] ?? '') ?: '未命名世界书';
    $charId = !empty($b['character_id']) ? (int)$b['character_id'] : null;
    $enabled = !empty($b['enabled']) ? 1 : 0;
    // entries 前端可能传 JSON 字符串或 array，统一成 array 再编码
    $raw = $b['entries'] ?? [];
    if (is_string($raw)) {
        $decoded = json_decode($raw, true);
        $raw = is_array($decoded) ? $decoded : [];
    }
    if (!is_array($raw)) { $raw = []; }
    $entries = json_encode(array_values($raw), JSON_UNESCAPED_UNICODE);
    if ($id) {
        db()->prepare('UPDATE worldinfo SET title = ?, character_id = ?, enabled = ?, entries = ? WHERE id = ? AND user_id = ?')
            ->execute([$title, $charId, $enabled, $entries, $id, $uid]);
    } else {
        db()->prepare('INSERT INTO worldinfo (user_id, character_id, title, entries, enabled, created_at) VALUES (?, ?, ?, ?, ?, NOW())')
            ->execute([$uid, $charId, $title, $entries, $enabled]);
    }
    json_exit(['ok' => true]);
    // no break
}

case 'wi_delete':
    db()->prepare('DELETE FROM worldinfo WHERE id = ? AND user_id = ?')
        ->execute([(int)($_GET['id'] ?? 0), $uid]);
    json_exit(['ok' => true]);
    // no break

// 导入世界书（魔法书）：支持 .json / .wld（SillyTavern 格式）与 .csv（关键词<TAB>内容）
case 'wi_import': {
    // 文件来源：multipart 上传 或 原始文本字段
    $text = '';
    $ext = '';
    $name = '';
    if (!empty($_FILES['file']['tmp_name'])) {
        $name = $_FILES['file']['name'];
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $text = file_get_contents($_FILES['file']['tmp_name']);
    } else {
        $b = read_json_body();
        $text = (string)($b['content'] ?? '');
        $name = (string)($b['name'] ?? '');
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    }
    if ($text === '') json_exit(['error' => '未收到文件内容'], 400);
    if (!in_array($ext, ['json', 'wld', 'csv'], true) && $ext !== '') {
        json_exit(['error' => '仅支持 .json / .wld / .csv 世界书文件'], 400);
    }
    $charId = !empty($_GET['character_id']) ? (int)$_GET['character_id']
             : (!empty($_POST['character_id']) ? (int)$_POST['character_id'] : null);
    // 校验角色归属（Fail-Closed：指定了角色但非本人所有则拒绝）
    if ($charId && !character_get(db(), $uid, $charId)) json_exit(['error' => '角色不存在'], 404);
    try {
        [$title, $entries] = worldinfo_from_text($text, $ext);
    } catch (RuntimeException $e) {
        json_exit(['error' => $e->getMessage()], $e->getCode());
    }
    if (!$entries) json_exit(['error' => '该世界书没有可导入的条目（缺少有效 content）'], 400);
    $row = worldinfo_insert(db(), $uid, $title, $entries, $charId, 1);
    json_exit(['ok' => true, 'book' => [
        'id' => (int)$row['id'], 'title' => $row['title'],
        'entries' => count($entries), 'character_id' => $charId,
    ]]);
    // no break
}

// ================= 流式对话（SSE） =================
case 'chat_send':
case 'chat_regenerate':
    sse_chat($action === 'chat_send', $user, $uid);
    exit;
    // no break

case 'chat_summary': {
    $chatId = (int)($_GET['id'] ?? 0);
    $stmt = db()->prepare('SELECT * FROM chats WHERE id = ? AND user_id = ?');
    $stmt->execute([$chatId, $uid]);
    $chat = $stmt->fetch();
    if (!$chat) json_exit(['error' => '会话不存在'], 404);
    $settings = settings_all($uid);
    if ($settings['model'] === '') json_exit(['error' => '请先在设置中配置模型'], 400);
    $stmt = db()->prepare('SELECT * FROM messages WHERE chat_id = ? ORDER BY id ASC');
    $stmt->execute([$chatId]);
    $msgs = $stmt->fetchAll();
    if (count($msgs) < 2) json_exit(['error' => '消息太少，无需摘要'], 400);
    $pm = prompt_summary($chat, $msgs, $user['persona_name'] ?: 'User', $settings['lang'] ?? '中文');
    $text = llm_stream($pm, $settings);
    db()->prepare('UPDATE chats SET summary = ? WHERE id = ?')->execute([trim($text), $chatId]);
    json_exit(['summary' => trim($text)]);
    // no break
}

// ================= 角色图库 =================
case 'gallery_list': {
    $stmt = db()->prepare('SELECT * FROM char_images WHERE character_id = ? ORDER BY sort ASC, id ASC');
    $stmt->execute([(int)($_GET['character_id'] ?? 0)]);
    json_exit(['images' => $stmt->fetchAll()]);
    // no break
}

case 'gallery_upload': {
    $charId = (int)($_POST['character_id'] ?? 0);
    if (!character_get(db(), $uid, $charId)) json_exit(['error' => '角色不存在'], 404);
    if (empty($_FILES['files'])) json_exit(['error' => '未收到文件'], 400);
    $saved = [];
    $names = $_FILES['files']['name'];
    for ($i = 0, $n = count($names); $i < $n; $i++) {
        if ($_FILES['files']['error'][$i] !== UPLOAD_ERR_OK) continue;
        $ext = strtolower(pathinfo($names[$i], PATHINFO_EXTENSION));
        if (!in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'])) continue;
        $fname = 'gal_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        move_uploaded_file($_FILES['files']['tmp_name'][$i], UPLOAD_DIR . '/' . $fname);
        $saved[] = 'uploads/' . $fname;
    }
    if (!$saved) json_exit(['error' => '没有可保存的图片（仅支持 png/jpg/gif/webp）'], 400);
    character_add_images(db(), $charId, $saved);
    // 若角色还没有封面，第一张自动设为封面
    db()->prepare("UPDATE characters SET cover = ? WHERE id = ? AND user_id = ? AND (cover IS NULL OR cover = '')")
        ->execute([$saved[0], $charId, $uid]);
    json_exit(['saved' => count($saved), 'paths' => $saved]);
    // no break
}

case 'gallery_delete': {
    $id = (int)($_GET['id'] ?? 0);
    $stmt = db()->prepare('SELECT ci.*, c.user_id FROM char_images ci JOIN characters c ON c.id = ci.character_id WHERE ci.id = ?');
    $stmt->execute([$id]);
    $img = $stmt->fetch();
    if (!$img || (int)$img['user_id'] !== $uid) json_exit(['error' => '图片不存在'], 404);
    @unlink(__DIR__ . '/' . $img['path']);
    db()->prepare('DELETE FROM char_images WHERE id = ?')->execute([$id]);
    json_exit(['ok' => true]);
    // no break
}

case 'gallery_set_cover': {
    $id = (int)($_GET['id'] ?? 0);
    $stmt = db()->prepare('SELECT ci.*, c.user_id FROM char_images ci JOIN characters c ON c.id = ci.character_id WHERE ci.id = ?');
    $stmt->execute([$id]);
    $img = $stmt->fetch();
    if (!$img || (int)$img['user_id'] !== $uid) json_exit(['error' => '图片不存在'], 404);
    db()->prepare('UPDATE characters SET cover = ? WHERE id = ? AND user_id = ?')
        ->execute([$img['path'], $img['character_id'], $uid]);
    json_exit(['ok' => true]);
    // no break
}

case 'gallery_caption': {
    $b = read_json_body();
    $stmt = db()->prepare('SELECT ci.*, c.user_id FROM char_images ci JOIN characters c ON c.id = ci.character_id WHERE ci.id = ?');
    $stmt->execute([(int)($b['id'] ?? 0)]);
    $img = $stmt->fetch();
    if (!$img || (int)$img['user_id'] !== $uid) json_exit(['error' => '图片不存在'], 404);
    db()->prepare('UPDATE char_images SET caption = ? WHERE id = ?')->execute([trim($b['caption'] ?? ''), $img['id']]);
    json_exit(['ok' => true]);
    // no break
}

// ================= 对话记忆（长期事实） =================
case 'mem_list': {
    $stmt = db()->prepare('SELECT * FROM memories WHERE chat_id = ? AND user_id = ? ORDER BY id ASC');
    $stmt->execute([(int)($_GET['chat_id'] ?? 0), $uid]);
    json_exit(['memories' => $stmt->fetchAll()]);
    // no break
}

case 'mem_add': {
    $b = read_json_body();
    $content = trim($b['content'] ?? '');
    if ($content === '') json_exit(['error' => '内容不能为空'], 400);
    db()->prepare('INSERT INTO memories (user_id, chat_id, content, source, created_at) VALUES (?, ?, ?, ?, NOW())')
        ->execute([$uid, (int)($b['chat_id'] ?? 0), mb_substr($content, 0, 500), $b['source'] ?? 'manual']);
    json_exit(['ok' => true, 'id' => (int)db()->lastInsertId()]);
    // no break
}

case 'mem_delete':
    db()->prepare('DELETE FROM memories WHERE id = ? AND user_id = ?')
        ->execute([(int)($_GET['id'] ?? 0), $uid]);
    json_exit(['ok' => true]);
    // no break

case 'mem_extract': {
    // AI 从近期剧情中提取关键事实，写入记忆
    $chatId = (int)($_GET['chat_id'] ?? 0);
    $stmt = db()->prepare('SELECT * FROM chats WHERE id = ? AND user_id = ?');
    $stmt->execute([$chatId, $uid]);
    if (!$stmt->fetch()) json_exit(['error' => '会话不存在'], 404);
    $settings = settings_all($uid);
    if ($settings['model'] === '') json_exit(['error' => '请先配置 AI 后端与模型'], 400);
    // 已有记忆
    $stmt = db()->prepare('SELECT content FROM memories WHERE chat_id = ? AND user_id = ?');
    $stmt->execute([$chatId, $uid]);
    $existing = array_column($stmt->fetchAll(), 'content');
    // 近期对话
    $stmt = db()->prepare('SELECT role, name, content FROM messages WHERE chat_id = ? ORDER BY id DESC LIMIT 40');
    $stmt->execute([$chatId]);
    $recent = array_reverse($stmt->fetchAll());
    if (count($recent) < 4) json_exit(['error' => '对话内容太少，暂无法提取'], 400);
    $text = '';
    foreach ($recent as $m) {
        $who = $m['role'] === 'user' ? ($user['persona_name'] ?: 'User') : ($m['name'] ?: 'AI');
        $text .= $who . ': ' . mb_substr($m['content'], 0, 600) . "\n";
    }
    $pm = [
        ['role' => 'system', 'content' => "你是剧情记录员，用 " . ($settings['lang'] ?? '中文') . " 输出。从对话中提取 5-10 条关键事实（人物关系、已发生的重要事件、承诺与约定、世界观设定、伏笔）。每条一行、以\"- \"开头、简洁。已知事实（不要重复）：\n" . implode("\n", $existing)],
        ['role' => 'user', 'content' => mb_substr($text, -12000)],
    ];
    $out = llm_stream($pm, $settings);
    $added = 0;
    foreach (preg_split('/\r?\n/', $out) as $line) {
        $line = trim(preg_replace('/^\s*([0-9]+[.、)]?)\s*/u', '', $line));
        if ($line === '' || mb_strpos($line, '-') === 0) $line = ltrim($line, '- ');
        if (mb_strlen($line) < 4) continue;
        db()->prepare('INSERT INTO memories (user_id, chat_id, content, source, created_at) VALUES (?, ?, ?, ?, NOW())')
            ->execute([$uid, $chatId, mb_substr($line, 0, 500), 'auto']);
        $added++;
    }
    json_exit(['added' => $added]);
    // no break
}

default:
    json_exit(['error' => '未知操作: ' . $action], 400);
}

// ================================================================
// SSE 对话核心：发送用户消息 → 组装提示词 → 流式生成 → 存库
// ================================================================
function sse_chat(bool $withUserMsg, array $user, int $uid): void {
    ignore_user_abort(true);
    @set_time_limit(600);
    @ini_set('zlib.output_compression', '0');
    if (function_exists('apache_setenv')) @apache_setenv('no-gzip', '1');
    session_write_close();

    header('Content-Type: text/event-stream; charset=utf-8');
    header('Cache-Control: no-cache');
    header('X-Accel-Buffering: no');

    // 关键：php.ini 的 output_buffering=4096 会在 php -S / Apache 下把整段 SSE 攒进
    // 输出缓冲，直到脚本结束或满 4KB 才一次性发出——只调 flush() 无效（实测：全部事件
    // 在 426ms 一次性到达，阶段提示/流式心跳都看不到）。必须关闭全部缓冲层 + 开启
    // implicit flush，SSE 事件才能真正逐块到达前端（实测修复后逐块：@41/839/1639ms）。
    while (ob_get_level()) { @ob_end_flush(); }
    @ob_implicit_flush(true);

    $b = read_json_body();
    $chatId = (int)($b['chat_id'] ?? 0);
    $db = db();

    $stmt = $db->prepare('SELECT * FROM chats WHERE id = ? AND user_id = ?');
    $stmt->execute([$chatId, $uid]);
    $chat = $stmt->fetch();
    if (!$chat) sse_end('会话不存在');

    $settings = settings_all($uid);
    if ($settings['model'] === '') sse_end('请先在「设置」中配置 AI 后端与模型');

    $members = json_decode($chat['members'] ?: '[]', true) ?: [];
    $isGroup = (int)$chat['is_group'] === 1;

    // 读取成员角色卡
    $chars = [];
    foreach ($members as $mid) {
        $c = character_get($db, $uid, (int)$mid);
        if ($c) $chars[(int)$mid] = $c;
    }
    if (!$chars) sse_end('会话内没有可用角色');

    // ---- 确定本轮发言角色 ----
    if ($isGroup) {
        $last = $chat['last_speaker'] ? (int)$chat['last_speaker'] : 0;
        $ids = array_keys($chars);
        if ($settings['group_turn'] === 'random' && count($ids) > 1) {
            $pool = array_values(array_diff($ids, [$last]));
            $speakerId = $pool[array_rand($pool)];
        } else {
            $idx = ($last && ($k = array_search($last, $ids)) !== false) ? ((int)$k + 1) % count($ids) : 0;
            $speakerId = $ids[$idx];
        }
    } else {
        $speakerId = (int)array_key_first($chars);
    }
    $speaker = $chars[$speakerId];

    // ---- 保存用户消息 ----
    if ($withUserMsg) {
        $text = trim($b['text'] ?? '');
        if ($text === '') sse_end('消息不能为空');
        $db->prepare('INSERT INTO messages (chat_id, role, name, content, swipes, created_at) VALUES (?, ?, ?, ?, ?, NOW())')
            ->execute([$chatId, 'user', $user['persona_name'] ?: '', $text, '[]']);
    }

    // ---- 读取历史 & 组装提示词 ----
    $stmt = $db->prepare('SELECT role, name, content FROM messages WHERE chat_id = ? ORDER BY id ASC');
    $stmt->execute([$chatId]);
    $history = $stmt->fetchAll();
    $scan = implode("\n", array_column(array_slice($history, -8), 'content'));
    $wiHits = prompt_worldinfo($db, $uid, array_map('intval', array_keys($chars)), $scan);
    // 长期记忆（关键事实）
    $stmt = $db->prepare('SELECT content FROM memories WHERE chat_id = ? AND user_id = ? ORDER BY id ASC');
    $stmt->execute([$chatId, $uid]);
    $mems = array_column($stmt->fetchAll(), 'content');
    $pm = prompt_build($speaker, $chars, $user, $chat, $history, $settings, $wiHits, $speaker, $mems);

    // ---- SSE 开始 ----
    echo ": open\n\n"; flush();

    // 阶段状态提示：告诉用户当前在"整理上下文"，而非假秒表。
    // 纯新增 SSE 事件（data:{status}），不影响 delta/done/error 协议，前端向后兼容。
    echo 'data: ' . json_encode(['status' => '准备中'], JSON_UNESCAPED_UNICODE) . "\n\n";
    flush();

    $full = '';
    $firstTok = false;
    try {
        $full = llm_stream($pm, $settings, function (string $delta) use (&$firstTok): void {
            if (!$firstTok) {
                // 首个 token 到达前的最后一个真实阶段：模型开始输出。
                $firstTok = true;
                echo 'data: ' . json_encode(['status' => '思考中'], JSON_UNESCAPED_UNICODE) . "\n\n";
                flush();
            }
            echo 'data: ' . json_encode(['delta' => $delta], JSON_UNESCAPED_UNICODE) . "\n\n";
            flush();
        });
    } catch (Throwable $e) {
        sse_end($e->getMessage());
    }
    $full = trim($full);
    if ($full === '') sse_end('模型返回为空，请检查后端与模型配置');

    // ---- 落库：若最后一条是 assistant 则追加 swipe，否则新消息 ----
    $stmt = $db->prepare('SELECT * FROM messages WHERE chat_id = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$chatId]);
    $lastMsg = $stmt->fetch();

    if ($lastMsg && $lastMsg['role'] === 'assistant') {
        $sw = json_decode($lastMsg['swipes'] ?: '[]', true) ?: [];
        if ($sw && (int)$lastMsg['swipe_id'] === count($sw) - 1) {
            $sw[] = $full;
        } else {
            $sw = [$sw[$lastMsg['swipe_id']] ?? ($sw[0] ?? ''), $full];
        }
        $newIdx = count($sw) - 1;
        $db->prepare('UPDATE messages SET swipes = ?, swipe_id = ?, content = ?, name = ? WHERE id = ?')
            ->execute([json_encode($sw, JSON_UNESCAPED_UNICODE), $newIdx, $full, $speaker['name'], $lastMsg['id']]);
        $msgId = (int)$lastMsg['id'];
    } else {
        $db->prepare('INSERT INTO messages (chat_id, role, name, content, swipes, swipe_id, created_at) VALUES (?, ?, ?, ?, ?, 0, NOW())')
            ->execute([$chatId, 'assistant', $speaker['name'], $full,
                json_encode([$full], JSON_UNESCAPED_UNICODE)]);
        $msgId = (int)$db->lastInsertId();
    }

    $db->prepare('UPDATE chats SET last_speaker = ?, updated_at = NOW() WHERE id = ?')->execute([$speakerId, $chatId]);

    // ---- 自动摘要 ----
    $autoSummary = false;
    if ($settings['auto_summary'] === '1') {
        $stmt = $db->prepare('SELECT COUNT(*) FROM messages WHERE chat_id = ?');
        $stmt->execute([$chatId]);
        $cnt = (int)$stmt->fetchColumn();
        $every = max(5, (int)$settings['summary_every']);
        if ($cnt >= $every && $cnt % $every === 0) {
            $pmS = prompt_summary($chat, array_merge($history, [['role'=>'assistant','name'=>$speaker['name'],'content'=>$full]]), $user['persona_name'] ?: 'User', $settings['lang'] ?? '中文');
            try {
                $sum = trim(llm_stream($pmS, $settings));
                if ($sum !== '') {
                    $db->prepare('UPDATE chats SET summary = ? WHERE id = ?')->execute([$sum, $chatId]);
                    $autoSummary = true;
                }
            } catch (Throwable $e) { /* 摘要失败不影响主流程 */ }
        }
    }

    echo 'data: ' . json_encode([
        'done' => true, 'message_id' => $msgId, 'content' => $full,
        'speaker' => $speaker['name'], 'speaker_id' => $speakerId,
        'auto_summary' => $autoSummary,
    ], JSON_UNESCAPED_UNICODE) . "\n\n";
    flush();
}

/** 输出错误事件并结束 */
function sse_end(string $error): void {
    echo 'data: ' . json_encode(['error' => $error], JSON_UNESCAPED_UNICODE) . "\n\n";
    flush();
    exit;
}
