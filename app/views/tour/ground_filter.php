<?php
// 筛选 / 搜索结果页：携程式顶部筛选面板 + 结果条目 + 分页
function filter_tour_url(array $r, string $pkid = ''): string
{
    // 周边列表固定以 CK03 栏目入口进详情：线路物理 parentid=CK02，不能直接用它，否则会落到国内标准模板
    $usePkid = $pkid !== '' ? $pkid : (string)($r['parentid'] ?? 'CK03');
    return '/tour?pkid=' . urlencode($usePkid) . '&id=' . (int)$r['id'];
}
function region_url(array $rg, string $pkid): string
{
    return '/list?pkid=' . urlencode($pkid) . '&listtype=mudidi&parentid=' . urlencode($rg['pkid']);
}

// 统一构造筛选 URL：保留当前 query，合并 override，切换筛选时回到第 1 页
function filter_build_url(array $override = [], string $pkid = ''): string
{
    $q = $_GET;
    unset($q['page']);
    if ($pkid !== '' && !isset($q['pkid'])) { $q['pkid'] = $pkid; }
    foreach ($override as $k => $v) {
        if ($v === null || $v === '') { unset($q[$k]); } else { $q[$k] = $v; }
    }
    // 主题统一走 zhuti 精确参数；旧 listtype=zhuti&parentid=code 不并存，避免双重过滤
    if (!empty($q['zhuti']) && ($q['listtype'] ?? '') === 'zhuti') {
        $q['listtype'] = 'tourism';
        unset($q['parentid']);
    }
    // 目的地 parentid 非空走 mudidi 分支；清空则回到栏目浏览
    if (array_key_exists('parentid', $override)) {
        if (($q['parentid'] ?? '') !== '') { $q['listtype'] = 'mudidi'; }
        else { unset($q['listtype']); }
    }
    foreach (['price', 'days', 'from', 'zhuti', 'mudidi'] as $k) {
        if (!isset($q[$k]) || $q[$k] === '' || $q[$k] === '0--0') { unset($q[$k]); }
    }
    return '/list?' . http_build_query($q);
}

// 横向大卡标签墙直接复用 tour_tags_sorted()：去重 + 红标优先排序 + 全量展示（函数内上限20个），不再本地截断

$baseUrl = '/list?' . http_build_query(array_filter([
    'pkid' => $pkid, 'listtype' => $q['listtype'], 'parentid' => $q['parentid'],
    'mudidi' => $q['mudidi'], 'price' => $q['price'],
    'days' => $q['days'] ?? '0--0', 'from' => $q['from'] ?? '', 'zhuti' => $q['zhuti'] ?? '',
], fn($v) => $v !== '' && $v !== '0--0'));

// 周边聚合栏目（CK03）以京津冀短途游为主（实测 1–5 天、99–1540 元），天数/价格档贴合本地价位；其余栏目沿用通用档位
$isGroundList = class_exists('Section') && Section::roleOf((string)($pkid ?? '')) === 'ground';
if ($isGroundList) {
    $dayOptions = [
        '1天' => '1--1', '2天' => '2--2', '3天' => '3--3',
        '4天' => '4--4', '5天' => '5--5', '5天以上' => '5--999',
    ];
} else {
    $dayOptions = [
        '1-3日' => '1--3', '4-5日' => '4--5', '6-7日' => '6--7',
        '8-10日' => '8--10', '11-15日' => '11--15', '15日以上' => '15--999',
    ];
}
if ($isGroundList) {
    $priceOptions = [
        '500以下' => '0--500', '500-1000' => '500--1000', '1000以上' => '1000--999999',
    ];
} else {
    $priceOptions = [
        '2000以下' => '0--2000', '2000-4000' => '2000--4000', '4000-6000' => '4000--6000',
        '6000-10000' => '6000--10000', '10000以上' => '10000--999999',
    ];
}

// 价格自定义区间回显：仅当当前区间不属于快捷档（含“全部”0--0）时才回填输入框
$curPrice = (string)($q['price'] ?? '');
$priceMin = $priceMax = '';
if ($curPrice !== '' && $curPrice !== '0--0' && !in_array($curPrice, array_values($priceOptions), true)
    && preg_match('/^(\d+(?:\.\d+)?)\s*--\s*(\d+(?:\.\d+)?)$/', $curPrice, $pm)) {
    $priceMin = $pm[1]; $priceMax = $pm[2];
}

$curDays   = (string)($q['days'] ?? '');
?>

<!-- ground-filter-template: 周边旅游 CK03 专属列表页（横向大卡，卡片链接固定 CK03 入口） -->
<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span><span class="current"><?= e($title) ?></span>
</nav>

