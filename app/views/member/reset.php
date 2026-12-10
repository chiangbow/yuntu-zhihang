<?php
// 前台会员重置密码（token 有效时显示新密码表单）
?>
<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span><span class="current">设置新密码</span>
</nav>

<div style="max-width:520px;margin:18px auto 0;">
  <section class="form-card">
    <h3 style="margin-bottom:16px;">设置新密码</h3>

    <?php if (!empty($errors)): ?>
      <div class="form-errors"><?php foreach ($errors as $er): ?><div><?= e($er) ?></div><?php endforeach; ?></div>
    <?php endif; ?>

    <?php if (!empty($valid)): ?>
      <form method="post" action="/member?act=reset">
        <input type="hidden" name="do" value="reset">
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <div class="form-grid" style="grid-template-columns:1fr;">
          <div class="form-item">
            <label><span class="req">*</span>新密码</label>
            <input type="password" name="webpassword" autocomplete="new-password" placeholder="至少 6 位">
          </div>
          <div class="form-item">
            <label><span class="req">*</span>确认新密码</label>
            <input type="password" name="upassword" autocomplete="new-password" placeholder="再次输入新密码">
            <span class="hint">新密码至少 6 位，两次输入保持一致</span>
          </div>
        </div>
        <div class="form-actions">
          <button type="submit" class="btn">重置密码</button>
        </div>
      </form>
    <?php else: ?>
      <div class="form-errors">重置链接无效或已过期，请重新申请找回密码。</div>
      <div class="form-actions">
        <a class="btn" href="/member?act=forgot">重新申请</a>
        <a class="btn btn-ghost" href="/member">返回登录</a>
      </div>
    <?php endif; ?>
  </section>
</div>
