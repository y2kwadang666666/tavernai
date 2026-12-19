# FEATURES.md — 功能特性基线（Features Baseline）

> 本文件是 TavernAI 各功能模块的**权威定义**：功能目标、行为契约、涉及模块、实现原理、不可破坏的约束。
> **编辑 / 升级 / 优化 / 改写任何功能前，必须先读本文件对应章节 + 对应代码注释，确认不影响原始功能。**
> 每次完成开发后，须在文末追加 Post-flight 记录（修改模块 / 接口 / Bug / 风险 / 测试证据）。

---

## 模块：世界书 / 魔法书（World Book）

### 功能目标
世界书是"魔法书"——存放可注入提示词的知识条目（设定、人物关系、世界观、伏笔）。
对话时按**关键词命中**或**常驻**把条目内容注入 system 提示词（`[Lore]` 前缀），
让 AI 在不膨胀上下文的前提下"知道"指定设定。是世界书生效的唯一链路。

### 行为契约
- 一本书（`worldinfo` 行）包含：`title`（书名）、`character_id`（绑定角色，NULL=全局）、`enabled`（启用开关）、`entries`（条目 JSON 数组）。
- 每个条目：`keys`（触发关键词数组，逗号分隔的字符串解析而来）、`content`（注入正文）、`constant`（true=常驻无需关键词）、`enabled`（条目启用开关）。
- 注入规则（`lib/prompt.php:14` `prompt_worldinfo()`）：扫描**最近 8 条消息**拼接文本的**末 6000 字符**，
  - `constant=true` 的条目无条件注入；
  - 其余条目按 `keys` 子串匹配（默认大小写不敏感，条目可设 `caseSensitive`）命中后注入；
  - 命中内容以 `[Lore] <content>` 拼入 system 提示词（`prompt_build()` 中 `lib/prompt.php:99`）。
- 无有效 `content` 的条目无意义，不应存在。

### 涉及模块
| 文件 | 职责 |
|---|---|
| `tavern/install.php` | 建表 `worldinfo`（id / user_id / character_id / title / entries / enabled / created_at） |
| `tavern/api.php` | REST 动作：`wi_list` / `wi_save` / `wi_delete` / **`wi_import`（本次新增）** |
| `tavern/lib/character.php` | `worldinfo_from_text()`（解析）、`worldinfo_insert()`（落库）—— 本次新增 |
| `tavern/lib/prompt.php` | `prompt_worldinfo()`（对话时注入，**本次未改动**） |
| `tavern/cn-page.php` / `en-page.php` | 世界书面板：`btnNewWI` / **`btnImportWI`** / `wiImportFile`（本次新增按钮+input） |
| `tavern/assets/app.js` | 世界书 UI：`loadWI` / `renderWIList` / `openWI` / `renderWIEntries` / `wiSave` / **`btnImportWI` 上传逻辑（本次新增）** |

### 实现原理（导入功能）
1. **入口**：世界书面板点「📥 导入世界书」→ 触发隐藏 `<input type=file accept=".json,.wld,.csv">` →
   `app.js` 把文件 `FormData` 上传到 `api.php?action=wi_import`（可带 `character_id` 绑定角色）。
2. **后端解析**（`api.php` `case 'wi_import'`）：
   - 读取上传文件原文 + 扩展名；空内容→400；扩展名非 `.json/.wld/.csv`→400（Fail-Closed）。
   - 指定 `character_id` 时校验归属（`character_get()` 非本人所有→404，Fail-Closed）。
   - 调 `worldinfo_from_text($text, $ext)` 归一化为 `entries` 数组：
     - **`.json / .wld`**：解析 SillyTavern 世界书。兼容顶层平铺与 `{data:{...}}` 包裹；
       条目字段映射 `keys<-key|keys|keywords`（字符串"逗号分隔"或数组均可）、`content<-content|comment`、
       `constant<-constant`、`enabled<-enabled`；剔除 `content` 为空的条目；书名取 `name|title`，缺省"导入世界书"。
     - **`.csv`**：每行 `关键词<TAB>内容`（制表符分隔，避免与关键词内逗号冲突）；
       关键词逗号分隔、可空；空关键词条目置 `constant=true`（常驻）；书名默认"导入世界书"。
   - 无有效条目→400。
