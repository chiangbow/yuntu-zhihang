<?php
// 后台「定制旅游」咨询管理（#304/#305，#400 跟进闭环）：独立留言板，与常规线路订单 web_order 分离。
// 列表（状态/关键字/负责人/跟进提醒筛选 + 分页 + 批量 + CSV 导出 + 统计）+ 详情（时间线/追加跟进/状态流转/负责人/转线路/软删恢复）。
$ciViewId = (int)($_GET['view'] ?? 0);
$ciTrash  = !empty($_GET['trash']);
$ciStatus = trim((string)($_GET['status'] ?? ''));
$ciKw     = trim((string)($_GET['kw'] ?? ''));
$ciPage   = max(1, (int)($_GET['page'] ?? 1));
$ciOwner  = trim((string)($_GET['owner'] ?? ''));
$ciFollow = trim((string)($_GET['follow'] ?? ''));
$ciAdminId = (int)($_SESSION['admin_id'] ?? 0);

$ciStatusMap = CustomInquiry::statusMap();
$ciFollowMap = CustomInquiry::followTypeMap();
$ciChannels  = CustomInquiry::CHANNELS;
$ciBadge = [
    'new'       => '#3d5a80',
    'contacted' => '#1d6fb8',
    'confirmed' => '#b25e09',
    'converted'  => '#067647',
    'closed'    => '#8a97a5',
];
$ciFollowColor = [
    'note'    => '#1d6fb8',
    'status'  => '#b25e09',
    'convert' => '#067647',
    'assign'  => '#7a4fd0',
    'created' => '#8a97a5',
];
$ciOp = (Auth::user()['name'] ?? '') !== '' ? Auth::user()['name'] : (Auth::user()['code'] ?? 'admin');
$ciAdmins = CustomInquiry::adminOptions();

$ciPageUrl = function (int $p) use ($ciTrash, $ciStatus, $ciKw, $ciOwner, $ciFollow): string {
    $q = ['a' => 'custom', 'page' => $p];
    if ($ciTrash) { $q['trash'] = 1; }
    if ($ciStatus !== '') { $q['status'] = $ciStatus; }
    if ($ciKw !== '') { $q['kw'] = $ciKw; }
    if ($ciOwner !== '') { $q['owner'] = $ciOwner; }
    if ($ciFollow !== '') { $q['follow'] = $ciFollow; }
    return '/admin/?' . http_build_query($q);
};

$ciExportQuery = array_filter([
    'a' => 'custom', 'export' => 1,
    'trash' => $ciTrash ? 1 : '',
    'status' => $ciStatus, 'kw' => $ciKw, 'owner' => $ciOwner, 'follow' => $ciFollow,
], fn($v) => $v !== '' && $v !== null);
$ciExportUrl = '/admin/?' . http_build_query($ciExportQuery);

if ($ciViewId > 0):
    $ci = CustomInquiry::find($ciViewId, true);
    if (!$ci):
?>
    <div class="card">
      <p>该定制咨询不存在或已被彻底删除。</p>
      <p style="margin-top:12px;"><a class="btn" href="/admin/?a=custom">返回定制咨询列表</a></p>
    </div>
<?php
        return;
    endif;
    $ciCurStatus = (string)$ci['status'];
    $ciFollowups = CustomInquiry::followups($ciViewId);
    $ciNextVal = $ci['next_follow_at'] ? substr(str_replace(' ', 'T', (string)$ci['next_follow_at']), 0, 16) : '';
    $ciTour = null;
    if ((int)$ci['converted_tour_id'] > 0) {
        $ts = DB::pdo()->prepare("SELECT id, title, parentid FROM pro_data WHERE id = ?");
        $ts->execute([(int)$ci['converted_tour_id']]);
        $ciTour = $ts->fetch() ?: null;
    }
