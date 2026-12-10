<?php
// 自定义屏蔽词管理：词由管理员自行录入，前台正文输出时命中词直接删除
?>
<div class="card">
  <h3 style="margin-bottom:14px;color:#3d5a80;">屏蔽词管理</h3>
  <?php if (!empty($bwError)): ?><div class="err"><?= e($bwError) ?></div><?php endif; ?>
  <?php
  $added = (int)($_GET['added'] ?? -1);
  $dup = (int)($_GET['dup'] ?? -1);
  if ($added >= 0): ?>
    <div class="muted" style="color:#2a7f3d;margin-bottom:10px;">导入完成：新增 <?= $added ?> 条，跳过重复/无效 <?= $dup ?> 条</div>
  <?php elseif (!empty($bwOk)): ?>
    <div class="muted" style="color:#2a7f3d;margin-bottom:10px;">操作成功</div>
  <?php endif; ?>

  <form method="post" action="/admin/" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:14px;">
    <input type="hidden" name="do" value="blockword_save">
    <?= csrf_field() ?>
    <label>添加屏蔽词：</label>
    <input type="text" name="word" placeholder="输入要删除的词，保存后前台正文出现即直接移除" style="max-width:320px;">
    <button class="btn" type="submit">添加</button>
  </form>

  <form method="post" action="/admin/" enctype="multipart/form-data" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:18px;padding-top:14px;border-top:1px dashed #eee;">
    <input type="hidden" name="do" value="blockword_import">
    <?= csrf_field() ?>
    <label>批量导入 txt：</label>
    <input type="file" name="wordfile" accept=".txt" style="max-width:320px;">
    <button class="btn orange" type="submit">导入文件</button>
    <span class="muted">每行一词，或用逗号、顿号、分号分隔；UTF-8 编码；自动去重，单条不超过 50 字，文件限 512KB</span>
  </form>

  <?php if ($words): ?>
  <div style="display:flex;gap:10px;align-items:center;margin-bottom:10px;">
    <button class="btn gray" type="button" id="bulkDelBtn">删除所选</button>
    <span class="muted" id="bulkCount">已选 0 条</span>
  </div>
  <?php endif; ?>

  <table>
    <thead>
      <tr><th style="width:40px;"><input type="checkbox" id="checkAll"></th><th style="width:60px;">序号</th><th>屏蔽词</th><th style="width:170px;">录入时间</th><th style="width:90px;">操作</th></tr>
    </thead>
    <tbody>
    <?php if (!$words): ?>
      <tr><td colspan="5" class="muted">词库为空，尚未添加任何屏蔽词。</td></tr>
    <?php else: foreach ($words as $i => $w): ?>
      <tr>
        <td><input type="checkbox" class="bw-check" value="<?= (int)$w['id'] ?>"></td>
        <td><?= $i + 1 ?></td>
        <td><?= e($w['word']) ?></td>
        <td class="muted"><?= e((string)$w['created_at']) ?></td>
        <td>
          <form method="post" action="/admin/" onsubmit="return confirm('确定删除该屏蔽词？');">
            <input type="hidden" name="do" value="blockword_del">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$w['id'] ?>">
            <button class="btn gray" type="submit" style="padding:4px 10px;">删除</button>
          </form>
        </td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody>
  </table>
  <p class="muted" style="margin-top:12px;">说明：仅对线路、资讯等正文内容生效；命中词直接从文本中移除，不做星号替换。批量删除由管理员勾选后自行提交。</p>

  <?php if ($words): ?>
  <script>
  (function () {
    var token = '<?= e(csrf_token()) ?>';
    var all = document.getElementById('checkAll');
    var boxes = Array.prototype.slice.call(document.querySelectorAll('.bw-check'));
    var btn = document.getElementById('bulkDelBtn');
    var cnt = document.getElementById('bulkCount');
    function refresh() {
      var n = boxes.filter(function (b) { return b.checked; }).length;
      if (cnt) cnt.textContent = '已选 ' + n + ' 条';
      if (all) all.checked = boxes.length > 0 && n === boxes.length;
    }
    all.addEventListener('change', function () {
      boxes.forEach(function (b) { b.checked = all.checked; });
      refresh();
    });
    boxes.forEach(function (b) { b.addEventListener('change', refresh); });
    btn.addEventListener('click', function () {
      var ids = boxes.filter(function (b) { return b.checked; }).map(function (b) { return b.value; });
      if (!ids.length) { alert('请先勾选要删除的屏蔽词'); return; }
      if (!confirm('确定删除勾选的 ' + ids.length + ' 条屏蔽词？此操作不可恢复。')) return;
      var f = document.createElement('form');
      f.method = 'post';
      f.action = '/admin/';
      var d = document.createElement('input');
      d.type = 'hidden'; d.name = 'do'; d.value = 'blockword_bulk_del';
      f.appendChild(d);
      var t = document.createElement('input');
      t.type = 'hidden'; t.name = 'csrf_token'; t.value = token;
      f.appendChild(t);
      ids.forEach(function (v) {
        var h = document.createElement('input');
        h.type = 'hidden'; h.name = 'ids[]'; h.value = v;
        f.appendChild(h);
      });
      document.body.appendChild(f);
      f.submit();
    });
    refresh();
  })();
  </script>
  <?php endif; ?>
</div>