3. **落库**（`worldinfo_insert()`）：`INSERT INTO worldinfo`，`entries` 存 `json_encode(entries)`；
   返回新行。落库结构与 `wi_save` 完全一致，故 `prompt_worldinfo()` 无需任何改动即可正确注入。
4. **生效**：导入后立即可用——下一轮对话 `prompt_worldinfo()` 扫描命中即注入。

### 不可破坏的约束
- `prompt_worldinfo()` 对 `entries` 的消费口径（`keys` 数组 / `content` / `constant` / `enabled`）
  **必须**与 `worldinfo_from_text()` 输出一致。改任一边的字段名都会让注入静默失效。
- 导入只**新增**行，不改 `worldinfo` 表结构、不改 `wi_save` / `wi_list` / `wi_delete` 现有行为。
- 所有导入入口走鉴权（非 `login/register/me` 必须登录，Fail-Closed）。
- 不破坏 `prompt_build()` 的 `[Lore]` 注入位置与宏替换（`{{char}}`/`{{user}}`）。

### 测试证据（2026-12-16）
真实 HTTP 全链路（PHP 服务 127.0.0.1:8989 + MySQL 3307，admin 登录）`_probe/test_wi_import.php`：
- ✅ 登录 200（uid=1）
- ✅ 导入 SillyTavern `.json`（data 包裹）→ 200，书名"测试魔法书-北境"，有效条目=2（空 content 条目被剔除）
- ✅ 导入 `.csv` → 200，条目=3（关键词/常驻/多关键词各 1）
- ✅ `wi_list` 落库校验：条目数、keys 解析、constant 标志全部正确
- ✅ `prompt_worldinfo` 注入：扫描含"龙"命中关键词条目；常驻条目无条件注入
- ✅ 负例：`.txt` 扩展名→400；无效 JSON→400；空文件→400
- ✅ 权限：未登录 `wi_import`→401
- ✅ 清理：导入的书已删除并复核（remain=0）
- **合计 24 通过 / 0 失败**

---

## 模块：聊天流 / SSE 协议（Chat Stream Protocol）

### 功能目标
用户发送消息后，服务端以 **SSE（Server-Sent Events）** 逐 token 推送模型回复（`data:{delta}`），
前端 `streamGeneration`（`app.js:777`）消费并按"限速揭示"平滑显示。**v1.1 新增「阶段状态提示」**：
在首 token 之前，先广播当前真实处理阶段（`data:{status}`），让用户知道"系统在干嘛"，
消除"发出去没反应"的焦虑——**是真实阶段提示，不是假秒表**。

### 行为契约（SSE 事件序列）
一次 `chat_send` 的 SSE 流按此顺序发出（全部 `data:` 事件，`\n\n` 分隔）：
1. `: open`（注释行，握手）
2. `data:{"status":"准备中"}` —— 历史/世界书/记忆已读、prompt 已组装完成，等待模型
3. `data:{"status":"思考中"}` —— 模型首个 token 即将到达（`llm_stream` 首 delta 之前）
4. `data:{"delta":"..."}` × N —— 逐 token 正文
5. `data:{"done":true,"message_id":...,"content":"...","speaker":...,"auto_summary":...}`
- 异常路径：`data:{"error":"..."}`（任意阶段出错即发并结束）。
- **兼容性**：`status` 为**纯新增**事件；`delta`/`done`/`error` 字段与 v1.0 完全一致。
  旧前端（不识别 `status`）会跳过该事件、正常渲染 delta，向后兼容。

### 涉及模块
| 文件 | 职责 |
|---|---|
| `tavern/api.php` `sse_chat()` | 在 `: open` 后发「准备中」；在 `llm_stream` 首 delta 回调里发「思考中」（`$firstTok` 哨兵保证只发一次） |
| `tavern/assets/app.js` `streamGeneration()` | 解析 `ev.status` → `showStatus('⏳ '+txt+'…')` 渲染气泡顶部小灰字；首 `ev.delta` 到达 → `hideStatus()` 淡出 |
| `tavern/assets/style.css` | `.msg-status`：气泡顶部 11px 灰字（`--text-dim`）+ `status-pulse` 轻微脉动动画（暗示"进行中"，非进度条） |

