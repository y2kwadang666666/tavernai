# TavernAI 1.1 发布说明

> **Version 1.1.0** · 纯 PHP + MySQL · 零 Composer 依赖 · 中英双语
>
> 本文档说明：**1.1 更新了什么**、**如何全新安装**、**如何从 1.0 升级**。
> 升级过程**绝不覆盖**你已有的角色、对话、配置、记忆数据。

---

## 一、1.1 更新了什么（Changelog）

相对 1.0.0，1.1 新增/修复 4 项，全部为增量改动，不改变既有功能行为：

### ✨ 新功能

**1. 魔法书（世界书）导入**
- 世界书面板新增「📥 导入世界书 / Import World Book」按钮
- 支持标准 SillyTavern 世界书格式（`.json` / `.wld`）与简易 CSV（关键词制表符分隔内容）
- 导入后条目自动注入对话（与手工新建的世界书行为一致）
- 涉及：`api.php`（`wi_import` 接口）、`lib/character.php`（解析/落库）、`cn/en-page.php`、`assets/app.js`

**2. 聊天阶段状态提示**
- 发送消息后、模型首字返回前，气泡顶部实时显示真实阶段：`⏳ 准备中…` → `⏳ 思考中…`
- 首个字到达后状态行自动淡出，进入逐字正文
- 修复了 `php -S` 内置服务器缓冲 SSE 导致状态提示不可见的问题（`api.php` 关闭输出缓冲 + implicit flush）
- 修复了状态提示引发的 `insertBefore` DOM 异常（`assets/app.js` 节点生命周期防护）
- 涉及：`api.php`（SSE `status` 事件 + 输出缓冲修复）、`assets/app.js`、`assets/style.css`

**3. 自带 4 张演示角色卡（DEMO）**
- **全新安装**时自动写入 4 张原创演示角色（2 男 2 女），带头像，开箱即可体验
  - 女：Noelle、海莉·邦特（傲娇班长）
  - 男：沃尔特·奥尔德里奇（画家王子）、Elliot 'Eli' Hawke
- 头像随包附带（`demo/` 目录），安装时自动落盘到 `uploads/demo/`
- **仅在全新安装且无任何角色数据时写入**，绝不重复、绝不覆盖已有内容

### 🔧 修复

**4. 登录页版本号显示回归**
- 修复 1.0.0 引入的问题：`index.php` 入口未加载 `config.php` 导致 `APP_VERSION` 未定义、登录页下半截（输入框/按钮）丢失
- 登录页现正确显示版本 v1.1.0（中英双语）

### 涉及文件
| 文件 | 改动 |
|---|---|
| `api.php` | 新增 `wi_import` 接口；SSE `status` 事件 + 输出缓冲修复 |
| `lib/character.php` | 世界书解析/落库函数 |
| `install.php` | 全新安装时写入 4 张 DEMO 卡 + 头像落盘（幂等） |
| `demo_cards.php` | **新增**：4 张 DEMO 角色种子数据 |
| `demo/` | **新增**：4 张 DEMO 头像（noelle / hailey / walter_aldridge / elliot_eli_hawke） |
| `index.php` | 修复 `APP_VERSION` 加载回归 |
| `cn-page.php` / `en-page.php` | 世界书导入按钮 + 版本号 v1.1.0 |
| `assets/app.js` | 世界书导入上传 + 聊天状态提示 |
| `assets/style.css` | 状态提示样式 |
| `config.php` | `APP_VERSION` 1.0.0 → 1.1.0 |
| `README.md` / `README.en.md` | 版本号同步 1.1.0 |
| `docs/FEATURES.md` | **新增**：各功能完整定义（实现原理 / 涉及模块 / 约束） |

---

## 二、如何全新安装（Fresh Install）

适用于**首次部署**或**全新数据库**。

### 前置要求
- PHP 8.1+（含 pdo_mysql、curl）
- MySQL 5.7+ / MariaDB
- 已按 `README.md` 配好 `.env`（数据库连接、`DB_NAME` 等）

### 步骤
1. 解压 1.1 发布包，确认 `tavern/` 目录结构完整
2. 配置 `tavern/.env`（复制 `.env.example` 修改数据库连接）
3. 启动 PHP 服务，浏览器访问 `http://<host>:<port>/install.php`
   - 自动：建库建表 → 创建默认账号 `admin / admin123` → **写入 4 张 DEMO 角色**（头像落盘 `uploads/demo/`）
