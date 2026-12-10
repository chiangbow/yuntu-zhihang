<?php
// 首页：按国青版式仿制（保持现有蓝色主色）
// 结构：Hero 轮播 → 国内 / 周边(地接) / 境外(国际) 三段「左竖图标题 + 右两列产品网格」→ 签证 → 定制预约卖点条 → 会议服务/旅游攻略资讯（页面最底部，后台首页开关控制）
function tour_url(array $r): string
{
    return '/tour?pkid=' . urlencode($r['parentid']) . '&id=' . (int)$r['id'];
}
function news_url(array $r): string
{
    $pk = $r['section'] ?? ($r['parentid'] ?? '');
    return '/news?pkid=' . urlencode($pk) . '&id=' . (int)$r['id'];
}
$intlPkid   = Section::pkidByRole('international', 'CK01');
$domPkid    = Section::pkidByRole('domestic', 'CK02');
$groundPkid = Section::pkidByRole('ground', 'CK03');
$visaPkid   = Section::pkidByRole('visa', 'CK06');
$newsPkid   = Section::pkidByRole('news', 'CK04');

// 首页左侧目的地面板：八组固定弹层（已人工验收），配置 + 图片池 + 快捷搜索链接
$navCfg       = Menu::navConfig();
$navImgCursor = 0;
$navImgUrl = function (string $nm = '') use ($navCfg, &$navImgCursor): string {
    // 优先按地名命中图片：后台上传（uploads/navflyout/...）直接用；内置映射为纯文件名，拼 navimg 目录
    if ($nm !== '' && !empty($navCfg['imgMap'][$nm])) {
        $imgVal = (string)$navCfg['imgMap'][$nm];
        if (preg_match('#^uploads/#', $imgVal)) {
            return asset_url($imgVal);
        }
        return asset_url('uploads/navflyout/navimg/' . $imgVal);
    }
    // 未命中：回退旧素材池循环，保证格子不裂图
    $pool = $navCfg['imgs'];
    if (!$pool) return '';
    $f = $pool[$navImgCursor % count($pool)];
    $navImgCursor++;
    return asset_url('uploads/navflyout/' . $f);
};
// 组级取图：①后台按地名上传的 imgMap 优先；②组级编号图 {prefix}{NN}.jpg（Pixabay 换图，按组内 photos 顺序）；③旧地名映射/兜底池
$navGroupImg = function (int $gi, int $pi, string $nm = '') use ($navCfg, $navImgUrl): string {
    if ($nm !== '' && !empty($navCfg['customImgMap'][$nm])) {
        $v = (string)$navCfg['customImgMap'][$nm];
        if (preg_match('#^uploads/#', $v)) {
            return asset_url($v);
        }
        return asset_url('uploads/navflyout/navimg/' . $v);
    }
    $prefix = $navCfg['groupPrefixes'][$gi] ?? '';
    if ($prefix !== '' && isset($navCfg['groupImgs'][$prefix][$pi + 1])) {
        return asset_url('uploads/navflyout/navimg/' . $navCfg['groupImgs'][$prefix][$pi + 1]);
    }
    return $navImgUrl($nm);
};
$navCustomLinks = $navCfg['links'] ?? [];
// 弹层地名 -> 分类节点映射 + 当前周边辐射节点集合（A 方案：周边地名动态归栏 CK03 周边模板）
$navNodeMap   = Menu::navNameNodeMap();
$navGroundIds = Menu::groundNodeIds();
$navLink = function (string $name, array $g) use ($navCustomLinks, $navNodeMap, $navGroundIds): string {
    // 1) 后台自定义链接优先（站内路径或 http(s) 完整网址）
    if ($name !== '' && isset($navCustomLinks[$name]) && trim((string)$navCustomLinks[$name]) !== '') {
        return trim((string)$navCustomLinks[$name]);
    }
    // 2) 命中当前周边辐射省份/城市节点 -> 走 CK03 周边聚合列表（ground_filter 模板 + 周边价格/天数档）
    $node = $navNodeMap[$name] ?? null;
    if (is_array($node) && !empty($node['pkid']) && isset($navGroundIds[(string)$node['pkid']])) {
        return '/list?pkid=CK03&listtype=mudidi&parentid=' . urlencode((string)$node['pkid']);
    }
    // 3) 其余地名维持全局关键词搜索（链接只含地名字符串，不依赖分类节点 pkid，分类调整不影响首页入口）
    return '/list?mudidi=' . urlencode($name);
};

