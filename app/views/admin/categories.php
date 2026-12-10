<?php
$pdo = DB::pdo();
$sectionName = [];
foreach (Section::byModel('line') as $s) { $sectionName[$s['pkid']] = $s['cname']; }
$lineIds = array_keys($sectionName);
// 当前栏目（与路由默认值一致）
$sec = trim($_GET['sec'] ?? ($lineIds[0] ?? ''));
if (!isset($sectionName[$sec])) $sec = $lineIds[0] ?? '';
// 区域聚合栏目（按省份多选）由控制器 case 'categories' 传入；此处兜底默认值
$groundCfg = is_array($groundCfg ?? null) ? $groundCfg : [];
$groundProvinces = is_array($groundProvinces ?? null) ? $groundProvinces : [];
$groundOk = !empty($groundOk);

$editId = (int)($_GET['edit'] ?? 0);
$edit = null;
if ($editId > 0) {
    $st = $pdo->prepare("SELECT * FROM code_mudi WHERE id = ?");
    $st->execute([$editId]);
    $edit = $st->fetch() ?: null;
}

// 当前栏目下全部分类，按层级 + 排序取平，再在视图里递归
$rows = $pdo->prepare("SELECT * FROM code_mudi WHERE pid = ? ORDER BY parentid ASC, sortid ASC, id ASC");
$rows->execute([$sec]);
$rows = $rows->fetchAll();

// 按 parentid 建索引
$byParent = ['0' => []];
foreach ($rows as $r) {
    $byParent[$r['parentid']][] = $r;
}

// 统计每个分类下挂的线路数（addressz=编码 或 同栏目 addressg=名称）；OR 合并去重，避免同一线路同时命中两口径被重复计数
$countLines = function (array $node) use ($pdo, $sec): int {
    $sql = "SELECT COUNT(*) FROM pro_data WHERE addressz = " . $pdo->quote($node['pkid'])
         . " OR (addressg = " . $pdo->quote($node['cname']) . " AND parentid = " . $pdo->quote($sec) . ")";
    return (int)$pdo->query($sql)->fetchColumn();
};

// 递归输出树形行
function cat_tree(array $children, array $byParent, callable $countLines, int $depth, string $sec): void
{
    foreach ($children as $node):
        $hasChild = !empty($byParent[$node['pkid']]);
        $lineCnt = $countLines($node);
        ?>
        <tr class="cat-row <?= $depth === 0 ? 'cat-root' : 'cat-child' ?>"
            data-pkid="<?= e($node['pkid']) ?>" data-parent="<?= e($node['parentid']) ?>" data-depth="<?= (int)$depth ?>"
            <?= $depth > 0 ? 'style="display:none;"' : '' ?>>
          <td style="padding-left:<?= 12 + $depth * 22 ?>px;">
            <?php if ($hasChild): ?>
              <span class="cat-toggle" title="展开 / 收起下级">▶</span>
            <?php else: ?>
              <span class="cat-toggle cat-toggle-leaf">·</span>
            <?php endif; ?>
            <span class="cat-label<?= $hasChild ? ' cat-label-parent' : '' ?>"><?= str_repeat('└ ', $depth) . e($node['cname']) ?></span>
            <span class="muted">（<?= e($node['pkid']) ?>）</span>
          </td>
          <td><?= '第 ' . (int)$node['levels'] . ' 级' ?></td>
          <td><?= $lineCnt ?> 条线路</td>
          <td style="white-space:nowrap;">
            <a class="btn gray" href="/admin/?a=categories&sec=<?= e($sec) ?>&edit=<?= (int)$node['id'] ?>">编辑</a>
            <a class="btn gray" href="/admin/?a=categories&sec=<?= e($sec) ?>&add=<?= (int)$node['id'] ?>" style="background:#3d5a80;">+ 子分类</a>
            <form method="post" action="/admin/" style="display:inline;" onsubmit="return confirm('确认删除分类「<?= e($node['cname']) ?>」？')">
              <input type="hidden" name="do" value="cat_del"><input type="hidden" name="id" value="<?= (int)$node['id'] ?>">
              <?= csrf_field() ?>
              <button class="btn gray" type="submit" style="background:#c00;">删除</button>
            </form>
          </td>
        </tr>
        <?php
        if ($hasChild) cat_tree($byParent[$node['pkid']], $byParent, $countLines, $depth + 1, $sec);
    endforeach;
}

// 新增子分类时指定的父节点
$addParentId = (int)($_GET['add'] ?? 0);
$addParent = null;
if ($addParentId > 0) {
    $ap = $pdo->prepare("SELECT * FROM code_mudi WHERE id = ?");
    $ap->execute([$addParentId]);
    $addParent = $ap->fetch() ?: null;
}

