<?php
// 筛选 / 搜索结果页：侧栏分类 + 结果条目 + 分页
function visa_filter_tour_url(array $r): string
{
    // 线路栏目（国内/国际/周边）详情统一走 /tour，口径一致
    return '/tour?pkid=' . urlencode($r['parentid']) . '&id=' . (int)$r['id'];
}
function visa_region_url(array $rg, string $pkid): string
{
    return '/list?pkid=' . urlencode($pkid) . '&listtype=mudidi&parentid=' . urlencode($rg['pkid']);
}
$baseUrl = '/list?' . http_build_query(array_filter([
    'pkid' => $pkid, 'listtype' => $q['listtype'], 'parentid' => $q['parentid'],
    'mudidi' => $q['mudidi'], 'price' => $q['price'],
    'days' => $q['days'] ?? '0--0', 'from' => $q['from'] ?? '',
], fn($v) => $v !== '' && $v !== '0--0'));
?>

<!-- visa-filter-template: 签证专用筛选结果页（由 tour/list_filter.php 复制，样式保持一致） -->
<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span><span class="current"><?= e($title) ?></span>
</nav>

<div class="detail-layout list-page">
  <div class="detail-main">
    <?php if ($regions && $q['mudidi'] === ''): ?>
    <div class="list-chips">
      <a class="<?= ($q['parentid'] ?? '') === '' ? 'active' : '' ?>" href="/list?pkid=<?= e($pkid) ?>">全部</a>
      <?php foreach ($regions as $rg): ?>
      <a class="<?= ($q['parentid'] ?? '') === $rg['pkid'] ? 'active' : '' ?>" href="<?= e(visa_region_url($rg, $pkid)) ?>"><?= e($rg['cname']) ?></a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <section class="card">
      <div class="section-head" style="margin-top:0;">
        <span class="section-title"><?= e($title) ?></span>
        <span class="section-more">共 <?= (int)$total ?> 条</span>
      </div>
      <?php if (!$list): ?>
        <div class="empty">对不起，没有找到您要的记录。</div>
      <?php else: ?>
      <div class="list-grid">
        <?php foreach ($list as $r):
            $price = (string)($r['qujian'] ?? '');
            $cover = tour_cover_url($r['imgpath'] ?? '', $r['bigimgpath'] ?? '');
            $url = visa_filter_tour_url($r); ?>
          <a class="tour-card" href="<?= e($url) ?>">
            <div class="tour-thumb">
              <img src="<?= e($cover) ?>" alt="<?= e(trim($r['title'])) ?>" onerror="<?= tour_cover_onerror() ?>">
              <?php if (!empty($r['is_top'])): ?><span class="top-badge">置顶</span><?php endif; ?>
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
      <?php // 签证列表单页显示全部，不渲染分页条；恢复分页时取消下一行注释（并移除控制器 $isVisaList 分支）
      // require __DIR__ . '/../partials/pager.php'; ?>
      <?php endif; ?>
    </section>
  </div>
</div>
