<?php
// 轮播块：group=top 顶部轮播 / home 横幅轮播
$group = (string)($cfg['group'] ?? 'top');
$banners = $group === 'home' ? Banner::home() : Banner::active();
if (!$banners) return;
$cls = $group === 'home' ? 'ks-carousel ks-banner' : 'ks-carousel ks-hero';
?>
<div class="<?= e($cls) ?>">
  <?php foreach ($banners as $b): ?>
    <div class="ks-slide"><a class="ks-slide-link" href="<?= e(link_url($b['href'])) ?>"><img src="<?= e(asset_url($b['imgpath'])) ?>" alt="<?= e($b['title']) ?>"></a><a class="ks-slide-btn" href="<?= e(link_url($b['href'])) ?>">了解更多</a></div>
  <?php endforeach; ?>
  <div class="ks-dots"></div>
</div>
