/* 本地离线轻量富文本编辑器（无外网依赖）
 * 用法：<textarea class="richeditor" name="anpai"></textarea>
 * 脚本扫描所有 .richeditor，生成 contenteditable 面板；提交时把 HTML 回填到原 textarea。
 * 粘贴 Word 时浏览器原生保留 <table>/<img>/加粗/列表等格式；内嵌图片/附件自动上传后替换为服务器路径。
 */
(function (global, document) {
  'use strict';

  var UPLOAD_URL = '/admin/?do=editor_upload';
  var DOC_UPLOAD_URL = '/admin/?do=editor_upload_doc';
  var CSRF_TOKEN = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

  function el(tag, attrs, html) {
    var n = document.createElement(tag);
    if (attrs) {
      for (var k in attrs) {
        if (k === 'class') n.className = attrs[k];
        else if (k === 'title') n.title = attrs[k];
        else n.setAttribute(k, attrs[k]);
      }
    }
    if (html != null) n.innerHTML = html;
    return n;
  }

  var FONTS = [
    { v: '', t: '字体' },
    { v: 'SimSun', t: '宋体' },
    { v: 'SimHei', t: '黑体' },
    { v: 'Microsoft YaHei', t: '微软雅黑' },
    { v: 'KaiTi', t: '楷体' },
    { v: 'FangSong', t: '仿宋' },
    { v: 'Arial', t: 'Arial' }
  ];
  // 字号 value 为具体像素，直接包裹到选中文字
  var SIZES = [
    { v: '', t: '字号' },
    { v: '12', t: '小 12px' },
    { v: '14', t: '中 14px' },
    { v: '16', t: '大 16px' },
    { v: '18', t: '较大 18px' },
    { v: '24', t: '特大 24px' },
    { v: '28', t: '超大 28px' },
    { v: '32', t: '标题 32px' }
  ];

  var TOOLS = [
    { cmd: 'undo', label: '↶', title: '撤销' },
    { cmd: 'redo', label: '↷', title: '重做' },
    { sep: true },
    { type: 'select', cmd: 'fontName', options: FONTS, title: '字体' },
    { type: 'select', cmd: 'fontSize', options: SIZES, title: '字号' },
    { sep: true },
    { cmd: 'bold', label: 'B', title: '加粗', style: 'font-weight:bold' },
    { cmd: 'italic', label: 'I', title: '斜体', style: 'font-style:italic' },
    { cmd: 'underline', label: 'U', title: '下划线', style: 'text-decoration:underline' },
    { cmd: 'strikeThrough', label: 'S', title: '删除线' },
    { cmd: 'subscript', label: '下标', title: '下标' },
    { cmd: 'superscript', label: '上标', title: '上标' },
    { sep: true },
    { type: 'color', cmd: 'foreColor', title: '文字颜色' },
    { type: 'color', cmd: 'hiliteColor', title: '背景颜色' },
    { sep: true },
    { cmd: 'formatBlock', arg: 'h2', label: '标题', title: '大标题' },
    { cmd: 'formatBlock', arg: 'h3', label: '小节', title: '小标题' },
    { cmd: 'formatBlock', arg: 'p', label: '正文', title: '段落' },
    { cmd: 'formatBlock', arg: 'blockquote', label: '引用', title: '引用块' },
    { sep: true },
    { cmd: 'justifyLeft', label: '左', title: '左对齐' },
    { cmd: 'justifyCenter', label: '中', title: '居中' },
    { cmd: 'justifyRight', label: '右', title: '右对齐' },
    { cmd: 'justifyFull', label: '两端', title: '两端对齐' },
    { cmd: 'indent', label: '缩进', title: '增加缩进' },
    { cmd: 'outdent', label: '缩出', title: '减少缩进' },
    { sep: true },
    { cmd: 'insertUnorderedList', label: '• 列表', title: '无序列表' },
    { cmd: 'insertOrderedList', label: '1. 列表', title: '有序列表' },
    { sep: true },
    { cmd: 'insertHorizontalRule', label: '分割线', title: '插入分割线' },
    { cmd: 'insertHTML', arg: '<table border="1" cellpadding="6" cellspacing="0" style="border-collapse:collapse;width:100%;"><tbody><tr><td>&nbsp;</td><td>&nbsp;</td></tr><tr><td>&nbsp;</td><td>&nbsp;</td></tr></tbody></table><p></p>', label: '表格', title: '插入表格' },
    { cmd: 'createLink', label: '链接', title: '插入链接' },
    { cmd: 'unlink', label: '去链接', title: '移除链接' },
    { type: 'image', label: '图片', title: '上传/粘贴图片' },
    { type: 'doc', label: '附件', title: '上传 Word/PDF 附件' },
    { sep: true },
    { cmd: 'removeFormat', label: '清格式', title: '清除格式' },
    { type: 'source', label: '源码', title: '查看/编辑 HTML 源码' }
  ];

  function saveRange(editor) {
    var sel = global.getSelection();
    if (!sel.rangeCount) return null;
    var range = sel.getRangeAt(0);
    if (!editor.contains(range.commonAncestorContainer)) return editor._range || null;
    editor._range = range.cloneRange();
    return editor._range;
  }

  function restoreRange(editor, range) {
    var r = range || editor._range;
    editor.focus();
    if (!r) return;
    var sel = global.getSelection();
    sel.removeAllRanges();
    sel.addRange(r);
  }

  function insertNode(editor, node) {
    restoreRange(editor);
    var sel = global.getSelection();
    if (sel.rangeCount && editor.contains(sel.getRangeAt(0).commonAncestorContainer)) {
      var range = sel.getRangeAt(0);
      range.collapse(false);
      range.insertNode(node);
      var after = document.createRange();
      after.setStartAfter(node);
      after.collapse(true);
      sel.removeAllRanges();
      sel.addRange(after);
    } else {
      editor.appendChild(node);
    }
  }

  function sync(editor) {
    editor._textarea.value = editor.innerHTML;
  }

  function uploadFile(file, editor) {
    if (!file) return;
    var fd = new FormData();
    fd.append('file', file);
    fd.append('csrf_token', CSRF_TOKEN);
    var placeholder = el('img', { 'data-loading': '1', style: 'max-width:120px;opacity:.4' });
    placeholder.alt = '上传中…';
    var sel = saveRange(editor);
    insertNode(editor, placeholder);

    var xhr = new XMLHttpRequest();
    xhr.open('POST', editor._uploadUrl || UPLOAD_URL);
    xhr.onload = function () {
      try {
        var res = JSON.parse(xhr.responseText);
        if (res.ok && res.url) {
          placeholder.src = res.url;
          delete placeholder.dataset.loading;
          placeholder.alt = res.name || '';
          placeholder.style.cssText = 'max-width:100%;height:auto;';
        } else {
          placeholder.remove();
          restoreRange(editor, sel);
          alert(res.error || '图片上传失败');
        }
      } catch (e) {
        placeholder.remove();
        alert('图片上传失败');
      }
      sync(editor);
    };
    xhr.onerror = function () { placeholder.remove(); alert('图片上传失败'); };
    xhr.send(fd);
  }

  function uploadDoc(file, editor) {
    if (!file) return;
    var fd = new FormData();
    fd.append('file', file);
    fd.append('csrf_token', CSRF_TOKEN);
    var sel = saveRange(editor);
    var xhr = new XMLHttpRequest();
    xhr.open('POST', editor._docUrl || DOC_UPLOAD_URL);
    xhr.onload = function () {
      try {
        var res = JSON.parse(xhr.responseText);
        if (res.ok && res.url) {
          restoreRange(editor, sel);
          var a = el('a', { href: res.url, target: '_blank' }, res.name || '附件');
          insertNode(editor, a);
        } else {
          alert(res.error || '文档上传失败');
        }
      } catch (e) {
        alert('文档上传失败');
      }
      sync(editor);
    };
    xhr.onerror = function () { alert('文档上传失败'); };
    xhr.send(fd);
  }

  // 字号：用 span 包裹选中文字，写具体像素
  function applySize(editor, px) {
    restoreRange(editor);
    var sel = global.getSelection();
    if (!sel.rangeCount) return;
    var range = sel.getRangeAt(0);
    if (range.collapsed) { alert('请先在正文中选中要调整字号的文字，再选择字号。'); return; }
    var span = el('span', { style: 'font-size:' + px + 'px;' });
    var wrapped = false;
    try {
      range.surroundContents(span);
      wrapped = true;
    } catch (e) {
      // 选区跨多个元素边界：退化为插入纯文本包裹
      var text = range.toString();
      if (text) {
        var safe = text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        document.execCommand('insertHTML', false, '<span style="font-size:' + px + 'px;">' + safe + '</span>');
      }
    }
    if (wrapped) {
      sel.removeAllRanges();
      var nr = document.createRange();
      nr.selectNodeContents(span);
      sel.addRange(nr);
    }
    saveRange(editor);
    sync(editor);
  }

  function exec(editor, cmd, arg) {
    restoreRange(editor);
    if (cmd === 'createLink') {
      var url = global.prompt('输入链接地址：', 'https://');
      if (!url) return;
      document.execCommand('createLink', false, url);
      sync(editor);
      return;
    }
    document.execCommand('styleWithCSS', false, true);
    document.execCommand(cmd, false, arg || null);
    saveRange(editor);
    sync(editor);
  }

  // 检测编辑器内当前选中的图片（点击图片或框选范围包含图片）
  function getSelectedImg(editor) {
    var sel = global.getSelection();
    if (!sel || !sel.rangeCount) return null;
    var node = sel.anchorNode;
    if (node && node.nodeType === 1 && node.tagName === 'IMG' && editor.contains(node)) return node;
    // 折叠选区落在图片前后：锚点元素偏移处（或前一个兄弟节点）是 IMG
    if (node && node.nodeType === 1) {
      var atNode = node.childNodes[sel.anchorOffset];
      if (atNode && atNode.nodeType === 1 && atNode.tagName === 'IMG') return atNode;
      var prevNode = node.childNodes[sel.anchorOffset - 1];
      if (prevNode && prevNode.nodeType === 1 && prevNode.tagName === 'IMG') return prevNode;
    }
    var range = sel.getRangeAt(0);
    var root = range.commonAncestorContainer;
    root = root.nodeType === 1 ? root : root.parentElement;
    if (root && editor.contains(root)) {
      var imgs = root.querySelectorAll('img');
      for (var i = 0; i < imgs.length; i++) {
        if (range.intersectsNode(imgs[i])) return imgs[i];
      }
    }
    return null;
  }

  // 刷新图片工具条：选中图片时启用并回填当前宽度，否则禁用
  function updateImgBar(editor, bar) {
    if (!bar) return;
    var img = getSelectedImg(editor);
    editor._selectedImg = img || null;
    var oldSel = editor.querySelector('img.rd-img-sel');
    if (oldSel) oldSel.classList.remove('rd-img-sel');
    if (img) {
      img.classList.add('rd-img-sel');
      bar.style.opacity = '1';
      bar.style.pointerEvents = 'auto';
      var wInp = bar.querySelector('.rd-imgw');
      if (wInp) wInp.value = img.style.width || img.getAttribute('width') || '';
    } else {
      bar.style.opacity = '.45';
      bar.style.pointerEvents = 'none';
    }
  }

  // 点击图片时显式选中（contenteditable 单击图片常为折叠选区，靠选区 API 检测会失败）
  function selectImg(editor, img) {
    if (!img || !editor.contains(img)) return;
    editor._selectedImg = img;
    var oldSel = editor.querySelector('img.rd-img-sel');
    if (oldSel && oldSel !== img) oldSel.classList.remove('rd-img-sel');
    img.classList.add('rd-img-sel');
    var bar = editor._imgBar;
    if (bar) {
      bar.style.opacity = '1';
      bar.style.pointerEvents = 'auto';
      var wInp = bar.querySelector('.rd-imgw');
      if (wInp) wInp.value = img.style.width || img.getAttribute('width') || '';
    }
    // 让浏览器原生选中该图，给出可见选中态；失败不影响工具条
    try {
      var sel = global.getSelection();
      var range = document.createRange();
      range.selectNode(img);
      sel.removeAllRanges();
      sel.addRange(range);
      saveRange(editor);
    } catch (e) {}
  }

  // 图片对齐：left 行内左排可并排；center 独占一行居中；right 右浮动可环绕
  function applyImgAlign(editor, mode) {
    var img = editor._selectedImg;
    if (!img) return;
    if (mode === 'center') {
      img.style.display = 'block';
      img.style.float = 'none';
      img.style.margin = '8px auto';
    } else if (mode === 'right') {
      img.style.display = 'inline-block';
      img.style.float = 'right';
      img.style.margin = '4px 0 4px 8px';
    } else {
      img.style.display = 'inline-block';
      img.style.float = 'none';
      img.style.margin = '4px 8px 4px 0';
    }
    saveRange(editor);
    sync(editor);
  }

  // 图片等比宽度：纯数字按 px，也接受 50%；高度自动保持比例
  function applyImgWidth(editor, wInp) {
    var img = editor._selectedImg;
    if (!img) return;
    var v = (wInp.value || '').trim();
    if (!v) return;
    if (/^\d+(\.\d+)?$/.test(v)) v = v + 'px';
    if (!/^\d+(\.\d+)?(px|%)$/.test(v)) { alert('宽度请输入数字（px）或百分比，例如 400 或 50%'); return; }
    img.style.width = v;
    img.style.height = 'auto';
    saveRange(editor);
    sync(editor);
  }

  function toggleSource(editor, textarea, wrap, btn) {
    if (!editor._sourceMode) {
      sync(editor);
      editor.style.display = 'none';
      if (editor._imgBar) editor._imgBar.style.display = 'none';
      textarea.style.display = '';
      textarea.value = editor.innerHTML;
      editor._sourceMode = true;
      btn.classList.add('on');
    } else {
      editor.innerHTML = textarea.value;
      editor.style.display = '';
      if (editor._imgBar) editor._imgBar.style.display = '';
      textarea.style.display = 'none';
      editor._sourceMode = false;
      btn.classList.remove('on');
      sync(editor);
    }
  }

  function build(textarea) {
    var editor = el('div', { class: 'rd-editor' });
    editor.contentEditable = 'true';
    editor.spellcheck = false;
    editor.innerHTML = textarea.value || '';
    editor._textarea = textarea;
    editor._uploadUrl = textarea.dataset.upload || UPLOAD_URL;
    editor._docUrl = textarea.dataset.docUpload || DOC_UPLOAD_URL;
    editor._sourceMode = false;
    editor._range = null;

    var toolbar = el('div', { class: 'rd-toolbar' });
    TOOLS.forEach(function (t) {
      if (t.sep) { toolbar.appendChild(el('span', { class: 'rd-sep' })); return; }

      if (t.type === 'select') {
        var sel = el('select', { class: 'rd-select', title: t.title || '' });
        t.options.forEach(function (o) {
          var opt = el('option', { value: o.v }, o.t);
          sel.appendChild(opt);
        });
        // 下拉框不能阻止 mousedown 默认行为，否则原生下拉列表无法展开；
        // 编辑器失焦时已在 blur 中保存选区，change 时由 exec/applySize 恢复。
        sel.addEventListener('change', function () {
          if (sel.value !== '') {
            if (t.cmd === 'fontSize') applySize(editor, sel.value);
            else exec(editor, t.cmd, sel.value);
          }
          sel.selectedIndex = 0;
        });
        toolbar.appendChild(sel);
        return;
      }

      if (t.type === 'color') {
        var col = el('input', { type: 'color', class: 'rd-color', title: t.title || '', value: '#333333' });
        // 颜色选择器依赖原生弹层，同样不能阻止 mousedown；选区由 exec 恢复。
        col.addEventListener('input', function () { exec(editor, t.cmd, col.value); });
        toolbar.appendChild(col);
        return;
      }

      var btn = el('button', { type: 'button', class: 'rd-btn', title: t.title || '' }, t.label);
      btn.style.cssText = t.style || '';
      btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
      btn.addEventListener('click', function () {
        if (t.type === 'image') {
          var inp = el('input', { type: 'file', accept: 'image/*' });
          inp.style.display = 'none';
          inp.addEventListener('change', function () { uploadFile(inp.files[0], editor); });
          document.body.appendChild(inp);
          inp.click();
          return;
        }
        if (t.type === 'doc') {
          var dinp = el('input', { type: 'file', accept: '.doc,.docx,.pdf,.xls,.xlsx' });
          dinp.style.display = 'none';
          dinp.addEventListener('change', function () { uploadDoc(dinp.files[0], editor); });
          document.body.appendChild(dinp);
          dinp.click();
          return;
        }
        if (t.type === 'source') { toggleSource(editor, textarea, wrap, btn); return; }
        exec(editor, t.cmd, t.arg);
      });
      toolbar.appendChild(btn);
    });

    // 图片专用工具条：先点击选中正文图片，再调宽度与对齐
    var imgBar = el('span', { class: 'rd-imgbar', title: '先点击选中正文图片，再调整宽度与对齐' });
    imgBar.style.cssText = 'display:inline-flex;align-items:center;gap:4px;margin-left:6px;padding-left:8px;border-left:1px solid #c8d2dc;opacity:.45;pointer-events:none;';
    var imgLbl = el('span', { class: 'rd-imglbl' }, '图片');
    imgLbl.style.cssText = 'font-size:12px;color:#5a6b7b;';
    var wInp = el('input', { type: 'text', class: 'rd-imgw', placeholder: '宽px/%', title: '输入宽度，如 400 或 50%；高度自动等比' });
    wInp.style.cssText = 'width:74px;height:28px;border:1px solid #c8d2dc;border-radius:3px;padding:0 6px;font-size:12px;';
    var bL = el('button', { type: 'button', class: 'rd-btn', title: '靠左（可与其他图并排）' }, '左');
    var bC = el('button', { type: 'button', class: 'rd-btn', title: '居中（独占一行）' }, '中');
    var bR = el('button', { type: 'button', class: 'rd-btn', title: '靠右（右浮动，可环绕）' }, '右');
    [bL, bC, bR].forEach(function (b) { b.addEventListener('mousedown', function (e) { e.preventDefault(); }); });
    bL.addEventListener('click', function () { applyImgAlign(editor, 'left'); });
    bC.addEventListener('click', function () { applyImgAlign(editor, 'center'); });
    bR.addEventListener('click', function () { applyImgAlign(editor, 'right'); });
    wInp.addEventListener('change', function () { applyImgWidth(editor, wInp); });
    wInp.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); applyImgWidth(editor, wInp); } });
    imgBar.appendChild(imgLbl);
    imgBar.appendChild(wInp);
    imgBar.appendChild(bL);
    imgBar.appendChild(bC);
    imgBar.appendChild(bR);
    toolbar.appendChild(imgBar);
    editor._imgBar = imgBar;

    var wrap = el('div', { class: 'rd-wrap' });
    wrap.appendChild(toolbar);
    wrap.appendChild(editor);

    ['input', 'blur', 'keyup', 'mouseup', 'click'].forEach(function (ev) {
      editor.addEventListener(ev, function (e) {
        saveRange(editor); sync(editor);
        // 点击图片：直接以事件目标显式选中，避免折叠选区导致工具条无法激活
        if (ev === 'click' && e.target && e.target.tagName === 'IMG' && editor.contains(e.target)) {
          selectImg(editor, e.target);
        } else if (ev !== 'blur') {
          // blur（如点击宽度输入框）时保留已选图片与工具条，避免图片引用被清空
          updateImgBar(editor, imgBar);
        }
      });
    });
    document.addEventListener('selectionchange', function () {
      if (editor._sourceMode) return;
      var sel0 = global.getSelection();
      if (sel0 && sel0.rangeCount && editor.contains(sel0.anchorNode)) updateImgBar(editor, imgBar);
    });

    // 粘贴：Word 富文本由浏览器原生保留；拦截粘贴进来的本地/剪贴板图片并上传
    editor.addEventListener('paste', function (e) {
      var items = (e.clipboardData && e.clipboardData.items) || [];
      for (var i = 0; i < items.length; i++) {
        if (items[i].type && items[i].type.indexOf('image/') === 0) {
          var file = items[i].getAsFile();
          if (file) { e.preventDefault(); uploadFile(file, editor); return; }
        }
      }
      setTimeout(function () { saveRange(editor); sync(editor); }, 0);
    });

    // 拖拽本地图片上传
    editor.addEventListener('drop', function (e) {
      var f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
      if (f && /^image\//.test(f.type)) {
        e.preventDefault();
        uploadFile(f, editor);
      }
    });

    textarea.style.display = 'none';
    textarea.parentNode.insertBefore(wrap, textarea);
    // 表单提交前兜底回填（源码模式下 textarea 本身即最新值）
    var form = textarea.closest('form');
    if (form && !form._rdBound) {
      form._rdBound = true;
      form.addEventListener('submit', function () {
        if (!editor._sourceMode) sync(editor);
      });
    }
  }

  function init() {
    var nodes = document.querySelectorAll('textarea.richeditor');
    for (var i = 0; i < nodes.length; i++) build(nodes[i]);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})(window, document);
