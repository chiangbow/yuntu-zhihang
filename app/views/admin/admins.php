<?php
$pdo = DB::pdo();
$roleName = ['super' => '超级管理员', 'admin' => '普通管理员'];

// 可授权板块分组（与后台入口 $FIXED_SECTIONS / $ADMIN_SECTIONS 保持一致）
$lineSections = Section::byModel('line');
$newsSections = Section::byModel('news');
// 业务功能：日常运营类
$bizSections = [
    'orders' => '订单管理', 'banners' => '图片/轮播', 'recommend' => '推荐线路',
    'members' => '会员管理', 'about' => '公司介绍', 'custom' => '定制旅游',
];
// 系统设置类板块仅超级管理员拥有，不对普通管理员开放；此处仅用于列表“已授权板块”中文名映射，表单不渲染勾选
$sysSections = [
    'blockwords' => '屏蔽词管理', 'sections' => '栏目管理', 'admins' => '管理员账号',
    'settings' => '站点设置', 'other' => '其他设置', 'layout' => '页面排版',
];
// 全量 code=>名称 映射，用于列表“已授权板块”中文名展示
$sectionName = [];
foreach ($lineSections as $s) { $sectionName[$s['pkid']] = $s['cname']; }
foreach ($newsSections as $s) { $sectionName[$s['pkid']] = $s['cname']; }
$sectionName = array_merge($sectionName, $bizSections, $sysSections);

$actorIsSuper = Auth::isSuper();

$editId = (int)($_GET['edit'] ?? 0);
$edit = null;
if ($editId > 0) {
    $st = $pdo->prepare("SELECT * FROM sys_admin WHERE id = ?");
    $st->execute([$editId]);
    $cand = $st->fetch() ?: null;
    // 应急账号不在后台开放编辑；普通管理员也不能打开超级管理员的编辑表单（后端另有兜底）
    if ($cand && (int)($cand['emergency'] ?? 0) === 0
        && ($actorIsSuper || ($cand['role'] ?? 'admin') !== 'super')) {
        $edit = $cand;
    }
}

// 列表默认隐藏应急超管（应急账号仅由钥匙 + 兜底脚本操作）
$list = $pdo->query("SELECT id, adminc, ushowname, role, sections, sortid FROM sys_admin WHERE COALESCE(emergency,0)=0 ORDER BY sortid ASC, id ASC")->fetchAll();
$curId = (int)($_SESSION['admin_id'] ?? 0);

// 编辑账号已勾选的板块
$editSections = $edit ? array_values(array_filter(array_map('trim', explode(',', (string)$edit['sections'])))) : [];

