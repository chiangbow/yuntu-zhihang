<?php
// 线路/签证详情：现代卡片布局（回退旧视图路径）
$isVisa = $row && Section::roleOf($row['parentid']) === 'visa';
// 普通线路（国内 domestic / 周边 ground）不展示“签证材料”标签与块，口径与国内栏目一致
$isDomesticTour = $row && in_array(Section::roleOf($row['parentid'] ?? ''), ['domestic', 'ground'], true);
$gallery = $row ? Tour::images((int)$row['id']) : [];
$visaFiles = $row ? Tour::files((int)$row['id']) : [];
$schedules = (!$isVisa && $row) ? TourSchedule::activeByTour((int)$row['id']) : [];
// #307 配过班期但全部过期/停用 → 详情页关闭预订入口
$bookClosed = (!$isVisa && $row) ? (TourSchedule::hasSchedule((int)$row['id']) && !TourSchedule::hasActiveFuture((int)$row['id'])) : false;
$regions = Menu::regions($pkid);
$themes = Menu::themes($pkid);
$sectionName = Section::name($pkid, '线路');
?>

<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span>
  <a href="/list?pkid=<?= e($pkid) ?>"><?= e($sectionName) ?></a><span class="sep">&gt;</span>
  <span class="current"><?= e($row['title'] ?? '详情') ?></span>
</nav>

