<?php
// 前台会员找回密码（A：邮箱重置链接；C：客服人工兜底说明）
$site = $site ?? [];
$old = $old ?? [];
$captchaField = function (string $scene) {
    $base = '/member?act=captcha&scene=' . $scene;
    echo '<div class="form-item full">';
    echo '<label><span class="req">*</span>验证码</label>';
    echo '<div style="display:flex;gap:10px;align-items:center;">';
    echo '<input maxlength="4" name="captcha" autocomplete="off" placeholder="不区分大小写" style="flex:1 1 auto;min-width:0;height:44px;box-sizing:border-box;">';
    echo '<img class="js-captcha-img" data-src="' . e($base) . '" src="' . e($base . '&t=' . time()) . '" alt="验证码" title="点击刷新" style="height:44px;flex:0 0 auto;border:1px solid #d9dee5;border-radius:4px;cursor:pointer;background:#f5f8fb;">';
    echo '</div></div>';
};
?>
<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span><span class="current">找回密码</span>
</nav>

<div style="max-width:520px;margin:18px auto 0;">
  <section class="form-card">
    <h3 style="margin-bottom:16px;">找回密码</h3>

    <?php if (!empty($done)): ?>
      <div class="form-errors" style="background:#eef9ec;border-color:#c6e8bf;color:#2e7d32;"><?= e($done) ?></div>
    <?php endif; ?>
    <?php if (!empty($devUrl)): ?>
      <div class="form-errors" style="background:#fff7e6;border-color:#ffd591;color:#b25e09;word-break:break-all;line-height:1.7;">
        本地调试模式（未配置 SMTP，重置链接仅本机可见，30 分钟内有效）：<br>
        <a href="<?= e($devUrl) ?>" style="color:#b25e09;"><?= e($devUrl) ?></a>
      </div>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
      <div class="form-errors"><?php foreach ($errors as $er): ?><div><?= e($er) ?></div><?php endforeach; ?></div>
    <?php endif; ?>

    <form method="post" action="/member?act=forgot">
      <input type="hidden" name="do" value="forgot">
      <div class="form-grid" style="grid-template-columns:1fr;">
        <div class="form-item">
          <label><span class="req">*</span>用户名</label>
          <input maxlength="40" name="uinputname" autocomplete="username" placeholder="请输入会员登录账号" value="<?= e((string)($old['uinputname'] ?? '')) ?>">
        </div>
        <div class="form-item">
          <label><span class="req">*</span>注册邮箱</label>
          <input type="email" maxlength="100" name="email" autocomplete="email" placeholder="注册时填写的邮箱" value="<?= e((string)($old['email'] ?? '')) ?>">
        </div>
        <?php if (Setting::enabled('member_captcha_enabled')): $captchaField('member_forgot'); endif; ?>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn">发送重置链接</button>
        <a class="btn btn-ghost" href="/member">返回登录</a>
      </div>
    </form>

    <div class="hint" style="margin-top:18px;line-height:1.9;">
      若收不到邮件、邮箱已更换或账号未绑定邮箱，请联系客服核实身份后，由管理员在后台重置密码：<br>
      <?php if (!empty($site['phone1'])): ?>客服电话：<b><?= e($site['phone1']) ?></b><?php endif; ?>
      <?php if (!empty($site['email'])): ?><?php if (!empty($site['phone1'])): ?>　<?php endif; ?>客服邮箱：<b><?= e($site['email']) ?></b><?php endif; ?>
      <?php if (!empty($site['wechat'])): ?><?php if (!empty($site['phone1']) || !empty($site['email'])): ?>　<?php endif; ?>客服微信：<b><?= e($site['wechat']) ?></b><?php endif; ?>
      <?php if (!empty($site['worktime'])): ?><br>服务时间：<?= e($site['worktime']) ?><?php endif; ?>
    </div>
  </section>
</div>

<script>
// 点击验证码图片刷新（事件委托）
document.addEventListener('click', function (e) {
  var img = e.target.closest ? e.target.closest('.js-captcha-img') : null;
  if (img && img.dataset.src) { img.src = img.dataset.src + '&t=' + Date.now(); }
});
</script>
