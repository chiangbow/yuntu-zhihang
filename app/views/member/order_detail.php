<?php
// 会员订单详情（#273）：步骤条 + 订单/费用/游客 + 电子合同签署 + 支付 + 确认单入口 + 进度时间线
// 由 public/index.php 的 case 'order' act=detail 渲染；$order 为 Order::adminDetail 聚合行
$order = $order ?? [];
$me = $me ?? [];
$travelers = $travelers ?? [];
$payments = $payments ?? [];
$logs = $logs ?? [];
$contracts = $contracts ?? [];
$schedule = $schedule ?? null;
$contractPreview = $contractPreview ?? '';
$voucher = $voucher ?? null;
$confirmHours = (int)($confirmHours ?? 24);
$payHours = (int)($payHours ?? 24);
$err = $err ?? '';
$signed = !empty($signed);

$oid = (int)($order['id'] ?? 0);
$orderNum = (string)($order['ordernum'] ?? '');
$orderName = (string)($order['ordername'] ?? '');
if ($orderName === '') { $orderName = (string)($order['tourtitle'] ?? ''); }
if ($orderName === '') { $orderName = '#' . (int)($order['proid'] ?? 0); }
$bizStatus = (string)($order['orderstatus'] ?? '');
$isPaid = (($order['pay_status'] ?? 'unpaid') === 'paid');
$terminal = in_array($bizStatus, ['已取消', '已完成', '完成'], true);
$amount = (float)($order['total_amount'] ?? 0);
if ($amount <= 0) { $amount = (float)($order['ordermoney'] ?? 0); }
$paidAmount = (float)($order['paid_amount'] ?? 0);

$statusMeta = Order::statusMeta();
$sm = $statusMeta[$bizStatus] ?? ['label' => $bizStatus !== '' ? $bizStatus : '待确认', 'tone' => 'warn'];

// 费用明细（与后台工作台同口径）
$adultSub = (float)($order['adult_count'] ?? 0) * (float)($order['adult_price'] ?? 0);
$childSub = (float)($order['child_count'] ?? 0) * (float)($order['child_price'] ?? 0);
$roomSub  = (float)($order['room_count'] ?? 0) * (float)($order['single_room_diff'] ?? 0);
$insSub   = (float)($order['insurance_count'] ?? 0) * (float)($order['insurance_price'] ?? 0);
$totalShow = ($order['total_amount'] !== '' && $order['total_amount'] !== null) ? $order['total_amount'] : ($order['ordermoney'] ?? '0.00');
// #295 后台追加约定费用（#292）：累计金额 + 逐条账本（extra_fee_note 每行一次调整，时间已为北京时间）
$extraFee = (float)($order['extra_fee'] ?? 0);
$extraNote = trim((string)($order['extra_fee_note'] ?? ''));
$extraLines = [];
if ($extraNote !== '') {
    foreach (preg_split('/\r\n|\r|\n/', $extraNote) as $extraLine) {
        $extraLine = trim($extraLine);
        if ($extraLine !== '') { $extraLines[] = $extraLine; }
    }
}

// 最近一笔成功流水
$lastPay = null;
foreach ($payments as $p) {
    if (($p['status'] ?? '') === 'success') { $lastPay = $p; break; }
}

// 合同（#298 一单可有多份：外部已签 / 待签上传 / 历史系统生成；任一已签即视为已签约）
$contract = $contracts[0] ?? null;
// #302 统一按 order_id + order_no 归属判定，防止残留合同串单误显示已签
$contractSigned = Contract::signedForOrder($order);
$signDefault = (string)($me['ushowname'] ?? '');
if ($signDefault === '') { $signDefault = (string)($order['xingming'] ?? ''); }

