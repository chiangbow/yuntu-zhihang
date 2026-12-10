<?php
// 订单列表：所有订单 / 线路订单 / 签证订单（#270 起增加金额、支付状态与收银台入口）
// 2026-12-07 改为卡片式：订单名称单行省略（hover 显示全名），左主右操作，对齐后台订单管理卡片布局
?>
<style>
.pay-badge{display:inline-block;padding:2px 10px;border-radius:12px;font-size:12px;line-height:1.7;white-space:nowrap;}
.pay-badge.ok{background:#e6f7f1;color:#0c8575;border:1px solid #b7e6d8;}
.pay-badge.wait{background:#fff5e8;color:#d97706;border:1px solid #f5d9a8;}
.pay-badge.mute{background:#f2f2f2;color:#999;border:1px solid #e5e5e5;}
/* 会员订单卡片列表 */
.mo-list{display:flex;flex-direction:column;gap:12px;margin-top:6px;}
.mo-card{display:flex;justify-content:space-between;align-items:flex-start;gap:18px;padding:15px 18px;border:1px solid #e8eeec;border-radius:10px;background:#fff;transition:border-color .15s,box-shadow .15s;}
.mo-card:hover{border-color:#cfe6e0;box-shadow:0 4px 16px rgba(15,157,138,.10);}
.mo-main{flex:1 1 auto;min-width:0;}
.mo-title-row{display:flex;align-items:center;gap:8px;flex-wrap:nowrap;}
.mo-name{flex:1 1 auto;min-width:0;font-size:15px;font-weight:700;color:#1f2d3d;text-decoration:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.mo-name:hover{color:#0f9d8a;}
.mo-type,.mo-st{flex:0 0 auto;font-size:12px;line-height:1.7;padding:1px 10px;border-radius:11px;white-space:nowrap;}
.mo-type.line{background:#e6f4ff;color:#0958d9;border:1px solid #91caff;}
.mo-type.visa{background:#fff5e8;color:#b25e09;border:1px solid #f5d9a8;}
.mo-st-warn{background:#fff5e8;color:#b25e09;border:1px solid #f5d9a8;}
.mo-st-info{background:#e6f4ff;color:#0958d9;border:1px solid #91caff;}
.mo-st-ok{background:#e6f7f1;color:#0c8575;border:1px solid #b7e6d8;}
.mo-st-mute{background:#f2f2f2;color:#888;border:1px solid #e5e5e5;}
.mo-meta{margin-top:8px;display:flex;flex-wrap:wrap;gap:6px 18px;font-size:12.5px;color:#98a2b3;}
.mo-meta .mo-no{font-family:Consolas,Menlo,monospace;}
.mo-right{flex:0 0 auto;display:flex;flex-direction:column;align-items:flex-end;gap:8px;min-width:188px;}
.mo-amount{font-size:19px;font-weight:800;color:#e4572e;white-space:nowrap;line-height:1.2;}
.mo-amount.pending{font-size:13px;font-weight:600;color:#b25e09;}
.mo-pay{display:flex;justify-content:flex-end;}
.mo-actions{display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end;}
.mo-btn{display:inline-block;padding:6px 16px;border-radius:7px;font-size:13px;font-weight:600;text-decoration:none;white-space:nowrap;border:1px solid #0f9d8a;cursor:pointer;line-height:1.4;}
.mo-btn.ghost{background:#fff;color:#0f9d8a;}
.mo-btn.ghost:hover{background:#f0faf8;}
.mo-btn.primary{background:#0f9d8a;color:#fff;}
.mo-btn.primary:hover{background:#0c8575;}
.mo-muted{color:#bbb;font-size:13px;white-space:nowrap;align-self:center;}
@media (max-width:760px){
  .mo-card{flex-direction:column;gap:12px;}
  .mo-right{width:100%;min-width:0;flex-direction:row;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;}
  .mo-actions{justify-content:flex-start;}
  .mo-title-row{flex-wrap:wrap;}
  .mo-name{flex-basis:100%;}
}
</style>

<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span><span class="current">我的订单</span>
</nav>

<div class="detail-layout" style="margin-top:18px;">
  <aside class="detail-side"><?php require __DIR__ . '/../partials/member_left.php'; ?></aside>
  <div class="detail-main">
    <section class="card">
      <div class="section-head" style="margin-top:0;">
        <span class="section-title">订单列表</span>
      </div>
      <?php if (!$orders): ?>
        <div class="empty">对不起，没有找到您要的记录</div>
      <?php else: ?>
      <div class="mo-list">
        <?php foreach ($orders as $i => $o):
          $oid = (int)($o['id'] ?? 0);
          $amt = (float)($o['total_amount'] ?? 0);
          if ($amt <= 0) { $amt = (float)($o['ordermoney'] ?? 0); }
          $isPaid = (($o['pay_status'] ?? 'unpaid') === 'paid');
          $bizStatus = (string)($o['orderstatus'] ?? '');
          $terminal = in_array($bizStatus, ['已取消', '已完成', '完成'], true);
          $orderName = $o['ordername'] ?: ($o['tourtitle'] ?: ('#' . $o['proid']));
          $sm = Order::statusMeta()[$bizStatus] ?? ['label' => ($bizStatus !== '' ? $bizStatus : '待确认'), 'tone' => 'mute'];
          $isVisa = (($o['ordertype'] ?? '') === 'visa');
          $payStatus = (string)($o['pay_status'] ?? 'unpaid');
        ?>
        <div class="mo-card">
          <div class="mo-main">
            <div class="mo-title-row">
              <a class="mo-name" href="/order?act=detail&id=<?= $oid ?>" title="<?= e($orderName) ?>"><?= e($orderName) ?></a>
              <span class="mo-type <?= $isVisa ? 'visa' : 'line' ?>"><?= e(Order::typeLabel($o['ordertype'])) ?></span>
              <span class="mo-st mo-st-<?= e($sm['tone']) ?>"><?= e($sm['label']) ?></span>
            </div>
            <div class="mo-meta">
              <span class="mo-no">订单号：<?= e($o['ordernum']) ?></span>
              <span>下单时间：<?= e($o['addtime']) ?></span>
              <span>#<?= $oid ?></span>
            </div>
          </div>
          <div class="mo-right">
            <div class="mo-amount<?= $amt <= 0 ? ' pending' : '' ?>"><?= $amt > 0 ? '¥' . number_format($amt, 2) : '金额待确认' ?></div>
            <div class="mo-pay">
              <?php if ($payStatus === 'refunded'): ?>
                <span class="pay-badge mute">已退款</span>
              <?php elseif ($isPaid): ?>
                <span class="pay-badge ok">已支付</span>
              <?php elseif ($terminal): ?>
                <span class="pay-badge mute">未支付</span>
              <?php else: ?>
                <span class="pay-badge wait">待支付</span>
              <?php endif; ?>
            </div>
            <div class="mo-actions">
              <a class="mo-btn ghost" href="/order?act=detail&id=<?= $oid ?>">订单详情</a>
              <?php if (!$isVisa && (int)($o['proid'] ?? 0) > 0 && !empty($o['tourtitle'])): ?>
                <a class="mo-btn ghost" href="/book?id=<?= (int)$o['proid'] ?>">再次预订</a>
              <?php endif; ?>
              <?php if ($isPaid): ?>
                <a class="mo-btn ghost" href="/pay?act=success&order_id=<?= $oid ?>">支付详情</a>
              <?php elseif ($payStatus === 'refunded'): ?>
                <span class="mo-muted">已退款</span>
              <?php elseif (!$terminal && $amt > 0 && (!Order::strictFlow($o) || $bizStatus === '已签约')): ?>
                <a class="mo-btn primary" href="/pay?order_id=<?= $oid ?>">去支付</a>
              <?php endif; ?>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </section>
  </div>
</div>
