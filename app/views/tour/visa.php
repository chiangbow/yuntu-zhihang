<?php
// 线路/签证分组列表：现代侧栏 + 分组卡片布局
function visa_list_tour_url(array $r): string
{
    return '/tour?pkid=' . urlencode($r['parentid']) . '&id=' . (int)$r['id'];
}
$isVisa = Section::roleOf($pkid) === 'visa';

function visa_list_item(array $r, string $url): void
{
    $price = (string)($r['qujian'] ?? '');
    $cover = tour_cover_url($r['imgpath'] ?? '', $r['bigimgpath'] ?? '');
    $title = cut($r['title'], 22);
    ?>
      <a class="tour-card" href="<?= e($url) ?>">
        <div class="tour-thumb">
          <img src="<?= e($cover) ?>" alt="<?= e($r['title']) ?>" onerror="<?= tour_cover_onerror() ?>">
        </div>
        <div class="tour-body">
          <div class="tour-title"><?= $title ?></div>
          <div class="tour-foot">
            <?php if ($price !== ''): ?><span class="price"><span class="yen">￥</span><?= e($price) ?></span><?php endif; ?>
          </div>
        </div>
      </a>
    <?php
}
?>

<!-- visa-template: 签证专用栏目列表（由 tour/list.php 复制，样式保持一致） -->
<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span><span class="current"><?= e($title) ?></span>
</nav>

<div class="detail-layout list-page">
  <div class="detail-main">
    <?php if (!$groups): ?>
      <div class="card empty">暂无线路。</div>
    <?php else: foreach ($groups as $g): $lines = $g['lines']; if (!$lines) continue; ?>
    <section class="card">
      <div class="section-head" style="margin-top:0;">
        <span class="section-title"><?= e($g['region']['cname']) ?></span>
        <a class="section-more" href="/list?pkid=<?= e($pkid) ?>&listtype=mudidi&parentid=<?= e($g['region']['pkid']) ?>">更多 ›</a>
      </div>
      <div class="list-grid">
        <?php foreach ($lines as $r): visa_list_item($r, visa_list_tour_url($r)); endforeach; ?>
      </div>
    </section>
    <?php endforeach; endif; ?>
  </div>
</div>
