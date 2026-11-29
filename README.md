# 🍺 TavernAI — 自托管角色扮演酒馆（PHP + MySQL）

一套自托管的「酒馆类」AI 角色扮演聊天站，参考 Character Tavern / SillyTavern 的核心玩法。**纯 PHP + MySQL 实现，零 Composer 依赖**，开箱即用，中英双语界面。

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
| 卡片翻译 | 角色卡文本一键翻译成目标语言，默认 ZH-CN，可按语言名 / 代码页指定 |
| UI | 类酒馆深色主题 + **6 种手绘场景主题**（酒馆 / 卧室 / 酒店 / 办公室 / 森林 / 都市）+ 自定义背景图，弹窗可拖拽调大小，响应式布局 |
| 界面语言 | **中英双语**，右上角全局一键切换（cookie 持久化） |
| 账号 | 注册 / 登录，设置页可修改密码 |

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

## 🤖 对接 AI 后端（设置页）

| 后端 | API 地址填法 | 示例 |
|---|---|---|
| llama.cpp server | `http://IP:端口`（自动补 `/v1/chat/completions`） | `http://127.0.0.1:8088` |
| vLLM | 同 OpenAI 兼容，填 `/v1` 地址 | `http://127.0.0.1:8085` |
| Ollama | 选「Ollama 原生」后端 | `http://127.0.0.1:11434` |
| OpenRouter / OpenAI | 选「OpenAI 兼容」，填 Key | `https://openrouter.ai/api` |

填好后点「获取列表」直接拉取后端可用模型；设置页会**自动探测后端类型**（vLLM / Ollama / llama.cpp / OpenAI）并显示上下文上限等信息。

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
