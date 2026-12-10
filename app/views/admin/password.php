<?php
// $pwdError 字符串；$pwdOk 布尔
?>
<div class="card" style="max-width:420px;">
  <h3 style="color:#3d5a80;margin-bottom:14px;">修改后台密码</h3>
  <?php if (!empty($pwdError)): ?><div class="err" style="color:#c00;margin-bottom:12px;"><?= e($pwdError) ?></div><?php endif; ?>
  <?php if (!empty($pwdOk)): ?><div style="color:#1a7f37;margin-bottom:12px;">密码已更新，下次登录请使用新密码。</div><?php endif; ?>
  <form method="post" action="/admin/">
    <input type="hidden" name="do" value="admin_password">
    <?= csrf_field() ?>
    <div class="form-row"><label>原密码</label><input type="password" name="oldpass" autocomplete="current-password"></div>
    <div class="form-row"><label>新密码（至少 6 位）</label><input type="password" name="newpass" autocomplete="new-password"></div>
    <div class="form-row"><label>确认新密码</label><input type="password" name="newpass2" autocomplete="new-password"></div>
    <button class="btn" type="submit">保存新密码</button>
  </form>
</div>
