<?php
// 修改个人资料（含头像上传）
$avatar = asset_url($me['imgpath'] ?? '');
$zhiyeOpts = ['职员','经理','总监','主管','会计','教师','医生','护士','工程师','司机','秘书','编辑','记者','设计师','翻译','律师','学生','退休','工人','农民','军人','其他'];
$xueliOpts = ['研究生','大学本科','大学专科','中专','高中','初中','职高','博士'];
$zjOpts = ['身份证','港澳通行证','军官证','护照','其他'];
?>

<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span><span class="current">修改个人资料</span>
</nav>

<div class="detail-layout" style="margin-top:18px;">
  <aside class="detail-side"><?php require __DIR__ . '/../partials/member_left.php'; ?></aside>
  <div class="detail-main">
    <section class="form-card">
      <?php if (!empty($done)): ?><div class="form-errors" style="background:#eef9ec;border-color:#c6e8bf;color:#2e7d32;"><?= e($done) ?></div><?php endif; ?>
      <?php if ($errors): ?><div class="form-errors"><?php foreach ($errors as $er): ?><div><?= e($er) ?></div><?php endforeach; ?></div><?php endif; ?>
      <form method="post" action="/member?act=myinfo" enctype="multipart/form-data">
        <input type="hidden" name="do" value="profile">
        <?= csrf_field() ?>
        <div class="profile-head">
          <span id="previewSmallImage">
            <?php if ($avatar): ?><img class="profile-avatar" src="<?= e($avatar) ?>" alt="头像"><?php endif; ?>
          </span>
          <div class="form-item" style="flex:1;">
            <label>更换头像</label>
            <input type="file" name="avatar" accept="image/*">
          </div>
        </div>
        <div class="form-grid" style="margin-top:18px;">
          <div class="form-item">
            <label>用户名</label>
            <input value="<?= e($me['uinputname']) ?>" disabled>
          </div>
          <div class="form-item">
            <label>证件类型</label>
            <select name="zhengjian">
              <?php foreach ($zjOpts as $zj): ?>
              <option value="<?= $zj ?>" <?= ($me['zhengjian'] ?? '') === $zj ? 'selected' : '' ?>><?= $zj ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-item">
            <label>证件号码</label>
            <input maxlength="50" name="zhengjianhao" value="<?= e($me['zhengjianhao'] ?? '') ?>">
          </div>
          <div class="form-item">
            <label><span class="req">*</span>真实姓名</label>
            <input maxlength="50" name="ushowname" value="<?= e($me['ushowname'] ?? '') ?>">
          </div>
          <div class="form-item">
            <label>性别</label>
            <select name="xingbie">
              <?php foreach (['男','女','保密'] as $xb): ?>
              <option value="<?= $xb ?>" <?= ($me['xingbie'] ?? '保密') === $xb ? 'selected' : '' ?>><?= $xb ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-item">
            <label>出生日期</label>
            <input maxlength="20" name="chusheng" value="<?= e($me['chusheng'] ?? '') ?>">
          </div>
          <div class="form-item">
            <label>联系电话</label>
            <input maxlength="30" name="dianhua" value="<?= e($me['dianhua'] ?? '') ?>">
          </div>
          <div class="form-item">
            <label><span class="req">*</span>手机</label>
            <input maxlength="25" name="shouji" value="<?= e($me['shouji'] ?? '') ?>">
          </div>
          <div class="form-item">
            <label>传真</label>
            <input maxlength="25" name="chuanzhen" value="<?= e($me['chuanzhen'] ?? '') ?>">
          </div>
          <div class="form-item">
            <label><span class="req">*</span>电子邮件</label>
            <input maxlength="50" name="youxiang" value="<?= e($me['youxiang'] ?? '') ?>">
          </div>
          <div class="form-item">
            <label>QQ</label>
            <input maxlength="50" name="qqhao" value="<?= e($me['qqhao'] ?? '') ?>">
          </div>
          <div class="form-item">
            <label>MSN</label>
            <input maxlength="50" name="msnhao" value="<?= e($me['msnhao'] ?? '') ?>">
          </div>
          <div class="form-item">
            <label>具体地址</label>
            <input maxlength="25" name="dizhi" value="<?= e($me['dizhi'] ?? '') ?>">
          </div>
          <div class="form-item">
            <label>邮编</label>
            <input maxlength="6" name="youbian" value="<?= e($me['youbian'] ?? '') ?>">
          </div>
          <div class="form-item">
            <label>职业</label>
            <select name="zhiye">
              <option value="">请选择</option>
              <?php foreach ($zhiyeOpts as $zy): ?>
              <option value="<?= $zy ?>" <?= ($me['zhiye'] ?? '') === $zy ? 'selected' : '' ?>><?= $zy ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-item">
            <label>学历</label>
            <select name="xueli">
              <option value="">请选择</option>
              <?php foreach ($xueliOpts as $xl): ?>
              <option value="<?= $xl ?>" <?= ($me['xueli'] ?? '') === $xl ? 'selected' : '' ?>><?= $xl ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-item">
            <label>婚姻状况</label>
            <select name="hunyin">
              <?php foreach (['已婚','未婚','保密'] as $hy): ?>
              <option value="<?= $hy ?>" <?= ($me['hunyin'] ?? '保密') === $hy ? 'selected' : '' ?>><?= $hy ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-item full">
            <label>自我介绍</label>
            <textarea rows="5" name="jieshao"><?= e($me['jieshao'] ?? '') ?></textarea>
          </div>
        </div>
        <div class="form-actions">
          <button type="submit" class="btn">保存资料</button>
          <a class="btn btn-ghost" href="/member?act=account">返回查看</a>
        </div>
      </form>
      <script>
      (function () {
        var input = document.querySelector('input[name="avatar"]');
        var box = document.getElementById('previewSmallImage');
        if (!input || !box) return;
        input.addEventListener('change', function () {
          var f = input.files && input.files[0];
          if (!f) return;
          if (!/^image\//.test(f.type)) { alert('请选择图片文件（JPG/PNG/GIF/WEBP）'); input.value = ''; return; }
          if (f.size > 5 * 1024 * 1024) { alert('图片大小不能超过 5MB'); input.value = ''; return; }
          var reader = new FileReader();
          reader.onload = function (e) {
            box.innerHTML = '<img class="profile-avatar" src="' + e.target.result + '" alt="头像预览">';
          };
          reader.readAsDataURL(f);
        });
      })();
      </script>
    </section>
  </div>
</div>