?>
<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
    <div>
      <a class="btn gray" href="/admin/?a=custom<?= $ciTrash ? '&trash=1' : '' ?>">← 返回列表</a>
      <strong style="font-size:16px;margin-left:8px;">定制咨询 #<?= (int)$ci['id'] ?></strong>
      <span style="display:inline-block;margin-left:8px;padding:2px 10px;border-radius:12px;color:#fff;font-size:12px;background:<?= e($ciBadge[$ciCurStatus] ?? '#8a97a5') ?>;"><?= e($ciStatusMap[$ciCurStatus] ?? $ciCurStatus) ?></span>
      <?php if (!empty($ci['deleted_at'])): ?><span class="muted" style="margin-left:8px;">（已移入回收站 <?= e($ci['deleted_at']) ?>）</span><?php endif; ?>
    </div>
    <div class="muted">咨询编号：<b><?= e($ci['inquiry_no']) ?></b></div>
  </div>

  <?php if (!empty($_GET['done'])): ?><div class="err" style="color:#067647;background:#ecfdf3;border:1px solid #abefc6;padding:8px 12px;border-radius:4px;margin-bottom:12px;">操作已保存。</div><?php endif; ?>
  <?php if (!empty($_GET['err'])): ?><div class="err" style="background:#fef3f2;border:1px solid #fecdca;padding:8px 12px;border-radius:4px;margin-bottom:12px;"><?= e((string)$_GET['err']) ?></div><?php endif; ?>

  <table style="margin-bottom:18px;">
    <tr><th style="width:130px;">联系人</th><td><?= e($ci['name']) ?></td><th style="width:130px;">联系电话</th><td><?= e($ci['phone']) ?></td></tr>
    <tr><th>出行人数</th><td><?= e($ci['people_count'] ?: '—') ?></td><th>目的地</th><td><?= e($ci['destination'] ?: '—') ?></td></tr>
    <tr><th>提交会员</th><td><?= $ci['member_id'] > 0 ? ('#' . (int)$ci['member_id'] . ' ' . e($ci['member_user'])) : '游客（未登录）' ?></td><th>提交时间</th><td><?= e($ci['created_at']) ?></td></tr>
    <tr><th>负责人</th><td><?= e($ci['owner_name'] ?: '未分配') ?></td><th>下次跟进</th><td><?= $ci['next_follow_at'] ? e($ci['next_follow_at']) : '—' ?></td></tr>
    <tr><th>最近处理人</th><td><?= e($ci['handled_by'] ?: '—') ?></td><th>最近更新</th><td><?= e($ci['updated_at']) ?></td></tr>
    <tr><th>留言备注</th><td colspan="3" style="white-space:pre-wrap;line-height:1.7;"><?= e($ci['remark'] ?: '—') ?></td></tr>
  </table>

  <?php if (empty($ci['deleted_at'])): ?>
  <!-- 状态流转（人工跟进，自动写时间线） -->
  <div class="form-row">
    <label>跟进状态（人工干预，确认报名后请录入线路再走常规预订签约付款）</label>
    <form method="post" action="/admin/" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
      <input type="hidden" name="do" value="custom_status">
      <input type="hidden" name="id" value="<?= (int)$ci['id'] ?>">
      <?= csrf_field() ?>
      <?php foreach ($ciStatusMap as $sk => $sn): ?>
        <button type="submit" name="status" value="<?= e($sk) ?>" class="btn <?= $ciCurStatus === $sk ? '' : 'gray' ?>"
          <?= $ciCurStatus === $sk ? 'disabled style="opacity:.55;cursor:default;"' : '' ?>
          style="<?= $ciCurStatus === $sk ? 'background:' . ($ciBadge[$sk] ?? '#3d5a80') . ';' : '' ?>"><?= e($sn) ?></button>
      <?php endforeach; ?>
    </form>
  </div>

  <!-- 负责人分配 -->
  <div class="form-row">
    <label>负责人分配</label>
    <form method="post" action="/admin/" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
      <input type="hidden" name="do" value="custom_assign">
      <input type="hidden" name="id" value="<?= (int)$ci['id'] ?>">
      <?= csrf_field() ?>
      <select name="owner_admin_id" style="max-width:240px;">
        <option value="0">未分配</option>
        <?php foreach ($ciAdmins as $a): ?>
          <option value="<?= (int)$a['id'] ?>" <?= (int)$ci['owner_admin_id'] === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['ushowname'] ?: $a['adminc']) ?>（<?= e($a['role']) ?>）</option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn">保存负责人</button>
      <?php if (!empty($ci['owner_name'])): ?><span class="muted">当前负责人：<b><?= e($ci['owner_name']) ?></b></span><?php endif; ?>
    </form>
  </div>

  <!-- 跟进时间线 -->
  <div class="form-row">
    <label>跟进时间线（每次跟进 / 状态变更 / 分配 / 转线路均自动留痕，只追加不覆盖）</label>
    <div style="margin-bottom:12px;">
      <?php if (!$ciFollowups): ?>
        <div class="muted" style="padding:8px 0;">暂无跟进记录，在下方追加第一条跟进。</div>
      <?php endif; ?>
      <?php foreach ($ciFollowups as $f):
        $ft = $ciFollowMap[$f['type']] ?? $f['type'];
        $fc = $ciFollowColor[$f['type']] ?? '#8a97a5';
      ?>
        <div style="border-left:3px solid <?= e($fc) ?>;padding:8px 12px;margin-bottom:8px;background:#fafbfc;border-radius:0 6px 6px 0;">
          <div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;align-items:center;">
            <span style="display:inline-flex;gap:8px;align-items:center;flex-wrap:wrap;">
              <span style="display:inline-block;padding:1px 9px;border-radius:10px;color:#fff;font-size:12px;background:<?= e($fc) ?>;"><?= e($ft) ?></span>
              <?php if ((int)($f['visible_to_member'] ?? 0) === 1): ?>
                <span style="display:inline-block;padding:1px 8px;border-radius:10px;font-size:11px;background:#ecfdf3;color:#067647;border:1px solid #abefc6;">会员可见</span>
              <?php else: ?>
                <span style="display:inline-block;padding:1px 8px;border-radius:10px;font-size:11px;background:#f2f2f2;color:#8a97a5;border:1px solid #e5e5e5;">仅内部</span>
              <?php endif; ?>
              <?php if (!empty($f['channel'])): ?><span class="muted" style="font-size:12px;"><?= e($f['channel']) ?></span><?php endif; ?>
              <?php if ($f['type'] === 'status' && $f['from_status'] !== '' && $f['to_status'] !== ''): ?>
                <span class="muted" style="font-size:12px;"><?= e($ciStatusMap[$f['from_status']] ?? $f['from_status']) ?> → <?= e($ciStatusMap[$f['to_status']] ?? $f['to_status']) ?></span>
              <?php endif; ?>
            </span>
            <span class="muted" style="font-size:12px;"><?= e($f['operator'] ?: '系统') ?> · <?= e($f['created_at']) ?><?php if (!empty($f['next_follow_at'])): ?> · 下次跟进 <?= e($f['next_follow_at']) ?><?php endif; ?></span>
          </div>
          <?php if (trim((string)$f['content']) !== ''): ?>
            <div style="white-space:pre-wrap;line-height:1.7;margin-top:4px;"><?= e($f['content']) ?></div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>

    <!-- 追加跟进 -->
    <form method="post" action="/admin/">
      <input type="hidden" name="do" value="custom_note">
      <input type="hidden" name="id" value="<?= (int)$ci['id'] ?>">
      <?= csrf_field() ?>
      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:8px;">
        <select name="channel" style="max-width:140px;">
          <?php foreach ($ciChannels as $ch): ?><option value="<?= e($ch) ?>"><?= e($ch) ?></option><?php endforeach; ?>
        </select>
        <label style="margin:0;font-size:13px;">下次跟进时间：
          <input type="datetime-local" name="next_follow_at" value="<?= e($ciNextVal) ?>" style="max-width:200px;">
        </label>
      </div>
      <textarea name="admin_note" rows="3" style="width:100%;max-width:760px;" placeholder="记录本次跟进：电话沟通 / 需求确认 / 报价记录等；保存后追加到时间线，并更新为最新备注。"><?= e($ci['admin_note']) ?></textarea>
      <label style="display:flex;gap:8px;align-items:flex-start;margin:8px 0 2px;font-size:13px;cursor:pointer;line-height:1.6;">
        <input type="checkbox" name="visible" value="1" style="width:auto;margin-top:3px;">
        <span>对会员可见（勾选后，本条跟进会显示在会员中心「我的定制咨询」进度时间线；不勾选则仅后台内部可见。状态变更 / 转线路默认对会员可见）</span>
      </label>
      <div style="margin-top:6px;"><button type="submit" class="btn">追加跟进记录</button></div>
    </form>
  </div>

  <!-- 转常规线路 -->
  <div class="form-row" style="background:#f7f9fc;border:1px solid #e3e8ee;border-radius:6px;padding:14px;">
    <label>确认报名后：先在「线路管理」人工录入新旅游线路，再在此关联线路 ID，随后客人走常规预订 / 签约 / 付款流程</label>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
      <a class="btn orange" href="/admin/?a=tours&sec=CK02&edit=0" target="_blank">录入国内线路</a>
      <a class="btn orange" href="/admin/?a=tours&sec=CK01&edit=0" target="_blank">录入国际线路</a>
      <a class="btn orange" href="/admin/?a=tours&sec=CK02&edit=0" target="_blank">录入周边线路</a>
    </div>
    <form method="post" action="/admin/" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:12px;">
      <input type="hidden" name="do" value="custom_convert">
      <input type="hidden" name="id" value="<?= (int)$ci['id'] ?>">
      <?= csrf_field() ?>
      <input type="number" name="tour_id" value="<?= (int)$ci['converted_tour_id'] > 0 ? (int)$ci['converted_tour_id'] : '' ?>" placeholder="已录入线路的 ID（pro_data.id）" style="max-width:220px;">
      <button type="submit" class="btn">标记为已转线路</button>
      <?php if ((int)$ci['converted_tour_id'] > 0): ?>
        <a class="btn gray" href="/admin/?a=tours&edit=<?= (int)$ci['converted_tour_id'] ?>" target="_blank">查看关联线路 #<?= (int)$ci['converted_tour_id'] ?></a>
      <?php endif; ?>
    </form>
    <?php if ($ciTour): ?>
      <div style="margin-top:12px;padding:10px 12px;background:#fff;border:1px solid #d8e2ec;border-radius:6px;line-height:1.8;">
        <div style="font-weight:700;color:#067647;">已关联线路 #<?= (int)$ciTour['id'] ?>：<?= e($ciTour['title']) ?></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:6px;">
          <a class="btn gray" href="/admin/?a=tours&edit=<?= (int)$ciTour['id'] ?>" target="_blank">后台编辑线路</a>
          <a class="btn gray" href="/tour?id=<?= (int)$ciTour['id'] ?>&pkid=<?= e($ciTour['parentid'] ?: 'CK02') ?>" target="_blank">前台线路详情</a>
          <?php if ((int)$ci['member_id'] > 0): ?>
            <a class="btn" href="/book?id=<?= (int)$ciTour['id'] ?>" target="_blank">会员预订页（需该会员登录）</a>
          <?php endif; ?>
        </div>
        <div class="muted" style="font-size:12px;margin-top:6px;">说明：定制线索不直接生成正式订单（客人多为游客、线路/班期/证件/金额未定）。请客人在前台登录会员后走常规预订，或在后台订单管理代客录入；正式下单仍走现有班期库存、合同与收银链路。</div>
      </div>
    <?php endif; ?>
  </div>

  <!-- 软删 -->
  <form method="post" action="/admin/" onsubmit="return confirm('确认将该定制咨询移入回收站？可在回收站恢复。');">
    <input type="hidden" name="do" value="custom_delete">
    <input type="hidden" name="id" value="<?= (int)$ci['id'] ?>">
    <?= csrf_field() ?>
    <button type="submit" class="btn gray" style="background:#c00;">移入回收站</button>
  </form>
  <?php else: ?>
  <div style="display:flex;gap:10px;flex-wrap:wrap;">
    <form method="post" action="/admin/">
      <input type="hidden" name="do" value="custom_restore">
      <input type="hidden" name="id" value="<?= (int)$ci['id'] ?>">
      <?= csrf_field() ?>
      <button type="submit" class="btn">恢复咨询</button>
    </form>
    <form method="post" action="/admin/" onsubmit="return confirm('彻底删除后不可恢复，确认删除该定制咨询？');">
      <input type="hidden" name="do" value="custom_purge">
      <input type="hidden" name="id" value="<?= (int)$ci['id'] ?>">
      <?= csrf_field() ?>
      <button type="submit" class="btn gray" style="background:#c00;">彻底删除</button>
    </form>
  </div>
  <?php endif; ?>
