// 弹窗可拖拽调整大小：右下角手柄，尺寸按 modal id 存 localStorage
(function () {
  document.querySelectorAll('.modal .modal-box').forEach(box => {
    const modal = box.closest('.modal');
    const id = modal.id || 'modal';
    const key = 'tavern_modal_size_' + id;

    // 恢复上次尺寸
    try {
      const saved = JSON.parse(localStorage.getItem(key) || 'null');
      if (saved && saved.w > 0 && saved.h > 0) {
        box.style.width = saved.w + 'px';
        box.style.height = saved.h + 'px';
        box.style.maxHeight = 'none';
      }
    } catch (e) { }

    // 加手柄
    const handle = document.createElement('div');
    handle.className = 'modal-resize-handle';
    handle.textContent = '◢';
    handle.title = 'Drag to resize';
    box.appendChild(handle);

    let sx = 0, sy = 0, sw = 0, sh = 0, active = false;
    handle.addEventListener('mousedown', e => {
      e.preventDefault();
      e.stopPropagation();
      active = true;
      sx = e.clientX; sy = e.clientY;
      const r = box.getBoundingClientRect();
      sw = r.width; sh = r.height;
      box.classList.add('resizing');
      document.addEventListener('mousemove', onMove);
      document.addEventListener('mouseup', onUp);
    });

    function onMove(e) {
      if (!active) return;
      const w = Math.max(320, Math.min(window.innerWidth * 0.96, sw + (e.clientX - sx)));
      const h = Math.max(220, Math.min(window.innerHeight * 0.94, sh + (e.clientY - sy)));
      box.style.width = w + 'px';
      box.style.height = h + 'px';
      box.style.maxHeight = 'none';
    }
    function onUp() {
      if (!active) return;
      active = false;
      box.classList.remove('resizing');
      document.removeEventListener('mousemove', onMove);
      document.removeEventListener('mouseup', onUp);
      try {
        localStorage.setItem(key, JSON.stringify({ w: Math.round(box.offsetWidth), h: Math.round(box.offsetHeight) }));
      } catch (e) { }
    }
  });
})();