<div class="detail-layout list-page">
  <div class="detail-main">

    <section class="card filter-panel">
      <?php if ($regions && $q['mudidi'] === ''): ?>
      <div class="filter-row" data-filter-row>
        <span class="filter-label">目的地</span>
        <div class="filter-opts collapsible collapsed">
          <a class="filter-chip <?= ($q['parentid'] ?? '') === '' ? 'active' : '' ?>" href="<?= e(filter_build_url(['parentid' => ''], $pkid)) ?>">全部</a>
          <?php foreach ($regions as $rg): ?>
          <a class="filter-chip <?= ($q['parentid'] ?? '') === $rg['pkid'] ? 'active' : '' ?>" href="<?= e(filter_build_url(['parentid' => $rg['pkid']], $pkid)) ?>"><?= e($rg['cname']) ?></a>
          <?php endforeach; ?>
        </div>
        <button type="button" class="filter-more" aria-expanded="false"><span class="fm-open">更多</span><span class="fm-close">收起</span><span class="fm-arrow"></span></button>
      </div>
      <?php endif; ?>

      <?php if (!empty($cityChips)): ?>
      <div class="filter-row" data-filter-row>
        <span class="filter-label">城市</span>
        <div class="filter-opts collapsible collapsed">
          <a class="filter-chip <?= ($q['parentid'] ?? '') === $cityParentPkid ? 'active' : '' ?>" href="<?= e(filter_build_url(['parentid' => $cityParentPkid], $pkid)) ?>">全部</a>
          <?php foreach ($cityChips as $cc): ?>
          <a class="filter-chip <?= ($q['parentid'] ?? '') === $cc['pkid'] ? 'active' : '' ?>" href="<?= e(filter_build_url(['parentid' => $cc['pkid']], $pkid)) ?>"><?= e($cc['cname']) ?></a>
          <?php endforeach; ?>
        </div>
        <button type="button" class="filter-more" aria-expanded="false"><span class="fm-open">更多</span><span class="fm-close">收起</span><span class="fm-arrow"></span></button>
      </div>
      <?php endif; ?>

      <div class="filter-row" data-filter-row>
        <span class="filter-label">游玩天数</span>
        <div class="filter-opts collapsible collapsed">
          <a class="filter-chip <?= $curDays === '' || $curDays === '0--0' ? 'active' : '' ?>" href="<?= e(filter_build_url(['days' => '0--0'], $pkid)) ?>">全部</a>
          <?php foreach ($dayOptions as $label => $val): ?>
          <a class="filter-chip <?= $curDays === $val ? 'active' : '' ?>" href="<?= e(filter_build_url(['days' => $val], $pkid)) ?>"><?= e($label) ?></a>
          <?php endforeach; ?>
        </div>
        <button type="button" class="filter-more" aria-expanded="false"><span class="fm-open">更多</span><span class="fm-close">收起</span><span class="fm-arrow"></span></button>
      </div>

      <div class="filter-row">
        <span class="filter-label">价格区间</span>
        <div class="filter-opts">
          <a class="filter-chip <?= $curPrice === '' || $curPrice === '0--0' ? 'active' : '' ?>" href="<?= e(filter_build_url(['price' => '0--0'], $pkid)) ?>">全部</a>
          <?php foreach ($priceOptions as $label => $val): ?>
          <a class="filter-chip <?= $curPrice === $val ? 'active' : '' ?>" href="<?= e(filter_build_url(['price' => $val], $pkid)) ?>"><?= e($label) ?></a>
          <?php endforeach; ?>
          <?php if (!$isGroundList): ?>
          <span class="filter-price-custom">
            <input type="number" id="priceMin" min="0" step="100" placeholder="最低" value="<?= e($priceMin) ?>" aria-label="最低价格">
            <i>~</i>
            <input type="number" id="priceMax" min="0" step="100" placeholder="最高" value="<?= e($priceMax) ?>" aria-label="最高价格">
            <button type="button" class="filter-price-btn" onclick="filterApplyPrice()">确定</button>
          </span>
          <?php endif; ?>
        </div>
      </div>

      <div class="filter-row filter-actions">
        <a class="filter-clear" href="/list?pkid=<?= e($pkid) ?>">清除全部筛选</a>
      </div>
    </section>

    <section class="card">
      <div class="section-head" style="margin-top:0;">
        <span class="section-title"><?= e($title) ?></span>
        <span class="section-more">共 <?= (int)$total ?> 条</span>
      </div>
      <?php if (!$list): ?>
        <div class="empty">对不起，没有找到您要的记录。</div>
      <?php else: ?>
      <div class="tour-list-cards">
        <?php foreach ($list as $r):
            $price = (string)($r['qujian'] ?? '');
            $cover = tour_cover_url($r['imgpath'] ?? '', $r['bigimgpath'] ?? '');
            $url = filter_tour_url($r, (string)$pkid);
            $cardTags = tour_tags_sorted($r['tags'] ?? '');
            $days = trim((string)($r['tianshu'] ?? ''));
            if ($days !== '' && !preg_match('/天|日/u', $days)) { $days .= '天'; }
            $dest = trim((string)($r['addressg'] ?? ''));
            $from = trim((string)($r['chufa'] ?? ''));
            $typeLabel = '跟团游' . ($from !== '' ? '｜' . $from . '出发' : '');
            // 最近发团日期：取该线路最早的未来启用班期（无班期或全部过期则为空，不显示）；统一显示完整年月日
            $nextDepart = TourSchedule::earliestActiveDate((int)$r['id']);
            $departLabel = '';
            if ($nextDepart !== '') {
                $departTs = strtotime($nextDepart);
                $departLabel = $departTs ? date('Y-m-d', $departTs) : $nextDepart;
            }
        ?>
          <a class="tour-row-card" href="<?= e($url) ?>">
            <div class="trc-thumb">
              <img src="<?= e($cover) ?>" alt="<?= e(trim($r['title'])) ?>" onerror="<?= tour_cover_onerror() ?>">
              <span class="trc-type"><?= e($typeLabel) ?></span>
              <?php if (!empty($r['is_top'])): ?><span class="top-badge">置顶</span><?php endif; ?>
            </div>
            <div class="trc-main">
              <div class="trc-title"><?= e($r['title']) ?></div>
              <?php if (!empty($r['twotitle'])): ?>
              <div class="trc-sub" title="<?= e($r['twotitle']) ?>"><?= e($r['twotitle']) ?></div>
              <?php endif; ?>
              <?php if ($cardTags): ?>
              <div class="trc-tags">
                <?php foreach ($cardTags as $ct): ?>
                <span class="trc-tag <?= e($ct['cls']) ?>"><?= e($ct['text']) ?></span>
                <?php endforeach; ?>
              </div>
              <?php endif; ?>
              <div class="trc-meta">
                <?php if ($departLabel !== ''): ?><span class="trc-depart" title="最近发团日期：<?= e($nextDepart) ?>">最近发团：<b><?= e($departLabel) ?></b></span><?php endif; ?>
                <?php if ($days !== ''): ?><span><b><?= e($days) ?></b>行程</span><?php endif; ?>
                <?php if ($dest !== ''): ?><span>目的地：<b><?= e($dest) ?></b></span><?php endif; ?>
                <?php if ($from !== ''): ?><span>出发地：<b><?= e($from) ?></b></span><?php endif; ?>
              </div>
            </div>
            <div class="trc-side">
              <?php if ($price !== ''): ?><div class="trc-price"><span class="yen">¥</span><?= e($price) ?><small> 起</small></div><?php endif; ?>
              <span class="trc-btn">查看详情</span>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
      <?php require __DIR__ . '/../partials/pager.php'; ?>
      <?php endif; ?>
    </section>
  </div>