### 实现原理
1. **两个真实分界点**（不造假）：
   - 「准备中」= `prompt_build()` 全部完成（读历史/世界书/记忆/组装），代码层实测仅 ~5ms，
     发此事件标记"准备完毕，交给模型"。
   - 「思考中」= `llm_stream` 回调首次被调用（首 token 到达前一刻）。这是 TTFB 慢的真实来源
     （后端 prefill 读长上下文 1~3s），提示用户"模型在想"，而非"系统在卡"。
2. **前端淡出时机**：`status` 只存在于 delta 之前；首个 delta 一到立即 `hideStatus()`，
   进入原有"限速揭示"打字机流。用户视觉：`⏳ 准备中…` → `⏳ 思考中…` → 逐字正文。
3. **不碰性能**：本功能只"广播"，不改变 prefill 时长、不裁剪上下文、不动模型参数。
   它是**体验层**优化（让用户安心），不是**性能层**优化。

### 不可破坏的约束
- `status` 事件必须**严格**插在「`: open` 之后、首个 `delta` 之前」，顺序颠倒会让前端
  先打字机再弹提示，体验错乱。
- 「思考中」由 `$firstTok` 哨兵控制**只发一次**；误发多次会让前端反复重绘 status 行。
- 不得改动 `delta`/`done`/`error` 的字段名与结构（前端 `streamGeneration` 强依赖）。
- 不得把 `status` 做成阻塞/耗时操作——它必须瞬时 flush，否则会拖慢首 token。
- **statusEl 生命周期防护（v1.1 修复）**：`showStatus()/hideStatus()` 操作前**必须**检查
  `statusEl.isConnected`，节点已脱离文档树（`placeholder.remove()` 或 `openChat()` 重渲染后）
  则**静默跳过**，禁止对悬空节点做样式/DOM 操作。`done`/`catch` 分支移除 placeholder 前须先 `hideStatus()`。
  （**2026-12-16 更正**：此前误诊为"异常路径才触发 insertBefore 异常"，实际另有真因，见下条。）
- **statusEl 插入点（v1.1 hotfix 真因）**：`placeholder.innerHTML` 是嵌套结构
  `placeholder > div > (div.m-name + div.bubble)`，`.m-name` 是**内层 div 的直接子节点**，不是
  `placeholder` 的直接子节点。`placeholder.insertBefore(statusEl, placeholder.querySelector('.m-name'))`
  因 ref 不是调用者的直接子节点，**每次发送消息必抛**
  `The node before which the new node is to be inserted is not a child of this node`。
  正确写法：`const mNameEl = placeholder.querySelector('.m-name'); mNameEl.parentNode.insertBefore(statusEl, mNameEl);`
- **SSE 真实逐块输出（v1.1 hotfix 真因 2）**：`runtime/php/php.ini` 的 `output_buffering=4096` +
  `implicit_flush=Off` 会让 `php -S` 把整段 SSE 攒到脚本结束/满 4KB 才一次性发出——只调 `flush()` 无效。
  `sse_chat()` 在 `header(...)` 之后**必须**先 `while (ob_get_level()) @ob_end_flush(); @ob_implicit_flush(true);`，
  否则 `status` 事件与首/全部 delta 同 chunk 到达，`showStatus`/`hideStatus` 在同一同步循环里连续执行，
  **阶段提示永远看不见**（且流式输出退化为整包）。
  实证：修复前全部事件 @426ms 一次性到达；修复后 @22ms 准备中 → @1851ms 思考中+delta → @1890ms done。

### 测试证据（2026-12-16，v1.1.0）
真实 HTTP 全链路（PHP 127.0.0.1:8989 + 真实 vLLM 后端 8085，admin 登录）`_probe/test_status_sse.php`：
- ✅ 登录成功（user.id 存在）
- ✅ 事件序列实测：`status:准备中 → status:思考中 → delta → delta → done`（顺序完全正确）
- ✅ 至少 1 个 status 事件；status 值合法（∈ 准备中/思考中）
- ✅ 「准备中」先于「思考中」；「思考中」出现在首个 delta 之前（淡出时机正确）
- ✅ delta 流正常（status 未破坏原协议）；done 事件正常；无 error 事件
- ✅ 中文登录页显示 v1.1.0；英文登录页显示 v1.1.0；style.css 含 `.msg-status`；app.js 含 status 渲染逻辑
- **合计 13 通过 / 0 失败**

