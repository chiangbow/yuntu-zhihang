<?php
// 横幅广告块：横向轮播（home 类型）
$banners = Banner::home();
if (!$banners) return;
?>
<div class="ks-carousel ks-banner">
  <?php foreach ($banners as $b): ?>
    <div class="ks-slide"><a class="ks-slide-link" href="<?= e(link_url($b['href'])) ?>"><img src="<?= e(asset_url($b['imgpath'])) ?>" alt="<?= e($b['title']) ?>"></a></div>
  <?php endforeach; ?>
  <div class="ks-dots"></div>
</div>
