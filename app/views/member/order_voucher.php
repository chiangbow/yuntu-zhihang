<?php
// 订单正式确认单页（#291）：展示后台管理员发出的确认单（文字正文 + 可选 Word/PDF 附件），支持打印 / 下载
// 由 public/index.php 的 case 'order' act=voucher 渲染；后台尚未发出时显示空状态
$order = $order ?? [];
$travelers = $travelers ?? [];
$payments = $payments ?? [];
$contracts = $contracts ?? [];
$schedule = $schedule ?? null;
$voucher = $voucher ?? null;

$oid = (int)($order['id'] ?? 0);
$orderNum = (string)($order['ordernum'] ?? '');
$orderName = (string)($order['ordername'] ?? '');
if ($orderName === '') { $orderName = (string)($order['tourtitle'] ?? ''); }
if ($orderName === '') { $orderName = '#' . (int)($order['proid'] ?? 0); }
$bizStatus = (string)($order['orderstatus'] ?? '');
$payStatus = (string)($order['pay_status'] ?? 'unpaid');
$isPaid = $payStatus === 'paid';
$amount = (float)($order['total_amount'] ?? 0);
if ($amount <= 0) { $amount = (float)($order['ordermoney'] ?? 0); }
$paidAmount = (float)($order['paid_amount'] ?? 0);

$adultSub = (float)($order['adult_count'] ?? 0) * (float)($order['adult_price'] ?? 0);
$childSub = (float)($order['child_count'] ?? 0) * (float)($order['child_price'] ?? 0);
$roomSub  = (float)($order['room_count'] ?? 0) * (float)($order['single_room_diff'] ?? 0);
$insSub   = (float)($order['insurance_count'] ?? 0) * (float)($order['insurance_price'] ?? 0);
$totalShow = ($order['total_amount'] !== '' && $order['total_amount'] !== null) ? $order['total_amount'] : ($order['ordermoney'] ?? '0.00');

$lastPay = null;
foreach ($payments as $p) { if (($p['status'] ?? '') === 'success') { $lastPay = $p; break; } }
$contract = $contracts[0] ?? null;
$contractSigned = $contract && ($contract['status'] ?? '') === 'signed';

