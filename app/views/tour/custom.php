<?php
// 定制旅游页（复刻国青在线预约）：Hero 横幅 → 引用标语 → 左四条卖点 / 右定制表单
$points = [
    ['01', '定制路线', '为您定制专属路线，安心又放心'],
    ['02', '便利快捷', '24小时专人对接，随时预约'],
    ['03', '多条路线', '路线全自选，随心挑选'],
    ['04', '贴心服务', '高端酒店，全程直飞，管家式服务'],
];
?>

<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span><span class="current">定制旅游</span>
</nav>

<!-- Hero 横幅 -->
<section class="custom-hero">
  <div class="custom-hero-inner">
    <h1>专属定制，为您规划每一段旅程</h1>
    <p>1对1顾问对接 · 全程跟团 · 按您的目的地与喜好量身安排</p>
  </div>
</section>

<?php if ($done): ?>
<section class="detail-section" style="text-align:center;padding:46px 22px;">
  <div style="font-size:26px;font-weight:700;color:var(--blue);margin-bottom:10px;">预约提交成功</div>
  <p>您的定制需求已收到，咨询编号：<b><?= e((string)$orderNo) ?></b></p>
  <p>专属顾问将尽快与您联络，为您规划专属路线。</p>
  <div class="form-actions" style="justify-content:center;">
    <a class="btn" href="/">返回首页</a>
    <a class="btn btn-ghost" href="/custom">再填一份</a>
  </div>
</section>
<?php else: ?>

<div class="custom-layout">
  <!-- 左侧四条卖点 -->
  <aside class="custom-points">
    <?php foreach ($points as [$no, $title, $desc]): ?>
    <div class="custom-point">
      <span class="cp-no"><?= e($no) ?></span>
      <div class="cp-text">
        <div class="cp-title"><?= e($title) ?></div>
        <div class="cp-desc"><?= e($desc) ?></div>
      </div>
    </div>
    <?php endforeach; ?>
  </aside>

  <!-- 右侧定制表单 -->
  <section class="form-card">
    <h3>专属定制预约</h3>
    <p class="form-tip">填写以下信息，专属顾问将为您了解需求、定制路线</p>
    <?php if ($errors): ?><div class="form-errors"><?php foreach ($errors as $er): ?><div><?= e($er) ?></div><?php endforeach; ?></div><?php endif; ?>
    <form method="post" action="/custom">
      <?= csrf_field() ?>
      <div class="form-grid">
        <div class="form-item">
          <label><span class="req">*</span>联系人</label>
          <input name="xingming" maxlength="30" value="<?= e($in['xingming'] ?? '') ?>" placeholder="请输入您的姓名">
        </div>
        <div class="form-item">
          <label><span class="req">*</span>联系方式</label>
          <input name="dianhua" maxlength="30" value="<?= e($in['dianhua'] ?? '') ?>" placeholder="手机或固定电话">
        </div>
        <div class="form-item">
          <label><span class="req">*</span>出行人数</label>
          <input name="renshu" maxlength="10" value="<?= e($in['renshu'] ?? '') ?>" placeholder="如：2大1小">
        </div>
        <div class="form-item">
          <label>旅游地点</label>
          <input name="mudidi" maxlength="50" value="<?= e($in['mudidi'] ?? '') ?>" placeholder="想去的目的地 / 国家地区">
        </div>
        <div class="form-item full">
          <label>留言备注</label>
          <textarea name="remark" rows="4" maxlength="150" placeholder="出行时间、预算、行程偏好、特殊需求等（选填）"><?= e($in['remark'] ?? '') ?></textarea>
        </div>
        <div class="form-item full">
          <label><span class="req">*</span>图形验证码</label>
          <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
            <input name="captcha" maxlength="4" autocomplete="off" placeholder="输入右图字符" style="max-width:170px;">
            <img src="/captcha?t=<?= time() ?>" alt="图形验证码" title="看不清？点击刷新" onclick="this.src='/captcha?t='+Date.now()" style="height:42px;border:1px solid #ccc;border-radius:4px;cursor:pointer;background:#f4f7fb;">
          </div>
        </div>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn">提交预约</button>
      </div>
    </form>
  </section>
</div>
<?php endif; ?>
