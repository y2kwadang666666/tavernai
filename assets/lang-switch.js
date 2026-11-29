// 语言切换：登录页与侧栏/右上角各有一个下拉，共用 cookie 机制
// 切换时先淡出当前页面，再跳转，避免生硬闪烁；用 replace 不留历史栈
(function () {
  const cur = document.documentElement.lang === 'en' ? 'en' : 'cn';
  const selects = [
    document.getElementById('langSwitchLogin'),
    document.getElementById('langSwitch')
  ].filter(Boolean);

  selects.forEach(sel => {
    sel.value = cur;
    sel.onchange = () => {
      const v = sel.value === 'en' ? 'en' : 'cn';
      if (v === cur) return;
      document.cookie = 'wb_lang=' + v + '; path=/; max-age=31536000; SameSite=Lax';
      // 淡出：给 body 加 class，CSS 过渡 120ms，随后跳转
      document.body.classList.add('lang-switching');
      setTimeout(() => location.replace(location.pathname + location.search), 130);
    };
  });
})();
