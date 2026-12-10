<?php
// 线路分组块：按地区分组展示线路；config.role/pkid、limit
$pkid = (string)($cfg['pkid'] ?? '');
if ($pkid === '' && !empty($cfg['role'])) {
    $pkid = Section::pkidByRole((string)$cfg['role'], '');
}
$limit = (int)($cfg['limit'] ?? 6);
if ($pkid === '') return;
$regions = Menu::regions($pkid);
$groups  = Tour::groupByRegions($pkid, $regions, $limit);
if (!$groups) return;
?>
<?php foreach ($groups as $g): $lines = $g['lines']; if (!$lines) continue; ?>
<section class="card">
  <div class="section-head" style="margin-top:0;">
    <span class="section-title"><?= e($g['region']['cname']) ?></span>
    <a class="section-more" href="/list?pkid=<?= e($pkid) ?>&listtype=mudidi&parentid=<?= e($g['region']['pkid']) ?>">更多 ›</a>
  </div>
  <div class="tour-mixed">
    <?php foreach ($lines as $r):
      $price = (string)($r['qujian'] ?? '');
      $cover = tour_cover_url($r['imgpath'] ?? '', $r['bigimgpath'] ?? '');
      $url = '/tour?pkid=' . e($r['parentid']) . '&id=' . (int)$r['id']; ?>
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
</section>
<?php endforeach; ?>
