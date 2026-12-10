<?php
// 侧栏分类导航块：区域分类；ctx.pkid
$pkid = (string)($ctx['pkid'] ?? ($cfg['pkid'] ?? ''));
if ($pkid === '') return;
$regions = Menu::regions($pkid);
?>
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
