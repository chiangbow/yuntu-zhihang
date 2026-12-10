<?php
$pdo = DB::pdo();
$sectionName = [];
foreach (Section::byModel('news') as $s) { $sectionName[$s['pkid']] = $s['cname']; }
$newsIds = array_keys($sectionName);
$PAGE_SIZE = 20;

$sec = trim($_GET['sec'] ?? ($newsIds[0] ?? ''));
if (!isset($sectionName[$sec])) $sec = $newsIds[0] ?? '';
// 资讯标题关键字搜索（当前栏目内模糊匹配标题）
$kw = trim($_GET['kw'] ?? '');

$editId = (int)($_GET['edit'] ?? 0);
$editNew = isset($_GET['edit']); // 是否点了“新增/编辑”入口（含 edit=0 新增）
$edit = null;
$editBody = '';
if ($editId > 0) {
    $st = $pdo->prepare("SELECT * FROM news_data WHERE id = ?");
    $st->execute([$editId]);
    $edit = $st->fetch() ?: null;
    if ($edit) {
        $ps = $pdo->prepare("SELECT newcontent FROM news_data_page WHERE pid = ? ORDER BY pages ASC");
        $ps->execute([$editId]);
        $editBody = implode('', $ps->fetchAll(PDO::FETCH_COLUMN));
    }
}