4. 点击「进入酒馆 →」，用 `admin / admin123` 登录
5. **立即修改默认密码**（设置 → 修改密码），并删除 `install.php`（安全）

> 全新安装后大厅会直接出现 4 张演示角色，点开即可体验聊天 / 群聊 / 世界书 / 记忆。

---

## 三、如何从 1.0 升级（Upgrade）

> ⚠️ **核心保证：升级只更新代码，不触碰你的任何数据。**
> 你的角色卡、对话历史、世界书、记忆、账号、设置**全部原样保留**。

### 升级方式（推荐：覆盖代码文件，保留数据目录）

1. **备份**（保险起见）：
   - 备份数据库：`mysqldump -u<user> -p <你的DB名> > backup.sql`
   - 备份 `uploads/` 目录（你的头像/图片都在里面）

2. **覆盖代码**：用 1.1 发布包里的**代码文件**覆盖 1.0 的对应文件：
   ```
   tavern/
   ├── api.php            ← 覆盖（1.1 新增导入+状态提示+缓冲修复）
   ├── index.php          ← 覆盖（1.1 修复版本号回归）
   ├── install.php        ← 覆盖（1.1 新增 DEMO 种子逻辑，幂等）
   ├── config.php         ← 覆盖（版本 1.1.0）
   ├── cn-page.php        ← 覆盖
   ├── en-page.php        ← 覆盖
   ├── lib/character.php  ← 覆盖
   ├── assets/app.js      ← 覆盖
   ├── assets/style.css   ← 覆盖
   ├── README.md / README.en.md  ← 覆盖
   ├── demo_cards.php     ← 新增（DEMO 种子数据）
   ├── demo/              ← 新增（4 张 DEMO 头像）
   ├── docs/              ← 新增（FEATURES.md）
   ├── UPGRADE.md         ← 新增（本文件）
   ```
   **不要覆盖**：`uploads/`（你的图片）、`.env`（你的数据库配置）、数据库本身。

3. **数据库：无需手动改结构**。1.1 没有新增/变更数据表结构（世界书/记忆等表 1.0 已有）。
   - `install.php` 的增量列逻辑（`cover` / `intro`）本就是幂等的，老库重复执行自动跳过。
   - **DEMO 种子不会触发**：升级场景下你的 `characters` 表已有角色，`install.php` 检测到"已有角色数据"会**自动跳过** DEMO 写入（日志显示「检测到已有角色数据，跳过演示卡写入」）。所以你**不会**被塞入 4 张 DEMO 卡。
   - 如果你**想**在升级后也看看 4 张 DEMO 卡：登录后台，手动新建或导入即可；或清空角色表后重跑 `install.php`（**这会丢失你的角色，除非已备份**，通常不建议）。

4. **浏览器强刷**（Ctrl+F5）加载新版 JS/CSS（版本号缓存已更新）。

5. 验证：
   - 登录页显示 `v1.1.0`
   - 世界书面板出现「📥 导入世界书」按钮
   - 发一条消息，看到 `⏳ 准备中… → ⏳ 思考中…` 阶段提示

### 升级安全检查清单
| 项 | 状态 |
|---|---|
| 角色卡数据 | ✅ 保留（`characters` 表不动） |
| 对话历史 | ✅ 保留（`chats`/`messages` 不动） |
| 世界书 | ✅ 保留（`worldinfo` 不动） |
| 记忆 | ✅ 保留（`memories` 不动） |
| 账号/设置 | ✅ 保留（`users`/`settings` 不动） |
| 头像图片 | ✅ 保留（`uploads/` 不覆盖） |
| DEMO 卡 | ⛔ 升级**不会**自动塞入（已有角色即跳过） |

---

## 四、回滚（如需）

1.1 是增量改动，回滚只需：
1. 还原数据库备份（若有改动）
2. 用 1.0 发布包代码覆盖回去
3. 删除 1.1 新增文件：`demo_cards.php` / `demo/` / `docs/` / `UPGRADE.md`

> 由于 1.1 未改任何数据表结构，回滚无数据迁移负担。
