<?php
// 资讯详情：标题卡片 + 富文本正文
?>
<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span>
  <a href="/news?pkid=<?= e($pkid) ?>"><?= e(News::sectionName($pkid)) ?></a>
</nav>

<?php if (!$row): ?>
  <section class="card empty" style="margin-top:18px;">资讯不存在或已删除。</section>
<?php else: ?>
<section class="detail-hero" style="margin-top:18px;">
  <h1><?= e($row['title']) ?></h1>
  <div class="hero-meta">
    <span>发布时间：<b><?= e($row['newsdate']) ?></b></span>
    <span>来源：<b><?= e($row['source'] ?: '本站') ?></b></span>
  </div>
</section>
<section class="detail-section rich-text">
  <?php if (!empty($row['pages'])): foreach ($row['pages'] as $p): ?><?= clean_old_html((string)$p) ?><?php endforeach; else: ?>
    <p>暂无正文。</p>
  <?php endif; ?>
</section>
<?php endif; ?>
