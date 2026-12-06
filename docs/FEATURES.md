# TavernAI 功能基线（FEATURES.md）

> **使用规则（强制）**
> 1. 任何编码/修改前，先读本文档中对应模块的「功能定义 / 涉及模块 / 实现原理 / 不可破坏项」。
> 2. 修改前必须检索该模块的现有依赖，确认"修 A 不会破坏 B"。
> 3. 修改后必须在本文件末尾追加「变更记录」，写明模块、接口变化、修复内容、风险、验证证据。
> 4. 代码内的模块注释为第一手依据；本文件为汇总，二者冲突时以代码注释为准并立即修订本文件。

---

## M1 · 入口路由与语言分发

| 项 | 内容 |
|---|---|
| 文件 | `index.php` |
| 功能 | 单入口。读 cookie `wb_lang`，`en` → 英文页，其余 → 中文页 |
| 入参 | HTTP Cookie `wb_lang`（`cn` / `en`），无参数 |
| 出参 | 完整 HTML 页面（`cn-page.php` 或 `en-page.php` 的输出） |
| 依赖 | `config.php`（必须先加载，提供 `APP_VERSION`）；`cn-page.php`；`en-page.php` |
| 实现原理 | 首部 `require_once config.php` → 判断 cookie → `require` 对应页面文件，页面直接输出 HTML |
| 不可破坏项 | ① `wb_lang=en` 必须路由到英文页 ② 两个页面文件本身不含 `require`，因此**常量只能由入口提供** ③ 必须用 `require_once`（`config.php` 含函数定义，重复 include 触发 `Cannot redeclare`） |
| 历史回归 | `17ae8b3` 给登录页加版本号显示，但未在调用链建立对 `config.php` 的依赖 → `/` 抛 `Undefined constant "APP_VERSION"`，登录框整块不渲染。已于 `7de8ffb` 之后修复（见变更记录 V1） |

## M2 · 环境配置

| 项 | 内容 |
|---|---|
| 文件 | `config.php` |
| 功能 | 全应用环境配置唯一来源：数据库连接参数、上传目录、应用名/版本、时区 |
| 优先级 | 进程环境变量 > `.env` 文件 > 内置默认（`127.0.0.1:3306` / `tavern_ai` / `root` / 空密码） |
| 定义 | `DB_HOST` `DB_PORT` `DB_NAME` `DB_USER` `DB_PASS` `UPLOAD_DIR` `APP_NAME`(无引用) `APP_VERSION` `APP_TIMEZONE`(仅内部使用) |
| 实现原理 | `_tavern_load_env()` 逐行解析 `.env` → `putenv` + `$_ENV`；`_tavern_cfg()` 做三级回落；空字符串视为未设置 |
| 消费方 | `api.php:7`、`install.php:6`、`import_cards.php:6`、`batch_translate.php:8`、`index.php`（入口） |
| 不可破坏项 | ① `DB_*` 是 `lib/db.php:6` 唯一 DSN 来源 ② `UPLOAD_DIR` 被 8 处上传/读取逻辑引用 ③ 不得改为可重复 include（有函数定义） |

## M3 · 登录页与鉴权入口

| 项 | 内容 |
|---|---|
| 文件 | `cn-page.php` / `en-page.php`（视图）、`api.php:action=login`（逻辑）、`lib/auth.php` |
| 功能 | 未登录时展示登录/注册卡片；登录成功写入 session，前端切换到 `#appView` |
| 关键 DOM | `#loginView` `#loginUser` `#loginPass` `#loginBtn` `#regBtn` `#loginMsg` `#appView` |
| 数据显示 | 副标题含 `APP_VERSION`（"本地角色扮演酒馆 · v1.0.0"） |
| 安全基线 | **Fail-Closed**：除 `login` / `register` / `me` 三个公开动作外，`api.php` 一律要求有效会话，无会话返回 401；密码校验在 `lib/auth.php`，视图层不含任何鉴权判断 |
| 不可破坏项 | ① 未登录时不得泄露任何角色/会话数据 ② 修改页面不得移除上述 DOM id（`assets/app.js` 直接依赖） |

## M4 · 媒体管线（头像 / 图库 / 自动匹配）

| 项 | 内容 |
|---|---|
| 文件 | `api.php`（`upload_avatar` / `gallery_upload` / `gallery_list` / `gal_delete` / `gallery_set_cover` / `media`）、`lib/character.php`（`char_auto_match`） |
| 功能 | 头像与图库图片上传、落盘、静态访问、封面设置、按文件名自动匹配角色图 |
| 存储 | 文件落在 `UPLOAD_DIR`（`uploads/`），数据库只存相对路径 `uploads/xxx.png` |
| 前端解析 | `mediaSrc()`：`uploads/` 开头 → 直接当静态 URL；否则走 `api.php?action=media&p=` |
| 扩展名白名单 | `upload_avatar` / `gallery_upload` / `media`：`png/jpg/jpeg/gif/webp`（**不含 svg**） |
| 自动匹配 | `char_auto_match` 只扫描 `media_roots` 下**一级文件**（`is_file` 过滤），不递归子目录 |
| 不可破坏项 | ① 上传落盘命名规则 `av_` / `gal_` / `card_` 前缀 ② 白名单不得放宽 ③ `uploads/` 子目录不会被自动匹配扫描（已知行为，勿"修复"） |

## M5 · 安装引导

