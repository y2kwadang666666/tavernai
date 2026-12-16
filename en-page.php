<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Laowa Tavern</title>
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
<script>window.addEventListener('error', e => { const t = document.getElementById('toast'); if (t) { t.textContent = 'JS error: ' + e.message; t.className = 'toast err'; } });</script>

<!-- Login -->
<div id="loginView" class="login-view hidden">
  <div class="login-card">
    <div class="login-logo">🍺</div>
    <h1>Laowa Tavern</h1>
    <p class="login-sub">Local roleplay tavern · v<?php echo APP_VERSION; ?></p>
    <input id="loginUser" placeholder="Username" autocomplete="username">
    <input id="loginPass" type="password" placeholder="Password" autocomplete="current-password">
    <button id="loginBtn" class="btn btn-primary">Enter Tavern</button>
    <button id="regBtn" class="btn btn-ghost">Register</button>
    <div class="login-lang" style="margin-top:10px;text-align:center">
      <button class="btn btn-ghost btn-sm" onclick="switchLang('cn')" title="切换到中文">🌐 中文</button>
    </div>
    <div id="loginMsg" class="login-msg"></div>
  </div>
</div>

<!-- Main app -->
<div id="appView" class="app hidden">
  <aside class="sidebar">
    <div class="sidebar-title">🍺 Laowa Tavern</div>
    <nav class="side-nav">
      <button class="nav-btn" data-tab="hall">🏛 Hall</button>
      <button class="nav-btn" data-tab="chars">👤 Characters</button>
      <button class="nav-btn" data-tab="chats">💬 Chats</button>
      <button class="nav-btn" data-tab="world">📖 World Book</button>
      <button class="nav-btn" data-tab="settings">⚙️ Settings</button>
    </nav>
    <div class="side-panel hidden" id="panelHall">
      <div class="hall-grid" id="hallGrid"></div>
    </div>
    <div class="side-panel" id="panelChars">
      <div class="panel-actions">
        <button class="btn btn-primary btn-sm" id="btnNewChar">＋ New Character</button>
        <button class="btn btn-sm" id="btnImport">📥 Import Card</button>
        <input type="file" id="importFile" accept=".json,.png" class="hidden">
      </div>
      <div id="charTopBar" style="margin-bottom:8px"></div>
      <div class="char-batch-bar" id="charBatchBar">
        <label class="chk" title="Select / deselect all characters"><input type="checkbox" id="chkSelectAll"> <b>Select All</b></label>
        <span class="ci-meta" id="charBatchCount">0 selected</span>
        <button class="btn btn-sm" id="btnClearSelection">Clear Selection</button>
        <button class="btn btn-sm" id="btnBatchAutoMatch">🖼️ Auto-match Images</button>
        <button class="btn btn-sm danger" id="btnBatchDelete">🗑 Delete Selected</button>
      </div>
      <div class="char-list" id="charList"></div>
    </div>
    <div class="side-panel hidden" id="panelChats">
      <div class="panel-actions">
        <button class="btn btn-primary btn-sm" id="btnNewChat">＋ Chat with Character</button>
        <button class="btn btn-sm" id="btnNewGroup">🎭 New Group Chat</button>
      </div>
      <div class="chat-list" id="chatList"></div>
    </div>
    <div class="side-panel hidden" id="panelWorld">
      <div class="panel-actions">
        <button class="btn btn-primary btn-sm" id="btnNewWI">＋ New World Book</button>
        <button class="btn btn-sm" id="btnImportWI">📥 Import</button>
        <input type="file" id="wiImportFile" accept=".json,.wld,.csv" class="hidden">
      </div>
      <div class="wi-list" id="wiList"></div>
    </div>
    <div class="side-panel hidden" id="panelSettings">
      <div class="settings-form" id="settingsForm"></div>
    </div>
    <div class="side-footer">
      <span id="whoami"></span>
      <button class="btn btn-ghost btn-xs" id="btnLogout">Logout</button>
    </div>
  </aside>

  <main class="chat-area">
    <header class="chat-header" id="chatHeader">
      <div class="chat-title-wrap">
        <div class="chat-title" id="chatTitle">Choose a character to start chatting</div>
        <div class="chat-sub" id="chatSub"></div>
      </div>
      <button class="btn btn-ghost btn-xs" id="btnFollow" title="Follow output: auto-scroll during generation; turn off to read freely">🔍 Follow</button>
      <button class="btn btn-ghost btn-xs" id="btnImmersive" title="Immersive reading: hide the sidebar, click again to restore (Esc also exits)">⛶ Immersive</button>
      <button class="lang-switch-top" onclick="switchLang('cn')" title="切换到中文">🌐 中文</button>
      <div class="chat-actions hidden" id="chatActions">
        <button class="btn btn-ghost btn-xs" id="btnMem" title="Key memories (remembered long-term, without hijacking the plot)">📌 Memory</button>
        <button class="btn btn-ghost btn-xs" id="btnSummary" title="AI summarizes what happened (also saved to long-term memory)">📖 Recap</button>
        <button class="btn btn-ghost btn-xs" id="btnRename">✏️</button>
        <button class="btn btn-ghost btn-xs btn-danger" id="btnDelChat">🗑</button>
      </div>
    </header>
    <div class="messages" id="messages">
      <div class="empty-hint">← Select a character or chat from the left</div>
    </div>
    <div class="input-bar">
      <textarea id="inputText" rows="1" placeholder="Type a message… (Enter to send / Shift+Enter for newline)"></textarea>
      <button class="btn btn-primary" id="btnSend">Send</button>
    </div>
  </main>
</div>

