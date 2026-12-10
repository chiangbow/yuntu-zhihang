<?php
// 会员中心未登录态：左登录 / 右注册
$loginErrors = $loginErrors ?? $errors ?? [];
$registerErrors = $registerErrors ?? [];

// 验证码字段：登录/注册分场景（独立 session key），点击图片刷新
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
  <a href="/">首页</a><span class="sep">&gt;</span><span class="current">会员中心</span>
</nav>

<div class="home-cols" style="margin-top:18px;">
  <section class="form-card">
    <h3 style="margin-bottom:16px;">会员登录</h3>
    <?php if (!empty($resetOk)): ?><div class="form-errors" style="background:#eef9ec;border-color:#c6e8bf;color:#2e7d32;">密码已重置成功，请使用新密码登录。</div><?php endif; ?>
    <?php if ($loginErrors): ?><div class="form-errors"><?php foreach ($loginErrors as $er): ?><div><?= e($er) ?></div><?php endforeach; ?></div><?php endif; ?>
    <form method="post" action="/member">
      <input type="hidden" name="do" value="login">
      <input type="hidden" name="redirect" value="<?= e($redirect ?? '') ?>">
      <div class="form-grid" style="grid-template-columns:1fr;">
        <div class="form-item">
          <label><span class="req">*</span>用户名</label>
          <input maxlength="40" name="uinputname">
        </div>
        <div class="form-item">
          <label><span class="req">*</span>密码</label>
          <input type="password" maxlength="40" name="webpassword">
        </div>
        <div style="margin:-2px 0 2px;text-align:right;">
          <a href="/member?act=forgot" style="font-size:13px;color:var(--orange);text-decoration:none;">忘记密码？</a>
        </div>
        <?php if (Setting::enabled('member_captcha_enabled')): $captchaField('member_login'); endif; ?>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn">登 录</button>
      </div>
    </form>
  </section>

  <section class="form-card">
    <h3 style="margin-bottom:16px;">注册新会员</h3>
    <?php if (!empty($done)): ?><div class="form-errors" style="background:#eef9ec;border-color:#c6e8bf;color:#2e7d32;"><?= e($done) ?></div><?php endif; ?>
    <?php if ($registerErrors): ?><div class="form-errors"><?php foreach ($registerErrors as $er): ?><div><?= e($er) ?></div><?php endforeach; ?></div><?php endif; ?>
    <form method="post" action="/member">
      <input type="hidden" name="do" value="register">
      <input type="hidden" name="redirect" value="<?= e($redirect ?? '') ?>">
      <div class="form-grid">
        <div class="form-item">
          <label><span class="req">*</span>用户名</label>
          <input maxlength="40" name="uinputname">
        </div>
        <div class="form-item">
          <label><span class="req">*</span>密码</label>
          <input type="password" maxlength="40" name="webpassword">
          <span class="hint">由英文字母及阿拉伯数字组成，不少于6位</span>
        </div>
        <div class="form-item">
          <label><span class="req">*</span>确认密码</label>
          <input type="password" maxlength="40" name="upassword">
        </div>
        <div class="form-item">
          <label><span class="req">*</span>联系人姓名</label>
          <input maxlength="40" name="ushowname">
        </div>
        <div class="form-item">
          <label><span class="req">*</span>联系电话</label>
          <input maxlength="40" name="dianhua">
        </div>
        <div class="form-item">
          <label><span class="req">*</span>手机</label>
          <input maxlength="40" name="shouji">
          <span class="hint">联系电话和手机至少填写一项</span>
        </div>
        <div class="form-item">
          <label><span class="req">*</span>电子邮件</label>
          <input maxlength="40" name="youxiang">
        </div>
        <?php if (Setting::enabled('member_captcha_enabled')): $captchaField('member_register'); endif; ?>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn">注 册</button>
      </div>
    </form>
  </section>
</div>
<script>
// 点击验证码图片刷新（登录/注册共用事件委托）
document.addEventListener('click', function (e) {
  var img = e.target.closest ? e.target.closest('.js-captcha-img') : null;
  if (img && img.dataset.src) { img.src = img.dataset.src + '&t=' + Date.now(); }
});
</script>