</div>
<?php else:
    $ciData = CustomInquiry::adminList([
        'trash' => $ciTrash, 'status' => $ciStatus, 'kw' => $ciKw,
        'owner' => $ciOwner, 'owner_id' => $ciAdminId, 'follow' => $ciFollow, 'page' => $ciPage,
    ]);
    $ciRows = $ciData['rows'];
    $ciStats = $ciTrash ? null : CustomInquiry::stats();
?>
<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
    <strong style="font-size:16px;"><?= $ciTrash ? '定制咨询 · 回收站' : '定制旅游咨询' ?></strong>
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
      <form method="get" action="/admin/" style="display:flex;gap:6px;">
        <input type="hidden" name="a" value="custom">
        <?php if ($ciTrash): ?><input type="hidden" name="trash" value="1"><?php endif; ?>
        <input type="text" name="kw" value="<?= e($ciKw) ?>" placeholder="姓名 / 电话 / 目的地 / 编号 / 备注" style="max-width:240px;">
        <button type="submit" class="btn gray">搜索</button>
      </form>
      <a class="btn" href="<?= e($ciExportUrl) ?>">导出 CSV</a>
      <a class="btn orange" href="/admin/?a=tours&sec=CK02&edit=0" target="_blank">录入新线路</a>
      <?php if ($ciTrash): ?>
        <a class="btn" href="/admin/?a=custom">返回咨询列表</a>
      <?php else: ?>
        <a class="btn gray" href="/admin/?a=custom&trash=1">回收站</a>
      <?php endif; ?>
    </div>
  </div>

  <?php if (!empty($_GET['done'])): ?>
    <div class="err" style="color:#067647;background:#ecfdf3;border:1px solid #abefc6;padding:8px 12px;border-radius:4px;margin-bottom:12px;">
      操作已完成<?php if (!empty($_GET['batch'])): ?>，批量处理 <?= (int)$_GET['batch'] ?> 条<?php endif; ?>。
    </div>
  <?php endif; ?>
  <?php if (!empty($_GET['err'])): ?><div class="err" style="background:#fef3f2;border:1px solid #fecdca;padding:8px 12px;border-radius:4px;margin-bottom:12px;"><?= e((string)$_GET['err']) ?></div><?php endif; ?>

  <?php if ($ciStats): ?>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:10px;margin-bottom:14px;">
    <a href="/admin/?a=custom" style="text-decoration:none;color:inherit;background:#f4f7fb;border:1px solid #e3e8ee;border-radius:8px;padding:10px 12px;">
      <div class="muted" style="font-size:12px;">全部线索</div><div style="font-size:20px;font-weight:700;color:#3d5a80;"><?= (int)$ciStats['total'] ?></div>
    </a>
    <div style="background:#f4f7fb;border:1px solid #e3e8ee;border-radius:8px;padding:10px 12px;">
      <div class="muted" style="font-size:12px;">今日新增</div><div style="font-size:20px;font-weight:700;color:#1d6fb8;"><?= (int)$ciStats['today_new'] ?></div>
    </div>
    <a href="/admin/?a=custom&follow=due" style="text-decoration:none;color:inherit;background:#fef3f2;border:1px solid #fecdca;border-radius:8px;padding:10px 12px;">
      <div class="muted" style="font-size:12px;">已逾期 / 待跟进</div><div style="font-size:20px;font-weight:700;color:#c00;"><?= (int)$ciStats['due'] ?></div>
    </a>
    <a href="/admin/?a=custom&follow=today" style="text-decoration:none;color:inherit;background:#fff7ed;border:1px solid #fed7aa;border-radius:8px;padding:10px 12px;">
      <div class="muted" style="font-size:12px;">今日待跟进</div><div style="font-size:20px;font-weight:700;color:#b25e09;"><?= (int)$ciStats['today_follow'] ?></div>
    </a>
    <a href="/admin/?a=custom&status=converted" style="text-decoration:none;color:inherit;background:#ecfdf3;border:1px solid #abefc6;border-radius:8px;padding:10px 12px;">
      <div class="muted" style="font-size:12px;">已转线路</div><div style="font-size:20px;font-weight:700;color:#067647;"><?= (int)$ciStats['converted'] ?></div>
    </a>
    <div style="background:#f4f7fb;border:1px solid #e3e8ee;border-radius:8px;padding:10px 12px;">
      <div class="muted" style="font-size:12px;">转线路转化率</div><div style="font-size:20px;font-weight:700;color:#067647;"><?= rtrim(rtrim(number_format($ciStats['conversion_rate'], 1), '0'), '.') ?>%</div>
    </div>
  </div>
  <?php endif; ?>

  <?php if (!$ciTrash): ?>
  <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px;align-items:center;">
    <a class="btn <?= $ciStatus === '' && $ciFollow === '' ? '' : 'gray' ?>" href="/admin/?a=custom">全部</a>
    <?php foreach ($ciStatusMap as $sk => $sn): ?>
      <a class="btn <?= $ciStatus === $sk ? '' : 'gray' ?>" href="/admin/?a=custom&status=<?= e($sk) ?>" style="<?= $ciStatus === $sk ? 'background:' . ($ciBadge[$sk] ?? '#3d5a80') . ';' : '' ?>"><?= e($sn) ?></a>
    <?php endforeach; ?>
    <span style="width:1px;height:22px;background:#d8dee6;margin:0 4px;"></span>
    <a class="btn <?= $ciFollow === 'due' ? '' : 'gray' ?>" href="/admin/?a=custom&follow=due" style="<?= $ciFollow === 'due' ? 'background:#c00;' : '' ?>">逾期/待跟进</a>
    <a class="btn <?= $ciFollow === 'today' ? '' : 'gray' ?>" href="/admin/?a=custom&follow=today" style="<?= $ciFollow === 'today' ? 'background:#b25e09;' : '' ?>">今日跟进</a>
    <a class="btn <?= $ciFollow === 'none' ? '' : 'gray' ?>" href="/admin/?a=custom&follow=none">未设跟进</a>
    <form method="get" action="/admin/" style="display:flex;gap:6px;align-items:center;margin-left:auto;">
      <input type="hidden" name="a" value="custom">
      <?php if ($ciStatus !== ''): ?><input type="hidden" name="status" value="<?= e($ciStatus) ?>"><?php endif; ?>
      <?php if ($ciFollow !== ''): ?><input type="hidden" name="follow" value="<?= e($ciFollow) ?>"><?php endif; ?>
      <?php if ($ciKw !== ''): ?><input type="hidden" name="kw" value="<?= e($ciKw) ?>"><?php endif; ?>
      <label class="muted" style="font-size:12px;">负责人</label>
      <select name="owner" onchange="this.form.submit()" style="max-width:170px;">
        <option value="">全部</option>
        <option value="mine" <?= $ciOwner === 'mine' ? 'selected' : '' ?>>我负责的</option>
        <?php foreach ($ciAdmins as $a): ?>
          <option value="<?= (int)$a['id'] ?>" <?= $ciOwner === (string)$a['id'] ? 'selected' : '' ?>><?= e($a['ushowname'] ?: $a['adminc']) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>

  <!-- 批量操作条（独立 form，不包裹表格，避免 form 嵌套） -->
  <form id="ciBatchForm" method="post" action="/admin/" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;background:#f7f9fc;border:1px solid #e3e8ee;border-radius:6px;padding:8px 12px;margin-bottom:12px;">
    <input type="hidden" name="do" value="custom_batch">
    <?= csrf_field() ?>
    <input type="hidden" name="batch_action" id="ciBatchAction" value="status">
    <span style="font-size:13px;font-weight:700;">批量：</span>
    <select id="ciBatchActionSel" style="max-width:130px;">
      <option value="status">改状态</option>
      <option value="assign">分配负责人</option>
      <option value="delete">移入回收站</option>
    </select>
    <select name="status" id="ciBatchStatus" style="max-width:140px;">
      <?php foreach ($ciStatusMap as $sk => $sn): ?><option value="<?= e($sk) ?>"><?= e($sn) ?></option><?php endforeach; ?>
    </select>
    <select name="owner_admin_id" id="ciBatchOwner" style="max-width:170px;display:none;">
      <option value="0">未分配</option>
      <?php foreach ($ciAdmins as $a): ?><option value="<?= (int)$a['id'] ?>"><?= e($a['ushowname'] ?: $a['adminc']) ?></option><?php endforeach; ?>
    </select>
    <button type="submit" class="btn">应用到勾选</button>
    <span class="muted" style="font-size:12px;">先勾选下方线索；批量改状态/分配/删除均会写操作日志。</span>
    <span id="ciBatchIds"></span>
  </form>
  <?php endif; ?>

  <table>
    <tr>
      <?php if (!$ciTrash): ?><th style="width:34px;"><input type="checkbox" id="ciCheckAll" title="全选"></th><?php endif; ?>
      <th style="width:46px;">ID</th><th>咨询编号</th><th>联系人</th><th>电话</th><th>人数</th><th>目的地</th><th>状态</th>
      <?php if (!$ciTrash): ?><th>负责人</th><th>下次跟进</th><?php endif; ?>
      <th>提交时间</th><th style="width:150px;">操作</th>
    </tr>
    <?php if (!$ciRows): ?>
      <tr><td colspan="<?= $ciTrash ? 9 : 12 ?>" class="muted" style="text-align:center;padding:24px;"><?= $ciTrash ? '回收站为空。' : '暂无定制咨询。前台「定制旅游」表单提交后将显示在这里。' ?></td></tr>
    <?php endif; ?>
    <?php foreach ($ciRows as $r):
      $nf = (string)($r['next_follow_at'] ?? '');
      if ($nf === '') {
          $nextCell = '<span class="muted">—</span>';
      } else {
          $isClosed = in_array($r['status'], ['closed', 'converted'], true);
          $style = '';
          if (!$isClosed) {
              if (strtotime($nf) < time()) { $style = 'color:#c00;font-weight:700;'; }
              elseif (substr($nf, 0, 10) === date('Y-m-d')) { $style = 'color:#b25e09;font-weight:700;'; }
          }
          $nextCell = '<span style="' . $style . '">' . e($nf) . '</span>';
      }
    ?>
    <tr>
      <?php if (!$ciTrash): ?><td><input type="checkbox" class="ci-check" value="<?= (int)$r['id'] ?>"></td><?php endif; ?>
      <td><?= (int)$r['id'] ?></td>
      <td class="muted" style="font-family:monospace;"><?= e($r['inquiry_no']) ?></td>
      <td><?= e($r['name']) ?></td>
      <td><?= e($r['phone']) ?></td>
      <td><?= e($r['people_count'] ?: '—') ?></td>
      <td><?= e($r['destination'] ?: '—') ?></td>
      <td><span style="display:inline-block;padding:2px 9px;border-radius:12px;color:#fff;font-size:12px;background:<?= e($ciBadge[$r['status']] ?? '#8a97a5') ?>;"><?= e($ciStatusMap[$r['status']] ?? $r['status']) ?></span></td>
      <?php if (!$ciTrash): ?>
        <td><?= e($r['owner_name'] ?: '—') ?></td>
        <td><?= $nextCell ?></td>
      <?php endif; ?>
      <td class="muted"><?= e($r['created_at']) ?></td>
      <td style="white-space:nowrap;">
        <?php if ($ciTrash): ?>
          <form method="post" action="/admin/" style="display:inline;">
            <input type="hidden" name="do" value="custom_restore"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><?= csrf_field() ?>
            <button class="btn" type="submit" style="padding:4px 10px;font-size:12px;">恢复</button>
          </form>
          <form method="post" action="/admin/" style="display:inline;" onsubmit="return confirm('彻底删除后不可恢复，确认？');">
            <input type="hidden" name="do" value="custom_purge"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><?= csrf_field() ?>
            <button class="btn gray" type="submit" style="background:#c00;padding:4px 10px;font-size:12px;">彻底删除</button>
          </form>
        <?php else: ?>
          <a class="btn" href="/admin/?a=custom&view=<?= (int)$r['id'] ?>" style="padding:4px 10px;font-size:12px;">查看 / 跟进</a>
          <form method="post" action="/admin/" style="display:inline;" onsubmit="return confirm('移入回收站？');">
            <input type="hidden" name="do" value="custom_delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><?= csrf_field() ?>
            <button class="btn gray" type="submit" style="padding:4px 10px;font-size:12px;">删除</button>
          </form>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>

  <?php if ($ciData['pages'] > 1): ?>
  <div style="margin-top:14px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
    <?php if ($ciPage > 1): ?><a class="btn gray" href="<?= e($ciPageUrl($ciPage - 1)) ?>">上一页</a><?php endif; ?>
    <span class="muted">第 <?= (int)$ciData['page'] ?> / <?= (int)$ciData['pages'] ?> 页，共 <?= (int)$ciData['total'] ?> 条</span>
    <?php if ($ciPage < $ciData['pages']): ?><a class="btn gray" href="<?= e($ciPageUrl($ciPage + 1)) ?>">下一页</a><?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<?php if (!$ciTrash): ?>