<div class="detail-layout">
  <aside class="detail-side">
    <div class="side-box">
      <h4>快速查询</h4>
      <?php if ($regions): ?>
      <div class="side-group">
        <h4>区域分类</h4>
        <div class="side-cats">
          <?php foreach ($regions as $rg): ?>
          <a href="/list?pkid=<?= e($pkid) ?>&listtype=mudidi&parentid=<?= e($rg['pkid']) ?>"><?= e($rg['cname']) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>
    </div>
  </aside>

  <div class="detail-main">
    <div class="steps">
      <span class="step done">1. 选择线路</span><span class="step-arrow">›</span>
      <span class="step done">2. 查看详细</span><span class="step-arrow">›</span>
      <span class="step">3. 填写订单</span><span class="step-arrow">›</span>
      <span class="step">4. 预订成功</span>
    </div>

    <?php if (!$row): ?>
      <div class="card empty">线路不存在或已下架。</div>
    <?php else: ?>

    <section class="detail-hero">
      <?php $heroImg = tour_cover_url($row['imgpath'] ?? '', $row['bigimgpath'] ?? ''); ?>
      <div class="detail-hero-img"><img src="<?= e($heroImg) ?>" alt="<?= e($row['title']) ?>" onerror="<?= tour_cover_onerror() ?>"></div>
      <div class="hero-info">
        <h1><?= e($row['title']) ?></h1>
        <div class="hero-meta">
          <?php if ($isVisa): ?>
            <span>签证目的地：<b><?= e($row['addressg']) ?></b></span>
            <span>签证类型：<b><?= e($row['fengge']) ?></b></span>
            <span>签证有效期：<b><?= e($row['ertong']) ?></b></span>
            <span>有效停留期：<b><?= e($row['tianshu']) ?></b></span>
            <span>所需工作日：<b><?= e($row['chutuandate']) ?></b></span>
            <span>收客范围：<b><?= e($row['leixing']) ?></b></span>
          <?php else: ?>
            <span>目的地：<b><?= e($row['addressg']) ?></b></span>
            <span>出发地：<b><?= e($row['chufa']) ?></b></span>
            <span>行程天数：<b><?= e(rtrim((string)$row['tianshu'], '天 ')) ?>天</b></span>
            <?php if (!empty($row['chufadate']) && empty($schedules) && empty($bookClosed)): ?>
              <span>出发日期：<b><?= e($row['chufadate']) ?></b></span>
            <?php endif; ?>
            <?php if (!empty($bookClosed)): ?>
              <span style="color:#c0392b;font-weight:700;">近期出发班期已截止，暂不可在线预订</span>
            <?php endif; ?>
            <?php if (!empty($row['chutuandate'])): ?>
              <span>班期说明：<b><?= e($row['chutuandate']) ?></b></span>
            <?php endif; ?>
          <?php endif; ?>
        </div>
        <?php $feature = trim((string)$row['jingcai']); ?>
        <?php if (!$isVisa && $feature !== ''): ?>
        <div class="hero-feature"><?= clean_old_html($feature) ?></div>
        <?php endif; ?>
        <div class="hero-foot">
          <div class="hero-price">
            <?php if (!empty($row['qujian'])): ?>
            <span class="price"><span class="yen">￥</span><?= e($row['qujian']) ?></span>
            <?php endif; ?>
            <?php if (!empty($row['ertong']) && !$isVisa): ?>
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

    <?php if (!$isVisa && $schedules): ?>
    <style>
      .tscal-wrap{display:flex;flex-direction:column;gap:18px;margin-top:12px;}
      .tscal-month{border:1px solid #e8e8e8;border-radius:10px;padding:14px 16px;background:#fff;}
      .tscal-month-title{font-weight:700;color:#3d5a80;margin-bottom:10px;font-size:15px;}
      .tscal-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:6px;}
      .tscal-wd{text-align:center;font-size:12px;color:#999;padding:4px 0;}
      .tscal-blank{min-height:58px;}
      .tscal-cell{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;min-height:58px;padding:6px 4px;border:1px solid #e3e8ef;border-radius:8px;background:#fafbfc;text-decoration:none;color:#333;cursor:pointer;transition:all .15s;}
      a.tscal-cell:hover{border-color:#f97316;background:#fff7ed;transform:translateY(-1px);box-shadow:0 4px 10px rgba(249,115,22,.15);}
      .tscal-cell .tscal-day{font-size:13px;font-weight:600;color:#374151;}
      .tscal-cell .tscal-price{font-size:13px;font-weight:700;color:#e11d48;}
      .tscal-cell .tscal-child{font-size:11px;color:#6b7280;}
      .tscal-cell.is-full{background:#f3f4f6;border-color:#e5e7eb;color:#9ca3af;cursor:not-allowed;}
      .tscal-cell.is-full .tscal-price{color:#9ca3af;}
      .tscal-sub{font-size:12px;font-weight:normal;color:#999;margin-left:8px;}
      @media (max-width:640px){.tscal-grid{gap:4px;}.tscal-cell{min-height:50px;}.tscal-cell .tscal-child{display:none;}.tscal-month{padding:10px;}}
    </style>
    <?php
      // 按月份分组班期，月历对齐（周一~周日）；点击日期格子直达下单页并由 GET schedule_id 预选
      $tscalGroups = [];
      foreach ($schedules as $sc) { $tscalGroups[substr($sc['depart_date'], 0, 7)][] = $sc; }
      $tscalWeek = ['一','二','三','四','五','六','日'];
    ?>
    <section class="detail-section tour-sched-section">
      <h3>出发班期<span class="tscal-sub">点击日期即可选定并进入预订</span></h3>
      <div class="tscal-wrap">
        <?php foreach ($tscalGroups as $ym => $items):
          $y = (int)substr($ym, 0, 4); $m = (int)substr($ym, 5, 2);
          $lead = (int)date('N', strtotime($ym . '-01')) - 1; // 周一为一周起始
          $daysInMonth = (int)date('t', strtotime($ym . '-01'));
          $byDay = [];
          foreach ($items as $sc) { $byDay[(int)substr($sc['depart_date'], 8, 2)] = $sc; }
        ?>
        <div class="tscal-month">
          <div class="tscal-month-title"><?= $y ?>年<?= $m ?>月</div>
          <div class="tscal-grid">
            <?php foreach ($tscalWeek as $w): ?><div class="tscal-wd"><?= $w ?></div><?php endforeach; ?>
            <?php for ($i = 0; $i < $lead; $i++): ?><span class="tscal-blank"></span><?php endfor; ?>
            <?php for ($d = 1; $d <= $daysInMonth; $d++):
              $sc = $byDay[$d] ?? null;
              if (!$sc): ?><span class="tscal-blank"></span><?php
              else:
                $stock = (int)$sc['stock'];
                $full = $stock !== -1 && $stock <= 0;
                $priceText = $sc['adult_price'] !== '' ? '￥' . $sc['adult_price'] : '咨询';
                $tip = $sc['depart_date'] . ' 成人' . ($sc['adult_price'] !== '' ? '￥' . $sc['adult_price'] : '价格咨询');
                if ($sc['child_price'] !== '') { $tip .= ' 儿童￥' . $sc['child_price']; }
                $tip .= $stock === -1 ? ' 余位充足' : ($full ? ' 已满' : ' 余' . $stock . '位');
                if (trim((string)$sc['remark']) !== '') { $tip .= ' ' . $sc['remark']; }
                if ($full): ?>
                <span class="tscal-cell is-full" title="<?= e($tip) ?>">
                  <span class="tscal-day"><?= $d ?>日</span><span class="tscal-price">已满</span>
                </span>
              <?php else: ?>
                <a class="tscal-cell" href="/book?id=<?= (int)$row['id'] ?>&schedule_id=<?= (int)$sc['id'] ?>" title="<?= e($tip) ?>">
                  <span class="tscal-day"><?= $d ?>日</span>
                  <span class="tscal-price"><?= e($priceText) ?></span>
                  <?php if ($sc['child_price'] !== ''): ?><span class="tscal-child">童￥<?= e($sc['child_price']) ?></span><?php endif; ?>
                </a>
              <?php endif;
              endif;
            endfor; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <p class="tour-sched-tip">以上为可出发日期与参考价格，点击日期进入预订并自动选定该班期；具体班期、余位及价格以预订确认单及供应商确认为准。</p>
    </section>
    <?php endif; ?>

    <?php if ($isVisa): ?>
    <nav class="detail-tabs">
      <a href="#lvyou">旅游签证</a>
      <a href="#shangwu">商务签证</a>
      <a href="#zhuyi">办理注意事项</a>
      <a href="#shenqing">申请表下载</a>
    </nav>

    <section class="detail-section" id="lvyou">
      <h3>旅游签证 <?php if (!empty($row['qujian'])): ?><span class="sec-price">￥<?= e($row['qujian']) ?></span><?php endif; ?></h3>
      <div class="rich-text"><?= trim((string)$row['anpai']) !== '' ? clean_old_html((string)$row['anpai']) : '<p>暂无内容。</p>' ?></div>
    </section>
    <section class="detail-section" id="shangwu">
      <h3>商务签证</h3>
      <div class="rich-text"><?= trim((string)$row['qianzheng']) !== '' ? clean_old_html((string)$row['qianzheng']) : '<p>暂无内容。</p>' ?></div>
    </section>
    <section class="detail-section" id="zhuyi">
      <h3>签证办理注意事项</h3>
      <div class="rich-text"><?= trim((string)$row['daoda']) !== '' ? clean_old_html((string)$row['daoda']) : '<p>暂无内容。</p>' ?></div>
    </section>
    <section class="detail-section" id="shenqing">
      <h3>签证申请表下载</h3>
      <?php if ($visaFiles): ?>
        <?php foreach ($visaFiles as $f): ?>
        <p><a href="<?= e(asset_url($f['fpath'])) ?>" target="_blank" rel="noopener">📄 <?= e($f['fname'] ?: basename($f['fpath'])) ?></a></p>
        <?php endforeach; ?>
      <?php else: ?>
        <p>暂无申请表下载。</p>
      <?php endif; ?>
    </section>
    <?php else: ?>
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
    <?php endif; ?>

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
</div>
