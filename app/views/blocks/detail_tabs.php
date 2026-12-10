<?php
// 详情标签正文块：线路/签证两套多标签内容；ctx.row
$row = $ctx['row'] ?? null;
if (!$row) return;
$isVisa = Section::roleOf($row['parentid'] ?? '') === 'visa';
$isDomesticTour = Section::roleOf($row['parentid'] ?? '') === 'domestic';
$visaFiles = Tour::files((int)$row['id']);
?>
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
  <a href="#baojia">参考报价</a>
  <?php if (!$isDomesticTour): ?><a href="#qianzheng">签证材料</a><?php endif; ?>
  <a href="#youqingtishi">友情提示</a>
  <a href="#xuzhi">备注说明</a>
</nav>
<?php
$blocks = [
    ['xingcheng',   '行程安排', $row['anpai']],
    ['baojia',      '参考报价', null],
    ['qianzheng',   '签证材料', $row['liangdian']],
    ['youqingtishi','友情提示', $row['daoda']],
    ['xuzhi',       '备注说明', $row['jiudian']],
];
if ($isDomesticTour) $blocks = array_values(array_filter($blocks, fn($b) => $b[0] !== 'qianzheng'));
foreach ($blocks as [$anchor, $title, $body]):
?>
<section class="detail-section" id="<?= $anchor ?>">
  <h3><?= e($title) ?></h3>
  <?php if ($anchor === 'baojia'): ?>
    <p>成人价格：<span class="price"><span class="yen">￥</span><?= e($row['qujian']) ?></span>
      <?php if (!empty($row['ertong'])): ?>&nbsp;&nbsp;儿童价格：<span class="price" style="font-size:15px;">￥<?= e($row['ertong']) ?></span><?php endif; ?>
    </p>
    <p><a class="btn btn-sm" href="/book?id=<?= (int)$row['id'] ?>">立即预订</a></p>
  <?php else: ?>
    <div class="rich-text"><?= $body !== '' && $body !== null ? clean_old_html((string)$body) : '<p>暂无内容。</p>' ?></div>
  <?php endif; ?>
</section>
<?php endforeach; ?>
<?php endif; ?>
