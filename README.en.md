# 🍺 TavernAI — Self-Hosted Roleplay Tavern (PHP + MySQL)

> [中文](README.md) · English

A self-hosted, tavern-style AI roleplay chat site, drawing on the core gameplay of Character Tavern / SillyTavern.
**Pure PHP + MySQL, zero Composer dependencies** — clone it, point at a database, and it runs. Bilingual UI (English / 中文).

---

## Why TavernAI

If you've run SillyTavern or Character Factory, you've probably hit the same kind of friction. TavernAI is **not** "another ST clone" — it's redesigned for the **local-model + light-deployment** scenario:

| Pain point | Heavyweight tools (ST / CF) | What TavernAI does |
|---|---|---|
| **Heavy install** | Node.js + a wall of npm deps; setting it up eats half an hour, upgrades are a minefield | **Pure PHP + MySQL, zero Composer deps.** If you have PHP, you can run it — `php -S` one-liner starts the server, clone & go |
| **Memory / maintenance** | Full JS front + back, many processes, high footprint; tweaking logic requires knowing React | Backend is just PHP + a few lines of cURL. Logic is transparent, **no build chain** — edit and it takes effect immediately |
| **Backend picky** | Mostly aimed at OpenAI / cloud APIs; local backends unevenly supported | **Auto-detects** the backend type (vLLM / Ollama / llama.cpp / OpenAI), and shows you model list, context limit, and speculative-decoding support at a glance |
| **Context-limit 400** | Long conversations just error out; you truncate by hand | **Auto-trims context** before the request (keeps system + most recent turns), honoring `max_model_len` — long chats stop crashing |
| **Local-model features** | Inconsistent support for reasoning / streaming / speculative decoding | Passes through `reasoning`, true SSE token streaming, detects MTP speculative decoding and adjusts sampling params accordingly |
| **Multi-user** | Usually a single-user local tool | **Built-in accounts** — share one backend across several people, each with their own cards and chats. Great for a small team or a shared home box |
| **UI language** | English-first; Chinese is a patch | **Native EN / 中文**, one global toggle top-right, plus **one-click translation of character cards** into any target language |

In one line: **TavernAI turns "the tavern" into a lightweight, transparent, self-hosted web app built for local models** — you don't drag in a Node ecosystem, and you can plug your local llama.cpp / vLLM / Ollama without touching a line of code.

---

## ✨ Features

| Module | What it does |
|---|---|
| Character cards | Create / edit / delete / favorite; **SillyTavern V2/V3 import & export (JSON + embedded PNG)**; PNG cards auto-set as avatar / cover |
| Bulk import | One-line CLI import of a whole directory: `php import_cards.php "path/to/cards" <user_id>` (auto-dedup) |
| Chat | **SSE token-by-token streaming**, edit / delete messages, **re-roll (Swipe version switch ◀▶)** |
| AI backends | Switch anytime: **OpenAI-compatible** (llama.cpp server / vLLM / OpenRouter / OpenAI…), **native Ollama**; auto-detect backend type, one-click fetch model list |
| Group chat | Multiple characters on stage, turn-based or random speaker, each staying in its own card |
| World book | Keyword-triggered + always-on injection, bind to a single character or global |
| Memory | User Persona injection + **auto conversation summarization (long-term memory)** + 📌 key memories (manual / AI-extracted); recent dialogue always takes priority, never hijacks the story |
| Card translation | One-click translate card text into a target language, default ZH-CN, set by language name or code page |
| UI | Tavern-style dark theme + **6 hand-drawn scene themes** (tavern / bedroom / hotel / office / forest / city) + custom background, resizable modals, responsive layout |
| UI language | **Bilingual EN / 中文**, one global toggle top-right (cookie-persisted) |
| Accounts | Register / login, change password from settings |

---

## 🚀 Installation

**Requirements**
- PHP ≥ 8.0 with extensions: `pdo_mysql`, `curl`, `mbstring`, `openssl`
- MySQL 5.7+ / 8.x (utf8mb4)
- One reachable LLM backend (local llama.cpp / vLLM / Ollama, or any OpenAI-compatible API)

### Step 1 — Configure
```bash
cp .env.example .env
# edit .env and fill in your DB_HOST / DB_PORT / DB_USER / DB_PASS
```

### Step 2 — Deploy
Drop the whole `tavern/` folder into your web root (`htdocs` / `www` / an nginx site dir), or just use PHP's built-in server:

```bash
# Option A: Apache / Nginx — put tavern/ in the site root and you're done

# Option B: PHP built-in server (no web server available)
php -S 0.0.0.0:8989 -t .
```

### Step 3 — Initialize
Open `http://<host>:<port>/install.php` in a browser. When everything is green, tables are created — click "Enter the Tavern" and log in with the default `admin / admin123`.

> ⚠️ **Security note:** after install, **delete `install.php`** and change the default password.

---

## 🤖 Connect an AI backend (Settings page)

| Backend | What to put in the API field | Example |
|---|---|---|
| llama.cpp server | `http://IP:port` (auto-appends `/v1/chat/completions`) | `http://127.0.0.1:8088` |
| vLLM | Same as OpenAI-compatible, use the `/v1` URL | `http://127.0.0.1:8085` |
| Ollama | Choose "Ollama native" backend | `http://127.0.0.1:11434` |
| OpenRouter / OpenAI | Choose "OpenAI-compatible", add your key | `https://openrouter.ai/api` |

After filling it in, click "Fetch list" to pull the backend's available models. The Settings page **auto-detects the backend type** (vLLM / Ollama / llama.cpp / OpenAI) and shows the context limit and other info.

---

## 🗂 Project layout

```
tavern/
├── index.php          # entry (routes to cn/en page by language cookie)
├── cn-page.php        # Chinese UI
├── en-page.php        # English UI
├── api.php            # REST + SSE single-entry router
├── install.php        # one-click install (create schema + default account)
├── config.php         # config loader (reads .env)
├── .env.example       # config template
├── .gitignore
├── LICENSE            # MIT
├── README.md          # 中文
├── README.en.md       # English
├── import_cards.php   # bulk import cards (CLI)
├── batch_translate.php# bulk translate (CLI)
├── lib/
│   ├── db.php         # PDO connection
│   ├── auth.php       # auth + user settings
│   ├── llm.php        # OpenAI-compatible / Ollama backend + auto-detect / context trim
│   ├── prompt.php     # prompt assembly (card / world book / persona / summary / macros)
│   └── character.php  # ST V2 card import/export + translation
├── assets/
│   ├── style.css      # dark tavern theme
│   ├── app.js         # Chinese front-end logic (SSE / editor / world book / settings)
│   ├── app-en.js      # English front-end logic
│   ├── lang-switch.js # language switch
│   ├── modal-resize.js# modal resize by dragging
│   └── themes/        # 6 hand-drawn scene themes
└── uploads/           # avatar storage (.gitkeep placeholder)
```

## 🧩 Database tables

`users` (account + Persona), `settings` (backend & generation params), `characters` (cards),
`chats` (sessions, incl. group members & summary), `messages` (messages, incl. swipes),
`worldinfo` (world book), `char_images` (multi-image characters), `memories` (key memories).

## 📄 License

[MIT](LICENSE). Star / Fork / Issue welcome.
