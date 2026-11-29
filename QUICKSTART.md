# TavernAI — 30 秒上手（Quick Start）

本包是**下载即跑**的发布版。你只需要：本机有 **PHP ≥ 8.0**（带 `pdo_mysql`/`curl`/`mbstring`/`openssl` 扩展）和一个 **MySQL**（5.7+ / 8.x）。

## 三种方式，任选其一

### 方式 A：Windows 一键启动（最简单）
1. 确认本机装了 PHP 和 MySQL；
2. 双击 **`start.bat`** —— 它会自动检测 php、用默认配置（`127.0.0.1:3306 / root / 空密码`）启动内置服务器；
3. 浏览器打开它提示的地址（默认 `http://127.0.0.1:8989/install.php`），全绿后点「进入酒馆」，默认账号 **admin / admin123**。

> 如果你的 MySQL 不是 `127.0.0.1:3306 / root / 空密码`，先复制 `.env.example` 为 `.env`，改一下 `DB_HOST / DB_PORT / DB_USER / DB_PASS` 再跑 `start.bat`。

### 方式 B：手动起内置服务器
```bash
php -S 0.0.0.0:8989 -t .
# 浏览器打开 http://127.0.0.1:8989/install.php
```

### 方式 C：Apache / Nginx
把整个 `tavern/` 目录放进 Web 根目录（`htdocs` / `www` / 站点目录），直接访问 `http://<你的域名>/install.php`。

## 装完三件事（安全）
1. **删除 `install.php`**（它只是装库用的，留着有风险）；
2. 登录 admin 后**改密码**；
3. 在「设置」里配上你的 **LLM 后端**（llama.cpp / vLLM / Ollama 的地址），点「获取列表」即可开始聊。

## 目录速览
```
tavern/
├── start.bat        # Windows 一键启动（自动找 php，起内置服务器）
├── QUICKSTART.md    # 本文件
├── index.php        # 入口（按语言 cookie 路由中/英文页面）
├── cn-page.php      # 中文界面
├── en-page.php      # 英文界面
├── install.php      # 一键建库建表 + 默认账号（装完删）
├── config.php       # 读 .env 的配置加载器
├── .env.example     # 配置模板（复制成 .env 改库连接）
├── api.php          # REST + SSE 单入口
├── import_cards.php # 批量导入角色卡
├── batch_translate.php # 批量翻译
├── lib/             # db / auth / llm / prompt / character
├── assets/          # style.css / app.js / app-en.js / 6 主题 / 弹窗拖拽
└── uploads/         # 头像存储
```

> 详细功能介绍见 [README.md](README.md)（中文 + English）。
