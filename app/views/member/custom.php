<?php
// 会员中心 · 我的定制咨询列表（#406 F，只读；数据由 CustomInquiry::memberList 按本人过滤）
$inquiries = $inquiries ?? [];
$listErr = $listErr ?? '';
$ciStatusMap = CustomInquiry::statusMap();
$ciBadge = [
    'new' => '#3d5a80', 'contacted' => '#1d6fb8', 'confirmed' => '#b25e09',
    'converted' => '#067647', 'closed' => '#8a97a5',
];
?>
<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span><span class="current">会员中心</span>
</nav>

<div class="detail-layout" style="margin-top:18px;">
  <aside class="detail-side"><?php require __DIR__ . '/../partials/member_left.php'; ?></aside>
  <div class="detail-main">
    <section class="card">
      <div class="section-head" style="margin-top:0;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
        <span class="section-title">我的定制咨询</span>
        <a class="btn" href="/custom">发起新定制</a>
      </div>

      <?php if ($listErr === 'notfound'): ?>
        <div style="background:#fef3f2;border:1px solid #fecdca;color:#b42318;padding:10px 14px;border-radius:6px;margin-bottom:14px;font-size:13px;">
          该咨询不存在或不属于当前登录账号。
        </div>
      <?php endif; ?>

      <?php if (!$inquiries): ?>
        <div class="ci-empty">
          <div class="ci-empty-ico">📝</div>
          <div>您还没有提交过定制咨询。</div>
          <a class="btn" href="/custom" style="margin-top:14px;">去提交定制需求</a>
        </div>
      <?php else: ?>
      <div class="ci-list">
        <?php foreach ($inquiries as $q):
          $st = (string)($q['status'] ?? 'new');
          $color = $ciBadge[$st] ?? '#8a97a5';
          $dest = trim((string)($q['destination'] ?? ''));
          $people = trim((string)($q['people_count'] ?? ''));
        ?>
        <a class="ci-item" href="/member?act=custom_view&id=<?= (int)$q['id'] ?>">
          <span class="ci-body">
            <span class="ci-title-row">
              <span class="ci-no"><?= e($q['inquiry_no'] ?: ('#' . $q['id'])) ?></span>
              <span class="ci-tag" style="background:<?= e($color) ?>;"><?= e($ciStatusMap[$st] ?? $st) ?></span>
            </span>
            <span class="ci-dest"><?= e($dest !== '' ? $dest : '未填写目的地') ?><?= $people !== '' ? ' · ' . e($people) : '' ?></span>
            <span class="ci-time">提交于 <?= e($q['created_at'] ?? '') ?></span>
          </span>
          <span class="ci-go">查看进度 ›</span>
        </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </section>
  </div>
</div>

<style>
.ci-list{display:flex;flex-direction:column;gap:10px;}
.ci-item{display:flex;gap:12px;align-items:center;padding:14px 16px;border:1px solid #e8e8e8;border-radius:var(--radius-sm,8px);background:var(--card,#fff);text-decoration:none;color:inherit;transition:border-color .15s,background .15s;}
a.ci-item:hover{border-color:var(--orange,#f08a24);background:var(--orange-soft,#fff7ed);}
.ci-body{display:block;min-width:0;flex:1;}
.ci-title-row{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:5px;}
.ci-no{font-weight:600;color:var(--ink,#222);font-size:14px;font-family:monospace;}
.ci-tag{display:inline-block;padding:1px 10px;border-radius:10px;font-size:12px;line-height:1.7;color:#fff;}
.ci-dest{display:block;color:var(--text,#444);font-size:13px;line-height:1.7;}
.ci-time{display:block;color:#999;font-size:12px;margin-top:3px;}
.ci-go{flex:0 0 auto;color:var(--orange,#f08a24);font-size:13px;white-space:nowrap;}
.ci-empty{padding:48px 0;text-align:center;color:#999;}
.ci-empty-ico{font-size:34px;margin-bottom:10px;}
</style>