// 分页：当前栏目（可叠加标题关键字）
$where = "parentid = :sec";
$params = [':sec' => $sec];
if ($kw !== '') {
    $where .= " AND title LIKE :kw";
    $params[':kw'] = '%' . $kw . '%';
}
$totalStmt = $pdo->prepare("SELECT COUNT(*) FROM news_data WHERE $where");
$totalStmt->execute($params);
$total = (int)$totalStmt->fetchColumn();
$pages = max(1, (int)ceil($total / $PAGE_SIZE));
$page = max(1, min($pages, (int)($_GET['page'] ?? 1)));
$offset = ($page - 1) * $PAGE_SIZE;
$list = $pdo->prepare("SELECT id,parentid,title,author,source,newsdate,status,label
    FROM news_data WHERE $where ORDER BY newsdate DESC, id DESC LIMIT $PAGE_SIZE OFFSET $offset");
$list->execute($params);
$list = $list->fetchAll();

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM news_data WHERE parentid = ?");
$secCounts = [];
foreach (array_keys($sectionName) as $k) { $countStmt->execute([$k]); $secCounts[$k] = (int)$countStmt->fetchColumn(); }

if (!function_exists('news_page_url')) {
    function news_page_url(string $sec, int $page, string $kw = ''): string
    {
        $url = '/admin/?a=news&sec=' . urlencode($sec) . '&page=' . $page;
        if ($kw !== '') $url .= '&kw=' . urlencode($kw);
        return $url;
    }
}
?>
<div class="card">
  <h3 style="color:#3d5a80;margin-bottom:14px;">资讯管理
    <a class="btn orange" href="/admin/?a=news&sec=<?= e($sec) ?>&edit=0" style="float:right;">+ 新增资讯</a>
  </h3>

  <div class="form-row" style="margin-bottom:14px;">
    <?php foreach ($sectionName as $k => $v): ?>
      <a class="btn <?= $sec === $k ? '' : 'gray' ?>" href="/admin/?a=news&sec=<?= e($k) ?>"
         style="margin-right:8px;<?= $sec === $k ? '' : 'background:#888;' ?>"><?= e($v) ?>（<?= $secCounts[$k] ?>）</a>
    <?php endforeach; ?>
  </div>

  <form method="get" action="/admin/" class="form-row" style="margin-bottom:14px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
    <input type="hidden" name="a" value="news">
    <input type="hidden" name="sec" value="<?= e($sec) ?>">
    <label style="margin:0;">资讯标题</label>
    <input type="text" name="kw" value="<?= e($kw) ?>" placeholder="输入标题关键字搜索" style="max-width:240px;">
    <button class="btn" type="submit">搜索</button>
    <?php if ($kw !== ''): ?><a class="btn gray" href="/admin/?a=news&sec=<?= e($sec) ?>">清除</a><?php endif; ?>
  </form>

  <?php if ($edit !== null || $editNew): /* 仅编辑现有或点了新增(edit=0)才显示表单；默认列表只显示已有记录 */ ?>
  <form method="post" action="/admin/">
    <input type="hidden" name="do" value="news_save">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <input type="hidden" name="back_sec" value="<?= e($sec) ?>">
    <div class="form-row"><label>所属栏目</label>
      <select name="parentid">
        <?php foreach ($sectionName as $k => $v): ?>
          <option value="<?= $k ?>" <?= ($edit['parentid'] ?? $sec) === $k ? 'selected' : '' ?>><?= $v ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-row"><label>标题</label><input type="text" name="title" value="<?= e($edit['title'] ?? '') ?>"></div>
    <div class="form-row" style="display:flex;gap:12px;flex-wrap:wrap;">
      <span><label>作者</label><input type="text" name="author" value="<?= e($edit['author'] ?? '') ?>"></span>
      <span><label>来源</label><input type="text" name="source" value="<?= e($edit['source'] ?? '') ?>"></span>
      <span><label>标签(label)</label><input type="text" name="label" value="<?= e($edit['label'] ?? '') ?>"></span>
      <span><label>关键词</label><input type="text" name="keyword" value="<?= e($edit['keyword'] ?? '') ?>"></span>
    </div>
    <div class="form-row"><label>状态</label>
      <select name="status">
        <?php foreach (['发布','草稿'] as $s): ?>
          <option value="<?= $s ?>" <?= ($edit['status'] ?? '发布') === $s ? 'selected' : '' ?>><?= $s ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-row"><label>正文（可直接粘贴 Word，保留表格/图片/格式）</label><textarea class="richeditor" name="newcontent" rows="8"><?= e($editBody) ?></textarea></div>
    <button class="btn" type="submit">保存资讯</button>
    <a class="btn gray" href="/admin/?a=news&sec=<?= e($sec) ?>">取消</a>
  </form>
  <hr style="margin:18px 0;border:0;border-top:1px solid #eee;">
  <?php endif; ?>

  <?php if ($list): ?>
  <div style="display:flex;gap:10px;align-items:center;margin-bottom:10px;flex-wrap:wrap;">
    <button class="btn gray" type="button" id="newsBulkBtn">删除所选</button>
    <select id="newsMoveTarget" style="padding:6px 8px;">
      <option value="">选择目标栏目…</option>
      <?php foreach ($sectionName as $pk => $cn): if ($pk === $sec) continue; ?>
      <option value="<?= e($pk) ?>"><?= e($cn) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn gray" type="button" id="newsMoveBtn">移动到所选栏目</button>
    <span class="muted" id="newsBulkCount">已选 0 条</span>
  </div>
  <?php endif; ?>
  <table>
    <tr><th style="width:40px;"><input type="checkbox" id="newsCheckAll"></th><th>ID</th><th>栏目</th><th>标题</th><th>作者</th><th>来源</th><th>状态</th><th>日期</th><th>操作</th></tr>
    <?php foreach ($list as $r): ?>
    <tr>
      <td><input type="checkbox" class="news-check" value="<?= (int)$r['id'] ?>"></td>
      <td><?= (int)$r['id'] ?></td>
      <td><?= e($sectionName[$r['parentid']] ?? $r['parentid']) ?></td>
      <td><?= e($r['title']) ?></td>
      <td><?= e($r['author']) ?></td>
      <td><?= e($r['source']) ?></td>
      <td><?= e($r['status']) ?></td>
      <td><?= e(substr((string)$r['newsdate'],0,10)) ?></td>
      <td style="white-space:nowrap;">
        <a class="btn gray" href="/admin/?a=news&sec=<?= e($sec) ?>&edit=<?= (int)$r['id'] ?>">编辑</a>
        <a class="btn gray" href="/news?pkid=<?= e($r['parentid']) ?>&id=<?= (int)$r['id'] ?>" target="_blank">查看</a>
        <form method="post" action="/admin/" style="display:inline;" onsubmit="return confirm('确认删除该资讯？')">
          <input type="hidden" name="do" value="news_del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="back_sec" value="<?= e($sec) ?>">
          <button class="btn gray" type="submit" style="background:#c00;">删除</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$list): ?><tr><td colspan="9" class="muted" style="text-align:center;padding:20px;">当前栏目暂无资讯。</td></tr><?php endif; ?>
  </table>

  <?php if ($list): ?>
  <script>
  (function () {
    var token = '<?= e(csrf_token()) ?>';
    var backSec = '<?= e($sec) ?>';
    var backKw = '<?= e($kw) ?>';
    var all = document.getElementById('newsCheckAll');
    var boxes = Array.prototype.slice.call(document.querySelectorAll('.news-check'));
    var btn = document.getElementById('newsBulkBtn');
    var cnt = document.getElementById('newsBulkCount');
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
      if (!ids.length) { alert('请先勾选要删除的资讯'); return; }
      if (!confirm('确定删除勾选的 ' + ids.length + ' 条资讯？正文将一并删除，此操作不可恢复。')) return;
      var f = document.createElement('form');
      f.method = 'post'; f.action = '/admin/';
      function h(n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); }
      h('do', 'news_bulk_del'); h('csrf_token', token); h('back_sec', backSec); h('back_kw', backKw);
      ids.forEach(function (v) { h('ids[]', v); });
      document.body.appendChild(f); f.submit();
    });
    var moveBtn = document.getElementById('newsMoveBtn');
    var moveSel = document.getElementById('newsMoveTarget');
    if (moveBtn && moveSel) {
      moveBtn.addEventListener('click', function () {
        var ids = boxes.filter(function (b) { return b.checked; }).map(function (b) { return b.value; });
        if (!ids.length) { alert('请先勾选要移动的资讯'); return; }
        var target = moveSel.value;
        if (!target) { alert('请先选择要移动到的目标栏目'); return; }
        var targetText = moveSel.options[moveSel.selectedIndex].text;
        if (!confirm('确定把勾选的 ' + ids.length + ' 条资讯移动到「' + targetText + '」？')) return;
        var f = document.createElement('form');
        f.method = 'post'; f.action = '/admin/';
        function h(n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); }
        h('do', 'news_bulk_move'); h('csrf_token', token); h('back_sec', backSec); h('back_kw', backKw); h('target_parentid', target);
        ids.forEach(function (v) { h('ids[]', v); });
        document.body.appendChild(f); f.submit();
      });
    }
    refresh();
  })();
  </script>
  <?php endif; ?>

  <?php if ($pages > 1): ?>
  <div class="form-row" style="margin-top:14px;">
    共 <?= $total ?> 条<?= $kw !== '' ? '（关键字：' . e($kw) . '）' : '' ?>，第 <?= $page ?> / <?= $pages ?> 页　
    <?php if ($page > 1): ?><a class="btn gray" href="<?= e(news_page_url($sec, $page - 1, $kw)) ?>">上一页</a><?php endif; ?>
    <?php
      $start = max(1, $page - 3); $end = min($pages, $page + 3);
      for ($p = $start; $p <= $end; $p++):
    ?>
      <a class="btn <?= $p === $page ? '' : 'gray' ?>" href="<?= e(news_page_url($sec, $p, $kw)) ?>" style="padding:6px 10px;<?= $p === $page ? '' : 'background:#888;' ?>"><?= $p ?></a>
    <?php endfor; ?>
    <?php if ($page < $pages): ?><a class="btn gray" href="<?= e(news_page_url($sec, $page + 1, $kw)) ?>">下一页</a><?php endif; ?>
    <span style="margin-left:12px;display:inline-flex;align-items:center;gap:6px;">
      跳至 <input type="number" id="newsJump" min="1" max="<?= (int)$pages ?>" value="<?= (int)$page ?>" style="width:64px;padding:6px;"> 页
      <button class="btn gray" type="button" id="newsJumpBtn">跳转</button>
    </span>
  </div>
  <script>
  (function () {
    var inp = document.getElementById('newsJump'), btn = document.getElementById('newsJumpBtn');
    if (!inp || !btn) return;
    var pages = <?= (int)$pages ?>;
    var base = '<?= e(news_page_url($sec, 1, $kw)) ?>';
    function go() {
      var p = parseInt(inp.value, 10);
      if (isNaN(p)) p = 1;
      if (p < 1) p = 1;
      if (p > pages) p = pages;
      location.href = base.replace(/page=\d+/, 'page=' + p);
    }
    btn.addEventListener('click', go);
    inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') go(); });
  })();
  </script>
  <?php endif; ?>
</div>
