<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>老瓦酒馆</title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Ctext x='2' y='26' font-size='24'%3E%F0%9F%8D%BA%3C/text%3E%3C/svg%3E">
<link rel="stylesheet" href="assets/style.css?v=20261129b">
<script>
function switchLang(v){
  v = (v === 'en') ? 'en' : 'cn';
  document.cookie = 'wb_lang=' + v + '; path=/; max-age=31536000; SameSite=Lax';
  document.body.classList.add('lang-switching');
  setTimeout(function(){ location.replace(location.pathname + location.search); }, 130);
}
</script>
</head>
<body>
<script>window.addEventListener('error', e => { const t = document.getElementById('toast'); if (t) { t.textContent = 'JS错误: ' + e.message; t.className = 'toast err'; } });</script>

<!-- 登录层 -->
<div id="loginView" class="login-view hidden">
  <div class="login-card">
    <div class="login-logo">🍺</div>
    <h1>老瓦酒馆</h1>
    <p class="login-sub">本地角色扮演酒馆 · v<?php echo APP_VERSION; ?></p>
    <input id="loginUser" placeholder="用户名" autocomplete="username">
    <input id="loginPass" type="password" placeholder="密码" autocomplete="current-password">
    <button id="loginBtn" class="btn btn-primary">进入酒馆</button>
    <button id="regBtn" class="btn btn-ghost">注册新账号</button>
    <div class="login-lang" style="margin-top:10px;text-align:center">
      <button class="btn btn-ghost btn-sm" onclick="switchLang('en')" title="Switch to English">🌐 English</button>
    </div>
    <div id="loginMsg" class="login-msg"></div>
  </div>
</div>

<!-- 主应用 -->
<div id="appView" class="app hidden">
  <!-- 侧栏 -->
  <aside class="sidebar">
    <div class="sidebar-title">🍺 老瓦酒馆</div>
    <nav class="side-nav">
      <button class="nav-btn" data-tab="hall">🏛 大厅</button>
      <button class="nav-btn" data-tab="chars">👤 角色</button>
      <button class="nav-btn" data-tab="chats">💬 聊天</button>
      <button class="nav-btn" data-tab="world">📖 世界书</button>
      <button class="nav-btn" data-tab="settings">⚙️ 设置</button>
    </nav>
    <div class="side-panel hidden" id="panelHall">
      <div class="hall-grid" id="hallGrid"></div>
    </div>
    <div class="side-panel" id="panelChars">
      <div class="panel-actions">
        <button class="btn btn-primary btn-sm" id="btnNewChar">＋ 新建角色</button>
        <button class="btn btn-sm" id="btnImport">📥 导入卡片</button>
        <button class="btn btn-sm" id="btnFate" title="缘定三生·命定抽卡：随机抽一张牌，AI 展开成全新角色">🎴 缘定三生</button>
        <input type="file" id="importFile" accept=".json,.png" class="hidden">
      </div>
      <div id="charTopBar" style="margin-bottom:8px"></div>
      <div class="char-batch-bar" id="charBatchBar">
        <label class="chk" title="全选/取消全选当前角色"><input type="checkbox" id="chkSelectAll"> <b>全选</b></label>
        <span class="ci-meta" id="charBatchCount">已选 0 项</span>
        <button class="btn btn-sm" id="btnClearSelection">清空选择</button>
        <button class="btn btn-sm" id="btnBatchAutoMatch">🖼️ 自动匹配图片</button>
        <button class="btn btn-sm danger" id="btnBatchDelete">🗑 批量删除</button>
      </div>
      <div class="char-list" id="charList"></div>
    </div>
    <div class="side-panel hidden" id="panelChats">
      <div class="panel-actions">
        <button class="btn btn-primary btn-sm" id="btnNewChat">＋ 和角色聊天</button>
        <button class="btn btn-sm" id="btnNewGroup">🎭 新建群聊</button>
      </div>
      <div class="chat-list" id="chatList"></div>
    </div>
    <div class="side-panel hidden" id="panelWorld">
      <div class="panel-actions">
        <button class="btn btn-primary btn-sm" id="btnNewWI">＋ 新建世界书</button>
        <button class="btn btn-sm" id="btnImportWI">📥 导入世界书</button>
        <input type="file" id="wiImportFile" accept=".json,.wld,.csv" class="hidden">
      </div>
      <div class="wi-list" id="wiList"></div>
    </div>
    <div class="side-panel hidden" id="panelSettings">
      <div class="settings-form" id="settingsForm"></div>
    </div>
    <div class="side-footer">
      <span id="whoami"></span>
      <button class="btn btn-ghost btn-xs" id="btnLogout">退出</button>
    </div>
  </aside>

  <!-- 聊天区 -->
  <main class="chat-area">
    <header class="chat-header" id="chatHeader">
      <div class="chat-title-wrap">
        <div class="chat-title" id="chatTitle">选择一个角色开始对话</div>
        <div class="chat-sub" id="chatSub"></div>
      </div>
      <button class="btn btn-ghost btn-xs" id="btnFollow" title="跟随输出：生成时自动滚到底部；关闭后可自由查看前文">🔍 跟随</button>
      <button class="btn btn-ghost btn-xs" id="btnImmersive" title="沉浸阅读：隐藏左侧栏，再点一次恢复（Esc 也可退出）">⛶ 沉浸</button>
      <button class="lang-switch-top" onclick="switchLang('en')" title="Switch to English">🌐 English</button>
      <div class="chat-actions hidden" id="chatActions">
        <button class="btn btn-ghost btn-xs" id="btnMem" title="关键记忆（聊久不忘，不劫持剧情引导）">📌 记忆</button>
        <button class="btn btn-ghost btn-xs" id="btnSummary" title="AI 总结之前发生的故事（同时存入长期记忆）">📖 总结剧情</button>
        <button class="btn btn-ghost btn-xs" id="btnRename">✏️</button>
        <button class="btn btn-ghost btn-xs btn-danger" id="btnDelChat">🗑</button>
      </div>
    </header>
    <div class="messages" id="messages">
      <div class="empty-hint">← 从左侧选择角色或会话</div>
    </div>
    <div class="input-bar">
      <textarea id="inputText" rows="1" placeholder="输入消息…（Enter 发送 / Shift+Enter 换行）"></textarea>
      <button class="btn btn-primary" id="btnSend">发送</button>
    </div>
  </main>
