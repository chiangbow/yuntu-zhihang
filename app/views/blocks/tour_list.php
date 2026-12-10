<?php
// 线路列表块：有图卡片 / 无图文字行混排
$source = (string)($cfg['source'] ?? '');
$limit = (int)($cfg['limit'] ?? 10);
$pkid = (string)($cfg['pkid'] ?? '');
if ($pkid === '' && !empty($cfg['role'])) {
    $pkid = Section::pkidByRole((string)$cfg['role'], '');
}

if ($source === 'recommend') {
    $list = Tour::recommend($limit);
} elseif ($pkid !== '') {
    $list = Content::list($pkid, $limit);
} else {
    $list = [];
}
if (!$list) return;

$tour_url = function (array $r): string {
    if (!empty($r['url'])) return $r['url'];
    $raw = $r['raw'] ?? $r;
    return '/tour?pkid=' . urlencode((string)($raw['parentid'] ?? '')) . '&id=' . (int)($raw['id'] ?? 0);
};
?>
<div class="tour-mixed">
  <?php foreach ($list as $r):
    $raw = $r['raw'] ?? $r;
    $price = (string)($raw['qujian'] ?? '');
    $cover = tour_cover_url($raw['imgpath'] ?? '', $raw['bigimgpath'] ?? '');
    $url = $tour_url($r); ?>
  <a class="tour-card" href="<?= e($url) ?>">
    <div class="tour-thumb">
      <img src="<?= e($cover) ?>" alt="<?= e(trim($r['title'])) ?>" onerror="<?= tour_cover_onerror() ?>">
    </div>
    <div class="tour-body">
      <div class="tour-title"><?= cut($r['title'], 22) ?></div>
      <div class="tour-foot">
        <?php if ($price !== ''): ?><span class="price"><span class="yen">￥</span><?= e($price) ?></span><?php endif; ?>
      </div>
    </div>
  </a>
  <?php endforeach; ?>
</div>
