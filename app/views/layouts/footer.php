</main>

<div class="side-float">
  <?php $site = Setting::siteAll(); ?>
  <a class="sf-item" href="#pagetop" title="回到页首">
    <span class="sf-ico">↑</span><span class="sf-txt">页首</span>
  </a>
  <div class="sf-item sf-phone">
    <span class="sf-ico">☎</span><span class="sf-txt">电话</span>
    <div class="sf-pop">
      <div class="sf-pop-title">服务热线</div>
      <div class="sf-pop-num"><?= e($site['phone1']) ?></div>
      <?php if (trim((string)$site['phone2']) !== ''): ?><div class="sf-pop-num"><?= e($site['phone2']) ?></div><?php endif; ?>
    </div>
  </div>
  <div class="sf-item sf-wechat">
    <span class="sf-ico">▤</span><span class="sf-txt">公众号</span>
    <div class="sf-pop">
      <div class="sf-pop-title">微信公众号</div>
      <?php if (trim((string)$site['qrcode_wechat']) !== ''): ?>
        <img class="sf-qr" src="<?= e(asset_url($site['qrcode_wechat'])) ?>" alt="公众号二维码">
      <?php else: ?>
        <div class="sf-pop-tip">扫码关注我们</div>
      <?php endif; ?>
    </div>
  </div>
  <div class="sf-item sf-douyin">
    <span class="sf-ico">♪</span><span class="sf-txt">抖音</span>
    <div class="sf-pop">
      <div class="sf-pop-title">抖音号</div>
      <?php if (trim((string)$site['qrcode_douyin']) !== ''): ?>
        <img class="sf-qr" src="<?= e(asset_url($site['qrcode_douyin'])) ?>" alt="抖音二维码">
      <?php else: ?>
        <div class="sf-pop-tip">搜索关注我们</div>
      <?php endif; ?>
    </div>
  </div>
  <div class="sf-item sf-red">
    <span class="sf-ico">✎</span><span class="sf-txt">小红书</span>
    <div class="sf-pop">
      <div class="sf-pop-title">小红书号</div>
      <?php if (trim((string)$site['qrcode_xhs']) !== ''): ?>
        <img class="sf-qr" src="<?= e(asset_url($site['qrcode_xhs'])) ?>" alt="小红书二维码">
      <?php else: ?>
        <div class="sf-pop-tip">搜索关注我们</div>
      <?php endif; ?>
    </div>
  </div>
  <button type="button" class="sf-item sf-bottom" id="sfToBottom">
    <span class="sf-ico">↓</span><span class="sf-txt">页尾</span>
  </button>
</div>

