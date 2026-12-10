<?php
// 周边旅游 CK03 专属详情模板（由 detail_standard.php 复制，保留 hero 两列 + 常驻月历班期 + 行程/报价/友情/备注闭环）。
// 路由：public/index.php case 'tour' 对 role=ground(CK03) 选本视图；CK01/CK02 走 detail_standard，CK06 签证走 detail。
// 线路数据物理归属 CK02（方案C聚合，不迁移），本模板仅在 CK03 栏目入口（URL pkid=CK03）渲染，面包屑/导航归周边旅游。
// 样式全部使用 .tdv2-detail 作用域前缀，不修改 front.css 共用类，避免外溢到会员中心/列表/新闻等页面。
$isDomesticTour = $row && in_array(Section::roleOf($row['parentid'] ?? ''), ['domestic', 'ground'], true);
$gallery = $row ? Tour::images((int)$row['id']) : [];
$schedules = $row ? TourSchedule::activeByTour((int)$row['id']) : [];
// #307 配过班期但全部过期/停用 → 详情页关闭预订入口
$bookClosed = $row ? (TourSchedule::hasSchedule((int)$row['id']) && !TourSchedule::hasActiveFuture((int)$row['id'])) : false;
$sectionName = Section::name($pkid, '线路');

// 面包屑层级：一级栏目(section) > 二级大区(code_mudi L1，线路 addressz) > 三级目的地(code_mudi L2，线路 addressg)
$crumbL2 = null;
$crumbL3 = null;
if ($row) {
    $crumbZ = trim((string)($row['addressz'] ?? ''));
    if ($crumbZ !== '') {
        $l2 = Category::findByPkid($crumbZ);
        if ($l2) {
            $crumbL2 = [
                'name' => (string)$l2['cname'],
                'url'  => '/list?pkid=' . urlencode($pkid) . '&listtype=mudidi&parentid=' . urlencode($crumbZ),
            ];
        }
    }
    $crumbG = trim((string)($row['addressg'] ?? ''));
    // 三级目的地：addressg 为中文名，列表筛选按 addressg 前缀匹配（filterWhere 非 3 位编码走 addressg LIKE）
    if ($crumbG !== '' && (!$crumbL2 || $crumbG !== $crumbL2['name'])) {
        $crumbL3 = [
            'name' => $crumbG,
            'url'  => '/list?pkid=' . urlencode($pkid) . '&listtype=mudidi&parentid=' . urlencode($crumbG),
        ];
    }
}

