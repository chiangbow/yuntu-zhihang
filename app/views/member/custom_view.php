<?php
// 会员中心 · 定制咨询进度详情（#406 F，只读）
// $inquiry 已由 CustomInquiry::memberFind 校验归属；$timeline 仅含 visible_to_member=1 的流水。
$inquiry = $inquiry ?? null;
$timeline = $timeline ?? [];
if (!$inquiry) {
    return;
}
$ciStatusMap = CustomInquiry::statusMap();
$st = (string)($inquiry['status'] ?? 'new');
$ciBadge = [
    'new' => '#3d5a80', 'contacted' => '#1d6fb8', 'confirmed' => '#b25e09',
    'converted' => '#067647', 'closed' => '#8a97a5',
];
$color = $ciBadge[$st] ?? '#8a97a5';
$statusHint = [
    'new'       => '您的定制需求已提交，专属顾问将尽快与您联系，请保持电话畅通。',
    'contacted' => '顾问已与您取得联系，正在为您规划专属行程。',
    'confirmed' => '您的需求已确认，顾问将为您安排后续报名与签约事宜。',
    'converted' => '您的定制需求已转为正式线路，可在下方查看线路并在线预订。',
    'closed'    => '该咨询已关闭。如有新的出行需求，欢迎重新提交定制。',
];
$tourId = (int)($inquiry['converted_tour_id'] ?? 0);
?>
<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span><span class="current">会员中心</span>
</nav>

<div class="detail-layout" style="margin-top:18px;">
  <aside class="detail-side"><?php require __DIR__ . '/../partials/member_left.php'; ?></aside>
  <div class="detail-main">
    <section class="card">
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
        <div>
          <a class="btn btn-ghost" href="/member?act=custom" style="padding:5px 12px;font-size:13px;">← 返回列表</a>
          <strong style="font-size:16px;margin-left:8px;">定制咨询进度</strong>
        </div>
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
          <span style="font-family:monospace;color:#666;font-size:13px;"><?= e($inquiry['inquiry_no'] ?: ('#' . $inquiry['id'])) ?></span>
          <span style="display:inline-block;padding:2px 12px;border-radius:12px;color:#fff;font-size:12px;background:<?= e($color) ?>;"><?= e($ciStatusMap[$st] ?? $st) ?></span>
        </div>
      </div>

      <div class="ci-hint" style="border:1px solid <?= e($color) ?>33;background:<?= e($color) ?>0d;color:<?= e($color) ?>;padding:10px 14px;border-radius:6px;font-size:13px;line-height:1.7;margin-bottom:16px;">
        <?= e($statusHint[$st] ?? '') ?>
      </div>

      <div class="ci-info">
        <div class="ci-info-item"><span class="ci-info-label">目的地</span><span class="ci-info-value"><?= e(trim((string)($inquiry['destination'] ?? '')) !== '' ? $inquiry['destination'] : '未填写') ?></span></div>
        <div class="ci-info-item"><span class="ci-info-label">出行人数</span><span class="ci-info-value"><?= e(trim((string)($inquiry['people_count'] ?? '')) !== '' ? $inquiry['people_count'] : '未填写') ?></span></div>
        <div class="ci-info-item"><span class="ci-info-label">提交时间</span><span class="ci-info-value"><?= e($inquiry['created_at'] ?? '') ?></span></div>
        <div class="ci-info-item"><span class="ci-info-label">联系电话</span><span class="ci-info-value"><?= e($inquiry['phone'] ?? '') ?></span></div>
        <?php if (trim((string)($inquiry['remark'] ?? '')) !== ''): ?>
        <div class="ci-info-item ci-info-full"><span class="ci-info-label">我的留言</span><span class="ci-info-value ci-remark"><?= e($inquiry['remark']) ?></span></div>
        <?php endif; ?>
      </div>

      <?php if ($st === 'converted' && $tourId > 0): ?>
      <div class="ci-convert">
        <div style="font-weight:700;color:#067647;margin-bottom:6px;">您的定制咨询已转为正式线路 #<?= $tourId ?></div>
        <div style="color:var(--text,#444);font-size:13px;line-height:1.7;margin-bottom:12px;">可查看线路详情，或直接在线预订（需使用当前会员账号登录）。</div>
        <a class="btn" href="/tour?id=<?= $tourId ?>" target="_blank">查看线路详情</a>
        <a class="btn btn-ghost" href="/book?id=<?= $tourId ?>">立即预订</a>
      </div>
      <?php endif; ?>

      <div class="ci-tl-title">跟进进度</div>
      <div class="ci-timeline">
        <?php if (!$timeline): ?>
          <div class="ci-tl-empty">暂无进度更新，顾问跟进后将在此显示。</div>
        <?php else: ?>
          <?php foreach ($timeline as $f):
            $ftype = (string)($f['type'] ?? '');
            if ($ftype === 'assign') { continue; } // 负责人分配属内部操作，不对会员展示
            $fTime = (string)($f['created_at'] ?? '');
            $fContent = trim((string)($f['content'] ?? ''));
            if ($ftype === 'created') {
                $label = '提交咨询'; $dot = '#8a97a5';
                $body = '您已提交定制咨询，顾问将尽快与您联系。';
            } elseif ($ftype === 'status') {
                $label = '状态更新'; $dot = '#b25e09';
                $from = $ciStatusMap[(string)($f['from_status'] ?? '')] ?? '';
                $to = $ciStatusMap[(string)($f['to_status'] ?? '')] ?? '';
                $body = '进度更新为「' . ($to !== '' ? $to : ($ciStatusMap[$st] ?? $st)) . '」' . ($from !== '' && $to !== '' ? '（' . $from . ' → ' . $to . '）' : '');
            } elseif ($ftype === 'convert') {
                $label = '已转线路'; $dot = '#067647';
                $body = '您的定制需求已转为正式线路，可在上方查看并在线预订。';
            } else {
                $label = '顾问留言'; $dot = '#1d6fb8';
                $body = $fContent;
            }
            if ($body === '') { continue; }
          ?>
          <div class="ci-tl-item">
            <span class="ci-tl-dot" style="background:<?= e($dot) ?>;"></span>
            <div class="ci-tl-body">
              <div class="ci-tl-head">
                <span class="ci-tl-label" style="color:<?= e($dot) ?>;"><?= e($label) ?></span>
                <span class="ci-tl-time"><?= e($fTime) ?></span>
              </div>
              <div class="ci-tl-text"><?= e($body) ?></div>
            </div>
          </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <div class="ci-foot">如对进度有疑问，可联系在线客服或拨打网站公示的客服电话。</div>
    </section>
  </div>
