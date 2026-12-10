<?php
// 会员消息中心：聚合 order_message（订单确认 / 合同 / 支付 / 确认单等站内通知）
// 单条点击走 /member?act=read&id= 标记已读并跳订单详情；顶部可一键全部已读。
$messages = $messages ?? [];
$unread = (int)($unread ?? 0);

// 消息类型 → [中文标签, 文字色, 底色, 边框色]
$msgTypeMap = [
    'confirm'  => ['订单确认', '#d97706', '#fff5e8', '#f5d9a8'],
    'contract' => ['合同签署', '#7c3aed', '#f3efff', '#d9ccff'],
    'payment'  => ['支付通知', '#0c8575', '#e6f7f1', '#b7e6d8'],
    'voucher'  => ['确认单',   '#1d4ed8', '#eaf1ff', '#bcd0ff'],
    'system'   => ['系统通知', '#666666', '#f2f2f2', '#e5e5e5'],
    'admin'    => ['后台通知', '#0e7490', '#ecfeff', '#a5f3fc'],
    'custom'   => ['定制咨询', '#b45309', '#fef3c7', '#fcd34d'],
];
?>
<style>
.msg-toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px;}
.msg-toolbar .msg-tip{color:var(--text);font-size:13px;}
.msg-list{display:flex;flex-direction:column;gap:10px;}
.msg-item{display:flex;gap:12px;align-items:flex-start;padding:14px 16px;border:1px solid #e8e8e8;border-radius:var(--radius-sm);background:var(--card);text-decoration:none;color:inherit;transition:border-color .15s,background .15s;}
a.msg-item:hover{border-color:var(--orange);background:var(--orange-soft);}
.msg-item.unread{border-left:3px solid var(--orange);background:#fffaf5;}
.msg-dot{flex:0 0 auto;width:9px;height:9px;border-radius:50%;background:var(--orange);margin-top:7px;}
.msg-item.read .msg-dot{background:transparent;}
.msg-body{display:block;min-width:0;flex:1;}
.msg-title-row{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:4px;}
.msg-title{font-weight:600;color:var(--ink);font-size:14px;}
.msg-tag{display:inline-block;padding:1px 9px;border-radius:10px;font-size:12px;line-height:1.7;white-space:nowrap;}
.msg-time{margin-left:auto;color:#999;font-size:12px;white-space:nowrap;}
.msg-content{display:block;color:var(--text);font-size:13px;line-height:1.7;word-break:break-word;}
.msg-go{flex:0 0 auto;color:var(--orange);font-size:13px;align-self:center;white-space:nowrap;}
.msg-empty{padding:48px 0;text-align:center;color:#999;}
.msg-empty .msg-empty-ico{font-size:34px;margin-bottom:10px;}
</style>

<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span><span class="current">会员消息中心</span>
</nav>

<div class="detail-layout" style="margin-top:18px;">
  <aside class="detail-side"><?php require __DIR__ . '/../partials/member_left.php'; ?></aside>
  <div class="detail-main">
    <section class="card">
      <div class="section-head" style="margin-top:0;">
        <span class="section-title">我的消息</span>
      </div>

      <div class="msg-toolbar">
        <div class="msg-tip">共 <?= count($messages) ?> 条消息<?= $unread > 0 ? '，<b style="color:var(--orange);">' . $unread . ' 条未读</b>' : '，全部已读' ?></div>
        <?php if ($unread > 0): ?>
        <form method="post" action="/member?act=read_all" style="margin:0;" onsubmit="return confirm('确定将全部消息标记为已读吗？');">
          <input type="hidden" name="do" value="read_all">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-ghost" style="padding:6px 14px;font-size:13px;">全部标为已读</button>
        </form>
        <?php endif; ?>
      </div>

      <?php if (!$messages): ?>
        <div class="msg-empty">
          <div class="msg-empty-ico">🔔</div>
          暂无消息，订单确认、合同、支付与确认单进度会在这里通知您。
        </div>
      <?php else: ?>
      <div class="msg-list">
        <?php foreach ($messages as $m):
          $msgId = (int)($m['id'] ?? 0);
          $oid = (int)($m['order_id'] ?? 0);
          $isUnread = (int)($m['is_read'] ?? 0) === 0;
          $typeMeta = $msgTypeMap[(string)($m['type'] ?? 'system')] ?? $msgTypeMap['system'];
          // 点击：GET 标记已读；read 控制器按是否关联订单决定跳订单详情或回消息列表（含后台公告 order_id=0）
          $href = '/member?act=read&id=' . $msgId;
        ?>
        <a class="msg-item <?= $isUnread ? 'unread' : 'read' ?>" href="<?= e($href) ?>">
          <span class="msg-dot" title="<?= $isUnread ? '未读' : '已读' ?>"></span>
          <span class="msg-body">
            <span class="msg-title-row">
              <span class="msg-title"><?= e($m['title'] ?: '系统通知') ?></span>
              <span class="msg-tag" style="color:<?= $typeMeta[1] ?>;background:<?= $typeMeta[2] ?>;border:1px solid <?= $typeMeta[3] ?>;"><?= e($typeMeta[0]) ?></span>
              <span class="msg-time"><?= e($m['created_at'] ?? '') ?></span>
            </span>
            <span class="msg-content"><?= e($m['content'] ?? '') ?></span>
          </span>
          <?php $refType = (string)($m['ref_type'] ?? ''); ?>
          <?php if ($refType === 'custom' && (int)($m['ref_id'] ?? 0) > 0): ?>
            <span class="msg-go">查看进度 ›</span>
          <?php elseif ($oid > 0): ?>
            <span class="msg-go">查看订单 ›</span>
          <?php endif; ?>
        </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </section>
  </div>
</div>