</div>

<!-- 角色编辑器 -->
<div class="modal hidden" id="charModal">
  <div class="modal-box modal-lg">
    <div class="modal-head"><span id="charModalTitle">新建角色</span><button class="modal-close" data-close>✕</button></div>
    <div class="modal-body">
      <div class="char-editor">
        <div class="ce-left">
          <div class="avatar-upload" id="avatarBox">
            <img id="avatarPreview" src="" alt="" onerror="this.style.display='none';this.nextElementSibling.style.display=''">
            <span id="avatarHint">点击上传头像</span>
          </div>
          <input type="file" id="avatarFile" accept="image/*" class="hidden">
        </div>
        <div class="ce-right">
          <label>角色名 *<input id="ceName" placeholder="如：Aria"></label>
          <label>角色描述 description<textarea id="ceDesc" rows="4" placeholder="身份、外貌、背景…支持 {{char}} {{user}} 宏"></textarea></label>
          <label>性格 personality<textarea id="cePersona" rows="2"></textarea></label>
          <label>场景 scenario<textarea id="ceScenario" rows="2"></textarea></label>
          <label>大厅介绍（展示卡上的一段简介，留空则自动截取角色描述）<textarea id="ceIntro" rows="2"></textarea></label>
          <label>开场白 first message<textarea id="ceFirst" rows="3"></textarea></label>
          <label>对话示例（每行一轮，格式: {{char}}: ... / {{user}}: ...）<textarea id="ceExample" rows="3"></textarea></label>
          <label>备选开场白（每行一条）<textarea id="ceAlts" rows="2"></textarea></label>
          <details>
            <summary>高级选项</summary>
            <label>覆盖系统提示词 system prompt<textarea id="ceSys" rows="2"></textarea></label>
            <label>Post-history instructions（历史之后注入）<textarea id="cePH" rows="2"></textarea></label>
            <label>作者备注<input id="ceNotes"></label>
          <label>标签（逗号分隔）<input id="ceTags"></label>
          <label class="chk"><input type="checkbox" id="ceNative"> 母语英语（保留原文，不参与 AI 批量翻译）</label>
          </details>
        </div>
      </div>
    </div>
    <div class="modal-foot">
      <button class="btn" data-close>取消</button>
      <button class="btn btn-primary" id="ceSave">保存角色</button>
    </div>
  </div>
</div>

