<?php
// 后台管理日志（仅超级管理员；入口 ?a=admin_log，权限由后台入口 Auth::can('admin_log') 拦截）
// 记录后台写操作（保存/删除/上传/权限变更等）与管理员登录。删除/清空仅应急超管（Auth::isEmergencyAdmin）。
$alFilter = is_array($alFilter ?? null) ? $alFilter : [];
$alRes = is_array($alRes ?? null) ? $alRes : ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1];
$isEmergency = Auth::isEmergencyAdmin();

$alQuery = function (array $over = []) use ($alFilter): string {
    $q = [];
    foreach ($alFilter as $k => $v) {
        if (trim((string)$v) !== '') { $q[$k] = $v; }
    }
    foreach ($over as $k => $v) {
        if ($v === null || $v === '') { unset($q[$k]); } else { $q[$k] = $v; }
    }
    return http_build_query($q);
};

$modules = [
    'auth' => '登录认证', 'admins' => '管理员账号', 'sections' => '栏目管理', 'categories' => '线路分类',
    'settings' => '站点设置', 'other' => '其他设置/其他', 'layout' => '页面排版', 'navflyout' => '导航弹层',
    'tours' => '线路管理', 'recommend' => '推荐置顶', 'news' => '资讯管理', 'orders' => '订单管理',
    'members' => '会员/消息', 'custom' => '定制咨询', 'banners' => 'Banner', 'about' => '关于页',
    'blockwords' => '敏感词', 'admin_log' => '管理日志',
];
$resultMap = AdminActionLog::RESULT_MAP;
$actionMap = AdminActionLog::ACTION_MAP;
?>
<style>
  .alog-bar { display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin-bottom:14px; }
  .alog-bar input[type=text], .alog-bar input[type=date], .alog-bar select { border:1px solid #ccc; border-radius:4px; padding:7px 9px; font-size:13px; background:#fff; }
  .alog-bar input[type=text] { min-width:150px; }
  .alog-table { font-size:12px; }
  .alog-table th, .alog-table td { vertical-align:top; padding:8px 9px; }
  .alog-mono { font-family:Consolas,Menlo,monospace; font-size:11px; word-break:break-all; }
  /* ID 列固定宽度、禁止逐字换行：保证 #+数字 至少完整显示 7 个字符，不被摘要/详情等宽列挤压 */
  .alog-col-id { width:72px; min-width:72px; white-space:nowrap; word-break:normal; }
  .alog-badge { display:inline-block; padding:1px 7px; border-radius:10px; font-size:11px; white-space:nowrap; }
  .alog-badge.success { background:#e6f6ec; color:#1a7f37; }
  .alog-badge.failed { background:#fdecec; color:#c0392b; }
  .alog-badge.denied { background:#fdf3e3; color:#b7791f; }
  .alog-badge.cleared { background:#f1f3f5; color:#667; }
  .alog-badge.submitted { background:#e7f1fb; color:#2b6cb0; }
  .alog-badge.emergency { background:#fdecec; color:#c0392b; border:1px solid #f5c6cb; }
  .alog-pager { margin-top:14px; display:flex; gap:6px; align-items:center; flex-wrap:wrap; }
  .alog-pager a, .alog-pager span.cur { display:inline-block; padding:5px 11px; border:1px solid #d5dce4; border-radius:4px; text-decoration:none; color:#3d5a80; font-size:13px; background:#fff; }
  .alog-pager span.cur { background:#3d5a80; color:#fff; border-color:#3d5a80; }
  .alog-note { font-size:12px; line-height:1.9; color:#5a6675; background:#f7f9fb; border:1px solid #e8e8e8; border-radius:8px; padding:12px 14px; margin-bottom:16px; }
  .alog-ok { background:#e6f6ec; border:1px solid #b7e4c7; color:#1a7f37; border-radius:6px; padding:9px 13px; margin-bottom:14px; font-size:13px; }
  .alog-warn { background:#fdf3e3; border:1px solid #f0d9b5; color:#9a6700; border-radius:6px; padding:9px 13px; margin-bottom:14px; font-size:13px; }
  .alog-del-btn { padding:3px 10px; font-size:12px; background:#fdecec; color:#c0392b; border:1px solid #f5c6cb; border-radius:4px; cursor:pointer; white-space:nowrap; }
  .alog-clear-btn { padding:7px 14px; font-size:13px; background:#c0392b; color:#fff; border:1px solid #a93226; border-radius:4px; cursor:pointer; }
</style>

<div class="card">
  <h3 style="color:#3d5a80;margin-bottom:6px;">后台管理日志（操作审计）</h3>
  <div class="muted" style="margin-bottom:14px;">共 <b><?= (int)$alRes['total'] ?></b> 条记录（当前筛选）。记录后台写操作与管理员登录，用于安全审计与追责。</div>

  <div class="alog-note">
    <b>记录范围：</b>后台所有写操作（保存 / 删除 / 上传 / 权限变更 / 配置修改等）与管理员登录成功、失败；含操作人、时间、IP、动作、对象、脱敏参数与 User-Agent。<br>
    <b>查看 / 导出：</b>仅超级管理员可见；导出为 CSV（UTF-8 BOM，Excel 直接打开，按当前筛选）。导出动作本身另记入「订单工作台 → 导出记录」专项审计。
  </div>

  <?php if (!empty($_GET['del'])): ?>
    <div class="alog-ok">日志记录已删除。</div>
  <?php endif; ?>
  <?php if (!empty($_GET['cleared'])): ?>
    <div class="alog-ok">已清空全部管理日志，未保留任何数据（含清空凭证）。</div>
  <?php endif; ?>

  <?php if ($isEmergency): ?>
    <div class="alog-note">
      <b>应急超管口径：</b>应急超管（隐藏 administrator）成功登录后的操作<b>不写入、不显示、不导出</b>管理日志；历史应急记录保留在数据库中，但不在本页列表与 CSV 导出里重现。登录失败（未认证）仍会留痕，用于防爆破审计。<br>
      <b>删除权限：</b>单条删除与清空<b>仅应急超管</b>（隐藏 administrator）可操作；普通超级管理员（role=super 但非应急）只能查看与导出，页面不显示删除按钮，后端亦强制 403。<br>
      <b>清空说明：</b>清空为<b>物理删除全部记录且不保留任何凭证</b>（含本次清空动作本身），清空后表内无任何数据、不可恢复；该操作仅应急超管可执行。
    </div>
    <form method="post" action="/admin/" style="margin-bottom:14px;" onsubmit="return confirm('确认清空全部后台管理日志？\n\n将物理删除全部日志，且不保留任何凭证（含本次清空记录），此操作不可恢复！');">
      <?= csrf_field() ?>
      <input type="hidden" name="do" value="admin_log_clear">
      <button type="submit" class="alog-clear-btn">清空全部日志（仅应急超管）</button>
    </form>
  <?php endif; ?>

  <form method="get" action="/admin/" class="alog-bar">
    <input type="hidden" name="a" value="admin_log">
    <input type="text" name="kw" value="<?= e($alFilter['kw'] ?? '') ?>" placeholder="账号/姓名/摘要/动作/对象/IP">
    <select name="module">
      <option value="">全部模块</option>
      <?php foreach ($modules as $mk => $ml): ?>
        <option value="<?= e($mk) ?>" <?= ($alFilter['module'] ?? '') === $mk ? 'selected' : '' ?>><?= e($ml) ?></option>
      <?php endforeach; ?>
    </select>
    <input type="text" name="admin_code" value="<?= e($alFilter['admin_code'] ?? '') ?>" placeholder="操作人账号" style="min-width:110px;">
    <input type="text" name="ip" value="<?= e($alFilter['ip'] ?? '') ?>" placeholder="IP" style="min-width:110px;">
    <select name="result">
      <option value="">全部结果</option>
      <?php foreach ($resultMap as $rk => $rl): ?>
        <option value="<?= e($rk) ?>" <?= ($alFilter['result'] ?? '') === $rk ? 'selected' : '' ?>><?= e($rl) ?></option>
      <?php endforeach; ?>
    </select>
    <input type="date" name="date_from" value="<?= e($alFilter['date_from'] ?? '') ?>" title="开始日期">
    <span class="muted">至</span>
    <input type="date" name="date_to" value="<?= e($alFilter['date_to'] ?? '') ?>" title="结束日期">
    <button type="submit" class="btn">筛选</button>
    <a class="btn gray" href="/admin/?a=admin_log">重置</a>
    <a class="btn orange" href="/admin/?a=admin_log&<?= e($alQuery(['export' => 1])) ?>" title="按当前筛选导出管理日志 CSV（UTF-8 BOM）">导出 CSV</a>
  </form>

  <div style="overflow-x:auto;">
  <table class="alog-table">
    <thead>
      <tr>
        <th class="alog-col-id">ID</th><th>时间</th><th>操作人</th><th>动作</th><th>模块</th><th>对象</th><th>摘要</th><th>IP</th><th>结果</th><th>详情</th><th>操作</th>
      </tr>
    </thead>
    <tbody>
    <?php if (!$alRes['rows']): ?>
      <tr><td colspan="11" style="text-align:center;color:#8a97a5;padding:26px;">暂无管理日志（后台写操作与登录会自动记录）。</td></tr>
    <?php else: foreach ($alRes['rows'] as $r):
      $actionKey = (string)($r['action'] ?? '');
      $actionName = $actionMap[$actionKey][1] ?? $actionKey;
      $resultKey = (string)($r['result'] ?? 'submitted');
      $resultLabel = $resultMap[$resultKey] ?? $resultKey;
      $isEm = (int)($r['is_emergency'] ?? 0) === 1;
    ?>
      <tr>
        <td class="alog-mono alog-col-id">#<?= (int)$r['id'] ?></td>
        <td class="alog-mono" style="white-space:nowrap;"><?= e($r['created_at'] ?? '') ?></td>
        <td style="white-space:nowrap;">
          <?= e($r['admin_name'] ?? '') ?: '<span class="muted">—</span>' ?>
          <div class="muted alog-mono"><?= e($r['admin_code'] ?? '') ?><?= e($r['admin_role'] ?? '') !== '' ? ' / ' . e($r['admin_role']) : '' ?></div>
          <?php if ($isEm): ?><span class="alog-badge emergency">应急超管</span><?php endif; ?>
        </td>
        <td style="max-width:128px;">
          <div style="font-weight:600;"><?= e($actionName) ?></div>
          <div class="alog-mono muted"><?= e($actionKey) ?></div>
        </td>
        <td style="white-space:nowrap;"><?= e($r['module'] ?? '') ?: '<span class="muted">—</span>' ?></td>
        <td class="alog-mono" style="white-space:nowrap;"><?= e($r['target_type'] ?? '') ?><?= trim((string)($r['target_id'] ?? '')) !== '' ? ' #' . e($r['target_id']) : '' ?></td>
        <td style="max-width:170px;"><?= e($r['summary'] ?? '') ?></td>
        <td class="alog-mono" style="white-space:nowrap;"><?= e($r['ip'] ?? '') ?: '<span class="muted">—</span>' ?></td>
        <td style="white-space:nowrap;"><span class="alog-badge <?= e($resultKey) ?>"><?= e($resultLabel) ?></span></td>
        <td style="max-width:210px;">
          <?php if (trim((string)($r['params_json'] ?? '')) !== ''): ?>
            <details><summary style="cursor:pointer;color:#3d5a80;">参数</summary>
              <pre style="white-space:pre-wrap;word-break:break-all;font-size:11px;margin-top:4px;max-height:160px;overflow:auto;background:#f7f9fb;padding:6px;border-radius:4px;"><?= e($r['params_json']) ?></pre>
            </details>
          <?php else: ?><span class="muted">—</span><?php endif; ?>
          <div class="muted" style="font-size:11px;margin-top:3px;word-break:break-all;" title="<?= e($r['user_agent'] ?? '') ?>"><?= e(mb_substr((string)($r['user_agent'] ?? ''), 0, 80)) ?></div>
        </td>
        <td style="white-space:nowrap;">
          <?php if ($isEmergency): ?>
            <form method="post" action="/admin/" style="display:inline" onsubmit="return confirm('确认删除日志 #<?= (int)$r['id'] ?>？此操作不可恢复。');">
              <?= csrf_field() ?>
              <input type="hidden" name="do" value="admin_log_del">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button type="submit" class="alog-del-btn">删除</button>
            </form>
          <?php else: ?>
            <span class="muted">—</span>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody>
  </table>
  </div>

  <?php if ((int)($alRes['pages'] ?? 1) > 1): ?>
  <div class="alog-pager">
    <?php for ($p = 1; $p <= (int)$alRes['pages']; $p++): ?>
      <?php if ($p === (int)$alRes['page']): ?><span class="cur"><?= $p ?></span>
      <?php else: ?><a href="/admin/?a=admin_log&<?= e($alQuery(['page' => $p])) ?>"><?= $p ?></a><?php endif; ?>
    <?php endfor; ?>
    <span class="muted" style="margin-left:8px;">第 <?= (int)$alRes['page'] ?> / <?= (int)$alRes['pages'] ?> 页 · 每页 20 条</span>
  </div>
  <?php endif; ?>
</div>
