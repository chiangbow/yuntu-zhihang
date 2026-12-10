<?php
// 详情图集块：当前记录多图；ctx.row
$row = $ctx['row'] ?? null;
if (!$row) return;
$gallery = Tour::images((int)$row['id']);
if (!$gallery) return;
?>
<section class="detail-section">
  <h3>相关图片</h3>
  <div class="tour-grid" style="margin-top:12px;">
    <?php foreach ($gallery as $g): ?>
    <a class="tour-card" href="<?= e(asset_url($g['imgpath'])) ?>" target="_blank" rel="noopener">
      <div class="tour-thumb"><img src="<?= e(asset_url($g['imgpath'])) ?>" alt="<?= e($g['cname'] ?: $row['title']) ?>" onerror="<?= tour_cover_onerror() ?>"></div>
    </a>
    <?php endforeach; ?>
  </div>
</section>
