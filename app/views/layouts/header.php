<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php $site = Setting::siteAll(); ?>
<title><?= e($site['name']) ?><?= trim($site['title_suffix']) !== '' ? '-' . e($site['title_suffix']) : '' ?></title>
<meta name="description" content="<?= e($site['description']) ?>"/>
<?php if (trim($site['keywords']) !== ''): ?><meta name="keywords" content="<?= e($site['keywords']) ?>"/><?php endif; ?>
<?php $faviconHref = trim((string)($site['favicon'] ?? '')) !== '' ? $site['favicon'] : ($site['logo'] ?? ''); ?>
<?php if (trim((string)$faviconHref) !== ''): ?><link rel="icon" href="<?= e(asset_url($faviconHref)) ?>"/><?php endif; ?>
<link rel="stylesheet" type="text/css" href="/css/front.css?v=20261207a">
<?= Setting::frontThemeCss($site['front_theme'] ?? 'blue') ?>
<script src="/js/imgjs/jquery-1.4a2.min.js" type="text/javascript"></script>
<script src="/js/imgjs/jquery.KinSlideshow-1.2.1.min.js" type="text/javascript"></script>
</head>
<body id="pagetop">
<header class="site-header">
  <div class="container header-tools-bar">
    <div class="header-tools">
      <a href="#" onclick="return fzSetHome(this);">设为首页</a>
      <span class="tools-sep">|</span>
      <a href="#" onclick="return fzAddFav(this);">加入收藏</a>
    </div>
  </div>
  <div class="container header-top">
    <a class="brand" href="/">
      <img src="<?= e(asset_url($site['logo'])) ?>" alt="<?= e($site['name']) ?>">
      <span class="brand-slogan">
        <span class="brand-name"><?= e($site['name']) ?></span>
        <span class="brand-sub"><?= e($site['slogan']) ?></span>
      </span>
    </a>
    <form class="header-search" method="get" action="/list">
      <input type="text" name="mudidi" placeholder="输入目的地 / 线路关键词" aria-label="搜索线路">
      <button type="submit" class="header-search-btn">搜索</button>
    </form>
    <div class="header-contact">
      <span class="hc-ico-wrap">
        <span class="hc-ico" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
        </span>
        <span class="hc-label">服务热线</span>
      </span>
      <span class="hc-nums">
        <span class="hc-num"><?= e($site['phone1']) ?></span>
        <?php if (trim((string)$site['phone2']) !== ''): ?><span class="hc-num"><?= e($site['phone2']) ?></span><?php endif; ?>
      </span>
    </div>
    <button class="nav-toggle" id="navToggle" aria-label="打开菜单"><span></span><span></span><span></span></button>
  </div>
  <nav class="main-nav" id="mainNav">
    <div class="container nav-inner">
      <ul>
        <li><a href="/" class="<?= ($active ?? '') === 'home' ? 'active' : '' ?>">首页</a></li>
        <?php foreach ($menus as $m):
            $route = $m['route'] ?? '';
            $mPkid = (string)($m['pkid'] ?? '');
            if ($mPkid === 'CK07') {
                $url = '/member'; // 会员中心是功能入口，不走 /page 单页路由
            } else {
                $url = match ($route) {
                    // 线路类栏目（国际/国内/周边/签证等）统一进入携程式筛选结果页 /list
                    'tour'   => '/list?pkid=' . urlencode($mPkid),
                    'news'   => '/news?pkid=' . urlencode($mPkid),
                    'page'   => '/page?pkid=' . urlencode($mPkid),
                    'custom' => '/custom',
                    default  => '/',
                };
            }
            $cls = ($active ?? '') === $mPkid ? 'active' : '';
        ?>
        <li><a href="<?= e($url) ?>" class="<?= e($cls) ?>"><?= e($m['cname']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </nav>
</header>

<main class="container">
