<?php
// 公司介绍单页管理：编辑 menu_function 下 CK05 子页标题与正文
?>
<div class="card">
  <h3 style="margin-bottom:14px;color:#3d5a80;">公司介绍管理</h3>
  <?php if (!empty($aboutError)): ?><div class="err"><?= e($aboutError) ?></div><?php endif; ?>
  <?php if (!empty($aboutOk)): ?><div class="muted" style="color:#2a7f3d;margin-bottom:10px;">保存成功</div><?php endif; ?>
  <p class="muted" style="margin-bottom:14px;">编辑左侧公司介绍各单页的标题与正文，正文可直接粘贴 Word，保留表格/图片/格式。保存后前台对应页面即时生效。</p>

  <?php foreach ($nodes as $n): ?>
  <form method="post" action="/admin/" style="margin-bottom:22px;border:1px solid #e3e8ee;border-radius:6px;padding:14px;">
    <input type="hidden" name="do" value="about_save">
    <?= csrf_field() ?>
    <input type="hidden" name="pkid" value="<?= e($n['pkid']) ?>">
    <div class="form-row">
      <label>页面标题</label>
      <input type="text" name="cname" value="<?= e($n['cname'] ?? '') ?>" style="max-width:320px;">
      <a class="muted" href="/page?pkid=<?= e($n['pkid']) ?>" target="_blank" style="margin-left:10px;">查看前台</a>
    </div>
    <div class="form-row">
      <label>正文</label>
      <textarea class="richeditor" name="newcontent" rows="8"><?= e($n['newcontent'] ?? '') ?></textarea>
    </div>
    <button class="btn" type="submit">保存「<?= e($n['cname'] ?? '') ?>」</button>
  </form>
  <?php endforeach; ?>
</div>
