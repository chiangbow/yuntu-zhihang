<?php
// 单页子导航块：CK05 组下可见子页
$subs = array_values(array_filter(Menu::all(), function ($m) {
    if (($m['parentid'] ?? '') !== 'CK05') return false;
    $sec = Section::find($m['pkid'] ?? '');
    return $sec ? (int)$sec['visible'] === 1 : true;
}));
$active = (string)($ctx['pkid'] ?? '');
if (!$subs) return;
?>
<div class="side-box">
  <h4>公司介绍</h4>
  <div class="side-nav">
    <?php foreach ($subs as $m): ?>
    <a class="<?= $m['pkid'] === $active ? 'active' : '' ?>" href="/page?pkid=<?= e($m['pkid']) ?>"><?= e($m['cname']) ?></a>
    <?php endforeach; ?>
  </div>
</div>
