# 🍺 TavernAI — Self-Hosted Roleplay Tavern (PHP + MySQL)

**Version 1.5.2** · Pure PHP + MySQL · Zero Composer dependencies

> [中文](README.md) · English

A self-hosted, tavern-style AI roleplay chat site, compatible with the Character Tavern / SillyTavern character card format and tavern-style workflow.
**Pure PHP + MySQL, zero Composer dependencies** — clone it, point at a database, and it runs. Bilingual UI (English / 中文).

---

## 🔧 v1.5.2 — world book save fix

**World book save fix.** Saving a world book failed with `TypeError: array_values(): Argument #1 ($array) must be of type array, string given`. The front-end sends `entries` as a JSON string while the API expected a raw array, so `array_values()` threw on the string. v1.5.2 accepts `entries` as either a string or an array, decodes it, and falls back to an empty list on malformed input — world books save correctly again.

## 🔧 v1.5.1 — hotfix

**Character card import fix.** Importing (or saving / editing) a character card on a database created by `install.php` failed with `SQLSTATE[42S22] — unknown column 'source_card'`, because the install migration added `cover` / `intro` / `native_lang` but not `source_card`, which the app reads and writes on every save. v1.5.1 adds `source_card` to the incremental column migration, so fresh installs and upgraded databases both work. If you are already on a v1.5.0 database, just re-open `install.php` once — the column is added automatically and your existing data is untouched.

## 🎴 What's new in v1.5.0

**Fate Three-Lives (缘定三生) — AI card generation.** A new one-click "Fate" button on the Character panel rolls a random 8-direction seed (Fantasy / Sci-Fi / Wuxia / Modern / Cthulhu Horror / Historical / Post-Apocalyptic / Xianxia) with a random 1–5 digit number, then asks your **local model** to write a full character card (name, description, personality, scenario, first message, example dialogue) in two stages. The drawn card shows the suit symbol + number + direction; click **"Keep in Library"** to import it into your character list, or **"Discard"** to roll again. **No cloud API, no paid service** — the entire card is written by the local model you already have configured.

**New character creation.** A dedicated **"New Character"** button on the Character panel lets you build a blank card from scratch — name, description, personality, scenario, first message, portrait — without going through import or the Fate flow. Useful when you want a card that is purely yours.

**Character editing.** Every character card in the list now has an **✏️ edit button** that opens the same editor used for new cards — change the name, description, personality, scenario, first message, greeting, avatar, or cover and Save. This closes the previous gap where imported cards had no in-app edit path.

| Fate — roll (random 8-direction seed) | Fate — drawn card | Character editor |
|---|---|---|
| ![Fate Three-Lives — card back with a random number](assets/screenshots/fate-draw-roll.png) | ![Fate Three-Lives — the generated card](assets/screenshots/fate-draw-result.png) | ![Character editor — edit any field](assets/screenshots/character-editor.png) |
| One "Fate" click rolls a direction + number (e.g. Xianxia · 64940) | The local model writes the full card — name / description / personality / scenario / first message / example dialogue | ✏️ opens the same editor; change any field and Save |

> **In one line**: ① Fate card draw (AI generation) ② New character from blank ③ In-app edit button on every card. Everything else — world book, chat, group chat, memory, translation, local-model backends — is unchanged from v1.1.0.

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
| **Language wall** | Most cards are written in English; if you can't read them you translate by hand or rebuild the card | **Whole-card translation**: the entire card is translated into your language while **keeping `{{char}}` placeholders, action markers, markdown and line breaks** intact — the character setup is not destroyed. Translation runs on your **local model**, no paid API, no network needed |

In one line: **TavernAI turns "the tavern" into a lightweight, transparent, self-hosted web app built for local models** — you don't drag in a Node ecosystem, and you can plug your local llama.cpp / vLLM / Ollama without touching a line of code.

---

## ✨ Features

