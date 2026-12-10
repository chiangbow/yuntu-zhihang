<?php
// 后台会员管理（#276）：筛选分页列表 + 详情工作台（资料编辑 / 启停 / 重置密码 / 订单 / 删除）
$filter = [
    'kw'     => trim((string)($_GET['kw'] ?? '')),
    'status' => trim((string)($_GET['status'] ?? '')),
    'trash'  => trim((string)($_GET['trash'] ?? '')),
];
$isTrash = ($filter['trash'] ?? '') === '1';
$page = max(1, (int)($_GET['page'] ?? 1));
$res = Member::adminList($filter, $page, 15);
$list = $res['rows'];

$viewId = (int)($_GET['view'] ?? 0);
$view = $viewId > 0 ? Member::adminDetail($viewId) : null;
$err = trim((string)($_GET['err'] ?? ''));
$done = !empty($_GET['done']);

$listQuery = function (int $p) use ($filter) {
    return http_build_query(array_merge($filter, ['page' => $p]));
};
$mbStatus = function (string $s): string {
    return $s === '1'
        ? '<span class="mb-badge ok">启用</span>'
        : '<span class="mb-badge off">已暂停</span>';
};
$mbPay = function (string $s): string {
    return $s === 'paid' ? '<span class="mb-badge ok">已支付</span>' : '<span class="mb-badge wait">未支付</span>';
};
$defaultAvatar = 'data:image/svg+xml;utf8,' . rawurlencode(
    '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96" viewBox="0 0 96 96">'
    . '<rect width="96" height="96" fill="#eef2f5"/><circle cx="48" cy="38" r="18" fill="#b6c2cc"/>'
    . '<path d="M18 84c4-18 18-26 30-26s26 8 30 26" fill="#b6c2cc"/></svg>'
);
?>
<style>
.mb-wrap{font-size:13px;color:#333}
.mb-filter{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:10px 0 14px;padding:10px;background:#f6f8fa;border:1px solid #e5e8eb;border-radius:6px}
.mb-filter select,.mb-filter input{height:30px;border:1px solid #d0d5dd;border-radius:4px;padding:0 8px;font-size:13px;background:#fff}
.mb-filter .kw{min-width:220px}
.mb-table{width:100%;border-collapse:collapse;font-size:12.5px}
.mb-table th,.mb-table td{border:1px solid #e8eaed;padding:7px 8px;text-align:left;vertical-align:middle}
.mb-table th{background:#f2f4f7;white-space:nowrap;font-weight:600}
.mb-table tr:hover td{background:#fafbfc}
.mb-badge{display:inline-block;padding:2px 9px;border-radius:10px;font-size:12px;white-space:nowrap}
.mb-badge.ok{background:#eaf7ee;color:#1a7f37;border:1px solid #a6e3b8}
.mb-badge.off{background:#f0f1f3;color:#667085;border:1px solid #d9dde3}
.mb-badge.wait{background:#fff4e5;color:#b25e09;border:1px solid #ffd591}
.mb-alert{padding:9px 12px;border-radius:6px;margin:8px 0;font-size:13px}
.mb-alert.err{background:#fef3f2;color:#b42318;border:1px solid #fecdca}
.mb-alert.ok{background:#ecfdf3;color:#067647;border:1px solid #abefc6}
.mb-pager{margin:14px 0;text-align:center}
.mb-pager a,.mb-pager span{display:inline-block;min-width:30px;padding:4px 9px;margin:0 3px;border:1px solid #d0d5dd;border-radius:4px;text-decoration:none;color:#333;background:#fff}
.mb-pager .cur{background:#1677ff;color:#fff;border-color:#1677ff}
.mb-detail-head{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:6px 0 14px}
.mb-detail-head h3{margin:0;font-size:17px}
.mb-sec-title{font-size:14px;font-weight:700;margin:18px 0 8px;padding-left:9px;border-left:3px solid #1677ff}
.mb-form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 18px}
.mb-form-grid .full{grid-column:1/-1}
.mb-form-grid label{display:block;font-size:12.5px;color:#475467;margin-bottom:4px}
.mb-form-grid input,.mb-form-grid select,.mb-form-grid textarea{width:100%;box-sizing:border-box;border:1px solid #d0d5dd;border-radius:4px;padding:7px 9px;font-size:13px}
.mb-actions{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin:14px 0}
.mb-btn{display:inline-block;box-sizing:border-box;border:1px solid #1677ff;background:#1677ff;color:#fff;border-radius:5px;padding:7px 16px;font-size:13px;line-height:1.4;font-family:inherit;white-space:nowrap;cursor:pointer;text-decoration:none}
.mb-btn.ghost{background:#fff;color:#1677ff}
.mb-btn.danger{background:#d92d20;border-color:#d92d20}
.mb-btn.warn{background:#b54708;border-color:#b54708}
.mb-mini{font-size:12px;color:#667085}
.mb-avatar{width:54px;height:54px;border-radius:50%;object-fit:cover;border:1px solid #e5e8eb;background:#f2f4f7}
.mb-inline-form{display:inline}
.mb-inline-form button{border:none;background:none;color:#1677ff;cursor:pointer;font-size:12.5px;padding:0;text-decoration:underline}
.mb-inline-form button.danger{color:#d92d20}
</style>

<div class="card mb-wrap">
<?php if ($view): ?>
  <!-- ============ 会员详情工作台 ============ -->
  <div class="mb-detail-head">
    <a class="mb-btn ghost" href="/admin/?a=members<?= !empty($view['deleted_at']) ? '&trash=1' : '' ?>">← 返回列表</a>
    <h3>会员详情 #<?= (int)$view['id'] ?> · <?= e($view['uinputname']) ?></h3>
    <?= $mbStatus((string)($view['ustatus'] ?? '1')) ?>
    <?php if (!empty($view['deleted_at'])): ?><span class="mb-badge off">已在回收站</span><?php endif; ?>
  </div>

  <?php if ($done): ?><div class="mb-alert ok">操作已保存。</div><?php endif; ?>
  <?php if ($err !== ''): ?><div class="mb-alert err"><?= e($err) ?></div><?php endif; ?>
  <?php if (!empty($view['deleted_at'])): ?>
    <div class="mb-alert err">该会员已于 <?= e($view['deleted_at']) ?> 移入回收站，前台无法登录、其用户名也不再被注册占用；可在下方恢复或彻底删除。</div>
  <?php endif; ?>

  <div style="display:flex;gap:16px;align-items:center;margin-bottom:14px;">
    <img class="mb-avatar" src="<?= e(asset_url($view['imgpath'] ?? '') ?: $defaultAvatar) ?>" alt="头像">
    <div class="mb-mini">
      <div style="font-size:15px;font-weight:700;color:#1d2939;"><?= e($view['ushowname'] ?: $view['uinputname']) ?></div>
      <div>手机：<?= e($view['shouji'] ?: '—') ?>　邮箱：<?= e($view['youxiang'] ?: '—') ?></div>
      <div>注册时间：<?= e($view['addtime'] ?: '—') ?>　订单：<?= (int)$view['order_count'] ?> 笔（已付 <?= (int)$view['paid_count'] ?> 笔，合计 ¥<?= e($view['paid_amount']) ?>）</div>
    </div>
  </div>

  <div class="mb-sec-title">资料编辑</div>
  <form method="post" action="/admin/?a=members">
    <?= csrf_field() ?>
    <input type="hidden" name="do" value="member_update">
    <input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
    <div class="mb-form-grid">
      <div><label>登录账号（不可改）</label><input value="<?= e($view['uinputname']) ?>" disabled></div>
      <div><label>昵称 / 真实姓名</label><input name="ushowname" value="<?= e($view['ushowname'] ?? '') ?>"></div>
      <div><label>手机</label><input name="shouji" value="<?= e($view['shouji'] ?? '') ?>"></div>
      <div><label>电话</label><input name="dianhua" value="<?= e($view['dianhua'] ?? '') ?>"></div>
      <div><label>邮箱</label><input name="youxiang" value="<?= e($view['youxiang'] ?? '') ?>"></div>
      <div><label>证件类型</label>
        <select name="zhengjian">
          <?php foreach (['身份证','港澳通行证','军官证','护照','其他'] as $zj): ?>
          <option value="<?= $zj ?>" <?= ($view['zhengjian'] ?? '') === $zj ? 'selected' : '' ?>><?= $zj ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div><label>证件号码</label><input name="zhengjianhao" value="<?= e($view['zhengjianhao'] ?? '') ?>"></div>
      <div><label>性别</label>
        <select name="xingbie">
          <?php foreach (['男','女','保密'] as $xb): ?>
          <option value="<?= $xb ?>" <?= ($view['xingbie'] ?? '保密') === $xb ? 'selected' : '' ?>><?= $xb ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div><label>出生日期</label><input name="chusheng" value="<?= e($view['chusheng'] ?? '') ?>" placeholder="YYYY-MM-DD"></div>
      <div><label>邮编</label><input name="youbian" value="<?= e($view['youbian'] ?? '') ?>"></div>
      <div><label>职业</label><input name="zhiye" value="<?= e($view['zhiye'] ?? '') ?>"></div>
      <div><label>学历</label><input name="xueli" value="<?= e($view['xueli'] ?? '') ?>"></div>
      <div><label>婚姻状况</label>
        <select name="hunyin">
          <?php foreach (['已婚','未婚','保密'] as $hy): ?>
          <option value="<?= $hy ?>" <?= ($view['hunyin'] ?? '保密') === $hy ? 'selected' : '' ?>><?= $hy ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div><label>详细地址</label><input name="dizhi" value="<?= e($view['dizhi'] ?? '') ?>"></div>
      <div class="full"><label>自我介绍</label><textarea name="jieshao" rows="3"><?= e($view['jieshao'] ?? '') ?></textarea></div>
    </div>
    <div class="mb-actions">
      <button type="submit" class="mb-btn">保存资料</button>
    </div>
  </form>

  <div class="mb-sec-title">账号操作</div>
  <div class="mb-actions" style="background:#f6f8fa;border:1px solid #e5e8eb;border-radius:6px;padding:12px 14px;">
    <form method="post" action="/admin/?a=members" style="display:flex;align-items:center;" onsubmit="return confirm('确定<?= ($view['ustatus'] ?? '1') === '1' ? '暂停' : '启用' ?>该会员吗？');">
      <?= csrf_field() ?>
      <input type="hidden" name="do" value="member_status">
      <input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
      <input type="hidden" name="status" value="<?= ($view['ustatus'] ?? '1') === '1' ? '0' : '1' ?>">
      <button type="submit" class="mb-btn <?= ($view['ustatus'] ?? '1') === '1' ? 'warn' : '' ?>"><?= ($view['ustatus'] ?? '1') === '1' ? '暂停会员' : '启用会员' ?></button>
    </form>

    <form method="post" action="/admin/?a=members" style="display:flex;gap:8px;align-items:center;" onsubmit="return confirm('确定重置该会员密码吗？新密码将立即生效。');">
      <?= csrf_field() ?>
      <input type="hidden" name="do" value="member_reset_password">
      <input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
      <input type="password" name="new_password" placeholder="输入新密码（≥6位）" style="height:32px;border:1px solid #d0d5dd;border-radius:4px;padding:0 8px;">
      <button type="submit" class="mb-btn ghost">重置密码</button>
    </form>

    <?php if (!empty($view['deleted_at'])): ?>
      <form method="post" action="/admin/?a=members" style="display:flex;align-items:center;" onsubmit="return confirm('确认从回收站恢复该会员？恢复后可正常登录。');">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="member_restore">
        <input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
        <button type="submit" class="mb-btn">恢复会员</button>
      </form>
      <form method="post" action="/admin/?a=members" style="display:flex;align-items:center;" onsubmit="return confirm('彻底删除该会员？将物理删除且不可恢复；名下有订单、电子合同或定制咨询时会被拒绝。删除后该会员 ID 序列会回退释放（新会员从尾部或 1 开始），但不会重排其他会员的现有 ID。');">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="member_purge">
        <input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
        <button type="submit" class="mb-btn danger">彻底删除</button>
      </form>
    <?php else: ?>
      <form method="post" action="/admin/?a=members" style="display:flex;align-items:center;" onsubmit="return confirm('确定将该会员移入回收站？移入后前台无法登录，可在回收站恢复。');">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="member_delete">
        <input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
        <button type="submit" class="mb-btn danger">移入回收站</button>
      </form>
    <?php endif; ?>
  </div>

  <div class="mb-sec-title">会员订单（<?= (int)$view['order_count'] ?>）</div>
  <?php if (!$view['orders']): ?>
    <div class="mb-mini" style="padding:10px;">该会员暂无订单。</div>
  <?php else: ?>
  <div class="table-wrap">
    <table class="mb-table">
      <thead><tr><th>订单号</th><th>订单名称</th><th>金额</th><th>支付状态</th><th>订单状态</th><th>下单时间</th><th>操作</th></tr></thead>
      <tbody>
      <?php foreach ($view['orders'] as $o): ?>
        <tr>
          <td style="font-family:Consolas,Menlo,monospace;font-size:12px;"><?= e($o['ordernum']) ?></td>
          <td><?= e($o['ordername'] ?: ($o['tourtitle'] ?? ('#' . $o['proid']))) ?></td>
          <td>¥<?= number_format((float)($o['total_amount'] ?: $o['ordermoney']), 2) ?></td>
          <td><?= $mbPay((string)($o['pay_status'] ?? 'unpaid')) ?></td>
          <td><?= e($o['orderstatus']) ?></td>
          <td><?= e($o['addtime']) ?></td>
          <td><a class="mb-btn ghost" style="padding:3px 10px;" href="/admin/?a=orders&view=<?= (int)$o['id'] ?>">订单工作台</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

<?php else: ?>
  <!-- ============ 会员列表 ============ -->
  <h3 style="color:#3d5a80;margin-bottom:14px;"><?= $isTrash ? '会员回收站' : '会员管理' ?>（共 <?= (int)$res['total'] ?> 条）</h3>
  <div style="margin:0 0 12px;display:flex;gap:8px;">
    <a class="mb-btn <?= $isTrash ? 'ghost' : '' ?>" style="padding:5px 14px;" href="/admin/?a=members">正常会员</a>
    <a class="mb-btn <?= $isTrash ? '' : 'ghost' ?>" style="padding:5px 14px;" href="/admin/?a=members&trash=1">回收站</a>
  </div>
  <?php if ($done): ?><div class="mb-alert ok">操作已完成。</div><?php endif; ?>
  <?php if ($err !== ''): ?><div class="mb-alert err"><?= e($err) ?></div><?php endif; ?>

  <form class="mb-filter" method="get" action="/admin/">
    <input type="hidden" name="a" value="members">
    <input type="hidden" name="trash" value="<?= $isTrash ? '1' : '' ?>">
    <input class="kw" type="text" name="kw" value="<?= e($filter['kw']) ?>" placeholder="账号/昵称/手机/电话/邮箱">
    <?php if (!$isTrash): ?>
    <select name="status">
      <option value="">全部状态</option>
      <option value="1" <?= $filter['status'] === '1' ? 'selected' : '' ?>>启用</option>
      <option value="0" <?= $filter['status'] === '0' ? 'selected' : '' ?>>已暂停</option>
    </select>
    <?php endif; ?>
    <button type="submit" class="mb-btn">查询</button>
    <a class="mb-btn ghost" href="/admin/?a=members<?= $isTrash ? '&trash=1' : '' ?>">重置</a>
  </form>

  <?php if (!$list): ?>
    <p>暂无符合条件的会员。</p>
  <?php else: ?>
  <div class="table-wrap">
    <table class="mb-table">
      <thead>
        <tr><th>ID</th><th>账号</th><th>昵称</th><th>手机</th><th>邮箱</th><th>状态</th><th>订单数</th><th>注册时间</th><?php if ($isTrash): ?><th>删除时间</th><?php endif; ?><th>操作</th></tr>
      </thead>
      <tbody>
      <?php foreach ($list as $r): ?>
        <tr>
          <td><?= (int)$r['id'] ?></td>
          <td><?= e($r['uinputname']) ?></td>
          <td><?= e($r['ushowname']) ?></td>
          <td><?= e($r['shouji'] ?: '—') ?></td>
          <td><?= e($r['youxiang'] ?: '—') ?></td>
          <td><?= $mbStatus((string)($r['ustatus'] ?? '1')) ?></td>
          <td><?= (int)($r['order_count'] ?? 0) ?></td>
          <td><?= e($r['addtime']) ?></td>
          <?php if ($isTrash): ?><td><?= e($r['deleted_at'] ?? '—') ?></td><?php endif; ?>
          <td style="white-space:nowrap;">
            <a class="mb-btn ghost" style="padding:3px 10px;" href="/admin/?a=members&view=<?= (int)$r['id'] ?><?= $isTrash ? '&trash=1' : '' ?>">详情</a>
            <?php if ($isTrash): ?>
              <form method="post" action="/admin/?a=members" class="mb-inline-form" onsubmit="return confirm('确认恢复该会员？恢复后可正常登录。');">
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="member_restore">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button type="submit">恢复</button>
              </form>
              <form method="post" action="/admin/?a=members" class="mb-inline-form" onsubmit="return confirm('彻底删除该会员？物理删除且不可恢复；名下有订单、电子合同或定制咨询时会被拒绝。删除后 ID 序列回退释放，但不重排其他会员现有 ID。');">
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="member_purge">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button type="submit" class="danger">彻底删除</button>
              </form>
            <?php else: ?>
              <form method="post" action="/admin/?a=members" class="mb-inline-form" onsubmit="return confirm('确定<?= ($r['ustatus'] ?? '1') === '1' ? '暂停' : '启用' ?>该会员吗？');">
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="member_status">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <input type="hidden" name="status" value="<?= ($r['ustatus'] ?? '1') === '1' ? '0' : '1' ?>">
                <button type="submit"><?= ($r['ustatus'] ?? '1') === '1' ? '暂停' : '启用' ?></button>
              </form>
              <form method="post" action="/admin/?a=members" class="mb-inline-form" onsubmit="return confirm('确定将该会员移入回收站？移入后前台无法登录，可在回收站恢复。');">
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="member_delete">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button type="submit" class="danger">移入回收站</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php
  $totalPages = max(1, (int)ceil($res['total'] / $res['perPage']));
  if ($totalPages > 1):
  ?>
  <div class="mb-pager">
    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
      <?php if ($p === $page): ?><span class="cur"><?= $p ?></span><?php else: ?>
        <a href="/admin/?a=members&<?= e($listQuery($p)) ?>"><?= $p ?></a>
      <?php endif; ?>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>
<?php endif; ?>
</div>
