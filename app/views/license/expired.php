<?php
// 授权到期提示页：独立模板，不依赖前台公共头部/数据查询
$expire = License::expireDate();
?><!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>授权已到期</title>
<style>
  * { box-sizing: border-box; }
  html, body { height: 100%; }
  body {
    margin: 0; min-height: 100vh;
    font-family: "Microsoft YaHei", Arial, sans-serif;
    background: #000000; color: #ddd;
    display: flex; align-items: center; justify-content: center;
    padding: 24px;
  }
  .warn {
    max-width: 540px; width: 100%;
    background: #0a0a0a;
    border: 2px solid #2ecc71;
    border-radius: 10px;
    padding: 44px 32px;
    text-align: center;
    box-shadow: 0 0 28px rgba(46, 204, 113, .3), inset 0 0 18px rgba(46, 204, 113, .08);
  }
  .warn .icon { font-size: 34px; color: #ffd21f; margin-bottom: 12px; }
  .warn h1 {
    font-size: 22px; font-weight: 700; letter-spacing: 2px;
    color: #ff1f1f; margin: 0 0 16px;
  }
  .warn p { font-size: 15px; line-height: 1.9; color: #8fe3b0; margin: 0 0 18px; }
  .warn .contact { font-size: 14px; line-height: 1.8; color: #7ee2a8; margin: 0 0 18px; }
  .warn .tag {
    display: inline-block; margin-top: 4px;
    padding: 6px 16px; border: 1px solid #2ecc71; border-radius: 4px;
    background: rgba(46, 204, 113, .12);
    color: #7ee2a8; font-size: 14px;
  }
</style>
</head>
<body>
  <div class="warn">
    <div class="icon">&#9888;</div>
    <h1>使用授权已到期</h1>
    <p>本系统授权使用期限已届满，现已暂停服务。</p>
    <p class="contact">如需继续使用，请联系授权方办理续期。</p>
    <?php if ($expire): ?><span class="tag">授权截止日期：<?= e($expire) ?></span><?php endif; ?>
  </div>
</body>
</html>