<!-- Character editor -->
<div class="modal hidden" id="charModal">
  <div class="modal-box modal-lg">
    <div class="modal-head"><span id="charModalTitle">New Character</span><button class="modal-close" data-close>✕</button></div>
    <div class="modal-body">
      <div class="char-editor">
        <div class="ce-left">
          <div class="avatar-upload" id="avatarBox">
            <img id="avatarPreview" src="" alt="" onerror="this.style.display='none';this.nextElementSibling.style.display=''">
            <span id="avatarHint">Click to upload avatar</span>
          </div>
          <input type="file" id="avatarFile" accept="image/*" class="hidden">
        </div>
        <div class="ce-right">
          <label>Name *<input id="ceName" placeholder="e.g. Aria"></label>
          <label>Description<textarea id="ceDesc" rows="4" placeholder="Identity, appearance, background… supports {{char}} {{user}} macros"></textarea></label>
          <label>Personality<textarea id="cePersona" rows="2"></textarea></label>
          <label>Scenario<textarea id="ceScenario" rows="2"></textarea></label>
          <label>Hall intro (a short blurb shown on the card; auto-truncated from description if empty)<textarea id="ceIntro" rows="2"></textarea></label>
          <label>First message<textarea id="ceFirst" rows="3"></textarea></label>
          <label>Example dialogue (one turn per line: {{char}}: ... / {{user}}: ...)<textarea id="ceExample" rows="3"></textarea></label>
          <label>Alternate greetings (one per line)<textarea id="ceAlts" rows="2"></textarea></label>
          <details>
            <summary>Advanced</summary>
            <label>System prompt<textarea id="ceSys" rows="2"></textarea></label>
            <label>Post-history instructions<textarea id="cePH" rows="2"></textarea></label>
            <label>Creator notes<input id="ceNotes"></label>
            <label>Tags (comma-separated)<input id="ceTags"></label>
            <label class="chk"><input type="checkbox" id="ceNative"> Native language (keep original, skip AI batch translation)</label>
          </details>
        </div>
      </div>
    </div>
    <div class="modal-foot">
      <button class="btn" data-close>Cancel</button>
      <button class="btn btn-primary" id="ceSave">Save Character</button>
    </div>
  </div>
</div>

<!-- World book editor -->
<div class="modal hidden" id="wiModal">
  <div class="modal-box modal-lg">
    <div class="modal-head"><span>World Book Editor</span><button class="modal-close" data-close>✕</button></div>
    <div class="modal-body">
      <label>Book title<input id="wiTitle"></label>
      <label>Bind to character (empty = global)
        <select id="wiChar"><option value="">Global (all characters)</option></select>
      </label>
      <div class="wi-entries" id="wiEntries"></div>
      <button class="btn btn-sm" id="btnAddEntry">＋ Add Entry</button>
    </div>
    <div class="modal-foot">
      <label class="chk"><input type="checkbox" id="wiEnabled" checked> Enabled</label>
      <button class="btn" data-close>Cancel</button>
      <button class="btn btn-primary" id="wiSave">Save</button>
    </div>
  </div>
</div>

<!-- Character picker -->
<div class="modal hidden" id="pickModal">
  <div class="modal-box">
    <div class="modal-head"><span id="pickTitle">Select Character</span><button class="modal-close" data-close>✕</button></div>
    <div class="modal-body"><div class="pick-list" id="pickList"></div></div>
    <div class="modal-foot"><button class="btn" data-close>Cancel</button><button class="btn btn-primary" id="pickOk">OK</button></div>
  </div>
</div>

<!-- Gallery -->
<div class="modal hidden" id="galModal">
  <div class="modal-box modal-lg">
    <div class="modal-head"><span>🖼 Images: <span id="galCharName"></span></span><button class="modal-close" data-close>✕</button></div>
    <div class="modal-body">
      <div class="panel-actions">
        <button class="btn btn-primary btn-sm" id="galUploadBtn">＋ Batch Import Images</button>
        <input type="file" id="galFile" accept="image/*" multiple class="hidden">
        <span class="ci-meta">The first image becomes the cover; hover an image to set cover or delete</span>
      </div>
      <div class="gal-grid" id="galGrid"></div>
    </div>
    <div class="modal-foot"><button class="btn" data-close>Close</button></div>
  </div>
</div>

<!-- Memory manager -->
<div class="modal hidden" id="memModal">
  <div class="modal-box">
    <div class="modal-head"><span>📌 Chat Memory</span><button class="modal-close" data-close>✕</button></div>
    <div class="modal-body">
      <p class="mem-hint">Key facts are injected into every chat (characters won't forget). Memory is background only: when it conflicts with your latest message, the AI always follows the latest dialogue — you can still steer the story with your words.</p>
      <div class="mem-list" id="memList"></div>
      <div style="display:flex;gap:6px;margin-top:10px">
        <input id="memInput" placeholder="Add a memory, e.g. Aria now knows my real identity…">
        <button class="btn btn-sm" id="memAdd" style="flex-shrink:0">Add</button>
      </div>
    </div>
    <div class="modal-foot">
      <button class="btn btn-sm btn-primary" id="memExtract">🤖 Extract Key Facts</button>
      <button class="btn" data-close>Close</button>
    </div>
  </div>
</div>

<!-- Recap -->
<div class="modal hidden" id="recapModal">
  <div class="modal-box modal-lg">
    <div class="modal-head"><span>📖 Story Recap</span><button class="modal-close" data-close>✕</button></div>
    <div class="modal-body"><div id="recapText" class="recap-text">Summarizing…</div></div>
    <div class="modal-foot"><span class="ci-meta">Saved to long-term memory; future chats will reference it</span><button class="btn" data-close>Close</button></div>
  </div>
</div>

<div id="toast" class="toast hidden"></div>

<script src="assets/modal-resize.js"></script>
<script src="assets/app-en.js?v=20261130a"></script>
</body>
</html>