| Module | What it does |
|---|---|
| Character cards | Create / edit / delete / favorite; **SillyTavern V2/V3 import & export (JSON + embedded PNG)**; PNG cards auto-set as avatar / cover; **✏️ in-app edit on every card** (v1.5.0) |
| **Fate Three-Lives 缘定三生** (v1.5.0) | **One-click AI card generation**: rolls a random 8-direction seed (Fantasy / Sci-Fi / Wuxia / Modern / Cthulhu Horror / Historical / Post-Apocalyptic / Xianxia) + 1–5 digit number, asks the **local model** to write the full card in two stages, then "Keep in Library" imports it. No cloud API. |
| **New character 新建角色** (v1.5.0) | A dedicated button opens a blank card form — name / description / personality / scenario / first message / portrait — without going through import or Fate. |
| Bulk import | One-line CLI import of a whole directory: `php import_cards.php "path/to/cards" <user_id>` (auto-dedup) |
| **🖼️ Character gallery** | Per-character image set (avatar / hall cover): directory bulk-import, **AI image captions** (local model), ⭐ set-as-cover, delete |
| **🎯 Avatar auto-match** | Point a local image directory in Settings, then let the app **auto-match avatars by character name** (single or batch) — no manual image hunting |
| **🗑️ Bulk delete** | Multi-select cards in the list and delete them in one action |
| Chat | **SSE token-by-token streaming**, edit / delete messages, **re-roll (Swipe version switch ◀▶)**, **rewrite the current message**, **one-click manual summary** of the whole conversation |
| AI backends | Switch anytime: **OpenAI-compatible** (llama.cpp server / vLLM / OpenRouter / OpenAI…), **native Ollama**; auto-detect backend type, one-click fetch model list |
| Group chat | Multiple characters on stage, turn-based or random speaker, each staying in its own card |
| World book | Keyword-triggered + always-on injection, bind to a single character or global |
| Memory | User Persona injection + **auto conversation summarization (long-term memory, every-N configurable)** + 📌 key memories (manual / AI-extracted); recent dialogue always takes priority, never hijacks the story |
| Card translation | **Whole-card one-click translation** into a target language (default ZH-CN, set by language name or code page), preserves placeholders & formatting, runs on the local model; **pre-translation report** (pending / already-target / native-skipped / empty) — see "Card translation" below |
| UI | Tavern-style dark theme + **6 hand-drawn scene themes** (tavern / bedroom / hotel / office / forest / city) + **custom background upload**, resizable modals, responsive layout |
| UI language | **Bilingual EN / 中文**, one global toggle top-right (cookie-persisted) |
| Accounts | Register / login, change password from settings; **user Persona** (name + description) |

---

## 🚀 Installation

### Option A — Portable Package (one-click, no setup)

The **v1.5.0 portable release** bundles everything you need — no PHP, no MySQL, no Composer to install:

1. Download **`tavernai-v1.5.0-portable.zip`** from [GitHub Releases](https://github.com/y2kwadang666666/tavernai/releases/tag/v1.5.0)
2. Extract to any folder (e.g. `D:\TavernAI`)
3. Double-click **`启动酒馆.bat`** — it starts MySQL (port 3307) + PHP (port 8989) and opens your browser at `http://127.0.0.1:8989/`
4. Log in with `admin / admin123`, then change the password in Settings

> Stop it with **`停止酒馆.bat`**.

**What's inside:** PHP 8.3 runtime · MySQL 5.7 runtime · `tavern/` app code · `启动酒馆.bat` / `停止酒馆.bat` · `README.txt`

---

### Option B — Source (bring your own PHP + MySQL)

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

## 🌐 Card translation (solving the "language wall")

A lot of character cards are written in English, and not being able to read them stalls the experience; conversely, if you write in Chinese but want to play a character who speaks German / French / Japanese, you need the card content switched into that language. TavernAI makes this a first-class action:

- **Whole-card translation, not line-by-line**: it hands the model all fields at once — `name / description / personality / scenario / first_message / example_dialogue / creator_notes / alternate_greetings` — and **preserves `{{user}}` / `{{char}}` placeholders, `*action*` markers, quotes, markdown and line breaks**, with a one-to-one JSON structure, so the character setup is not broken after translation.
- **Free choice of target language**: default is `ZH-CN`; enter a language name (e.g. `Japanese`, `Français`) or a code page (`ja`, `fr`) in settings. Chinese and English are auto-normalized and recognized.
- **Runs on the local model, no cost, no network**: translation uses the same AI backend you configured (llama.cpp / vLLM / Ollama) — no external translation API.
- **Native-card dedup**: each card carries a `native_lang` marker. Once a card has been translated to a language, clicking again skips it automatically (`skipped_native`), so an already-translated card is never re-translated and mangled.

In one line: **it doesn't matter what language the card is in — what matters is the language you speak.**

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

TavernAI is independently designed and developed by Johnson Sun and released under the [MIT License](LICENSE).

Copyright © 2026 Johnson Sun.

Personal and commercial use, modification, integration, and redistribution are permitted in accordance with the MIT License.
