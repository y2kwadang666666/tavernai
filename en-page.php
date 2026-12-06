<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Laowa Tavern</title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Ctext x='2' y='26' font-size='24'%3E%F0%9F%8D%BA%3C/text%3E%3C/svg%3E">
<script>
/* 主题模式：在 body 解析前设定，避免首屏闪白/闪黑 */
(function(){try{var m=localStorage.getItem('wb_mode');if(m==='light'){document.documentElement.dataset.mode='light';document.documentElement.style.colorScheme='light';}}catch(e){}})();
</script>
<style>
/* ==========================================================================
   老瓦酒馆 / TavernAI · 界面样式
   Copyright (c) 2026 Johnson Sun · SPDX-License-Identifier: MIT
   零外部依赖：无框架、无 CDN，全部为原生 CSS。
   主题：暗黑（默认） / 浅色（html[data-mode="light"]），毛玻璃 + 现代圆角。
   ========================================================================== */

/* ---------- 1. 设计令牌 ---------- */
:root{
  color-scheme: dark;
  --bg:#0f0c09;
  --bg-veil:radial-gradient(ellipse at 50% 26%, #2a1d12 0%, var(--bg) 70%);
  --panel:rgba(32,24,18,.55);
  --panel-solid:#1d1712;
  --panel2:rgba(255,255,255,.055);
  --glass-brd:rgba(255,255,255,.09);
  --glass-blur:18px;
  --glass-sat:150%;
  --text:#ece3d3;
  --text-dim:#a2948a;
  --accent:#e3b273;
  --accent2:#9a7638;
  --accent-soft:rgba(227,178,115,.14);
  --danger:#ff8a7a;
  --ok:#8bd08f;
  --ai-bubble:rgba(255,255,255,.055);
  --user-bubble:linear-gradient(135deg, rgba(227,178,115,.26), rgba(227,178,115,.11));
  --bubble-brd:rgba(255,255,255,.08);
  --user-brd:rgba(227,178,115,.26);
  --shadow-sm:0 2px 10px rgba(0,0,0,.26);
  --shadow-md:0 14px 40px rgba(0,0,0,.42);
  --shadow-inset:inset 0 1px 0 rgba(255,255,255,.06);
  --r-sm:10px; --r-md:14px; --r-lg:20px; --r-xl:26px;
  --scene-overlay:rgba(10,8,6,.62);
  --scroll-thumb:rgba(255,255,255,.14);
  --code-bg:rgba(0,0,0,.35);
}

/* 浅色模式：同一套令牌，整体反相。
   选择器特异性 (0,1,2) 高于 body[data-theme="..."]，故光色模式优先于场景主题配色。 */
html[data-mode="light"] body{
  color-scheme:light;
  --bg:#f5efe4;
  --bg-veil:radial-gradient(ellipse at 50% 26%, #fffdf8 0%, #efe7da 74%);
  --panel:rgba(255,255,255,.62);
  --panel-solid:#fffdf9;
  --panel2:rgba(38,28,18,.05);
  --glass-brd:rgba(38,28,18,.10);
  --text:#2c241c;
  --text-dim:#6f6357;
  --accent:#8a5c22;
  --accent2:#b3863f;
  --accent-soft:rgba(138,92,34,.10);
  --danger:#c2402f;
  --ok:#3f8a4a;
  --ai-bubble:rgba(255,255,255,.78);
  --user-bubble:linear-gradient(135deg, rgba(198,142,58,.22), rgba(198,142,58,.10));
  --bubble-brd:rgba(38,28,18,.08);
  --user-brd:rgba(160,110,40,.24);
  --shadow-sm:0 2px 8px rgba(60,45,30,.10);
  --shadow-md:0 16px 40px rgba(60,45,30,.16);
  --shadow-inset:inset 0 1px 0 rgba(255,255,255,.75);
  --scene-overlay:rgba(252,248,240,.70);
  --scroll-thumb:rgba(38,28,18,.18);
  --code-bg:rgba(38,28,18,.07);
}

/* ---------- 2. 基础 ---------- */
*{box-sizing:border-box;margin:0;padding:0}
html,body{height:100%}
body{
  background-color:var(--bg);
  background-image:var(--bg-veil);
  color:var(--text);
  font-family:"Microsoft YaHei","PingFang SC",system-ui,-apple-system,"Segoe UI",sans-serif;
  font-size:14px;
  overflow:hidden;
  transition:background-color .3s ease,color .3s ease;
}
.hidden{display:none!important}
button{font-family:inherit;cursor:pointer}
input,textarea,select{
  font-family:inherit;font-size:14px;width:100%;outline:none;
  color:var(--text);
  background:var(--panel2);
  border:1px solid var(--glass-brd);
  border-radius:var(--r-sm);
  padding:9px 11px;
  backdrop-filter:blur(8px);
  -webkit-backdrop-filter:blur(8px);
  transition:border-color .18s,box-shadow .18s,background .18s;
}
input:focus,textarea:focus,select:focus{
  border-color:var(--accent2);
  box-shadow:0 0 0 3px var(--accent-soft);
}
textarea{resize:vertical;line-height:1.55}
::placeholder{color:var(--text-dim);opacity:.7}

/* ---------- 3. 按钮 ---------- */
.btn{
  color:var(--text);
  background:var(--panel2);
  border:1px solid var(--glass-brd);
  border-radius:var(--r-sm);
  padding:8px 16px;font-size:13px;
  backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);
  transition:background .18s,border-color .18s,color .18s,transform .12s,box-shadow .18s;
}
.btn:hover{border-color:var(--accent2);color:var(--accent);background:var(--accent-soft)}
.btn:active{transform:translateY(1px)}
.btn-primary{
  background:linear-gradient(135deg,#eec089,#cf9a4e);
  border-color:transparent;color:#2a1c0e;font-weight:700;
  box-shadow:0 6px 18px rgba(226,178,115,.20);
}
.btn-primary:hover{background:linear-gradient(135deg,#f5cb99,#d9a558);color:#2a1c0e;filter:brightness(1.03)}
.btn-ghost{background:transparent;border-color:transparent;color:var(--text-dim)}
.btn-ghost:hover{color:var(--accent);background:var(--accent-soft)}
.btn-danger:hover{color:var(--danger)}
.btn-sm{padding:6px 12px;font-size:12px}
.btn-xs{padding:4px 10px;font-size:12px}
.btn:disabled{opacity:.45;cursor:not-allowed}

/* ---------- 4. 登录层 ---------- */
.login-view{
  height:100%;display:flex;align-items:center;justify-content:center;padding:24px;
  background-color:var(--bg);background-image:var(--bg-veil);
}
.login-card{
  width:360px;max-width:92vw;padding:38px 32px 24px;
  display:flex;flex-direction:column;gap:12px;text-align:center;
  background:var(--panel);
  backdrop-filter:blur(var(--glass-blur)) saturate(var(--glass-sat));
  -webkit-backdrop-filter:blur(var(--glass-blur)) saturate(var(--glass-sat));
  border:1px solid var(--glass-brd);
  border-radius:var(--r-xl);
  box-shadow:var(--shadow-md),var(--shadow-inset);
  animation:cardIn .5s cubic-bezier(.22,.9,.3,1) both;
}
@keyframes cardIn{from{opacity:0;transform:translateY(14px) scale(.985)}to{opacity:1;transform:none}}
.login-logo{font-size:44px;line-height:1;filter:drop-shadow(0 6px 14px rgba(0,0,0,.45))}
.login-card h1{color:var(--accent);font-size:26px;letter-spacing:1.5px}
.login-sub{color:var(--text-dim);font-size:13px;margin-bottom:6px}
.login-msg{color:var(--danger);font-size:13px;min-height:18px}
.login-lang{display:flex;gap:8px;justify-content:center;margin-top:10px;flex-wrap:wrap}
.login-license{
  margin-top:8px;padding-top:12px;font-size:11px;line-height:1.6;color:var(--text-dim);
  border-top:1px solid var(--glass-brd);letter-spacing:.02em;
}

/* ---------- 5. 布局 ---------- */
.app{display:flex;height:100%}
.sidebar{
  width:300px;min-width:300px;display:flex;flex-direction:column;
  background:var(--panel);
  backdrop-filter:blur(var(--glass-blur)) saturate(var(--glass-sat));
  -webkit-backdrop-filter:blur(var(--glass-blur)) saturate(var(--glass-sat));
  border-right:1px solid var(--glass-brd);
  box-shadow:var(--shadow-sm);
  transition:background .3s ease;
}
.sidebar-title{
  padding:16px;font-weight:700;font-size:17px;color:var(--accent);
  border-bottom:1px solid var(--glass-brd);letter-spacing:.5px;
}
.side-nav{display:flex;gap:4px;padding:8px;border-bottom:1px solid var(--glass-brd)}
.nav-btn{
  flex:1;padding:8px 2px;font-size:12px;color:var(--text-dim);
  background:transparent;border:1px solid transparent;border-radius:var(--r-sm);
  transition:background .18s,color .18s,border-color .18s;
}
.nav-btn:hover{color:var(--text);background:var(--panel2)}
.nav-btn.active{background:var(--accent-soft);color:var(--accent);border-color:var(--user-brd)}
.side-panel{flex:1;overflow-y:auto;padding:10px}
.panel-actions{display:flex;gap:6px;margin-bottom:10px;flex-wrap:wrap}
.side-footer{
  display:flex;flex-direction:column;gap:5px;
  padding:10px 14px;border-top:1px solid var(--glass-brd);
  font-size:12px;color:var(--text-dim);
}
.side-footer-row{display:flex;align-items:center;justify-content:space-between;gap:8px}
.side-license{
  font-size:10.5px;line-height:1.5;color:var(--text-dim);opacity:.8;
  letter-spacing:.02em;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;
}

/* ---------- 6. 角色 / 会话列表 ---------- */
.char-list,.chat-list,.wi-list,.pick-list{display:flex;flex-direction:column;gap:6px}
.char-item{
  display:flex;gap:8px;align-items:center;padding:8px;position:relative;cursor:pointer;
  border:1px solid transparent;border-radius:var(--r-md);
  transition:background .18s,border-color .18s,transform .15s;
}
.char-item:hover{background:var(--panel2);border-color:var(--glass-brd);transform:translateY(-1px)}
.char-item img,.chat-ava{
  width:42px;height:42px;border-radius:50%;object-fit:cover;flex-shrink:0;
  background:var(--panel2);border:1px solid var(--glass-brd);
  box-shadow:var(--shadow-sm);
}
.char-select{flex-shrink:0;width:16px;height:16px;cursor:pointer}
.char-select:checked,.char-item .char-select:checked{accent-color:var(--accent)}
.char-batch-bar{display:flex;align-items:center;gap:6px;padding:4px 0;margin-bottom:8px;flex-wrap:wrap}
.char-batch-bar .ci-meta{font-size:11px}
.char-item .ci-body{flex:1;min-width:0}
.ci-name{font-weight:700;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.ci-meta{font-size:11px;color:var(--text-dim);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.ci-acts{position:absolute;right:8px;top:8px;display:none;gap:2px}
.char-item:hover .ci-acts{display:flex}
.fav-on{color:var(--accent)}
.chat-item{
  padding:10px;cursor:pointer;
  border:1px solid transparent;border-radius:var(--r-md);
  transition:background .18s,border-color .18s;
}
.chat-item:hover{background:var(--panel2);border-color:var(--glass-brd)}
.chat-item.active{background:var(--accent-soft);border-color:var(--user-brd)}
.chat-item .ci-name{display:flex;align-items:center;gap:6px}

/* ---------- 7. 设置面板 ---------- */
.settings-form label{display:block;font-size:12px;color:var(--text-dim);margin-bottom:10px}
.settings-form input,.settings-form select{margin-top:4px;color:var(--text)}
.settings-form h4{color:var(--accent);font-size:13px;margin:14px 0 8px;letter-spacing:.5px}
.chk{display:flex!important;align-items:center;gap:6px;font-size:12px!important;color:var(--text-dim)}
.chk input{width:auto!important}

/* ---------- 8. 聊天区 ---------- */
.chat-area{flex:1;display:flex;flex-direction:column;min-width:0}
.chat-header{
  display:flex;align-items:center;justify-content:space-between;gap:8px;
  padding:12px 18px;
  background:var(--panel);
  backdrop-filter:blur(var(--glass-blur)) saturate(var(--glass-sat));
  -webkit-backdrop-filter:blur(var(--glass-blur)) saturate(var(--glass-sat));
  border-bottom:1px solid var(--glass-brd);
  box-shadow:var(--shadow-sm);
  transition:background .3s ease;
}
.chat-title-wrap{min-width:0}
.chat-title{font-weight:700;font-size:15px}
.chat-sub{font-size:12px;color:var(--text-dim);margin-top:2px;max-width:520px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.chat-actions{display:flex;gap:6px}

.messages{
  flex:1;overflow-y:auto;padding:22px 8%;
  display:flex;flex-direction:column;gap:16px;
  background-image:linear-gradient(var(--scene-overlay),var(--scene-overlay)), var(--scene, none);
  background-size:cover;background-position:center;background-attachment:local;
}
body.custom-bg .messages{
  background-image:linear-gradient(var(--scene-overlay),var(--scene-overlay)), var(--user-scene);
}
.empty-hint{margin:auto;color:var(--text-dim);font-size:14px}

/* 气泡：现代圆角（一侧收角形成指向） */
.msg{display:flex;gap:10px;max-width:85%;align-items:flex-start}
.msg.user{align-self:flex-end;flex-direction:row-reverse}
.msg img{
  width:36px;height:36px;border-radius:50%;object-fit:cover;flex-shrink:0;margin-top:3px;
  background:var(--panel2);border:1px solid var(--glass-brd);box-shadow:var(--shadow-sm);
}
.msg .bubble{
  padding:12px 16px;line-height:1.7;word-break:break-word;white-space:pre-wrap;
  font-size:var(--fs-msg,15px);color:var(--text);
  background:var(--ai-bubble);
  border:1px solid var(--bubble-brd);
  border-radius:var(--r-lg) var(--r-lg) var(--r-lg) 7px;
  backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px);
  box-shadow:var(--shadow-sm),var(--shadow-inset);
  transition:background .3s ease,border-color .3s ease,box-shadow .3s ease,opacity .26s ease,transform .26s cubic-bezier(.22,.9,.3,1);
}
.msg.user .bubble{
  background:var(--user-bubble);
  border-color:var(--user-brd);
  border-radius:var(--r-lg) var(--r-lg) 7px var(--r-lg);
}
/* 新气泡入场：仅首次绘制时生效（@starting-style），重渲染不重播动画 */
@starting-style{
  .msg .bubble{opacity:0;transform:translateY(8px) scale(.98)}
}
/* 流式生成中的气泡：轻微呼吸感边框提示“正在书写” */
.msg.streaming .bubble{
  border-color:var(--user-brd);
  box-shadow:var(--shadow-sm),0 0 0 1px var(--accent-soft),var(--shadow-inset);
  animation:bubbleBreath 2.2s ease-in-out infinite;
}
@keyframes bubbleBreath{
  0%,100%{box-shadow:var(--shadow-sm),0 0 0 1px var(--accent-soft),var(--shadow-inset)}
  50%{box-shadow:var(--shadow-sm),0 0 0 4px var(--accent-soft),var(--shadow-inset)}
}
.msg .m-name{font-size:11px;color:var(--accent);margin-bottom:5px;font-weight:700;letter-spacing:.3px}
.msg .m-acts{
  display:flex;gap:4px;margin-top:8px;opacity:0;flex-wrap:wrap;align-items:center;
  transition:opacity .18s;
}
.msg:hover .m-acts,.msg:focus-within .m-acts{opacity:1}
.m-acts button{
  background:transparent;border:none;color:var(--text-dim);font-size:11px;
  padding:3px 7px;border-radius:7px;transition:background .15s,color .15s;
}
.m-acts button:hover{color:var(--accent);background:var(--panel2)}
.swipe-bar{display:flex;align-items:center;gap:4px;font-size:11px;color:var(--text-dim)}

/* 打字机光标：由 JS 逐字揭示时跟随文本尾部 */
.typing-caret{
  display:inline-block;width:.45ch;margin-left:2px;
  color:var(--accent);transform-origin:left center;
  animation:caretPulse .95s ease-in-out infinite;
}
@keyframes caretPulse{
  0%,100%{opacity:.28;transform:scaleY(.72)}
  50%{opacity:1;transform:scaleY(1)}
}
.msg em{color:var(--text-dim);font-style:italic}
.msg strong{color:var(--accent);font-weight:700}
.msg code{
  background:var(--code-bg);padding:1px 6px;border-radius:6px;font-size:12px;
  border:1px solid var(--bubble-brd);
}

/* 输入区 */
.input-bar{
  display:flex;gap:10px;align-items:flex-end;padding:14px 8%;
  background:var(--panel);
  backdrop-filter:blur(var(--glass-blur)) saturate(var(--glass-sat));
  -webkit-backdrop-filter:blur(var(--glass-blur)) saturate(var(--glass-sat));
  border-top:1px solid var(--glass-brd);
  transition:background .3s ease;
}
.input-bar textarea{flex:1;max-height:140px;min-height:44px;border-radius:var(--r-md)}

/* ---------- 9. 弹窗 ---------- */
.modal{
  position:fixed;inset:0;z-index:100;
  display:flex;align-items:center;justify-content:center;padding:16px;
  background:rgba(0,0,0,.55);
  backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);
}
.modal-box{
  position:relative;display:flex;flex-direction:column;
  width:480px;max-width:94vw;max-height:88vh;min-width:320px;min-height:220px;
  background:var(--panel);
  backdrop-filter:blur(24px) saturate(var(--glass-sat));
  -webkit-backdrop-filter:blur(24px) saturate(var(--glass-sat));
  border:1px solid var(--glass-brd);
  border-radius:var(--r-xl);
  box-shadow:var(--shadow-md),var(--shadow-inset);
  animation:modalIn .3s cubic-bezier(.22,.9,.3,1) both;
}
@keyframes modalIn{from{opacity:0;transform:translateY(12px) scale(.97)}to{opacity:1;transform:none}}
.modal-lg{width:820px}
.modal-resize-handle{
  position:absolute;right:4px;bottom:4px;width:18px;height:18px;z-index:3;
  cursor:nwse-resize;user-select:none;opacity:.45;color:var(--text-dim);
  font-size:13px;line-height:18px;text-align:center;transition:opacity .15s,color .15s;
}
.modal-resize-handle:hover{opacity:1;color:var(--accent)}
.modal-box.resizing{transition:none;user-select:none}
.modal-head{
  display:flex;justify-content:space-between;align-items:center;
  padding:16px 20px;border-bottom:1px solid var(--glass-brd);
  font-weight:700;color:var(--accent);
}
.modal-close{background:none;border:none;color:var(--text-dim);font-size:15px;transition:color .15s}
.modal-close:hover{color:var(--danger)}
.modal-body{padding:18px 20px;overflow-y:auto}
.modal-foot{
  display:flex;justify-content:flex-end;gap:8px;align-items:center;
  padding:14px 20px;border-top:1px solid var(--glass-brd);
}
.modal-body label{display:block;font-size:12px;color:var(--text-dim);margin-bottom:10px}
.modal-body input,.modal-body textarea,.modal-body select{margin-top:4px}

/* 右上角语言切换 */
.lang-switch-top{
  position:fixed;top:12px;right:18px;z-index:150;
  min-width:86px;padding:7px 12px;font-size:12px;font-weight:600;line-height:1.2;
  white-space:nowrap;cursor:pointer;
  color:var(--text);background:var(--panel);
  backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);
  border:1px solid var(--glass-brd);border-radius:var(--r-sm);
  box-shadow:var(--shadow-sm);display:none;
  transition:border-color .18s,color .18s,background .18s;
}
body:has(#appView:not(.hidden)) .lang-switch-top{display:block}
body.app-ready .lang-switch-top{display:block}
.lang-switch-top:hover{border-color:var(--accent);color:var(--accent)}
body.lang-switching{opacity:0;transition:opacity .12s ease}

/* ---------- 10. 角色编辑器 ---------- */
.char-editor{display:flex;gap:18px}
.ce-left{width:130px;flex-shrink:0}
.avatar-upload{
  width:120px;height:120px;overflow:hidden;position:relative;cursor:pointer;
  display:flex;flex-direction:column;align-items:center;justify-content:center;
  border:2px dashed var(--glass-brd);border-radius:var(--r-lg);
  background:var(--panel2);transition:border-color .18s,background .18s;
}
.avatar-upload:hover{border-color:var(--accent2);background:var(--accent-soft)}
.avatar-upload img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.avatar-upload span{font-size:11px;color:var(--text-dim);z-index:1}
.ce-right{flex:1;min-width:0}
.ce-right details{margin-top:4px}
.ce-right summary{font-size:12px;color:var(--text-dim);cursor:pointer;margin-bottom:8px}

/* ---------- 11. 世界书 ---------- */
.wi-entries{display:flex;flex-direction:column;gap:10px;margin-top:6px}
.wi-entry{
  padding:12px;background:var(--panel2);
  border:1px solid var(--glass-brd);border-radius:var(--r-md);
}
.wi-entry input[type=text]{margin-bottom:6px}
.wi-entry .we-row{display:flex;gap:8px;margin-bottom:6px}
.wi-entry .we-row>*:first-child{flex:3}
.wi-entry .we-row>*:last-child{flex:7}
.wi-entry .we-opts{display:flex;gap:14px;margin-top:6px;flex-wrap:wrap}
.wi-entry .we-del{float:right;background:none;border:none;color:var(--danger);font-size:12px}
.wi-item{
  display:flex;justify-content:space-between;padding:10px;cursor:pointer;
  border:1px solid transparent;border-radius:var(--r-md);
  transition:background .18s,border-color .18s;
}
.wi-item:hover{background:var(--panel2);border-color:var(--glass-brd)}

/* ---------- 12. 提示条 ---------- */
.toast{
  position:fixed;bottom:26px;left:50%;transform:translateX(-50%);z-index:200;
  padding:11px 22px;font-size:13px;
  color:var(--text);background:var(--panel);
  backdrop-filter:blur(18px) saturate(var(--glass-sat));
  -webkit-backdrop-filter:blur(18px) saturate(var(--glass-sat));
  border:1px solid var(--accent2);border-radius:var(--r-md);
  box-shadow:var(--shadow-md);
  animation:toastIn .25s ease both;
}
@keyframes toastIn{from{opacity:0;transform:translate(-50%,10px)}to{opacity:1;transform:translate(-50%,0)}}
.toast.err{border-color:var(--danger)}

/* ---------- 13. 大厅 ---------- */
.hall-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.hall-card{
  display:flex;flex-direction:column;overflow:hidden;
  background:var(--panel2);
  border:1px solid var(--glass-brd);border-radius:var(--r-lg);
  box-shadow:var(--shadow-sm);
  transition:transform .18s,border-color .18s,box-shadow .18s;
}
.hall-card:hover{border-color:var(--accent2);transform:translateY(-3px);box-shadow:var(--shadow-md)}
.hall-img{position:relative;height:130px;cursor:pointer;background:var(--panel2)}
.hall-img img{display:block;width:100%;height:100%;object-fit:cover}
.hall-img:hover::after{
  content:"💬 进入聊天";position:absolute;inset:0;z-index:2;
  display:flex;align-items:center;justify-content:center;
  background:rgba(0,0,0,.45);color:#fff;font-size:14px;font-weight:700;
  backdrop-filter:blur(2px);
}
.hall-img-empty{display:flex;align-items:center;justify-content:center;width:100%;height:100%;font-size:40px;opacity:.5}
.hall-body{flex:1;display:flex;flex-direction:column;gap:6px;padding:10px 12px}
.hall-name{font-weight:700;font-size:14px;color:var(--accent);cursor:pointer}
.hall-intro{
  flex:1;font-size:12px;line-height:1.55;color:var(--text-dim);
  display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;
}
.hall-tags{display:flex;gap:4px;flex-wrap:wrap}
.hall-tags span{
  font-size:10px;color:var(--text-dim);padding:1px 8px;
  background:var(--panel2);border:1px solid var(--glass-brd);border-radius:999px;
}
.hall-btns{display:flex;gap:6px;margin-top:2px}
.hall-btns .act-chat{flex:1}

/* ---------- 14. 图库 ---------- */
.gal-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px}
.gal-item{
  position:relative;overflow:hidden;
  background:var(--panel2);border:1px solid var(--glass-brd);border-radius:var(--r-md);
}
.gal-item img{display:block;width:100%;height:120px;object-fit:cover}
.gal-item .gal-cap{
  padding:5px 6px;font-size:11px;
  background:transparent;border:none;border-top:1px solid var(--glass-brd);border-radius:0;
}
.gal-acts{display:flex;justify-content:space-between;padding:4px 6px 6px}
.gal-acts button{
  padding:3px 7px;font-size:11px;color:var(--text-dim);
  background:transparent;border:none;border-radius:7px;
  transition:background .15s,color .15s;
}
.gal-acts button:hover{color:var(--accent);background:var(--panel2)}
.gal-acts .gal-del:hover{color:var(--danger)}
.gal-cover{outline:2px solid var(--accent);outline-offset:-2px}

/* ---------- 15. 记忆 ---------- */
.mem-hint{
  margin-bottom:10px;padding:9px 12px;font-size:12px;line-height:1.65;color:var(--text-dim);
  background:var(--panel2);border:1px solid var(--glass-brd);border-radius:var(--r-sm);
}
.mem-list{display:flex;flex-direction:column;gap:6px;max-height:320px;overflow-y:auto}
.mem-item{
  display:flex;align-items:flex-start;gap:8px;padding:8px 11px;font-size:12px;line-height:1.55;
  background:var(--panel2);border:1px solid var(--glass-brd);border-radius:var(--r-sm);
}
.mem-src{flex-shrink:0}
.mem-txt{flex:1;word-break:break-word}
.mem-del{flex-shrink:0;font-size:11px;color:var(--text-dim);background:none;border:none;cursor:pointer}
.mem-del:hover{color:var(--danger)}
.recap-text{min-height:120px;font-size:13px;line-height:1.8;white-space:pre-wrap}

/* ---------- 16. 场景主题（背景图 + 配色变体） ---------- */
body[data-theme="tavern"]{--scene:url("themes/tavern.svg")}
body[data-theme="bedroom"]{--bg:#140f1f;--panel:rgba(29,22,48,.58);--panel2:rgba(255,255,255,.06);--glass-brd:rgba(183,155,255,.14);--accent:#b79bff;--accent2:#6f57b8;--user-bubble:linear-gradient(135deg,rgba(183,155,255,.26),rgba(183,155,255,.10));--user-brd:rgba(183,155,255,.28);--ai-bubble:rgba(255,255,255,.055);--scene:url("themes/bedroom.svg")}
body[data-theme="hotel"]{--bg:#0b1a1f;--panel:rgba(18,38,43,.58);--panel2:rgba(255,255,255,.06);--glass-brd:rgba(227,200,133,.14);--accent:#e3c885;--accent2:#9a8148;--user-bubble:linear-gradient(135deg,rgba(227,200,133,.24),rgba(227,200,133,.10));--user-brd:rgba(227,200,133,.26);--scene:url("themes/hotel.svg")}
body[data-theme="office"]{--bg:#10161f;--panel:rgba(26,34,48,.58);--panel2:rgba(255,255,255,.06);--glass-brd:rgba(127,212,255,.14);--accent:#7fd4ff;--accent2:#3f7fa8;--user-bubble:linear-gradient(135deg,rgba(127,212,255,.24),rgba(127,212,255,.10));--user-brd:rgba(127,212,255,.26);--scene:url("themes/office.svg")}
body[data-theme="forest"]{--bg:#07120a;--panel:rgba(13,31,20,.58);--panel2:rgba(255,255,255,.06);--glass-brd:rgba(159,224,138,.14);--accent:#9fe08a;--accent2:#4e8a44;--user-bubble:linear-gradient(135deg,rgba(159,224,138,.24),rgba(159,224,138,.10));--user-brd:rgba(159,224,138,.26);--scene:url("themes/forest.svg")}
body[data-theme="city"]{--bg:#080b16;--panel:rgba(16,21,39,.58);--panel2:rgba(255,255,255,.06);--glass-brd:rgba(255,127,176,.14);--accent:#ff7fb0;--accent2:#a04a75;--user-bubble:linear-gradient(135deg,rgba(255,127,176,.24),rgba(255,127,176,.10));--user-brd:rgba(255,127,176,.26);--scene:url("themes/city.svg")}

/* 场景主题卡片 */
.theme-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:6px}
.theme-card{
  position:relative;height:64px;overflow:hidden;cursor:pointer;
  background-size:cover;background-position:center;
  border:2px solid var(--glass-brd);border-radius:var(--r-md);
  transition:border-color .18s,transform .15s;
}
.theme-card:hover{transform:translateY(-1px)}
.theme-card.active{border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-soft)}
.theme-card span{
  position:absolute;left:0;right:0;bottom:0;padding:2px 0;
  background:rgba(0,0,0,.6);color:#fff;font-size:11px;text-align:center;
}

/* ---------- 17. 滚动条 ---------- */
::-webkit-scrollbar{width:9px;height:9px}
::-webkit-scrollbar-track{background:transparent}
::-webkit-scrollbar-thumb{background:var(--scroll-thumb);border-radius:999px}
::-webkit-scrollbar-thumb:hover{background:var(--accent2)}

/* ---------- 18. 响应式 ---------- */
@media(max-width:760px){
  .sidebar{width:100%;min-width:0}
  .app{flex-direction:column}
  .messages{padding:14px 4%}
  .input-bar{padding:10px 4%}
}

/* ---------- 19. 沉浸阅读 ---------- */
.app.immersive .sidebar{display:none!important}
.app.immersive .chat-area{flex:1;width:100%}
.app.immersive .messages{padding:22px max(24px, calc((100% - 900px) / 2))}
.app.immersive .input-bar{padding:14px max(24px, calc((100% - 900px) / 2))}
.app.immersive .msg{max-width:100%}
#btnImmersive{white-space:nowrap}
.app.immersive #btnImmersive{color:var(--accent);border:1px solid var(--accent2)}

/* ---------- 20. 无障碍：尊重系统的减少动画偏好 ---------- */
@media(prefers-reduced-motion:reduce){
  *,*::before,*::after{animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important}
  .messages{scroll-behavior:auto}
}
</style>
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
    <div class="login-lang">
      <button class="btn btn-ghost btn-sm" onclick="switchLang('cn')" title="切换到中文">🌐 中文</button>
      <button class="btn btn-ghost btn-sm" data-mode-toggle title="Toggle dark / light theme">☀️ Light</button>
    </div>
    <div id="loginMsg" class="login-msg"></div>
    <div class="login-license">Released under the MIT License · Copyright © 2026 Johnson Sun</div>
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
      <div class="panel-actions"><button class="btn btn-primary btn-sm" id="btnNewWI">＋ New World Book</button></div>
      <div class="wi-list" id="wiList"></div>
    </div>
    <div class="side-panel hidden" id="panelSettings">
      <div class="settings-form" id="settingsForm"></div>
    </div>
    <div class="side-footer">
      <div class="side-footer-row">
        <span id="whoami"></span>
        <button class="btn btn-ghost btn-xs" id="btnLogout">Logout</button>
      </div>
      <div class="side-license">MIT License · © 2026 Johnson Sun</div>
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
      <button class="btn btn-ghost btn-xs" id="btnThemeMode" data-mode-toggle title="Toggle dark / light theme">☀️ Light</button>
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
<script src="assets/app-en.js?v=20261207a"></script>
</body>
</html>
