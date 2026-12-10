<?php
// 面包屑块：ctx.pkid / ctx.title
$pkid = (string)($ctx['pkid'] ?? '');
$title = (string)($ctx['title'] ?? ($pkid !== '' ? News::sectionName($pkid) : ''));
?>
<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span>
  <?php if ($pkid !== ''): ?><a href="/news?pkid=<?= e($pkid) ?>"><?= e($title) ?></a><?php else: ?><span class="current"><?= e($title) ?></span><?php endif; ?>
</nav>
