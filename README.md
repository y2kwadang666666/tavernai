# 🍺 TavernAI — 自托管角色扮演酒馆（PHP + MySQL）

> 中文 · [English](README.en.md)

一套自托管的「酒馆类」AI 角色扮演聊天站，参考 Character Tavern / SillyTavern 的核心玩法。
**纯 PHP + MySQL，零 Composer 依赖**，clone 下来填个数据库配置就能跑，中英双语界面。

---

## 为什么选它（Why TavernAI）

如果你跑过 SillyTavern 或 Character Factory，大概都遇到过这几类头疼事。TavernAI 不是"又一个 ST 复刻"，它针对**本地模型 + 轻部署**这个场景重新设计：

| 痛点 | 重型方案（ST / CF） | TavernAI 的做法 |
|---|---|---|
| **部署重** | Node.js + 一堆 npm 依赖，装环境半小时起步，升级踩坑 | **纯 PHP + MySQL，零 Composer 依赖**。有 PHP 就能跑，`php -S` 一条命令起服务，clone 即用 |
| **吃内存 / 难维护** | 前后端全 JS，进程多、占用高，改个逻辑要懂 React | 后端就是 PHP + 几行 cURL，逻辑透明，**没有构建链**，改完即生效 |
| **后端挑人** | 主要面向 OpenAI/云端 API，本地后端支持参差 | **自动探测**后端类型（vLLM / Ollama / llama.cpp / OpenAI），拉模型列表、上下文上限、投机解码能力一目了然 |
| **上下文超限 400** | 长对话直接报错，要手动截断 | 请求前**自动裁剪上下文**（保留 system + 最近消息），适配 `max_model_len`，长对话不再崩 |
| **本地模型特性** | 对推理 / 流式 / 投机解码支持不一 | 透传 `reasoning`、SSE 逐字流式、识别 MTP 投机解码并自动调整采样参数 |
| **多用户** | 多为单用户本地工具 | **内置账号系统**，多人共用一套后端、各自角色卡与会话，适合小团队 / 家庭共享一台机器 |
| **界面语言** | 英文为主，汉化靠打补丁 | **原生中英双语**，右上角全局一键切换，角色卡还能**一键翻译成任意目标语言** |
| **语言墙** | 角色卡多为英文，看不懂就要自己逐句翻 / 重做卡 | **整卡一键翻译**：把卡片全文翻成你的语言，**保留 `{{char}}` 占位符、动作格式、markdown、换行**，不破坏角色设定；翻译走**本地模型**不花钱不联网 |

一句话：**TavernAI 把"酒馆"做成了一个轻量、透明、为本地模型而生的自托管 Web 应用**——你不用为它装一个 Node 生态，也不用改代码就能接上你本地的 llama.cpp / vLLM / Ollama。

---

## ✨ 功能总览

| 模块 | 功能 |
|---|---|
| 角色卡 | 新建 / 编辑 / 删除 / 收藏，**SillyTavern V2/V3 卡片导入导出（JSON + PNG 内嵌卡）**，PNG 卡自动设为头像 / 封面 |
| 批量导入 | 命令行一键导入整个目录：`php import_cards.php "path/to/cards" <user_id>`（自动去重） |
| 聊天 | **SSE 流式逐字输出**、消息编辑 / 删除、**重 roll（Swipe 多版本切换 ◀▶）** |
| AI 后端 | 多后端随时切换：**OpenAI 兼容**（llama.cpp server / vLLM / OpenRouter / OpenAI…）、**Ollama 原生**，自动探测后端类型，一键拉取模型列表 |
| 群聊 | 多角色同场，轮流 / 随机发言，各角色按自己的卡片扮演 |
| 世界书 | 关键词触发 + 常驻注入，支持绑定单角色或全局 |
| 记忆 | 用户 Persona 注入 + **对话自动摘要（长期记忆）** + 📌 关键记忆（手动 / AI 提取），最新对话始终优先、不劫持剧情 |
| 卡片翻译 | 角色卡**整卡一键翻译**成目标语言（默认 ZH-CN，填语言名 / 代码页即可），保留占位符与格式，走本地模型；详见下方「卡片翻译」 |
| UI | 类酒馆深色主题 + **6 种手绘场景主题**（酒馆 / 卧室 / 酒店 / 办公室 / 森林 / 都市）+ 自定义背景图，弹窗可拖拽调大小，响应式布局 |
| 界面语言 | **中英双语**，右上角全局一键切换（cookie 持久化） |
| 账号 | 注册 / 登录，设置页可修改密码 |

---

## 🚀 安装

**环境要求**
- PHP ≥ 8.0，启用扩展：`pdo_mysql`、`curl`、`mbstring`、`openssl`
- MySQL 5.7+ / 8.x（utf8mb4）
- 一个可访问的 LLM 后端（本地 llama.cpp / vLLM / Ollama，或任意 OpenAI 兼容 API）