// 首页四大板块：统一取后台「推荐线路」位，每板块 8 条（严格推荐，不混入最新线路）
// 国内板块额外按 hide_domestic 口径排除自定义周边辐射省份线路，避免周边线路混入国内旅游
$domList    = Tour::recommendBySection($domPkid, 8, true);
$intlList   = Tour::recommendBySection($intlPkid, 8);
$groundList = Tour::recommendByGround(8);
$visaList   = Tour::recommendBySection($visaPkid, 8);

// 板块大区分类链接（国际剔除港澳）
$domRegions  = Menu::regions($domPkid);
$intlRegions = array_values(array_filter(Menu::regions($intlPkid), fn($r) => $r['cname'] !== '港澳'));

// 国青三段分类配置：标题 / 副标题 / 竖图切片大字 / 栏目 / 列表 / 竖图素材 / 大区链接
$gqSections = [
    ['title' => '国内旅游', 'desc' => '玩转国内热门景点，特惠出行', 'slice' => '国/内/旅/游', 'pkid' => $domPkid,    'list' => $domList,    'img' => '/images/home/tpl_gn_ffpe.jpg', 'regions' => $domRegions],
    ['title' => '国际旅游', 'desc' => '国外网红旅游胜地，早订早优惠', 'slice' => '国/际/旅/游', 'pkid' => $intlPkid,   'list' => $intlList,   'img' => '/images/home/tpl_zy_kv6a.jpg', 'regions' => $intlRegions],
    ['title' => '周边旅游', 'desc' => '周边短途，周末轻松出发', 'slice' => '周/边/旅/游', 'pkid' => $groundPkid, 'list' => $groundList, 'img' => '/images/home/tpl_gw_tqr4.jpg', 'regions' => []],
];

// 线路卡片：有封面上图下文，无封面出地名占位
function render_gq_card(array $r): void
{
    $price = (string)($r['qujian'] ?? '');
    $cover = tour_cover_url($r['imgpath'] ?? '', $r['bigimgpath'] ?? '');
    $title = cut($r['title'], 22);
    ?>
      <a class="gq-card" href="<?= e(tour_url($r)) ?>">
        <div class="gq-thumb">
          <img src="<?= e($cover) ?>" alt="<?= e($r['title']) ?>" onerror="<?= tour_cover_onerror() ?>">
        </div>
        <div class="gq-body">
          <div class="gq-title"><?= $title ?></div>
          <div class="gq-foot"><?php if ($price !== ''): ?><span class="gq-price"><span class="yen">￥</span><?= e($price) ?></span><?php endif; ?></div>
        </div>
      </a>
    <?php
}
?>