$site = function_exists('Setting') ? Setting::siteAll() : [];
$siteName = trim((string)($site['name'] ?? '')) !== '' ? $site['name'] : '旅游服务平台';
$departDate = (string)($order['depart_date'] ?? '');
if ($departDate === '' && $schedule) { $departDate = (string)($schedule['depart_date'] ?? ''); }
if ($departDate === '') { $departDate = '以正式确认单为准'; }
$payLabel = $isPaid ? ('已支付 ¥' . number_format($paidAmount ?: $amount, 2)) : ($payStatus === 'refunded' ? '已退款' : '未支付');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>订单确认单 - <?= e($orderNum) ?></title>
<style>
*{box-sizing:border-box;}
body{margin:0;background:#eef1f0;font-family:"Microsoft YaHei","PingFang SC",sans-serif;color:#222;font-size:13px;}
.voucher-toolbar{position:sticky;top:0;background:#fff;border-bottom:1px solid #e3e8e6;padding:10px 20px;display:flex;gap:12px;align-items:center;z-index:10;flex-wrap:wrap;}
.voucher-toolbar .tip{color:#888;font-size:12px;}
.v-btn{display:inline-block;background:#0f9d8a;color:#fff !important;border:none;border-radius:7px;padding:8px 20px;font-size:14px;font-weight:600;cursor:pointer;text-decoration:none;}
.v-btn.ghost{background:#fff;color:#0f9d8a !important;border:1px solid #0f9d8a;}
.voucher-sheet{max-width:820px;margin:22px auto;background:#fff;padding:34px 40px;box-shadow:0 2px 14px rgba(0,0,0,.08);border-radius:6px;}
.v-head{text-align:center;border-bottom:2px solid #0f9d8a;padding-bottom:14px;margin-bottom:18px;}
.v-head .site{font-size:15px;color:#0c8575;font-weight:700;letter-spacing:1px;}
.v-head h1{font-size:24px;margin:8px 0 4px;letter-spacing:6px;}
.v-head .sub{font-size:12px;color:#999;}
.v-meta{width:100%;border-collapse:collapse;margin-bottom:14px;}
.v-meta td{border:1px solid #d9dee0;padding:7px 10px;font-size:12.5px;}
.v-meta .k{background:#f6faf9;color:#555;width:110px;white-space:nowrap;font-weight:600;}
.v-sec-title{font-size:14px;font-weight:700;border-left:4px solid #0f9d8a;padding-left:9px;margin:18px 0 9px;}
.v-table{width:100%;border-collapse:collapse;font-size:12.5px;}
.v-table th,.v-table td{border:1px solid #d9dee0;padding:7px 9px;text-align:left;vertical-align:middle;}
.v-table th{background:#f6faf9;font-weight:600;}
.v-table .num{text-align:right;white-space:nowrap;}
.v-total{font-weight:700;color:#e4572e;}
.v-contract{white-space:pre-wrap;background:#fafcfb;border:1px solid #e3efec;border-radius:6px;padding:12px 14px;font-size:12.5px;line-height:1.9;color:#333;}
.v-attach{display:inline-block;margin-top:8px;padding:9px 16px;background:#e6f7f1;border:1px solid #b7e6d8;border-radius:7px;color:#0c8575 !important;text-decoration:none;font-weight:600;}
.v-sign{display:flex;justify-content:space-between;gap:30px;margin-top:36px;}
.v-sign .box{flex:1;font-size:13px;line-height:2.6;}
.v-sign .line{display:inline-block;min-width:150px;border-bottom:1px solid #333;height:20px;}
.v-foot{margin-top:22px;padding-top:12px;border-top:1px dashed #d9dee0;font-size:11.5px;color:#888;line-height:1.9;}
.v-empty{max-width:560px;margin:70px auto;background:#fff;border-radius:8px;padding:44px 36px;text-align:center;box-shadow:0 2px 14px rgba(0,0,0,.08);}
.v-empty h2{margin:0 0 12px;font-size:19px;color:#333;}
.v-empty p{color:#888;font-size:13.5px;line-height:1.9;margin:0 0 22px;}
@media print{
  body{background:#fff;font-size:12px;}
  .no-print{display:none !important;}
  .voucher-sheet{max-width:none;margin:0;padding:0;box-shadow:none;border-radius:0;}
  @page{margin:14mm;}
  .v-sec-title{page-break-after:avoid;}
  .v-table tr,.v-contract{page-break-inside:avoid;}
}
</style>
</head>
<body>
<?php if (!$voucher): ?>
  <div class="v-empty">
    <h2>正式确认单尚未发出</h2>
    <p>该订单的正式确认单将在您完成签约与付款、由后台管理员审核发出后提供（可含文字正文或 Word/PDF 附件）。<br>当前可返回订单详情查看进度。</p>
    <a class="v-btn" href="/order?act=detail&id=<?= $oid ?>">返回订单详情</a>
    <a class="v-btn ghost" style="margin-left:10px;" href="/order">返回订单列表</a>
  </div>
<?php else: ?>
<div class="voucher-toolbar no-print">
  <button class="v-btn" onclick="window.print()">打印 / 另存为 PDF</button>
  <a class="v-btn ghost" href="/order?act=detail&id=<?= $oid ?>">返回订单详情</a>
  <a class="v-btn ghost" href="/order">返回订单列表</a>
  <?php if (!empty($voucher['file_path'])): ?>
    <a class="v-btn ghost" href="/<?= e($voucher['file_path']) ?>" target="_blank" download>下载附件：<?= e($voucher['file_name'] ?: '确认单附件') ?></a>
  <?php endif; ?>
  <span class="tip">提示：打印时可选择「另存为 PDF」；本确认单由旅行社后台发出。</span>
</div>

<div class="voucher-sheet">
  <div class="v-head">
    <div class="site"><?= e($siteName) ?></div>
    <h1>旅游订单确认单</h1>
    <div class="sub">本确认单由旅行社后台发出 · 订单号 <?= e($orderNum) ?></div>
  </div>

  <table class="v-meta">
    <tr>
      <td class="k">订单编号</td><td style="font-family:Consolas,Menlo,monospace;"><?= e($orderNum) ?></td>
      <td class="k">下单时间</td><td><?= e($order['addtime'] ?? '—') ?></td>
    </tr>
    <tr>
      <td class="k">发出时间</td><td><?= e($voucher['sent_at'] ?? ($voucher['updated_at'] ?? '—')) ?></td>
      <td class="k">订单状态</td><td><?= e($bizStatus ?: '待确认') ?></td>
    </tr>
    <tr>
      <td class="k">支付状态</td><td><?= e($payLabel) ?></td>
      <td class="k">合同编号</td><td style="font-family:Consolas,Menlo,monospace;"><?= $contractSigned ? e($contract['contract_no']) : '未签署' ?></td>
    </tr>
  </table>

  <?php
  // 章节编号按实际渲染的章节连续计数：正文/附件为可选章，避免“有正文无附件”时编号跳号
  $vHasContent = !empty($voucher['content']);
  $vHasFile    = !empty($voucher['file_path']);
  $vCnNum      = [1 => '一', 2 => '二', 3 => '三', 4 => '四', 5 => '五'];
  $vSecAttach  = 2 + ($vHasContent ? 1 : 0);
  $vSecFee     = 2 + ($vHasContent ? 1 : 0) + ($vHasFile ? 1 : 0);
  $vSecTip     = $vSecFee + 1;
  ?>
  <div class="v-sec-title">一、线路与出行信息</div>
  <table class="v-table">
    <tr><th style="width:110px;">线路 / 产品</th><td colspan="3"><?= e($orderName) ?></td></tr>
    <tr>
      <th>出发日期</th><td><?= e($departDate) ?></td>
      <th style="width:110px;">出行人数</th><td><?= (int)($order['adult_count'] ?? 0) ?> 成人 / <?= (int)($order['child_count'] ?? 0) ?> 儿童（共 <?= (int)($order['renshu'] ?? 0) ?: ((int)($order['adult_count'] ?? 0) + (int)($order['child_count'] ?? 0)) ?> 人）</td>
    </tr>
    <tr>
      <th>联系人</th><td><?= e($order['xingming'] ?? '—') ?></td>
      <th>联系电话</th><td><?= e(trim(($order['dianhua'] ?? '') . ' / ' . ($order['shouji'] ?? '')) ?: '—') ?></td>
    </tr>
    <tr>
      <th>电子邮箱</th><td><?= e($order['youxiang'] ?? '—') ?></td>
      <th>地址 / 邮编</th><td><?= e(trim(($order['dizhi'] ?? '') . ' ' . ($order['youbian'] ?? '')) ?: '—') ?></td>
    </tr>
    <tr><th>订单备注</th><td colspan="3"><?= e($order['remark'] ?? '—') ?></td></tr>
  </table>

  <?php if (!empty($voucher['content'])): ?>
  <div class="v-sec-title">二、确认单正文</div>
  <div class="v-contract"><?= e($voucher['content']) ?></div>
  <?php endif; ?>

  <?php if (!empty($voucher['file_path'])): ?>
  <div class="v-sec-title"><?= $vCnNum[$vSecAttach] ?>、确认单附件</div>
  <a class="v-attach" href="/<?= e($voucher['file_path']) ?>" target="_blank" download>📎 <?= e($voucher['file_name'] ?: '下载 Word/PDF 确认单') ?></a>
  <div class="v-foot" style="border:none;padding-top:6px;">附件为后台上传的正式确认单（Word / PDF），如浏览器无法直接预览，请下载后查看或打印。</div>
  <?php endif; ?>

  <div class="v-sec-title"><?= $vCnNum[$vSecFee] ?>、费用与支付</div>
  <table class="v-table">
    <thead><tr><th>项目</th><th class="num">数量</th><th class="num">单价</th><th class="num">小计</th></tr></thead>
    <tbody>
      <tr><td>成人</td><td class="num"><?= (int)($order['adult_count'] ?? 0) ?> 人</td><td class="num">¥<?= number_format((float)($order['adult_price'] ?? 0), 2) ?></td><td class="num">¥<?= number_format($adultSub, 2) ?></td></tr>
      <tr><td>儿童</td><td class="num"><?= (int)($order['child_count'] ?? 0) ?> 人</td><td class="num">¥<?= number_format((float)($order['child_price'] ?? 0), 2) ?></td><td class="num">¥<?= number_format($childSub, 2) ?></td></tr>
      <tr><td>单房差</td><td class="num"><?= (int)($order['room_count'] ?? 0) ?> 间</td><td class="num">¥<?= number_format((float)($order['single_room_diff'] ?? 0), 2) ?></td><td class="num">¥<?= number_format($roomSub, 2) ?></td></tr>
      <tr><td>旅游保险</td><td class="num"><?= (int)($order['insurance_count'] ?? 0) ?> 人</td><td class="num">¥<?= number_format((float)($order['insurance_price'] ?? 0), 2) ?></td><td class="num">¥<?= number_format($insSub, 2) ?></td></tr>
      <tr><td><b>订单总额</b></td><td colspan="2"></td><td class="num v-total">¥<?= number_format((float)$totalShow, 2) ?></td></tr>
      <?php if ($isPaid): ?>
      <tr><td>已支付</td><td colspan="2"></td><td class="num" style="color:#0c8575;font-weight:700;">¥<?= number_format($paidAmount ?: $amount, 2) ?></td></tr>
      <?php endif; ?>
    </tbody>
  </table>
  <?php if ($lastPay): ?>
  <table class="v-meta" style="margin-top:10px;">
    <tr><td class="k">支付方式</td><td><?= e($lastPay['gateway'] ?? 'mock') ?>（模拟支付）</td><td class="k">支付时间</td><td><?= e($lastPay['paid_at'] ?? '—') ?></td></tr>
    <tr><td class="k">支付流水号</td><td style="font-family:Consolas,Menlo,monospace;"><?= e($lastPay['payment_no'] ?? '') ?></td><td class="k">渠道流水号</td><td style="font-family:Consolas,Menlo,monospace;"><?= e($lastPay['trade_no'] ?? '—') ?></td></tr>
  </table>
  <?php endif; ?>

  <div class="v-sec-title"><?= $vCnNum[$vSecTip] ?>、温馨提示</div>
  <div class="v-foot">
    1. 本确认单由旅行社后台发出，正式行程、服务标准与费用以双方签署的旅游合同及旅行社正式确认单为准。<br>
    2. 请核对游客姓名、证件号码、出发日期、人数与费用；如有变更，请及时联系客服确认。<br>
    3. 出行当日请携带本人有效身份证件及本确认单。
  </div>

  <div class="v-sign">
    <div class="box">会员（旅游者）签字：<span class="line"></span><br>日期：<span class="line" style="min-width:110px;"></span></div>
    <div class="box">旅行社（盖章）：<span class="line"></span><br>日期：<span class="line" style="min-width:110px;"></span></div>
  </div>
</div>
<?php endif; ?>
</body>
</html>
