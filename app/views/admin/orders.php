<?php
// 后台订单工作台（#272 基础版）：筛选分页列表 + 详情工作台（状态流转/确认改单/游客/日志/取消删除）
$pdo = DB::pdo();

$filter = [
    'status'    => trim((string)($_GET['status'] ?? '')),
    'type'      => trim((string)($_GET['type'] ?? '')),
    'kw'        => trim((string)($_GET['kw'] ?? '')),
    'date_from' => trim((string)($_GET['date_from'] ?? '')),
    'date_to'   => trim((string)($_GET['date_to'] ?? '')),
    'trash'     => trim((string)($_GET['trash'] ?? '')),
];
$isTrash = ($filter['trash'] ?? '') === '1';
$page = max(1, (int)($_GET['page'] ?? 1));
$res = Order::adminList($filter, $page, 15);
$list = $res['rows'];

$viewId = (int)($_GET['view'] ?? 0);
$view = $viewId > 0 ? Order::adminDetail($viewId) : null;
$travelers = $view ? OrderTraveler::byOrder($viewId) : [];
$logs = $view ? OrderLog::forOrder($viewId) : [];
$statusMeta = Order::statusMeta();
$allowed = $view ? Order::allowedTransitions((string)$view['orderstatus']) : [];
$err = trim((string)($_GET['err'] ?? ''));
$done = !empty($_GET['done']);

$viewSched = null;
if ($view && (int)($view['schedule_id'] ?? 0) > 0) {
    $viewSched = TourSchedule::find((int)$view['schedule_id']);
}
$isTerminal = $view && in_array((string)$view['orderstatus'], ['已完成', '完成', '已取消'], true);
$canAdjust = $view && (int)($view['schedule_id'] ?? 0) > 0 && !$isTerminal && $viewSched;

// #291 硬门禁流程：确认单、时限、阶段、合同签署状态
$voucher = $view ? OrderVoucher::findByOrder($viewId) : null;
$contracts = $view ? Contract::forOrder($viewId, (string)($view['ordernum'] ?? '')) : [];
$contract = $contracts ? $contracts[0] : null;
$confirmHours = Order::flowHours('order_confirm_hours');
$payHours = Order::flowHours('order_pay_hours');
$scanned = isset($_GET['scanned']) ? (int)$_GET['scanned'] : -1;
$st = $view ? (string)$view['orderstatus'] : '';
$isBookable = $view ? Order::isBookable($view) : false;
// #302 仅本单归属匹配的已签合同才计入签署状态，防止历史残留串单
$viewSigned = $view ? Contract::signedForOrder($view) : false;
$isPendingConfirm = in_array($st, ['待确认', '未处理'], true);
$isContractPending = $st === '已确认';
$isPayPending = $st === '已签约';
$isVoucherPending = $st === '已交费';
$isTravel = $st === '待出行';
$canSendVoucher = $view && $viewSigned && ($view['pay_status'] ?? 'unpaid') === 'paid' && in_array($st, ['已交费', '待出行'], true);
$canComplete = $st === '待出行';
$canCancel = $view && !in_array($st, ['已完成', '完成', '已取消'], true);