<!-- 缘定三生·命定抽卡 -->
<div class="modal hidden" id="fateModal">
  <div class="modal-box modal-md">
    <div class="modal-head"><span>🎴 缘定三生</span><button class="modal-close" data-close>✕</button></div>
    <div class="modal-body">
      <div class="fate-stage" id="fateStage">
        <div class="fate-card-back" id="fateCardBack">
          <div class="fate-card-back-inner">
            <div class="fate-suit-symbol" id="fateSuitSymbol">🎴</div>
            <div class="fate-number" id="fateNumber">?</div>
            <div class="fate-hint">抽一缘，定三生</div>
          </div>
        </div>
        <div class="fate-card-front hidden" id="fateCardFront">
          <div class="fate-suit-tag" id="fateSuitTag"></div>
          <div class="fate-card-name" id="fateCharName"></div>
          <div class="fate-card-gender" id="fateCharGender"></div>
          <div class="fate-card-body">
            <div class="fate-card-desc" id="fateCharDesc"></div>
            <div class="fate-card-meta" id="fateCharMeta"></div>
          </div>
        </div>
      </div>
      <div class="fate-loading hidden" id="fateLoading">
        <div class="fate-spinner"></div>
        <div>正在展开你的命定角色…</div>
      </div>
    </div>
    <div class="modal-foot">
      <button class="btn" id="fateDiscard" disabled>弃牌</button>
      <button class="btn" id="fateRoll" disabled>🎴 抽一缘</button>
      <button class="btn btn-primary" id="fateAccept" disabled>收下入卡库</button>
    </div>
  </div>
</div>

<!-- 世界书编辑器 -->
<div class="modal hidden" id="wiModal">
  <div class="modal-box modal-lg">
    <div class="modal-head"><span>世界书编辑</span><button class="modal-close" data-close>✕</button></div>
    <div class="modal-body">
      <label>书名<input id="wiTitle"></label>
      <label>绑定角色（留空=全局）
        <select id="wiChar"><option value="">全局（所有角色）</option></select>
      </label>
      <div class="wi-entries" id="wiEntries"></div>
      <button class="btn btn-sm" id="btnAddEntry">＋ 添加条目</button>
    </div>
    <div class="modal-foot">
      <label class="chk"><input type="checkbox" id="wiEnabled" checked> 启用</label>
      <button class="btn" data-close>取消</button>
      <button class="btn btn-primary" id="wiSave">保存</button>
    </div>
  </div>
</div>

<!-- 选择角色弹窗（新建会话/群聊） -->
<div class="modal hidden" id="pickModal">
  <div class="modal-box">
    <div class="modal-head"><span id="pickTitle">选择角色</span><button class="modal-close" data-close>✕</button></div>
    <div class="modal-body"><div class="pick-list" id="pickList"></div></div>
    <div class="modal-foot"><button class="btn" data-close>取消</button><button class="btn btn-primary" id="pickOk">确定</button></div>
  </div>
</div>

<!-- 图库管理弹窗 -->
<div class="modal hidden" id="galModal">
  <div class="modal-box modal-lg">
    <div class="modal-head"><span>🖼 图片管理：<span id="galCharName"></span></span><button class="modal-close" data-close>✕</button></div>
    <div class="modal-body">
      <div class="panel-actions">
        <button class="btn btn-primary btn-sm" id="galUploadBtn">＋ 批量导入图片</button>
        <input type="file" id="galFile" accept="image/*" multiple class="hidden">
        <span class="ci-meta">第一张图默认设为封面；悬停图片可设封面/删除</span>
      </div>
      <div class="gal-grid" id="galGrid"></div>
    </div>
    <div class="modal-foot"><button class="btn" data-close>关闭</button></div>
  </div>
</div>

<!-- 记忆管理弹窗 -->
<div class="modal hidden" id="memModal">
  <div class="modal-box">
    <div class="modal-head"><span>📌 对话记忆</span><button class="modal-close" data-close>✕</button></div>
    <div class="modal-body">
      <p class="mem-hint">关键事实会注入每次对话（人物不会忘记）。记忆只是背景：与你的最新消息冲突时，AI 始终以最新对话为准，不影响你用文字改剧情。</p>
      <div class="mem-list" id="memList"></div>
      <div style="display:flex;gap:6px;margin-top:10px">
        <input id="memInput" placeholder="手动添加一条记忆，如：Aria 已经知道我的真实身份…">
        <button class="btn btn-sm" id="memAdd" style="flex-shrink:0">添加</button>
      </div>
    </div>
    <div class="modal-foot">
      <button class="btn btn-sm btn-primary" id="memExtract">🤖 AI 提取关键事实</button>
      <button class="btn" data-close>关闭</button>
    </div>
  </div>
</div>

<!-- 剧情总结弹窗 -->
<div class="modal hidden" id="recapModal">
  <div class="modal-box modal-lg">
    <div class="modal-head"><span>📖 剧情回顾</span><button class="modal-close" data-close>✕</button></div>
    <div class="modal-body"><div id="recapText" class="recap-text">正在总结…</div></div>
    <div class="modal-foot"><span class="ci-meta">已自动存入长期记忆，角色后续对话会参考</span><button class="btn" data-close>关闭</button></div>
  </div>
</div>

<div id="toast" class="toast hidden"></div>

<script src="assets/modal-resize.js"></script>
<script src="assets/app.js?v=20261130a"></script>
</body>
</html>
