<?php
// 详情头部块：步骤条 + 标题 / 价格 / 预订按钮；ctx.row
$row = $ctx['row'] ?? null;
if (!$row) return;
$isVisa = Section::roleOf($row['parentid'] ?? '') === 'visa';
?>
<div class="steps">
  <span class="step done">1. 选择线路</span><span class="step-arrow">›</span>
  <span class="step done">2. 查看详细</span><span class="step-arrow">›</span>
  <span class="step">3. 填写订单</span><span class="step-arrow">›</span>
  <span class="step">4. 预订成功</span>
</div>

<section class="detail-hero">
  <h1><?= e($row['title']) ?></h1>
  <div class="hero-foot">
    <div class="hero-price">
      <?php if (!empty($row['qujian'])): ?>
      <span class="price"><span class="yen">￥</span><?= e($row['qujian']) ?></span>
      <?php endif; ?>
      <?php if (!empty($row['ertong']) && !$isVisa): ?>
      <span class="price" style="font-size:14px;">儿童 ￥<?= e($row['ertong']) ?></span>
      <?php endif; ?>
    </div>
    <a class="btn" href="/book?id=<?= (int)$row['id'] ?>">立即预订</a>
  </div>
</section>