| 项 | 内容 |
|---|---|
| 文件 | `install.php` |
| 功能 | 建库、建 8 张表、增量补列、创建默认账号 `admin/admin123` |
| 增量列 | `characters.cover` / `.intro` / `.native_lang`（+ 待修：`.source_card`） |
| 已知缺陷 | `character_save()` 写入 `characters.source_card`，但本文件的增量列清单未包含该列 → **全新部署首次新建角色会 500**（现有库已手工补过该列，故线上未暴露）。详见"未完成事项" |
| 不可破坏项 | ① 重复执行必须幂等（`CREATE TABLE IF NOT EXISTS` + 增量列 `try/catch`）② 失败必须输出可读原因 |

## M6 · 流式对话（SSE）

| 项 | 内容 |
|---|---|
| 文件 | `api.php`（`chat_send` / `chat_regenerate` → `sse_chat`）、`assets/app.js`（`streamGeneration`）、`lib/llm.php`、`lib/prompt.php` |
| 功能 | 用户消息落库 → 组装提示词（角色卡 / 世界书 / Persona / 记忆 / 摘要）→ 流式请求模型 → 逐块回传前端 |
| 协议 | `text/event-stream`，每帧 `data: {...}`，含 `delta` / `done` / `error` / `auto_summary` |
| 前端渲染 | 点击后渐进追加文本，`typing-caret` 光标跟随 |
| 不可破坏项 | ① SSE 帧格式 `data: ` 前缀与 `\n\n` 分隔 ② `done` 事件必须落库后再通知前端 ③ 上下文裁剪不得丢系统提示词与最近轮次 |

---

## 变更记录

### V1 · 2026-12-07 · 修复入口未加载配置导致登录页致命错误

| 项 | 内容 |
|---|---|
| 修改模块 | **M1 入口路由**（`index.php`） |
| 改动内容 | 首部新增 `require_once __DIR__ . '/config.php';` + 模块级注释（作用/原因/关联/不可破坏项）。原有 10 行逻辑**零改动** |
| 接口变化 | 无。未新增、未修改任何 API 动作与参数 |
| 修复的 Bug | `17ae8b3` 引入的回归：`cn-page.php:26` / `en-page.php:26` 使用 `APP_VERSION`，而页面文件不含任何 `require`，入口也未加载 → `/` 在渲染登录框前抛 `Uncaught Error: Undefined constant "APP_VERSION"`，页面被截断（仅 1408 字节，无输入框/按钮） |
| 定位证据 | ① `git log -S "APP_VERSION" -- cn-page.php` → 唯一命中 `17ae8b3` ② `252174e`（拆分版首版）页面对该常量引用 0 次 ③ `C:\...\Temp\tavern_verify\tavern\cn-page.php`（11-30 03:40 快照）第 26 行无版本号 ④ `I:\...\tavern\cn-page.php` 时间戳 11-30 09:43（提交前 1 分钟） |
| 引入的风险 | 低。入口现在会解析 `.env` 并定义常量；若 `.env` 缺失则回落默认值 `127.0.0.1:3306`，与 `api.php` 既有行为一致 |
| 回退方式 | `I:\TavernAI_Portable\tavern\index.php.bak-20261207`（部署侧原始文件）；仓库侧 `git revert` |

**验证证据（真实运行，I 盘实例 / PHP 8.3.35 / MySQL 5.7.26 / 3896 张卡）**

| 用例 | 断言 | 结果 |
|---|---|---|
| 正例：首页未登录 | http=200、字节 11958、无 `Fatal error`、含 `#loginBtn`、显示 `v1.0.0` | ✅ |
| 正例：英文路由 | `Cookie: wb_lang=en` → 返回英文页（"Local roleplay tavern"），无致命错误 | ✅ |
| 正例：登录 | `admin/admin123` → 200，返回 `{"user":{"id":1,"username":"admin",...}}` | ✅ |
| 正例：会话有效 | `action=me` → 200，`username=admin` | ✅ |
| 正例：数据完整 | `action=char_list` → 200，卡片数 **3896**（与库内 `SELECT COUNT(*)` 一致） | ✅ |
| 负例：错误密码 | `admin/wrong-on-purpose` → **401** `{"error":"用户名或密码错误"}` | ✅ |
| 负例：未登录调接口 | 新 cookie 直调 `char_list` → **401**（Fail-Closed 未被破坏） | ✅ |
| 边界：安装器 | `/install.php` → 200、1538 字节、无致命错误 | ✅ |
| 静态检查 | `php -l index.php` 仓库侧与部署侧均 `No syntax errors` | ✅ |
| 改动面 | `diff` 仅新增（注释 28 行 + `require_once` 1 行），无删除、无改写 | ✅ |

---

## 未完成事项（不在 V1 范围内，明确列出，勿混入完成报告）

1. **`install.php` 缺 `characters.source_card` 增量列** — 全新部署首次"新建角色"会 500（`Unknown column 'source_card'`）。现有库已存在该列，故线上未暴露。修复方案：在增量列清单加一行（与 `.cover/.intro/.native_lang` 同法），需独立验证：全新库 → install → 新建角色 → 成功。
2. **发布包未产出** — 用户已暂停打包工作。当前状态：无可用便携包；GitHub Release `v1.0.0` 资产为纯源码（118 KB，无运行时），且落后 11 个提交。
3. **本文件未覆盖的模块** — 群聊、世界书、记忆、卡片翻译、批量导入/翻译 CLI、主题切换等尚无基线条目，后续按需补写。