---

## Post-flight 记录

### 2026-12-16 世界书导入功能
- **修改模块**：世界书 / 魔法书（World Book）
- **新增/修改接口**：
  - 新增 `api.php` 动作 `wi_import`（POST，multipart 上传或 JSON 文本；参数 `character_id` 可选）
  - 新增 `lib/character.php` 函数 `worldinfo_from_text()` / `worldinfo_insert()`
  - 新增前端按钮 `btnImportWI` + 文件 input `wiImportFile`（cn-page.php / en-page.php / app.js）
- **修复的 Bug / 引入的风险预警**：
  - 无破坏性改动；`prompt_worldinfo()` / `wi_save` / 表结构均未触碰。
  - 风险预警：`.csv` 依赖**制表符**分隔关键词与内容，用户若用逗号做分隔符会解析错；
    文档已明确，导入按钮 tooltip 建议保持 .json/.wld 优先。
  - 风险预警：`worldinfo_from_text()` 对 SillyTavern 的 `keys` 别名做了 `key|keys|keywords` 兼容，
    未来若 ST 改字段名需同步。
- **测试通过的证据**：24/24（见上"测试证据"，HTTP 状态码 + 落库断言 + 注入断言）。

### 2026-12-16 聊天阶段状态提示 + 版本 1.1.0
- **修改模块**：聊天流 / SSE 协议（Chat Stream Protocol）
- **新增/修改接口**：
  - `api.php` `sse_chat()`：新增 SSE 事件 `data:{"status":"准备中"}`（prompt 组装后）与 `data:{"status":"思考中"}`（首 delta 前，`$firstTok` 哨兵单次）
  - `assets/app.js` `streamGeneration()`：新增 `statusEl` + `showStatus()/hideStatus()`；`ev.status` 渲染、首 `ev.delta` 淡出
  - `assets/style.css`：新增 `.msg-status` 样式 + `status-pulse` 动画
  - `config.php`：`APP_VERSION` `1.0.0 → 1.1.0`（中英文登录页 `cn-page.php`/`en-page.php` 消费此常量自动显示 v1.1.0）
  - `README.md` / `README.en.md`：标题版本号同步 1.1.0
- **修复的 Bug / 引入的风险预警**：
  - 无破坏性改动；`delta`/`done`/`error` 协议字段、`prompt_build`、`llm_stream`、世界书注入、数据表均未触碰。
  - 向后兼容：旧前端不识别 `status` 事件会直接跳过，delta 流不受影响。
  - 风险预警：「思考中」依赖 `$firstTok` 哨兵只发一次，若未来 `llm_stream` 回调签名改变需同步该哨兵逻辑。
  - 诚实边界：本功能是**体验层**提示，不缩短后端 prefill 时长（首 token 真实耗时不变）。
- **测试通过的证据**：13/13（`_probe/test_status_sse.php`，真实 SSE 事件序列断言 + 登录页版本号断言）。

### 2026-12-16 修复：status 提示的 DOM 悬空异常（v1.1.0 hotfix）
- **修改模块**：聊天流 / SSE 协议（Chat Stream Protocol）—— 纯前端
- **Bug**：用户截图报 `Failed to execute 'insertBefore' on 'Node'`。根因：`statusEl` 用 `insertBefore`
  永久挂在 `placeholder` 内；生成走**异常路径**（模型报错 → `ev.error` → `throw` → `catch` →
  `placeholder.remove()`，且发生在首个 delta 之前，`hideStatus` 未被调用）后 statusEl 脱离文档树，
  后续对其操作 / 残留引用触发 insertBefore 异常。
- **修复**（仅 `assets/app.js`，3 处小改）：
  1. `showStatus()` / `hideStatus()` 开头加 `if (!statusEl.isConnected) return;` 守卫——悬空即静默跳过
  2. `done` 分支：移除前加 `hideStatus()`，确保状态行不残留到 `openChat` 重渲染
  3. `catch` 分支：两条路径（Abort 有 acc / 异常）移除 placeholder 前统一 `hideStatus()`
