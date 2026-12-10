<?php
// 会员中心左侧导航
$active = $active ?? '';
$name = $me['ushowname'] ?? ($_SESSION['member_name'] ?? '');
?>
<div class="side-box">
  <div style="font-weight:700;color:var(--ink);font-size:16px;margin-bottom:6px;"><?= e($name) ?>，您好！</div>
</div>

<div class="side-box">
  <h4>个人资料管理</h4>
  <div class="side-nav">
    <a class="<?= $active === 'account' ? 'active' : '' ?>" href="/member?act=account">我的个人资料</a>
    <a class="<?= $active === 'myinfo' ? 'active' : '' ?>" href="/member?act=myinfo">修改个人资料</a>
    <a class="<?= $active === 'password' ? 'active' : '' ?>" href="/member?act=password">修改密码</a>
  </div>
</div>

<div class="side-box">
  <h4>个人订单管理</h4>
  <div class="side-nav">
    <a class="<?= $active === 'order' ? 'active' : '' ?>" href="/order?type=all">所有订单</a>
    <a class="<?= $active === 'order' ? 'active' : '' ?>" href="/order?type=line">旅游线路订单</a>
    <a class="<?= $active === 'order' ? 'active' : '' ?>" href="/order?type=qianzheng">签证订单</a>
  </div>
</div>

<div class="side-box">
  <h4>定制咨询</h4>
  <div class="side-nav">
    <a class="<?= in_array($active, ['custom', 'custom_view'], true) ? 'active' : '' ?>" href="/member?act=custom">我的定制咨询</a>
  </div>
</div>

<div class="side-box">
  <?php $msgUnread = !empty($me['id']) ? OrderMessage::unreadCount((int)$me['id']) : 0; ?>
  <h4>消息中心</h4>
  <div class="side-nav">
    <a class="<?= $active === 'messages' ? 'active' : '' ?>" href="/member?act=messages">我的消息
      <?php if ($msgUnread > 0): ?>
      <span style="display:inline-block;min-width:18px;padding:0 6px;margin-left:6px;border-radius:9px;background:#e5484d;color:#fff;font-size:12px;line-height:18px;text-align:center;vertical-align:middle;"><?= $msgUnread > 99 ? '99+' : (int)$msgUnread ?></span>
      <?php endif; ?>
    </a>
  </div>
</div>

<div class="side-box">
  <form method="post" action="/member?act=logout" onsubmit="return confirm('确定退出登录吗？');">
    <input type="hidden" name="do" value="logout">
    <?= csrf_field() ?>
    <button type="submit" class="btn btn-ghost" style="width:100%;">退出登录</button>
  </form>
</div>
