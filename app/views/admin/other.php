<?php
// 其他设置（系统设置分组，仅超级管理员）：会员体系 + 邮件发送（SMTP）
// 由 public/admin/index.php 的 case 'other' 渲染。
$memberOpen = !empty($memberOpen);
$forgotAntiEnum = !empty($forgotAntiEnum);
$reservedNamesRaw = (string)($reservedNamesRaw ?? '');
$reservedBuiltin = $reservedBuiltin ?? [];
$otherOk = !empty($otherOk);
$smtp = $smtp ?? [];
$smtpOk = !empty($smtpOk);
$smtpTestOk = !empty($smtpTestOk);
$smtpErr = (string)($smtpErr ?? '');
$pixabay = $pixabay ?? [];
$pixabayOk = !empty($pixabayOk);
$pixabayTestOk = !empty($pixabayTestOk);
$pixabayErr = (string)($pixabayErr ?? '');
?>
<style>
/* SMTP 主表单：两列网格，每行两个字段，控件约半宽 */
.smtp-grid { display: grid; grid-template-columns: 1fr 1fr; column-gap: 18px; }
.smtp-grid .form-row { margin-bottom: 14px; min-width: 0; }
.smtp-grid .form-row > input,
.smtp-grid .form-row > select { width: 100%; max-width: 100%; }
.smtp-grid .smtp-port-row { display: flex; gap: 8px; align-items: center; }
.smtp-grid .smtp-port-row input[type="text"] { flex: 0 0 96px; width: 96px; }
.smtp-grid .smtp-port-row select { flex: 1 1 auto; width: auto; min-width: 0; }
/* SMTP 测试邮件行（网格外，保持一行） */
.card-smtp .smtp-test-row { flex: 0 0 auto; }
.card-smtp .smtp-test-row input[type="email"] { width: 300px; max-width: 100%; }
/* Pixabay：Key 输入框 + 保存 + 测试 合并同一行（两个独立 form，后端路由不变） */
.pixabay-inline { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
.pixabay-inline form { margin: 0; }
.pixabay-key-form { flex: 1 1 auto; min-width: 0; }
.pixabay-key-form .form-row { margin: 0; display: flex; gap: 10px; align-items: center; }
.pixabay-key-form .form-row label { margin: 0; white-space: nowrap; flex: 0 0 auto; }
.pixabay-key-form .form-row input { flex: 1 1 auto; min-width: 180px; width: auto; max-width: none; }
.pixabay-test-form { flex: 0 0 auto; }
[id^="card-"] { scroll-margin-top: 12px; }
@media (max-width: 640px) {
  .smtp-grid { grid-template-columns: 1fr; }
  .pixabay-key-form .form-row { flex-wrap: wrap; }
}
</style>
<div class="card" id="card-member" style="max-width:760px;">
  <h3 style="color:#3d5a80;margin-bottom:6px;">其他设置</h3>
  <div class="muted" style="margin-bottom:14px;font-size:12px;line-height:1.8;">
    会员注册与找回策略、邮件发送（SMTP）集中在此；本页仅超级管理员可访问，普通管理员不可见、不可提交。
  </div>
  <?php if ($otherOk): ?><div style="color:#1a7f37;margin-bottom:12px;">其他设置已保存。</div><?php endif; ?>

  <form method="post" action="/admin/">
    <input type="hidden" name="do" value="other_save">
    <?= csrf_field() ?>

    <h4 style="margin:6px 0 12px;color:#333;">会员体系</h4>
    <div class="form-row">
      <label style="display:flex;align-items:center;gap:8px;font-weight:normal;">
        <input type="checkbox" name="member_open" value="1" style="width:auto;" <?= $memberOpen ? 'checked' : '' ?>>
        启用前台会员注册与登录（关闭后前台不再提供注册 / 登录入口，后台会员与订单查看不受影响）
      </label>
    </div>
    <div class="form-row">
      <label style="display:flex;align-items:center;gap:8px;font-weight:normal;">
        <input type="checkbox" name="member_forgot_anti_enum" value="1" style="width:auto;" <?= $forgotAntiEnum ? 'checked' : '' ?>>
        找回密码防枚举模式（开启后，账号不存在 / 邮箱不匹配时前台统一提示“若该账号存在且邮箱匹配，重置链接已发送”，不暴露账号与邮箱是否存在；关闭则显示具体原因，便于会员自助纠正）
      </label>
    </div>
    <div class="form-row" style="align-items:flex-start;">
      <label style="display:block;font-weight:normal;width:100%;">
        前台注册保留用户名（额外黑名单，每行一个，也可用逗号 / 空格 / 分号分隔；不区分大小写，保存后立即对会员注册生效）
        <textarea name="member_reserved_names" rows="4" style="width:100%;margin-top:6px;font-family:Consolas,monospace;" placeholder="例如：vip、admin2、service2；每行一个或用逗号分隔；系统内置保留名无需在此重复"><?= e($reservedNamesRaw) ?></textarea>
      </label>
    </div>
    <div class="form-row">
      <div class="muted" style="line-height:1.8;font-size:12px;">
        系统内置保留名（始终拦截，后台不可删除）：<?= implode('、', array_map('e', $reservedBuiltin)) ?>。<br>
        后台管理员账号（如 admin、administrator）已由「跨表撞名校验」单独拦截；本框仅用于追加禁止前台会员注册的用户名。
      </div>
    </div>

    <div style="margin-top:14px;">
      <button class="btn" type="submit">保存会员设置</button>
    </div>
  </form>
</div>

<div class="card" id="card-captcha" style="max-width:760px;margin-top:18px;">
  <h3 style="color:#3d5a80;margin-bottom:14px;">登录验证码（前后台）</h3>
  <?php if (!empty($captchaOk)): ?><div style="color:#1a7f37;margin-bottom:12px;">验证码设置已保存。</div><?php endif; ?>
  <form method="post" action="/admin/">
    <input type="hidden" name="do" value="captcha_save">
    <?= csrf_field() ?>
    <div class="form-row">
      <label style="display:flex;align-items:center;gap:8px;font-weight:normal;">
        <input type="checkbox" name="admin_captcha_enabled" value="1" style="width:auto;" <?= !empty($adminCaptcha) ? 'checked' : '' ?>>
        开启后台管理员登录图形验证码（关闭后后台登录不再校验验证码，建议仅在本机调试时关闭）
      </label>
    </div>
    <div class="form-row">
      <label style="display:flex;align-items:center;gap:8px;font-weight:normal;">
        <input type="checkbox" name="member_captcha_enabled" value="1" style="width:auto;" <?= !empty($memberCaptcha) ? 'checked' : '' ?>>
        开启前台会员登录验证码（同时作用于会员登录、注册、找回密码；关闭后前台不再校验图形验证码）
      </label>
    </div>
    <div style="margin-top:14px;">
      <button class="btn" type="submit">保存验证码设置</button>
    </div>
  </form>
</div>

<div class="card card-smtp" id="card-smtp" style="max-width:760px;margin-top:18px;">
  <h3 style="color:#3d5a80;margin-bottom:14px;">邮件发送（SMTP）</h3>
  <?php if ($smtpOk): ?><div style="color:#1a7f37;margin-bottom:12px;">SMTP 配置已保存。</div><?php endif; ?>
  <?php if ($smtpTestOk): ?><div style="color:#1a7f37;margin-bottom:12px;">测试邮件已发送，请查收（含垃圾邮件文件夹）。</div><?php endif; ?>
  <?php if ($smtpErr !== ''): ?><div style="color:#c0392b;margin-bottom:12px;white-space:pre-wrap;">测试失败：<?= e($smtpErr) ?></div><?php endif; ?>

  <form method="post" action="/admin/">
    <input type="hidden" name="do" value="smtp_save">
    <?= csrf_field() ?>
    <div class="smtp-grid">
    <div class="form-row"><label>SMTP 服务器</label>
      <input type="text" name="smtp_host" value="<?= e((string)($smtp['smtp_host'] ?? '')) ?>" placeholder="如 smtp.qq.com / smtp.163.com">
    </div>
    <div class="form-row"><label>端口 / 加密方式</label>
      <div class="smtp-port-row">
        <input type="text" name="smtp_port" value="<?= e((string)($smtp['smtp_port'] ?? '465')) ?>" placeholder="465 / 587 / 25">
        <select name="smtp_secure">
          <?php foreach (['ssl' => 'SSL（465，推荐）', 'tls' => 'STARTTLS（587）', 'none' => '不加密（25）'] as $secVal => $secLabel): ?>
            <option value="<?= e($secVal) ?>" <?= (($smtp['smtp_secure'] ?? 'ssl') === $secVal) ? 'selected' : '' ?>><?= e($secLabel) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="form-row"><label>发信账号</label>
      <input type="text" name="smtp_user" value="<?= e((string)($smtp['smtp_user'] ?? '')) ?>" placeholder="如 你的邮箱@qq.com">
    </div>
    <div class="form-row"><label>授权码 / 密码</label>
      <input type="password" name="smtp_pass" autocomplete="new-password" placeholder="<?= !empty($smtp['smtp_pass_set']) ? '已保存，留空表示不修改' : '邮箱授权码（通常不是登录密码）' ?>">
    </div>
    <div class="form-row"><label>发件邮箱</label>
      <input type="text" name="smtp_from" value="<?= e((string)($smtp['smtp_from'] ?? '')) ?>" placeholder="通常与发信账号一致">
    </div>
    <div class="form-row"><label>发件人名称</label>
      <input type="text" name="smtp_from_name" value="<?= e((string)($smtp['smtp_from_name'] ?? '本站')) ?>" placeholder="如 云途智航">
    </div>
    </div><!-- /.smtp-grid -->
    <div style="margin-top:14px;">
      <button class="btn" type="submit">保存 SMTP 配置</button>
    </div>
  </form>

  <hr style="margin:20px 0;border:none;border-top:1px solid #eee;">
  <form method="post" action="/admin/" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">
    <input type="hidden" name="do" value="smtp_test">
    <?= csrf_field() ?>
    <div class="form-row smtp-test-row" style="margin:0;min-width:240px;">
      <label>发送测试邮件到</label>
      <input type="email" name="test_email" placeholder="输入可正常收信的邮箱">
    </div>
    <button class="btn btn-ghost" type="submit">发送测试邮件</button>
  </form>
  <div class="muted" style="margin-top:12px;line-height:1.8;font-size:12px;">
    提示：QQ / 163 等邮箱需先在邮箱设置中开启 SMTP 服务并使用「授权码」（非登录密码）；请先保存配置，再发送测试邮件。找回密码邮件在 SMTP 配置完整后自动发出；未配置时，本机调试环境会在找回页直接显示重置链接。
  </div>
</div>

<div class="card card-pixabay" id="card-pixabay" style="max-width:760px;margin-top:18px;">
  <h3 style="color:#3d5a80;margin-bottom:14px;">封面图源 Pixabay（新建线路自动配图）</h3>
  <?php if (!empty($pixabayOk)): ?><div style="color:#1a7f37;margin-bottom:12px;">Pixabay API Key 已保存。</div><?php endif; ?>
  <?php if (!empty($pixabayTestOk)): ?><div style="color:#1a7f37;margin-bottom:12px;">连接测试成功，Pixabay 可用。</div><?php endif; ?>
  <?php if (!empty($pixabayErr)): ?><div style="color:#c0392b;margin-bottom:12px;white-space:pre-wrap;">测试失败：<?= e($pixabayErr) ?></div><?php endif; ?>

  <div class="pixabay-inline">
    <form method="post" action="/admin/" class="pixabay-key-form">
      <input type="hidden" name="do" value="pixabay_save">
      <?= csrf_field() ?>
      <div class="form-row">
        <label for="pixabay_api_key">Pixabay API Key</label>
        <input type="password" id="pixabay_api_key" name="pixabay_api_key" autocomplete="new-password"
          placeholder="<?= !empty($pixabay['pixabay_key_set']) ? '已保存（尾号 ' . e((string)($pixabay['pixabay_key_tail'] ?? '')) . '），留空表示不修改' : '粘贴 Pixabay API Key' ?>">
        <button class="btn" type="submit">保存 API Key</button>
      </div>
    </form>
    <form method="post" action="/admin/" class="pixabay-test-form">
      <input type="hidden" name="do" value="pixabay_test">
      <?= csrf_field() ?>
      <button class="btn btn-ghost" type="submit">测试连接</button>
    </form>
  </div>

  <div style="margin-top:12px;">
    <a class="btn" href="/admin/?a=pixabay_log">查看图片使用记录 / 导出 CSV</a>
    <span class="muted" style="margin-left:10px;font-size:12px;">记录每张图在本站的使用位置（线路封面、首页导航弹层等），同图用于多处则多行，便于 Pixabay 侵权通知时全局反查。</span>
  </div>

  <div class="muted" style="margin-top:14px;line-height:1.9;font-size:12px;background:#f7f9fb;border:1px solid #e8e8e8;border-radius:8px;padding:12px 14px;">
    <b style="color:#333;">如何免费注册并获取 API Key：</b>
    <ol style="margin:8px 0 0 20px;padding:0;">
      <li>打开 Pixabay 官网 <a href="https://pixabay.com/" target="_blank" rel="noopener noreferrer">https://pixabay.com/</a>，点击右上角「注册 / Sign up」，用邮箱或 Google 账号免费注册并完成邮箱验证。</li>
      <li>登录后打开 API 文档页 <a href="https://pixabay.com/api/docs/" target="_blank" rel="noopener noreferrer">https://pixabay.com/api/docs/</a>（也可点右上角头像 → Account settings → API Keys）。</li>
      <li>在页面顶部「Your API key」处复制一串形如 <code>58897293-f59ed7dc-xxxx-xxxxxxxxxxxx</code> 的密钥。</li>
      <li>粘贴到上方输入框，点击「保存 API Key」，再点「测试连接」确认可用。</li>
    </ol>
    <div style="margin-top:8px;">说明：Pixabay 免费额度与请求频率限制以其官网为准；Key 仅保存在本站数据库，用于新建线路时自动下载封面，请勿公开泄露，若泄露可在 Pixabay 账户页重置。新建线路保存时，若未手动上传封面，系统会先按目的地、再按国内 / 国际 / 周边通用风景自动取图；全部取不到时回退系统默认封面，不影响线路保存。</div>
  </div>
</div>

<div class="card" id="card-notify" style="max-width:760px;margin-top:18px;">
  <style>
    .notify-log-table{width:100%;border-collapse:collapse;font-size:12px;}
    .notify-log-table th,.notify-log-table td{border:1px solid #e8e8e8;padding:6px 8px;text-align:left;vertical-align:top;}
    .notify-log-table th{background:#f7f9fb;color:#333;white-space:nowrap;}
  </style>
  <h3 style="color:#3d5a80;margin-bottom:14px;">订单通知通道（邮件 / 短信）</h3>
  <?php if (!empty($notifyOk)): ?><div style="color:#1a7f37;margin-bottom:12px;">通知通道设置已保存。</div><?php endif; ?>
  <div class="muted" style="margin-bottom:14px;font-size:12px;line-height:1.8;">
    订单确认、合同、支付、确认单、取消等站内消息写入后，按下列开关向会员发送邮件 / 短信。<b>两个通道均为付费 / 外部依赖，默认关闭</b>；关闭时不调用任何通道、不产生发送记录。当前无短信 API 与 SMTP 凭证时，可保持「虚拟发送」跑通流程（只写记录、不联网、不产生费用）。
  </div>

  <form method="post" action="/admin/">
    <input type="hidden" name="do" value="notify_save">
    <?= csrf_field() ?>

    <h4 style="margin:6px 0 12px;color:#333;">邮件通知（SMTP）</h4>
    <div class="form-row">
      <label style="display:flex;align-items:center;gap:8px;font-weight:normal;">
        <input type="checkbox" name="notify_email_enabled" value="1" style="width:auto;" <?= !empty($notifyCfg['notify_email_enabled']) ? 'checked' : '' ?>>
        开启订单状态邮件通知（需先在上方配置并保存 SMTP；SMTP 未配置时仅写虚拟发送记录，不会实际外发）
      </label>
    </div>

    <h4 style="margin:18px 0 12px;color:#333;">短信通知（付费通道）</h4>
    <div class="form-row">
      <label style="display:flex;align-items:center;gap:8px;font-weight:normal;">
        <input type="checkbox" name="notify_sms_enabled" value="1" style="width:auto;" <?= !empty($notifyCfg['notify_sms_enabled']) ? 'checked' : '' ?>>
        开启订单状态短信通知（<b>付费</b>，默认关闭；当前虚拟驱动不产生短信费用，接入真实服务商后按其计费）
      </label>
    </div>
    <div class="form-row"><label>短信服务商</label>
      <select name="sms_provider" style="max-width:320px;">
        <?php foreach (SmsSender::PROVIDERS as $pVal => $pLabel): ?>
          <option value="<?= e($pVal) ?>" <?= (($notifyCfg['sms_provider'] ?? 'mock') === $pVal) ? 'selected' : '' ?>><?= e($pLabel) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-row"><label>AccessKey / API Key</label>
      <input type="text" name="sms_access_key" value="<?= e((string)($notifyCfg['sms_access_key'] ?? '')) ?>" placeholder="真实服务商凭证（虚拟模式可留空）">
    </div>
    <div class="form-row"><label>Secret / 密钥</label>
      <input type="password" name="sms_secret" autocomplete="new-password" placeholder="<?= !empty($notifyCfg['sms_secret_set']) ? '已保存，留空表示不修改' : '真实服务商密钥（虚拟模式可留空）' ?>">
    </div>
    <div class="form-row"><label>短信签名</label>
      <input type="text" name="sms_sign" value="<?= e((string)($notifyCfg['sms_sign'] ?? '')) ?>" placeholder="如 云途智航（需与服务商审核一致）">
    </div>
    <div class="form-row"><label>短信模板编号</label>
      <input type="text" name="sms_template_code" value="<?= e((string)($notifyCfg['sms_template_code'] ?? '')) ?>" placeholder="服务商审核通过的模板 ID（虚拟模式可留空）">
    </div>
    <div class="muted" style="font-size:12px;line-height:1.8;margin-bottom:10px;">
      说明：选择「虚拟发送」时不联网、不扣费，仅在下方记录中生成 mock 记录；阿里云 / 腾讯云真实驱动待取得 API 凭证与签名模板后补充，当前选择会明确记为「驱动未接入」，不会假装发送成功。
    </div>
    <div style="margin-top:14px;">
      <button class="btn" type="submit">保存通知通道设置</button>
    </div>
  </form>

  <hr style="margin:20px 0;border:none;border-top:1px solid #eee;">
  <h4 style="margin:0 0 10px;color:#333;">最近通知发送记录（最多 30 条）</h4>
  <?php if (empty($notifyLogs)): ?>
    <div class="muted" style="font-size:13px;">暂无记录。两个通道开关均关闭时不会产生记录；开启并触发订单事件后在此显示。</div>
  <?php else: ?>
  <div class="table-wrap">
    <table class="notify-log-table">
      <thead><tr>
        <th>时间</th><th>会员</th><th>订单</th><th>通道</th><th>事件</th><th>目标</th><th>状态</th><th>驱动</th><th>说明</th>
      </tr></thead>
      <tbody>
      <?php foreach ($notifyLogs as $log):
        $stMap = [
          'mock'    => ['虚拟', '#b45309', '#fef3c7'],
          'sent'    => ['成功', '#0c8575', '#e6f7f1'],
          'failed'  => ['失败', '#c0392b', '#fdecea'],
          'skipped' => ['跳过', '#666666', '#f2f2f2'],
        ];
        [$stText, $stColor, $stBg] = $stMap[$log['status']] ?? [$log['status'], '#666666', '#f2f2f2'];
      ?>
        <tr>
          <td style="white-space:nowrap;"><?= e($log['created_at']) ?></td>
          <td>#<?= (int)$log['member_id'] ?></td>
          <td><?= (int)$log['order_id'] > 0 ? '<a href="/order?act=detail&id=' . (int)$log['order_id'] . '">#' . (int)$log['order_id'] . '</a>' : '—' ?></td>
          <td><?= $log['channel'] === 'email' ? '邮件' : ($log['channel'] === 'sms' ? '短信' : e($log['channel'])) ?></td>
          <td><?= e($log['event_type']) ?></td>
          <td><?= e($log['target']) ?></td>
          <td><span style="display:inline-block;padding:1px 8px;border-radius:10px;font-size:12px;background:<?= $stBg ?>;color:<?= $stColor ?>;white-space:nowrap;"><?= e($stText) ?></span></td>
          <td><?= e($log['driver']) ?></td>
          <td style="color:#888;max-width:260px;"><?= e($log['error']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<?php // 屏蔽词管理已并入「其他设置」页（原侧边栏独立菜单已移除）；$words/$bwError/$bwOk 由 other 分支注入 ?>
<div id="card-blockwords" style="max-width:760px;margin-top:18px;">
  <?php include __DIR__ . '/blockwords.php'; ?>
</div>