// 右列常驻月历：把未来启用班期按日期聚合成 JSON，交给前端 JS 渲染整月日历并支持翻月
$calData = [];
foreach ($schedules as $sc) {
    $calData[(string)$sc['depart_date']][] = [
        'id'     => (int)$sc['id'],
        'adult'  => (string)$sc['adult_price'],
        'child'  => (string)$sc['child_price'],
        'stock'  => (int)$sc['stock'],
        'remark' => (string)$sc['remark'],
    ];
}
$calJson = json_encode($calData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$calWeek = ['一', '二', '三', '四', '五', '六', '日'];
?>
<style>
.tdv2-detail{max-width:1200px;margin:0 auto;}
.tdv2-detail .steps{margin:18px 0 4px;}
/* hero 两列：左主信息（左图右文） / 右班期月历 */
.tdv2-hero{display:grid;grid-template-columns:minmax(0,1fr) 348px;gap:18px;align-items:stretch;margin-top:14px;}
.tdv2-hero-main{min-width:0;width:100%;display:flex;}
.tdv2-detail .detail-hero{flex:1 1 auto;width:100%;min-width:0;min-height:540px;flex-direction:row;align-items:stretch;gap:18px;padding:20px;height:100%;}
.tdv2-detail .detail-hero-img{flex:0 0 252px;width:252px;align-self:stretch;min-height:220px;}
.tdv2-detail .detail-hero-img img{height:100%;width:100%;min-height:0;object-fit:cover;object-position:center;}
.tdv2-detail .hero-info{flex:1 1 auto;min-width:0;width:auto;display:flex;flex-direction:column;}
.tdv2-detail .tdv2-subtitle{flex:0 0 auto;font-size:14px;line-height:1.6;color:var(--muted);margin:-4px 0 10px;}
.tdv2-detail h1 .tdv2-title-id{font-size:14px;font-weight:400;line-height:1.6;color:var(--muted);margin-right:12px;white-space:nowrap;vertical-align:baseline;}
.tdv2-detail .hero-foot{margin-top:auto;padding-top:16px;}
.tdv2-detail .hero-feature{flex:1 1 auto;margin-top:14px;padding:12px 14px;background:var(--orange-soft);border-radius:10px;font-size:13.5px;line-height:1.9;}
.tdv2-detail .hero-feature p:last-child{margin-bottom:0;}
/* 有卖点蓝框时：蓝框弹性撑满到价格栏上方，价格栏紧跟其后（取消 auto 上边距，避免它抢先吃掉剩余空间）；无蓝框时价格栏仍 margin-top:auto 沉底 */
.tdv2-detail .hero-info:has(.hero-feature) .hero-foot{margin-top:14px;}
.tdv2-tags{display:flex;align-items:flex-start;flex-wrap:wrap;gap:8px;margin:12px 0 0;}
.tdv2-tags-label{flex:0 0 auto;font-size:12.5px;color:var(--muted);line-height:26px;font-weight:600;}
.tdv2-tag{display:inline-flex;align-items:center;padding:3px 12px;border-radius:999px;font-size:12.5px;line-height:1.5;border:1px solid #d8e1ea;background:#fff;color:#4b5563;white-space:nowrap;}
.tdv2-tag.is-promo{border-color:#f0b3a7;color:#d93025;background:#fef4f2;font-weight:700;}
.tdv2-tag.is-promo-hot{border-color:#e23b2e;color:#fff;background:#e23b2e;font-weight:700;}
/* 右列班期卡（常驻月历） */
.tdv2-schedule{background:var(--card);border-radius:var(--radius);box-shadow:var(--shadow);padding:12px 14px 14px;position:sticky;top:90px;display:flex;flex-direction:column;}
.tdv2-sched-head{display:flex;align-items:baseline;justify-content:space-between;gap:8px;margin-bottom:10px;padding-bottom:8px;border-bottom:1px solid var(--line);}
.tdv2-sched-title{font-size:15px;font-weight:700;color:var(--ink);}
.tdv2-sched-sub{font-size:11px;color:var(--muted);white-space:nowrap;}
.tdv2-cal-bar{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px;}
.tdv2-cal-title{font-size:15px;font-weight:700;color:var(--ink);}
.tdv2-cal-nav{width:28px;height:28px;border:1px solid var(--line);border-radius:7px;background:#fff;color:var(--ink);font-size:16px;line-height:1;cursor:pointer;transition:all .15s;}
.tdv2-cal-nav:hover:not(:disabled){border-color:var(--orange);color:var(--orange);}
.tdv2-cal-nav:disabled{opacity:.4;cursor:not-allowed;}
.tdv2-cal-wdrow{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:3px;margin-bottom:3px;}
.tdv2-cal-wdrow span{text-align:center;font-size:10.5px;color:var(--muted);padding:1px 0;}
.tdv2-cal-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:3px;}
.tdv2-cal-d{position:relative;min-height:36px;border:1px solid #e8edf3;border-radius:7px;background:#fff;display:flex;align-items:center;justify-content:center;}
.tdv2-cal-num{font-size:12px;font-weight:600;color:#374151;line-height:1.1;}
.tdv2-cal-d.is-out{opacity:.4;}
.tdv2-cal-d.is-today:not(.is-bookable){border:1.5px solid var(--orange);}
.tdv2-cal-d.is-today:not(.is-bookable) .tdv2-cal-num{color:var(--orange);font-weight:700;}
.tdv2-cal-link{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1px;width:100%;height:100%;text-decoration:none;color:inherit;border-radius:7px;}
.tdv2-cal-d.is-bookable{background:var(--orange);border-color:var(--orange);cursor:pointer;transition:all .15s;}
.tdv2-cal-d.is-bookable:hover{background:var(--orange-d);border-color:var(--orange-d);transform:translateY(-1px);box-shadow:0 4px 10px rgba(var(--orange-rgb),.28);}
.tdv2-cal-d.is-bookable .tdv2-cal-num{color:#fff;}
.tdv2-cal-d.is-bookable .tdv2-cal-price{color:rgba(255,255,255,.92);font-size:9px;font-weight:700;line-height:1.1;white-space:nowrap;}
.tdv2-cal-d.is-full{background:#f3f4f6;border-color:#e5e7eb;}
.tdv2-cal-d.is-full .tdv2-cal-num{color:#9ca3af;}
.tdv2-cal-d.is-full .tdv2-cal-price{color:#9ca3af;font-size:10px;line-height:1.1;}
.tdv2-cal-foot{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:8px;}
.tdv2-cal-legend{font-size:11px;color:var(--muted);display:flex;align-items:center;gap:10px;}
.tdv2-cal-legend i{display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:4px;vertical-align:-1px;}
.tdv2-cal-legend .lg-book{background:var(--orange);}
.tdv2-cal-legend .lg-full{background:#e5e7eb;}
.tdv2-cal-today{border:none;background:none;color:var(--orange);font-size:13px;font-weight:700;cursor:pointer;padding:2px 6px;}
.tdv2-cal-today:hover{text-decoration:underline;}
.tdv2-sched-tip{margin-top:auto;padding-top:8px;font-size:11.5px;color:var(--muted);line-height:1.6;}
.tdv2-sched-note{margin-top:10px;padding:10px 12px;background:var(--orange-soft);border:1px solid #cfe0f2;border-radius:8px;font-size:12px;color:var(--orange-d);line-height:1.7;}
.tdv2-cal-jump{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:8px;padding:8px 10px;background:var(--orange-soft);border:1px solid #cfe0f2;border-radius:8px;font-size:12px;color:var(--orange-d);line-height:1.6;}
.tdv2-cal-jump-btn{border:none;background:var(--orange);color:#fff;font-size:12px;font-weight:700;padding:5px 12px;border-radius:6px;cursor:pointer;white-space:nowrap;transition:background .15s;}
.tdv2-cal-jump-btn:hover{background:var(--orange-d);}
.tdv2-sched-note a{color:var(--orange);font-weight:700;}
/* 窄屏堆叠：右列班期落到 hero 下方，取消吸顶；hero 图收窄 */
@media (max-width:900px){
  .tdv2-hero{grid-template-columns:1fr;}
  .tdv2-schedule{position:static;}
  .tdv2-detail .detail-hero{min-height:0;}
  .tdv2-detail .detail-hero-img{flex-basis:210px;width:210px;height:190px;}
  .tdv2-detail .detail-hero-img img{height:100%;}
  .tdv2-cal-d{aspect-ratio:1/1;min-height:0;}
}
@media (max-width:560px){
  .tdv2-detail .detail-hero{flex-direction:column;}
  .tdv2-detail .detail-hero-img{flex-basis:auto;width:100%;height:210px;}
  .tdv2-detail .detail-hero-img img{height:210px;min-height:0;}
  .tdv2-cal-d{min-height:38px;}
}
</style>

<!-- ground-detail-template: 周边旅游 CK03 专属详情模板（由 detail_standard 复制，保留班期月历/预订/行程闭环） -->
<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span>
  <a href="/list?pkid=<?= e($pkid) ?>"><?= e($sectionName) ?></a><span class="sep">&gt;</span>
  <?php if ($crumbL2): ?>
  <a href="<?= e($crumbL2['url']) ?>"><?= e($crumbL2['name']) ?></a><span class="sep">&gt;</span>
  <?php endif; ?>
  <?php if ($crumbL3): ?>
  <a href="<?= e($crumbL3['url']) ?>"><?= e($crumbL3['name']) ?></a><span class="sep">&gt;</span>
  <?php endif; ?>
  <span class="current"><?= e($row['title'] ?? '详情') ?></span>
</nav>

<div class="tdv2-detail">
  <div class="steps">
    <span class="step done">1. 选择线路</span><span class="step-arrow">›</span>
    <span class="step done">2. 查看详细</span><span class="step-arrow">›</span>
    <span class="step">3. 填写订单</span><span class="step-arrow">›</span>
    <span class="step">4. 预订成功</span>
  </div>

  <?php if (!$row): ?>
    <div class="card empty">线路不存在或已下架。</div>
  <?php else: ?>

  <section class="tdv2-hero">
    <div class="tdv2-hero-main">
      <section class="detail-hero">
        <?php $heroImg = tour_cover_url($row['imgpath'] ?? '', $row['bigimgpath'] ?? ''); ?>
        <div class="detail-hero-img"><img src="<?= e($heroImg) ?>" alt="<?= e($row['title']) ?>" onerror="<?= tour_cover_onerror() ?>"></div>
        <div class="hero-info">
          <h1><span class="tdv2-title-id">线路ID：<?= (int)$row['id'] ?></span><?= e($row['title']) ?></h1>
          <?php $subTitle = trim((string)($row['twotitle'] ?? '')); ?>
          <?php if ($subTitle !== ''): ?>
          <div class="tdv2-subtitle"><?= e($subTitle) ?></div>
          <?php endif; ?>
          <div class="hero-meta">
            <span>目的地：<b><?= e($row['addressg']) ?></b></span>
            <span>出发地：<b><?= e($row['chufa']) ?></b></span>
            <?php $tourDays = trim((string)($row['tianshu'] ?? '')); ?>
            <?php if ($tourDays !== ''): ?>
            <span>行程天数：<b><?= e(rtrim($tourDays, '天 ')) ?>天</b></span>
            <?php endif; ?>
            <?php if (!empty($row['chufadate']) && empty($schedules) && empty($bookClosed)): ?>
              <span>出发日期：<b><?= e($row['chufadate']) ?></b></span>
            <?php endif; ?>
            <?php if (!empty($bookClosed)): ?>
              <span style="color:#c0392b;font-weight:700;">近期出发班期已截止，暂不可在线预订</span>
            <?php endif; ?>
            <?php if (!empty($row['chutuandate'])): ?>
              <span>班期说明：<b><?= e($row['chutuandate']) ?></b></span>
            <?php endif; ?>
          </div>
          <?php $tourTags = tour_tags_sorted($row['tags'] ?? ''); ?>
          <?php if ($tourTags): ?>
          <div class="tdv2-tags">
            <span class="tdv2-tags-label">产品特色</span>
            <?php foreach ($tourTags as $tg): ?>
            <span class="tdv2-tag <?= e($tg['cls']) ?>"><?= e($tg['text']) ?></span>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
          <?php $feature = trim((string)$row['jingcai']); ?>
          <?php if ($feature !== ''): ?>
          <div class="hero-feature"><?= clean_old_html($feature) ?></div>
          <?php endif; ?>
          <div class="hero-foot">
            <div class="hero-price">
              <?php if (!empty($row['qujian'])): ?>
              <span class="price"><span class="yen">￥</span><?= e($row['qujian']) ?></span>
              <?php endif; ?>
              <?php if (!empty($row['ertong'])): ?>
              <span class="price" style="font-size:14px;">儿童 ￥<?= e($row['ertong']) ?></span>
              <?php endif; ?>
            </div>
            <?php if (!empty($bookClosed)): ?>
            <span class="btn" style="background:#e5e7eb;color:#9ca3af;cursor:not-allowed;" title="近期班期已截止">班期已截止</span>
            <a class="btn btn-ghost" href="/custom">咨询客服</a>
            <?php else: ?>
            <a class="btn" href="/book?id=<?= (int)$row['id'] ?>">立即预订</a>
            <?php endif; ?>
          </div>
        </div>
      </section>
    </div>

    <aside class="tdv2-schedule">
      <div class="tdv2-sched-head">
        <span class="tdv2-sched-title">出团班期</span>
        <span class="tdv2-sched-sub">点日期进入预订</span>
      </div>
      <div class="tdv2-cal-bar">
        <button type="button" class="tdv2-cal-nav" id="tdv2Prev" aria-label="上一月">‹</button>
        <div class="tdv2-cal-title" id="tdv2CalTitle">加载中…</div>
        <button type="button" class="tdv2-cal-nav" id="tdv2Next" aria-label="下一月">›</button>
      </div>
      <div class="tdv2-cal-wdrow">
        <?php foreach ($calWeek as $w): ?><span><?= $w ?></span><?php endforeach; ?>
      </div>
      <div class="tdv2-cal-grid" id="tdv2CalGrid">
        <noscript>日历需启用 JavaScript；也可直接点左侧「立即预订」。</noscript>
      </div>
      <div class="tdv2-cal-foot">
        <span class="tdv2-cal-legend"><span><i class="lg-book"></i>可订</span><span><i class="lg-full"></i>已满</span></span>
        <button type="button" class="tdv2-cal-today" id="tdv2Today">今天</button>
      </div>
      <div class="tdv2-cal-jump" id="tdv2CalJump" style="display:none;">
        <span id="tdv2CalJumpText"></span>
        <button type="button" class="tdv2-cal-jump-btn" id="tdv2JumpBtn">前往 ›</button>
      </div>
      <p class="tdv2-sched-tip">高亮日期为可出发班期，点击进入预订并自动选定该班期；具体班期、余位及价格以预订确认单及供应商确认为准。</p>
      <div class="tdv2-sched-note" id="tdv2SchedNote" style="display:none;">
        <?= $bookClosed ? '近期班期已截止，暂不可在线预订。' : '近期暂无可订班期。' ?>
        <a href="/custom">咨询客服</a>
      </div>
    </aside>
  </section>

  <nav class="detail-tabs">
    <a href="#xingcheng">行程安排</a>
    <a href="#baojia">报价说明</a>
    <?php if (!$isDomesticTour): ?><a href="#qianzheng">签证材料</a><?php endif; ?>
    <a href="#youqingtishi">友情提示</a>
    <a href="#xuzhi">备注说明</a>
  </nav>

  <?php
  $blocks = [
      ['xingcheng',   '行程安排', $row['anpai']],
      ['baojia',      '报价说明', $row['guanjia']],
      ['qianzheng',   '签证材料', $row['liangdian']],
      ['youqingtishi','友情提示', $row['daoda']],
      ['xuzhi',       '备注说明', $row['jiudian']],
  ];
  if ($isDomesticTour) {
      $blocks = array_values(array_filter($blocks, fn($b) => $b[0] !== 'qianzheng'));
  }
  foreach ($blocks as [$anchor, $title, $body]):
  ?>
  <section class="detail-section" id="<?= $anchor ?>">
    <h3><?= e($title) ?></h3>
    <div class="rich-text"><?= $body !== '' && $body !== null ? clean_old_html((string)$body) : '<p>暂无内容。</p>' ?></div>
  </section>
  <?php endforeach; ?>

  <?php if ($gallery): ?>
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
  <?php endif; ?>

  <?php endif; ?>
</div>

<script>
(function () {
  var tourId = <?= (int)$row['id'] ?>;
  var data = <?= $calJson ?>;
  var now = new Date();
  var curY = now.getFullYear(), curM = now.getMonth() + 1;
  var viewY = curY, viewM = curM;
  function pad(n) { return String(n).padStart(2, '0'); }
  function ymd(y, m, d) { return y + '-' + pad(m) + '-' + pad(d); }
  var todayStr = ymd(curY, curM, now.getDate());

  var grid = document.getElementById('tdv2CalGrid');
  var titleEl = document.getElementById('tdv2CalTitle');
  var prevBtn = document.getElementById('tdv2Prev');
  var nextBtn = document.getElementById('tdv2Next');
  var todayBtn = document.getElementById('tdv2Today');
  var note = document.getElementById('tdv2SchedNote');
  var jump = document.getElementById('tdv2CalJump');
  var jumpText = document.getElementById('tdv2CalJumpText');
  var jumpBtn = document.getElementById('tdv2JumpBtn');

  function pickSchedule(list) {
    if (!list || !list.length) { return null; }
    for (var i = 0; i < list.length; i++) {
      if (list[i].stock === -1 || list[i].stock > 0) { return list[i]; }
    }
    return null; // 全部满位
  }

  function render() {
    titleEl.textContent = viewY + '年' + viewM + '月';
    grid.innerHTML = '';
    var first = new Date(viewY, viewM - 1, 1);
    var lead = (first.getDay() + 6) % 7; // 周一为一周起始
    var daysInMonth = new Date(viewY, viewM, 0).getDate();
    var prevDays = new Date(viewY, viewM - 1, 0).getDate();

    for (var i = 0; i < 42; i++) {
      var y = viewY, m = viewM, d, out = false;
      if (i < lead) {
        d = prevDays - lead + i + 1;
        if (viewM === 1) { y = viewY - 1; m = 12; } else { m = viewM - 1; }
        out = true;
      } else if (i >= lead + daysInMonth) {
        d = i - lead - daysInMonth + 1;
        if (viewM === 12) { y = viewY + 1; m = 1; } else { m = viewM + 1; }
        out = true;
      } else {
        d = i - lead + 1;
      }
      var dateStr = ymd(y, m, d);
      var cell = document.createElement('div');
      cell.className = 'tdv2-cal-d';
      if (out) { cell.classList.add('is-out'); }
      if (dateStr === todayStr) { cell.classList.add('is-today'); }

      var list = data[dateStr];
      var sc = pickSchedule(list);
      if (list && list.length) {
        if (sc) {
          cell.classList.add('is-bookable');
          var a = document.createElement('a');
          a.className = 'tdv2-cal-link';
          a.href = '/book?id=' + tourId + '&schedule_id=' + sc.id;
          var tip = dateStr + ' 成人' + (sc.adult !== '' ? '￥' + sc.adult : '价格咨询');
          if (sc.child !== '') { tip += ' 儿童￥' + sc.child; }
          tip += sc.stock === -1 ? ' 余位充足' : (' 余' + sc.stock + '位');
          if (sc.remark) { tip += ' ' + sc.remark; }
          a.title = tip;
          var dn = document.createElement('span'); dn.className = 'tdv2-cal-num'; dn.textContent = d;
          var pr = document.createElement('span'); pr.className = 'tdv2-cal-price';
          pr.textContent = sc.adult !== '' ? ('￥' + sc.adult) : '咨询';
          a.appendChild(dn); a.appendChild(pr);
          cell.appendChild(a);
        } else {
          cell.classList.add('is-full');
          var dn2 = document.createElement('span'); dn2.className = 'tdv2-cal-num'; dn2.textContent = d;
          var fl = document.createElement('span'); fl.className = 'tdv2-cal-price'; fl.textContent = '满';
          cell.appendChild(dn2); cell.appendChild(fl);
          cell.title = dateStr + ' 班期已满';
        }
      } else {
        var dn3 = document.createElement('span'); dn3.className = 'tdv2-cal-num'; dn3.textContent = d;
        cell.appendChild(dn3);
      }
      grid.appendChild(cell);
    }

    prevBtn.disabled = (viewY < curY || (viewY === curY && viewM <= curM));
    var allKeys = Object.keys(data).sort();
    var hasAny = allKeys.length > 0;
    note.style.display = hasAny ? 'none' : 'block';
    // 当前查看月无班期、但其它月份有班期时，给出最近可订日期一键跳转
    var monthPrefix = viewY + '-' + pad(viewM);
    var hasInMonth = allKeys.some(function (k) { return k.indexOf(monthPrefix) === 0; });
    if (!hasInMonth && hasAny) {
      var nearest = allKeys[0];
      jumpText.textContent = '本月暂无班期，最近可订 ' + nearest;
      jumpBtn.dataset.date = nearest;
      jump.style.display = 'flex';
    } else {
      jump.style.display = 'none';
    }
  }

  prevBtn.addEventListener('click', function () {
    if (prevBtn.disabled) { return; }
    viewM--; if (viewM < 1) { viewM = 12; viewY--; }
    render();
  });
  nextBtn.addEventListener('click', function () {
    viewM++; if (viewM > 12) { viewM = 1; viewY++; }
    render();
  });
  todayBtn.addEventListener('click', function () { viewY = curY; viewM = curM; render(); });
  jumpBtn.addEventListener('click', function () {
    var ds = jumpBtn.dataset.date;
    if (!ds) { return; }
    viewY = parseInt(ds.slice(0, 4), 10);
    viewM = parseInt(ds.slice(5, 7), 10);
    render();
  });

  render();
})();
</script>