- **未触碰**：后端 SSE 协议（`status`/`delta`/`done`/`error` 字段）、`prompt_build`、`llm_stream`、
  世界书、数据表、版本号。纯前端生命周期防护。
- **测试证据**：
  - `_probe/test_status_dom.js` **7/7**：场景 A（原实现）复现 placeholder 移除后 insertBefore 抛错；
    场景 B（修复）showStatus/hideStatus 对悬空节点静默跳过不抛；场景 C（完整路径）移除前后均不抛。
  - `_probe/test_status_sse.php` 回归 **9/9**：真实 SSE 事件序列 `准备中→思考中→delta×28→done` 完整，
    修复未破坏后端协议；中英文登录页 v1.1.0 回归正常。
  - `app.js` `isConnected` 守卫 3 处、`hideStatus()` 调用 3 处（delta 淡出 / done 收尾 / catch 异常前）均确认存在。

### 2026-12-16 二次修复：insertBefore 真因 + SSE 服务端缓冲（v1.1.0 hotfix #2）
- **修改模块**：聊天流 / SSE 协议（Chat Stream Protocol）
- **⚠️ 自我更正（上轮诊断错误）**：上轮把 `insertBefore` 异常归因于"异常路径下 statusEl 脱离文档树"，
  错误。真实根因：`placeholder.innerHTML = '<img><div><div class="m-name">...'` 是**嵌套**结构，
  `.m-name` 是内层 div 的子节点、不是 `placeholder` 的直接子节点；
  `placeholder.insertBefore(statusEl, placeholder.querySelector('.m-name'))` 每次发送必抛
  `not a child of this node`（与异常/正常路径无关）。上轮加的 `isConnected` 守卫保留（无害）。
- **本轮修复**：
  1. `assets/app.js`：`const mNameEl = placeholder.querySelector('.m-name'); mNameEl.parentNode.insertBefore(statusEl, mNameEl);`
  2. `api.php` `sse_chat()`：`header(...)` 之后加 `while (ob_get_level()) { @ob_end_flush(); } @ob_implicit_flush(true);`
     —— `runtime/php/php.ini` 的 `output_buffering=4096` / `implicit_flush=Off` 会让 php -S 把整段 SSE
     攒到脚本结束/满 4KB 才发（只调 `flush()` 无效）；修复前 **status 事件从未实时到达浏览器**，
     `showStatus`/`hideStatus` 在同一同步循环里连续执行 → 阶段提示实际用户看不见。
- **测试证据**：
  - **Edge 真实浏览器 CDP E2E**（`_probe/test_e2e_cdp.mjs`）：登录 admin → chat_create → 发送消息 →
    生成完成 → chat_delete。结果：`pageErrors: []`（无 insertBefore 异常）、toast 无 err、
    `statusSeen: ["⏳ 准备中…"]`（**状态提示真实可见**）、最终回复正常、msgCount=3、清理成功。
  - **浏览器真实 DOM 复现**（`_probe/test_insertbefore.html`，Edge headless）**6/6**：修复前写法真实抛
    `NotFoundError: Failed to execute 'insertBefore' on 'Node': The node before which the new node is to be
    inserted is not a child of this node.`（与用户截图报错一致）；修复后不抛、位置 `[msg-status, m-name, bubble]`、同父内层 div。
  - **SSE 分块时序**（`_probe/test_chunk_timing.mjs`）：修复前 @426ms 全部事件一次性到达；
    修复后 @22ms `准备中` → @1851ms `思考中`+delta → @1890ms `done`（真正逐块实时）。
  - `_probe/test_status_sse.php` 回归 **9/9**（事件序列完整）；中英文登录页 v1.1.0 正常。
- **附带影响（正向）**：服务端缓冲修复后，流式输出本身变成真正的逐 token 推送（此前短回复会整包到达、
  用户看到的"逐字"只是前端 120 字/秒揭示动画）；长回复会更顺滑、首字更快可见。

## 2026-12-20 缘定三生·命定抽卡角色卡生成器（v1.2.0）

### 功能定义
用户点「🎴 缘定三生」按钮 → 弹出抽卡模态框 → 点「抽一缘」→ 前端牌背滚动动画（花色符号 + 数字快速变化）→
后台随机抽一个花色（8 选 1）+ 数字（1~99999）→ 调本地 LLM 按种子展开成一张全新原创角色卡 →
牌面翻开显示角色信息（名字/描述/性格/场景/开场白）→ 用户点「收下入卡库」才写数据库 / 点「弃牌」丢弃再抽。