</main>
<!-- Hero：左侧目的地导航 + 右侧轮播（纳入限宽容器，与下方板块左右边距一致） -->
<?php
$destUrl = function (string $pid, string $nm, string $board = '') use ($groundPkid): string {
    if ($board !== '') return '/list?pkid=' . urlencode($pid) . '&listtype=mudidi&parentid=' . urlencode($board);
    if ($nm === '天津') return '/list?pkid=' . urlencode($groundPkid);
    return '/list?pkid=' . urlencode($pid) . '&mudidi=' . urlencode($nm);
};
?>
<section class="home-grid-top">
  <div class="container hero-split">
    <aside class="hero-side">
      <nav class="tf-sidenav" aria-label="目的地导航">
        <ul class="tf-list">
          <?php $navOpenIdx = isset($_GET['navopen']) ? max(0, (int)$_GET['navopen']) : -1; ?>
          <?php foreach ($navCfg['groups'] as $gi => $g): ?>
          <li class="tf-item<?= $gi === $navOpenIdx ? ' is-open' : '' ?>">
            <div class="tf-col">
              <h3><?= e($g['title']) ?></h3>
              <div class="tf-hot">
                <?php foreach ($g['hot'] as $nm): ?>
                <a href="<?= e($navLink($nm, $g)) ?>"><?= e($nm) ?></a>
                <?php endforeach; ?>
              </div>
            </div>
            <div class="tf-pop">
              <h3 class="tf-pop-title"><?= e($g['panel']) ?></h3>
              <div class="tf-pics">
                <?php foreach ($g['photos'] as $pi => $nm): ?>
                <a class="tf-pic" href="<?= e($navLink($nm, $g)) ?>">
                  <img src="<?= e($navGroupImg($gi, $pi, $nm)) ?>" alt="<?= e($nm) ?>" loading="lazy">
                  <span class="tf-pic-name"><?= e($nm) ?></span>
                </a>
                <?php endforeach; ?>
              </div>
              <?php foreach ($g['subs'] as $sub): ?>
              <div class="tf-sub">
                <h3 class="tf-sub-title"><?= e($sub['t']) ?></h3>
                <div class="tf-links">
                  <?php foreach ($sub['l'] as $nm): ?>
                  <a class="tf-link" href="<?= e($navLink($nm, $g)) ?>"><?= e($nm) ?></a>
                  <?php endforeach; ?>
                </div>
              </div>
              <?php endforeach; ?>
            </div>
          </li>
          <?php endforeach; ?>
        </ul>
      </nav>
    </aside>
    <div class="hero-main">
      <div class="home-panel">
        <div class="panel-body" style="padding:0;overflow:hidden;">
          <?php if ($banners): ?>
          <div class="ks-carousel ks-hero" data-effect="mix">
            <?php foreach ($banners as $b): ?>
            <div class="ks-slide"><a class="ks-slide-link" href="<?= e(link_url($b['href'])) ?>"><img src="<?= e(asset_url($b['imgpath'])) ?>" alt="<?= e($b['title']) ?>"></a></div>
            <?php endforeach; ?>
            <div class="ks-hero-mask">
              <div class="hero-panel">
                <div class="mask-title">陪你出发，遇见山海</div>
                <div class="mask-bar">优选线路 / 贴心安排 / 全程相伴</div>
                <div class="mask-desc">把繁杂行程交给我们逐一打理，你只管收拾心情，安心奔赴远方。</div>
              </div>
            </div>
            <div class="ks-dots"></div>
          </div>
          <?php else: ?>
          <div class="hero-carousel hero-placeholder">热门目的地 · 精选线路</div>
          <?php endif; ?>
        </div>
      </div>
      <?php
      // 五宫格小图：优先读后台「首页五宫格小图(hero)」类型，取前 5 张；
      // 该类型尚未配置时回退主轮播 top 前 5 张，保证版面不塌
      $heroThumbs = [];
      $heroBanners = Banner::hero();
      if (!empty($heroBanners)) {
          foreach (array_slice($heroBanners, 0, 5) as $hb) {
              $heroThumbs[] = $hb;
          }
      } elseif (!empty($banners)) {
          foreach (array_slice($banners, 0, 5) as $hb) {
              $heroThumbs[] = $hb;
          }
      }
      ?>
      <?php if ($heroThumbs): ?>
      <div class="hero-thumbs" aria-label="热门目的地快捷入口">
        <?php foreach ($heroThumbs as $tb): ?>
        <a class="hero-thumb" href="<?= e(link_url($tb['href'])) ?>" title="<?= e($tb['title']) ?>">
          <img src="<?= e(asset_url($tb['imgpath'])) ?>" alt="<?= e($tb['title']) ?>" loading="lazy">
          <span class="hero-thumb-mask"><span class="hero-thumb-title"><?= e($tb['title']) ?></span></span>
        </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<main class="container">