// 渲染一组授权复选框；$groupKey 用于前端区分“系统设置”组（不参与一键全选）
$renderPermGroup = function (string $title, array $items, array $checked, string $groupKey, string $hint = '') {
    if (!$items) return;
    echo '<div class="perm-group" data-group="' . e($groupKey) . '" style="margin:10px 0 4px;">';
    echo '<div style="font-weight:600;color:#3d5a80;margin-bottom:4px;">' . e($title);
    if ($hint !== '') echo ' <span class="muted" style="font-weight:normal;font-size:12px;">' . e($hint) . '</span>';
    echo '</div>';
    echo '<span style="display:flex;flex-wrap:wrap;gap:8px 18px;">';
    foreach ($items as $code => $name) {
        $on = in_array($code, $checked, true) ? 'checked' : '';
        echo '<label style="display:inline-flex;align-items:center;gap:5px;flex:0 0 auto;white-space:nowrap;font-weight:normal;">';
        echo '<input type="checkbox" name="sections[]" value="' . e($code) . '" ' . $on . ' class="perm-cb" data-group="' . e($groupKey) . '"> ' . e($name);
        echo '</label>';
    }
    echo '</span></div>';
};
?>
<div class="card">
  <h3 style="color:#3d5a80;margin-bottom:14px;">管理员账号（<?= count($list) ?> 个）</h3>

  <?php if (!empty($adminError)): ?><div class="err" style="color:#c00;margin-bottom:12px;"><?= e($adminError) ?></div><?php endif; ?>
  <?php if (!empty($adminOk)): ?><div style="color:#1a7f37;margin-bottom:12px;">保存成功。</div><?php endif; ?>

  <form method="post" action="/admin/" style="border:1px solid #eee;border-radius:6px;padding:14px;margin-bottom:18px;">
    <input type="hidden" name="do" value="admin_save">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="form-row"><label>登录账号</label>
      <input type="text" name="adminc" value="<?= e($edit['adminc'] ?? '') ?>" <?= $edit ? 'readonly' : '' ?> placeholder="登录用户名，创建后不可改">
    </div>
    <div class="form-row"><label>昵称 / 显示名</label>
      <input type="text" name="ushowname" value="<?= e($edit['ushowname'] ?? '') ?>" placeholder="后台显示名称">
    </div>
    <div class="form-row"><label>账号类型</label>
      <select name="role" id="roleSelect">
        <option value="super" <?= ($edit['role'] ?? 'admin') === 'super' ? 'selected' : '' ?>>超级管理员（全部权限）</option>
        <option value="admin" <?= ($edit['role'] ?? 'admin') === 'admin' ? 'selected' : '' ?>>普通管理员（按下方板块授权）</option>
      </select>
    </div>
    <div class="form-row" id="permBox">
      <label>授权板块（仅普通管理员生效，可多选）</label>
      <div style="border:1px dashed #d5dce6;border-radius:6px;padding:10px 12px;background:#fafbfc;">
        <div style="margin-bottom:6px;">
          <button type="button" class="btn gray" id="permAll" style="padding:3px 12px;">全选</button>
          <button type="button" class="btn gray" id="permNone" style="padding:3px 12px;">清空</button>
          <span class="muted" style="margin-left:8px;">仅可授权线路/资讯栏目与业务功能；<b>系统设置类功能（屏蔽词、栏目管理、管理员账号、站点设置、其他设置、页面排版）仅超级管理员可用，不对普通管理员授权</b>。超级管理员默认拥有全部权限，无需勾选。</span>
        </div>
        <?php
        $renderPermGroup('线路栏目', array_column($lineSections, 'cname', 'pkid'), $editSections, 'line', '勾选线路栏目仅控制「线路管理」列表与线路增删改；「线路分类管理」（分类树新增 / 编辑 / 删除）仅超级管理员可用，不在此授权。');
        $renderPermGroup('资讯栏目', array_column($newsSections, 'cname', 'pkid'), $editSections, 'news');
        $renderPermGroup('业务功能', $bizSections, $editSections, 'biz');
        // 系统设置组（$sysSections）不对普通管理员渲染勾选，仅超管拥有；见 Auth::SUPER_ONLY_SECTIONS
        ?>
      </div>
    </div>
    <div class="form-row"><label><?= $edit ? '重置密码（留空则不修改）' : '初始密码（至少 6 位）' ?></label>
      <input type="password" name="password" autocomplete="new-password">
    </div>
    <button class="btn" type="submit"><?= $edit ? '保存修改' : '新增管理员' ?></button>
    <?php if ($edit): ?><a class="btn gray" href="/admin/?a=admins">取消编辑</a><?php endif; ?>
  </form>

  <table>
    <tr><th>ID</th><th>登录账号</th><th>昵称</th><th>角色 / 授权板块</th><th>操作</th></tr>
    <?php foreach ($list as $r): ?>
    <tr>
      <td><?= (int)$r['id'] ?></td>
      <td><?= e($r['adminc']) ?></td>
      <td><?= e($r['ushowname']) ?></td>
      <td>
        <?= e($roleName[$r['role']] ?? $r['role']) ?>
        <?php if ($r['role'] !== 'super'):
          $secs = array_values(array_filter(array_map('trim', explode(',', (string)$r['sections']))));
          if (in_array('*', $secs, true)) {
              echo '<div class="muted">全部板块</div>';
          } else {
              $names = [];
              foreach ($secs as $s) { if (isset($sectionName[$s])) $names[] = $sectionName[$s]; }
              echo '<div class="muted">' . ($names ? e(implode('、', $names)) : '未授权板块') . '</div>';
          }
        endif; ?>
      </td>
      <td style="white-space:nowrap;">
        <?php if ($r['role'] === 'super' && !$actorIsSuper): ?>
          <span class="muted">仅超管可操作</span>
        <?php else: ?>
          <a class="btn gray" href="/admin/?a=admins&edit=<?= (int)$r['id'] ?>">编辑</a>
          <?php if ((int)$r['id'] !== $curId): ?>
          <form method="post" action="/admin/" style="display:inline;" onsubmit="return confirm('确认删除该管理员账号？')">
            <input type="hidden" name="do" value="admin_del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <?= csrf_field() ?>
            <button class="btn gray" type="submit" style="background:#c00;">删除</button>
          </form>
          <?php else: ?>
          <span class="muted">当前账号</span>
          <?php endif; ?>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
</div>
<script>
(function () {
  var roleSel = document.getElementById('roleSelect');
  var permBox = document.getElementById('permBox');
  var cbs = permBox ? permBox.querySelectorAll('input[type=checkbox]') : [];
  function syncRole() {
    var isSuper = roleSel && roleSel.value === 'super';
    cbs.forEach(function (cb) { cb.disabled = isSuper; });
    if (permBox) permBox.style.opacity = isSuper ? '0.55' : '1';
  }
  if (roleSel) { roleSel.addEventListener('change', syncRole); syncRole(); }
  // 全选：表单内仅剩线路/资讯/业务可授权项（系统设置组已不渲染）
  var allBtn = document.getElementById('permAll');
  var noneBtn = document.getElementById('permNone');
  if (allBtn) allBtn.addEventListener('click', function () {
    cbs.forEach(function (cb) { if (!cb.disabled) cb.checked = true; });
  });
  if (noneBtn) noneBtn.addEventListener('click', function () {
    cbs.forEach(function (cb) { if (!cb.disabled) cb.checked = false; });
  });
})();
</script>