// 步骤条（#291 严格链）：下单 → 后台确认 → 签合同 → 付款 → 发确认单 → 完成
$isBookable = Order::isBookable($order);
$strictFlow = Order::strictFlow($order); // 旅游班期单 + 签证单，统一走先确认/签约后付款
$confirmed = !empty($order['confirmed_at']) || in_array($bizStatus, ['已确认', '已签约', '已交费', '待出行', '已完成', '完成'], true);
$voucherSent = $voucher !== null || in_array($bizStatus, ['待出行', '已完成', '完成'], true);
$doneSteps = [
    true,
    $confirmed,
    (bool)$contractSigned,
    $isPaid,
    $voucherSent,
    in_array($bizStatus, ['已完成', '完成'], true),
];
$steps = [
    ['提交订单', $doneSteps[0]],
    ['后台确认', $doneSteps[1]],
    ['签署合同', $doneSteps[2]],
    ['完成支付', $doneSteps[3]],
    ['确认单', $doneSteps[4]],
    ['出行完成', $doneSteps[5]],
];
$currentStep = count($steps);
foreach ($steps as $i => $s) { if (!$s[1]) { $currentStep = $i; break; } }

$actMap = [
    'submit' => '提交订单', 'create' => '创建订单', 'status' => '状态流转',
    'cancel' => '取消订单', 'stock_released' => '释放库存', 'confirm_adjust' => '确认改单',
    'payment' => '支付成功', 'contract' => '合同签署', 'release_stock' => '释放库存',
    'admin_confirm' => '后台确认', 'voucher_send' => '发出确认单', 'complete' => '订单完成',
];
$toneClass = ['warn' => 'od-badge warn', 'info' => 'od-badge info', 'ok' => 'od-badge ok', 'mute' => 'od-badge mute'];
?>
<style>
.od-steps{display:flex;align-items:center;flex-wrap:wrap;margin:14px 0 4px;}
.od-step{display:flex;align-items:center;gap:8px;color:#9aa5a1;font-size:13px;white-space:nowrap;}
.od-step .dot{width:26px;height:26px;border-radius:50%;background:#eef1f0;color:#9aa5a1;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;flex:0 0 26px;}
.od-step.done{color:#0c8575;font-weight:600;} .od-step.done .dot{background:#0f9d8a;color:#fff;}
.od-step.cur{color:#d97706;font-weight:700;} .od-step.cur .dot{background:#fff5e8;color:#d97706;border:2px solid #f0b45a;}
.od-line{flex:1;min-width:22px;height:2px;background:#e3e8e6;margin:0 10px;}
.od-line.done{background:#0f9d8a;}
.od-head{display:flex;align-items:center;gap:12px;flex-wrap:wrap;}
.od-head h3{margin:0;font-size:18px;}
.od-badge{display:inline-block;padding:2px 11px;border-radius:12px;font-size:12px;line-height:1.7;white-space:nowrap;}
.od-badge.warn{background:#fff5e8;color:#b25e09;border:1px solid #f5d9a8;}
.od-badge.info{background:#e6f4ff;color:#0958d9;border:1px solid #91caff;}
.od-badge.ok{background:#e6f7f1;color:#0c8575;border:1px solid #b7e6d8;}
.od-badge.mute{background:#f2f2f2;color:#888;border:1px solid #e5e5e5;}
.od-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:0 28px;}
.od-grid .item{display:flex;padding:9px 0;border-bottom:1px dashed #eef1f0;font-size:13.5px;}
.od-grid .k{color:#9aa5a1;flex:0 0 88px;}
.od-grid .v{color:#333;word-break:break-all;}
.od-table{width:100%;border-collapse:collapse;font-size:13px;margin-top:6px;}
.od-table th,.od-table td{border:1px solid #e8eaed;padding:8px 10px;text-align:left;vertical-align:middle;}
.od-table th{background:#f7f9fb;color:#475467;font-weight:600;white-space:nowrap;}
.od-table .num{text-align:right;white-space:nowrap;}
.od-total{font-size:16px;font-weight:700;color:#e4572e;}
.od-contract{background:#fafcfb;border:1px solid #e3efec;border-radius:8px;padding:16px 18px;white-space:pre-wrap;font-size:13px;line-height:1.9;color:#444;max-height:340px;overflow:auto;margin:8px 0 0;}
.od-sign-form{margin-top:14px;display:flex;gap:10px;align-items:center;flex-wrap:wrap;}
.od-sign-form label{font-size:13.5px;color:#475467;display:flex;align-items:center;gap:8px;}
.od-sign-form input[type=text]{height:36px;border:1px solid #d0d5dd;border-radius:6px;padding:0 12px;font-size:14px;min-width:210px;}
.od-btn{display:inline-block;background:#0f9d8a;color:#fff !important;border:none;border-radius:7px;padding:9px 22px;font-size:14px;font-weight:600;cursor:pointer;text-decoration:none;}
.od-btn:hover{background:#0c8575;}
.od-btn.ghost{background:#fff;color:#0f9d8a !important;border:1px solid #0f9d8a;}
.od-btn.warn{background:#d97706;} .od-btn.warn:hover{background:#b45309;}
.od-btn.sm{padding:6px 15px;font-size:13px;}
.od-alert{padding:10px 14px;border-radius:8px;font-size:13.5px;margin-bottom:14px;line-height:1.7;}
.od-alert.ok{background:#e6f7f1;color:#0c8575;border:1px solid #b7e6d8;}
.od-alert.err{background:#fdecea;color:#c0392b;border:1px solid #f5c6c0;}
.od-alert.info{background:#f0f7ff;color:#0958d9;border:1px solid #c6e0ff;}
.od-timeline{list-style:none;margin:6px 0 0;padding:0 0 0 6px;border-left:2px solid #e5e8eb;}
.od-timeline li{position:relative;padding:7px 0 7px 18px;font-size:12.5px;color:#444;}
.od-timeline li::before{content:'';position:absolute;left:-7px;top:13px;width:10px;height:10px;border-radius:50%;background:#0f9d8a;border:2px solid #fff;}
.od-timeline .meta{color:#98a2b3;margin-right:8px;}
.od-timeline .act{font-weight:700;color:#1d2939;}
.od-timeline .note{color:#667085;margin-top:2px;}
.od-mono{font-family:Consolas,Menlo,monospace;font-size:12.5px;}
.od-extra-tag{display:inline-block;margin-left:6px;padding:0 7px;border-radius:10px;background:#fdecea;color:#b42318;font-size:11px;font-weight:600;line-height:1.7;vertical-align:middle;}
.od-extra-hint{display:block;margin-top:2px;font-size:11.5px;font-weight:400;color:#98a2b3;}
.od-extra-box{margin-top:12px;border:1px solid #f3d6d2;background:#fdf7f6;border-radius:8px;padding:12px 14px;}
.od-extra-title{font-size:13px;font-weight:700;color:#b42318;margin-bottom:6px;}
.od-extra-list{margin:0;padding:0;list-style:none;}
.od-extra-list li{position:relative;padding:6px 0 6px 16px;font-size:12.5px;color:#475467;line-height:1.7;border-bottom:1px dashed #f0e0de;}
.od-extra-list li:last-child{border-bottom:none;}
.od-extra-list li::before{content:'';position:absolute;left:2px;top:13px;width:6px;height:6px;border-radius:50%;background:#e08a7e;}
.od-extra-tip{margin-top:8px;font-size:12px;color:#98a2b3;line-height:1.6;}
@media (max-width:760px){ .od-grid{grid-template-columns:1fr;} }
</style>

<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span>
  <a href="/order">我的订单</a><span class="sep">&gt;</span>
  <span class="current">订单详情</span>
</nav>

<div class="detail-layout" style="margin-top:18px;">
  <aside class="detail-side"><?php require __DIR__ . '/../partials/member_left.php'; ?></aside>
  <div class="detail-main">

    <section class="card" style="margin-bottom:16px;">
      <div class="od-head">
        <a class="od-btn ghost sm" href="/order">← 返回列表</a>
        <?php if (($order['ordertype'] ?? '') !== 'visa' && (int)($order['proid'] ?? 0) > 0 && !empty($order['tourtitle'])): ?>
          <a class="od-btn ghost sm" href="/book?id=<?= (int)$order['proid'] ?>">再次预订</a>
        <?php endif; ?>
        <h3>订单 #<?= $oid ?></h3>
        <span class="<?= $toneClass[$sm['tone']] ?? 'od-badge mute' ?>"><?= e($sm['label']) ?></span>
        <?php if ($isPaid): ?>
          <span class="od-badge ok">已支付 ¥<?= number_format($paidAmount ?: $amount, 2) ?></span>
        <?php else: ?>
          <span class="od-badge warn">待支付</span>
        <?php endif; ?>
        <span class="od-mono" style="color:#98a2b3;margin-left:auto;">订单号：<?= e($orderNum) ?></span>
      </div>

      <div class="od-steps">
        <?php foreach ($steps as $i => $s): ?>
          <div class="od-step <?= $s[1] ? 'done' : ($i === $currentStep ? 'cur' : '') ?>">
            <span class="dot"><?= $s[1] ? '✓' : ($i + 1) ?></span><span><?= e($s[0]) ?></span>
          </div>
          <?php if ($i < count($steps) - 1): ?>
            <span class="od-line <?= $steps[$i + 1][1] ? 'done' : '' ?>"></span>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>

      <?php if ($strictFlow): ?>
        <?php if ($bizStatus === '已取消'): ?>
          <div class="od-alert err" style="margin-top:14px;">订单已取消<?= ($order['pay_status'] ?? '') === 'refunded' ? '，已付款项将按原路退回（本地模拟）。' : '。' ?></div>
        <?php elseif ($bizStatus === '待确认' || $bizStatus === '未处理'): ?>
          <div class="od-alert info" style="margin-top:14px;">订单已提交，等待后台确认（后台确认时限 <?= (int)$confirmHours ?> 小时）。确认后请在 <?= (int)$payHours ?> 小时内完成合同签署与付款，超时系统将自动取消。</div>
        <?php elseif ($bizStatus === '已确认'): ?>
          <div class="od-alert" style="margin-top:14px;background:#fff5e8;color:#b25e09;border:1px solid #f5d9a8;">后台已确认，请先在下方「电子合同」区签署合同，签署后再完成付款。<?= !empty($order['pay_deadline']) ? '签约付款截止：<b>' . e($order['pay_deadline']) . '</b>。' : '' ?></div>
        <?php elseif ($bizStatus === '已签约'): ?>
          <div class="od-alert" style="margin-top:14px;background:#fff5e8;color:#b25e09;border:1px solid #f5d9a8;">合同已签署，请在下方「支付信息」区完成付款。<?= !empty($order['pay_deadline']) ? '付款截止：<b>' . e($order['pay_deadline']) . '</b>，超时订单将自动取消。' : '' ?></div>
        <?php elseif ($bizStatus === '已交费'): ?>
          <div class="od-alert ok" style="margin-top:14px;">已完成付款，等待后台发出正式确认单。</div>
        <?php elseif ($bizStatus === '待出行'): ?>
          <div class="od-alert ok" style="margin-top:14px;">正式确认单已发出，请在下方「订单确认单」区查看 / 下载；出行结束后订单将完成。</div>
        <?php elseif (in_array($bizStatus, ['已完成', '完成'], true)): ?>
          <div class="od-alert ok" style="margin-top:14px;">订单已完成，感谢您的信任与出行。</div>
        <?php endif; ?>
      <?php endif; ?>
      <?php if ($signed): ?><div class="od-alert ok" style="margin-top:14px;">电子合同签署成功，可在下方「电子合同」区查看签署凭证。</div><?php endif; ?>
      <?php if ($err !== ''): ?><div class="od-alert err" style="margin-top:14px;"><?= e($err) ?></div><?php endif; ?>
    </section>

    <section class="card" style="margin-bottom:16px;">
      <div class="section-head" style="margin-top:0;"><span class="section-title">订单信息</span></div>
      <div class="od-grid">
        <div class="item"><span class="k">线路 / 产品</span><span class="v">
          <?php if ((int)($order['proid'] ?? 0) > 0): ?>
            <a href="<?= e(Order::detailUrl($order)) ?>" target="_blank"><?= e($orderName) ?></a>
          <?php else: ?><?= e($orderName) ?><?php endif; ?>
        </span></div>
        <div class="item"><span class="k">下单时间</span><span class="v"><?= e($order['addtime'] ?? '—') ?></span></div>
        <div class="item"><span class="k">出发日期</span><span class="v"><?= e(($order['depart_date'] ?? '') !== '' ? $order['depart_date'] : ($schedule['depart_date'] ?? '以确认单为准')) ?></span></div>
        <div class="item"><span class="k">出行人数</span><span class="v"><?= (int)($order['adult_count'] ?? 0) ?> 成人 / <?= (int)($order['child_count'] ?? 0) ?> 儿童（共 <?= (int)($order['renshu'] ?? 0) ?: ((int)($order['adult_count'] ?? 0) + (int)($order['child_count'] ?? 0)) ?> 人）</span></div>
        <div class="item"><span class="k">联系人</span><span class="v"><?= e($order['xingming'] ?? '—') ?></span></div>
        <div class="item"><span class="k">联系电话</span><span class="v"><?= e(trim(($order['dianhua'] ?? '') . ' / ' . ($order['shouji'] ?? '')) ?: '—') ?></span></div>
        <div class="item"><span class="k">电子邮箱</span><span class="v"><?= e($order['youxiang'] ?? '—') ?></span></div>
        <div class="item"><span class="k">地址 / 邮编</span><span class="v"><?= e(trim(($order['dizhi'] ?? '') . ' ' . ($order['youbian'] ?? '')) ?: '—') ?></span></div>
        <div class="item" style="grid-column:1 / -1;"><span class="k">订单备注</span><span class="v"><?= e($order['remark'] ?? '—') ?></span></div>
      </div>
    </section>

    <section class="card" style="margin-bottom:16px;">
      <div class="section-head" style="margin-top:0;"><span class="section-title">费用明细</span></div>
      <table class="od-table">
        <thead><tr><th>项目</th><th class="num">数量</th><th class="num">单价</th><th class="num">小计</th></tr></thead>
        <tbody>
          <tr><td>成人</td><td class="num"><?= (int)($order['adult_count'] ?? 0) ?> 人</td><td class="num">¥<?= number_format((float)($order['adult_price'] ?? 0), 2) ?></td><td class="num">¥<?= number_format($adultSub, 2) ?></td></tr>
          <tr><td>儿童</td><td class="num"><?= (int)($order['child_count'] ?? 0) ?> 人</td><td class="num">¥<?= number_format((float)($order['child_price'] ?? 0), 2) ?></td><td class="num">¥<?= number_format($childSub, 2) ?></td></tr>
          <tr><td>单房差</td><td class="num"><?= (int)($order['room_count'] ?? 0) ?> 间</td><td class="num">¥<?= number_format((float)($order['single_room_diff'] ?? 0), 2) ?></td><td class="num">¥<?= number_format($roomSub, 2) ?></td></tr>
          <tr><td>旅游保险</td><td class="num"><?= (int)($order['insurance_count'] ?? 0) ?> 人</td><td class="num">¥<?= number_format((float)($order['insurance_price'] ?? 0), 2) ?></td><td class="num">¥<?= number_format($insSub, 2) ?></td></tr>
          <?php if ($extraFee > 0): ?>
          <tr>
            <td>追加约定费用<span class="od-extra-tag">后台追加</span></td>
            <td class="num">—</td>
            <td class="num">—</td>
            <td class="num" style="color:#b42318;font-weight:700;">¥<?= number_format($extraFee, 2) ?></td>
          </tr>
          <?php endif; ?>
          <tr><td><b>订单总额</b><?php if ($extraFee > 0): ?><span class="od-extra-hint">含追加约定费用 ¥<?= number_format($extraFee, 2) ?></span><?php endif; ?></td><td colspan="2"></td><td class="num od-total">¥<?= number_format((float)$totalShow, 2) ?></td></tr>
          <?php if ($isPaid): ?>
          <tr><td>已支付金额</td><td colspan="2"></td><td class="num" style="color:#0c8575;font-weight:700;">¥<?= number_format($paidAmount ?: $amount, 2) ?></td></tr>
          <?php endif; ?>
        </tbody>
      </table>
      <?php if ($extraLines): ?>
      <div class="od-extra-box">
        <div class="od-extra-title">费用调整明细（付款前双方约定追加）</div>
        <ul class="od-extra-list">
          <?php foreach ($extraLines as $extraLine): ?>
          <li><?= e($extraLine) ?></li>
          <?php endforeach; ?>
        </ul>
        <div class="od-extra-tip">以上费用由旅行社在付款前根据双方约定追加，已计入订单总额；如对金额或项目有疑问，请联系客服核对。</div>
      </div>
      <?php endif; ?>
    </section>

    <section class="card" style="margin-bottom:16px;">
      <div class="section-head" style="margin-top:0;"><span class="section-title">游客明细（<?= count($travelers) ?> 人）</span></div>
      <?php if (!$travelers): ?>
        <div class="empty">暂无游客明细（签证单或历史旧单）</div>
      <?php else: ?>
      <table class="od-table">
        <thead><tr><th>#</th><th>姓名</th><th>类型</th><th>证件类型</th><th>证件号码</th><th>手机</th></tr></thead>
        <tbody>
          <?php foreach ($travelers as $i => $t): ?>
          <tr>
            <td><?= $i + 1 ?></td>
            <td><?= e($t['name'] ?? '') ?></td>
            <td><?= ($t['traveler_type'] ?? 'adult') === 'child' ? '儿童' : '成人' ?></td>
            <td><?= e($t['id_type'] ?? '—') ?></td>
            <td class="od-mono"><?= e($t['id_no'] ?? '—') ?></td>
            <td><?= e($t['phone'] ?? '—') ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </section>

    <section class="card" style="margin-bottom:16px;">
      <div class="section-head" style="margin-top:0;"><span class="section-title">电子合同</span></div>
      <?php
        // #298 合同以上传 PDF 为主：已签 / 待签上传 / 历史系统生成
        $signedContracts = []; $pendingContracts = []; $legacyContracts = [];
        foreach ($contracts as $c) {
            if (($c['status'] ?? '') === 'signed') { $signedContracts[] = $c; }
            elseif (!empty($c['file_path'])) { $pendingContracts[] = $c; }
            else { $legacyContracts[] = $c; }
        }
        $pending = $pendingContracts[0] ?? null;
        $canSign = $pending && (!$strictFlow || $bizStatus === '已确认');
        $sourceLabel = [
            'upload_signed' => '后台上传已签合同',
            'upload_pending' => '会员站内确认签署',
            'auto' => '系统生成合同（历史）',
        ];
      ?>

      <?php if ($signedContracts): ?>
        <?php foreach ($signedContracts as $sc): ?>
          <div class="od-alert ok" style="margin-bottom:8px;">
            合同已签署并归档（<?= e($sourceLabel[$sc['source'] ?? 'auto'] ?? '合同') ?>）。
            合同号：<b class="od-mono"><?= e($sc['contract_no'] ?? '') ?></b>
            <?php if (!empty($sc['external_no'])): ?>；外部合同号：<b class="od-mono"><?= e($sc['external_no']) ?></b><?php endif; ?>
            ；签署人：<?= e($sc['signed_name'] ?? '') ?>；签署时间：<?= e($sc['signed_at'] ?? '') ?>
          </div>
          <?php if (!empty($sc['file_path'])): ?>
            <p style="margin:0 0 10px;"><a class="od-btn" href="/order?act=contract_file&id=<?= $oid ?>&cid=<?= (int)$sc['id'] ?>" target="_blank">查看 / 下载合同 PDF</a></p>
          <?php elseif (!empty($sc['content'])): ?>
            <pre class="od-contract"><?= e($sc['content']) ?></pre>
            <p style="margin:10px 0 0;"><a class="od-btn" href="/order?act=contract_pdf&id=<?= $oid ?>" target="_blank">下载合同 PDF</a></p>
          <?php endif; ?>
        <?php endforeach; ?>
      <?php endif; ?>

      <?php if ($pending): ?>
        <?php if ($canSign): ?>
          <div class="od-alert" style="background:#fff5e8;color:#b25e09;border:1px solid #f5d9a8;line-height:1.8;">
            <b>请先完整阅读合同 PDF，再确认签署。</b>勾选并提交后，本合同即在本站生效，作为双方旅游服务履约的最终依据；系统将记录签署人、签署时间与 IP 地址。
          </div>
          <p style="margin:10px 0;">
            <a class="od-btn" href="/order?act=contract_file&id=<?= $oid ?>&cid=<?= (int)$pending['id'] ?>" target="_blank">查看 / 下载待签合同 PDF（<?= e($pending['file_name'] ?? '合同.pdf') ?>）</a>
          </p>
          <form method="post" action="/order?act=sign_contract" class="od-sign-form" id="odSignForm" onsubmit="return odConfirmSign();">
            <?= csrf_field() ?>
            <input type="hidden" name="order_id" value="<?= $oid ?>">
            <input type="hidden" name="cid" value="<?= (int)$pending['id'] ?>">
            <label style="display:flex;gap:8px;align-items:flex-start;font-size:13px;margin:8px 0;line-height:1.6;">
              <input type="checkbox" name="agree" value="1" id="odAgree" onchange="document.getElementById('odSignBtn').disabled=!this.checked;" style="margin-top:3px;">
              <span>我已完整阅读并同意《<?= e($pending['file_name'] ?? '旅游服务合同') ?>》全部条款，确认签署，签署后即生效。</span>
            </label>
            <label>签署人：<input type="text" name="sign_name" value="<?= e($signDefault) ?>" required></label>
            <button type="submit" class="od-btn" id="odSignBtn" disabled>确认签署（合同生效）</button>
          </form>
          <script>
            function odConfirmSign(){
              var cb = document.getElementById('odAgree');
              if (!cb || !cb.checked) { alert('请先勾选「我已阅读并同意」'); return false; }
              return confirm('确认签署该合同？签署后合同即生效并作为履约依据，且不可撤销。');
            }
          </script>
        <?php else: ?>
          <div class="od-alert info">合同 PDF 已上传，订单经后台确认后即可在此查看并签署（流程要求：先签合同、后付款）。</div>
          <p style="margin:10px 0;"><a class="od-btn ghost sm" href="/order?act=contract_file&id=<?= $oid ?>&cid=<?= (int)$pending['id'] ?>" target="_blank">查看合同 PDF</a></p>
        <?php endif; ?>
      <?php endif; ?>

      <?php if (!$signedContracts && !$pending && $legacyContracts): ?>
        <?php foreach ($legacyContracts as $lc): ?>
          <?php if (($lc['status'] ?? '') === 'signed'): ?>
            <pre class="od-contract"><?= e($lc['content'] ?? '') ?></pre>
            <p style="margin:10px 0 0;"><a class="od-btn" href="/order?act=contract_pdf&id=<?= $oid ?>" target="_blank">下载合同 PDF</a></p>
          <?php else: ?>
            <div class="od-alert info">合同记录已由后台登记；会员在本站确认签署后即作为最终合同生效。如需在本站签署，请联系工作人员上传待签 PDF。</div>
          <?php endif; ?>
        <?php endforeach; ?>
      <?php elseif (!$signedContracts && !$pending && !$legacyContracts): ?>
        <?php if ($terminal): ?>
          <div class="od-alert info">该订单当前为「<?= e($bizStatus) ?>」状态，无需再签署合同。</div>
        <?php else: ?>
          <div class="od-alert info">合同将由后台工作人员上传；上传后可在此查看、下载或确认签署（流程要求：先签合同、后付款）。</div>
        <?php endif; ?>
      <?php endif; ?>
    </section>

    <section class="card" style="margin-bottom:16px;">
      <div class="section-head" style="margin-top:0;"><span class="section-title">支付信息</span></div>
      <?php if (($order['pay_status'] ?? 'unpaid') === 'refunded'): ?>
        <div class="od-alert err">订单已取消并完成退款登记（Mock 模拟原路退回 ¥<?= number_format((float)($order['refund_amount'] ?? 0), 2) ?>）。</div>
      <?php elseif ($isPaid): ?>
        <div class="od-alert ok">该订单已支付 ¥<?= number_format($paidAmount ?: $amount, 2) ?>（模拟支付 Mock）。</div>
        <?php if ($lastPay): ?>
        <div class="od-grid">
          <div class="item"><span class="k">支付流水号</span><span class="v od-mono"><?= e($lastPay['payment_no'] ?? '') ?></span></div>
          <div class="item"><span class="k">渠道流水号</span><span class="v od-mono"><?= e($lastPay['trade_no'] ?? '—') ?></span></div>
          <div class="item"><span class="k">支付时间</span><span class="v"><?= e($lastPay['paid_at'] ?? '') ?></span></div>
          <div class="item"><span class="k">支付方式</span><span class="v"><?= e($lastPay['gateway'] ?? 'mock') ?></span></div>
        </div>
        <?php endif; ?>
        <p style="margin:12px 0 0;"><a class="od-btn ghost sm" href="/pay?act=success&order_id=<?= $oid ?>">查看支付详情</a></p>
      <?php elseif ($terminal): ?>
        <div class="od-alert mute" style="background:#f2f2f2;color:#888;border:1px solid #e5e5e5;">订单已终态（<?= e($bizStatus) ?>），无需支付。</div>
      <?php elseif ($strictFlow && !$contractSigned): ?>
        <div class="od-alert" style="background:#fff5e8;color:#b25e09;border:1px solid #f5d9a8;">请先在「电子合同」区完成签署，签署后才能付款（先签合同、后付款）。</div>
      <?php elseif ($strictFlow && $bizStatus !== '已签约'): ?>
        <div class="od-alert info">当前订单状态（<?= e($bizStatus) ?>）暂不能发起支付，请按页面指引完成前置步骤。</div>
      <?php elseif ($amount > 0): ?>
        <div class="od-alert info">该订单待支付金额 <b style="color:#e4572e;">¥<?= number_format($amount, 2) ?></b>，点击下方按钮进入模拟收银台（不会真实扣款）。<?= !empty($order['pay_deadline']) ? '付款截止：<b>' . e($order['pay_deadline']) . '</b>，超时订单将自动取消。' : '' ?></div>
        <p style="margin:12px 0 0;"><a class="od-btn warn" href="/pay?order_id=<?= $oid ?>">前往收银台支付</a></p>
      <?php else: ?>
        <div class="od-alert info">该订单暂无在线支付金额（签证 / 定制或线下结算单）。</div>
      <?php endif; ?>
    </section>

    <section class="card" style="margin-bottom:16px;">
      <div class="section-head" style="margin-top:0;"><span class="section-title">订单确认单</span></div>
      <?php if ($voucher): ?>
        <div class="od-alert ok">后台已发出正式确认单（<?= !empty($voucher['sent_at']) ? e($voucher['sent_at']) : '' ?>）。<?= !empty($voucher['file_name']) ? '附件：' . e($voucher['file_name']) : '文字版确认单' ?>。</div>
        <?php if (!empty($voucher['content'])): ?><pre class="od-contract" style="max-height:220px;"><?= e($voucher['content']) ?></pre><?php endif; ?>
        <p style="margin:12px 0 0;display:flex;gap:10px;flex-wrap:wrap;">
          <a class="od-btn" href="/order?act=voucher&id=<?= $oid ?>" target="_blank">查看 / 打印正式确认单</a>
          <?php if (!empty($voucher['file_path'])): ?><a class="od-btn ghost" href="/<?= e($voucher['file_path']) ?>" target="_blank">下载 Word/PDF 附件</a><?php endif; ?>
        </p>
      <?php else: ?>
        <div class="od-alert info">正式确认单将在您完成签约与付款、由后台审核发出后提供（可含文字正文或 Word 附件）。当前尚未发出。</div>
      <?php endif; ?>
    </section>

    <section class="card" style="margin-bottom:16px;">
      <div class="section-head" style="margin-top:0;"><span class="section-title">订单进度</span></div>
      <?php if (!$logs): ?>
        <div class="empty">暂无进度记录</div>
      <?php else: ?>
      <ul class="od-timeline">
        <?php foreach (array_reverse($logs) as $l): ?>
        <li>
          <span class="meta"><?= e($l['created_at'] ?? '') ?></span>
          <span class="act"><?= e($actMap[$l['action']] ?? $l['action']) ?></span>
          <?php if (($l['from_status'] ?? '') !== '' || ($l['to_status'] ?? '') !== ''): ?>
            <span style="color:#98a2b3;"><?= e($l['from_status'] ?? '') ?> → <?= e($l['to_status'] ?? '') ?></span>
          <?php endif; ?>
          <span style="color:#98a2b3;">操作人：<?= e($l['operator'] ?: 'system') ?></span>
          <?php if (($l['note'] ?? '') !== ''): ?><div class="note"><?= e($l['note']) ?></div><?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>

  </div>
</div>
