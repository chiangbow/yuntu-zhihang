<?php
// 详情信息条块：班期/目的地等基础字段；ctx.row
$row = $ctx['row'] ?? null;
if (!$row) return;
$isVisa = Section::roleOf($row['parentid'] ?? '') === 'visa';
?>
<section class="card" style="margin-top:16px;">
  <div class="meta-grid">
    <?php if ($isVisa): ?>
      <div class="meta-item"><span class="meta-label">签证目的地</span><span class="meta-value"><?= e($row['addressg']) ?></span></div>
      <div class="meta-item"><span class="meta-label">签证类型</span><span class="meta-value"><?= e($row['fengge']) ?></span></div>
      <div class="meta-item"><span class="meta-label">签证有效期</span><span class="meta-value"><?= e($row['ertong']) ?></span></div>
      <div class="meta-item"><span class="meta-label">有效停留期</span><span class="meta-value"><?= e($row['tianshu']) ?></span></div>
      <div class="meta-item"><span class="meta-label">所需工作日</span><span class="meta-value"><?= e($row['chutuandate']) ?></span></div>
    <?php else: ?>
      <?php if (!empty($row['chufadate'])): ?>
        <div class="meta-item"><span class="meta-label">出发日期</span><span class="meta-value"><?= e($row['chufadate']) ?></span></div>
      <?php endif; ?>
      <?php if (!empty($row['chutuandate'])): ?>
        <div class="meta-item"><span class="meta-label">班期说明</span><span class="meta-value"><?= e($row['chutuandate']) ?></span></div>
      <?php endif; ?>
      <div class="meta-item"><span class="meta-label">出发地</span><span class="meta-value"><?= e($row['chufa']) ?></span></div>
      <div class="meta-item"><span class="meta-label">返回地</span><span class="meta-value"><?= e($row['fanhui']) ?></span></div>
      <div class="meta-item"><span class="meta-label">行程天数</span><span class="meta-value"><?= e(rtrim((string)$row['tianshu'], '天 ')) ?>天</span></div>
    <?php endif; ?>
  </div>
</section>
