<?php
// 公司介绍：左侧子导航 + 右侧正文
$subs = array_values(array_filter($introMenu ?? [], function ($m) {
    if (($m['parentid'] ?? '') !== 'CK05') return false;
    $sec = Section::find($m['pkid'] ?? '');
    return $sec ? (int)$sec['visible'] === 1 : true;
}));
$active = $intro ?? null;
$activePkid = $active['pkid'] ?? '';
$title = $active['cname'] ?? '';
$body  = !empty($active['newcontent']) ? clean_old_html((string)$active['newcontent']) : '<p>暂无内容。</p>';
?>

<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span><span class="current">公司介绍</span>
</nav>

<div class="detail-layout" style="margin-top:18px;">
  <aside class="detail-side">
    <div class="side-box">
      <h4>公司介绍</h4>
      <div class="side-nav">
        <?php foreach ($subs as $s): ?>
        <a class="<?= $s['pkid'] === $activePkid ? 'active' : '' ?>" href="/page?pkid=<?= e($s['pkid']) ?>"><?= e($s['cname']) ?></a>
        <?php endforeach; ?>
      </div>
    </div>
  </aside>

  <div class="detail-main">
    <section class="detail-section">
      <h3><?= e($title) ?></h3>
      <div class="rich-text"><?= $body ?></div>
    </section>
  </div>
</div>