<footer class="site-footer">
  <?php
    $ftIntro  = trim((string)($site['footer_intro'] ?? ''));
    if ($ftIntro === '') { $ftIntro = trim((string)($site['description'] ?? '')); }
    $ftQr     = trim((string)($site['qrcode_service'] ?? ''));
    $ftPhone  = trim((string)($site['phone1'] ?? ''));
    $ftPhone2 = trim((string)($site['phone2'] ?? ''));
    $ftPermit = trim((string)($site['permit_no'] ?? ''));
    $ftAddr   = trim((string)($site['address'] ?? ''));
    $ftFax    = trim((string)($site['fax'] ?? ''));
  ?>
  <style>
    /* 覆盖 front.css 中 .footer-inner{padding:28px 0} 对 .container 左右内边距的覆盖，保证页脚左右留白 */
    /* 与顶部主导航 .main-nav/.nav-inner 同宽（1080）、同左右内边距（16），整体居中对齐 */
    .site-footer .footer-inner{max-width:1080px;box-sizing:border-box;padding:20px 16px 14px;}
    /* 前两列等宽，第三列二维码按内容紧凑宽度（auto），不拉伸占 1/3 */
    .ft-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr) auto;gap:40px;align-items:start;text-align:left;}
    .ft-grid.no-qr{grid-template-columns:repeat(2,minmax(0,1fr));}
    /* 中栏“联系我们”相对当前位置额外右移（桌面三列生效；窄屏堆叠归零） */
    .ft-contact{margin-left:60px;}
    .ft-col-title{font-size:17px;font-weight:700;color:#fff;margin:0 0 14px;}
    .ft-intro{font-size:13px;line-height:1.95;color:#c8cdd6;margin:0;white-space:pre-line;word-break:break-word;}
    .ft-contact-line{font-size:13px;line-height:2;color:#c8cdd6;}
    .ft-label{color:#9aa1ad;margin-right:6px;}
    .ft-phone-row{display:flex;align-items:baseline;gap:8px;flex-wrap:wrap;line-height:1.3;margin-bottom:2px;}
    .ft-phone-big{font-size:26px;font-weight:800;color:#ffb27a;letter-spacing:.5px;line-height:1.3;white-space:nowrap;}
    .ft-label-gap{visibility:hidden;}
    .ft-qr{text-align:center;}
    .ft-qr-title{font-size:17px;font-weight:700;color:#fff;margin:0 0 14px;}
    /* 二维码去掉外层白底卡片/内边距/圆角，直接显示图片并缩小；contain 避免裁切码面 */
    .ft-qr-img{width:112px;height:auto;display:block;margin:0 auto;background:transparent;padding:0;border:0;border-radius:0;object-fit:contain;}
    .ft-qr-tip{font-size:12px;color:#9aa1ad;margin-top:8px;}
    .ft-bottom{border-top:1px solid rgba(255,255,255,.12);margin-top:14px;padding-top:8px;text-align:center;font-size:13px;color:#9aa1ad;line-height:1.9;}
    .ft-bottom a{color:#9aa1ad;}
    @media (max-width:900px){.ft-grid,.ft-grid.no-qr{grid-template-columns:1fr;gap:24px;}.ft-qr{text-align:left;}.ft-qr-img{margin:0;}.site-footer .footer-inner{padding:16px 20px 12px;}.ft-phone-big{font-size:22px;}.ft-contact{margin-left:0;}}
  </style>
  <div class="container footer-inner">
    <div class="ft-grid<?= $ftQr !== '' ? '' : ' no-qr' ?>">
      <div class="ft-col ft-about">
        <div class="ft-col-title"><?= e($site['name'] ?? '') ?></div>
        <?php if ($ftIntro !== ''): ?><p class="ft-intro"><?= e($ftIntro) ?></p><?php endif; ?>
      </div>
      <div class="ft-col ft-contact">
        <div class="ft-col-title">联系我们</div>
        <?php if ($ftPermit !== ''): ?><div class="ft-contact-line"><?= e($ftPermit) ?></div><?php endif; ?>
        <?php if ($ftAddr !== ''): ?><div class="ft-contact-line"><span class="ft-label">地址：</span><?= e($ftAddr) ?></div><?php endif; ?>
        <?php if ($ftPhone !== ''): ?>
        <div class="ft-contact-line ft-phone-row"><span class="ft-label">服务热线：</span><span class="ft-phone-big"><?= e($ftPhone) ?></span></div>
        <?php endif; ?>
        <?php if ($ftPhone2 !== ''): ?>
        <div class="ft-contact-line ft-phone-row"><span class="ft-label ft-label-gap" aria-hidden="true">服务热线：</span><span class="ft-phone-big"><?= e($ftPhone2) ?></span></div>
        <?php endif; ?>
        <?php if ($ftFax !== ''): ?><div class="ft-contact-line"><span class="ft-label">传真：</span><?= e($ftFax) ?></div><?php endif; ?>
      </div>
      <?php if ($ftQr !== ''): ?>
      <div class="ft-col ft-qr">
        <div class="ft-qr-title">在线咨询请扫一扫</div>
        <img class="ft-qr-img" src="<?= e(asset_url($ftQr)) ?>" alt="客服微信二维码">
        <div class="ft-qr-tip">微信扫码咨询客服</div>
      </div>
      <?php endif; ?>
    </div>
    <div class="ft-bottom">
      <?= e($site['copyright'] ?? '') ?>
      <?php if (trim((string)($site['icp'] ?? '')) !== ''): ?>　<a href="https://beian.miit.gov.cn/" target="_blank" rel="noopener"><?= e($site['icp']) ?></a><?php endif; ?>
    </div>
  </div>
</footer>

<script src="/assets/js/banner.js"></script>
<script src="/assets/js/hero-carousel.js?v=20261129q"></script>
<script>
(function () {
  var t = document.getElementById('navToggle'), n = document.getElementById('mainNav');
  if (t && n) t.addEventListener('click', function () { n.classList.toggle('open'); });
  var b = document.getElementById('sfToBottom');
  if (b) b.addEventListener('click', function () {
    window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' });
  });
})();
function fzSetHome(link) {
  try {
    if (document.body.style.behavior) {
      document.body.style.behavior = 'url(#default#homepage)';
      document.body.setHomePage(location.href);
    } else { alert('请在浏览器菜单中手动将本站设为首页'); }
  } catch (e) { alert('请在浏览器菜单中手动将本站设为首页'); }
  return false;
}
function fzAddFav(link) {
  try {
    if (window.external && window.external.addFavorite) {
      window.external.addFavorite(location.href, document.title);
    } else { alert('请按 Ctrl+D 将本站加入收藏'); }
  } catch (e) { alert('请按 Ctrl+D 将本站加入收藏'); }
  return false;
}
</script>
</body>
</html>
