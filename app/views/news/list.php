<?php
// 资讯/地接列表：现代卡片 + 新闻行 + 分页
function news_list_url(array $r): string
{
    $pk = $r['section'] ?? ($r['parentid'] ?? '');
    return '/news?pkid=' . urlencode($pk) . '&id=' . (int)$r['id'];
}
$baseUrl = '/news?pkid=' . urlencode($pkid);
?>

<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span><span class="current"><?= e($title) ?></span>
</nav>

<section class="card" style="margin-top:18px;">
  <?php if (!$list): ?>
    <div class="empty">暂无内容。</div>
  <?php else: foreach ($list as $n): ?>
    <div class="news-row">
      <a class="news-title" href="<?= e(news_list_url($n)) ?>"><?= cut($n['title'], 140) ?></a>
      <span class="news-date"><?= e(substr((string)$n['date'], 0, 10)) ?></span>
    </div>
  <?php endforeach; require __DIR__ . '/../partials/pager.php'; endif; ?>
</section>