### 涉及模块
| 模块 | 文件 | 作用 |
|---|---|---|
| 种子池 | `data/seed_packs/suits.json` | 8 花色（奇幻/科幻/武侠/都市/克苏鲁/历史/末世/仙侠）+ 数字范围 1~99999 + 剧情提示 |
| 生成器 | `lib/character.php:character_generate()` | 读种子 → 组 prompt → 调 `llm_stream` 非流式 → 容错解析 JSON → 返回卡对象（先不写库） |
| API 路由 | `api.php:fate_generate` | 随机抽种子（花色 + 数字）→ 调 `character_generate` → 返回卡对象 |
| 前端按钮 | `cn-page.php:#btnFate` | 「🎴 缘定三生」按钮，在「新建角色」旁 |
| 抽卡模态框 | `cn-page.php:#fateModal` | 牌背滚动动画 + 牌面展示（花色符号 + 数字 + 角色信息）+ 收下/弃牌按钮 |
| 前端逻辑 | `assets/app.js:fateRoll/fateAccept/fateDiscard` | 抽卡交互逻辑（牌背动画 + 调 API + 渲染 + 收下写库 / 弃牌丢弃） |
| CSS 动画 | `assets/style.css:.fate-*` | 牌背脉冲动画（fatePulse）+ 加载旋转（fateSpin）+ 牌面样式 |

### 实现原理
1. **种子池**（纯数据）：8 个花色各带一个 `hint`（剧情方向提示），随机抽（花色 × 数字）组合成种子。
2. **生成器**（照 `character_translate:395` 范式）：
   - 读 `settings_all($uid)` 拿 LLM 配置（用户日常聊天/翻译用同一个后端）
   - 组 prompt：system 强制「只输出 ST V2 JSON」+ user 给种子（花色名/符号/数字/剧情提示）
   - `llm_stream` 非流式调本地模型（llama.cpp/Ollama/vLLM 全支持）
   - 容错解析 JSON（容忍 ```json 围栏 + 首尾大括号提取）
   - 校验字段（name/description 必填）
   - 返回卡对象（含 seed 元数据：suit/symbol/number，供牌面渲染 + 落库时存 extra）
3. **前端交互**：
   - 点「抽一缘」→ 牌背滚动动画（花色符号 + 数字快速变化，50~100ms 随机间隔）
   - 同时调 `fate_generate` API → 后端随机抽种子 + 调 LLM 展开
   - AI 返回后 → 牌面翻开 → 显示角色信息
   - 点「收下入卡库」→ 调 `char_save` 写数据库（进用户自己的卡库）
   - 点「弃牌」→ 丢弃，不写库，可再抽

### 不碰的模块（铁律）
- 世界书链路（`prompt.php:14/99`）：零改动
- 3896 现有角色库：零改动（抽卡生成的卡进**用户自己** user_id，不碰现有 3896 卡）
- 现有 prompt 组装：零改动
- 现有角色导入/导出/编辑/翻译：零改动

### 测试状态
- ✅ 代码已提交（6566002）
- ✅ 种子池可读（8 花色 + 数字 1~99999）
- ✅ API 路由已接线（fate_generate）
- ✅ 前端已接线（按钮 + 模态框 + 动画）
- ⏳ **待真实本地模型跑通**：需启动本地 LLM（llama.cpp/Ollama/vLLM）后测试
  - 抽 1 张 → AI 展开 → 验证 JSON 合法
  - 收下入卡库 → 验证卡出现在卡库、能聊天
  - 弃牌 → 验证不写库、可再抽
- ⏳ **待全量回归**：跑现有测试（世界书 24/24 等）确认没破坏任何既有功能

### 未完成项
1. 真实本地模型跑通测试（需启动 LLM 服务）
2. 全量回归测试（确认没破坏既有功能）
3. 推送 GitHub + 打 tag（待测试通过）
- **测试工具说明**：`_probe/test_status_dom.js` 是基于上轮错误假设的 node mock，已被真实浏览器测试取代
  （保留仅作历史记录，勿作为结论依据）。
