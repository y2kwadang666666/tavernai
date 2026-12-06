/* TavernAI 前端逻辑 */
'use strict';

// ================= Tools =================
const $ = (s, p = document) => p.querySelector(s);
const $$ = (s, p = document) => [...p.querySelectorAll(s)];

function esc(s) {
  return (s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
/** 轻量 Markdown：*斜体* **粗体** `代码` + 换行 */
function md(s) {
  let t = esc(s);
  t = t.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
  t = t.replace(/(^|[^*])\*([^*\n]+)\*/g, '$1<em>$2</em>');
  t = t.replace(/`([^`]+)`/g, '<code>$1</code>');
  return t;
}
let toastTimer;
function toast(msg, isErr = false) {
  const el = $('#toast');
  el.textContent = msg;
  el.className = 'toast' + (isErr ? ' err' : '');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => el.classList.add('hidden'), 3200);
}

async function api(action, data = null, method = null) {
  const opt = { method: method || (data ? 'POST' : 'GET'), headers: {} };
  if (data instanceof FormData) { opt.method = 'POST'; opt.body = data; }
  else if (data) { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(data); }
  // 兼容 'xxx&id=3' 风格：只编码 action 名，参数原样附加
  const norm = action.replace('&', '?');
  const qIdx = norm.indexOf('?');
  const act = qIdx === -1 ? norm : norm.slice(0, qIdx);
  const qs  = qIdx === -1 ? '' : '&' + norm.slice(qIdx + 1);
  const r = await fetch('api.php?action=' + encodeURIComponent(act) + qs, opt);
  if (r.status === 401 && state.user) { location.reload(); return; }
  const j = await r.json().catch(() => ({ error: 'Response parse failed' }));
  if (!r.ok) throw new Error(j.error || ('HTTP ' + r.status));
  return j;
}

// 媒体路径：uploads/ 直接用；绝对路径走 media 代理
function mediaSrc(p) {
  if (!p) return '';
  return /^uploads\//.test(p) ? p : 'api.php?action=media&p=' + encodeURIComponent(p);
}

// 把 media_roots 归一化为人类可读的 JSON 数组文本（兼容历史上被双重编码的脏数据）
function mediaRootsText(v) {
  let x = v;
  for (let i = 0; i < 3 && typeof x === 'string'; i++) {
    try { x = JSON.parse(x); } catch { break; }
  }
  return JSON.stringify(Array.isArray(x) ? x : []);
}

// 解析默认图片目录设置（JSON 数组，取第一个）
function getAutoMatchDir() {
  try {
    const arr = JSON.parse(state.settings.auto_image_dir || '[]');
    if (Array.isArray(arr) && arr.length && arr[0]) return arr[0].trim();
  } catch { }
  return '';
}

// 解析媒体路径的扩展名
function getMediaExt(p) {
  if (!p) return '';
  const m = p.replace(/\\/g, '/').match(/[.\?]?([a-zA-Z0-9_-]{2,15})(?:[?&]|$)/);
  return m && m[1] ? m[1].toLowerCase() : '';
}

// ================= Status =================
const state = {
  user: null, chars: [], chats: [], wi: [], settings: {},
  chat: null, messages: [], editingCharId: null, editingChatId: null,
  editingWiId: null, genAbort: null, generating: false,
  pickMode: null, // 'chat' | 'group',
  selectedCharIds: [],
};

// ================= Log In =================
async function tryLogin(u, p, register) {
  $('#loginMsg').textContent = '';
  try {
    const j = await api(register ? 'register' : 'login', { username: u, password: p });
    state.user = j.user;
    enterApp();
  } catch (e) { $('#loginMsg').textContent = e.message; }
}
$('#loginBtn').onclick = () => tryLogin($('#loginUser').value.trim(), $('#loginPass').value, false);
$('#regBtn').onclick = () => tryLogin($('#loginUser').value.trim(), $('#loginPass').value, true);
$('#loginPass').addEventListener('keydown', e => { if (e.key === 'Enter') $('#loginBtn').click(); });
$('#btnLogout').onclick = async () => { await api('logout'); location.reload(); };

async function enterApp() {
  document.body.classList.add('app-ready');
  $('#loginView').classList.add('hidden');
  $('#appView').classList.remove('hidden');
  $('#whoami').textContent = state.user.username;
  await Promise.all([loadChars(), loadChats(), loadWI(), loadSettings()]);
  renderCharList(); renderChatList(); renderWIList(); renderSettings();
  applyTheme();
  applyFontSize();
  // 默认落在「Hall」
  $$('.nav-btn').find(b => b.dataset.tab === 'hall')?.click();
  renderHall();
}

// ================= Scene Theme =================
const THEMES = [
  { id: 'tavern',  name: '🍺 Classic Tavern' },
  { id: 'bedroom', name: '🛏 Bedroom' },
  { id: 'hotel',   name: '🏨 Hotel' },
  { id: 'office',  name: '💼 Office' },
  { id: 'forest',  name: '🌲 Forest' },
  { id: 'city',    name: '🌃 City Night' },
];
function applyTheme() {
  const t = state.settings.theme || 'tavern';
  document.body.dataset.theme = THEMES.some(x => x.id === t) ? t : 'tavern';
  const bg = state.settings.bg_custom || '';
  document.body.classList.toggle('custom-bg', !!bg);
  if (bg) document.body.style.setProperty('--user-scene', `url('${bg}')`);
}
// Chat body font size（设置里可调）
function applyFontSize() {
  const px = Math.min(26, Math.max(12, parseInt(state.settings.font_size, 10) || 16));
  document.documentElement.style.setProperty('--fs-msg', px + 'px');
  state.settings.font_size = String(px);
}

// ================= Hall（展示卡） =================
function renderHall() {
  const grid = $('#hallGrid');
  grid.innerHTML = state.chars.map(c => {
    const intro = (c.intro && c.intro.trim()) || (c.description || '').slice(0, 140);
    const tags = (JSON.parse(c.tags || '[]') || []).slice(0, 4);
    const img = c.cover || c.avatar || '';
    return `
    <div class="hall-card" data-id="${c.id}">
      <div class="hall-img">${img ? `<img src="${esc(mediaSrc(img))}" loading="lazy" onerror="this.replaceWith(Object.assign(document.createElement('div'),{className:'hall-img-empty',innerHTML:'🍺'}))">` : '<div class="hall-img-empty">🍺</div>'}</div>
      <div class="hall-body">
        <div class="hall-name">${esc(c.name)} ${c.favorite == 1 ? '<span class="fav-on">★</span>' : ''}</div>
        <div class="hall-intro">${esc(intro) || '（No intro yet — edit it on the character page）'}</div>
        <div class="hall-tags">${tags.map(t => `<span>${esc(t)}</span>`).join('')}</div>
        <div class="hall-btns">
          <button class="btn btn-primary btn-sm act-chat">💬 Enter Chat</button>
          <button class="btn btn-sm act-gal" title="Import / manage images">🖼 Images</button>
          <button class="btn btn-ghost btn-sm act-edit" title="Edit Character">✏️</button>
        </div>
      </div>
    </div>`;
  }).join('') || '<div class="empty-hint" style="padding:30px">No characters yet — create one or import a SillyTavern card on the Characters page</div>';

  $$('.hall-card', grid).forEach(el => {
    const id = +el.dataset.id;
    const enterChat = () => openChatWithChar(id);
    // 点图片或卡片主体 = Enter Chat；按钮各自生效
    el.querySelector('.hall-img').onclick = enterChat;
    el.querySelector('.hall-name').onclick = enterChat;
    el.querySelector('.act-chat').onclick = enterChat;
    el.querySelector('.act-gal').onclick = () => openGallery(id);
    el.querySelector('.act-edit').onclick = () => openCharEditor(id);
  });
}

// ================= 图库管理 =================
let galCharId = null;
async function openGallery(charId) {
  galCharId = charId;
  const c = state.chars.find(x => x.id === charId);
  $('#galCharName').textContent = c ? c.name : '';
  $('#galFile').value = '';
  $('#galModal').classList.remove('hidden');
  await renderGallery();
}
async function renderGallery() {
  const j = await api('gallery_list&character_id=' + galCharId);
  const grid = $('#galGrid');
  grid.innerHTML = j.images.map(im => `
  <div class="gal-item" data-id="${im.id}">
    <img src="${esc(im.path)}" loading="lazy">
    <input type="text" class="gal-cap" placeholder="Image caption…" value="${esc(im.caption || '')}">
    <div class="gal-acts">
      <button class="gal-cover" title="Set as hall cover">⭐ Cover</button>
      <button class="gal-del" title="Delete">🗑</button>
    </div>
  </div>`).join('') || '<div class="ci-meta" style="padding:8px">No images yet — click above to import</div>';

  $$('.gal-item', grid).forEach(el => {
    const id = +el.dataset.id;
    el.querySelector('.gal-del').onclick = async () => {
      if (!confirm('Delete this image？')) return;
      await api('gallery_delete&id=' + id);
      renderGallery();
    };
    el.querySelector('.gal-cover').onclick = async () => {
      await api('gallery_set_cover&id=' + id);
      await loadChars(); renderHall();
      toast('Set as hall cover');
    };
    el.querySelector('.gal-cap').addEventListener('change', async e => {
      await api('gallery_caption', { id, caption: e.target.value });
      toast('Caption saved');
    });
  });
}
$('#galUploadBtn').onclick = () => $('#galFile').click();
$('#galFile').onchange = async e => {
  const files = [...e.target.files];
  if (!files.length) return;
  toast('Uploading ' + files.length + ' …');
  const fd = new FormData();
  fd.append('character_id', galCharId); fd.append('action', 'gallery_upload');
  files.forEach(f => fd.append('files[]', f));
  try {
    const j = await api('gallery_upload', fd);
    toast('Imported ' + j.saved + ' images');
    await loadChars(); renderHall(); renderGallery();
  } catch (err) { toast(err.message, true); }
  e.target.value = '';
};

// ================= Memory Manager =================
let memChatId = null;
async function openMem() {
  memChatId = state.chat?.id;
  if (!memChatId) return toast('Open a chat first', true);
  $('#memModal').classList.remove('hidden');
  await renderMemList();
}
async function renderMemList() {
  const j = await api('mem_list&chat_id=' + memChatId);
  const box = $('#memList');
  box.innerHTML = j.memories.map(m => `
  <div class="mem-item" data-id="${m.id}">
    <span class="mem-src">${m.source === 'auto' ? '🤖' : '📌'}</span>
    <span class="mem-txt">${esc(m.content)}</span>
    <button class="mem-del" title="Delete">✕</button>
  </div>`).join('') || '<div class="ci-meta" style="padding:6px">No memories yet — add one manually or let AI extract.</div>';
  $$('.mem-item', box).forEach(el => {
    el.querySelector('.mem-del').onclick = async () => {
      await api('mem_delete&id=' + el.dataset.id);
      renderMemList();
    };
  });
}
$('#btnMem').onclick = openMem;
$('#memAdd').onclick = async () => {
  const v = $('#memInput').value.trim();
  if (!v) return;
  await api('mem_add', { chat_id: memChatId, content: v });
  $('#memInput').value = '';
  renderMemList();
};
$('#memExtract').onclick = async () => {
  toast('AI Extracting key facts…');
  try {
    const j = await api('mem_extract&chat_id=' + memChatId);
    toast('Extracted ' + j.added + ' memories');
    renderMemList();
  } catch (e) { toast(e.message, true); }
};

// ================= 侧栏 Tab =================
$$('.nav-btn').forEach(b => b.onclick = () => {
  $$('.nav-btn').forEach(x => x.classList.toggle('active', x === b));
  const map = { hall: '#panelHall', chars: '#panelChars', chats: '#panelChats', world: '#panelWorld', settings: '#panelSettings' };
  Object.values(map).forEach(s => $(s).classList.add('hidden'));
  $(map[b.dataset.tab]).classList.remove('hidden');
  if (b.dataset.tab === 'hall') renderHall();
});

// ================= Character =================
async function loadChars() {
  const j = await api('char_list');
  state.chars = j.characters;
  state.selectedCharIds = [];
}
function renderCharList() {
  const box = $('#charList');
  box.innerHTML = state.chars.map(c => `
  <div class="char-item" data-id="${c.id}">
    <input type="checkbox" class="char-select ${state.selectedCharIds.includes(c.id) ? 'checked' : ''}" value="${c.id}">
    <img src="${c.avatar ? esc(mediaSrc(c.avatar)) : 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 42 42"><rect width="42" height="42" fill="%232b211a"/><text x="21" y="28" text-anchor="middle" font-size="18" fill="%23d4a24e">' + esc(c.name[0] || '?') + '</text></svg>')}">
    <div class="ci-body"><div class="ci-name">${esc(c.name)}</div>
    <div class="ci-meta">${esc((JSON.parse(c.tags || '[]') || []).join(', ')) || esc(c.creator_notes || '')}</div></div>
    <div class="ci-acts">
      <button class="act-fav ${c.favorite == 1 ? 'fav-on' : ''}" title="Favorite">★</button>
      <button class="act-export" title="Export ST Card">⬇</button>
      <button class="act-del" title="Delete">🗑</button>
    </div>
  </div>`).join('') || '<div style="color:var(--text-dim);font-size:12px;padding:10px">No characters yet — click above to create or import</div>';

  // 批量工具条使用 index.php 里的静态 #charBatchBar，避免重复 ID

  $$('.char-item', box).forEach(el => {
    const id = +el.dataset.id;
    el.onclick = e => {
      const cb = e.target.closest('.char-select');
      if (cb) return; // 点击复选框时只切换选中状态
      if (e.target.closest('.ci-acts')) {
        const btn = e.target.closest('button');
        if (btn.classList.contains('act-fav')) api('char_fav&id=' + id).then(loadChars).then(renderCharList);
        if (btn.classList.contains('act-export')) location.href = 'api.php?action=char_export&id=' + id;
        if (btn.classList.contains('act-del') && confirm('Delete this character? (chat history is kept)'))
          api('char_delete&id=' + id).then(() => {
            state.selectedCharIds = state.selectedCharIds.filter(x => x !== id);
            loadChars().then(renderCharList);
          });
        return;
      }
      openChatWithChar(id);
    };
  });

  // 绑定选择框
  $$('.char-select', box).forEach(cb => {
    cb.addEventListener('change', () => {
      const v = cb.value;
      const arr = state.selectedCharIds.map(Number);
      if (arr.includes(+v)) {
        state.selectedCharIds = arr.filter(x => x !== +v);
      } else {
        state.selectedCharIds.push(+v);
      }
      updateBatchBar();
    });
  });

  updateBatchBar();
}
function updateBatchBar() {
  const cnt = $('#charBatchCount');
  if (cnt) cnt.textContent = 'Selected ' + state.selectedCharIds.length;
  // 全选复选框：与当前选中数同步（Select All/部分/未选）
  const all = $('#chkSelectAll');
  if (all) {
    const total = state.chars.length;
    all.checked = total > 0 && state.selectedCharIds.length === total;
    all.indeterminate = state.selectedCharIds.length > 0 && state.selectedCharIds.length < total;
  }
}
// Select All / 取消全选（批量栏常驻，不隐藏）
$('#chkSelectAll').addEventListener('change', e => {
  if (e.target.checked) {
    state.selectedCharIds = state.chars.map(c => c.id);
  } else {
    state.selectedCharIds = [];
  }
  $$('.char-select').forEach(cb => { cb.checked = e.target.checked; });
  updateBatchBar();
});
// Delete Selected（工具条在 #charList 外面，绑定到 document 才能捕获）
document.addEventListener('click', e => {
  if (e.target.closest('#btnBatchDelete')) {
    if (!state.selectedCharIds.length) return;
    if (!confirm('Delete selected ' + state.selectedCharIds.length + ' characters？')) return;
    const ids = state.selectedCharIds.join(',');
    api('char_batch_delete&ids=' + ids).then(() => {
      toast('Deleted ' + state.selectedCharIds.length + ' characters');
      state.selectedCharIds = [];
      loadChars().then(renderCharList);
    }).catch(err => toast(err.message, true));
  }
  if (e.target.closest('#btnBatchAutoMatch')) {
    if (!state.selectedCharIds.length) {
      toast('Select characters to match first'); return;
    }
    runBatchAutoMatch();
  }
  if (e.target.closest('#btnClearSelection')) {
    state.selectedCharIds = [];
    renderCharList();
  }
});
async function runBatchAutoMatch() {
  toast('Auto-matching images for selected characters…');
  const dir = getAutoMatchDir();
  if (!dir) {
    toast('Configure the default image folder in Settings first', true);
    return;
  }
  const j = await api('char_auto_match', { ids: state.selectedCharIds });
  toast('Match complete: success ' + j.matched + ' / ' + j.total + ' cards');
  await loadChars(); renderCharList();
  renderHall();
}

// Character Editor
function openCharEditor(id = null) {
  state.editingCharId = id;
  const c = id ? state.chars.find(x => x.id === id) : null;
  $('#charModalTitle').textContent = c ? 'Edit Character：' + c.name : 'New Character';
  const fill = async () => {
    let full = c;
    if (id) full = (await api('char_get&id=' + id)).character;
    $('#ceName').value = full.name || '';
    $('#ceDesc').value = full.description || '';
    $('#cePersona').value = full.personality || '';
    $('#ceScenario').value = full.scenario || '';
    $('#ceIntro').value = full.intro || '';
    $('#ceFirst').value = full.first_message || '';
    $('#ceExample').value = full.example_dialogue || '';
    $('#ceAlts').value = (JSON.parse(full.alt_greetings || '[]') || []).join('\n---\n');
    $('#ceSys').value = full.system_prompt || '';
    $('#cePH').value = full.post_history || '';
    $('#ceNotes').value = full.creator_notes || '';
    $('#ceTags').value = (JSON.parse(full.tags || '[]') || []).join(', ');
    $('#ceNative').checked = (full.native_lang || '') !== '';
    $('#avatarPreview').src = full.avatar ? mediaSrc(full.avatar) : '';
    $('#avatarPreview').style.display = full.avatar ? '' : 'none';
    $('#avatarHint').style.display = full.avatar ? 'none' : '';
    $('#charModal').classList.remove('hidden');
  };
  fill();
}
$('#btnNewChar').onclick = () => openCharEditor(null);
$('#avatarBox').onclick = () => $('#avatarFile').click();
$('#avatarFile').onchange = async e => {
  const f = e.target.files[0]; if (!f) return;
  const fd = new FormData(); fd.append('file', f); fd.append('action', 'upload_avatar');
  const j = await api('upload_avatar', fd);
  $('#avatarPreview').src = j.path; $('#avatarHint').style.display = 'none';
  $('#avatarPreview').dataset.newPath = j.path;
};
$('#ceSave').onclick = async () => {
  const name = $('#ceName').value.trim();
  if (!name) return toast('Character name cannot be empty', true);
  const body = {
    id: state.editingCharId, name,
    description: $('#ceDesc').value, personality: $('#cePersona').value,
    scenario: $('#ceScenario').value, first_message: $('#ceFirst').value,
    intro: $('#ceIntro').value,
    example_dialogue: $('#ceExample').value,
    alt_greetings: JSON.stringify($('#ceAlts').value.split(/\n---\n|\n\n/).map(s => s.trim()).filter(Boolean)),
    system_prompt: $('#ceSys').value, post_history: $('#cePH').value,
    creator_notes: $('#ceNotes').value,
    tags: JSON.stringify($('#ceTags').value.split(/[,，]/).map(s => s.trim()).filter(Boolean)),
    native_lang: $('#ceNative').checked ? 'English' : '',
    avatar: $('#avatarPreview').dataset.newPath || ($('#charModalTitle').textContent.includes('Edit')
      ? (state.chars.find(x => x.id === state.editingCharId)?.avatar || '') : ''),
  };
  try {
    await api('char_save', body);
    $('#charModal').classList.add('hidden');
    await loadChars(); renderCharList();
    toast('Character saved');
  } catch (e) { toast(e.message, true); }
};

// Import ST Card
$('#btnImport').onclick = () => $('#importFile').click();
$('#importFile').onchange = async e => {
  const f = e.target.files[0]; if (!f) return;
  const fd = new FormData(); fd.append('file', f); fd.append('action', 'char_import');
  try {
    const j = await api('char_import', fd);
    await loadChars(); renderCharList();
    toast('Imported character：' + j.character.name);
  } catch (err) { toast(err.message, true); }
  e.target.value = '';
};

// ================= World Book =================
async function loadWI() { state.wi = (await api('wi_list')).books; }
function renderWIList() {
  const box = $('#wiList');
  box.innerHTML = state.wi.map(w => `
    <div class="wi-item" data-id="${w.id}">
      <div><div class="ci-name">${w.enabled == 1 ? '🟢' : '⚪'} ${esc(w.title)}</div>
      <div class="ci-meta">${(JSON.parse(w.entries || '[]') || []).length} entries · ${w.character_id ? 'Bind to character' : 'Global'}</div></div>
      <button class="btn-ghost btn-xs" data-widel="${w.id}" title="Delete">🗑</button>
    </div>`).join('') || '<div style="color:var(--text-dim);font-size:12px;padding:10px">No world book yet</div>';
  $$('[data-widel]', box).forEach(b => b.onclick = e => {
    e.stopPropagation();
    if (confirm('Delete this world book？')) api('wi_delete&id=' + b.dataset.widel).then(() => loadWI()).then(renderWIList);
  });
  $$('.wi-item', box).forEach(el => el.onclick = () => openWI(+el.dataset.id));
}
$('#btnNewWI').onclick = () => openWI(null);

function openWI(id) {
  state.editingWiId = id;
  const w = id ? state.wi.find(x => x.id === id) : null;
  $('#wiTitle').value = w ? w.title : '';
  $('#wiEnabled').checked = !w || w.enabled == 1;
  // 角色绑定下拉
  const sel = $('#wiChar');
  sel.innerHTML = '<option value="">Global (all characters)</option>' +
    state.chars.map(c => `<option value="${c.id}" ${w && w.character_id == c.id ? 'selected' : ''}>${esc(c.name)}</option>`).join('');
  const entries = w ? (JSON.parse(w.entries || '[]') || []) : [{ keys: '', content: '', constant: false, enabled: true }];
  renderWIEntries(entries);
  $('#wiModal').classList.remove('hidden');
}
function renderWIEntries(entries) {
  const box = $('#wiEntries');
  box.innerHTML = entries.map((e, i) => `
    <div class="wi-entry" data-i="${i}">
      <button class="we-del" title="Delete Entry">✕</button>
      <div class="we-row"><input type="text" class="we-keys" placeholder="Trigger keywords (comma-separated)" value="${esc((e.keys || []).join(', '))}">
      <input type="text" class="we-content-sm" placeholder="Content summary (optional)" value=""></div>
      <textarea class="we-content" rows="2" placeholder="Injected content (added to prompt when keywords match)">${esc(e.content || '')}</textarea>
      <div class="we-opts">
        <label class="chk"><input type="checkbox" class="we-constant" ${e.constant ? 'checked' : ''}> Always active (no keywords needed)</label>
        <label class="chk"><input type="checkbox" class="we-enabled" ${e.enabled !== false ? 'checked' : ''}> Enabled</label>
      </div>
    </div>`).join('');
  $$('.we-del', box).forEach(b => b.onclick = () => {
    b.closest('.wi-entry').remove();
  });
}
$('#btnAddEntry').onclick = () => {
  const box = $('#wiEntries');
  const div = document.createElement('div');
  div.className = 'wi-entry';
  div.innerHTML = `
    <button class="we-del" title="Delete Entry">✕</button>
    <div class="we-row"><input type="text" class="we-keys" placeholder="Trigger keywords (comma-separated)">
    <input type="text" class="we-content-sm" placeholder="Content summary (optional)" value=""></div>
    <textarea class="we-content" rows="2" placeholder="Injected content (added to prompt when keywords match)"></textarea>
    <div class="we-opts">
      <label class="chk"><input type="checkbox" class="we-constant"> Always active (no keywords needed)</label>
      <label class="chk"><input type="checkbox" class="we-enabled" checked> Enabled</label>
    </div>`;
  box.appendChild(div);
  div.querySelector('.we-del').onclick = () => div.remove();
};
$('#wiSave').onclick = async () => {
  const entries = $$('#wiEntries .wi-entry').map(el => ({
    keys: el.querySelector('.we-keys').value.split(/[,，]/).map(s => s.trim()).filter(Boolean),
    content: el.querySelector('.we-content').value.trim(),
    constant: el.querySelector('.we-constant').checked,
    enabled: el.querySelector('.we-enabled').checked,
  })).filter(e => e.content && (e.constant || e.keys.length));
  try {
    await api('wi_save', {
      id: state.editingWiId, title: $('#wiTitle').value.trim() || 'Untitled World Book',
      character_id: $('#wiChar').value ? +$('#wiChar').value : null,
      enabled: $('#wiEnabled').checked ? 1 : 0,
      entries: JSON.stringify(entries),
    });
    $('#wiModal').classList.add('hidden');
    await loadWI(); renderWIList();
    toast('World book saved');
  } catch (e) { toast(e.message, true); }
};

// ================= 输出跟随控制 =================
// followOutput=true 时生成会自动滚到底；用户手动上滚则自动关闭，便于查看前文
state.followOutput = true;
let programmaticScroll = false;
const msgBox = () => document.getElementById('messages');
if (msgBox()) {
  msgBox().addEventListener('scroll', () => {
    if (programmaticScroll) return;
    const box = msgBox();
    const atBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 60;
    if (!atBottom && state.followOutput) setFollow(false);
  }, { passive: true });
}
function setFollow(on) {
  state.followOutput = on;
  const btn = document.getElementById('btnFollow');
  if (btn) {
    btn.textContent = on ? '🔍 Follow' : '⏸ Follow Paused';
    btn.classList.toggle('btn-primary', on);
  }
}
function scrollToBottom(force = false) {
  if (!state.followOutput && !force) return;
  const box = msgBox();
  if (!box) return;
  programmaticScroll = true;
  box.scrollTop = box.scrollHeight;
  requestAnimationFrame(() => { programmaticScroll = false; });
}
setFollow(true);  // 初始化按钮状态（脚本在 body 末尾，DOM 已就绪）
document.getElementById('btnFollow')?.addEventListener('click', () => {
  setFollow(!state.followOutput);
  if (state.followOutput) scrollToBottom(true);
});

// ================= 沉浸阅读 =================
function setImmersive(on, persist = true) {
  $('#appView')?.classList.toggle('immersive', on);
  const btn = $('#btnImmersive');
  if (btn) btn.textContent = on ? '⛶ Exit Immersive' : '⛶ Immersive';
  if (persist) { try { localStorage.setItem('tavern_immersive', on ? '1' : '0'); } catch { } }
  // 布局变化后重新滚到底部，避免停留在中途
  if (on) { const box = $('#messages'); if (box) box.scrollTop = box.scrollHeight; }
}
$('#btnImmersive').onclick = () => setImmersive(!$('#appView').classList.contains('immersive'));
document.addEventListener('keydown', e => {
  if (e.key === 'Escape' && $('#appView')?.classList.contains('immersive')) setImmersive(false);
});
// 恢复上次状态（不写回 localStorage，仅同步 UI）
try { setImmersive(localStorage.getItem('tavern_immersive') === '1', false); } catch { }

// ================= Chat =================
async function loadChats() { state.chats = (await api('chat_list')).chats; }
function renderChatList() {
  const box = $('#chatList');
  box.innerHTML = state.chats.map(c => `
  <div class="chat-item ${state.chat && state.chat.id === c.id ? 'active' : ''}" data-id="${c.id}">
    <div class="ci-name">${c.is_group == 1 ? '🎭' : '💬'} ${esc(c.title || c.char_name || 'Chat #' + c.id)}</div>
    <div class="ci-meta">${esc(c.char_name || (JSON.parse(c.members || '[]').length + ' characters'))} · ${esc((c.updated_at || '').slice(5, 16))}</div>
  </div>`).join('') || '<div style="color:var(--text-dim);font-size:12px;padding:10px">No chats yet</div>';
  $$('.chat-item', box).forEach(el => el.onclick = () => openChat(+el.dataset.id));
}

function openChatWithChar(charId) {
  const exist = state.chats.find(c => c.character_id === charId);
  if (exist) return openChat(exist.id).catch(e => toast(e.message, true));
  api('chat_create', { character_id: charId })
    .then(j => Promise.all([loadChats(), openChat(j.chat_id)]))
    .then(renderChatList)
    .catch(e => toast(e.message, true));
}

async function openChat(id) {
  if (state.generating && state.genAbort) state.genAbort.abort();
  const j = await api('chat_get&id=' + id);
  state.chat = j.chat; state.messages = j.messages; state.editingChatId = id;
  $('#chatTitle').textContent = state.chat.title || state.chat.char_name || ('Chat #' + id);
  const chars = state.chat.chars || [];
  $('#chatSub').textContent = chars.map(c => c.name).join(' · ') + (state.chat.summary ? ' | 🧠 Has summary' : '');
  $('#chatActions').classList.remove('hidden');
  renderChatList();
  renderMessages();
}

function renderMessages() {
  const box = $('#messages');
  box.innerHTML = state.messages.map(m => msgHTML(m)).join('') ||
    '<div class="empty-hint">Send the first message to start</div>';
  box.scrollTop = box.scrollHeight;
  bindMsgActs();
}

function avatarFor(m) {
  const chars = state.chat?.chars || [];
  if (m.role === 'user') {
    const name = state.user?.persona_name || 'You';
    return 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 36 36"><rect width="36" height="36" fill="%233a2d1f"/><text x="18" y="24" text-anchor="middle" font-size="15" fill="%23e8ddcc">' + esc(name[0]) + '</text></svg>');
  }
  const c = chars.find(c => c.name === m.name);
  return c?.avatar ? mediaSrc(c.avatar) : 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 36 36"><rect width="36" height="36" fill="%232b211a"/><text x="18" y="24" text-anchor="middle" font-size="15" fill="%23d4a24e">' + esc((m.name || '?')[0]) + '</text></svg>');
}

function msgHTML(m, streaming = false) {
  const isUser = m.role === 'user';
  const isLastAI = !isUser && state.messages.length && state.messages[state.messages.length - 1].id === m.id && !streaming;
  const sw = m.swipeCount || (JSON.parse(m.swipes || '[]') || []).length;
  return `
  <div class="msg ${isUser ? 'user' : 'ai'} ${streaming ? 'streaming' : ''}" data-id="${m.id || ''}">
    <img src="${avatarFor(m)}">
    <div>
      ${state.chat?.is_group == 1 || !isUser ? `<div class="m-name">${esc(m.name || (isUser ? (state.user?.persona_name || 'You') : 'AI'))}</div>` : ''}
      <div class="bubble">${md(m.content)}</div>
      <div class="m-acts">
        ${isLastAI && sw > 1 ? `<span class="swipe-bar"><button class="sw-prev">◀</button> ${m.swipeIdx + 1}/${sw} <button class="sw-next">▶</button></span>` : ''}
        ${isLastAI ? '<button class="act-regen">🔄 Re-roll</button>' : ''}
        <button class="act-mem" title="Save key info from this message to memory">📌 Remember</button>
        <button class="act-edit">✏️ Edit</button>
        <button class="act-del">🗑</button>
      </div>
    </div>
  </div>`;
}

function bindMsgActs() {
  $$('#messages .msg').forEach(el => {
    const id = el.dataset.id;
    if (!id) return;
    const m = state.messages.find(x => x.id === +id);
    el.querySelector('.act-edit').onclick = () => {
      const bubble = el.querySelector('.bubble');
      const ta = document.createElement('textarea');
      ta.value = m.content; ta.rows = Math.max(3, m.content.split('\n').length);
      bubble.replaceWith(ta); ta.focus();

      // 编辑工具条：Save / Save & Regenerate / Cancel
      const bar = document.createElement('div');
      bar.style.cssText = 'display:flex;gap:6px;margin-top:6px';
      const btnSave = document.createElement('button');
      btnSave.className = 'btn btn-sm'; btnSave.textContent = '💾 Save';
      const btnRegen = document.createElement('button');
      btnRegen.className = 'btn btn-sm btn-primary';
      btnRegen.textContent = m.role === 'user' ? '💾🔄 Save & Regenerate' : '💾✂️ Save & Truncate Rest';
      const btnCancel = document.createElement('button');
      btnCancel.className = 'btn btn-ghost btn-sm'; btnCancel.textContent = 'Cancel';
      bar.append(btnSave, btnRegen, btnCancel);
      ta.after(bar);

      let done = false;
      const applySave = async () => {
        if (done) return;
        done = true;
        await api('msg_edit', { id: m.id, content: ta.value });
        m.content = ta.value;
        const sw = JSON.parse(m.swipes || '[]'); if (sw[m.swipe_id]) sw[m.swipe_id] = ta.value;
        m.swipes = JSON.stringify(sw);
        renderMessages();
      };
      const applyRewrite = async () => {
        if (done) return;
        done = true;
        const text = ta.value;
        if (!text.trim()) { toast('Message cannot be empty', true); done = false; return; }
        try {
          await api('msg_rewrite', { id: m.id, content: text });
          // 前端同步：更新该消息内容，删除其后所有消息
          m.content = text;
          const sw = JSON.parse(m.swipes || '[]'); if (sw[m.swipe_id]) sw[m.swipe_id] = text;
          m.swipes = JSON.stringify(sw);
          state.messages = state.messages.filter(x => x.id <= m.id);
          renderMessages();
          // Edit user message → Regenerate AI reply；Edit AI message → Truncate rest only（编辑内容即最终结果）
          if (m.role === 'user') {
            await streamGeneration({ action: 'chat_regenerate', chat_id: state.chat.id });
          } else {
            toast('Saved and truncated following messages');
          }
        } catch (e) { toast(e.message, true); renderMessages(); }
      };
      const cancel = () => { done = true; renderMessages(); };

      btnSave.onclick = applySave;
      btnRegen.onclick = applyRewrite;
      btnCancel.onclick = cancel;
      ta.addEventListener('blur', () => { setTimeout(() => { if (!done) applySave(); }, 150); });
    };
    el.querySelector('.act-del').onclick = async () => {
      if (!confirm('Delete this message？')) return;
      await api('msg_delete&id=' + m.id);
      state.messages = state.messages.filter(x => x.id !== m.id);
      renderMessages();
    };
    if (el.querySelector('.act-regen')) el.querySelector('.act-regen').onclick = () => regenerate();
    el.querySelector('.act-mem').onclick = async () => {
      const text = m.content.replace(/\s+/g, ' ').trim();
      await api('mem_add', { chat_id: state.chat.id, content: text.slice(0, 400) });
      toast('Saved to memory 📌');
    };
    if (el.querySelector('.sw-prev')) el.querySelector('.sw-prev').onclick = () => swipe(m, -1);
    if (el.querySelector('.sw-next')) el.querySelector('.sw-next').onclick = () => swipe(m, 1);
  });
}

async function swipe(m, dir) {
  try {
    const j = await api('msg_swipe', { id: m.id, dir });
    m.swipe_id = j.swipe_id; m.content = j.content;
    m.swipeCount = j.count;
    renderMessages();
  } catch (e) { toast(e.message, true); }
}

// ---------- Theme mode: dark / light (no dependency, pure CSS vars) ----------
const MODE_KEY = 'wb_mode';
function applyMode(mode) {
  const light = mode === 'light';
  document.documentElement.dataset.mode = light ? 'light' : 'dark';
  document.documentElement.style.colorScheme = light ? 'light' : 'dark';
  $$('[data-mode-toggle]').forEach(b => { b.textContent = light ? '🌙 Dark' : '☀️ Light'; });
  try { localStorage.setItem(MODE_KEY, light ? 'light' : 'dark'); } catch (e) {}
}
$$('[data-mode-toggle]').forEach(b => b.addEventListener('click', () => {
  applyMode(document.documentElement.dataset.mode === 'light' ? 'dark' : 'light');
}));
applyMode(document.documentElement.dataset.mode === 'light' ? 'light' : 'dark');

// ---------- SSE streaming ----------
async function streamGeneration(body) {
  state.generating = true;
  $('#btnSend').disabled = true; $('#btnSend').textContent = '…';
  const box = $('#messages');
  const placeholder = document.createElement('div');
  placeholder.className = 'msg ai streaming';
  placeholder.innerHTML = `<img src=""><div><div class="m-name"><span class="ph-name"></span></div><div class="bubble"></div></div>`;
  box.appendChild(placeholder);
  const bubbleEl = placeholder.querySelector('.bubble');
  scrollToBottom(true);

  state.genAbort = new AbortController();
  let acc = '';          // full content (state after saving)
  let shown = '';        // characters already revealed
  let queue = '';        // pending buffer
  let revealTimer = null;
  let finished = false;  // backend done, catching up
  const TICK_MS = 22;    // frame interval
  let resolveDrain = null;
  const drained = new Promise(res => { resolveDrain = res; });

  // Adaptive reveal rate: small backlog → slow (readable), large backlog → fast (keeps up).
  // The eye always sees a continuous flow instead of text jumping in blocks.
  const charsPerTick = () => {
    const q = queue.length;
    if (finished) return Math.max(6, Math.ceil(q / 4));   // wrap-up: catch up within ~4 frames
    if (q < 12) return 1;
    if (q < 40) return 2;
    if (q < 120) return Math.ceil(q / 20);
    return Math.min(18, Math.ceil(q / 14));
  };

  const paint = () => {
    bubbleEl.innerHTML = (shown ? md(shown) : '') + '<span class="typing-caret">▍</span>';
    scrollToBottom();
  };

  const tick = () => {
    if (!queue.length) {
      revealTimer = null;
      if (finished) {
        bubbleEl.innerHTML = md(acc);   // done: drop the caret, settle on the full text
        scrollToBottom();
        if (resolveDrain) { const r = resolveDrain; resolveDrain = null; r(); }
      }
      return;
    }
    const take = Math.min(charsPerTick(), queue.length);
    shown += queue.slice(0, take);
    queue = queue.slice(take);
    paint();
    revealTimer = setTimeout(tick, TICK_MS);
  };
  const renderStream = () => {
    // deltas only queue up; tick reveals them at a smooth pace no matter how fast the backend pushes
    if (!revealTimer) revealTimer = setTimeout(tick, TICK_MS);
  };
  try {
    const r = await fetch('api.php?action=' + body.action, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
      signal: state.genAbort.signal,
    });
    const reader = r.body.getReader();
    const dec = new TextDecoder();
    let buf = '';
    while (true) {
      const { done, value } = await reader.read();
      if (done) break;
      buf += dec.decode(value, { stream: true });
      let idx;
      while ((idx = buf.indexOf('\n\n')) !== -1) {
        const chunk = buf.slice(0, idx); buf = buf.slice(idx + 2);
        const line = chunk.split('\n').find(l => l.startsWith('data: '));
        if (!line) continue;
        const ev = JSON.parse(line.slice(6));
        if (ev.error) throw new Error(ev.error);
        if (ev.delta) {
          acc += ev.delta;
          queue += ev.delta;
          renderStream();
        }
        if (ev.done) {
          // Done: let tick catch up in ~4 frames instead of snapping to the full text
          finished = true;
          if (!revealTimer) revealTimer = setTimeout(tick, TICK_MS);
          await drained;
          // brief pause so the user sees the finished reply before the chat is re-fetched
          await new Promise(r => setTimeout(r, 120));
          await openChat(state.editingChatId);
          if (ev.auto_summary) toast('🧠 Chat summary updated automatically');
        }
      }
    }
  } catch (e) {
    if (e.name === 'AbortError') {
      toast('Generation stopped');
      if (acc) { placeholder.remove(); await openChat(state.editingChatId); }
    } else {
      toast(e.message, true);
      placeholder.remove();
    }
  } finally {
    if (revealTimer) { clearTimeout(revealTimer); revealTimer = null; }
    queue = '';
    state.generating = false;
    $('#btnSend').disabled = false; $('#btnSend').textContent = 'Send';
    state.genAbort = null;
  }
}

async function send() {
  if (!state.chat) return toast('Select a character or chat first', true);
  const ta = $('#inputText');
  const text = ta.value.trim();
  if (!text || state.generating) return;
  ta.value = ''; ta.style.height = 'auto';
  // Rendering user message locally first
  state.messages.push({ role: 'user', name: state.user.persona_name || '', content: text, swipes: '[]' });
  renderMessages();
  await streamGeneration({ action: 'chat_send', chat_id: state.chat.id, text });
}
async function regenerate() {
  if (!state.chat || state.generating) return;
  await streamGeneration({ action: 'chat_regenerate', chat_id: state.chat.id });
}

$('#btnSend').onclick = send;
$('#inputText').addEventListener('keydown', e => {
  if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(); }
});
$('#inputText').addEventListener('input', e => {
  e.target.style.height = 'auto';
  e.target.style.height = Math.min(e.target.scrollHeight, 140) + 'px';
});

// 会话操作
$('#btnRename').onclick = async () => {
  const t = prompt('New title：', state.chat?.title || state.chat?.char_name || '');
  if (!t) return;
  await api('chat_rename', { id: state.chat.id, title: t });
  await loadChats(); openChat(state.chat.id);
};
$('#btnDelChat').onclick = async () => {
  if (!state.chat || !confirm('Delete this chat and all messages？')) return;
  await api('chat_delete&id=' + state.chat.id);
  state.chat = null; state.messages = [];
  $('#chatTitle').textContent = 'Choose a character to start chatting';
  $('#chatSub').textContent = ''; $('#chatActions').classList.add('hidden');
  $('#messages').innerHTML = '<div class="empty-hint">← Select a character or chat from the left</div>';
  await loadChats(); renderChatList();
};
$('#btnSummary').onclick = async () => {
  if (!state.chat) return;
  $('#recapText').textContent = 'Reading the story and summarizing…（long chats may take a while）';
  $('#recapModal').classList.remove('hidden');
  try {
    const j = await api('chat_summary&id=' + state.chat.id);
    $('#recapText').textContent = j.summary;
    $('#chatSub').textContent += ' ｜ 🧠 Existing memories';
  } catch (e) {
    $('#recapModal').classList.add('hidden');
    toast(e.message, true);
  }
};

// 新建会话 / 群聊（选择角色弹窗）
$('#btnNewChat').onclick = () => openPickModal('chat');
$('#btnNewGroup').onclick = () => openPickModal('group');
function openPickModal(mode) {
  if (!state.chars.length) return toast('Create a character first', true);
  state.pickMode = mode;
  $('#pickTitle').textContent = mode === 'group' ? 'Select ≥2 characters (multi-select)' : 'Select characters (multi-select)';
  $('#pickList').innerHTML = state.chars.map(c => `
    <label class="char-item" style="border:1px solid var(--border);border-radius:10px">
      <input type="${mode === 'group' ? 'checkbox' : 'radio'}" name="pick" value="${c.id}" style="width:auto">
      <img src="${c.avatar || ''}" onerror="this.style.visibility='hidden'">
      <div class="ci-body"><div class="ci-name">${esc(c.name)}</div></div>
    </label>`).join('');
  $('#pickModal').classList.remove('hidden');
}
$('#pickOk').onclick = async () => {
  const ids = $$('#pickList input:checked').map(i => +i.value);
  if (!ids.length) return toast('Select characters', true);
  if (state.pickMode === 'group' && ids.length < 2) return toast('Group chat needs at least 2 characters', true);
  $('#pickModal').classList.add('hidden');
  try {
    const j = await api('chat_create', state.pickMode === 'group'
      ? { is_group: true, members: ids } : { character_id: ids[0] });
    await loadChats(); await openChat(j.chat_id); renderChatList();
  } catch (e) { toast(e.message, true); }
};


// 单角色自动匹配图片
async function charAutoMatch(charId) {
  const dir = getAutoMatchDir();
  if (!dir) {
    toast('Configure the default image folder in Settings first', true);
    return;
  }
  try {
    const j = await api('char_auto_match', { ids: [charId] });
    const one = (j.results && j.results[0]) || {};
    toast('Matched：' + one.name + ' → ' + (one.avatar || 'no match'));
    await loadChars(); renderCharList();
    renderHall();
  } catch (e) { toast(e.message, true); }
}

// ================= Settings =================
async function loadSettings() { state.settings = (await api('settings_get')).settings; }
function renderSettings() {
  const s = state.settings;
  const autoDir = (JSON.parse(s.auto_image_dir || '[]') || [])[0] || '';
  $('#settingsForm').innerHTML = `
    <h4>🤖 AI Backend</h4>
    <label>Backend type
      <select id="stBackend">
        <option value="openai" ${s.backend === 'openai' ? 'selected' : ''}>OpenAI OpenAI-compatible (llama.cpp / OpenRouter / OpenAI…)</option>
        <option value="ollama" ${s.backend === 'ollama' ? 'selected' : ''}>Ollama (native /api/chat)</option>
      </select></label>
    <label>API base URL (llama.cpp e.g. http://192.168.1.17:8088 | Ollama e.g. http://127.0.0.1:11434)
      <input id="stBase" value="${esc(s.api_base)}"></label>
    <label>API Key (leave blank for local services)
      <input id="stKey" type="password" value="${esc(s.api_key)}"></label>
    <label>Model
      <div style="display:flex;gap:6px">
        <input id="stModel" value="${esc(s.model)}" placeholder="e.g. qwen2.5:7b or gpt-4o-mini">
        <button class="btn btn-sm" id="stFetchModels" style="flex-shrink:0">Fetch List</button>
      </div>
      <select id="stModelList" class="hidden" style="margin-top:6px"></select>
      <div id="stDetect" class="ci-meta" style="font-size:11px;margin-top:4px;color:var(--text-dim)"></div></label>

    <h4>🖼 Image Auto-match</h4>
    <label>Default image folder (for auto-matching character avatars/covers)
      <input id="stAutoDir" value="${esc(autoDir)}" placeholder="e.g. I:/TavernAI_Portable/Characters">
      <span class="ci-meta" style="display:block;margin-top:2px;font-size:10px;color:var(--text-dim)">
        When set, missing avatars/covers are looked up in this folder by character name + extension (e.g. Celica.png).
      </span>
    </label>
    <label>Root folders allowed for image proxy (JSON array)
      <input id="stMediaRoots" value="${esc(mediaRootsText(s.media_roots))}">
      <span class="ci-meta" style="display:block;margin-top:2px;font-size:10px;color:var(--text-dim)">
        e.g. ["I:/TavernAI_Portable/Characters","I:/TavernAI_Portable/tavern/uploads"]
      </span>
    </label>

    <h4>🎨 Scene Theme</h4>
    <div class="theme-grid" id="themeGrid">
      ${THEMES.map(t => `<div class="theme-card ${(state.settings.theme || 'tavern') === t.id ? 'active' : ''}" data-t="${t.id}" style="background-image:url(assets/themes/${t.id}.svg)"><span>${t.name}</span></div>`).join('')}
    </div>
    <div style="margin-top:8px;display:flex;gap:6px;align-items:center">
      <button class="btn btn-sm" id="stBgUpload">🖼 Custom background</button>
      <input type="file" id="stBgFile" accept="image/*" class="hidden">
      ${state.settings.bg_custom ? '<button class="btn btn-ghost btn-sm" id="stBgClear">✕ Clear custom</button>' : ''}
    </div>

    <h4>🌐 Default Language</h4>
    <label>Language used for replies, summaries and memories (no need to say "use Chinese" in chat)
      <input id="stLang" list="langList" value="${esc(s.lang || 'Chinese')}" placeholder="Chinese / English / Japanese …">
      <datalist id="langList">
        <option>Chinese</option><option>English</option><option>日本語</option>
        <option>한국어</option><option>Français</option><option>Deutsch</option><option>Español</option><option>Русский</option>
      </datalist></label>

    <h4>🔤 Font Size</h4>
    <label>Chat body font size（<span id="stFontV">${esc(s.font_size || '16')}</span>px）
      <input id="stFont" type="range" min="12" max="26" step="1" value="${esc(s.font_size || '16')}"></label>

    <h4>🌏 AI Card Translation</h4>
    <label>Translation target language (any name or code, e.g. ZH-CN / English / 日本語 / français)
      <input id="stTranslateLang" list="trLangList" value="${esc(s.translate_lang || 'ZH-CN')}" placeholder="ZH-CN">
      <datalist id="trLangList">
        <option value="ZH-CN"><option value="Chinese"><option value="English"><option value="日本語">
        <option value="한국어"><option value="Français"><option value="Deutsch"><option value="Español"><option value="Русский">
      </datalist>
      <span class="ci-meta" style="font-size:10px;color:var(--text-dim)">Independent of the chat language (${esc(s.lang || 'Chinese')}): chat in Chinese while translating cards into another language. Type any language and it will translate accordingly.</span>
    </label>
    <div style="color:var(--text-dim);font-size:12px;margin-bottom:6px">
      Batch-translate cards whose content language ≠ target language (${esc(s.translate_lang || 'ZH-CN')}) with AI.
      Cards marked 'Native language' in the editor are skipped. Slow (1-3 min/card); can be stopped and resumed.
    </div>
    <div style="display:flex;gap:6px;flex-wrap:wrap">
      <button class="btn btn-sm" id="stTrScan">📊 Scan Pending</button>
      <button class="btn btn-sm" id="stTrRun" disabled>▶ Start Translation</button>
      <button class="btn btn-ghost btn-sm" id="stTrStop" disabled>⏹ Stop</button>
    </div>
    <div id="trProg" style="font-size:12px;margin-top:8px;color:var(--text-dim);min-height:18px;white-space:pre-wrap">Not started</div>

    <h4>🎛 Generation Parameters <button class="btn btn-ghost btn-sm" id="stGenReset" style="margin-left:8px" title="Reset only the generation parameters below to factory defaults. Backend, model, language, theme and other settings are unchanged. Click Save Settings to apply.">↩ Reset to Default</button></h4>
    <label>Temperature（<span id="stTempV">${esc(s.temperature)}</span>）
      <input id="stTemp" type="range" min="0" max="2" step="0.05" value="${esc(s.temperature)}"></label>
    <label>Repetition penalty (repeat_penalty)（<span id="stRepPV">${esc(s.repeat_penalty ?? '1.12')}</span>）
      <input id="stRepP" type="range" min="1" max="1.5" step="0.01" value="${esc(s.repeat_penalty ?? '1.12')}">
      <span class="ci-meta" style="font-size:10px">higher = less repetition；1.0=off. Recommended 1.05~1.2，too high makes text stiff</span></label>
    <label>Penalty lookback window (repeat_last_n)
      <input id="stRepLastN" type="number" min="0" max="4096" value="${esc(s.repeat_last_n ?? '1024')}">
      <span class="ci-meta" style="font-size:10px">how many tokens to check for repetition；512 recommended for long replies</span></label>
    <label>Top K（<span id="stTopKV">${esc(s.top_k ?? '40')}</span>）
      <input id="stTopK" type="range" min="0" max="200" step="1" value="${esc(s.top_k ?? '40')}">
      <span class="ci-meta" style="font-size:10px">sample only from the top K candidates；0=unlimited</span></label>
    <label>Top P（<span id="stTopPV">${esc(s.top_p ?? '0.92')}</span>）
      <input id="stTopP" type="range" min="0.1" max="1" step="0.01" value="${esc(s.top_p ?? '0.92')}"></label>
    <label>Min P (<span id="stMinPV">${esc(s.min_p ?? '0.05')}</span>)
      <input id="stMinP" type="range" min="0" max="0.3" step="0.01" value="${esc(s.min_p ?? '0.05')}">
      <span class="ci-meta" style="font-size:10px">Filter low-probability candidates to reduce nonsense; 0=off</span>
      <label class="chk" style="margin-top:4px"><input type="checkbox" id="stNoMinP" ${s.no_min_p === '1' ? 'checked' : ''}> Don't send min_p (vLLM speculative decoding doesn't support it; avoids 400 errors)</label></label>
    <label>Max reply tokens
      <input id="stMaxTokens" type="number" value="${esc(s.max_tokens)}"></label>
    <label>Context budget tokens (oldest messages trimmed first)
      <input id="stMaxCtx" type="number" value="${esc(s.max_context)}"></label>

    <h4>🧠 Long-term Memory (Auto Summary)</h4>
    <label class="chk"><input type="checkbox" id="stAutoSum" ${s.auto_summary === '1' ? 'checked' : ''}> Auto-summarize every N messages</label>
    <label>N（Count）<input id="stSumEvery" type="number" value="${esc(s.summary_every)}"></label>

    <h4>🎭 Group Chat Turn Order</h4>
    <label><select id="stGroupTurn">
      <option value="roundrobin" ${s.group_turn === 'roundrobin' ? 'selected' : ''}>Round-robin</option>
      <option value="random" ${s.group_turn === 'random' ? 'selected' : ''}>Random</option>
    </select></label>

    <h4>👤 User Persona</h4>
    <label>Your name<input id="stPersonaName" value="${esc(state.user.persona_name || '')}"></label>
    <label>Your persona description<input id="stPersonaDesc" value="${esc(state.user.persona_desc || '')}"></label>

    <h4>🔐 Account Security</h4>
    <label>Current password<input id="stOldPass" type="password" autocomplete="current-password"></label>
    <label>New password (at least 4 characters)<input id="stNewPass" type="password" autocomplete="new-password"></label>
    <button class="btn btn-sm" id="stPassBtn" style="margin-bottom:10px">Change Password</button>

    <button class="btn btn-primary" id="stSave" style="width:100%;margin-top:8px">Save Settings</button>`;

  $('#stTemp').oninput = e => $('#stTempV').textContent = e.target.value;
  $('#stRepP').oninput = e => $('#stRepPV').textContent = e.target.value;
  $('#stTopK').oninput = e => $('#stTopKV').textContent = e.target.value;
  $('#stTopP').oninput = e => $('#stTopPV').textContent = e.target.value;
  $('#stMinP').oninput = e => $('#stMinPV').textContent = e.target.value;

  // 生成参数恢复默认：只重置本区块字段，值取自后端 settings_defaults()（唯一权威来源），不自动保存
  $('#stGenReset').onclick = async () => {
    if (!confirm('Reset Generation Parameters to factory defaults?\n\nOnly affects: Temperature / repeat_penalty / repeat_last_n / Top K / Top P / Min P / max reply tokens / context budget.\nBackend, model, language, theme and other settings are unchanged.\n\nClick Save Settings to apply.')) return;
    try {
      const j = await api('settings_defaults');
      const d = j.defaults || {};
      // [输入框 id, 显示值 span id 或 null, 默认键]
      const fields = [
        ['#stTemp', '#stTempV', 'temperature'],
        ['#stRepP', '#stRepPV', 'repeat_penalty'],
        ['#stRepLastN', null, 'repeat_last_n'],
        ['#stTopK', '#stTopKV', 'top_k'],
        ['#stTopP', '#stTopPV', 'top_p'],
        ['#stMinP', '#stMinPV', 'min_p'],
        ['#stMaxTokens', null, 'max_tokens'],
        ['#stMaxCtx', null, 'max_context'],
      ];
      let missing = [];
      for (const [inp, lab, key] of fields) {
        if (d[key] === undefined) { missing.push(key); continue; }
        const el = $(inp); if (!el) continue;
        el.value = d[key];
        if (lab && $(lab)) $(lab).textContent = d[key];
      }
      if (missing.length) toast('Some defaults missing：' + missing.join(', '), true);
      else toast('Defaults filled in — click Save Settings to apply');
    } catch (e) { toast('Reset failed：' + e.message, true); }
  };
  $('#stFont').oninput = e => {
    $('#stFontV').textContent = e.target.value;
    document.documentElement.style.setProperty('--fs-msg', e.target.value + 'px');
  };

  // ---- AI Card Translation ----
  let trQueue = [], trStop = false, trRunning = false;
  const trProg = () => $('#trProg');
  $('#stTrScan').onclick = async () => {
    trProg().textContent = 'Scanning…';
    try {
      const j = await api('char_lang_report');
      trQueue = j.pending || [];
      const pend = trQueue.length;
      trProg().textContent = `${j.total} cards: ${pend} pending | ${j.already} already in ${j.target} | ${j.native} native skipped | ${j.empty} empty`;
      $('#stTrRun').disabled = pend === 0;
    } catch (e) { trProg().textContent = 'Scan failed：' + e.message; }
  };
  $('#stTrRun').onclick = async () => {
    if (trRunning || !trQueue.length) return;
    trRunning = true; trStop = false;
    $('#stTrRun').disabled = true; $('#stTrStop').disabled = false;
    const total = trQueue.length;
    let ok = 0, fail = 0, skip = 0;
    for (let i = 0; i < trQueue.length && !trStop; i++) {
      const item = trQueue[i];
      trProg().textContent = `Translating ${i + 1}/${total}（Success ${ok}｜Failed ${fail}｜Skipped ${skip}）\n▶ ${esc(item.name)}（Original ${item.from}）`;
      try {
        const r = await api('char_translate&id=' + item.id);
        if (r.status && r.status.startsWith('skipped')) skip++; else ok++;
      } catch (e) { fail++; trProg().textContent += `\n✕ ${item.name}: ${e.message}`; }
    }
    trRunning = false; $('#stTrStop').disabled = true; $('#stTrRun').disabled = true;
    const done = ok + fail + skip;
    const remain = trQueue.length - done;
    trQueue = remain > 0 ? trQueue.slice(done) : [];
    trProg().textContent += `\n${trStop ? '⏹ Stopped' : '✅ All done'}：Success ${ok}｜Failed ${fail}｜Skipped ${skip}${remain > 0 ? `｜remaining ${remain}（click Start again to resume）` : ''}`;
    await loadChars();
  };
  $('#stTrStop').onclick = () => { trStop = true; trProg().textContent += '\nWaiting for current card to finish…'; };
  $$('#themeGrid .theme-card').forEach(card => card.onclick = () => {
    $$('#themeGrid .theme-card').forEach(c => c.classList.toggle('active', c === card));
    state.settings.theme = card.dataset.t;
    applyTheme();
    state.settings.theme = card.dataset.t;
  });
  const bgBtn = $('#stBgUpload');
  if (bgBtn) bgBtn.onclick = () => $('#stBgFile').click();
  const bgFile = $('#stBgFile');
  if (bgFile) bgFile.onchange = async e => {
    const f = e.target.files[0]; if (!f) return;
    const fd = new FormData(); fd.append('file', f); fd.append('action', 'upload_bg');
    try {
      const j = await api('upload_bg', fd);
      state.settings.bg_custom = j.path;
      applyTheme(); renderSettings();
      toast('Background updated');
    } catch (err) { toast(err.message, true); }
  };
  const bgClear = $('#stBgClear');
  if (bgClear) bgClear.onclick = async () => {
    await api('settings_save', { bg_custom: '' });
    state.settings.bg_custom = '';
    applyTheme(); renderSettings();
  };
  $('#stPassBtn').onclick = async () => {
    const oldP = $('#stOldPass').value, newP = $('#stNewPass').value;
    if (!oldP || !newP) return toast('Enter current and new password', true);
    try {
      await api('password_change', { old_password: oldP, new_password: newP });
      $('#stOldPass').value = ''; $('#stNewPass').value = '';
      toast('Password changed ✔');
    } catch (e) { toast(e.message, true); }
  };
  $('#stFetchModels').onclick = async () => {
    // 先暂存当前输入再请求
    await api('settings_save', collectSettings(false));
    try {
      const j = await api('models');
      const sel = $('#stModelList');
      sel.classList.remove('hidden');
      sel.innerHTML = '<option value="">— Fetched ' + j.models.length + ' models from backend —</option>' +
        j.models.map(m => `<option>${esc(m)}</option>`).join('');
      sel.onchange = () => { if (sel.value) $('#stModel').value = sel.value; };
      if (j.detect) {
        const d = j.detect;
        const typeName = { vllm: 'vLLM', llamacpp: 'llama.cpp', ollama: 'Ollama', openai: 'OpenAI Compatible' }[d.type] || d.type;
        const bits = ['Backend detected: <b style="color:var(--accent)">' + esc(typeName) + '</b>'];
        if (d.max_model_len) bits.push('Context limit ' + d.max_model_len.toLocaleString());
        bits.push(d.accepts_min_p ? 'min_p supported' : 'min_p auto-disabled (incompatible)');
        $('#stDetect').innerHTML = bits.join(' · ');
      }
      if (!j.models.length) toast('Backend returned no model list', true);
    } catch (e) { toast(e.message, true); }
  };
  $('#stSave').onclick = async () => {
    const dirVal = $('#stAutoDir').value.trim();
    const dirJson = JSON.stringify(dirVal ? [dirVal] : []);
    const mediaRootsJson = (() => {
      let x = $('#stMediaRoots').value || '[]';
      try { x = JSON.parse(x); } catch { x = []; }
      return JSON.stringify(Array.isArray(x) ? x : []);
    })();
    const body = collectSettings();
    body.auto_image_dir = dirJson;
    body.media_roots = mediaRootsJson;
    await api('settings_save', body);
    state.settings.auto_image_dir = dirJson;
    state.settings.media_roots = mediaRootsJson;
    const persona = { persona_name: $('#stPersonaName').value.trim(), persona_desc: $('#stPersonaDesc').value };
    await api('persona_save', persona);
    state.user.persona_name = persona.persona_name; state.user.persona_desc = persona.persona_desc;
    toast('Settings saved');
  };
}
function collectSettings() {
  return {
    backend: $('#stBackend').value, api_base: $('#stBase').value.trim(),
    api_key: $('#stKey').value.trim(), model: $('#stModel').value.trim(),
    temperature: $('#stTemp').value, max_tokens: $('#stMaxTokens').value,
    repeat_penalty: $('#stRepP').value, repeat_last_n: $('#stRepLastN').value,
    top_k: $('#stTopK').value, top_p: $('#stTopP').value, min_p: $('#stMinP').value,
    no_min_p: $('#stNoMinP')?.checked ? '1' : '0',
    max_context: $('#stMaxCtx').value,
    auto_summary: $('#stAutoSum').checked ? '1' : '0',
    summary_every: $('#stSumEvery').value,
    group_turn: $('#stGroupTurn').value,
    theme: state.settings.theme || 'tavern',
    lang: $('#stLang').value.trim() || 'Chinese',
    translate_lang: $('#stTranslateLang') ? ($('#stTranslateLang').value.trim() || 'ZH-CN') : (state.settings.translate_lang || 'ZH-CN'),
    font_size: $('#stFont').value,
  };
}

// ================= 弹窗通用关闭 =================
$$('.modal').forEach(m => {
  m.addEventListener('click', e => { if (e.target === m || e.target.closest('[data-close]')) m.classList.add('hidden'); });
});

// ================= 启动 =================
(async () => {
  try {
    const j = await api('me');
    if (j.user) { state.user = j.user; enterApp(); }
    else $('#loginView').classList.remove('hidden');
  } catch { $('#loginView').classList.remove('hidden'); }
})();