<script>
(function () {
  var all = document.getElementById('ciCheckAll');
  if (all) {
    all.addEventListener('change', function () {
      document.querySelectorAll('.ci-check').forEach(function (c) { c.checked = all.checked; });
    });
  }
  var actionSel = document.getElementById('ciBatchActionSel');
  var statusSel = document.getElementById('ciBatchStatus');
  var ownerSel = document.getElementById('ciBatchOwner');
  var actionHidden = document.getElementById('ciBatchAction');
  function syncAction() {
    var v = actionSel.value;
    actionHidden.value = v;
    statusSel.style.display = (v === 'status') ? '' : 'none';
    ownerSel.style.display = (v === 'assign') ? '' : 'none';
  }
  if (actionSel) { actionSel.addEventListener('change', syncAction); syncAction(); }
  var form = document.getElementById('ciBatchForm');
  if (form) {
    form.addEventListener('submit', function (e) {
      var checked = Array.prototype.slice.call(document.querySelectorAll('.ci-check:checked'));
      if (!checked.length) { alert('请先勾选至少一条线索'); e.preventDefault(); return; }
      if (actionHidden.value === 'delete' && !confirm('确认将勾选的 ' + checked.length + ' 条线索移入回收站？')) { e.preventDefault(); return; }
      var box = document.getElementById('ciBatchIds');
      box.innerHTML = '';
      checked.forEach(function (c) {
        var h = document.createElement('input');
        h.type = 'hidden'; h.name = 'ids[]'; h.value = c.value;
        box.appendChild(h);
      });
    });
  }
})();
</script>
<?php endif; ?>
<?php endif; ?>