</div>

<style>
.ci-info{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px 18px;margin-bottom:18px;}
.ci-info-item{display:flex;flex-direction:column;gap:3px;}
.ci-info-full{grid-column:1/-1;}
.ci-info-label{font-size:12px;color:#999;}
.ci-info-value{font-size:14px;color:var(--ink,#222);line-height:1.6;}
.ci-remark{white-space:pre-wrap;}
.ci-convert{background:#ecfdf3;border:1px solid #abefc6;border-radius:8px;padding:14px 16px;margin-bottom:18px;}
.ci-tl-title{font-weight:700;color:var(--ink,#222);font-size:15px;margin:6px 0 14px;}
.ci-timeline{position:relative;padding-left:4px;}
.ci-tl-item{position:relative;display:flex;gap:12px;padding:0 0 18px 18px;border-left:2px solid #e8e8e8;margin-left:5px;}
.ci-tl-item:last-child{padding-bottom:0;border-left-color:transparent;}
.ci-tl-dot{position:absolute;left:-7px;top:3px;width:12px;height:12px;border-radius:50%;border:2px solid #fff;box-shadow:0 0 0 1px #e8e8e8;}
.ci-tl-body{flex:1;min-width:0;}
.ci-tl-head{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:4px;}
.ci-tl-label{font-size:13px;font-weight:700;}
.ci-tl-time{font-size:12px;color:#999;}
.ci-tl-text{font-size:13px;color:var(--text,#444);line-height:1.7;white-space:pre-wrap;}
.ci-tl-empty{color:#999;font-size:13px;padding:10px 0;}
.ci-foot{margin-top:18px;padding-top:14px;border-top:1px dashed #e8e8e8;color:#999;font-size:12px;line-height:1.7;}
</style>