<!-- 三段分类：左竖图标题 + 右两列产品网格 -->
<?php foreach ($gqSections as $sec): ?>
<section class="gq-section">
  <div class="gq-section-head">
    <h2 class="gq-section-title"><?= e($sec['title']) ?></h2>
    <div class="gq-section-subrow">
      <p class="gq-section-desc"><?= e($sec['desc']) ?></p>
    </div>
  </div>
  <div class="gq-section-body">
    <aside class="gq-side">
      <img src="<?= e(asset_url($sec['img'])) ?>" alt="<?= e($sec['title']) ?>">
      <div class="gq-side-mask">
        <div class="gq-side-slice"><?= nl2br(e(str_replace('/', PHP_EOL, $sec['slice']))) ?></div>
        <a class="gq-side-more" href="/list?pkid=<?= e($sec['pkid']) ?>">查看更多</a>
      </div>
    </aside>
    <div class="gq-grid">
      <?php if ($sec['list']): foreach ($sec['list'] as $r): render_gq_card($r);
      endforeach; else: ?><div class="empty">暂无推荐线路，可在后台「线路管理」点击「推荐」</div><?php endif; ?>
    </div>
  </div>
</section>
<?php endforeach; ?>

<!-- 签证办理：左竖图标题 + 右产品网格（与上面板块同款） -->
<section class="gq-section">
  <div class="gq-section-head">
    <h2 class="gq-section-title">签证办理</h2>
    <div class="gq-section-subrow">
      <p class="gq-section-desc">热门国家签证代办，材料清晰出签快</p>
    </div>
  </div>
  <div class="gq-section-body">
    <aside class="gq-side">
      <img src="<?= e(asset_url('/images/home/tpl_qz_visa.jpg')) ?>" alt="签证办理">
      <div class="gq-side-mask">
        <div class="gq-side-slice"><?= nl2br(e(str_replace('/', PHP_EOL, '签/证/办/理'))) ?></div>
        <a class="gq-side-more" href="/list?pkid=<?= e($visaPkid) ?>">查看更多</a>
      </div>
    </aside>
    <div class="gq-grid">
      <?php if ($visaList): foreach ($visaList as $v): render_gq_card($v); endforeach;
      else: ?><div class="empty">暂无推荐签证，可在后台「线路管理」点击「推荐」</div><?php endif; ?>
    </div>
  </div>
</section>

<?php // 定制旅游内置栏目启用时才展示首页卖点条；后台「栏目管理」取消启用后自动隐藏 ?>
<?php if (Section::findByRole('custom')): ?>
<!-- 定制预约卖点条（复刻国青：左标题卡片 + 右2×2编号卖点） -->
<section class="gq-promise">
  <div class="gp-card">
    <div class="gp-card-title">定制预约</div>
    <div class="gp-card-slogan">服务1对1、全程跟团、专属定制</div>
    <div class="gp-card-sub">定制您的专属旅游路线</div>
    <a class="gp-card-btn" href="/custom">立即预约</a>
  </div>
  <div class="gp-grid">
    <div class="gp-cell">
      <span class="gp-no">01</span>
      <div class="gp-cell-text"><div class="gp-t">价格保证</div><div class="gp-d">同类产品 保证低价</div></div>
    </div>
    <div class="gp-cell">
      <span class="gp-no">02</span>
      <div class="gp-cell-text"><div class="gp-t">退订保障</div><div class="gp-d">因特殊情况影响出行，保证退订</div></div>
    </div>
    <div class="gp-cell">
      <span class="gp-no">03</span>
      <div class="gp-cell-text"><div class="gp-t">救援保障</div><div class="gp-d">旅途中遇意外情况，保证援助</div></div>
    </div>
    <div class="gp-cell">
      <span class="gp-no">04</span>
      <div class="gp-cell-text"><div class="gp-t">7x24小时服务</div><div class="gp-d">快速响应，全年无休</div></div>
    </div>
  </div>
