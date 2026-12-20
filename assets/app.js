/* TavernAI 前端逻辑 */
'use strict';

// ================= 工具 =================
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
  const j = await r.json().catch(() => ({ error: '响应解析失败' }));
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

// ================= 状态 =================
const state = {
  user: null, chars: [], chats: [], wi: [], settings: {},
  chat: null, messages: [], editingCharId: null, editingChatId: null,
  editingWiId: null, genAbort: null, generating: false,
  pickMode: null, // 'chat' | 'group',
  selectedCharIds: [],
};

// ================= 登录 =================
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
  // 默认落在「大厅」
  $$('.nav-btn').find(b => b.dataset.tab === 'hall')?.click();
  renderHall();
}

// ================= 场景主题 =================
const THEMES = [
  { id: 'tavern',  name: '🍺 经典酒馆' },
  { id: 'bedroom', name: '🛏 卧室' },
  { id: 'hotel',   name: '🏨 酒店' },
  { id: 'office',  name: '💼 办公室' },
  { id: 'forest',  name: '🌲 森林' },
  { id: 'city',    name: '🌃 都市夜景' },
];
function applyTheme() {
  const t = state.settings.theme || 'tavern';
  document.body.dataset.theme = THEMES.some(x => x.id === t) ? t : 'tavern';
  const bg = state.settings.bg_custom || '';
  document.body.classList.toggle('custom-bg', !!bg);
  if (bg) document.body.style.setProperty('--user-scene', `url('${bg}')`);
}
// 聊天正文字号（设置里可调）
function applyFontSize() {
  const px = Math.min(26, Math.max(12, parseInt(state.settings.font_size, 10) || 16));
  document.documentElement.style.setProperty('--fs-msg', px + 'px');
  state.settings.font_size = String(px);
}

// ================= 大厅（展示卡） =================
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
        <div class="hall-intro">${esc(intro) || '（暂无介绍，去角色页编辑）'}</div>
        <div class="hall-tags">${tags.map(t => `<span>${esc(t)}</span>`).join('')}</div>
        <div class="hall-btns">
          <button class="btn btn-primary btn-sm act-chat">💬 进入聊天</button>
          <button class="btn btn-sm act-gal" title="批量导入/管理图片">🖼 图片</button>
          <button class="btn btn-ghost btn-sm act-edit" title="编辑角色">✏️</button>
        </div>
      </div>
    </div>`;
  }).join('') || '<div class="empty-hint" style="padding:30px">还没有角色 —— 先到「角色」页新建或导入 SillyTavern 卡片</div>';

  $$('.hall-card', grid).forEach(el => {
    const id = +el.dataset.id;
    const enterChat = () => openChatWithChar(id);
    // 点图片或卡片主体 = 进入聊天；按钮各自生效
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
    <input type="text" class="gal-cap" placeholder="图片说明…" value="${esc(im.caption || '')}">
    <div class="gal-acts">
      <button class="gal-cover" title="设为大厅封面">⭐ 封面</button>
      <button class="gal-del" title="删除">🗑</button>
    </div>
  </div>`).join('') || '<div class="ci-meta" style="padding:8px">还没有图片，点击上方批量导入</div>';

  $$('.gal-item', grid).forEach(el => {
    const id = +el.dataset.id;
    el.querySelector('.gal-del').onclick = async () => {
      if (!confirm('删除这张图片？')) return;
      await api('gallery_delete&id=' + id);
      renderGallery();
    };
    el.querySelector('.gal-cover').onclick = async () => {
      await api('gallery_set_cover&id=' + id);
      await loadChars(); renderHall();
      toast('已设为大厅封面');
    };
    el.querySelector('.gal-cap').addEventListener('change', async e => {
      await api('gallery_caption', { id, caption: e.target.value });
      toast('说明已保存');
    });
  });
}
$('#galUploadBtn').onclick = () => $('#galFile').click();
$('#galFile').onchange = async e => {
  const files = [...e.target.files];
  if (!files.length) return;
  toast('正在上传 ' + files.length + ' 张…');
  const fd = new FormData();
  fd.append('character_id', galCharId); fd.append('action', 'gallery_upload');
  files.forEach(f => fd.append('files[]', f));
  try {
    const j = await api('gallery_upload', fd);
    toast('已导入 ' + j.saved + ' 张图片');
    await loadChars(); renderHall(); renderGallery();
  } catch (err) { toast(err.message, true); }
  e.target.value = '';
};

