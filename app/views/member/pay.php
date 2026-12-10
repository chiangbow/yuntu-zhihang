<?php
// 会员收银台 / 支付结果（#270 Mock 支付闭环）。由 public/index.php 的 case 'pay' 渲染。
// $mode=cashier 时：$order / $payment(pending 流水) / $amount / $err
// $mode=success 时：$order / $lastPay(success 流水或 null)
$mode = $mode ?? 'cashier';
$mockEnabled = $mockEnabled ?? false;
$order = $order ?? [];
$amount = isset($amount) ? (float)$amount : (float)($order['total_amount'] ?: ($order['ordermoney'] ?? 0));
$orderName = (string)($order['ordername'] ?? '');
if ($orderName === '') {
    $orderName = (string)($order['tourtitle'] ?? '');
    if ($orderName === '') {
        $orderName = '#' . (int)($order['proid'] ?? 0);
    }
}
$isPaid = (($order['pay_status'] ?? 'unpaid') === 'paid');
?>
<style>
.pay-wrap{max-width:760px;margin:0 auto;}
.pay-order{background:#f6faf9;border:1px solid #e3efec;border-radius:10px;padding:18px 22px;margin-bottom:18px;}
.pay-order-row{display:flex;justify-content:space-between;gap:16px;padding:7px 0;font-size:14px;color:#444;}
.pay-order-row .k{color:#888;flex:0 0 96px;}
.pay-order-row .v{text-align:right;word-break:break-all;}
.pay-amount{font-size:34px;font-weight:700;color:#e4572e;line-height:1.1;}
.pay-amount small{font-size:15px;font-weight:400;color:#999;margin-right:2px;}
.pay-method{border:1.5px solid #0f9d8a;border-radius:10px;padding:18px 22px;display:flex;align-items:center;gap:16px;background:#f2fbfa;margin-bottom:20px;}
.pay-method-ico{width:46px;height:46px;border-radius:10px;background:#0f9d8a;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:15px;flex:0 0 46px;}
.pay-method-name{font-size:16px;font-weight:600;color:#222;}
.pay-method-desc{font-size:12.5px;color:#888;margin-top:3px;}
.pay-btn{display:inline-block;background:#0f9d8a;color:#fff !important;border:none;border-radius:8px;padding:13px 34px;font-size:16px;font-weight:600;cursor:pointer;text-decoration:none;}
.pay-btn:hover{background:#0c8575;}
.pay-btn.ghost{background:#fff;color:#0f9d8a !important;border:1px solid #0f9d8a;margin-left:12px;}
.pay-tip{font-size:12.5px;color:#999;margin-top:14px;line-height:1.8;}
.pay-err{background:#fdecea;border:1px solid #f5c6c0;color:#c0392b;border-radius:8px;padding:10px 14px;font-size:13.5px;margin-bottom:16px;}
.pay-ok{text-align:center;padding:26px 10px 18px;}
.pay-ok-ico{width:74px;height:74px;border-radius:50%;background:#0f9d8a;color:#fff;font-size:40px;line-height:74px;margin:0 auto 16px;font-weight:700;}
.pay-ok-title{font-size:23px;font-weight:700;color:#222;margin-bottom:8px;}
.pay-ok-sub{font-size:14px;color:#777;margin-bottom:20px;}
.pay-ok-box{background:#f6faf9;border:1px solid #e3efec;border-radius:10px;padding:16px 22px;max-width:460px;margin:0 auto 22px;text-align:left;}
.pay-ok-box .pay-order-row{padding:6px 0;}
</style>

<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span>
  <a href="/order">我的订单</a><span class="sep">&gt;</span>
  <span class="current"><?= $mode === 'success' ? '支付结果' : '收银台' ?></span>
</nav>

<div class="detail-layout" style="margin-top:18px;">
  <aside class="detail-side"><?php require __DIR__ . '/../partials/member_left.php'; ?></aside>
  <div class="detail-main">
    <section class="card">
      <div class="section-head" style="margin-top:0;">
        <span class="section-title"><?= $mode === 'success' ? '支付结果' : '订单收银台' ?></span>
      </div>

      <?php if ($mode === 'success'): ?>
        <?php if ($isPaid): ?>
        <div class="pay-wrap">
          <div class="pay-ok">
            <div class="pay-ok-ico">✓</div>
            <div class="pay-ok-title">支付成功</div>
            <div class="pay-ok-sub">我们将尽快为您确认订单，可在「我的订单」查看进度</div>
            <div class="pay-ok-box">
              <div class="pay-order-row"><span class="k">订单编号</span><span class="v"><?= e($order['ordernum'] ?? '') ?></span></div>
              <div class="pay-order-row"><span class="k">订单名称</span><span class="v"><?= e($orderName) ?></span></div>
              <div class="pay-order-row"><span class="k">支付金额</span><span class="v pay-amount" style="font-size:22px;"><small>¥</small><?= number_format((float)($order['paid_amount'] ?: $amount), 2) ?></span></div>
              <div class="pay-order-row"><span class="k">支付方式</span><span class="v"><?php
                $gwName = strtolower((string)($lastPay['gateway'] ?? ''));
                if ($gwName === 'mock' || $gwName === 'mock_refund') {
                    echo '模拟支付（Mock）';
                } elseif ($gwName !== '') {
                    echo e($gwName);
                } else {
                    echo '在线支付';
                }
              ?></span></div>
              <?php if (!empty($lastPay['trade_no'])): ?>
              <div class="pay-order-row"><span class="k">渠道流水号</span><span class="v"><?= e($lastPay['trade_no']) ?></span></div>
              <?php endif; ?>
              <?php if (!empty($lastPay['paid_at'])): ?>
              <div class="pay-order-row"><span class="k">支付时间</span><span class="v"><?= e($lastPay['paid_at']) ?></span></div>
              <?php endif; ?>
            </div>
            <a class="pay-btn" href="/order">查看我的订单</a>
            <a class="pay-btn ghost" href="/">返回首页</a>
          </div>
        </div>
        <?php else: ?>
        <div class="pay-wrap">
          <div class="pay-err">该订单尚未完成支付。如已扣款请稍后刷新，或重新发起支付。</div>
          <div class="pay-order">
            <div class="pay-order-row"><span class="k">订单编号</span><span class="v"><?= e($order['ordernum'] ?? '') ?></span></div>
            <div class="pay-order-row"><span class="k">订单名称</span><span class="v"><?= e($orderName) ?></span></div>
            <div class="pay-order-row"><span class="k">应付金额</span><span class="v pay-amount"><small>¥</small><?= number_format($amount, 2) ?></span></div>
          </div>
          <a class="pay-btn" href="/pay?order_id=<?= (int)($order['id'] ?? 0) ?>">前往收银台支付</a>
          <a class="pay-btn ghost" href="/order">返回订单列表</a>
        </div>
        <?php endif; ?>

      <?php else: ?>
        <div class="pay-wrap">
          <?php if (!empty($err)): ?>
          <div class="pay-err"><?= e($err) ?></div>
          <?php endif; ?>

          <div class="pay-order">
            <div class="pay-order-row"><span class="k">订单编号</span><span class="v"><?= e($order['ordernum'] ?? '') ?></span></div>
            <div class="pay-order-row"><span class="k">订单名称</span><span class="v"><?= e($orderName) ?></span></div>
            <div class="pay-order-row"><span class="k">下单时间</span><span class="v"><?= e($order['addtime'] ?? '') ?></span></div>
            <div class="pay-order-row"><span class="k">应付金额</span><span class="v pay-amount"><small>¥</small><?= number_format($amount, 2) ?></span></div>
          </div>

          <?php if ($mockEnabled): ?>
          <div class="pay-method">
            <div class="pay-method-ico">MOCK</div>
            <div>
              <div class="pay-method-name">模拟支付（本地演示）</div>
              <div class="pay-method-desc">演示环境专用，不会产生真实扣款；点击下方按钮即模拟网关支付成功并回调。</div>
            </div>
          </div>

          <form method="post" action="/pay?act=mock_pay">
            <?= csrf_field() ?>
            <input type="hidden" name="order_id" value="<?= (int)($order['id'] ?? 0) ?>">
            <input type="hidden" name="payment_no" value="<?= e($payment['payment_no'] ?? '') ?>">
            <button type="submit" class="pay-btn" onclick="return confirm('确认支付 ¥<?= number_format($amount, 2) ?>（模拟）？');">
              确认支付 ¥<?= number_format($amount, 2) ?>（模拟）
            </button>
            <a class="pay-btn ghost" href="/order">取消并返回</a>
          </form>

          <div class="pay-tip">
            1. 本收银台仅支持支付本人名下订单，支付金额以订单系统核算为准。<br>
            2. 支付成功后订单支付状态更新为「已支付」，后台将尽快发出确认单，确认单发出后订单进入「待出行」。<br>
            3. 正式上线后此处将替换为支付宝 / 微信扫码支付，当前为本地模拟闭环。
          </div>
          <?php else: ?>
          <div class="pay-method" style="border-color:#e3e3e3;background:#fafafa;">
            <div class="pay-method-ico" style="background:#9aa5a2;">!</div>
            <div>
              <div class="pay-method-name">在线支付通道暂未开通</div>
              <div class="pay-method-desc">当前环境未启用在线支付（含模拟支付）。如需付款，请联系客服或按线下方式办理。</div>
            </div>
          </div>
          <div class="pay-tip">
            1. 本收银台仅支持支付本人名下订单，支付金额以订单系统核算为准。<br>
            2. 支付成功后订单支付状态更新为「已支付」，后台将尽快发出确认单，确认单发出后订单进入「待出行」。
          </div>
          <a class="pay-btn" href="/order">返回我的订单</a>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </section>
  </div>
</div>
