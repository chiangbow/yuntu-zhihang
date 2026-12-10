<?php
// 图片使用流水（仅超级管理员；入口 ?a=pixabay_log，权限由后台入口 Auth::can('pixabay_log') 拦截）
// 一条 = 一张图在本站一个位置的一次使用；同图多处多行。数据由 ImageUsageLog::adminList 提供。
$imgFilter = is_array($imgFilter ?? null) ? $imgFilter : [];
$imgRes = is_array($imgRes ?? null) ? $imgRes : ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1];

$iulQuery = function (array $over = []) use ($imgFilter): string {
    $q = [];
    foreach ($imgFilter as $k => $v) {
        if (trim((string)$v) !== '') { $q[$k] = $v; }
    }
    foreach ($over as $k => $v) {
        if ($v === null || $v === '') { unset($q[$k]); } else { $q[$k] = $v; }
    }
    return http_build_query($q);
};

$isEmergency = Auth::isEmergencyAdmin();
$usageTypes = ImageUsageLog::USAGE_TYPES;
$sourceTypes = ImageUsageLog::SOURCE_TYPES;
$statusMap = ImageUsageLog::STATUS;
$targetTypes = [
    'pro_data' => '线路产品',
    'navflyout_place' => '导航弹层·地名图',
    'navflyout_group' => '导航弹层·组图',
    'news_data' => '新闻配图',
    'flash_img' => '轮播/闪图',
];
?>
<style>
  .iul-bar { display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin-bottom:14px; }
  .iul-bar input[type=text], .iul-bar input[type=date], .iul-bar select { border:1px solid #ccc; border-radius:4px; padding:7px 9px; font-size:13px; background:#fff; }
  .iul-bar input[type=text] { min-width:170px; }
  .iul-bar .iul-grow { flex:1 1 auto; }
  /* 卡片式流水：每条记录一张卡片，宽屏分两行（头部关键信息 + 明细网格），窄屏自动堆叠，不横向滚动 */
  .iul-cards { display:flex; flex-direction:column; gap:12px; }
  .iul-card { border:1px solid #e3e8ee; border-radius:8px; padding:12px 14px; background:#fff; min-width:0; }
  .iul-card:hover { border-color:#c5d3e0; box-shadow:0 1px 4px rgba(61,90,128,.08); }
  .iul-card-top { display:flex; align-items:flex-start; gap:12px; flex-wrap:wrap; }
  .iul-thumb { width:72px; height:52px; object-fit:cover; border:1px solid #e3e8ee; border-radius:5px; background:#f2f5f8; display:block; flex:0 0 auto; }
  .iul-card-head { flex:1 1 300px; min-width:0; display:flex; flex-direction:column; gap:6px; }
  .iul-card-line1 { display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
  .iul-card-id { font-family:Consolas,Menlo,monospace; font-weight:700; color:#3d5a80; font-size:13px; }
  .iul-card-time { font-size:12px; color:#5a6675; }
  .iul-card-links { margin-left:auto; display:flex; gap:12px; white-space:nowrap; font-size:12px; }
  .iul-card-links a { color:#3d5a80; text-decoration:none; }
  .iul-card-links a:hover { text-decoration:underline; }
  .iul-card-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(210px,1fr)); gap:10px 20px; margin-top:10px; padding-top:10px; border-top:1px dashed #e8e8e8; }
  .iul-field { min-width:0; }
  .iul-field .lbl { display:block; font-size:11px; color:#8a97a5; margin-bottom:2px; }
  .iul-field .val { font-size:12px; color:#333; line-height:1.55; word-break:break-word; overflow-wrap:anywhere; }
  .iul-field.file .val { font-family:Consolas,Menlo,monospace; font-size:11px; }
  .iul-field .val .sub { color:#8a97a5; font-size:11px; }
  .iul-empty { text-align:center; color:#8a97a5; padding:30px 16px; font-size:13px; border:1px dashed #dde3ea; border-radius:8px; background:#fafbfc; }
  .iul-badge { display:inline-block; padding:1px 7px; border-radius:10px; font-size:11px; white-space:nowrap; }
  .iul-badge.pixabay { background:#e7f1fb; color:#2b6cb0; }
  .iul-badge.upload { background:#eef7ee; color:#2f855a; }
  .iul-badge.manual { background:#fdf3e3; color:#b7791f; }
  .iul-badge.other { background:#f1f3f5; color:#667; }
  .iul-badge.adopted { background:#e6f6ec; color:#1a7f37; }
  .iul-badge.reused { background:#fdf0e2; color:#c05621; }
  .iul-badge.removed { background:#f1f3f5; color:#8a97a5; }
  .iul-badge.off { background:#fdecec; color:#c0392b; }
  .iul-pager { margin-top:14px; display:flex; gap:6px; align-items:center; flex-wrap:wrap; }
  .iul-pager a, .iul-pager span.cur { display:inline-block; padding:5px 11px; border:1px solid #d5dce4; border-radius:4px; text-decoration:none; color:#3d5a80; font-size:13px; background:#fff; }
  .iul-pager span.cur { background:#3d5a80; color:#fff; border-color:#3d5a80; }
  .iul-note { font-size:12px; line-height:1.9; color:#5a6675; background:#f7f9fb; border:1px solid #e8e8e8; border-radius:8px; padding:12px 14px; margin-bottom:16px; }
  .iul-ok { background:#e6f6ec; border:1px solid #b7e4c7; color:#1a7f37; border-radius:6px; padding:9px 13px; margin-bottom:14px; font-size:13px; }
  .iul-clear-note { font-size:12px; line-height:1.8; color:#9a6700; background:#fdf3e3; border:1px solid #f0d9b5; border-radius:8px; padding:10px 14px; margin-bottom:10px; }
  .iul-clear-btn { padding:7px 14px; font-size:13px; background:#c0392b; color:#fff; border:1px solid #a93226; border-radius:4px; cursor:pointer; }
</style>

<div class="card">
  <h3 style="color:#3d5a80;margin-bottom:6px;">图片使用记录（流水）</h3>
  <div class="muted" style="margin-bottom:14px;">共 <b><?= (int)$imgRes['total'] ?></b> 条使用流水（当前筛选）。一条 = 一张图在本站一个位置的一次使用；同一张图用于多处则多行。</div>

  <div class="iul-note">
    <b>用途：</b>收到 Pixabay 等图片侵权通知时，可按 <b>Pixabay 图片 ID / 作者 / 原始页面 URL / SHA256 / 本地路径 / 下载IP / 用途 / 关联对象 / 日期</b> 筛选，全局反查该图「在哪用、干什么用」，并可导出 CSV（UTF-8 BOM，Excel 直接打开，每处使用一行）。<br>
    <b>复用：</b>同一张图再次使用时复用已下载文件（不重复下载），但每次使用仍新增一条流水，「复用来源记录ID」指向首次下载记录。<br>
    <b>范围：</b>覆盖线路封面、首页导航弹层（仿携程导航栏）、Banner、推荐、新闻、关于等；来源含 Pixabay 自动下载与后台人工上传。<br>
    <b>历史存量：</b>上线前已下载的线路图与导航组图暂未补录，下一步只读扫描补录；本页仅含上线后新下载 / 新上传 / 新使用记录。本页仅超级管理员可见。
  </div>

  <?php if (!empty($_GET['cleared'])): ?>
    <div class="iul-ok">已清空全部图片使用流水记录，自增序号已归零（新记录从 #1 开始）。注意：仅清空使用记录，<b>未删除 uploads/ 目录下的实际图片文件</b>，线路 / Banner 等位置的图片仍正常显示。</div>
  <?php endif; ?>

  <?php if ($isEmergency): ?>
    <div class="iul-clear-note">
      <b>应急超管清空口径：</b>「清空全部流水」<b>仅应急超管（隐藏 administrator）</b>可操作，普通超级管理员只能查看 / 筛选 / 导出，页面不显示清空按钮、后端亦强制 403。<br>
      清空为<b>物理删除 image_usage_log 全部流水记录且不可恢复</b>，清空后序号从 1 重新开始；<b>不会删除 uploads/ 下已下载的图片文件</b>（图片仍被线路、Banner、导航弹层等引用，删文件会导致前台裂图）。该操作本身不写入管理日志（应急超管操作默认不审计）。
    </div>
    <form method="post" action="/admin/" style="margin-bottom:16px;" onsubmit="return confirm('确认清空全部图片使用流水记录？\n\n· 将物理删除 image_usage_log 全部记录，不可恢复；\n· 清空后序号从 1 重新开始；\n· 不会删除 uploads 目录下的实际图片文件，前台图片不受影响。\n\n此操作仅应急超管可执行，确认继续？');">
      <?= csrf_field() ?>
      <input type="hidden" name="do" value="pixabay_log_clear">
      <button type="submit" class="iul-clear-btn">清空全部图片使用记录（仅应急超管）</button>
    </form>
  <?php endif; ?>

  <form method="get" action="/admin/" class="iul-bar">
    <input type="hidden" name="a" value="pixabay_log">
    <input type="text" name="kw" value="<?= e($imgFilter['kw'] ?? '') ?>" placeholder="ID/作者/页面/路径/哈希/标题/备注">
    <input type="text" name="pixabay_id" value="<?= e($imgFilter['pixabay_id'] ?? '') ?>" placeholder="Pixabay 图片ID" style="min-width:120px;">
    <input type="text" name="author" value="<?= e($imgFilter['author'] ?? '') ?>" placeholder="作者" style="min-width:100px;">
    <input type="text" name="local_path" value="<?= e($imgFilter['local_path'] ?? '') ?>" placeholder="本地路径/文件名" style="min-width:150px;">
    <input type="text" name="file_hash" value="<?= e($imgFilter['file_hash'] ?? '') ?>" placeholder="SHA256" style="min-width:150px;">
    <input type="text" name="download_ip" value="<?= e($imgFilter['download_ip'] ?? '') ?>" placeholder="下载IP" style="min-width:110px;">
    <select name="usage_type">
      <option value="">全部用途</option>
      <?php foreach ($usageTypes as $k => $label): ?>
        <option value="<?= e($k) ?>" <?= ($imgFilter['usage_type'] ?? '') === $k ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="source_type">
      <option value="">全部来源</option>
      <?php foreach ($sourceTypes as $k => $label): ?>
        <option value="<?= e($k) ?>" <?= ($imgFilter['source_type'] ?? '') === $k ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="target_type">
      <option value="">全部关联类型</option>
      <?php foreach ($targetTypes as $k => $label): ?>
        <option value="<?= e($k) ?>" <?= ($imgFilter['target_type'] ?? '') === $k ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="status">
      <option value="">全部状态</option>
      <?php foreach ($statusMap as $k => $label): ?>
        <option value="<?= e($k) ?>" <?= ($imgFilter['status'] ?? '') === $k ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="is_active">
      <option value="">在用/停用</option>
      <option value="1" <?= ($imgFilter['is_active'] ?? '') === '1' ? 'selected' : '' ?>>在用</option>
      <option value="0" <?= ($imgFilter['is_active'] ?? '') === '0' ? 'selected' : '' ?>>已停用</option>
    </select>
    <input type="date" name="date_from" value="<?= e($imgFilter['date_from'] ?? '') ?>" title="使用开始日期">
    <span class="muted">至</span>
    <input type="date" name="date_to" value="<?= e($imgFilter['date_to'] ?? '') ?>" title="使用结束日期">
    <button type="submit" class="btn">筛选</button>
    <a class="btn gray" href="/admin/?a=pixabay_log">重置</a>
    <a class="btn orange" href="/admin/?a=pixabay_log&<?= e($iulQuery(['export' => 1])) ?>" title="按当前筛选导出图片使用流水 CSV（UTF-8 BOM，每处使用一行）">导出 CSV</a>
  </form>

  <?php if (!$imgRes['rows']): ?>
    <div class="iul-empty">暂无图片使用流水（上线后新下载 / 新上传的图片会自动记录）。</div>
  <?php else: ?>
  <div class="iul-cards">
    <?php foreach ($imgRes['rows'] as $r):
      $thumb = trim((string)($r['local_url'] ?? ''));
      if ($thumb === '' && trim((string)($r['local_path'] ?? '')) !== '') { $thumb = '/' . ltrim((string)$r['local_path'], '/'); }
      $srcKey = (string)($r['source_type'] ?? 'other');
      $srcLabel = $sourceTypes[$srcKey] ?? $srcKey;
      $useKey = (string)($r['usage_type'] ?? '');
      $useLabel = $usageTypes[$useKey] ?? ($useKey ?: '—');
      $stKey = (string)($r['status'] ?? 'adopted');
      $stLabel = $statusMap[$stKey] ?? $stKey;
      $pageUrl = trim((string)($r['page_url'] ?? ''));
      $frontUrl = trim((string)($r['target_url'] ?? ''));
      $adminUrl = trim((string)($r['admin_edit_url'] ?? ''));
      $pixabayId = trim((string)($r['pixabay_id'] ?? ''));
      $targetType = trim((string)($r['target_type'] ?? ''));
      $targetId = trim((string)($r['target_id'] ?? ''));
      $adminName = trim((string)($r['admin_name'] ?? ''));
      $adminCode = trim((string)($r['admin_code'] ?? ''));
      $downloadIp = trim((string)($r['download_ip'] ?? ''));
      $author = trim((string)($r['author'] ?? ''));
      $targetTitle = trim((string)($r['target_title'] ?? ''));
      $positionDesc = trim((string)($r['position_desc'] ?? ''));
      $fileName = trim((string)($r['file_name'] ?? ''));
      $localPath = trim((string)($r['local_path'] ?? ''));
      $fileSize = (int)($r['file_size'] ?? 0);
      $mime = trim((string)($r['mime_type'] ?? ''));
      $usedAt = trim((string)($r['used_at'] ?? ''));
      $createdAt = trim((string)($r['created_at'] ?? ''));
    ?>
    <div class="iul-card">
      <div class="iul-card-top">
        <?php if ($thumb !== ''): ?>
          <img class="iul-thumb" src="<?= e($thumb) ?>" alt="" loading="lazy" onerror="this.style.display='none'">
        <?php else: ?><span class="iul-thumb" style="display:flex;align-items:center;justify-content:center;color:#b6c0ca;font-size:11px;">无图</span><?php endif; ?>
        <div class="iul-card-head">
          <div class="iul-card-line1">
            <span class="iul-card-id">#<?= (int)$r['id'] ?></span>
            <span class="iul-card-time"><?= e($usedAt) ?: '—' ?><?= $createdAt !== '' ? ' · 入库 ' . e($createdAt) : '' ?></span>
            <span class="iul-badge <?= e($srcKey) ?>"><?= e($srcLabel) ?></span>
            <?php if ($pixabayId !== ''): ?>
              <span class="iul-card-time">Pixabay ID：
                <?php if ($pageUrl !== ''): ?>
                  <a href="<?= e($pageUrl) ?>" target="_blank" rel="noopener noreferrer" title="Pixabay 原始页面"><?= e($pixabayId) ?></a>
                <?php else: ?><?= e($pixabayId) ?><?php endif; ?>
              </span>
            <?php endif; ?>
            <?php if ($author !== ''): ?><span class="iul-card-time">作者：<?= e($author) ?></span><?php endif; ?>
            <span class="iul-badge <?= e($stKey) ?>"><?= e($stLabel) ?></span>
            <?php if ((int)($r['is_active'] ?? 1) !== 1): ?><span class="iul-badge off">已停用</span><?php endif; ?>
            <span class="iul-card-links">
              <?php if ($frontUrl !== ''): ?><a href="<?= e($frontUrl) ?>" target="_blank" rel="noopener noreferrer">前台</a><?php endif; ?>
              <?php if ($adminUrl !== ''): ?><a href="<?= e($adminUrl) ?>" target="_blank">后台</a><?php endif; ?>
              <?php if ($pageUrl !== ''): ?><a href="<?= e($pageUrl) ?>" target="_blank" rel="noopener noreferrer">原图页</a><?php endif; ?>
            </span>
          </div>
        </div>
      </div>
      <div class="iul-card-grid">
        <div class="iul-field file">
          <span class="lbl">本地文件</span>
          <div class="val" title="<?= e($localPath) ?>">
            <?= e($fileName !== '' ? $fileName : ($localPath !== '' ? $localPath : '—')) ?>
            <?php if ($fileSize > 0 || $mime !== ''): ?><div class="sub"><?= $fileSize > 0 ? e(number_format($fileSize)) . ' B' : '' ?><?= $mime !== '' ? ' ' . e($mime) : '' ?></div><?php endif; ?>
            <?php if ((int)($r['file_reused'] ?? 0) === 1): ?><span class="iul-badge reused" style="margin-top:3px;">复用 #<?= (int)($r['source_usage_id'] ?? 0) ?></span><?php endif; ?>
          </div>
        </div>
        <div class="iul-field">
          <span class="lbl">用途 / 位置</span>
          <div class="val"><strong><?= e($useLabel) ?></strong><?= $positionDesc !== '' ? '<div class="sub">' . e($positionDesc) . '</div>' : '' ?></div>
        </div>
        <div class="iul-field">
          <span class="lbl">关联对象</span>
          <div class="val">
            <?= $targetTitle !== '' ? e($targetTitle) : '<span class="sub">—</span>' ?>
            <?php if ($targetType !== '' || $targetId !== ''): ?><div class="sub"><?= e($targetType) ?><?= $targetId !== '' ? ' #' . e($targetId) : '' ?></div><?php endif; ?>
          </div>
        </div>
        <div class="iul-field">
          <span class="lbl">下载 IP</span>
          <div class="val"><?= $downloadIp !== '' ? e($downloadIp) : '<span class="sub">—</span>' ?></div>
        </div>
        <div class="iul-field">
          <span class="lbl">操作人</span>
          <div class="val"><?= $adminName !== '' ? e($adminName) : '<span class="sub">—</span>' ?><?= $adminCode !== '' ? '<div class="sub">' . e($adminCode) . '</div>' : '' ?></div>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ((int)($imgRes['pages'] ?? 1) > 1): ?>
  <div class="iul-pager">
    <?php for ($p = 1; $p <= (int)$imgRes['pages']; $p++): ?>
      <?php if ($p === (int)$imgRes['page']): ?><span class="cur"><?= $p ?></span>
      <?php else: ?><a href="/admin/?a=pixabay_log&<?= e($iulQuery(['page' => $p])) ?>"><?= $p ?></a><?php endif; ?>
    <?php endfor; ?>
    <span class="muted" style="margin-left:8px;">第 <?= (int)$imgRes['page'] ?> / <?= (int)$imgRes['pages'] ?> 页 · 每页 20 条</span>
  </div>
  <?php endif; ?>
</div>
