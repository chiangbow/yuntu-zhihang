<?php
$pdo = DB::pdo();
$typeName = [
    'top'      => '首页顶部轮播(top)',
    'hero'     => '首页五宫格小图(hero)',
];
$editId = (int)($_GET['edit'] ?? 0);
$editNew = isset($_GET['edit']); // 是否点了“新增/编辑”入口（含 edit=0 新增）
$edit = null;
if ($editId > 0) {
    $st = $pdo->prepare("SELECT * FROM flash_img WHERE id = ?");
    $st->execute([$editId]);
    $edit = $st->fetch() ?: null;
}
$filter = trim($_GET['sec'] ?? '');
$where = ''; $params = [];
if ($filter !== '') { $where = 'WHERE types = ?'; $params[] = $filter; }
$list = $pdo->prepare("SELECT * FROM flash_img $where ORDER BY types ASC, sortid ASC, id DESC");
$list->execute($params);
$list = $list->fetchAll();
?>
<div class="card">
  <h3 style="color:#3d5a80;margin-bottom:14px;">图片 / 轮播管理（<?= count($list) ?> 条）
    <a class="btn orange" href="/admin/?a=banners&edit=0" style="float:right;">+ 新增图片位</a>
  </h3>

  <div class="form-row" style="margin-bottom:14px;">
    <form method="get" action="/admin/">
      <input type="hidden" name="a" value="banners">
      <label>按类型筛选</label>
      <select name="sec" onchange="this.form.submit()">
        <option value="">全部类型</option>
        <?php foreach ($typeName as $k => $v): ?>
          <option value="<?= $k ?>" <?= $filter === $k ? 'selected' : '' ?>><?= $v ?></option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>

  <?php if (!empty($_GET['banner_picked'])): ?>
    <div class="alog-ok" style="background:#e6f6ec;border:1px solid #b7e4c7;color:#1a7f37;border-radius:6px;padding:9px 13px;margin-bottom:14px;font-size:13px;">已选用 Pixabay 图片作为该图片位（已下载到本站并记录版权），前台对应位置已更新。</div>
  <?php endif; ?>
  <?php if (!empty($_GET['banner_pick_err'])): ?>
    <div class="alog-warn" style="background:#fdf3e3;border:1px solid #f0d9b5;color:#9a6700;border-radius:6px;padding:9px 13px;margin-bottom:14px;font-size:13px;">Pixabay 选图失败：<?= e((string)$_GET['banner_pick_err']) ?>；可重试或改用本地上传。</div>
  <?php endif; ?>

  <?php if ($edit !== null || $editNew): ?>
  <form method="post" action="/admin/" enctype="multipart/form-data">
    <input type="hidden" name="do" value="banner_save">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="form-row"><label>标题</label><input type="text" name="title" value="<?= e($edit['title'] ?? '') ?>"></div>
    <div class="form-row"><label>图片路径（上传后自动覆盖，可留空沿用）</label><input type="text" name="imgpath" value="<?= e($edit['imgpath'] ?? '') ?>" placeholder="uploads/banner/..."></div>
    <div class="form-row"><label>上传图片（jpg/png/gif/webp，≤5MB）</label><input type="file" name="imgfile" accept="image/*"></div>
    <div class="form-row">
      <div style="background:#f2f6fc;border:1px solid #d6e4f5;color:#33415c;border-radius:6px;padding:10px 14px;font-size:12px;line-height:1.9;">
        <div style="font-weight:700;color:#3d5a80;margin-bottom:4px;">各类型建议图片尺寸（前台按比例缩放 / cover 裁剪，关键文字与主体请放在画面中间安全区，勿贴上下边缘）：</div>
        <div>① 首页顶部轮播（top）：建议 <b>1600×800 px</b>（2:1），前台显示约 878×430；轮播上已有网页叠加标题，图内不要再放关键文字。</div>
        <div>② 首页五宫格小图（hero）：建议 <b>640×400 px</b>（约 1.55:1，2x），前台每格显示约 167×108。</div>
        <div style="color:#7a8699;">通用要求：单张 ≤5MB；图片内若做营销文字，左右各留 ≥40px、上下各留 ≥30px 安全边距。</div>
      </div>
    </div>
    <div class="form-row">
      <label>Pixabay 选图</label>
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <?php if ($editId > 0): ?>
        <button type="button" class="btn" id="bannerPixabayPickBtn" style="background:#2c6e2c;padding:6px 14px;">从 Pixabay 选择图片</button>
        <span class="muted" style="font-size:12px;">按关键词搜索 Pixabay 横图，点选后自动下载到 uploads/banner 并记录版权；采用后覆盖当前图片。</span>
        <?php else: ?>
        <span class="muted" style="font-size:12px;">请先点底部「保存图片位」建立该图片位，保存后即可从 Pixabay 选择图片。</span>
        <?php endif; ?>
      </div>
    </div>
    <div class="form-row"><label>跳转链接</label><input type="text" name="href" value="<?= e($edit['href'] ?? '') ?>"></div>
    <div class="form-row"><label>类型</label>
      <select name="types">
        <?php
        $editType = $edit['types'] ?? 'top';
        // 历史旧类型（如 home）不在新字典时，补一个当前值选项，避免编辑保存时被静默改成 top
        if ($edit && !isset($typeName[$editType])):
        ?>
          <option value="<?= e($editType) ?>" selected><?= e($editType) ?>（旧类型，建议改选对应板块横幅）</option>
        <?php endif; ?>
        <?php foreach ($typeName as $k => $v): ?>
          <option value="<?= $k ?>" <?= $editType === $k ? 'selected' : '' ?>><?= $v ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-row"><label>排序（数字越小越靠前）</label><input type="text" name="sortid" value="<?= e($edit['sortid'] ?? '0') ?>"></div>
    <button class="btn" type="submit">保存图片位</button>
    <a class="btn gray" href="/admin/?a=banners">取消</a>
  </form>

  <?php if ($editId > 0): ?>
  <div id="bannerPxModal" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.45);align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:10px;width:min(980px,94vw);max-height:88vh;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 18px 50px rgba(0,0,0,.3);">
      <div style="display:flex;align-items:center;justify-content:space-between;padding:14px 18px;border-bottom:1px solid #eee;">
        <b style="font-size:15px;color:#3d5a80;">从 Pixabay 选择图片</b>
        <button type="button" id="bannerPxClose" class="btn gray" style="padding:4px 12px;">关闭</button>
      </div>
      <div style="padding:12px 18px;border-bottom:1px solid #f0f0f0;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
        <input type="text" id="bannerPxQ" maxlength="100" placeholder="输入关键词，如 北京 故宫 / 三亚 海滩" style="flex:1;min-width:220px;padding:7px 10px;border:1px solid #ccc;border-radius:5px;">
        <button type="button" id="bannerPxSearch" class="btn" style="background:#2c6e2c;">搜索</button>
        <span class="muted" style="font-size:12px;">图片来自 Pixabay（Pixabay Content License），采用后下载到本站并记录版权。</span>
      </div>
      <div id="bannerPxGrid" style="flex:1;overflow:auto;padding:14px 18px;display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px;align-content:start;">
        <div class="muted" style="grid-column:1/-1;text-align:center;padding:30px 0;">输入关键词后点「搜索」。</div>
      </div>
      <div style="padding:10px 18px;border-top:1px solid #eee;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
        <div style="display:flex;gap:8px;align-items:center;">
          <button type="button" id="bannerPxPrev" class="btn gray" style="padding:5px 12px;">上一页</button>
          <span id="bannerPxPage" class="muted" style="font-size:12px;">第 1 页</span>
          <button type="button" id="bannerPxNext" class="btn gray" style="padding:5px 12px;">下一页</button>
        </div>
        <button type="button" id="bannerPxUse" class="btn" disabled style="background:#004da5;padding:7px 18px;opacity:.5;">采用此图</button>
      </div>
    </div>
  </div>
  <script>
  (function () {
    var modal = document.getElementById('bannerPxModal');
    var btn = document.getElementById('bannerPixabayPickBtn');
    if (!modal || !btn) { return; }
    var qInp = document.getElementById('bannerPxQ');
    var grid = document.getElementById('bannerPxGrid');
    var pageLbl = document.getElementById('bannerPxPage');
    var prevBtn = document.getElementById('bannerPxPrev');
    var nextBtn = document.getElementById('bannerPxNext');
    var useBtn = document.getElementById('bannerPxUse');
    var closeBtn = document.getElementById('bannerPxClose');
    var token = '<?= e(csrf_token()) ?>';
    var bannerId = <?= (int)$editId ?>;
    var defaultQ = <?= json_encode(trim((string)($edit['title'] ?? '')) !== '' ? trim((string)$edit['title']) : '', JSON_UNESCAPED_UNICODE) ?>;
    var page = 1, total = 0, selected = null, loading = false;

    function openModal() {
      modal.style.display = 'flex';
      if (!qInp.value.trim()) { qInp.value = defaultQ; }
      if (!grid.dataset.loaded) { doSearch(1); }
    }
    function closeModal() { modal.style.display = 'none'; }
    function setUseEnabled() {
      useBtn.disabled = !selected;
      useBtn.style.opacity = selected ? '1' : '.5';
    }
    function doSearch(p) {
      if (loading) { return; }
      var q = qInp.value.trim();
      if (!q) { grid.innerHTML = '<div class="muted" style="grid-column:1/-1;text-align:center;padding:30px 0;">请输入关键词。</div>'; return; }
      loading = true; page = p || 1; selected = null; setUseEnabled();
      grid.innerHTML = '<div class="muted" style="grid-column:1/-1;text-align:center;padding:30px 0;">搜索中…</div>';
      fetch('/admin/?a=tour_pixabay_search&sec=banners&q=' + encodeURIComponent(q) + '&page=' + page, { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          loading = false;
          if (!data.ok) { grid.innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:30px 0;color:#9f3a38;">' + (data.msg || '搜索失败') + '</div>'; return; }
          total = data.total || 0;
          pageLbl.textContent = '第 ' + page + ' 页' + (total ? '（约 ' + total + ' 张）' : '');
          if (!data.hits || !data.hits.length) { grid.innerHTML = '<div class="muted" style="grid-column:1/-1;text-align:center;padding:30px 0;">没有找到图片，换个关键词试试。</div>'; return; }
          grid.dataset.loaded = '1';
          grid.innerHTML = '';
          data.hits.forEach(function (h) {
            var cell = document.createElement('div');
            cell.style.cssText = 'border:2px solid #eee;border-radius:8px;overflow:hidden;cursor:pointer;background:#fafafa;';
            cell.innerHTML = '<img src="' + (h.thumb || h.preview) + '" alt="" loading="lazy" style="width:100%;height:110px;object-fit:cover;display:block;">' +
              '<div style="padding:6px 8px;font-size:11px;color:#666;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">' + (h.author || 'Pixabay') + '</div>';
            cell.addEventListener('click', function () {
              selected = h;
              Array.prototype.forEach.call(grid.children, function (c) { c.style.borderColor = '#eee'; });
              cell.style.borderColor = '#004da5';
              setUseEnabled();
            });
            grid.appendChild(cell);
          });
        })
        .catch(function () { loading = false; grid.innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:30px 0;color:#9f3a38;">网络错误，请重试。</div>'; });
    }
    function submitPick() {
      if (!selected) { return; }
      var f = document.createElement('form');
      f.method = 'post'; f.action = '/admin/';
      function h(n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); }
      h('do', 'banner_pixabay_pick');
      h('bannerid', bannerId);
      h('pixabay_id', selected.id || '');
      h('image_url', selected.large || selected.preview || '');
      h('preview_url', selected.preview || '');
      h('page_url', selected.page_url || '');
      h('author', selected.author || '');
      h('author_id', selected.author_id || '');
      h('tags', selected.tags || '');
      h('csrf_token', token);
      document.body.appendChild(f); f.submit();
    }
    btn.addEventListener('click', openModal);
    closeBtn.addEventListener('click', closeModal);
    modal.addEventListener('click', function (e) { if (e.target === modal) { closeModal(); } });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && modal.style.display === 'flex') { closeModal(); } });
    document.getElementById('bannerPxSearch').addEventListener('click', function () { doSearch(1); });
    qInp.addEventListener('keydown', function (e) { if (e.key === 'Enter') { doSearch(1); } });
    prevBtn.addEventListener('click', function () { if (page > 1) { doSearch(page - 1); } });
    nextBtn.addEventListener('click', function () { doSearch(page + 1); });
    useBtn.addEventListener('click', submitPick);
  })();
  </script>
  <?php endif; ?>
  <hr style="margin:18px 0;border:0;border-top:1px solid #eee;">
  <?php endif; ?>

  <table>
    <tr><th>ID</th><th>缩略图</th><th>标题</th><th>类型</th><th>链接</th><th>排序</th><th>操作</th></tr>
    <?php foreach ($r = $list as $r): ?>
    <tr>
      <td><?= (int)$r['id'] ?></td>
      <td><?php if ($r['imgpath']): ?><img src="<?= e(asset_url($r['imgpath'])) ?>" style="height:48px;max-width:120px;width:auto;object-fit:contain;"><?php endif; ?></td>
      <td><?= e($r['title']) ?></td>
      <td><?= e($typeName[$r['types']] ?? $r['types']) ?></td>
      <td style="max-width:200px;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;"><?= e($r['href']) ?></td>
      <td><?= (int)$r['sortid'] ?></td>
      <td style="white-space:nowrap;">
        <a class="btn gray" href="/admin/?a=banners&edit=<?= (int)$r['id'] ?>">编辑</a>
        <form method="post" action="/admin/" style="display:inline;" onsubmit="return confirm('确认删除该图片位？')">
          <input type="hidden" name="do" value="banner_del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <?= csrf_field() ?>
          <button class="btn gray" type="submit" style="background:#c00;">删除</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
</div>