</section>
<?php endif; ?>

<?php
// 首页资讯区（置于定制旅游/定制预约之后，页面最底部）：会议服务(CK04) + 旅游攻略(CK08)，
// 均由后台「栏目管理」资讯栏目的「首页」开关控制
$homeNewsCount = ($meetingHome ? 1 : 0) + ($guideHome ? 1 : 0);
?>
<?php if ($homeNewsCount > 0): ?>
<section style="margin-top:22px;">
  <div class="<?= $homeNewsCount === 2 ? 'home-cols' : '' ?>">
    <?php if ($meetingHome): ?>
    <!-- 会议服务资讯 -->
    <div class="home-panel">
      <div class="panel-head">
        <span class="panel-title"><?= e($meetingSec['cname'] ?? '会议服务') ?></span>
        <a class="section-more" href="/news?pkid=<?= e($meetingSec['pkid'] ?? 'CK04') ?>">更多 ›</a>
      </div>
      <div class="panel-body">
        <?php if (!empty($zixun)): foreach ($zixun as $n): ?>
        <div class="news-row">
          <a class="news-title" href="<?= e($n['url']) ?>"><?= cut($n['title'], 30) ?></a>
          <?php if (!empty($n['date'])): ?><span class="news-date"><?= e(mb_substr((string)$n['date'], 0, 10)) ?></span><?php endif; ?>
        </div>
        <?php endforeach; else: ?><div class="empty">暂无会议服务资讯</div><?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($guideHome): ?>
    <!-- 旅游攻略资讯 -->
    <div class="home-panel">
      <div class="panel-head">
        <span class="panel-title"><?= e($guideSec['cname'] ?? '旅游攻略') ?></span>
        <a class="section-more" href="/news?pkid=<?= e($guideSec['pkid'] ?? 'CK08') ?>">更多 ›</a>
      </div>
      <div class="panel-body">
        <?php if ($liveTop): ?>
        <div class="news-row">
          <a class="news-title" href="<?= e(news_url($liveTop)) ?>"><?= cut($liveTop['title'], 30) ?></a>
          <?php if (!empty($liveTop['newsdate'])): ?><span class="news-date"><?= e(mb_substr((string)$liveTop['newsdate'], 0, 10)) ?></span><?php endif; ?>
        </div>
        <?php endif; ?>
        <?php foreach ($liveRest as $n): ?>
        <div class="news-row">
          <a class="news-title" href="<?= e(news_url($n)) ?>"><?= cut($n['title'], 30) ?></a>
          <?php if (!empty($n['newsdate'])): ?><span class="news-date"><?= e(mb_substr((string)$n['newsdate'], 0, 10)) ?></span><?php endif; ?>
        </div>
        <?php endforeach; ?>
        <?php if (!$liveTop && !$liveRest): ?><div class="empty">暂无旅游攻略</div><?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php // 底部长条广告暂时隐藏；以后想恢复，把下面 false 改为 true 即可 ?>
<?php if (false): ?>
<!-- 底部长条广告 -->
<section style="margin-top:16px;">
  <div class="ks-carousel ks-banner">
    <?php foreach ($homeBanners as $hb): ?>
      <div class="ks-slide"><a class="ks-slide-link" href="<?= e(link_url($hb['href'])) ?>"><img src="<?= e(asset_url($hb['imgpath'])) ?>" alt="<?= e($hb['title']) ?>"></a></div>
    <?php endforeach; ?>
    <div class="ks-dots"></div>
  </div>
</section>
<?php endif; ?>