### 第 1 步：准备配置
```bash
cp .env.example .env
# 用编辑器打开 .env，按你的数据库填写 DB_HOST / DB_PORT / DB_USER / DB_PASS
```

### 第 2 步：部署代码
将 `tavern/` 整个目录放到 Web 根目录（`htdocs` / `www` / nginx 站点目录），或直接用 PHP 内置服务器：

```bash
# 方式 A：Apache / Nginx —— 把 tavern/ 放进站点根目录即可

# 方式 B：PHP 内置服务器（无 Web 服务器时）
php -S 0.0.0.0:8989 -t .
```

### 第 3 步：初始化
浏览器打开 `http://<host>:<port>/install.php`，看到全绿即建库建表成功，点「进入酒馆」用默认账号 `admin / admin123` 登录。

> ⚠️ **安全提示**：安装完成后请**删除 `install.php`**，并修改默认密码。

---

## 🤖 对接 AI 后端（设置页）

| 后端 | API 地址填法 | 示例 |
|---|---|---|
| llama.cpp server | `http://IP:端口`（自动补 `/v1/chat/completions`） | `http://127.0.0.1:8088` |
| vLLM | 同 OpenAI 兼容，填 `/v1` 地址 | `http://127.0.0.1:8085` |
| Ollama | 选「Ollama 原生」后端 | `http://127.0.0.1:11434` |
| OpenRouter / OpenAI | 选「OpenAI 兼容」，填 Key | `https://openrouter.ai/api` |

填好后点「获取列表」直接拉取后端可用模型；设置页会**自动探测后端类型**（vLLM / Ollama / llama.cpp / OpenAI）并显示上下文上限等信息。

---

## 🌐 卡片翻译（解决"语言墙"）

很多角色卡是英文写的，看不懂就会卡住体验；反过来你写中文、想扮演一个说德语 / 法语 / 日语的角色，也需要把卡片内容切到那个语言。TavernAI 把这件事做成了一个独立动作：

- **整卡翻译，不是逐句硬翻**：一次把 `name / description / personality / scenario / first_message / example_dialogue / creator_notes / alternate_greetings` 全部字段交给模型，**保留 `{{user}}` / `{{char}}` 占位符、`*动作*` 标记、引号、markdown 与换行**，JSON 结构一一对应，翻译完角色设定不被破坏。
- **目标语言自由**：默认 `ZH-CN`，你在设置里填语言名（如 `Japanese`、`Français`）或代码页（`ja`、`fr`）即可，中英文会被自动归一化识别。
- **走本地模型，不花钱不联网**：翻译用的是你在设置里配的同一个 AI 后端（llama.cpp / vLLM / Ollama），不开外部翻译 API。
- **母语卡去重**：每张卡有 `native_lang` 标记。一旦某卡被翻译成某语言，再点一次会自动跳过（`skipped_native`），不会把已翻译的卡再翻一遍翻乱。

一句话：**卡片是什么语言不重要，你说什么语言就行。**

---

## 🗂 目录结构

```
tavern/
├── index.php          # 入口（按语言 cookie 路由到 cn/en 页面）
├── cn-page.php        # 中文界面
├── en-page.php        # 英文界面
├── api.php            # REST + SSE 单入口路由
├── install.php        # 一键安装（建库建表 + 默认账号）
├── config.php         # 配置加载器（读 .env）
├── .env.example       # 配置模板
├── .gitignore
├── LICENSE            # MIT
├── README.md          # 中文
├── README.en.md       # English
├── import_cards.php   # 批量导入角色卡（命令行）
├── batch_translate.php# 批量翻译（命令行）
├── lib/
│   ├── db.php         # PDO 连接
│   ├── auth.php       # 认证 + 用户设置
│   ├── llm.php        # OpenAI 兼容 / Ollama 后端 + 自动探测 / 上下文裁剪
│   ├── prompt.php     # 提示词组装（角色卡 / 世界书 / Persona / 摘要 / 宏）
│   └── character.php  # ST V2 卡片导入导出 + 翻译
├── assets/
│   ├── style.css      # 深色酒馆主题
│   ├── app.js         # 中文前端逻辑（SSE / 编辑器 / 世界书 / 设置）
│   ├── app-en.js      # 英文前端逻辑
│   ├── lang-switch.js # 语言切换
│   ├── modal-resize.js# 弹窗拖拽调大小
│   └── themes/        # 6 种手绘场景主题
└── uploads/           # 头像存储（.gitkeep 占位）
```

## 🧩 数据表

`users`（账号 + Persona）、`settings`（后端与生成参数）、`characters`（角色卡）、
`chats`（会话，含群聊成员与摘要）、`messages`（消息，含 swipes）、`worldinfo`（世界书）、
`char_images`（角色多图）、`memories`（关键记忆）。

## 📄 License

[MIT](LICENSE)。欢迎 Star / Fork / Issue。
