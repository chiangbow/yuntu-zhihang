<?php
// 我的个人资料（只读展示）
$avatar = asset_url($me['imgpath'] ?? '');
// 无头像时使用内联 SVG 占位（不依赖外部文件，避免裂图）
$defaultAvatar = 'data:image/svg+xml;utf8,' . rawurlencode(
    '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96" viewBox="0 0 96 96">'
    . '<rect width="96" height="96" fill="#eef2f5"/>'
    . '<circle cx="48" cy="38" r="18" fill="#b6c2cc"/>'
    . '<path d="M18 84c4-18 18-26 30-26s26 8 30 26" fill="#b6c2cc"/></svg>'
);
?>

<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span><span class="current">会员中心</span>
</nav>

<div class="detail-layout" style="margin-top:18px;">
  <aside class="detail-side"><?php require __DIR__ . '/../partials/member_left.php'; ?></aside>
  <div class="detail-main">
    <?php $loyalty = $loyalty ?? null; $rebookTours = $rebookTours ?? []; ?>
    <?php if ($loyalty): ?>
    <style>
      .loy-card{margin-bottom:16px;}
      .loy-head{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px;}
      .loy-head .loy-title{font-size:16px;font-weight:700;color:var(--ink,#1f2d3d);}
      .loy-badge{display:inline-block;padding:3px 12px;border-radius:13px;font-size:12.5px;font-weight:700;line-height:1.7;}
      .loy-badge.normal{background:#f2f4f7;color:#667085;border:1px solid #e4e7ec;}
      .loy-badge.silver{background:#eef2f6;color:#475467;border:1px solid #d0d5dd;}
      .loy-badge.gold{background:#fdf6e3;color:#b25e09;border:1px solid #f0d9a0;}
      .loy-badge.diamond{background:#eef4ff;color:#3538cd;border:1px solid #c7d7fe;}
      .loy-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:14px;}
      .loy-stat{background:#f7faf9;border:1px solid #e8efec;border-radius:10px;padding:12px 14px;text-align:center;}
      .loy-num{font-size:22px;font-weight:800;color:#0f9d8a;line-height:1.2;}
      .loy-num.warn{color:#e4572e;}
      .loy-label{margin-top:4px;font-size:12.5px;color:#98a2b3;}
      .loy-progress{margin:4px 0 6px;}
      .loy-progress-top{display:flex;justify-content:space-between;font-size:12.5px;color:#667085;margin-bottom:6px;flex-wrap:wrap;gap:6px;}
      .loy-bar{height:8px;border-radius:5px;background:#eef1f0;overflow:hidden;}
      .loy-bar-in{height:100%;border-radius:5px;background:linear-gradient(90deg,#14b8a6,#0f9d8a);}
      .loy-max{background:#f0faf8;border:1px solid #b7e6d8;color:#0c8575;border-radius:8px;padding:10px 14px;font-size:13px;margin-bottom:6px;}
      .loy-rebook{margin-top:14px;border-top:1px dashed #e5e8eb;padding-top:12px;}
      .loy-rebook-title{font-size:13.5px;font-weight:700;color:#1f2d3d;margin-bottom:8px;}
      .loy-rebook-list{display:flex;flex-direction:column;gap:8px;}
      .loy-rebook-item{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:9px 12px;border:1px solid #eef1f0;border-radius:8px;background:#fcfdfd;}
      .loy-rebook-name{flex:1 1 auto;min-width:0;font-size:13.5px;color:#1f2d3d;text-decoration:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
      .loy-rebook-name:hover{color:#0f9d8a;}
      .loy-rebook-btn{flex:0 0 auto;display:inline-block;padding:5px 14px;border-radius:7px;font-size:12.5px;font-weight:600;text-decoration:none;background:#0f9d8a;color:#fff;}
      .loy-rebook-btn:hover{background:#0c8575;}
      .loy-note{margin-top:12px;font-size:12px;color:#98a2b3;line-height:1.7;}
      @media (max-width:640px){.loy-stats{gap:8px;}.loy-num{font-size:18px;}.loy-rebook-item{flex-direction:column;align-items:stretch;}.loy-rebook-btn{text-align:center;}}
    </style>
    <section class="form-card loy-card">
      <div class="loy-head">
        <span class="loy-title">我的权益</span>
        <span class="loy-badge loy-<?= e($loyalty['level']['code']) ?>"><?= e($loyalty['level']['name']) ?></span>
      </div>
      <div class="loy-stats">
        <div class="loy-stat"><div class="loy-num"><?= number_format((int)$loyalty['points']) ?></div><div class="loy-label">我的积分（1元=1分）</div></div>
        <div class="loy-stat"><div class="loy-num warn">¥<?= number_format((float)$loyalty['spent'], 2) ?></div><div class="loy-label">累计已支付</div></div>
        <div class="loy-stat"><div class="loy-num"><?= (int)$loyalty['order_count'] ?></div><div class="loy-label">已支付订单</div></div>
      </div>
      <?php if (!empty($loyalty['next'])): ?>
      <div class="loy-progress">
        <div class="loy-progress-top">
          <span><?= e($loyalty['level']['name']) ?> → <?= e($loyalty['next']['name']) ?></span>
          <span>再消费 ¥<?= number_format((float)$loyalty['need_amount'], 2) ?> 升级</span>
        </div>
        <div class="loy-bar"><div class="loy-bar-in" style="width:<?= (int)$loyalty['progress'] ?>%;"></div></div>
      </div>
      <?php else: ?>
      <div class="loy-max">已达最高等级「<?= e($loyalty['level']['name']) ?>」，感谢您的长期支持。</div>
      <?php endif; ?>
      <?php if (!empty($rebookTours)): ?>
      <div class="loy-rebook">
        <div class="loy-rebook-title">最近预订线路 · 一键再订</div>
        <div class="loy-rebook-list">
          <?php foreach ($rebookTours as $rt): $rp = (int)($rt['proid'] ?? 0); if ($rp <= 0) { continue; } ?>
          <div class="loy-rebook-item">
            <a class="loy-rebook-name" href="<?= e($rt['detail_url'] ?? ('/tour?id=' . $rp)) ?>" title="<?= e($rt['tourtitle'] ?: ($rt['ordername'] ?: ('线路#' . $rp))) ?>"><?= e($rt['tourtitle'] ?: ($rt['ordername'] ?: ('线路#' . $rp))) ?></a>
            <a class="loy-rebook-btn" href="/book?id=<?= $rp ?>">再次预订</a>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>
      <div class="loy-note">积分与等级按已支付订单实时统计，当前为只读展示；积分抵扣 / 兑换 / 优惠券将在支付与营销规则就绪后开放。</div>
    </section>
    <?php endif; ?>
    <section class="form-card">
      <div class="profile-head">
        <img class="profile-avatar" src="<?= e($avatar ?: $defaultAvatar) ?>" alt="头像">
        <div>
          <div class="profile-name"><?= e($me['ushowname'] ?: $me['uinputname']) ?></div>
          <div class="profile-sub">用户名：<?= e($me['uinputname']) ?></div>
        </div>
      </div>
      <div class="meta-grid" style="margin-top:18px;">
        <div class="meta-item"><span class="meta-label">证件类型</span><span class="meta-value"><?= e($me['zhengjian']) ?></span></div>
        <div class="meta-item"><span class="meta-label">证件号码</span><span class="meta-value"><?= e($me['zhengjianhao']) ?></span></div>
        <div class="meta-item"><span class="meta-label">真实姓名</span><span class="meta-value"><?= e($me['ushowname']) ?></span></div>
        <div class="meta-item"><span class="meta-label">性别</span><span class="meta-value"><?= e($me['xingbie']) ?></span></div>
        <div class="meta-item"><span class="meta-label">出生日期</span><span class="meta-value"><?= e($me['chusheng']) ?></span></div>
        <div class="meta-item"><span class="meta-label">联系电话</span><span class="meta-value"><?= e($me['dianhua']) ?></span></div>
        <div class="meta-item"><span class="meta-label">手机</span><span class="meta-value"><?= e($me['shouji']) ?></span></div>
        <div class="meta-item"><span class="meta-label">传真</span><span class="meta-value"><?= e($me['chuanzhen']) ?></span></div>
        <div class="meta-item"><span class="meta-label">邮件</span><span class="meta-value"><?= e($me['youxiang']) ?></span></div>
        <div class="meta-item"><span class="meta-label">QQ</span><span class="meta-value"><?= e($me['qqhao']) ?></span></div>
        <div class="meta-item"><span class="meta-label">MSN</span><span class="meta-value"><?= e($me['msnhao']) ?></span></div>
        <div class="meta-item"><span class="meta-label">邮编</span><span class="meta-value"><?= e($me['youbian']) ?></span></div>
        <div class="meta-item full"><span class="meta-label">具体地址</span><span class="meta-value"><?= e($me['dizhi']) ?></span></div>
        <?php if (!empty($me['jieshao'])): ?>
        <div class="meta-item full"><span class="meta-label">自我介绍</span><span class="meta-value"><?= e($me['jieshao']) ?></span></div>
        <?php endif; ?>
      </div>
      <div class="form-actions">
        <a class="btn btn-ghost" href="/member?act=myinfo">修改个人资料</a>
        <form method="post" action="/member?act=logout" style="display:inline;" onsubmit="return confirm('确定退出登录吗？');">
          <input type="hidden" name="do" value="logout">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-ghost">退出登录</button>
        </form>
      </div>
    </section>
  </div>
</div>
