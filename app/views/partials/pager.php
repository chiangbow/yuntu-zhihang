<?php
// 分页：首页 / 上一页 / 页码 / 下一页 / 尾页 / 跳转
$pages = (int)ceil($total / $size);
if ($pages < 1) $pages = 1;
$sep = (strpos($baseUrl, '?') !== false) ? '&' : '?';
$href = fn(int $p) => $baseUrl . $sep . 'page=' . $p;
?>
<nav class="pager">
  <?php if ($page > 1): ?>
    <a href="<?= e($href(1)) ?>">首页</a>
    <a href="<?= e($href($page - 1)) ?>">上一页</a>
  <?php else: ?>
    <span class="disabled">首页</span>
    <span class="disabled">上一页</span>
  <?php endif; ?>
  <?php
  $lo = max(1, $page - 2);
  $hi = min($pages, $page + 2);
  for ($p = $lo; $p <= $hi; $p++):
    if ($p === $page): ?>
      <span class="current"><?= $p ?></span>
    <?php else: ?>
      <a href="<?= e($href($p)) ?>"><?= $p ?></a>
    <?php endif;
  endfor; ?>
  <?php if ($page < $pages): ?>
    <a href="<?= e($href($page + 1)) ?>">下一页</a>
    <a href="<?= e($href($pages)) ?>">尾页</a>
  <?php else: ?>
    <span class="disabled">下一页</span>
    <span class="disabled">尾页</span>
  <?php endif; ?>
  <input type="text" value="<?= $page ?>" id="AspNetPager1_input" aria-label="页码">
  <button type="button" class="btn btn-sm" onclick="var v=document.getElementById('AspNetPager1_input').value;if(v>0)location.href='<?= e($baseUrl) ?>'+'<?= $sep ?>page='+v;">go</button>
</nav>