// 编辑/新增表单的父节点下拉选项（当前栏目内所有分类，缩进展示）
$parentOptions = function (array $children, array $byParent, int $depth, string $selected) use (&$parentOptions) {
    foreach ($children as $n) {
        $label = str_repeat('— ', $depth) . $n['cname'];
        $sel = $selected === $n['pkid'] ? 'selected' : '';
        echo '<option value="' . e($n['pkid']) . '" ' . $sel . '>' . e($label) . '</option>';
        if (!empty($byParent[$n['pkid']])) $parentOptions($byParent[$n['pkid']], $byParent, $depth + 1, $selected);
    }
};

// 表单当前值
$formPid = $edit['pid'] ?? $sec;
$formParent = $edit['parentid'] ?? ($addParent['pkid'] ?? '0');
?>
<div class="card">
  <h3 style="color:#3d5a80;margin-bottom:14px;">线路分类管理
    <span class="muted" style="font-size:12px;font-weight:normal;">栏目：<?= e($sectionName[$sec]) ?>（可在下方切换栏目）</span>
  </h3>

  <div class="form-row" style="margin-bottom:14px;">
    <?php foreach ($sectionName as $k => $v): if (!Auth::isSuper() && !Auth::can($k)) continue; // 普通管理员仅可切换被授权的线路栏目 ?>
      <a class="btn <?= $sec === $k ? '' : 'gray' ?>" href="/admin/?a=categories&sec=<?= e($k) ?>"
         style="margin-right:8px;<?= $sec === $k ? '' : 'background:#888;' ?>"><?= e($v) ?></a>
    <?php endforeach; ?>
  </div>

  <?php if (!empty($catError)): ?><div class="err" style="color:#c00;margin-bottom:12px;"><?= e($catError) ?></div><?php endif; ?>

  <form method="post" action="/admin/" style="border:1px solid #eee;border-radius:6px;padding:14px;margin-bottom:18px;">
    <input type="hidden" name="do" value="cat_save">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <input type="hidden" name="pid" value="<?= e($formPid) ?>">
    <div class="form-row"><label>分类名称</label>
      <input type="text" name="cname" value="<?= e($edit['cname'] ?? '') ?>" placeholder="如：欧洲线路 / 法国" required>
    </div>
    <div class="form-row"><label>上级分类</label>
      <select name="parentid">
        <option value="0" <?= $formParent === '0' ? 'selected' : '' ?>>— 作为当前栏目下的一级分类 —</option>
        <?php $parentOptions($byParent['0'] ?? [], $byParent, 1, $formParent); ?>
      </select>
    </div>
    <button class="btn" type="submit"><?= $edit ? '保存修改' : ($addParent ? '在「' . e($addParent['cname']) . '」下新增子分类' : '新增一级分类') ?></button>
    <?php if ($edit || $addParent): ?><a class="btn gray" href="/admin/?a=categories&sec=<?= e($sec) ?>">取消</a><?php endif; ?>
  </form>

  <table class="cat-tree-table">
    <tr><th>分类名称</th><th>层级</th><th>线路数</th><th>操作</th></tr>
    <?php cat_tree($byParent['0'] ?? [], $byParent, $countLines, 0, $sec); ?>
    <?php if (!$rows): ?><tr><td colspan="4" class="muted" style="text-align:center;padding:20px;">当前栏目暂无分类，请在上方新增。</td></tr><?php endif; ?>
  </table>
  <p class="muted" style="margin-top:12px;">说明：默认只显示一级分类，点击分类名称前的 <b>▶</b> 可逐层展开 / 收起下级；分类不限层级，可在任意分类下继续添加子分类；删除前需清空其下子分类与线路归属。</p>
  <style>
    .cat-tree-table .cat-toggle{display:inline-block;width:16px;text-align:center;cursor:pointer;color:#3d5a80;font-size:11px;user-select:none;transition:transform .15s ease;}
    .cat-tree-table .cat-toggle-leaf{cursor:default;color:#c4ccd6;}
    .cat-tree-table .cat-label-parent{font-weight:600;color:#2b3a4a;cursor:pointer;}
    .cat-tree-table tr.cat-open > td:first-child .cat-toggle{transform:rotate(90deg);}
  </style>
  <script>
  (function () {
    var table = document.querySelector('.cat-tree-table');
    if (!table) return;
    var rows = Array.prototype.slice.call(table.querySelectorAll('tr.cat-row'));
    var byParent = {};
    rows.forEach(function (r) {
      var p = r.getAttribute('data-parent') || '0';
      (byParent[p] = byParent[p] || []).push(r);
    });
    function descendants(pkid) {
      var out = [], stack = (byParent[pkid] || []).slice();
      while (stack.length) {
        var cur = stack.pop();
        out.push(cur);
        var cp = cur.getAttribute('data-pkid');
        (byParent[cp] || []).forEach(function (c) { stack.push(c); });
      }
      return out;
    }
    table.addEventListener('click', function (e) {
      var hit = e.target.closest('.cat-toggle:not(.cat-toggle-leaf), .cat-label-parent');
      if (!hit) return;
      var row = hit.closest('tr.cat-row');
      if (!row) return;
      var pkid = row.getAttribute('data-pkid');
      var kids = byParent[pkid] || [];
      if (!kids.length) return;
      var open = row.classList.toggle('cat-open');
      if (open) {
        kids.forEach(function (k) { k.style.display = ''; });
      } else {
        descendants(pkid).forEach(function (d) {
          d.style.display = 'none';
          d.classList.remove('cat-open');
        });
      }
    });
  })();
  </script>
</div>

<?php if ($sec === 'CK02'): ?>
<div class="card" style="margin-top:18px;">
  <h3 style="color:#3d5a80;margin-bottom:14px;">区域聚合栏目（按省份多选）
    <span class="muted" style="font-size:12px;font-weight:normal;">作用于国内旅游 CK02 与前台「周边旅游」CK03 聚合入口；与上方当前切换的分类栏目无关</span>
  </h3>
  <?php if (!empty($groundOk)): ?><div style="color:#1a7f37;margin-bottom:12px;">区域聚合栏目配置已保存。</div><?php endif; ?>
  <div class="muted" style="margin-bottom:14px;font-size:12px;line-height:1.8;">
    勾选若干省份作为前台<b>区域聚合栏目</b>（当前聚合入口为「周边旅游」CK03）的展示范围：聚合页按所选省份及其下属城市，从国内旅游（CK02）线路中自动召回展示，线路数据统一保存在国内旅游栏目，无需迁移。开启下方「国内旅游前台隐藏」后，所选省份将从国内旅游（CK02）的目的地 chips 与栏目落地页分组中隐藏；<b>线路数据保留</b>，关键词搜索与直接访问链接仍可打开。本配置仅超级管理员可修改。
  </div>
  <form method="post" action="/admin/">
    <input type="hidden" name="do" value="ground_config_save">
    <input type="hidden" name="sec" value="<?= e($sec) ?>">
    <?= csrf_field() ?>
    <div class="form-row">
      <label style="display:flex;align-items:center;gap:8px;font-weight:normal;">
        <input type="checkbox" name="enabled" value="1" style="width:auto;" <?= !empty($groundCfg['enabled']) ? 'checked' : '' ?>>
        启用区域聚合栏目配置
      </label>
    </div>
    <div class="form-row">
      <label style="display:flex;align-items:center;gap:8px;font-weight:normal;">
        <input type="checkbox" name="hide_domestic" value="1" style="width:auto;" <?= !empty($groundCfg['hide_domestic']) ? 'checked' : '' ?>>
        在国内旅游（CK02）前台隐藏所选省份入口（chips / 落地页分组）；不影响搜索与直接 URL
      </label>
    </div>
    <div class="form-row" style="align-items:flex-start;">
      <label style="display:block;font-weight:normal;width:100%;">
        聚合省份（按七大区分组，可多选；仅列出国内 CK02 省级节点）
        <div style="margin-top:8px;border:1px solid #e8e8e8;border-radius:6px;padding:10px 12px;max-height:300px;overflow:auto;">
          <?php
          $selGround = array_flip(array_map('strval', (array)($groundCfg['provinces'] ?? [])));
          $lastG = '';
          foreach (($groundProvinces ?? []) as $gp):
              $gname = (string)($gp['gname'] ?? '其他');
              if ($gname !== $lastG) {
                  if ($lastG !== '') echo '</div>';
                  echo '<div style="margin:8px 0 4px;font-weight:600;color:#3d5a80;font-size:13px;">' . e($gname) . '</div><div style="display:flex;flex-wrap:wrap;gap:6px 16px;">';
                  $lastG = $gname;
              }
              $ck = isset($selGround[(string)$gp['pkid']]) ? 'checked' : '';
              echo '<label style="display:inline-flex;align-items:center;gap:5px;font-weight:normal;font-size:13px;min-width:128px;"><input type="checkbox" name="provinces[]" value="' . e($gp['pkid']) . '" style="width:auto;" ' . $ck . '> ' . e($gp['cname']) . '</label>';
          endforeach;
          if ($lastG !== '') echo '</div>';
          if (empty($groundProvinces)) echo '<div class="muted">未读取到国内省级节点。</div>';
          ?>
        </div>
      </label>
    </div>
    <div style="margin-top:14px;">
      <button class="btn" type="submit">保存区域聚合配置</button>
    </div>
  </form>
</div>
<?php endif; ?>