</div>

<script>
function filterApplyPrice() {
  var lo = (document.getElementById('priceMin').value || '').trim();
  var hi = (document.getElementById('priceMax').value || '').trim();
  var params = new URLSearchParams(window.location.search);
  params.delete('page');
  if (lo !== '' || hi !== '') {
    params.set('price', (lo !== '' ? lo : '0') + '--' + (hi !== '' ? hi : '999999'));
  } else {
    params.delete('price');
  }
  window.location.search = params.toString();
}

// 筛选维度单行折叠：超出一行才显示“更多”，点击展开/收起（仿携程）
(function () {
  function debounce(fn, ms) { var t; return function () { clearTimeout(t); t = setTimeout(fn, ms); }; }
  function init() {
    document.querySelectorAll('.filter-row[data-filter-row]').forEach(function (row) {
      var opts = row.querySelector('.filter-opts');
      var btn = row.querySelector('.filter-more');
      if (!opts || !btn) return;
      function refresh() {
        if (row.classList.contains('expanded')) { btn.classList.add('show'); return; }
        var overflow = opts.scrollHeight > opts.clientHeight + 2;
        btn.classList.toggle('show', overflow);
      }
      refresh();
      btn.addEventListener('click', function () {
        var open = row.classList.toggle('expanded');
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        refresh();
      });
      window.addEventListener('resize', debounce(refresh, 150));
    });
  }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
</script>