// ================= 记忆管理 =================
let memChatId = null;
async function openMem() {
  memChatId = state.chat?.id;
  if (!memChatId) return toast('请先打开一个会话', true);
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
    <button class="mem-del" title="删除">✕</button>
  </div>`).join('') || '<div class="ci-meta" style="padding:6px">暂无记忆。可手动添加，或让 AI 提取。</div>';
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
  toast('AI 正在提取关键事实…');
  try {
    const j = await api('mem_extract&chat_id=' + memChatId);
    toast('已提取 ' + j.added + ' 条记忆');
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

// ================= 角色 =================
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
    <img src="${c.avatar ? esc(mediaSrc(c.avatar)) : 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 42 42"><rect width="42" height="42" fill="#2b211a"/><text x="21" y="28" text-anchor="middle" font-size="18" fill="#d4a24e">' + esc(c.name[0] || '?') + '</text></svg>')}">
    <div class="ci-body"><div class="ci-name">${esc(c.name)}</div>
    <div class="ci-meta">${esc((JSON.parse(c.tags || '[]') || []).join(', ')) || esc(c.creator_notes || '')}</div></div>
    <div class="ci-acts">
      <button class="act-edit" title="编辑角色（含头像）">✏️</button>
      <button class="act-fav ${c.favorite == 1 ? 'fav-on' : ''}" title="收藏">★</button>
      <button class="act-export" title="导出 ST 卡片">⬇</button>
      <button class="act-del" title="删除">🗑</button>
    </div>
  </div>`).join('') || '<div style="color:var(--text-dim);font-size:12px;padding:10px">还没有角色，点击上方新建或导入</div>';

  // 批量工具条使用 index.php 里的静态 #charBatchBar，避免重复 ID

  $$('.char-item', box).forEach(el => {
    const id = +el.dataset.id;
    el.onclick = e => {
      const cb = e.target.closest('.char-select');
      if (cb) return; // 点击复选框时只切换选中状态
      if (e.target.closest('.ci-acts')) {
        const btn = e.target.closest('button');
        if (btn.classList.contains('act-edit')) { openCharEditor(id); return; }
        if (btn.classList.contains('act-fav')) api('char_fav&id=' + id).then(loadChars).then(renderCharList);
        if (btn.classList.contains('act-export')) location.href = 'api.php?action=char_export&id=' + id;
        if (btn.classList.contains('act-del') && confirm('确定删除该角色？（聊天记录保留）'))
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
  if (cnt) cnt.textContent = '已选 ' + state.selectedCharIds.length;
  // 全选复选框：与当前选中数同步（全选/部分/未选）
  const all = $('#chkSelectAll');
  if (all) {
    const total = state.chars.length;
    all.checked = total > 0 && state.selectedCharIds.length === total;
    all.indeterminate = state.selectedCharIds.length > 0 && state.selectedCharIds.length < total;
  }
}
// 全选 / 取消全选（批量栏常驻，不隐藏）
$('#chkSelectAll').addEventListener('change', e => {
  if (e.target.checked) {
    state.selectedCharIds = state.chars.map(c => c.id);
  } else {
    state.selectedCharIds = [];
  }
  $$('.char-select').forEach(cb => { cb.checked = e.target.checked; });
  updateBatchBar();
});
// 批量删除（工具条在 #charList 外面，绑定到 document 才能捕获）
document.addEventListener('click', e => {
  if (e.target.closest('#btnBatchDelete')) {
    if (!state.selectedCharIds.length) return;
    if (!confirm('确定删除所选 ' + state.selectedCharIds.length + ' 个角色？')) return;
    const ids = state.selectedCharIds.join(',');
    api('char_batch_delete&ids=' + ids).then(() => {
      toast('已批量删除 ' + state.selectedCharIds.length + ' 个角色');
      state.selectedCharIds = [];
      loadChars().then(renderCharList);
    }).catch(err => toast(err.message, true));
  }
  if (e.target.closest('#btnBatchAutoMatch')) {
    if (!state.selectedCharIds.length) {
      toast('请先选择要匹配的角色'); return;
    }
    runBatchAutoMatch();
  }
  if (e.target.closest('#btnClearSelection')) {
    state.selectedCharIds = [];
    renderCharList();
  }
});
async function runBatchAutoMatch() {
  toast('正在为所选角色自动匹配图片…');
  const dir = getAutoMatchDir();
  if (!dir) {
    toast('已在设置中配置默认图片目录', true);
    return;
  }
  const j = await api('char_auto_match', { ids: state.selectedCharIds });
  toast('匹配完成：成功 ' + j.matched + ' / ' + j.total + ' 个');
  await loadChars(); renderCharList();
  renderHall();
}

// 角色编辑器
function openCharEditor(id = null) {
  state.editingCharId = id;
  const c = id ? state.chars.find(x => x.id === id) : null;
  $('#charModalTitle').textContent = c ? '编辑角色：' + c.name : '新建角色';
  const fill = async () => {
    let full = c || {}; // 新建角色时 c=null，用空对象避免 null.name 抛错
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
  if (!name) return toast('角色名不能为空', true);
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
    avatar: $('#avatarPreview').dataset.newPath || ($('#charModalTitle').textContent.includes('编辑')
      ? (state.chars.find(x => x.id === state.editingCharId)?.avatar || '') : ''),
  };
  try {
    await api('char_save', body);
    $('#charModal').classList.add('hidden');
    await loadChars(); renderCharList();
    toast('角色已保存');
  } catch (e) { toast(e.message, true); }
};

// 导入 ST 卡片
$('#btnImport').onclick = () => $('#importFile').click();
$('#importFile').onchange = async e => {
  const f = e.target.files[0]; if (!f) return;
  const fd = new FormData(); fd.append('file', f); fd.append('action', 'char_import');
  try {
    const j = await api('char_import', fd);
    await loadChars(); renderCharList();
    toast('已导入角色：' + j.character.name);
  } catch (err) { toast(err.message, true); }
  e.target.value = '';
};

// ================= 世界书 =================
async function loadWI() { state.wi = (await api('wi_list')).books; }
function renderWIList() {
  const box = $('#wiList');
  box.innerHTML = state.wi.map(w => `
    <div class="wi-item" data-id="${w.id}">
      <div><div class="ci-name">${w.enabled == 1 ? '🟢' : '⚪'} ${esc(w.title)}</div>
      <div class="ci-meta">${(JSON.parse(w.entries || '[]') || []).length} 个条目 · ${w.character_id ? '绑定角色' : '全局'}</div></div>
      <button class="btn-ghost btn-xs" data-widel="${w.id}" title="删除">🗑</button>
    </div>`).join('') || '<div style="color:var(--text-dim);font-size:12px;padding:10px">暂无世界书</div>';
  $$('[data-widel]', box).forEach(b => b.onclick = e => {
    e.stopPropagation();
    if (confirm('删除该世界书？')) api('wi_delete&id=' + b.dataset.widel).then(() => loadWI()).then(renderWIList);
  });
  $$('.wi-item', box).forEach(el => el.onclick = () => openWI(+el.dataset.id));
}
$('#btnNewWI').onclick = () => openWI(null);

// 导入世界书（魔法书）：.json / .wld（SillyTavern 格式）或 .csv（关键词<TAB>内容）
$('#btnImportWI').onclick = () => $('#wiImportFile').click();
$('#wiImportFile').onchange = async e => {
  const f = e.target.files[0]; if (!f) return;
  const fd = new FormData(); fd.append('file', f); fd.append('action', 'wi_import');
  try {
    const j = await api('wi_import', fd);
    await loadWI(); renderWIList();
    toast('已导入世界书：' + j.book.title + '（' + j.book.entries + ' 条）');
  } catch (err) { toast(err.message, true); }
  e.target.value = '';
};

function openWI(id) {
  state.editingWiId = id;
  const w = id ? state.wi.find(x => x.id === id) : null;
  $('#wiTitle').value = w ? w.title : '';
  $('#wiEnabled').checked = !w || w.enabled == 1;
  // 角色绑定下拉
  const sel = $('#wiChar');
  sel.innerHTML = '<option value="">全局（所有角色）</option>' +
    state.chars.map(c => `<option value="${c.id}" ${w && w.character_id == c.id ? 'selected' : ''}>${esc(c.name)}</option>`).join('');
  const entries = w ? (JSON.parse(w.entries || '[]') || []) : [{ keys: '', content: '', constant: false, enabled: true }];
  renderWIEntries(entries);
  $('#wiModal').classList.remove('hidden');
}
function renderWIEntries(entries) {
  const box = $('#wiEntries');
  box.innerHTML = entries.map((e, i) => `
    <div class="wi-entry" data-i="${i}">
      <button class="we-del" title="删除条目">✕</button>
      <div class="we-row"><input type="text" class="we-keys" placeholder="触发关键词（逗号分隔）" value="${esc((e.keys || []).join(', '))}">
      <input type="text" class="we-content-sm" placeholder="内容摘要（可选）" value=""></div>
      <textarea class="we-content" rows="2" placeholder="注入内容（命中关键词时加入提示词）">${esc(e.content || '')}</textarea>
      <div class="we-opts">
        <label class="chk"><input type="checkbox" class="we-constant" ${e.constant ? 'checked' : ''}> 常驻（无需关键词）</label>
        <label class="chk"><input type="checkbox" class="we-enabled" ${e.enabled !== false ? 'checked' : ''}> 启用</label>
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
    <button class="we-del" title="删除条目">✕</button>
    <div class="we-row"><input type="text" class="we-keys" placeholder="触发关键词（逗号分隔）">
    <input type="text" class="we-content-sm" placeholder="内容摘要（可选）" value=""></div>
    <textarea class="we-content" rows="2" placeholder="注入内容（命中关键词时加入提示词）"></textarea>
    <div class="we-opts">
      <label class="chk"><input type="checkbox" class="we-constant"> 常驻（无需关键词）</label>
      <label class="chk"><input type="checkbox" class="we-enabled" checked> 启用</label>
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
      id: state.editingWiId, title: $('#wiTitle').value.trim() || '未命名世界书',
      character_id: $('#wiChar').value ? +$('#wiChar').value : null,
      enabled: $('#wiEnabled').checked ? 1 : 0,
      entries: JSON.stringify(entries),
    });
    $('#wiModal').classList.add('hidden');
    await loadWI(); renderWIList();
    toast('世界书已保存');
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
    btn.textContent = on ? '🔍 跟随' : '⏸ 已暂停跟随';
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
  if (btn) btn.textContent = on ? '⛶ 退出沉浸' : '⛶ 沉浸';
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

// ================= 会话 =================
async function loadChats() { state.chats = (await api('chat_list')).chats; }
function renderChatList() {
  const box = $('#chatList');
  box.innerHTML = state.chats.map(c => `
  <div class="chat-item ${state.chat && state.chat.id === c.id ? 'active' : ''}" data-id="${c.id}">
    <div class="ci-name">${c.is_group == 1 ? '🎭' : '💬'} ${esc(c.title || c.char_name || '会话 #' + c.id)}</div>
    <div class="ci-meta">${esc(c.char_name || (JSON.parse(c.members || '[]').length + ' 个角色'))} · ${esc((c.updated_at || '').slice(5, 16))}</div>
  </div>`).join('') || '<div style="color:var(--text-dim);font-size:12px;padding:10px">暂无会话</div>';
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
  $('#chatTitle').textContent = state.chat.title || state.chat.char_name || ('会话 #' + id);
  const chars = state.chat.chars || [];
  $('#chatSub').textContent = chars.map(c => c.name).join(' · ') + (state.chat.summary ? ' ｜ 🧠 已有摘要' : '');
  $('#chatActions').classList.remove('hidden');
  renderChatList();
  renderMessages();
}

function renderMessages() {
  const box = $('#messages');
  box.innerHTML = state.messages.map(m => msgHTML(m)).join('') ||
    '<div class="empty-hint">发送第一条消息开始对话</div>';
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
        ${isLastAI ? '<button class="act-regen">🔄 重roll</button>' : ''}
        <button class="act-mem" title="把这条内容的关键信息存为记忆">📌 记住</button>
        <button class="act-edit">✏️ 编辑</button>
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

      // 编辑工具条：保存 / 保存并重新生成 / 取消
      const bar = document.createElement('div');
      bar.style.cssText = 'display:flex;gap:6px;margin-top:6px';
      const btnSave = document.createElement('button');
      btnSave.className = 'btn btn-sm'; btnSave.textContent = '💾 保存';
      const btnRegen = document.createElement('button');
      btnRegen.className = 'btn btn-sm btn-primary';
      btnRegen.textContent = m.role === 'user' ? '💾🔄 保存并重新生成' : '💾✂️ 保存并截断后续';
      const btnCancel = document.createElement('button');
      btnCancel.className = 'btn btn-ghost btn-sm'; btnCancel.textContent = '取消';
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
        if (!text.trim()) { toast('消息内容不能为空', true); done = false; return; }
        try {
          await api('msg_rewrite', { id: m.id, content: text });
          // 前端同步：更新该消息内容，删除其后所有消息
          m.content = text;
          const sw = JSON.parse(m.swipes || '[]'); if (sw[m.swipe_id]) sw[m.swipe_id] = text;
          m.swipes = JSON.stringify(sw);
          state.messages = state.messages.filter(x => x.id <= m.id);
          renderMessages();
          // 编辑用户消息 → 重新生成 AI 回复；编辑 AI 消息 → 仅截断后续（编辑内容即最终结果）
          if (m.role === 'user') {
            await streamGeneration({ action: 'chat_regenerate', chat_id: state.chat.id });
          } else {
            toast('已保存并截断后续消息');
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
      if (!confirm('删除这条消息？')) return;
      await api('msg_delete&id=' + m.id);
      state.messages = state.messages.filter(x => x.id !== m.id);
      renderMessages();
    };
    if (el.querySelector('.act-regen')) el.querySelector('.act-regen').onclick = () => regenerate();
    el.querySelector('.act-mem').onclick = async () => {
      const text = m.content.replace(/\s+/g, ' ').trim();
      await api('mem_add', { chat_id: state.chat.id, content: text.slice(0, 400) });
      toast('已存入记忆 📌');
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

// ---------- SSE 流式对话 ----------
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
  let acc = '';          // 完整内容（用于落库后的状态）
  let shown = '';        // 已显示的内容（限速揭示）
  let queue = '';        // 待揭示缓冲
  let revealTimer = null;
  // 阶段状态提示：气泡顶部一行小灰字，告诉用户系统在干嘛（真实阶段，非假秒表）。
  // 后端 SSE 推 {status} 事件时显示；首个 delta 到达后淡出（见下方 ev.status / ev.delta 分支）。
  const statusEl = document.createElement('div');
  statusEl.className = 'msg-status';
  statusEl.style.display = 'none';
  // 注意：placeholder.innerHTML 是嵌套结构 placeholder > div > (.m-name + .bubble)，
  // .m-name 是内层 div 的直接子节点，不是 placeholder 的直接子节点。
  // 对 placeholder 调 insertBefore(statusEl, .m-name) 会抛
  // "The node before which the new node is to be inserted is not a child of this node"（每次生成必抛）。
  // 必须用 .m-name 的父节点（内层 div）来插。
  const mNameEl = placeholder.querySelector('.m-name');
  mNameEl.parentNode.insertBefore(statusEl, mNameEl);
  // 关键防护：statusEl 可能随 placeholder 被 remove()/openChat 重渲染而脱离文档树。
  // 操作前必须确认 isConnected（仍在 DOM），否则对悬空节点做样式/DOM 操作会抛
  // "Failed to execute 'insertBefore' on 'Node'" 等异常。
  const showStatus = (txt) => {
    if (!statusEl.isConnected) return;   // 节点已脱离文档，静默跳过
    statusEl.textContent = txt;
    statusEl.style.display = 'block';
  };
  const hideStatus = () => {
    if (!statusEl.isConnected) return;   // 同上，避免操作悬空节点
    statusEl.style.display = 'none';
  };
  const CHARS_PER_TICK = 3;   // 每 25ms 吐 3 字 ≈ 120 字/秒，视觉上逐字流动
  const TICK_MS = 25;

  // 限速揭示：把 queue 里的字符逐步移到 shown，渲染 shown（带光标）
  const paint = () => {
    let html = shown ? md(shown) : '';
    html += '<span class="typing-caret">▍</span>';
    bubbleEl.innerHTML = html;
    scrollToBottom();
  };
  const tick = () => {
    if (queue.length === 0) { revealTimer = null; return; }
    const take = Math.min(CHARS_PER_TICK, queue.length);
    shown += queue.slice(0, take);
    queue = queue.slice(take);
    paint();
    revealTimer = setTimeout(tick, TICK_MS);
  };
  const renderStream = () => {
    // delta 只入队，由 tick 匀速揭示——无论后端推送多快都平滑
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
        if (ev.status) {
          // 阶段提示：显示当前真实阶段（准备中 / 思考中），delta 到来后自动淡出。
          showStatus('⏳ ' + ev.status + '…');
        }
        if (ev.delta) {
          hideStatus();   // 模型开始吐字，阶段提示淡出，进入逐字揭示
          acc += ev.delta;
          queue += ev.delta;
          renderStream();
        }
        if (ev.done) {
          // 生成完成：把队列剩余内容一次性补齐，避免最后突然跳一大段
          if (revealTimer) { clearTimeout(revealTimer); revealTimer = null; }
          hideStatus();   // 收尾：确保状态行不残留到 openChat 重渲染
          shown = acc;
          bubbleEl.innerHTML = md(shown);
          scrollToBottom();
          // 短暂延时让用户看到完整结果，再刷新会话数据
          await new Promise(r => setTimeout(r, 120));
          await openChat(state.editingChatId);
          if (ev.auto_summary) toast('🧠 已自动更新对话摘要');
        }
      }
    }
  } catch (e) {
    hideStatus();   // 异常/中止：移除 placeholder 前先收起状态行，避免残留或悬空操作
    if (e.name === 'AbortError') {
      toast('已停止生成');
      if (acc) { placeholder.remove(); await openChat(state.editingChatId); }
    } else {
      toast(e.message, true);
      placeholder.remove();
    }
  } finally {
    if (revealTimer) { clearTimeout(revealTimer); revealTimer = null; }
    queue = '';
    state.generating = false;
    $('#btnSend').disabled = false; $('#btnSend').textContent = '发送';
    state.genAbort = null;
  }
}

async function send() {
  if (!state.chat) return toast('请先选择角色或会话', true);
  const ta = $('#inputText');
  const text = ta.value.trim();
  if (!text || state.generating) return;
  ta.value = ''; ta.style.height = 'auto';
  // 本地先渲染用户消息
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
  const t = prompt('新标题：', state.chat?.title || state.chat?.char_name || '');
  if (!t) return;
  await api('chat_rename', { id: state.chat.id, title: t });
  await loadChats(); openChat(state.chat.id);
};
$('#btnDelChat').onclick = async () => {
  if (!state.chat || !confirm('删除整个会话及全部消息？')) return;
  await api('chat_delete&id=' + state.chat.id);
  state.chat = null; state.messages = [];
  $('#chatTitle').textContent = '选择一个角色开始对话';
  $('#chatSub').textContent = ''; $('#chatActions').classList.add('hidden');
  $('#messages').innerHTML = '<div class="empty-hint">← 从左侧选择角色或会话</div>';
  await loadChats(); renderChatList();
};
$('#btnSummary').onclick = async () => {
  if (!state.chat) return;
  $('#recapText').textContent = '正在阅读剧情并总结…（长对话可能需要十几秒）';
  $('#recapModal').classList.remove('hidden');
  try {
    const j = await api('chat_summary&id=' + state.chat.id);
    $('#recapText').textContent = j.summary;
    $('#chatSub').textContent += ' ｜ 🧠 已有记忆';
  } catch (e) {
    $('#recapModal').classList.add('hidden');
    toast(e.message, true);
  }
};

// 新建会话 / 群聊（选择角色弹窗）
$('#btnNewChat').onclick = () => openPickModal('chat');
$('#btnNewGroup').onclick = () => openPickModal('group');
function openPickModal(mode) {
  if (!state.chars.length) return toast('请先创建角色', true);
  state.pickMode = mode;
  $('#pickTitle').textContent = mode === 'group' ? '选择 ≥2 个角色（多选）' : '选择角色（多选）';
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
  if (!ids.length) return toast('请选择角色', true);
  if (state.pickMode === 'group' && ids.length < 2) return toast('群聊至少选择2个角色', true);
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
    toast('已在设置中配置默认图片目录', true);
    return;
  }
  try {
    const j = await api('char_auto_match', { ids: [charId] });
    const one = (j.results && j.results[0]) || {};
    toast('匹配成功：' + one.name + ' → ' + (one.avatar || '无匹配'));
    await loadChars(); renderCharList();
    renderHall();
  } catch (e) { toast(e.message, true); }
}

// ================= 设置 =================
async function loadSettings() { state.settings = (await api('settings_get')).settings; }
function renderSettings() {
  const s = state.settings;
  const autoDir = (JSON.parse(s.auto_image_dir || '[]') || [])[0] || '';
  $('#settingsForm').innerHTML = `
    <h4>🤖 AI 后端</h4>
    <label>后端类型
      <select id="stBackend">
        <option value="openai" ${s.backend === 'openai' ? 'selected' : ''}>OpenAI 兼容（llama.cpp / OpenRouter / OpenAI…）</option>
        <option value="ollama" ${s.backend === 'ollama' ? 'selected' : ''}>Ollama（原生 /api/chat）</option>
      </select></label>
    <label>API 地址（llama.cpp 例：http://192.168.1.17:8088 ｜ Ollama 例：http://127.0.0.1:11434）
      <input id="stBase" value="${esc(s.api_base)}"></label>
    <label>API Key（本地服务可留空）
      <input id="stKey" type="password" value="${esc(s.api_key)}"></label>
    <label>模型
      <div style="display:flex;gap:6px">
        <input id="stModel" value="${esc(s.model)}" placeholder="如 qwen2.5:7b 或 gpt-4o-mini">
        <button class="btn btn-sm" id="stFetchModels" style="flex-shrink:0">获取列表</button>
      </div>
      <select id="stModelList" class="hidden" style="margin-top:6px"></select>
      <div id="stDetect" class="ci-meta" style="font-size:11px;margin-top:4px;color:var(--text-dim)"></div></label>

    <h4>🖼 图片自动匹配</h4>
    <label>默认图片目录（用于自动匹配角色头像/封面）
      <input id="stAutoDir" value="${esc(autoDir)}" placeholder="例：I:/TavernAI_Portable/酒馆人物">
      <span class="ci-meta" style="display:block;margin-top:2px;font-size:10px;color:var(--text-dim)">
        设置后，角色头像/封面丢失或为空时，会尝试从该目录按角色名+扩展名自动查找图片（如 Celica.png）。
      </span>
    </label>
    <label>允许图片代理读取的根目录（JSON 数组）
      <input id="stMediaRoots" value="${esc(mediaRootsText(s.media_roots))}">
      <span class="ci-meta" style="display:block;margin-top:2px;font-size:10px;color:var(--text-dim)">
        例：["I:/TavernAI_Portable/酒馆人物","I:/TavernAI_Portable/tavern/uploads"]
      </span>
    </label>

    <h4>🎨 场景主题</h4>
    <div class="theme-grid" id="themeGrid">
      ${THEMES.map(t => `<div class="theme-card ${(state.settings.theme || 'tavern') === t.id ? 'active' : ''}" data-t="${t.id}" style="background-image:url(assets/themes/${t.id}.svg)"><span>${t.name}</span></div>`).join('')}
    </div>
    <div style="margin-top:8px;display:flex;gap:6px;align-items:center">
      <button class="btn btn-sm" id="stBgUpload">🖼 自定义背景图</button>
      <input type="file" id="stBgFile" accept="image/*" class="hidden">
      ${state.settings.bg_custom ? '<button class="btn btn-ghost btn-sm" id="stBgClear">✕ 清除自定义</button>' : ''}
    </div>

    <h4>🌐 默认语言</h4>
    <label>角色回复/摘要/记忆统一使用的语言（无需在对话里再说"用中文"）
      <input id="stLang" list="langList" value="${esc(s.lang || '中文')}" placeholder="中文 / English / 日本語 …">
      <datalist id="langList">
        <option>中文</option><option>English</option><option>日本語</option>
        <option>한국어</option><option>Français</option><option>Deutsch</option><option>Español</option><option>Русский</option>
      </datalist></label>

    <h4>🔤 字体大小</h4>
    <label>聊天正文字号（<span id="stFontV">${esc(s.font_size || '16')}</span>px）
      <input id="stFont" type="range" min="12" max="26" step="1" value="${esc(s.font_size || '16')}"></label>

    <h4>🌏 AI 卡片翻译</h4>
    <label>翻译目标语言（任意语言名或代码，如 ZH-CN / English / 日本語 / français）
      <input id="stTranslateLang" list="trLangList" value="${esc(s.translate_lang || 'ZH-CN')}" placeholder="ZH-CN">
      <datalist id="trLangList">
        <option value="ZH-CN"><option value="中文"><option value="English"><option value="日本語">
        <option value="한국어"><option value="Français"><option value="Deutsch"><option value="Español"><option value="Русский">
      </datalist>
      <span class="ci-meta" style="font-size:10px;color:var(--text-dim)">与聊天默认语言（${esc(s.lang || '中文')}）独立：可让 AI 用中文陪聊，同时把角色卡翻译成其它语言。填什么就翻成什么。</span>
    </label>
    <div style="color:var(--text-dim);font-size:12px;margin-bottom:6px">
      把内容语言 ≠ 翻译目标语言（${esc(s.translate_lang || 'ZH-CN')}）的卡片批量用 AI 翻译；
      角色编辑器里勾选「母语英语」的卡片自动跳过。翻译较慢（每张约 1-3 分钟），可中途停止、断点续跑。
    </div>
    <div style="display:flex;gap:6px;flex-wrap:wrap">
      <button class="btn btn-sm" id="stTrScan">📊 统计待翻译</button>
      <button class="btn btn-sm" id="stTrRun" disabled>▶ 开始翻译</button>
      <button class="btn btn-ghost btn-sm" id="stTrStop" disabled>⏹ 停止</button>
    </div>
    <div id="trProg" style="font-size:12px;margin-top:8px;color:var(--text-dim);min-height:18px;white-space:pre-wrap">未开始</div>

    <h4>🎛 生成参数 <button class="btn btn-ghost btn-sm" id="stGenReset" style="margin-left:8px" title="仅恢复下列生成参数为出厂默认值，不改动后端/模型/语言/主题等其它设置；恢复后需点「保存设置」生效">↩ 恢复默认</button></h4>
    <label>Temperature（<span id="stTempV">${esc(s.temperature)}</span>）
      <input id="stTemp" type="range" min="0" max="2" step="0.05" value="${esc(s.temperature)}"></label>
    <label>重复惩罚 repeat_penalty（<span id="stRepPV">${esc(s.repeat_penalty ?? '1.12')}</span>）
      <input id="stRepP" type="range" min="1" max="1.5" step="0.01" value="${esc(s.repeat_penalty ?? '1.12')}">
      <span class="ci-meta" style="font-size:10px">越大越不易复读；1.0=关闭。建议 1.05~1.2，过高会让文字僵硬</span></label>
    <label>惩罚回顾窗口 repeat_last_n
      <input id="stRepLastN" type="number" min="0" max="4096" value="${esc(s.repeat_last_n ?? '1024')}">
      <span class="ci-meta" style="font-size:10px">检查多少 token 内的重复；长回复建议 512</span></label>
    <label>Top K（<span id="stTopKV">${esc(s.top_k ?? '40')}</span>）
      <input id="stTopK" type="range" min="0" max="200" step="1" value="${esc(s.top_k ?? '40')}">
      <span class="ci-meta" style="font-size:10px">只从概率最高的 K 个候选里选；0=不限制</span></label>
    <label>Top P（<span id="stTopPV">${esc(s.top_p ?? '0.92')}</span>）
      <input id="stTopP" type="range" min="0.1" max="1" step="0.01" value="${esc(s.top_p ?? '0.92')}"></label>
    <label>Min P（<span id="stMinPV">${esc(s.min_p ?? '0.05')}</span>）
      <input id="stMinP" type="range" min="0" max="0.3" step="0.01" value="${esc(s.min_p ?? '0.05')}">
      <span class="ci-meta" style="font-size:10px">过滤低概率候选，减少胡言乱语；0=关闭</span>
      <label class="chk" style="margin-top:4px"><input type="checkbox" id="stNoMinP" ${s.no_min_p === '1' ? 'checked' : ''}> 不发送 min_p 参数（vLLM 投机解码不支持，勾选后避免 400 错误）</label></label>
    <label>单次最大回复 tokens
      <input id="stMaxTokens" type="number" value="${esc(s.max_tokens)}"></label>
    <label>上下文预算 tokens（越老的消息越先被裁掉）
      <input id="stMaxCtx" type="number" value="${esc(s.max_context)}"></label>

    <h4>🧠 长期记忆（自动摘要）</h4>
    <label class="chk"><input type="checkbox" id="stAutoSum" ${s.auto_summary === '1' ? 'checked' : ''}> 每 N 条消息自动生成摘要</label>
    <label>N（条数）<input id="stSumEvery" type="number" value="${esc(s.summary_every)}"></label>

    <h4>🎭 群聊发言顺序</h4>
    <label><select id="stGroupTurn">
      <option value="roundrobin" ${s.group_turn === 'roundrobin' ? 'selected' : ''}>轮流（Round-robin）</option>
      <option value="random" ${s.group_turn === 'random' ? 'selected' : ''}>随机</option>
    </select></label>

    <h4>👤 用户 Persona</h4>
    <label>你的名字<input id="stPersonaName" value="${esc(state.user.persona_name || '')}"></label>
    <label>你的人设描述<input id="stPersonaDesc" value="${esc(state.user.persona_desc || '')}"></label>

    <h4>🔐 账号安全</h4>
    <label>当前密码<input id="stOldPass" type="password" autocomplete="current-password"></label>
    <label>新密码（至少 4 位）<input id="stNewPass" type="password" autocomplete="new-password"></label>
    <button class="btn btn-sm" id="stPassBtn" style="margin-bottom:10px">修改密码</button>

    <button class="btn btn-primary" id="stSave" style="width:100%;margin-top:8px">保存设置</button>`;

  $('#stTemp').oninput = e => $('#stTempV').textContent = e.target.value;
  $('#stRepP').oninput = e => $('#stRepPV').textContent = e.target.value;
  $('#stTopK').oninput = e => $('#stTopKV').textContent = e.target.value;
  $('#stTopP').oninput = e => $('#stTopPV').textContent = e.target.value;
  $('#stMinP').oninput = e => $('#stMinPV').textContent = e.target.value;

  // 生成参数恢复默认：只重置本区块字段，值取自后端 settings_defaults()（唯一权威来源），不自动保存
  $('#stGenReset').onclick = async () => {
    if (!confirm('将「生成参数」恢复为出厂默认值？\n\n仅影响：Temperature / repeat_penalty / repeat_last_n / Top K / Top P / Min P / 最大回复 tokens / 上下文预算。\n后端、模型、语言、主题等其它设置不变。\n\n恢复后请点「保存设置」生效。')) return;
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
      if (missing.length) toast('部分默认值缺失：' + missing.join(', '), true);
      else toast('已填入默认参数，请点「保存设置」生效');
    } catch (e) { toast('恢复默认失败：' + e.message, true); }
  };
  $('#stFont').oninput = e => {
    $('#stFontV').textContent = e.target.value;
    document.documentElement.style.setProperty('--fs-msg', e.target.value + 'px');
  };

  // ---- AI 卡片翻译 ----
  let trQueue = [], trStop = false, trRunning = false;
  const trProg = () => $('#trProg');
  $('#stTrScan').onclick = async () => {
    trProg().textContent = '统计中…';
    try {
      const j = await api('char_lang_report');
      trQueue = j.pending || [];
      const pend = trQueue.length;
      trProg().textContent = `共 ${j.total} 张卡：待翻译 ${pend} 张 ｜ 已是${j.target} ${j.already} 张 ｜ 母语卡跳过 ${j.native} 张 ｜ 空内容 ${j.empty} 张`;
      $('#stTrRun').disabled = pend === 0;
    } catch (e) { trProg().textContent = '统计失败：' + e.message; }
  };
  $('#stTrRun').onclick = async () => {
    if (trRunning || !trQueue.length) return;
    trRunning = true; trStop = false;
    $('#stTrRun').disabled = true; $('#stTrStop').disabled = false;
    const total = trQueue.length;
    let ok = 0, fail = 0, skip = 0;
    for (let i = 0; i < trQueue.length && !trStop; i++) {
      const item = trQueue[i];
      trProg().textContent = `翻译中 ${i + 1}/${total}（成功 ${ok}｜失败 ${fail}｜跳过 ${skip}）\n▶ ${esc(item.name)}（原文 ${item.from}）`;
      try {
        const r = await api('char_translate&id=' + item.id);
        if (r.status && r.status.startsWith('skipped')) skip++; else ok++;
      } catch (e) { fail++; trProg().textContent += `\n✕ ${item.name}: ${e.message}`; }
    }
    trRunning = false; $('#stTrStop').disabled = true; $('#stTrRun').disabled = true;
    const done = ok + fail + skip;
    const remain = trQueue.length - done;
    trQueue = remain > 0 ? trQueue.slice(done) : [];
    trProg().textContent += `\n${trStop ? '⏹ 已停止' : '✅ 全部完成'}：成功 ${ok}｜失败 ${fail}｜跳过 ${skip}${remain > 0 ? `｜剩余 ${remain}（可再次点开始续跑）` : ''}`;
    await loadChars();
  };
  $('#stTrStop').onclick = () => { trStop = true; trProg().textContent += '\n等待当前卡片完成…'; };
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
      toast('背景已更新');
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
    if (!oldP || !newP) return toast('请填写当前密码与新密码', true);
    try {
      await api('password_change', { old_password: oldP, new_password: newP });
      $('#stOldPass').value = ''; $('#stNewPass').value = '';
      toast('密码已修改 ✔');
    } catch (e) { toast(e.message, true); }
  };
  $('#stFetchModels').onclick = async () => {
    // 先暂存当前输入再请求
    await api('settings_save', collectSettings(false));
    try {
      const j = await api('models');
      const sel = $('#stModelList');
      sel.classList.remove('hidden');
      sel.innerHTML = '<option value="">— 从后端获取到 ' + j.models.length + ' 个模型 —</option>' +
        j.models.map(m => `<option>${esc(m)}</option>`).join('');
      sel.onchange = () => { if (sel.value) $('#stModel').value = sel.value; };
      // 显示自动探测到的后端类型与能力
      if (j.detect) {
        const d = j.detect;
        const typeName = { vllm: 'vLLM', llamacpp: 'llama.cpp', ollama: 'Ollama', openai: 'OpenAI 兼容' }[d.type] || d.type;
        const bits = ['已识别后端：<b style="color:var(--accent)">' + esc(typeName) + '</b>'];
        if (d.max_model_len) bits.push('上下文上限 ' + d.max_model_len.toLocaleString());
        bits.push(d.accepts_min_p ? '支持 min_p' : '已自动关闭 min_p（不兼容）');
        $('#stDetect').innerHTML = bits.join(' · ');
      }
      if (!j.models.length) toast('后端未返回模型列表', true);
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
    toast('设置已保存');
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
    lang: $('#stLang').value.trim() || '中文',
    translate_lang: $('#stTranslateLang') ? ($('#stTranslateLang').value.trim() || 'ZH-CN') : (state.settings.translate_lang || 'ZH-CN'),
    font_size: $('#stFont').value,
  };
}

// ================= 弹窗通用关闭 =================
$$('.modal').forEach(m => {
  m.addEventListener('click', e => { if (e.target === m || e.target.closest('[data-close]')) m.classList.add('hidden'); });
});

// ================= Fate Three-Lives (card draw) =================
let fateCurrentCard = null;
let fateRolling = false;

function fateReset() {
  fateCurrentCard = null;
  $('#fateCardBack').classList.remove('hidden');
  $('#fateCardFront').classList.add('hidden');
  $('#fateLoading').classList.add('hidden');
  $('#fateSuitSymbol').textContent = '🎴';
  $('#fateNumber').textContent = '?';
  $('#fateSuitTag').textContent = '';
  $('#fateCharName').textContent = '';
  $('#fateCharDesc').textContent = '';
  $('#fateCharMeta').textContent = '';
  $('#fateRoll').disabled = false;
  $('#fateAccept').disabled = true;
  $('#fateDiscard').disabled = true;
  fateRolling = false;
}

async function fateRoll() {
  if (fateRolling) return;
  fateRolling = true;
  fateCurrentCard = null;
  $('#fateCardBack').classList.remove('hidden');
  $('#fateCardFront').classList.add('hidden');
  $('#fateLoading').classList.remove('hidden');
  $('#fateRoll').disabled = true;
  $('#fateAccept').disabled = true;
  $('#fateDiscard').disabled = true;
  $('#fateSuitSymbol').textContent = '🎴';
  $('#fateNumber').textContent = '?';

  // 牌背滚动动画（花色符号 + 数字快速变化）
  const suits = [
    { id: 'fantasy', symbol: '🜁', color: '#7B2FBE' },
    { id: 'cyber', symbol: '⚙', color: '#0A84FF' },
    { id: 'wuxia', symbol: '⚔', color: '#E53E3E' },
    { id: 'urban', symbol: '🏙', color: '#718096' },
    { id: 'cthulhu', symbol: '🐙', color: '#2D3748' },
    { id: 'history', symbol: '📜', color: '#D69E2E' },
    { id: 'apocalypse', symbol: '☢', color: '#B7791F' },
    { id: 'xianxia', symbol: '☯', color: '#38A169' },
  ];
  let animId;
  const animate = () => {
    const s = suits[Math.floor(Math.random() * suits.length)];
    const n = Math.floor(Math.random() * 99999) + 1;
    $('#fateSuitSymbol').textContent = s.symbol;
    $('#fateSuitSymbol').style.color = s.color;
    $('#fateNumber').textContent = n;
    animId = requestAnimationFrame(() => setTimeout(animate, 50 + Math.random() * 50));
  };
  animate();

  // 调后端生成
  try {
    const j = await api('fate_generate');
    cancelAnimationFrame(animId);
    fateCurrentCard = j.card;
    $('#fateLoading').classList.add('hidden');
    $('#fateCardBack').classList.add('hidden');
    $('#fateCardFront').classList.remove('hidden');
    const seed = fateCurrentCard.seed;
    $('#fateSuitTag').textContent = seed.symbol + ' ' + seed.name + ' · ' + seed.number;
    $('#fateSuitTag').style.color = seed.color;
    $('#fateCharName').textContent = fateCurrentCard.name;
    // 从描述中提取性别（男/女/他/她/它），没有则显示「未知」
    const desc = fateCurrentCard.description || '';
    const gender = /女|她|female/i.test(desc) ? '♀ 女' : /男|他|male/i.test(desc) ? '♂ 男' : '？ 未知';
    $('#fateCharGender').textContent = gender;
    $('#fateCharDesc').textContent = desc;
    let metaHtml = '';
    if (fateCurrentCard.personality) metaHtml += '<div><b>性格：</b>' + esc(fateCurrentCard.personality) + '</div>';
    if (fateCurrentCard.scenario) metaHtml += '<div style="margin-top:6px"><b>场景：</b>' + esc(fateCurrentCard.scenario) + '</div>';
    if (fateCurrentCard.first_message) metaHtml += '<div style="margin-top:6px"><b>开场白：</b>' + esc(fateCurrentCard.first_message) + '</div>';
    $('#fateCharMeta').innerHTML = metaHtml;
    $('#fateRoll').disabled = false;
    $('#fateAccept').disabled = false;
    $('#fateDiscard').disabled = false;
    fateRolling = false;
  } catch (e) {
    cancelAnimationFrame(animId);
    $('#fateLoading').classList.add('hidden');
    $('#fateCardBack').classList.remove('hidden');
    $('#fateRoll').disabled = false;
    fateRolling = false;
    toast(e.message, true);
  }
}

async function fateAccept() {
  if (!fateCurrentCard) return;
  const c = fateCurrentCard;
  const body = {
    name: c.name,
    description: c.description,
    personality: c.personality,
    scenario: c.scenario,
    first_message: c.first_message,
    example_dialogue: c.example_dialogue,
    alt_greetings: JSON.stringify(c.alternate_greetings || []),
    creator_notes: c.creator_notes + '\n[缘定三生] ' + c.seed.symbol + ' ' + c.seed.name + ' · ' + c.seed.number,
    tags: JSON.stringify(['缘定三生', c.seed.name]),
  };
  try {
    await api('char_save', body);
    $('#fateModal').classList.add('hidden');
    fateReset();
    await loadChars(); renderCharList();
    toast('已收下「' + c.name + '」入卡库');
  } catch (e) { toast(e.message, true); }
}

$('#btnFate').onclick = () => {
  $('#fateModal').classList.remove('hidden');
  fateReset();
};
$('#fateRoll').onclick = () => fateRoll();
$('#fateAccept').onclick = () => fateAccept();
$('#fateDiscard').onclick = () => {
  fateReset();
  toast('已弃牌，可再抽一缘');
};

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