<?php
// 资讯列表块：style=home 纯标题 / list 标题+日期
$pkid = (string)($cfg['pkid'] ?? '');
if ($pkid === '' && !empty($cfg['role'])) {
    $pkid = Section::pkidByRole((string)$cfg['role'], '');
}
$limit = (int)($cfg['limit'] ?? 10);
$paged = !empty($cfg['paged']);
$style = (string)($cfg['style'] ?? ($paged ? 'list' : 'home'));

if ($pkid === '') return;
if ($paged) {
    $page = max(1, (int)($ctx['page'] ?? 1));
    $size = 15;
    $total = Content::count($pkid);
    $list = Content::page($pkid, $page, $size);
    $baseUrl = '/news?pkid=' . urlencode($pkid);
} else {
    $list = Content::list($pkid, $limit);
}
if (!$list) return;
?>
<div class="block-news-list">
  <?php foreach ($list as $n): ?>
  <div class="news-row">
    <a class="news-title" href="<?= e($n['url']) ?>"><?= cut($n['title'], $style === 'list' ? 140 : 18) ?></a>
    <?php if ($style === 'list'): ?>
    <span class="news-date"><?= e(substr((string)$n['date'], 0, 10)) ?></span>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
</div>
<?php if ($paged): ?>
  <?php require __DIR__ . '/../partials/pager.php'; ?>
<?php endif; ?>