$actMap = [
    'submit' => '提交订单', 'create' => '创建订单', 'status' => '状态流转',
    'cancel' => '取消订单', 'stock_released' => '释放库存', 'confirm_adjust' => '确认改单',
];
$listQuery = function (int $p) use ($filter) {
    return http_build_query(array_merge($filter, ['page' => $p]));
};
$owStatus = function (string $s) use ($statusMeta) {
    $m = $statusMeta[$s] ?? ['label' => $s, 'tone' => 'mute'];
    return '<span class="ow-badge ' . $m['tone'] . '">' . e($m['label']) . '</span>';
};
?>
<style>
.ow-wrap{font-size:13px;color:#333}
.ow-filter{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:10px 0 14px;padding:10px;background:#f6f8fa;border:1px solid #e5e8eb;border-radius:6px}
.ow-filter select,.ow-filter input{height:30px;border:1px solid #d0d5dd;border-radius:4px;padding:0 8px;font-size:13px;background:#fff}
.ow-filter .kw{min-width:210px}
.ow-table{width:100%;border-collapse:collapse;font-size:12.5px}
.ow-table th,.ow-table td{border:1px solid #e8eaed;padding:7px 8px;text-align:left;vertical-align:middle}
.ow-table th{background:#f2f4f7;white-space:nowrap;font-weight:600}
.ow-table tr:hover td{background:#fafbfc}
/* 订单列表卡片式双行布局：宽度自适应、操作按钮常驻卡片右上，无需横向拖动；不影响详情页游客明细表 */
.ow-oc-list{display:flex;flex-direction:column;gap:10px}
.ow-oc{border:1px solid #e5e8eb;border-radius:8px;background:#fff;padding:10px 14px;box-shadow:0 1px 2px rgba(16,24,40,.04)}
.ow-oc:hover{border-color:#c7d4e6;box-shadow:0 2px 8px rgba(16,24,40,.06)}
.ow-oc-top{display:flex;justify-content:space-between;align-items:flex-start;gap:14px;flex-wrap:wrap}
.ow-oc-main{flex:1 1 320px;min-width:0}
.ow-oc-title-row{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.ow-oc-name{flex:1 1 240px;min-width:200px;font-size:14px;font-weight:700;color:#1f2d3d;text-decoration:none;line-height:1.45;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.ow-oc-name:hover{color:#1677ff}
.ow-oc-sub{margin-top:5px;display:flex;gap:10px;align-items:center;flex-wrap:wrap;font-size:12px;color:#667085}
.ow-oc-right{flex:0 0 auto;display:flex;flex-direction:column;align-items:flex-end;gap:8px}
.ow-oc-amount{font-size:17px;font-weight:800;color:#b42318;white-space:nowrap;line-height:1.2}
.ow-oc-actions{display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end}
.ow-oc-actions .btn{padding:5px 12px;font-size:12.5px;white-space:nowrap}
.ow-oc-meta{margin-top:9px;padding-top:8px;border-top:1px dashed #eef0f3;display:flex;flex-wrap:wrap;gap:6px 18px;font-size:12.5px;color:#475467}
.ow-oc-meta span{white-space:nowrap}
.ow-oc-label{color:#98a2b3;margin-right:3px}
.ow-oc-empty{padding:26px;text-align:center;color:#98a2b3;border:1px dashed #e5e8eb;border-radius:8px;background:#fafbfc}
@media (max-width:768px){.ow-oc-right{align-items:flex-start;width:100%}.ow-oc-actions{justify-content:flex-start}}
.ow-badge{display:inline-block;padding:2px 9px;border-radius:10px;font-size:12px;white-space:nowrap}
.ow-badge.warn{background:#fff4e5;color:#b25e09;border:1px solid #ffd591}
.ow-badge.info{background:#e6f4ff;color:#0958d9;border:1px solid #91caff}
.ow-badge.ok{background:#eaf7ee;color:#1a7f37;border:1px solid #a6e3b8}
.ow-badge.mute{background:#f0f1f3;color:#667085;border:1px solid #d9dde3}
.ow-alert{padding:9px 12px;border-radius:6px;margin:8px 0;font-size:13px}
.ow-alert.err{background:#fef3f2;color:#b42318;border:1px solid #fecdca}
.ow-alert.ok{background:#ecfdf3;color:#067647;border:1px solid #abefc6}
.ow-pager{margin:14px 0;text-align:center}
.ow-pager a,.ow-pager span{display:inline-block;min-width:30px;padding:4px 9px;margin:0 3px;border:1px solid #d0d5dd;border-radius:4px;text-decoration:none;color:#333;background:#fff}
.ow-pager .cur{background:#1677ff;color:#fff;border-color:#1677ff}
.ow-detail-head{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:6px 0 14px}
.ow-detail-head h3{margin:0;font-size:17px}
.ow-grid{width:100%;border-collapse:collapse;margin:8px 0 14px;font-size:13px}
.ow-grid th,.ow-grid td{border:1px solid #e8eaed;padding:8px 10px;text-align:left;vertical-align:top}
.ow-grid th{background:#f7f9fb;width:150px;color:#475467;font-weight:600;white-space:nowrap}
.ow-sec-title{font-size:14px;font-weight:700;margin:18px 0 8px;padding-left:9px;border-left:3px solid #1677ff}
.ow-flow{display:flex;flex-wrap:wrap;gap:8px;align-items:center;padding:12px;background:#f6f8fa;border:1px solid #e5e8eb;border-radius:6px;margin:10px 0}
.ow-flow input[type=text]{height:30px;border:1px solid #d0d5dd;border-radius:4px;padding:0 8px;min-width:240px}
.btn.danger{background:#d92d20;border-color:#d92d20;color:#fff}
.ow-adjust{background:#f6f8fa;border:1px solid #e5e8eb;border-radius:6px;padding:12px 14px;margin:8px 0}
.ow-adjust .row{display:flex;flex-wrap:wrap;gap:16px;align-items:center;margin:8px 0}
.ow-adjust label{font-size:13px;color:#475467}
.ow-adjust input[type=number]{width:72px;height:30px;border:1px solid #d0d5dd;border-radius:4px;padding:0 8px}
.ow-adjust .preview{font-weight:700;color:#b42318;font-size:15px}
.ow-log{list-style:none;margin:6px 0;padding:0 0 0 4px;border-left:2px solid #e5e8eb}
.ow-log li{position:relative;padding:6px 0 6px 16px;font-size:12.5px;color:#344054}
.ow-log li::before{content:'';position:absolute;left:-6px;top:11px;width:10px;height:10px;border-radius:50%;background:#1677ff;border:2px solid #fff}
.ow-log .meta{color:#98a2b3;margin-right:8px}
.ow-log .act{font-weight:700;color:#1d2939}
.ow-muted{color:#98a2b3}
.ow-mono{font-family:Consolas,Menlo,monospace;font-size:12px}
.ow-mini{font-size:12px;color:#667085}
</style>

<div class="card ow-wrap">
    <h3>订单工作台（共 <?= (int)$res['total'] ?> 单）</h3>

    <?php if (!empty($_GET['export_log'])): ?>
        <?php
            $exportLogs = AdminExportLog::recent(100);
            $expTypeLabel = ['orders' => '订单明细', 'payments' => '收付款流水', 'summary' => '对账汇总'];
            $expFilterText = static function ($json) {
                $f = json_decode((string)$json, true);
                if (!is_array($f)) { return (string)$json; }
                $parts = [];
                $map = ['status' => '状态', 'type' => '类型', 'kw' => '关键词', 'date_from' => '起', 'date_to' => '止', 'trash' => '回收站'];
                foreach ($map as $k => $label) {
                    $v = trim((string)($f[$k] ?? ''));
                    if ($v !== '') { $parts[] = $label . ':' . ($k === 'trash' ? '是' : $v); }
                }
                return $parts ? implode('；', $parts) : '全部（无筛选）';
            };
        ?>
        <div class="ow-sec-title">导出审计记录（最近 <?= count($exportLogs) ?> 条）</div>
        <div class="ow-mini" style="margin:4px 0 10px">记录后台每次订单数据导出的账号、时间、类型、筛选范围、行数与来源 IP；仅记录导出动作，不保存导出的客户明细。</div>
        <div style="overflow-x:auto;">
        <table class="ow-table">
            <thead><tr><th>时间</th><th>管理员</th><th>角色</th><th>导出类型</th><th>筛选范围</th><th>行数</th><th>IP</th><th>UA</th></tr></thead>
            <tbody>
            <?php if (!$exportLogs): ?>
                <tr><td colspan="8" class="ow-muted" style="text-align:center;padding:18px;">暂无导出记录</td></tr>
            <?php else: foreach ($exportLogs as $log): ?>
                <tr>
                    <td style="white-space:nowrap;"><?= e($log['created_at']) ?></td>
                    <td style="white-space:nowrap;"><?= e($log['admin_code']) ?><?= $log['admin_name'] !== '' ? '（' . e($log['admin_name']) . '）' : '' ?></td>
                    <td><?= e($log['admin_role']) ?></td>
                    <td style="white-space:nowrap;"><?= e($expTypeLabel[$log['export_type']] ?? $log['export_type']) ?></td>
                    <td style="min-width:200px;"><?= e($expFilterText($log['filter_json'])) ?></td>
                    <td style="text-align:right;"><?= (int)$log['row_count'] ?></td>
                    <td style="white-space:nowrap;"><?= e($log['ip']) ?></td>
                    <td class="ow-mini" style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?= e($log['user_agent']) ?>"><?= e($log['user_agent']) ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
        </div>
        <p style="margin-top:14px;"><a class="btn gray" href="/admin/?a=orders">← 返回订单列表</a></p>
        </div><!-- /.card.ow-wrap（审计页提前 return，手动闭合卡片） -->
    <?php return; endif; ?>

    <?php if ($err !== ''): ?><div class="ow-alert err">操作失败：<?= e($err) ?></div><?php endif; ?>
    <?php if ($done): ?><div class="ow-alert ok">操作成功，订单已更新。</div><?php endif; ?>

    <?php if ($view): ?>
        <!-- ============ 详情工作台 ============ -->
        <div class="ow-detail-head">
            <a class="btn gray" href="/admin/?a=orders<?= !empty($view['deleted_at']) ? '&trash=1' : '' ?>">← 返回列表</a>
            <h3>订单 #<?= (int)$view['id'] ?></h3>
            <?= $owStatus((string)$view['orderstatus']) ?>
            <span class="ow-mini"><?= $view['ordertype'] === 'visa' ? '签证订单' : '旅游线路订单' ?></span>
            <?php if (!empty($view['deleted_at'])): ?><span class="ow-badge warn">已在回收站</span><?php endif; ?>
        </div>
        <?php if (!empty($view['deleted_at'])): ?>
        <div class="ow-alert err" style="margin:10px 0">该订单已于 <?= e($view['deleted_at']) ?> 移入回收站，会员前台不可见；库存仍按原状态预占。可在下方恢复，或彻底删除（释放库存、物理清理游客/日志/确认单，支付/合同/消息流水保留）。</div>
        <?php endif; ?>

        <!-- #291 严格流程步骤条 -->
        <?php
        $steps = ['下单', '后台确认', '签合同', '付款', '发确认单', '完成'];
        $stepIndex = ['待确认' => 1, '未处理' => 1, '已确认' => 2, '已签约' => 3, '已交费' => 4, '待出行' => 5, '已完成' => 6, '完成' => 6, '已取消' => 0];
        $curStep = $stepIndex[$st] ?? 0;
        ?>
        <div class="ow-sec-title">预订进度</div>
        <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin:6px 0 10px">
            <?php foreach ($steps as $i => $label): $n = $i + 1; $active = $n <= $curStep; ?>
            <span style="padding:4px 12px;border-radius:14px;font-size:12.5px;<?= $active ? 'background:#1677ff;color:#fff' : 'background:#f0f1f3;color:#98a2b3' ?>"><?= $n ?>. <?= e($label) ?></span>
            <?php if ($n < count($steps)): ?><span style="color:#c0c6cf">→</span><?php endif; ?>
            <?php endforeach; ?>
            <?php if ($st === '已取消'): ?><span class="ow-badge mute">已取消</span><?php endif; ?>
        </div>
        <div class="ow-mini" style="margin:2px 0 10px;line-height:1.9">
            <?php if (!empty($view['confirm_deadline'])): ?>下单后后台确认截止：<b><?= e($view['confirm_deadline']) ?></b>；<?php endif; ?>
            <?php if (!empty($view['pay_deadline'])): ?>确认后签约付款截止：<b><?= e($view['pay_deadline']) ?></b>；<?php endif; ?>
            <?php if (!empty($view['confirmed_at'])): ?>后台确认时间：<?= e($view['confirmed_at']) ?>；<?php endif; ?>
            <?php if (!empty($view['voucher_sent_at'])): ?>确认单发出时间：<?= e($view['voucher_sent_at']) ?>；<?php endif; ?>
            <?php if (($view['pay_status'] ?? '') === 'refunded'): ?>退款金额：¥<?= e(number_format((float)($view['refund_amount'] ?? 0), 2)) ?>（<?= e($view['refund_at'] ?? '') ?>）；<?php endif; ?>
        </div>

        <!-- 阶段操作 -->
        <div class="ow-sec-title">流程操作</div>
        <?php if ($isPendingConfirm): ?>
        <?php if (($view['ordertype'] ?? '') === 'visa'): ?>
        <div class="ow-alert" style="background:#fff4e5;color:#b25e09;border:1px solid #ffd591">该签证单等待后台确认。请先在下方「金额调整」核对/录入应收总额，再点击「确认订单」；确认后会员须在 <?= (int)$payHours ?> 小时内完成合同签署与付款（签证无班期/库存，不按出发日期截断）。</div>
        <?php else: ?>
        <div class="ow-alert" style="background:#fff4e5;color:#b25e09;border:1px solid #ffd591">该单等待后台确认。请在下方「确认改单」核对人数/价格后点击「确认订单」；确认后会员须在 <?= (int)$payHours ?> 小时内、且不晚于出发日期完成签约与付款，超时系统自动取消。</div>
        <?php endif; ?>
        <?php elseif ($isContractPending): ?>
        <div class="ow-alert" style="background:#e6f4ff;color:#0958d9;border:1px solid #91caff">后台已确认，等待会员签署电子合同（<?= (int)$payHours ?> 小时内）。会员签约后订单进入「已签约·待付款」。</div>
        <?php elseif ($isPayPending): ?>
        <div class="ow-alert" style="background:#e6f4ff;color:#0958d9;border:1px solid #91caff">合同已签，等待会员付款（<?= (int)$payHours ?> 小时内）。付款成功后进入「已付款·待发确认单」。</div>
        <?php elseif ($isVoucherPending): ?>
        <div class="ow-alert" style="background:#ecfdf3;color:#067647;border:1px solid #abefc6">会员已签约并付款，请在下方「发出正式确认单」填写文字或上传 Word，发出后订单转为「待出行」。</div>
        <?php elseif ($isTravel): ?>
        <div class="ow-alert" style="background:#ecfdf3;color:#067647;border:1px solid #abefc6">确认单已发出，订单待出行。出行结束后点击下方「确认完成」。</div>
        <?php elseif (in_array($st, ['已完成', '完成'], true)): ?>
        <div class="ow-alert ok">该订单已完成。</div>
        <?php elseif ($st === '已取消'): ?>
        <div class="ow-alert" style="background:#f0f1f3;color:#667085;border:1px solid #d9dde3">该订单已取消。</div>
        <?php endif; ?>

        <!-- 发出正式确认单（已签已付，待发/重发） -->
        <?php if ($canSendVoucher): ?>
        <form method="post" action="/admin/" enctype="multipart/form-data" class="ow-adjust" style="margin:8px 0">
            <input type="hidden" name="do" value="order_voucher_save">
            <input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
            <?= csrf_field() ?>
            <div class="ow-sec-title" style="margin-top:0">发出正式确认单</div>
            <textarea name="content" rows="6" style="width:100%;border:1px solid #d0d5dd;border-radius:4px;padding:8px;font-size:13px;box-sizing:border-box" placeholder="可直接编辑确认单正文（行程、费用、集合信息、注意事项等）；也可上传 Word/PDF 附件。"><?= e((string)($voucher['content'] ?? '')) ?></textarea>
            <div class="row" style="margin-top:8px">
                <label>上传 Word/PDF：<input type="file" name="voucher_file" accept=".doc,.docx,.pdf,.xls,.xlsx" style="font-size:12px"></label>
                <?php if (!empty($voucher['file_path'])): ?>
                <span class="ow-mini">当前附件：<a href="/<?= e($voucher['file_path']) ?>" target="_blank"><?= e($voucher['file_name'] ?: '下载附件') ?></a>（重新上传将覆盖）</span>
                <?php endif; ?>
                <button type="submit" class="btn" onclick="return confirm('确认发出正式确认单？发出后订单转为「待出行」，会员可在订单详情查看/下载。')">发出确认单</button>
            </div>
            <div class="ow-mini">规则：须会员已签合同且已付款；可修改后重新发出（一单一条，重新上传附件即覆盖旧文件）。</div>
        </form>
        <?php endif; ?>

        <!-- 完成订单（待出行） -->
        <?php if ($canComplete): ?>
        <form method="post" action="/admin/" style="margin:8px 0" onsubmit="return confirm('确认该订单出行已结束并标记完成？');">
            <input type="hidden" name="do" value="order_complete">
            <input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn">确认完成（出行结束）</button>
        </form>
        <?php endif; ?>

        <!-- 取消订单（非终态；已付款登记 Mock 退款） -->
        <?php if ($canCancel): ?>
        <form method="post" action="/admin/" class="ow-flow" style="margin:8px 0" onsubmit="return confirm('确认取消订单 #<?= (int)$view['id'] ?>？将释放预占库存；若已付款将登记 Mock 退款流水（真实退款待接入支付网关）。');">
            <input type="hidden" name="do" value="order_cancel">
            <input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
            <?= csrf_field() ?>
            <input type="text" name="reason" placeholder="取消原因（可选，默认后台手动取消）" maxlength="200" style="min-width:260px">
            <button type="submit" class="btn danger">取消该订单</button>
        </form>
        <?php endif; ?>

        <!-- 基础信息 -->
        <div class="ow-sec-title">订单信息</div>
        <table class="ow-grid">
            <tr><th>订单号</th><td class="ow-mono"><?= e($view['ordernum']) ?></td>
                <th>下单时间</th><td><?= e($view['addtime']) ?></td></tr>
            <tr><th>线路 / 产品</th><td colspan="3"><?= e($view['tourtitle'] ?? ($view['title'] ?? '')) ?>
                <?php if ((int)($view['proid'] ?? 0) > 0): ?><span class="ow-mini">（proid=<?= (int)$view['proid'] ?>）</span><?php endif; ?></td></tr>
            <tr><th>会员</th><td><?= e(trim(($view['member_name'] ?? '') . ' ' . ($view['member_user'] ?? '')) ?: ('会员#' . (int)($view['member_id'] ?? 0))) ?></td>
                <th>出发日期</th><td><?= e($view['depart_date'] ?: '—') ?></td></tr>
            <tr><th>联系人</th><td><?= e($view['xingming'] ?: '—') ?></td>
                <th>电话 / 手机</th><td><?= e(trim(($view['dianhua'] ?? '') . ' / ' . ($view['shouji'] ?? '')) ?: '—') ?></td></tr>
            <tr><th>证件</th><td><?= e(trim(($view['zhengjian'] ?? '') . ' ' . ($view['zhengjianhao'] ?? '')) ?: '—') ?></td>
                <th>邮箱</th><td><?= e($view['youxiang'] ?: '—') ?></td></tr>
            <tr><th>地址 / 邮编</th><td><?= e(trim(($view['dizhi'] ?? '') . ' ' . ($view['youbian'] ?? '')) ?: '—') ?></td>
                <th>订单备注</th><td><?= e($view['remark'] ?: '—') ?></td></tr>
        </table>

        <!-- 电子合同（#298：后台上传 PDF 归档为主；自动生成入口已隐藏，历史 auto 合同兼容下载） -->
        <div class="ow-sec-title">电子合同</div>
        <?php if ($contracts): ?>
            <?php foreach ($contracts as $c): ?>
                <div class="ow-adjust" style="margin:6px 0;padding:10px 12px;border:1px solid #e3e8ef;border-radius:6px;background:#fafbfc;">
                    <div class="ow-mini" style="line-height:1.9;">
                        合同记录 #<?= (int)$c['id'] ?>：
                        <?php
                            $srcMap = [
                                'upload_signed' => '<span class="ow-badge ok">外部/线下已签</span>',
                                'upload_pending' => '<span class="ow-badge mute">待会员确认</span>',
                                'auto' => '<span class="ow-badge mute">系统生成(历史)</span>',
                            ];
                            echo $srcMap[$c['source'] ?? 'auto'] ?? ('<span class="ow-badge mute">' . e($c['source'] ?? 'auto') . '</span>');
                        ?>
                        <?php if (($c['status'] ?? '') === 'signed'): ?><span class="ow-badge ok">已签署</span><?php else: ?><span class="ow-badge mute">待签署</span><?php endif; ?>
                        合同号：<b class="ow-mono"><?= e($c['contract_no']) ?></b>
                        <?php if (!empty($c['external_no'])): ?>；外部合同号：<b class="ow-mono"><?= e($c['external_no']) ?></b><?php endif; ?>
                        <br>
                        签署人：<?= e($c['signed_name'] ?: '—') ?>；签署时间：<?= e($c['signed_at'] ?: '—') ?>
                        <?php if (!empty($c['uploaded_by'])): ?>；上传人：<?= e($c['uploaded_by']) ?>；上传时间：<?= e($c['uploaded_at'] ?: '—') ?><?php endif; ?>
                        <?php if (!empty($c['source_note'])): ?>；来源备注：<?= e($c['source_note']) ?><?php endif; ?>
                        <?php if (!empty($c['file_name'])): ?><br>文件：<b><?= e($c['file_name']) ?></b>（<?= number_format((int)($c['file_size'] ?? 0) / 1024, 1) ?> KB）<?php endif; ?>
                    </div>
                    <div style="margin-top:8px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                        <?php if (!empty($c['file_path'])): ?>
                            <a class="btn" href="/admin/?a=orders&view=<?= (int)$view['id'] ?>&contract_file=<?= (int)$c['id'] ?>" target="_blank">查看 / 下载合同 PDF</a>
                        <?php elseif (($c['status'] ?? '') === 'signed'): ?>
                            <a class="btn" href="/admin/?a=orders&view=<?= (int)$view['id'] ?>&contract_pdf=1" target="_blank">下载合同 PDF</a>
                        <?php endif; ?>
                        <?php if (($c['status'] ?? '') !== 'signed'): ?>
                            <form method="post" action="/admin/" style="display:inline" onsubmit="return confirm('确认删除该待签合同记录 #<?= (int)$c['id'] ?>（<?= e($c['file_name'] ?: $c['contract_no']) ?>）？将同时删除服务器上的 PDF 文件，此操作不可恢复！');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="do" value="order_contract_delete">
                                <input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
                                <input type="hidden" name="contract_id" value="<?= (int)$c['id'] ?>">
                                <button type="submit" class="btn danger">删除</button>
                            </form>
                        <?php else: ?>
                            <span class="ow-mini">已签署归档，不可删除；如需更换请重新上传，原合同保留留档。</span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="ow-mini" style="margin:4px 0 8px;">暂无合同记录。建议上传待签 PDF 由会员在前台确认签署（会员在本站签署后即作为最终合同生效）；如会员已在线下或其他渠道签署，也可上传已签 PDF 归档备查。</div>
        <?php endif; ?>

        <!-- 上传合同 PDF（仅后台计调操作，前台会员无上传入口） -->
        <form method="post" action="/admin/" enctype="multipart/form-data" class="ow-adjust" style="margin:10px 0 4px;padding:12px;border:1px dashed #91caff;border-radius:6px;background:#f0f7ff;">
            <?= csrf_field() ?>
            <input type="hidden" name="do" value="order_contract_upload">
            <input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
            <div class="ow-sec-title" style="margin-top:0;">上传合同 PDF（后台计调操作，会员前台不可上传）</div>
            <div style="display:flex;gap:16px;flex-wrap:wrap;margin:6px 0;">
                <label style="font-size:13px;"><input type="radio" name="contract_source" value="upload_signed" checked> 外部 / 线下已签（上传即归档生效，免会员再签，直接放行付款）</label>
                <label style="font-size:13px;"><input type="radio" name="contract_source" value="upload_pending"> 待会员前台确认（会员在本站签署后即作为最终合同执行）</label>
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin:6px 0;">
                <input type="file" name="contract_file" accept="application/pdf,.pdf" required style="font-size:13px;">
                <input type="text" name="external_no" placeholder="外部平台合同号（可选）" maxlength="60" style="width:200px;height:30px;border:1px solid #d0d5dd;border-radius:4px;padding:0 8px;font-size:13px;">
                <input type="text" name="source_note" placeholder="来源平台 / 备注（可选，如：e签宝）" maxlength="100" style="width:240px;height:30px;border:1px solid #d0d5dd;border-radius:4px;padding:0 8px;font-size:13px;">
                <button type="submit" class="btn" onclick="return confirm('确认上传该合同 PDF？\n· 选择「已签」将直接置为已签署并放行付款；\n· 选择「待签」需会员在前台确认签署，签署后即生效。');">上传合同</button>
            </div>
            <div class="ow-mini">仅支持 PDF（校验 %PDF 文件头），单个 ≤10MB；文件存于 web 根外 data/contracts，仅登录且有 orders 权限可下载。上传已签合同后订单自动进入「已签约」，会员即可付款。</div>
        </form>

        <!-- 费用与库存 -->
        <div class="ow-sec-title">费用与库存</div>
        <?php
        $adultSub = (float)($view['adult_count'] ?? 0) * (float)($view['adult_price'] ?? 0);
        $childSub = (float)($view['child_count'] ?? 0) * (float)($view['child_price'] ?? 0);
        $roomSub  = (float)($view['room_count'] ?? 0) * (float)($view['single_room_diff'] ?? 0);
        $insSub   = (float)($view['insurance_count'] ?? 0) * (float)($view['insurance_price'] ?? 0);
        $totalShow = ($view['total_amount'] !== '' && $view['total_amount'] !== null) ? $view['total_amount'] : ($view['ordermoney'] ?? '0.00');
        ?>
        <table class="ow-grid">
            <tr><th>成人</th><td><?= (int)($view['adult_count'] ?? 0) ?> 人 × ¥<?= e(number_format((float)($view['adult_price'] ?? 0), 2)) ?> = ¥<?= e(number_format($adultSub, 2)) ?></td>
                <th>儿童</th><td><?= (int)($view['child_count'] ?? 0) ?> 人 × ¥<?= e(number_format((float)($view['child_price'] ?? 0), 2)) ?> = ¥<?= e(number_format($childSub, 2)) ?></td></tr>
            <tr><th>单房差</th><td><?= (int)($view['room_count'] ?? 0) ?> 间 × ¥<?= e(number_format((float)($view['single_room_diff'] ?? 0), 2)) ?> = ¥<?= e(number_format($roomSub, 2)) ?></td>
                <th>保险</th><td><?= (int)($view['insurance_count'] ?? 0) ?> 人 × ¥<?= e(number_format((float)($view['insurance_price'] ?? 0), 2)) ?> = ¥<?= e(number_format($insSub, 2)) ?></td></tr>
            <tr><th>订单总额</th><td><b style="color:#b42318;font-size:15px">¥<?= e(number_format((float)$totalShow, 2)) ?></b></td>
                <th>支付状态</th><td><?= ($view['pay_status'] ?? 'unpaid') === 'paid'
                    ? '<span class="ow-badge ok">已付 ¥' . e(number_format((float)($view['paid_amount'] ?? 0), 2)) . '</span>'
                    : '<span class="ow-badge mute">未付</span>' ?></td></tr>
            <?php $extraFee = (float)($view['extra_fee'] ?? 0); $extraNote = trim((string)($view['extra_fee_note'] ?? '')); ?>
            <?php if ($extraFee != 0.0 || $extraNote !== ''): ?>
            <tr><th>附加/约定费用</th><td colspan="3">
                <b style="color:#b42318">¥<?= e(number_format($extraFee, 2)) ?></b>
                <?php if ($extraNote !== ''): ?><div class="ow-mini" style="white-space:pre-wrap;margin-top:4px;line-height:1.7;"><?= e($extraNote) ?></div><?php endif; ?>
            </td></tr>
            <?php endif; ?>
            <tr><th>库存预占</th><td><?= (int)($view['stock_released'] ?? 0) === 1
                    ? '<span class="ow-badge mute">已释放</span>'
                    : ((int)($view['schedule_id'] ?? 0) > 0 ? '<span class="ow-badge info">预占中（班期 #' . (int)$view['schedule_id'] . '）</span>' : '<span class="ow-muted">无班期（签证/旧单）</span>') ?></td>
                <th>关联班期</th><td><?php if ($viewSched): ?>
                    出发 <?= e($viewSched['depart_date']) ?>，成人 ¥<?= e(number_format((float)$viewSched['adult_price'], 2)) ?> / 儿童 ¥<?= e(number_format((float)$viewSched['child_price'], 2)) ?>，
                    余位 <?= $viewSched['stock'] === -1 ? '不限' : (int)$viewSched['stock'] ?>
                    <?php if ((int)$viewSched['status'] !== 1): ?><span class="ow-badge mute">已停用</span><?php endif; ?>
                <?php else: ?><span class="ow-muted">无</span><?php endif; ?></td></tr>
        </table>

        <!-- 游客明细 -->
        <div class="ow-sec-title">游客明细（<?= count($travelers) ?> 人）</div>
        <table class="ow-table">
            <thead><tr><th>#</th><th>姓名</th><th>类型</th><th>证件类型</th><th>证件号码</th><th>手机</th></tr></thead>
            <tbody>
            <?php if (!$travelers): ?>
                <tr><td colspan="6" class="ow-muted" style="text-align:center;padding:14px">无游客明细（签证单或历史旧单）</td></tr>
            <?php else: foreach ($travelers as $i => $t): ?>
                <tr>
                    <td><?= $i + 1 ?></td>
                    <td><?= e($t['name']) ?></td>
                    <td><?= $t['traveler_type'] === 'child' ? '儿童' : '成人' ?></td>
                    <td><?= e($t['id_type'] ?: '—') ?></td>
                    <td class="ow-mono"><?= e($t['id_no'] ?: '—') ?></td>
                    <td><?= e($t['phone'] ?: '—') ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>

        <!-- 确认改单（仅班期单、非终态、班期存在） -->
        <?php if ($canAdjust): ?>
        <div class="ow-sec-title"><?= $isPendingConfirm ? '后台确认（核对人数/价格，确认后进入签约）' : '确认改单（按班期单价重算并调整库存）' ?></div>
        <form method="post" action="/admin/" class="ow-adjust" id="owAdjust"
              data-adult="<?= e($viewSched['adult_price']) ?>" data-child="<?= e($viewSched['child_price']) ?>"
              data-single="<?= e($viewSched['single_room_diff'] ?? 0) ?>" data-ins="<?= e($viewSched['insurance_price'] ?? 0) ?>">
            <input type="hidden" name="do" value="<?= $isPendingConfirm ? 'order_confirm' : 'order_confirm_adjust' ?>">
            <input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
            <?= csrf_field() ?>
            <div class="row">
                <label>成人 <input type="number" id="owAdult" name="adult_count" min="0" value="<?= (int)($view['adult_count'] ?? 0) ?>"></label>
                <label>儿童 <input type="number" id="owChild" name="child_count" min="0" value="<?= (int)($view['child_count'] ?? 0) ?>"></label>
                <label>单间 <input type="number" id="owRoom" name="room_count" min="0" value="<?= (int)($view['room_count'] ?? 0) ?>"></label>
                <label><input type="checkbox" id="owIns" name="insurance_enabled" value="1"
                    <?= ((int)($view['insurance_enabled'] ?? 0) === 1 && (float)($viewSched['insurance_price'] ?? 0) > 0) ? 'checked' : '' ?>
                    <?= (float)($viewSched['insurance_price'] ?? 0) <= 0 ? 'disabled' : '' ?>> 含保险（¥<?= e(number_format((float)($viewSched['insurance_price'] ?? 0), 2)) ?>/人）</label>
                <span>重算总额：<span class="preview" id="owPreview">¥0.00</span></span>
                <button type="submit" class="btn" onclick="return confirm('<?= $isPendingConfirm ? '确认订单？确认后会员须在规定时限内完成签约与付款。' : '确认按新人数重算总额并调整班期库存？加人将校验余位，减人自动回补。' ?>')"><?= $isPendingConfirm ? '确认订单（进入待签约，启动付款时限）' : '确认改单并调库存' ?></button>
            </div>
            <div class="ow-mini">规则：服务端按班期单价重算（成人价×成人 + 儿童价×儿童 + 单房差×单间 + 保险×总人数）；加人校验余位扣减、减人回补；<?= ($view['pay_status'] ?? 'unpaid') === 'paid' ? '该单已收款，金额差额仅记录提示，本轮不自动退款/补收，请线下核对。' : '未收款单改单后按新总额结算。' ?></div>
        </form>
        <?php elseif ($isPendingConfirm && ($view['ordertype'] ?? '') === 'visa'): ?>
        <!-- 签证待确认单：轻量确认（不扣库存、不在线算价；应收金额用下方「金额调整」录入） -->
        <div class="ow-sec-title">后台确认（签证单）</div>
        <form method="post" action="/admin/" class="ow-adjust" style="margin:8px 0" onsubmit="return confirm('确认该签证订单？确认后会员须在规定时限内完成签约与付款；签证无班期库存，应收金额请先用下方「金额调整」录入。');">
            <input type="hidden" name="do" value="order_confirm">
            <input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
            <?= csrf_field() ?>
            <div class="row" style="flex-wrap:wrap;gap:12px;align-items:center;">
                <span class="ow-mini">确认后进入「已确认·待签约」并启动签约付款时限；本单不涉及班期库存与在线算价。</span>
                <button type="submit" class="btn">确认订单（进入待签约，启动付款时限）</button>
            </div>
            <div class="ow-mini">规则：签证单不按班期重算、不扣库存；请先在下方「金额调整 / 追加约定费用」核对并录入应收总额，再由会员签约付款。</div>
        </form>
        <?php elseif ((int)($view['schedule_id'] ?? 0) > 0 && $isTerminal): ?>
        <div class="ow-mini" style="margin:6px 0">该单已终态，不可改人数。</div>
        <?php elseif ((int)($view['schedule_id'] ?? 0) > 0 && !$viewSched): ?>
        <div class="ow-alert err" style="margin:6px 0">关联班期 #<?= (int)$view['schedule_id'] ?> 不存在或已删除，无法改人数；可直接做状态流转或取消。</div>
        <?php endif; ?>

        <?php
        // #292 后台金额调整：仅未支付、非终态订单可直接改应收（不限班期单，签证/定制单也可用）
        $canAmountAdjust = $view && !$isTerminal && ($view['pay_status'] ?? 'unpaid') === 'unpaid';
        ?>
        <?php if ($canAmountAdjust): ?>
        <div class="ow-sec-title">金额调整 / 追加约定费用（付款前）</div>
        <form method="post" action="/admin/" class="ow-adjust" id="owAmountForm"
              onsubmit="return confirm('确认提交金额调整？调整后会员支付金额同步更新，并写入操作日志。');">
            <input type="hidden" name="do" value="order_amount_adjust">
            <input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
            <?= csrf_field() ?>
            <div class="row" style="flex-wrap:wrap;gap:10px;align-items:flex-end;">
                <label>调整方式
                    <select name="adjust_type" id="owAdjType" style="height:28px;border:1px solid #d0d5dd;border-radius:4px;padding:0 6px;">
                        <option value="add">追加约定费用（在当前总额上增加）</option>
                        <option value="set">直接设定应收总额（覆盖）</option>
                    </select>
                </label>
                <label id="owFeeNameWrap">费用项目
                    <input type="text" name="fee_name" placeholder="如：额外导游服务费/加门票" style="width:210px;height:28px;border:1px solid #d0d5dd;border-radius:4px;padding:0 8px;">
                </label>
                <label>金额
                    <input type="number" name="amount" step="0.01" min="0.01" required style="width:120px;height:28px;border:1px solid #d0d5dd;border-radius:4px;padding:0 8px;">
                    <span class="ow-mini" id="owAmountHint">追加金额（元）</span>
                </label>
                <label style="flex:1;min-width:240px;">调整说明
                    <input type="text" name="reason" placeholder="可选：约定依据/备注，将记入日志" style="width:100%;height:28px;border:1px solid #d0d5dd;border-radius:4px;padding:0 8px;">
                </label>
                <button type="submit" class="btn">保存金额调整</button>
            </div>
            <div class="ow-mini" style="margin-top:6px;">当前应收总额：<b>¥<?= e(number_format((float)$totalShow, 2)) ?></b>；附加/约定费用累计：¥<?= e(number_format((float)($view['extra_fee'] ?? 0), 2)) ?>。仅未支付订单可调整；已收款订单如需差额补收/退款，请走「取消订单」Mock 退款或线下核对。</div>
        </form>
        <script>
        (function () {
            var sel = document.getElementById('owAdjType'), hint = document.getElementById('owAmountHint'), nameWrap = document.getElementById('owFeeNameWrap');
            if (!sel) return;
            function sync() {
                var isSet = sel.value === 'set';
                hint.textContent = isSet ? '调整后的应收总额（元）' : '追加金额（元）';
                nameWrap.style.display = isSet ? 'none' : '';
            }
            sel.addEventListener('change', sync); sync();
        })();
        </script>
        <?php elseif ($view && ($view['pay_status'] ?? 'unpaid') === 'paid'): ?>
        <div class="ow-mini" style="margin:6px 0;">该单已收款（¥<?= e(number_format((float)($view['paid_amount'] ?? 0), 2)) ?>），不能直接修改应收金额；如需差额补收或退款，请走「取消订单」Mock 退款或线下核对。</div>
        <?php endif; ?>

        <!-- 操作日志 -->
        <div class="ow-sec-title">操作日志（<?= count($logs) ?> 条）</div>
        <?php if (!$logs): ?>
            <div class="ow-muted">暂无日志。</div>
        <?php else: ?>
        <ul class="ow-log">
            <?php foreach ($logs as $l): ?>
            <li>
                <span class="meta"><?= e($l['created_at']) ?></span>
                <span class="act"><?= e($actMap[$l['action']] ?? $l['action']) ?></span>
                <?php if ($l['from_status'] !== '' || $l['to_status'] !== ''): ?>
                    <span class="ow-mini"><?= e($l['from_status']) ?> → <?= e($l['to_status']) ?></span>
                <?php endif; ?>
                <span class="ow-mini">操作人：<?= e($l['operator'] ?: 'system') ?></span>
                <?php if ($l['note'] !== ''): ?><div class="ow-mini" style="margin-top:2px"><?= e($l['note']) ?></div><?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>

        <!-- 删除 / 回收站 -->
        <div class="ow-sec-title">危险操作</div>
        <?php if (!empty($view['deleted_at'])): ?>
        <form method="post" action="/admin/" style="display:inline" onsubmit="return confirm('确认恢复订单 #<?= (int)$view['id'] ?>？恢复后会员前台可见、可继续操作。');">
            <input type="hidden" name="do" value="order_restore">
            <input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn">恢复订单</button>
        </form>
        <form method="post" action="/admin/" style="display:inline" onsubmit="return confirm('彻底删除订单 #<?= (int)$view['id'] ?>？将释放预占库存并物理删除游客明细、操作日志与确认单（支付/合同/消息流水保留备查），此操作不可恢复！');">
            <input type="hidden" name="do" value="order_purge">
            <input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn danger">彻底删除该订单</button>
        </form>
        <span class="ow-mini">（回收站订单：恢复后原样可用；彻底删除才释放库存并物理清理。）</span>
        <?php else: ?>
        <form method="post" action="/admin/" onsubmit="return confirm('确认将订单 #<?= (int)$view['id'] ?> 移入回收站？移入后会员前台不可见，库存仍预占，可在回收站恢复；彻底删除才释放库存。');">
            <input type="hidden" name="do" value="order_del">
            <input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn danger">移入回收站</button>
            <span class="ow-mini">（取消请用上方「已取消」流转，保留记录；移入回收站可恢复，彻底删除才物理清理并释放库存。）</span>
        </form>
        <?php endif; ?>
    <?php else: ?>
        <!-- ============ 列表态 ============ -->
        <div style="display:flex;align-items:center;gap:10px;margin:0 0 12px;flex-wrap:wrap">
            <h3 style="margin:0;color:#3d5a80;"><?= $isTrash ? '订单回收站' : '订单管理' ?>（共 <?= (int)$res['total'] ?> 条）</h3>
            <a class="btn <?= $isTrash ? 'gray' : '' ?>" style="padding:4px 12px" href="/admin/?a=orders">正常订单</a>
            <a class="btn <?= $isTrash ? '' : 'gray' ?>" style="padding:4px 12px" href="/admin/?a=orders&trash=1">回收站</a>
        </div>
        <?php if ($isTrash): ?>
        <div class="ow-alert err" style="margin:0 0 12px">回收站中的订单已对会员前台隐藏，库存仍按原状态预占；恢复后原样可用，彻底删除才会释放库存并物理清理（支付/合同/消息流水保留备查）。</div>
        <?php endif; ?>
        <!-- #291 流程时限设置 + 超时扫描 -->
        <form method="post" action="/admin/" class="ow-adjust" style="margin:0 0 12px">
            <input type="hidden" name="do" value="order_setting_save">
            <?= csrf_field() ?>
            <span style="font-weight:700">预订流程时限：</span>
            后台确认时限 <input type="number" name="order_confirm_hours" min="1" max="720" value="<?= (int)$confirmHours ?>" style="width:64px;height:28px;border:1px solid #d0d5dd;border-radius:4px;padding:0 6px"> 小时
            ；确认后签约付款时限 <input type="number" name="order_pay_hours" min="1" max="720" value="<?= (int)$payHours ?>" style="width:64px;height:28px;border:1px solid #d0d5dd;border-radius:4px;padding:0 6px"> 小时
            <button type="submit" class="btn">保存时限</button>
            <span class="ow-mini">（1–720 小时；超时未确认 / 未付款的班期单由系统自动取消，付款前取消不产生退款）</span>
        </form>
        <form method="post" action="/admin/" style="display:inline-block;margin:0 0 12px" onsubmit="return confirm('立即扫描全部超时订单并自动取消？');">
            <input type="hidden" name="do" value="order_scan">
            <?= csrf_field() ?>
            <button type="submit" class="btn gray">立即扫描超时单</button>
        </form>
        <?php if ($scanned >= 0): ?><div class="ow-alert ok" style="margin:0 0 12px">扫描完成，本次自动取消 <?= (int)$scanned ?> 单。</div><?php endif; ?>

        <form method="get" action="/admin/" class="ow-filter">
            <input type="hidden" name="a" value="orders">
            <input type="hidden" name="trash" value="<?= $isTrash ? '1' : '' ?>">
            <select name="status">
                <option value="">全部状态</option>
                <?php foreach (['待确认', '未处理', '已确认', '已签约', '已交费', '待出行', '已完成', '完成', '已取消'] as $s): ?>
                <option value="<?= e($s) ?>" <?= $filter['status'] === $s ? 'selected' : '' ?>><?= e($statusMeta[$s]['label'] ?? $s) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="type">
                <option value="">全部类型</option>
                <option value="line" <?= $filter['type'] === 'line' ? 'selected' : '' ?>>旅游线路</option>
                <option value="visa" <?= $filter['type'] === 'visa' ? 'selected' : '' ?>>签证</option>
            </select>
            <input type="text" class="kw" name="kw" value="<?= e($filter['kw']) ?>" placeholder="订单号 / 联系人 / 电话 / 线路名">
            <input type="date" name="date_from" value="<?= e($filter['date_from']) ?>" title="开始日期">
            <span class="ow-mini">至</span>
            <input type="date" name="date_to" value="<?= e($filter['date_to']) ?>" title="结束日期">
            <button type="submit" class="btn">筛选</button>
            <a class="btn gray" href="/admin/?a=orders<?= $isTrash ? '&trash=1' : '' ?>">重置</a>
            <a class="btn" href="/admin/?a=orders&<?= e(http_build_query(array_merge($filter, ['export' => 'orders']))) ?>" title="按当前筛选导出订单明细 CSV（每单一行，含应收/已付/退款/最近支付）">订单明细 CSV</a>
            <a class="btn gray" href="/admin/?a=orders&<?= e(http_build_query(array_merge($filter, ['export' => 'payments']))) ?>" title="按当前筛选导出逐笔收付款流水 CSV（每笔支付/退款一行）">收付款流水 CSV</a>
            <a class="btn gray" href="/admin/?a=orders&<?= e(http_build_query(array_merge($filter, ['export' => 'summary']))) ?>" title="按当前筛选导出对账汇总 CSV（合计 + 按日/月/线路）">对账汇总 CSV</a>
            <a class="btn gray" href="/admin/?a=orders&export_log=1" title="查看后台导出审计记录（谁在何时导出了什么）">导出记录</a>
        </form>

        <div class="ow-oc-list">
        <?php if (!$list): ?>
            <div class="ow-oc-empty">没有符合条件的订单</div>
        <?php else: foreach ($list as $r):
            $people = (int)($r['renshu'] ?? 0) > 0 ? (int)$r['renshu'] : ((int)($r['adult_count'] ?? 0) + (int)($r['child_count'] ?? 0));
            $total = ($r['total_amount'] !== '' && $r['total_amount'] !== null) ? $r['total_amount'] : ($r['ordermoney'] ?? '0.00');
            $member = trim(($r['member_name'] ?? '') . ' ' . ($r['member_user'] ?? ''));
            $tourName = $r['tourtitle'] ?? ($r['title'] ?? '');
        ?>
            <div class="ow-oc">
                <div class="ow-oc-top">
                    <div class="ow-oc-main">
                        <div class="ow-oc-title-row">
                            <a class="ow-oc-name" href="/admin/?a=orders&view=<?= (int)$r['id'] ?><?= $isTrash ? '&trash=1' : '' ?>" title="<?= e($tourName) ?>"><?= e($tourName) ?></a>
                            <span class="ow-badge <?= $r['ordertype'] === 'visa' ? 'warn' : 'info' ?>"><?= $r['ordertype'] === 'visa' ? '签证' : '线路' ?></span>
                            <?= $owStatus((string)$r['orderstatus']) ?>
                            <?php
                                $ps = $r['pay_status'] ?? 'unpaid';
                                if ($ps === 'paid') { echo '<span class="ow-badge ok">已付</span>'; }
                                elseif ($ps === 'refunded') { echo '<span class="ow-badge warn">已退款</span>'; }
                                else { echo '<span class="ow-badge mute">未付</span>'; }
                            ?>
                            <?= (int)($r['stock_released'] ?? 0) === 1
                                ? '<span class="ow-badge mute">已释放</span>'
                                : ((int)($r['schedule_id'] ?? 0) > 0 ? '<span class="ow-badge info">预占</span>' : '<span class="ow-muted">—</span>') ?>
                        </div>
                        <div class="ow-oc-sub">
                            <span class="ow-mono"><?= e($r['ordernum']) ?></span>
                            <span class="ow-muted">#<?= (int)$r['id'] ?></span>
                        </div>
                    </div>
                    <div class="ow-oc-right">
                        <div class="ow-oc-amount">¥<?= e(number_format((float)$total, 2)) ?></div>
                        <div class="ow-oc-actions">
                            <a class="btn" href="/admin/?a=orders&view=<?= (int)$r['id'] ?><?= $isTrash ? '&trash=1' : '' ?>">明细</a>
                            <?php if ($isTrash): ?>
                                <form method="post" action="/admin/" style="display:inline" onsubmit="return confirm('确认恢复订单 #<?= (int)$r['id'] ?>？恢复后会员前台可见、可继续操作。');">
                                    <input type="hidden" name="do" value="order_restore">
                                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn">恢复</button>
                                </form>
                                <form method="post" action="/admin/" style="display:inline" onsubmit="return confirm('彻底删除订单 #<?= (int)$r['id'] ?>？将释放预占库存并物理删除游客/日志/确认单（支付/合同/消息流水保留），不可恢复！');">
                                    <input type="hidden" name="do" value="order_purge">
                                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn danger">彻底删除</button>
                                </form>
                            <?php else: ?>
                                <form method="post" action="/admin/" style="display:inline"
                                      onsubmit="return confirm('确认将订单 #<?= (int)$r['id'] ?> 移入回收站？移入后会员前台不可见，库存仍预占，可在回收站恢复；彻底删除才释放库存。');">
                                    <input type="hidden" name="do" value="order_del">
                                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn danger">移入回收站</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="ow-oc-meta">
                    <span><span class="ow-oc-label">会员</span><?= e($member ?: ('会员#' . (int)($r['member_id'] ?? 0))) ?></span>
                    <span><span class="ow-oc-label">联系人</span><?= e($r['xingming'] ?: '—') ?><?php $phone = ($r['shouji'] ?? '') !== '' ? $r['shouji'] : ($r['dianhua'] ?? ''); ?><?= $phone !== '' ? ' ' . e($phone) : '' ?></span>
                    <span><span class="ow-oc-label">人数</span><?= (int)$people ?></span>
                    <span><span class="ow-oc-label">下单时间</span><?= e($r['addtime']) ?></span>
                    <?php if ($isTrash): ?><span><span class="ow-oc-label">删除时间</span><?= e($r['deleted_at'] ?? '—') ?></span><?php endif; ?>
                </div>
            </div>
        <?php endforeach; endif; ?>
        </div>

        <?php if ($res['pages'] > 1): ?>
        <div class="ow-pager">
            <?php for ($p = 1; $p <= $res['pages']; $p++): ?>
                <?php if ($p === $res['page']): ?><span class="cur"><?= $p ?></span>
                <?php else: ?><a href="/admin/?a=orders&<?= $listQuery($p) ?>"><?= $p ?></a><?php endif; ?>
            <?php endfor; ?>
            <span class="ow-mini" style="margin-left:10px">第 <?= (int)$res['page'] ?> / <?= (int)$res['pages'] ?> 页</span>
        </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php if ($view && $canAdjust): ?>
<script>
(function () {
    var box = document.getElementById('owAdjust');
    if (!box) return;
    var ad = parseFloat(box.dataset.adult || 0), ch = parseFloat(box.dataset.child || 0);
    var sd = parseFloat(box.dataset.single || 0), ins = parseFloat(box.dataset.ins || 0);
    var a = document.getElementById('owAdult'), c = document.getElementById('owChild');
    var r = document.getElementById('owRoom'), ic = document.getElementById('owIns');
    var pv = document.getElementById('owPreview');
    function calc() {
        var A = Math.max(0, parseInt(a.value || '0', 10) || 0);
        var C = Math.max(0, parseInt(c.value || '0', 10) || 0);
        var R = Math.max(0, parseInt(r.value || '0', 10) || 0);
        var useIns = ic && ic.checked && ins > 0;
        var total = ad * A + ch * C + sd * R + (useIns ? ins * (A + C) : 0);
        pv.textContent = '¥' + total.toFixed(2);
    }
    [a, c, r, ic].forEach(function (el) {
        if (el) { el.addEventListener('input', calc); el.addEventListener('change', calc); }
    });
    calc();
})();
</script>
<?php endif; ?>
