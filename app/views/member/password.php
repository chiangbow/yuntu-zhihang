<?php
// 修改密码
?>

<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span><span class="current">修改密码</span>
</nav>

<div class="detail-layout" style="margin-top:18px;">
  <aside class="detail-side"><?php require __DIR__ . '/../partials/member_left.php'; ?></aside>
  <div class="detail-main">
    <section class="form-card">
      <?php if (!empty($done)): ?><div class="form-errors" style="background:#eef9ec;border-color:#c6e8bf;color:#2e7d32;"><?= e($done) ?></div><?php endif; ?>
      <?php if ($errors): ?><div class="form-errors"><?php foreach ($errors as $er): ?><div><?= e($er) ?></div><?php endforeach; ?></div><?php endif; ?>
      <form method="post" action="/member?act=password">
        <input type="hidden" name="do" value="password">
        <?= csrf_field() ?>
        <div class="form-grid" style="grid-template-columns:1fr;max-width:420px;">
          <div class="form-item">
            <label>旧密码</label>
            <input type="password" name="oldpassword">
          </div>
          <div class="form-item">
            <label>新密码</label>
            <input type="password" name="webpassword">
          </div>
          <div class="form-item">
            <label>确认密码</label>
            <input type="password" name="upassword">
            <span class="hint">新密码至少 6 位，两次输入保持一致</span>
          </div>
        </div>
        <div class="form-actions">
          <button type="submit" class="btn">修改密码</button>
        </div>
      </form>
    </section>
  </div>
</div>
