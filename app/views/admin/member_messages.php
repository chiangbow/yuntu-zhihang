<?php
// 后台会员消息中心（#319）：单发 + 群发全部会员，仅站内信
// 写入 order_message（order_id=0, type=admin），不触发 Notifier 邮件/短信分发
$mmMembers = $members ?? [];
$mmHistory = $history ?? [];
$mmActive  = (int)($activeCount ?? 0);
$mmDone    = (int)($done ?? 0);
$mmErr     = trim((string)($err ?? ''));
?>
<style>
.mm-wrap{font-size:13px;color:#333}
.mm-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin:12px 0 4px}
@media (max-width:960px){.mm-grid{grid-template-columns:1fr}}
.mm-card{border:1px solid #e5e8eb;border-radius:8px;padding:16px 18px;background:#fff}
.mm-card h4{margin:0 0 10px;font-size:15px;color:#1f2d3d}
.mm-card .mm-tip{font-size:12.5px;color:#667085;margin:0 0 12px;line-height:1.7}
.mm-form label{display:block;font-size:12.5px;color:#475467;margin:10px 0 4px;font-weight:600}
.mm-form input[type=text],.mm-form select,.mm-form textarea{width:100%;box-sizing:border-box;border:1px solid #d0d5dd;border-radius:5px;padding:8px 10px;font-size:13px;font-family:inherit;background:#fff}
.mm-form textarea{resize:vertical}
.mm-btn{display:inline-block;border:1px solid #1677ff;background:#1677ff;color:#fff;border-radius:5px;padding:8px 18px;font-size:13px;cursor:pointer;font-family:inherit;margin-top:14px}
.mm-btn.warn{background:#b54708;border-color:#b54708}
.mm-alert{padding:9px 13px;border-radius:6px;margin:8px 0 12px;font-size:13px}
.mm-alert.err{background:#fef3f2;color:#b42318;border:1px solid #fecdca}
.mm-alert.ok{background:#ecfdf3;color:#067647;border:1px solid #abefc6}
.mm-table{width:100%;border-collapse:collapse;font-size:12.5px}
.mm-table th,.mm-table td{border:1px solid #e8eaed;padding:8px 9px;text-align:left;vertical-align:top}
.mm-table th{background:#f2f4f7;font-weight:600;white-space:nowrap}
.mm-table tr:hover td{background:#fafbfc}
.mm-muted{color:#8a94a6}
.mm-unread{color:#b54708;font-weight:600;white-space:nowrap}
.mm-read{color:#1a7f37;white-space:nowrap}
</style>
<div class="mm-wrap">
  <div class="card" style="margin-bottom:16px;">
    <h3 style="margin:0 0 6px;color:#3d5a80;">会员消息中心</h3>
    <p class="mm-tip" style="margin:0;">向前台会员「我的消息」发送站内信，<b>仅站内展示，不产生短信 / 邮件费用</b>；群发面向全部正常启用会员（回收站、已暂停账号不发送）。</p>
    <?php if ($mmErr !== ''): ?><div class="mm-alert err"><?= e($mmErr) ?></div><?php endif; ?>
    <?php if ($mmDone > 0): ?><div class="mm-alert ok">发送成功，共写入 <?= $mmDone ?> 条站内消息。</div><?php endif; ?>

    <div class="mm-grid">
      <form class="mm-card mm-form" method="post" action="/admin/">
        <input type="hidden" name="do" value="message_send">
        <input type="hidden" name="target" value="one">
        <?= csrf_field() ?>
        <h4>① 发送给指定会员</h4>
        <label>选择会员（账号 / 昵称 / 手机）</label>
        <select name="member_id" required>
          <option value="">— 请选择会员 —</option>
          <?php foreach ($mmMembers as $m):
            $label = '#' . (int)$m['id'] . ' ' . (($m['ushowname'] ?? '') !== '' ? $m['ushowname'] : $m['uinputname'])
                   . '（' . $m['uinputname'] . (($m['shouji'] ?? '') !== '' ? ' / ' . $m['shouji'] : '') . '）';
            if ((string)($m['ustatus'] ?? '1') === '0') {
                $label .= '［已暂停］';
            }
          ?>
          <option value="<?= (int)$m['id'] ?>"><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
        <label>消息标题</label>
        <input type="text" name="title" maxlength="190" required placeholder="如：您的订单已确认">
        <label>消息内容</label>
        <textarea name="content" rows="5" maxlength="1000" required placeholder="请输入站内消息正文（最多 1000 字）"></textarea>
        <button class="mm-btn" type="submit">发送站内信</button>
      </form>

      <form class="mm-card mm-form" method="post" action="/admin/" onsubmit="return confirm('确认群发给全部 <?= $mmActive ?> 名正常启用会员？将逐会员写入站内消息，此操作不可撤销。');">
        <input type="hidden" name="do" value="message_send">
        <input type="hidden" name="target" value="all">
        <?= csrf_field() ?>
        <h4>② 群发全部会员</h4>
        <p class="mm-tip">当前正常启用会员 <b><?= $mmActive ?></b> 名（未删除且未暂停）；暂停与回收站账号不接收。</p>
        <label>消息标题</label>
        <input type="text" name="title" maxlength="190" required placeholder="如：春节团期开放预订">
        <label>消息内容</label>
        <textarea name="content" rows="5" maxlength="1000" required placeholder="请输入群发正文（最多 1000 字）"></textarea>
        <button class="mm-btn warn" type="submit">群发站内信（<?= $mmActive ?> 人）</button>
      </form>
    </div>
  </div>

  <div class="card">
    <h3 style="margin:0 0 10px;color:#3d5a80;">最近发送记录</h3>
    <table class="mm-table">
      <thead>
        <tr><th>发送时间</th><th>接收会员</th><th>标题</th><th>内容摘要</th><th>已读状态</th></tr>
      </thead>
      <tbody>
      <?php if (!$mmHistory): ?>
        <tr><td colspan="5" class="mm-muted" style="text-align:center;padding:22px;">暂无后台发送记录。</td></tr>
      <?php else: foreach ($mmHistory as $h):
        $who = ($h['member_name'] ?? '') !== '' ? $h['member_name'] : ('#' . (int)$h['member_id']);
        if (($h['member_account'] ?? '') !== '') {
            $who .= '（' . $h['member_account'] . '）';
        }
      ?>
        <tr>
          <td class="mm-muted" style="white-space:nowrap;"><?= e($h['created_at']) ?></td>
          <td style="white-space:nowrap;"><?= e($who) ?></td>
          <td style="white-space:nowrap;"><?= e($h['title']) ?></td>
          <td class="mm-muted" style="max-width:380px;"><?= e(mb_substr((string)$h['content'], 0, 80)) ?></td>
          <td><?= (int)$h['is_read'] === 0 ? '<span class="mm-unread">未读</span>' : '<span class="mm-read">已读</span>' ?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
