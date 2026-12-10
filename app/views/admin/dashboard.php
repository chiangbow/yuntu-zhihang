<?php
$pdo = DB::pdo();
$stats = [
    '线路总数' => (int)$pdo->query("SELECT COUNT(*) FROM pro_data")->fetchColumn(),
    '资讯总数' => (int)$pdo->query("SELECT COUNT(*) FROM news_data")->fetchColumn(),
    '订单总数' => (int)$pdo->query("SELECT COUNT(*) FROM web_order")->fetchColumn(),
    '轮播图片' => (int)$pdo->query("SELECT COUNT(*) FROM flash_img")->fetchColumn(),
];
?>
<div class="stat">
  <?php foreach ($stats as $label => $n): ?>
  <div class="box"><div class="num"><?= $n ?></div><div class="muted"><?= e($label) ?></div></div>
  <?php endforeach; ?>
</div>
<div class="card">
  <h3 style="color:#3d5a80;margin-bottom:10px;">欢迎使用后台</h3>
  <p class="muted">左侧菜单可管理线路、资讯、订单与首页轮播。当前为本地开发环境，数据来自老站 Access 库迁移。</p>
</div>
