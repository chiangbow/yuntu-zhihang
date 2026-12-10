<?php
// 会员体系未开放提示页
?>
<section class="card empty" style="margin-top:20px;">
  <h3 style="margin-bottom:12px;">会员中心</h3>
  <?php foreach ($errors ?? [] as $er): ?>
  <p style="color:var(--red);margin-bottom:8px;"><?= e($er) ?></p>
  <?php endforeach; ?>
  <p style="color:var(--muted);font-size:14px;line-height:1.8;">
    会员注册与登录功能当前暂未开放。您仍可直接在本站查询线路并提交预订，如需协助可通过页面联系方式咨询工作人员。
  </p>
</section>
