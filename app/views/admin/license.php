<?php
// $licError 字符串；$licOk 布尔
$configured = License::configured();
$valid = License::tokenValid();
$expire = License::expireDate();
$daysLeft = License::daysLeft();
$expired = License::expired();
?>
<div class="card" style="max-width:560px;">
  <h3 style="color:#3d5a80;margin-bottom:14px;">授权期限管理</h3>

  <?php if (!empty($licOk)): ?><div style="color:#1a7f37;margin-bottom:12px;">授权凭证已保存。</div><?php endif; ?>
  <?php if (!empty($licError)): ?><div class="err" style="color:#c00;margin-bottom:12px;"><?= e($licError) ?></div><?php endif; ?>

  <div class="form-row">
    <label>当前状态</label>
    <?php if (!$configured): ?>
      <span class="muted">未设置授权期限，长期有效。</span>
    <?php elseif (!$valid): ?>
      <span style="color:#c00;">授权凭证无效或已被改动，前台已暂停访问。</span>
    <?php elseif ($expired): ?>
      <span style="color:#c00;">授权已到期（截止 <?= e($expire) ?>），前台已暂停访问。</span>
    <?php else: ?>
      <span>授权有效期至 <?= e($expire) ?>，剩余 <?= (int)$daysLeft ?> 天。</span>
    <?php endif; ?>
  </div>

  <p class="muted" style="margin:16px 0;line-height:1.8;">
    授权凭证由本站部署者使用自有私钥、通过 <code>scripts/license_sign.php</code> 签发；本系统仅内置公钥验签。请先用 <code>scripts/license_genkey.php</code> 生成密钥对，把公钥写入 <code>app/config.local.php</code> 的 <code>license.public_key</code>，再将凭证粘贴到下方保存。凭证内的截止日期与站点标识经公钥验签，被改动后无法通过校验。
    内容留空并保存，即清除授权、恢复长期有效。此功能仅应急管理员可见，其他后台账号无法查看或修改。
  </p>

  <form method="post" action="/admin/">
    <input type="hidden" name="do" value="license_save">
    <?= csrf_field() ?>
    <div class="form-row">
      <label>授权凭证</label>
      <textarea name="license_token" rows="6" style="width:100%;font-family:monospace;font-size:13px;" placeholder="粘贴由本站私钥签发的授权凭证（JSON）"></textarea>
    </div>
    <button class="btn" type="submit">保存授权凭证</button>
  </form>
</div>
