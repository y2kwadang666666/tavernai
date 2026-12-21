# 🍺 TavernAI — Self-Hosted Roleplay Tavern (PHP + MySQL)

**Version 1.5.2** · Pure PHP + MySQL · Zero Composer dependencies

> A self-hosted, tavern-style AI roleplay chat site — character cards, group chat, world book, long-term memory, local-model backends, AI card generation.
> **Pure PHP + MySQL, zero Composer dependencies** — clone it, point at a database, and it runs. Bilingual UI (English / 中文).

[English](#english) · [中文](#中文)

---

## English

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](https://opensource.org/licenses/MIT)
[![PHP Version](https://img.shields.io/badge/PHP-%3E%3D8.0-purple.svg)]()
[![MySQL](https://img.shields.io/badge/Database-MySQL-orange.svg)]()
[![Zero Dependencies](https://img.shields.io/badge/Dependencies-Zero-brightgreen.svg)]()
[![PRs Welcome](https://img.shields.io/badge/PRs-welcome-brightgreen.svg)]()

A self-hosted, tavern-style AI roleplay chat site, compatible with the Character Tavern / SillyTavern character card format and tavern-style workflow. **Pure PHP + MySQL, zero Composer dependencies** — clone it, point at a database, and it runs. Bilingual UI (English / 中文).

### 🔧 v1.5.2 — world book save fix

**World book save fix.** Saving a world book (worldinfo) failed with `TypeError: array_values(): Argument #1 ($array) must be of type array, string given`. The front-end sends `entries` as a JSON string, but the API treated it as a raw array before calling `array_values()`. v1.5.2 accepts `entries` as either a string or an array, decodes it, and falls back to an empty list on malformed input — so world books save correctly again.

### 🔧 v1.5.1 — hotfix

**Character card import fix.** Importing a character card (or saving/editing one) on a database created by `install.php` failed with `SQLSTATE[42S22] — unknown column 'source_card'`, because the install migration added `cover` / `intro` / `native_lang` but not `source_card` (the column the app reads and writes on every save). v1.5.1 adds `source_card` to the incremental column migration, so both fresh installs and upgraded databases work. If you are already on a v1.5.0 database, simply re-open `install.php` once — the new column is added automatically and your existing data is untouched.

### 🎴 What's new in v1.5.0

**Fate Three-Lives (缘定三生) — AI card generation**: a new one-click "Fate" button on the Character panel rolls a random 8-direction seed (Fantasy / Sci-Fi / Wuxia / Modern / Cthulhu Horror / Historical / Post-Apocalyptic / Xianxia) with a random 1–5 digit number, then asks your **local model** to generate a full character card (name, description, personality, scenario, first message, example dialogue) in two stages. The drawn card shows the suit symbol + number + direction; click "Keep in Library" to import it into your character list, or "Discard" to roll again. **No cloud API, no paid service** — the entire card is written by the model you already have.

**New character creation (新建角色)**: a dedicated "New Character" button on the Character panel lets you build a blank card from scratch — enter a name, description, personality, scenario, first message, upload a portrait — without going through import or the Fate flow. Useful when you want a card that is purely yours.

**Character editing (角色编辑)**: every character card in the list now has an ✏️ edit button. Open it to tweak the name, description, personality, scenario, first message, greeting, or swap the avatar / cover — fixes the previous gap where imported cards had no in-app edit path.

| Fate — roll (random 8-direction seed) | Fate — drawn card | Character editor |
|---|---|---|
| ![Fate Three-Lives — card back with a random number](assets/screenshots/fate-draw-roll.png) | ![Fate Three-Lives — the generated card](assets/screenshots/fate-draw-result.png) | ![Character editor — edit any field](assets/screenshots/character-editor.png) |
| One "Fate" click rolls a direction + number (e.g. Xianxia · 64940) | The local model writes the full card — name / description / personality / scenario / first message / example dialogue | ✏️ opens the same editor used for new cards; change any field and Save |

> **What changed, at a glance**: ① 缘定三生抽卡 (AI card generation) ② 新建角色 (new character from blank) ③ 角色编辑 (in-app edit button on every card). Everything else — world book, chat, group chat, memory, translation, local-model backends — is unchanged from v1.1.0.

---

### ⭐ Chat in your native language — built-in card translation

The single most frustrating thing for **non-English players** is this: you load a character card written in English, and you can't actually *read* the character's personality, description, or first message — so the roleplay never clicks. You're stuck guessing who the character is, or you give up.

TavernAI solves this with **built-in, whole-card translation** — it's a first-class feature, not an afterthought:

| Without TavernAI | With TavernAI |
|---|---|
| Card is in English; you can't read the setup | **One click translates the entire card into your language** (default 中文, or any language by name / code page) |
| You play "blind" — guessing the persona | You **read and roleplay in your native language**; the character's voice, tone and formatting are preserved |
| Translation means a paid API / external tool, and it mangles `{{char}}` markers | Runs on your **local model — free, offline, no external API**, and **keeps `{{user}}`/`{{char}}` placeholders, `*actions*`, quotes, markdown and line breaks** intact |
| Re-translating the same card twice corrupts it | Each card is tagged with `native_lang`; once translated it's **deduped and never re-mangled** |

> **The card can be in any language — what matters is the language *you* speak.** A Spanish, Japanese, Korean or German player can play an English-written character perfectly, in their own language, with no setup wall.

![Bilingual UI — language switch on the login screen](assets/screenshots/login-bilingual.jpg)

*The EN/中文 toggle lives right on the login screen (and stays globally accessible inside the app), so a non-English user can switch to their own language before they even sign in.*

### 🚀 Fast deployment — download and it just works

No Node ecosystem, no build step, no `npm install`, no Docker. TavernAI is **pure PHP + MySQL with zero Composer dependencies**:

- **One-click portable package.** Download the **v1.5.0 portable release** from [GitHub Releases](https://github.com/y2kwadang666666/tavernai/releases/tag/v1.5.0) — it bundles the PHP 8.3 runtime, MySQL 5.7 runtime, the app code, and a one-click `启动酒馆.bat` (Windows). Extract, double-click, done. No PHP, no MySQL, no Composer to install.
- **Source-only path.** Prefer to bring your own PHP/MySQL? Clone this repo, drop into your web root (or run `php -S 0.0.0.0:8989 -t .`), open `install.php` — the database, tables and a default account are created in one click.
- **Nothing to configure by default.** Sensible defaults out of the box; you only touch `.env` if your MySQL isn't on `127.0.0.1:3306`.
- **No build chain, no lockfiles, no node_modules.** The backend is plain PHP + a few lines of cURL — edit a file and it takes effect immediately. No bundler, no cache to bust, no "why did my change not apply".
- **Runs on a single machine, local or LAN.** Point it at your local llama.cpp / vLLM / Ollama and you're chatting in seconds.

> In short: **the fastest path from "download" to "in character"** — grab the portable package, double-click, go.

### ✅ A complete feature release — not a stripped-down demo

This isn't a read-only demo or a work in progress — it's a **feature-complete, day-to-day usable** version. Everything below is **built and working** (not a roadmap):

- **Character cards**: SillyTavern V2/V3 import/export (JSON + embedded PNG), bulk import, favorites, multi-image
- **🎴 Fate Three-Lives (v1.5.0)**: one-click AI card generation — random 8-direction seed + number, local model writes the full card, "Keep in Library" to import
- **✏️ New character / edit (v1.5.0)**: dedicated "New Character" button for blank cards + in-app ✏️ edit on every card
- **🖼️ Character gallery**: per-character image set (avatar / hall cover) with directory bulk-import, **AI image captions** (local model), ⭐ set-as-cover, delete
- **🎯 Avatar auto-match**: point a local image directory in Settings, then let the app **auto-match avatars by character name** (single or batch) — no manual image hunting
- **🗑️ Bulk delete**: multi-select cards in the list and delete them in one action
- **Chat**: SSE token streaming, edit / delete messages, Swipe re-roll (multi-version switch), **rewrite the current message**, **one-click manual summary** of the whole conversation
- **Group chat**: multiple characters on stage, turn-based or random speaker
- **World book**: keyword-triggered + always-on injection, bound to a character or global
- **Memory**: Persona injection + auto conversation summarization (long-term memory, every-N configurable) + key memories (manual / AI-extracted)
- **Local models**: OpenAI-compatible (llama.cpp / vLLM / OpenRouter / OpenAI) + native Ollama, with backend auto-detection
- **Card translation**: whole-card one-click translation into any language (local model, formatting preserved) + **pre-translation report** (pending / already-target / native-skipped / empty)
- **UI**: 6 scene themes, **custom background upload**, resizable modals, **bilingual EN / 中文** one-tap switch
- **Multi-user**: register / login / change password; **user Persona** (name + description)

> The feature set is complete out of the box — this is the real thing.

### 🧠 Long-term memory — it actually remembers, so you can talk for a long time

Most roleplay UIs forget everything the moment the context window fills up — drop a 200-message story and the character suddenly doesn't know who you are or what happened. TavernAI is built so **you can keep talking with a character over a very long arc** without it "losing the plot". Two real mechanisms back this (not UI decoration):

| Mechanism | What it does | Why it matters |
|---|---|---|
| **Rolling summary (剧情回顾 / auto-summary)** | Every `N` messages (configurable, min 5 — e.g. "summarize every 6 messages"), the model produces a ≤300-word plot summary and stores it; the next turn injects it as "summary of earlier events" | The character keeps the **through-line of the whole story** even when early messages roll out of the context window |
| **Key memories (对话记忆)** | Durable facts you pin — manually or **AI-extracted** — are stored and injected as "established facts (character relationships, events, promises, settings)" with an explicit rule: **the character never forgets them** | Critical plot points (who the character really is, what was agreed, who's allied) **never get lost**, regardless of how long the chat runs |

> The point is **long, coherent, ongoing relationships** — the character remembers who you are, what you've done, and what you promised, across hundreds of messages. That's the difference between a "chat" and a "story you can live in for a long time."

| Story Recap (剧情回顾 / auto-summary) | Chat Memory (对话记忆 / key facts) |
|---|---|
| ![Story Recap — summarizing and saving to long-term memory](assets/screenshots/story-recap.png) | ![Chat Memory — AI-extracted key facts](assets/screenshots/chat-memory.jpg) |
| One click reads the whole story and produces a summary that is **saved to long-term memory** and referenced by future chats | Durable facts (who the character really is, alliances, promises, settings) are **AI-extracted** and injected into every reply so the character never forgets them |

### 🎭 Ensemble / mixed-roleplay — the "Guan Gong vs. Qin Qiong" effect

Drop **several characters from completely different worlds into one conversation** and watch the friction. TavernAI's group chat loads **every member's full character card** (description / personality / scenario) into the prompt and, each turn, makes **only one of them speak** — with a hard rule that it stays in its own voice and never speaks for the others or the user.

That combination produces something you can't get from a single-character chat: **the dissonance of incompatible worlds forced to share a table.** A Three-Kingdoms general, a 19th-century count, and a modern AI butler, all in the same room, each arguing from the assumptions of *their own* timeline — the "Guan Gong fights Qin Qiong" (关公战秦琼) feeling where characters from different eras and settings clash and improvise. Because each one is anchored to its own card, **they keep their distinct voices and worldviews instead of bleeding into each other**, so the "anachronism" is a feature, not a bug.

- **Pick any 2+ cards** (round-robin or random turn order — configurable)
- **Every member keeps its own persona** — no character drift, no "everyone sounds the same"
- **The world mismatch is the fun part** — different eras, factions, and settings collide in one shared scene

![Ensemble group chat — characters from different worlds at one table](assets/screenshots/ensemble-chat.jpg)

*Real in-app example: a gothic character, a sci-fi android, a scholar, and an RPG hero — all from different worlds — in one character list, sharing a single conversation.*

### Why TavernAI

If you've run SillyTavern or Character Factory, you've probably hit the same kind of friction. TavernAI is **not** "another ST clone" — it's redesigned for the **local-model + light-deployment** scenario:

| Pain point | Heavyweight tools (ST / CF) | What TavernAI does |
|---|---|---|
| **Heavy install** | Node.js + a wall of npm deps; setting it up eats half an hour, upgrades are a minefield | **Pure PHP + MySQL, zero Composer deps.** If you have PHP, you can run it — `php -S` one-liner starts the server, clone & go |
| **Memory / maintenance** | Full JS front + back, many processes, high footprint; tweaking logic requires knowing React | Backend is just PHP + a few lines of cURL. Logic is transparent, **no build chain** — edit and it takes effect immediately |
| **Backend picky** | Mostly aimed at OpenAI / cloud APIs; local backends unevenly supported | **Auto-detects** the backend type (vLLM / Ollama / llama.cpp / OpenAI), and shows you model list, context limit, and speculative-decoding support at a glance |
| **Context-limit 400** | Long conversations just error out; you truncate by hand | **Auto-trims context** before the request (keeps system + most recent turns), honoring `max_model_len` — long chats stop crashing |
| **Local-model features** | Inconsistent support for reasoning / streaming / speculative decoding | Passes through `reasoning`, true SSE token streaming, detects MTP speculative decoding and adjusts sampling params accordingly |
| **Multi-user** | Usually a single-user local tool | **Built-in accounts** — share one backend across several people, each with their own cards and chats |
| **UI language** | English-first; Chinese is a patch | **Native EN / 中文**, one global toggle top-right, plus **one-click translation of character cards** into any target language |
| **Language wall** | Most cards are written in English; if you can't read them you translate by hand or rebuild the card | **Whole-card translation**: the entire card is translated into your language while **keeping `{{char}}` placeholders, action markers, markdown and line breaks** intact. Runs on your **local model** — no paid API, no network needed |

In one line: **TavernAI turns "the tavern" into a lightweight, transparent, self-hosted web app built for local models** — you don't drag in a Node ecosystem, and you can plug your local llama.cpp / vLLM / Ollama without touching a line of code.

### Features

| Module | What it does |
|---|---|
| Character cards | Create / edit / delete / favorite; **SillyTavern V2/V3 import & export (JSON + embedded PNG)**; PNG cards auto-set as avatar / cover; **✏️ in-app edit on every card** (v1.5.0) |
| **Fate Three-Lives 缘定三生** (v1.5.0) | **One-click AI card generation**: rolls a random 8-direction seed (Fantasy / Sci-Fi / Wuxia / Modern / Cthulhu Horror / Historical / Post-Apocalyptic / Xianxia) + 1–5 digit number, asks the **local model** to write the full card in two stages (core + extension), then "Keep in Library" imports it. No cloud API — uses your existing backend. |
| **New character 新建角色** (v1.5.0) | A dedicated button opens a blank card form — name / description / personality / scenario / first message / portrait — without going through import or Fate. |
| Bulk import | One-line CLI import of a whole directory: `php import_cards.php "path/to/cards" <user_id>` (auto-dedup) |
| Chat | **SSE token-by-token streaming**, edit / delete messages, **re-roll (Swipe version switch ◀▶)** |
| AI backends | Switch anytime: **OpenAI-compatible** (llama.cpp server / vLLM / OpenRouter / OpenAI…), **native Ollama**; auto-detect backend type, one-click fetch model list |
| Group chat | Multiple characters on stage, turn-based or random speaker, each staying in its own card |
| World book | Keyword-triggered + always-on injection, bind to a single character or global |
| Memory | User Persona injection + **auto conversation summarization (long-term memory)** + 📌 key memories (manual / AI-extracted); recent dialogue always takes priority |
| Card translation | **Whole-card one-click translation** into a target language (default ZH-CN, set by language name or code page), preserves placeholders & formatting, runs on the local model |
| UI | Tavern-style dark theme + **6 hand-drawn scene themes** (tavern / bedroom / hotel / office / forest / city) + custom background, resizable modals, responsive layout |
| UI language | **Bilingual EN / 中文**, one global toggle top-right (cookie-persisted) |
| Accounts | Register / login, change password from settings |

### 💬 Output quality — let the local model prove itself

Numbers (context length, token speed) don't tell you what a model actually *writes*. The best evidence is the prose itself. Below are three excerpts from a single ongoing group-chat session — a political negotiation between a Duke, his strategist Iuno, and the scheming Count Viskor — generated on a **local model** through TavernAI. Read them in both languages and judge for yourself:

**① Count Viskor tests the Duke (权谋试探)**

> "Duke… are you trying to test my patience?" Count Viskor let out a short, dry laugh and set his teacup down with a sharp clink. "Those 'rats' in the North are indeed annoying — they gnaw at our border grain and trade routes like locusts. But since you can make me sit here rather than crawl in the mud, I suppose you know those pirates' movements better than anyone." He leaned forward, hands braced on his knees, his gaze like a blade driven straight at you. "I've heard a particularly large pirate fleet has been loitering in the North Sea… if the knights of Wellington cannot give a clear answer soon… perhaps it is our Viskor family who should reconsider the *value* of this northern territory."

中文：
> "公爵大人，您这是在试探我的耐心吗？"西斯科伯爵发出一声短促而干涩的笑，将茶杯重重放下，发出一声清脆的撞击。"北欧的那些'老鼠'确实很烦人，像蝗虫一样啃食着边境的粮食和商队。但既然您能让我坐在这里，而不是在泥地里打滚，想必您比任何人都清楚那些海盗的动向。"他身体微微前倾，双手撑在膝盖上，目光如刀锋般直指你。"我听说最近有一支特别大的海盗船队在北海徘徊……如果惠灵顿领地的骑士团不能尽快给出明确回应……那么，也许该是我们西斯科家族来考虑，是否要重新评估这片北方领地的'价值'了。"

**② Iuno defuses the standoff with a single line (四两拨千斤)**

> As the tension peaked, Iuno stepped forward with a silver tray holding two freshly poured cups of Earl Grey. She did not look at the Count. She set one cup quietly beside you and the other steadily before Viskor — her movements as graceful as a dance, with not a trace of panic, as if the threat had been nothing more than dust in the air. "My lord, the tea gets worse once it cools." Her voice was soft as wind, yet carried an unmistakable calm.

中文：
> 就在气氛剑拔弩张之际，Iuno 轻轻上前一步，手中端着一只银质托盘，上面放着两杯刚泡好的伯爵红茶。她没有看伯爵，而是将一杯轻轻放在你手边，另一杯稳稳递到西斯科伯爵面前——动作优雅得如同舞蹈，没有丝毫慌乱，仿佛刚才的威胁只是空气中无关紧要的尘埃。"伯爵大人，茶凉了就不好喝了。"她的声音轻柔如风，却带着一种不容置疑的冷静。

**③ Iuno delivers the real ultimatum (绵里藏针)**

> Iuno turned to the Count, a flawless, impeccable smile on her face — gentle and indulgent, as if she were truly a noblewoman who cared about a neighbor's plight, rather than a hunter about to swallow his territory. "My lord, the Duke's magnanimity is as boundless as the skies of Wellington. You need not decide now. Political maneuvering takes time; trust takes even more patience. But remember — when the storm comes, when the pirates' sails darken your harbor, when your knights bleed on the border, the door here will remain open for you. Not as a conqueror, but as a… *protector*."

中文：
> Iuno 转身面向西斯科伯爵，脸上挂起一抹完美得无可挑剔的微笑——温柔、包容，仿佛真是一位关切邻邦困境的贵妇，而非即将吞噬对方领地的猎手。"伯爵大人，公爵大人的胸怀，正如惠灵顿领地的天空一样广阔。您无需此刻就做决定。政治的博弈往往需要时间，信任的建立更需要耐心。但请记住——当风暴来临，当海盗的船帆遮蔽您的港口，当您的骑士在边境流血牺牲时，这里的大门永远为您敞开。不是作为征服者，而是作为……'庇护者'。"

> All of this comes straight from a **local model** — no cloud API. If you can write a scene like this, your roleplay has a real story behind it.

### 🎯 Designed for local models from day one

This isn't a generic LLM client that "happens" to support local backends. TavernAI was planned to run on local models from the start, and the backend layer is **built around the real characteristics of local inference engines** — not the convenient assumptions of cloud APIs:

| Local-model characteristic | How TavernAI handles it |
|---|---|
| **Different backends expose different metadata** (vLLM / llama.cpp / Ollama / OpenAI) | `llm_detect()` reads `/v1/models` (`owned_by`) or Ollama `/api/tags` and **auto-identifies the backend type**, so you see exactly what you're connected to |
| **Speculative decoding (MTP / draft models)** | Detects `mtp / draft / speculative` markers in the model metadata — a feature that **only exists on local inference engines** |
| **Inconsistent sampling-parameter support** (vLLM with speculative decoding rejects `min_p`) | `llm_accepts_min_p()` **auto-skips `min_p`** when the backend doesn't accept it — no more 400 errors from a parameter the engine won't take |
| **Hard context limits (8K–64K is typical)** | Before every request, the context is **auto-trimmed to the backend's `max_model_len`** (keeping system + most recent turns), so long conversations stop hitting 400 |
| **Local streaming formats** (SSE / NDJSON) | Native token-by-token streaming for both OpenAI-compatible and Ollama streams |

> The point: **the quirks of local inference are treated as first-class citizens**, not workarounds. If you run llama.cpp, vLLM or Ollama at home, TavernAI is already speaking your engine's language.

### 🔒 Fully supports local model deployment

TavernAI runs entirely on **local models** — llama.cpp, vLLM or Ollama on your own machine. Point the backend at a local port and everything (chats, character cards, world book, long-term memory) stays on your hardware. **No subscription, no cloud API, no external service required.**

### Installation

**Requirements**
- PHP ≥ 8.0 with extensions: `pdo_mysql`, `curl`, `mbstring`, `openssl`
- MySQL 5.7+ / 8.x (utf8mb4)
- One reachable LLM backend (local llama.cpp / vLLM / Ollama, or any OpenAI-compatible API)

**Step 1 — Configure**
```bash
cp .env.example .env
# edit .env and fill in your DB_HOST / DB_PORT / DB_USER / DB_PASS
```

**Step 2 — Deploy** — drop the whole `tavern/` folder into your web root, or use PHP's built-in server:
```bash
php -S 0.0.0.0:8989 -t .
```

**Step 3 — Initialize** — open `http://<host>:<port>/install.php`; when everything is green, click "Enter the Tavern" and log in with the default `admin / admin123`.

> ⚠️ **Security note:** after install, **delete `install.php`** and change the default password.

### Connect an AI backend (Settings page)

| Backend | What to put in the API field | Example |
|---|---|---|
| llama.cpp server | `http://IP:port` (auto-appends `/v1/chat/completions`) | `http://127.0.0.1:8088` |
| vLLM | Same as OpenAI-compatible, use the `/v1` URL | `http://127.0.0.1:8085` |
| Ollama | Choose "Ollama native" backend | `http://127.0.0.1:11434` |
| OpenRouter / OpenAI | Choose "OpenAI-compatible", add your key | `https://openrouter.ai/api` |

After filling it in, click "Fetch list" to pull the backend's available models. The Settings page **auto-detects the backend type** (vLLM / Ollama / llama.cpp / OpenAI) and shows the context limit and other info.

### Card translation (solving the "language wall")

A lot of character cards are written in English, and not being able to read them stalls the experience; conversely, if you write in Chinese but want to play a character who speaks German / French / Japanese, you need the card content switched into that language. TavernAI makes this a first-class action:

- **Whole-card translation, not line-by-line**: it hands the model all fields at once — `name / description / personality / scenario / first_message / example_dialogue / creator_notes / alternate_greetings` — and **preserves `{{user}}` / `{{char}}` placeholders, `*action*` markers, quotes, markdown and line breaks**, with a one-to-one JSON structure, so the character setup is not broken after translation.
- **Free choice of target language**: default is `ZH-CN`; enter a language name (e.g. `Japanese`, `Français`) or a code page (`ja`, `fr`) in settings.
- **Runs on the local model, no cost, no network**: translation uses the same AI backend you configured.
- **Native-card dedup**: each card carries a `native_lang` marker; once translated to a language, clicking again skips it automatically.

![Card translation settings — target language + scan/translate](assets/screenshots/settings-translation.jpg)

*Settings panel: a Default Language field plus a dedicated "AI Card Translation" section — pick the target language (any name or code page), then Scan Pending / Start Translation in one batch.*

In one line: **it doesn't matter what language the card is in — what matters is the language you speak.**

### Project layout

```
tavern/
├── index.php          # entry (routes to cn/en page by language cookie)
├── cn-page.php        # Chinese UI
├── en-page.php        # English UI
├── api.php            # REST + SSE single-entry router
├── install.php        # one-click install (create schema + default account)
├── config.php         # config loader (reads .env)
├── .env.example       # config template
├── import_cards.php   # bulk import cards (CLI)
├── batch_translate.php# bulk translate (CLI)
├── lib/               # db / auth / llm / prompt / character
├── assets/            # style.css, app.js, app-en.js, themes/
└── uploads/           # avatar storage (.gitkeep placeholder)
```

**Database tables**: `users`, `settings`, `characters`, `chats`, `messages`, `worldinfo`, `char_images`, `memories`.

---

## 中文

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](https://opensource.org/licenses/MIT)
[![PHP Version](https://img.shields.io/badge/PHP-%3E%3D8.0-purple.svg)]()
[![MySQL](https://img.shields.io/badge/Database-MySQL-orange.svg)]()
[![Zero Dependencies](https://img.shields.io/badge/Dependencies-Zero-brightgreen.svg)]()
[![PRs Welcome](https://img.shields.io/badge/PRs-welcome-brightgreen.svg)]()

一套自托管的「酒馆类」AI 角色扮演聊天站，兼容 Character Tavern / SillyTavern 的角色卡格式与酒馆式交互习惯。
**纯 PHP + MySQL，零 Composer 依赖**，clone 下来填个数据库配置就能跑，中英双语界面。

### 🔧 v1.5.2 — 世界书保存修复

**世界书保存修复。** 保存世界书时会报 `TypeError: array_values(): Argument #1 ($array) must be of type array, string given`。原因是前端把 `entries` 作为 JSON 字符串发送，而 API 端直接当数组传给 `array_values()` 导致类型不匹配。v1.5.2 让 `entries` 同时兼容字符串和数组两种格式，并对非法输入降级为空列表，世界书可以正常保存了。

### 🔧 v1.5.1 — 修复版

**角色卡导入修复。** 通过 `install.php` 建的库，在导入（或保存 / 编辑）角色卡时会报 `SQLSTATE[42S22] — unknown column 'source_card'`：安装迁移补了 `cover` / `intro` / `native_lang` 三列，却漏了 `source_card`（程序每次存卡都要读写这一列）。v1.5.1 把 `source_card` 加进增量列迁移，全新安装与升级库都能正常工作。**已在 v1.5.0 库上的用户**：重新打开一次 `install.php` 即可，新列会自动补上，原有数据不受任何影响。

### 🎴 v1.5.0 更新了什么

**缘定三生抽卡（AI 生成角色卡）**：角色面板新增一键「🎴 缘定三生」按钮。点一下随机抽一个 8 方向种子（奇幻 / 科幻赛博 / 武侠 / 现代都市 / 克苏鲁恐怖 / 历史架空 / 末世废土 / 仙侠修真）+ 一个 1~5 位随机数字，然后调用你的**本地模型**两阶段生成完整角色卡（姓名 / 描述 / 性格 / 场景 / 开场白 / 示例对话）。牌面上显示方向符号 + 数字，点「收下入库」导入卡库，点「弃牌」重抽。**不经过任何云端 API，不花钱**——整张卡都由你已经接上的本地模型写出来。

**新建角色**：角色面板新增独立的「＋ 新建角色」按钮，不经过导入、不经过抽卡，直接从空白表单开始——填姓名、描述、性格、场景、开场白、上传头像，做一张**完全属于你自己**的卡。

**角色编辑**：角色列表里每一张卡都新增了 ✏️ 编辑按钮，点开可以改姓名 / 描述 / 性格 / 场景 / 开场白 / 大厅介绍 / 头像 / 封面——补上了之前导入卡没有站内编辑入口的缺口。

| 缘定三生 —— 抽牌（随机 8 方向种子） | 缘定三生 —— 抽中后的卡 | 角色编辑器 |
|---|---|---|
| ![缘定三生 —— 牌背随机数字](assets/screenshots/fate-draw-roll.png) | ![缘定三生 —— AI 生成的完整角色卡](assets/screenshots/fate-draw-result.png) | ![角色编辑器 —— 任意字段可改](assets/screenshots/character-editor.png) |
| 点一下"抽一缘"，随机出方向 + 数字（例如：仙侠修真 · 64940） | 本地模型写出完整卡——姓名 / 描述 / 性格 / 场景 / 开场白 / 示例对话 | ✏️ 打开与新卡共用同一个编辑器，改完点保存 |

> **一句话总结**：① 缘定三生抽卡（AI 生成）② 新建角色（空白表单）③ 角色编辑（每张卡 ✏️ 按钮）。其余功能——世界书、聊天、群聊、记忆、翻译、本地模型——与 v1.1.0 完全一致，没有改动。

---

### ⭐ 用母语聊天 —— 自带卡片翻译

对**非英文玩家**来说，最头疼的事就一件：你加载了一张英文写的角色卡，却**读不懂**这个人设、性格、开场白——结果角色扮演根本"对不上味"。你只能瞎猜这个角色是谁，或者干脆放弃。

TavernAI 用**自带的整卡翻译**解决这个问题，它是一个一等公民功能，不是凑数的：

| 没有 TavernAI | 有 TavernAI |
|---|---|
| 卡片是英文，人设读不懂 | **一键把整张卡翻译成你的语言**（默认中文，也可填任意语言名 / 代码页） |
| 只能"盲演"，靠猜人设 | **用母语阅读和扮演**，角色的语气、口吻、格式都保留 |
| 翻译要靠付费 API / 外部工具，还把 `{{char}}` 之类占位符翻乱 | 走**本地模型——免费、离线、不联网**，且**完整保留 `{{user}}`/`{{char}}` 占位符、`*动作*`、引号、markdown 与换行** |
| 同一张卡翻两遍就翻乱了 | 每张卡带 `native_lang` 标记，翻过即**去重、不会再翻乱** |

> **卡片是什么语言不重要，你说什么语言才重要。** 一个说西班牙语 / 日语 / 韩语 / 德语的玩家，照样能用母语完美扮演一张英文角色卡，没有"语言墙"。

![双语界面 —— 登录页的语言切换](assets/screenshots/login-bilingual.jpg)

*中英文切换就在登录页上（进入应用后也全局可点），非英文用户**还没登录**就能先切到自己的语言。*

### 🚀 快速部署 —— 下载下来立刻可用，无需配置

没有 Node 生态、没有构建步骤、没有 `npm install`、没有 Docker。TavernAI 就是**纯 PHP + MySQL，零 Composer 依赖**：

- **一键便携包。** 从 [GitHub Releases](https://github.com/y2kwadang666666/tavernai/releases/tag/v1.5.0) 下载 **v1.5.0 便携包** —— 内含 PHP 8.3 运行时、MySQL 5.7 运行时、应用代码、一键 `启动酒馆.bat`（Windows）。解压、双击、完事。不用装 PHP、不用装 MySQL、不用装 Composer。
- **纯源码路径。** 想自带 PHP/MySQL？clone 本仓库，丢进 Web 根目录（或直接 `php -S 0.0.0.0:8989 -t .`），打开 `install.php` —— 数据库、表、默认账号**一键全自动建好**，不用手动建库建表。
- **默认零配置。** 开箱就有合理默认值，只有当你的 MySQL 不在 `127.0.0.1:3306` 时才需要碰一下 `.env`。
- **没有构建链、没有锁文件、没有 node_modules。** 后端就是纯 PHP + 几行 cURL —— 改一个文件立刻生效，不用打包、不用清缓存、不用纠结"为什么改动没生效"。
- **单机即可跑，本地或局域网都行。** 接上你本地的 llama.cpp / vLLM / Ollama，几秒就能开聊。

> 一句话：**从"下载"到"入戏"最快的路** —— 拿便携包、双击、开聊。

### ✅ 完整功能版本，不是阉割版 / 半成品

这不是个只能看不能用的 demo，而是一个**功能完整、可日常使用**的版本，下面列的都是已经做好、能直接跑的东西（不是 roadmap）：

- **角色卡**：SillyTavern V2/V3 导入导出（JSON + PNG 内嵌卡）、批量导入、收藏、多图
- **🎴 缘定三生抽卡（v1.5.0 新增）**：一键 AI 生成角色卡——随机 8 方向种子 + 数字，本地模型两阶段写完整卡，「收下入库」导入卡库
- **✏️ 新建角色 / 编辑（v1.5.0 新增）**：独立「＋ 新建角色」按钮做空白卡；每张卡都有 ✏️ 编辑按钮
- **聊天**：SSE 流式逐字、消息编辑删除、Swipe 重 roll 多版本切换
- **群聊**：多角色同场、轮流 / 随机发言
- **世界书**：关键词触发 + 常驻注入、绑定单角色或全局
- **记忆**：Persona 注入 + 对话自动摘要（长期记忆）+ 关键记忆手动 / AI 提取
- **本地模型**：OpenAI 兼容（llama.cpp / vLLM / OpenRouter / OpenAI）+ Ollama 原生，自动探测后端
- **卡片翻译**：整卡一键翻译成任意语言（本地模型，保留格式）
- **UI**：6 种场景主题、自定义背景、弹窗拖拽调大小、**中英双语**一键切换
- **多用户**：注册 / 登录 / 改密

> 功能主体已完善，开箱即是完整版。

### 🧠 长期记忆 —— 它真的会记住，所以你能长期交流

大多数角色扮演界面,上下文一满就全忘光——聊到 200 条,角色突然不记得你是谁、之前发生了什么。TavernAI 的设计就是让你**能和一个角色聊很长的时间线**,而不"丢剧情"。背后是两个**真实机制**(不是 UI 摆设)：

| 机制 | 做什么 | 为什么重要 |
|---|---|---|
| **滚动摘要（剧情回顾 / 自动摘要）** | 每 `N` 条消息（可配置，最小 5，例如"每 6 条摘要一次"），模型生成 ≤300 字剧情摘要并存库，下一轮注入为"此前剧情摘要" | 即使早期消息滚出上下文窗口，角色仍保留**整段故事的主线** |
| **关键记忆（对话记忆）** | 你钉住的持久事实——手动或 **AI 自动提取**——存库后注入为"已确立事实（人物关系、事件、约定、设定）"，并带一条明确规则：**人物不会忘记它们** | 关键剧情（角色真实身份、达成的约定、谁是盟友）**永远不会丢**，不管聊多长 |

> 重点是**长期、连贯、持续的关系**——角色记得你是谁、你做过什么、你承诺过什么，跨几百条消息都不忘。这才是"聊天"和"能长期生活在其中的故事"的区别。

| 剧情回顾（Story Recap / 自动摘要） | 对话记忆（Chat Memory / 关键事实） |
|---|---|
| ![剧情回顾 —— 读取并摘要后存入长期记忆](assets/screenshots/story-recap.png) | ![对话记忆 —— AI 提取的关键事实](assets/screenshots/chat-memory.jpg) |
| 一键读取整段故事并生成摘要，**存入长期记忆**，供后续对话引用 | 持久事实（角色真实身份、结盟、约定、设定）由 **AI 自动提取**，每轮回复都注入，角色不会忘记 |

### 🎭 团队混聊 —— 「关公战秦琼」的错位感

把**几张来自完全不同世界的人设**塞进同一套对话里，看它们互相碰撞。酒馆的群聊会把**每个成员的完整角色卡**（描述 / 性格 / 场景）全部载入提示词，每一轮只让**其中一个人发言**——并带一条硬规则：只扮演自己，不替别人、也不替用户说话。

这种组合能产生单角色对话永远给不了的东西：**不同世界被强行拉到同一张桌前的错位感。** 一位三国武将、一位 19 世纪的伯爵、一位现代 AI 管家，同处一室，各自从**自己所处时代与设定的逻辑**出发据理力争——这就是"关公战秦琼"：不同时空、不同阵营的角色互相碰撞、即兴发挥。因为每个人都锚定在自己的卡上，**他们各自保留独立的声音与世界观，不会串味**，所以那种"错位"不是 bug，反而是最大的乐趣所在。

- **任选 2 张及以上角色卡**（轮流 / 随机发言，可配置）
- **每个成员都保持自己的人设**——不会角色漂移，不会"大家都一个腔调"
- **世界观错位正是乐趣所在**——不同时代、阵营、设定在同一场景里撞在一起

### 💬 对话品质 —— 让本地模型自己证明

参数（上下文长度、出字速度）告诉不了你模型实际能**写出**什么。最有说服力的证据就是文字本身。下面三段来自同一场持续进行的群聊——一场公爵、他的谋士 Iuno 与老谋深算的西斯科伯爵之间的政治博弈——全部由**本地模型**通过 TavernAI 生成。中英对照，自己评判：

**① 西斯科伯爵试探公爵（权谋试探）**

> "公爵大人，您这是在试探我的耐心吗？"西斯科伯爵发出一声短促而干涩的笑，将茶杯重重放下，发出一声清脆的撞击。"北欧的那些'老鼠'确实很烦人，像蝗虫一样啃食着边境的粮食和商队。但既然您能让我坐在这里，而不是在泥地里打滚，想必您比任何人都清楚那些海盗的动向。"他身体微微前倾，双手撑在膝盖上，目光如刀锋般直指你。"我听说最近有一支特别大的海盗船队在北海徘徊……如果惠灵顿领地的骑士团不能尽快给出明确回应……那么，也许该是我们西斯科家族来考虑，是否要重新评估这片北方领地的'价值'了。"

English:
> "Duke… are you trying to test my patience?" Count Viskor let out a short, dry laugh and set his teacup down with a sharp clink. "Those 'rats' in the North are indeed annoying — they gnaw at our border grain and trade routes like locusts. But since you can make me sit here rather than crawl in the mud, I suppose you know those pirates' movements better than anyone." He leaned forward, hands braced on his knees, his gaze like a blade driven straight at you. "I've heard a particularly large pirate fleet has been loitering in the North Sea… if the knights of Wellington cannot give a clear answer soon… perhaps it is our Viskor family who should reconsider the *value* of this northern territory."

**② Iuno 一句台词化解僵局（四两拨千斤）**

> 就在气氛剑拔弩张之际，Iuno 轻轻上前一步，手中端着一只银质托盘，上面放着两杯刚泡好的伯爵红茶。她没有看伯爵，而是将一杯轻轻放在你手边，另一杯稳稳递到西斯科伯爵面前——动作优雅得如同舞蹈，没有丝毫慌乱，仿佛刚才的威胁只是空气中无关紧要的尘埃。"伯爵大人，茶凉了就不好喝了。"她的声音轻柔如风，却带着一种不容置疑的冷静。

English:
> As the tension peaked, Iuno stepped forward with a silver tray holding two freshly poured cups of Earl Grey. She did not look at the Count. She set one cup quietly beside you and the other steadily before Viskor — her movements as graceful as a dance, with not a trace of panic, as if the threat had been nothing more than dust in the air. "My lord, the tea gets worse once it cools." Her voice was soft as wind, yet carried an unmistakable calm.

**③ Iuno 道破真正的最后通牒（绵里藏针）**

> Iuno 转身面向西斯科伯爵，脸上挂起一抹完美得无可挑剔的微笑——温柔、包容，仿佛真是一位关切邻邦困境的贵妇，而非即将吞噬对方领地的猎手。"伯爵大人，公爵大人的胸怀，正如惠灵顿领地的天空一样广阔。您无需此刻就做决定。政治的博弈往往需要时间，信任的建立更需要耐心。但请记住——当风暴来临，当海盗的船帆遮蔽您的港口，当您的骑士在边境流血牺牲时，这里的大门永远为您敞开。不是作为征服者，而是作为……'庇护者'。"

English:
> Iuno turned to the Count, a flawless, impeccable smile on her face — gentle and indulgent, as if she were truly a noblewoman who cared about a neighbor's plight, rather than a hunter about to swallow his territory. "My lord, the Duke's magnanimity is as boundless as the skies of Wellington. You need not decide now. Political maneuvering takes time; trust takes even more patience. But remember — when the storm comes, when the pirates' sails darken your harbor, when your knights bleed on the border, the door here will remain open for you. Not as a conqueror, but as a… *protector*."

> 上面这些全部出自**本地模型**，不经过任何云端 API。能写出这样的戏，你的角色扮演背后才真正有故事。

### 🎯 从第一天起就为本地模型设计

这**不是**一个"顺手支持本地后端"的通用 LLM 客户端。TavernAI 从设计之初就计划跑在本地模型上，后端层是**围绕本地推理引擎的真实特性**搭建的——而不是按云端 API 的便利假设来写：

| 本地模型特性 | TavernAI 的处理 |
|---|---|
| **不同后端暴露不同元数据**（vLLM / llama.cpp / Ollama / OpenAI） | `llm_detect()` 读 `/v1/models`（`owned_by`）或 Ollama `/api/tags`，**自动识别后端类型**，你连的是什么一目了然 |
| **投机解码（MTP / draft 模型）** | 检测模型元数据里的 `mtp / draft / speculative` 标记——这是**只有本地推理引擎才有**的特性 |
| **采样参数支持不一致**（vLLM 投机解码不接受 `min_p`） | `llm_accepts_min_p()` 在后端不接受时**自动跳过 `min_p`**——不再因为引擎不认某个参数而 400 |
| **上下文硬限制（常见 8K–64K）** | 每次请求前**按后端 `max_model_len` 自动裁剪上下文**（保留 system + 最近消息），长对话不再 400 |
| **本地流式格式**（SSE / NDJSON） | 对 OpenAI 兼容与 Ollama 两种流都做原生逐字流式 |

> 核心一句话：**本地推理的那些"怪脾气"在这里是一等公民，不是临时补丁。** 你在家跑 llama.cpp、vLLM 或 Ollama，TavernAI 已经在说你的引擎听得懂的话了。

### 🔒 完全支持本地化模型部署

TavernAI 完全跑在**本地模型**上——llama.cpp、vLLM 或 Ollama 都在你自己的机器上。把后端指向本地端口，聊天记录、角色卡、世界书、长期记忆**全部留在你的硬件上**。**无需订阅、无需云端 API、无需任何外部服务。**

### 为什么选它（Why TavernAI）

如果你跑过 SillyTavern 或 Character Factory，大概都遇到过这几类头疼事。TavernAI 不是"又一个 ST 复刻"，它针对**本地模型 + 轻部署**这个场景重新设计：

| 痛点 | 重型方案（ST / CF） | TavernAI 的做法 |
|---|---|---|
| **部署重** | Node.js + 一堆 npm 依赖，装环境半小时起步，升级踩坑 | **纯 PHP + MySQL，零 Composer 依赖**。有 PHP 就能跑，`php -S` 一条命令起服务，clone 即用 |
| **吃内存 / 难维护** | 前后端全 JS，进程多、占用高，改个逻辑要懂 React | 后端就是 PHP + 几行 cURL，逻辑透明，**没有构建链**，改完即生效 |
| **后端挑人** | 主要面向 OpenAI/云端 API，本地后端支持参差 | **自动探测**后端类型（vLLM / Ollama / llama.cpp / OpenAI），拉模型列表、上下文上限、投机解码能力一目了然 |
| **上下文超限 400** | 长对话直接报错，要手动截断 | 请求前**自动裁剪上下文**（保留 system + 最近消息），适配 `max_model_len`，长对话不再崩 |
| **本地模型特性** | 对推理 / 流式 / 投机解码支持不一 | 透传 `reasoning`、SSE 逐字流式、识别 MTP 投机解码并自动调整采样参数 |
| **多用户** | 多为单用户本地工具 | **内置账号系统**，多人共用一套后端、各自角色卡与会话 |
| **界面语言** | 英文为主，汉化靠打补丁 | **原生中英双语**，右上角全局一键切换，角色卡还能**一键翻译成任意目标语言** |
| **语言墙** | 角色卡多为英文，看不懂就要逐句翻 / 重做卡 | **整卡一键翻译**：保留 `{{char}}` 占位符、动作格式、markdown、换行，不破坏角色设定；走**本地模型**不花钱不联网 |

一句话：**TavernAI 把"酒馆"做成了一个轻量、透明、为本地模型而生的自托管 Web 应用**——你不用为它装一个 Node 生态，也不用改代码就能接上你本地的 llama.cpp / vLLM / Ollama。

### 功能总览

| 模块 | 功能 |
|---|---|
| 角色卡 | 新建 / 编辑 / 删除 / 收藏，**SillyTavern V2/V3 卡片导入导出（JSON + PNG 内嵌卡）**，PNG 卡自动设为头像 / 封面；**✏️ 每张卡都有编辑按钮**（v1.5.0） |
| **🎴 缘定三生抽卡**（v1.5.0） | **一键 AI 生成角色卡**：随机抽 8 方向（奇幻 / 科幻赛博 / 武侠 / 现代都市 / 克苏鲁恐怖 / 历史架空 / 末世废土 / 仙侠修真）+ 1~5 位随机数字，本地模型两阶段写完整卡，「收下入库」导入。**不经过云端 API** |
| **＋ 新建角色**（v1.5.0） | 独立按钮打开空白卡表单——姓名 / 描述 / 性格 / 场景 / 开场白 / 头像，不经过导入、不经过抽卡 |
| 批量导入 | 命令行一键导入整个目录：`php import_cards.php "path/to/cards" <user_id>`（自动去重） |
| 🖼️ 角色图库 | 每个角色可挂多张图（头像 / 大厅封面），支持**批量导入目录**、**AI 生成图片说明**（本地模型）、⭐ 设为封面、删除 |
| 🎯 头像自动匹配 | 在设置里配置一个本地图片目录后，一键让程序**按角色名自动匹配头像**（单个或批量），免去手动挑图 |
| 🗑️ 批量删除 | 角色列表勾选多张卡后**批量删除**，不必一张张删 |
| 聊天 | **SSE 流式逐字输出**、消息编辑 / 删除、**重 roll（Swipe 多版本切换 ◀▶）**、**改写当前消息**、**手动一键总结**整段对话 |
| AI 后端 | 多后端随时切换：**OpenAI 兼容**（llama.cpp / vLLM / OpenRouter / OpenAI…）、**Ollama 原生**，自动探测后端类型，一键拉取模型列表 |
| 群聊 | 多角色同场，轮流 / 随机发言，各角色按自己的卡片扮演 |
| 世界书 | 关键词触发 + 常驻注入，支持绑定单角色或全局 |
| 记忆 | 用户 Persona 注入 + **对话自动摘要（长期记忆，可配每 N 条）** + 📌 关键记忆（手动 / AI 提取），最新对话始终优先 |
| 卡片翻译 | 角色卡**整卡一键翻译**成目标语言（默认 ZH-CN，填语言名 / 代码页即可），保留占位符与格式，走本地模型；**翻译前一键统计**哪些卡待翻 / 已是目标语言 / 母语卡跳过 / 空内容 |
| UI | 类酒馆深色主题 + **6 种手绘场景主题** + **自定义背景图上传**，弹窗可拖拽调大小，响应式布局 |
| 界面语言 | **中英双语**，右上角全局一键切换（cookie 持久化） |
| 账号 | 注册 / 登录，设置页可修改密码；**用户人设（Persona）**自定义 |

### 安装

**环境要求**
- PHP ≥ 8.0，启用扩展：`pdo_mysql`、`curl`、`mbstring`、`openssl`
- MySQL 5.7+ / 8.x（utf8mb4）
- 一个可访问的 LLM 后端（本地 llama.cpp / vLLM / Ollama，或任意 OpenAI 兼容 API）

**第 1 步**：`cp .env.example .env`，填写 `DB_HOST / DB_PORT / DB_USER / DB_PASS`

**第 2 步**：把 `tavern/` 放进 Web 根目录，或 `php -S 0.0.0.0:8989 -t .`

**第 3 步**：打开 `http://<host>:<port>/install.php`，全绿后点「进入酒馆」，默认账号 `admin / admin123`。

> ⚠️ **安全提示**：安装完成后请**删除 `install.php`**，并修改默认密码。

### 对接 AI 后端（设置页）

| 后端 | API 地址填法 | 示例 |
|---|---|---|
| llama.cpp server | `http://IP:端口`（自动补 `/v1/chat/completions`） | `http://127.0.0.1:8088` |
| vLLM | 同 OpenAI 兼容，填 `/v1` 地址 | `http://127.0.0.1:8085` |
| Ollama | 选「Ollama 原生」后端 | `http://127.0.0.1:11434` |
| OpenRouter / OpenAI | 选「OpenAI 兼容」，填 Key | `https://openrouter.ai/api` |

填好后点「获取列表」直接拉取后端可用模型；设置页会**自动探测后端类型**并显示上下文上限等信息。

### 卡片翻译（解决"语言墙"）

很多角色卡是英文写的，看不懂就会卡住体验；反过来你写中文、想扮演一个说德语 / 法语 / 日语的角色，也需要把卡片内容切到那个语言。TavernAI 把这件事做成了一个独立动作：

- **整卡翻译，不是逐句硬翻**：一次把 `name / description / personality / scenario / first_message / example_dialogue / creator_notes / alternate_greetings` 全部字段交给模型，**保留 `{{user}}` / `{{char}}` 占位符、`*动作*` 标记、引号、markdown 与换行**，JSON 结构一一对应，翻译完角色设定不被破坏。
- **目标语言自由**：默认 `ZH-CN`，填语言名（`Japanese`、`Français`）或代码页（`ja`、`fr`）即可。
- **走本地模型，不花钱不联网**：用的是你在设置里配的同一个 AI 后端。
- **母语卡去重**：每张卡有 `native_lang` 标记，翻过的卡再点自动跳过。

![卡片翻译设置 —— 目标语言 + 扫描/翻译](assets/screenshots/settings-translation.jpg)

*设置面板：一个"默认语言"输入框，外加独立的"AI 卡片翻译"区——填目标语言（任意语言名或代码页），再一键"扫描待翻译 / 开始翻译"，整批处理。*

一句话：**卡片是什么语言不重要，你说什么语言就行。**

### 目录结构

```
tavern/
├── index.php          # 入口（按语言 cookie 路由到 cn/en 页面）
├── cn-page.php        # 中文界面
├── en-page.php        # 英文界面
├── api.php            # REST + SSE 单入口路由
├── install.php        # 一键安装（建库建表 + 默认账号）
├── config.php         # 配置加载器（读 .env）
├── .env.example       # 配置模板
├── import_cards.php   # 批量导入角色卡（命令行）
├── batch_translate.php# 批量翻译（命令行）
├── lib/               # db / auth / llm / prompt / character
├── assets/            # style.css, app.js, app-en.js, themes/
└── uploads/           # 头像存储（.gitkeep 占位）
```

**数据表**：`users`、`settings`、`characters`、`chats`、`messages`、`worldinfo`、`char_images`、`memories`。

---

## 📄 开源许可

老瓦酒馆（TavernAI）由 Johnson Sun（孙天凯）独立设计与开发，采用 [MIT License](LICENSE) 开源许可证。

Copyright © 2026 Johnson Sun.

欢迎个人及企业自由使用、修改、集成和分发本软件，并按照 MIT 许可证的要求保留版权及许可声明。
