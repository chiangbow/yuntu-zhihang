<?php
// 首页左侧导航弹层 · 后台可视化管理（仅超级管理员；权限由控制器 Auth::can('navflyout') 拦截）
// 本页只改内容（文字 / 图片 / 链接），前台样式与布局固定不变。
$navGroups = is_array($navGroups ?? null) ? $navGroups : [];
$navImgMap = is_array($navImgMap ?? null) ? $navImgMap : [];
$navLinks  = is_array($navLinks ?? null) ? $navLinks : [];
$navCustom = NavFlyout::groups() !== null;

$pidOptions = [
    ''     => '全局热门（跨栏目搜索）',
    'CK01' => '国际旅游',
    'CK02' => '国内旅游',
    'CK03' => '周边旅游',
];

// 汇总全部地名，供图片/链接输入框的 datalist 自动补全
$allNames = [];
foreach ($navGroups as $g) {
    foreach (['hot', 'photos'] as $k) {
        foreach (($g[$k] ?? []) as $n) {
            $n = trim((string)$n);
            if ($n !== '') $allNames[$n] = true;
        }
    }
    foreach (($g['subs'] ?? []) as $sub) {
        foreach (($sub['l'] ?? []) as $n) {
            $n = trim((string)$n);
            if ($n !== '') $allNames[$n] = true;
        }
    }
}
$allNames = array_keys($allNames);

$nfTextarea = function ($arr) {
    return e(implode("\n", is_array($arr) ? $arr : []));
};
?>
<div class="card">
  <h3 style="margin-bottom:6px;color:#3d5a80;">首页左侧导航弹层管理</h3>
  <p class="muted" style="margin:0 0 12px;line-height:1.7;">
    管理首页左侧导航的 <b>八组弹层内容</b>：组名、热词、图片格地名、二级分组地名、图片与自定义跳转链接。
    仅<b>超级管理员</b>可访问与修改；前台格子尺寸、颜色、间距等样式固定，本页只改内容，保存后首页即时生效。
    地名每行一个（也可用逗号/顿号分隔），顺序即前台显示顺序。
  </p>

  <?php if (!empty($navOk)): ?><div class="muted" style="color:#2a7f3d;margin-bottom:10px;">✓ 导航文字结构已保存，前台首页左侧导航已更新。</div><?php endif; ?>
  <?php if (!empty($navImgOk)): ?><div class="muted" style="color:#2a7f3d;margin-bottom:10px;">✓ 图片已上传并绑定到对应地名。</div><?php endif; ?>
  <?php if (!empty($navImgErr)): ?><div class="err" style="margin-bottom:10px;">图片上传失败：请确认已填写地名，且图片为 jpg/png/gif/webp、大小不超过 5MB。</div><?php endif; ?>
  <?php if (!empty($navImgDel)): ?><div class="muted" style="color:#2a7f3d;margin-bottom:10px;">✓ 已移除该地名的自定义图片映射（服务器上的图片文件保留，不会被删除）。</div><?php endif; ?>
  <?php if (!empty($navLinksOk)): ?><div class="muted" style="color:#2a7f3d;margin-bottom:10px;">✓ 自定义跳转链接已保存。</div><?php endif; ?>
  <?php if (!empty($navReset)): ?><div class="muted" style="color:#2a7f3d;margin-bottom:10px;">✓ 已恢复为系统内置默认导航（后台自定义文字 / 图片映射 / 链接已清除；已上传图片文件保留）。</div><?php endif; ?>
  <?php if (!empty($navGroundOk)): ?><div class="muted" style="color:#2a7f3d;margin-bottom:10px;">✓ 周边目的地已按当前辐射省份同步，前台首页左侧导航即时生效；同步前配置已自动备份到 D:/temp/1。</div><?php endif; ?>
  <?php if (!empty($navGroundErr)): ?><div class="err" style="margin-bottom:10px;">周边同步失败：未找到唯一的「周边」二级分组，或当前周边辐射省份无有效节点。请先在下方卡片一确认存在标题含「周边」的分组，并在「系统设置 → 其他设置」勾选周边辐射省份。</div><?php endif; ?>

  <div class="muted" style="margin-bottom:14px;padding:8px 12px;background:#f4f7fb;border-radius:6px;">
    当前状态：<?= $navCustom ? '<b style="color:#2a7f3d;">已使用后台自定义配置</b>' : '尚未保存过，当前显示<b>系统内置默认八组</b>；在下方修改并保存后即转为后台自定义。' ?>
  </div>
</div>

<!-- 卡片一：八组文字结构 -->
<div class="card">
  <h3 style="margin-bottom:12px;color:#3d5a80;">一、导航分组与地名（文字结构）</h3>
  <form method="post" action="/admin/">
    <input type="hidden" name="do" value="navflyout_save">
    <?= csrf_field() ?>

    <?php foreach ($navGroups as $gi => $g):
        $g = is_array($g) ? $g : [];
        $gTitle = (string)($g['title'] ?? '');
        $gPanel = (string)($g['panel'] ?? '');
        $gPid   = (string)($g['pid'] ?? '');
        $gGlobal = !empty($g['global']);
        $subs = is_array($g['subs'] ?? null) ? $g['subs'] : [];
    ?>
    <details class="nf-group" style="border:1px solid #e3e8ef;border-radius:8px;margin-bottom:12px;background:#fff;">
      <summary style="cursor:pointer;padding:10px 14px;font-weight:600;color:#3d5a80;user-select:none;">
        第 <?= (int)$gi + 1 ?> 组 · <?= e($gTitle !== '' ? $gTitle : '未命名组') ?>
        <span class="muted" style="font-weight:400;font-size:12px;">（热词 <?= count($g['hot'] ?? []) ?> · 图片格 <?= count($g['photos'] ?? []) ?> · 二级分组 <?= count($subs) ?>）</span>
      </summary>
      <div style="padding:12px 14px;border-top:1px solid #eef2f7;">
        <div style="display:grid;grid-template-columns:1.4fr 1.4fr 1.2fr auto;gap:10px;margin-bottom:10px;align-items:end;">
          <div class="form-row" style="margin:0;">
            <label>左侧组名（一级）</label>
            <input type="text" name="g_title[<?= (int)$gi ?>]" value="<?= e($gTitle) ?>" placeholder="如 欧洲/美洲" style="width:100%;">
          </div>
          <div class="form-row" style="margin:0;">
            <label>弹层大标题</label>
            <input type="text" name="g_panel[<?= (int)$gi ?>]" value="<?= e($gPanel) ?>" placeholder="如 欧洲" style="width:100%;">
          </div>
          <div class="form-row" style="margin:0;">
            <label>归属栏目（链接默认归栏）</label>
            <select name="g_pid[<?= (int)$gi ?>]" style="width:100%;">
              <?php foreach ($pidOptions as $pv => $pl): ?>
                <option value="<?= e($pv) ?>" <?= $gPid === $pv ? 'selected' : '' ?>><?= e($pl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <label style="display:flex;align-items:center;gap:6px;padding-bottom:8px;white-space:nowrap;">
            <input type="checkbox" name="g_global[<?= (int)$gi ?>]" value="1" <?= $gGlobal ? 'checked' : '' ?>> 全局热门
          </label>
        </div>

        <div class="form-row">
          <label>顶部热词（左侧快捷词，每行一个，建议 ≤24）</label>
          <textarea name="g_hot[<?= (int)$gi ?>]" rows="2" style="width:100%;" placeholder="三亚&#10;西双版纳&#10;重庆"><?= $nfTextarea($g['hot'] ?? []) ?></textarea>
        </div>

        <div class="form-row">
          <label>弹层图片格地名（主网格，顺序即显示顺序，建议 ≤60）</label>
          <textarea name="g_photos[<?= (int)$gi ?>]" rows="3" style="width:100%;" placeholder="三亚&#10;西双版纳&#10;重庆"><?= $nfTextarea($g['photos'] ?? []) ?></textarea>
        </div>

        <div class="form-row" style="margin-bottom:6px;">
          <label>二级文字分组（小标题 + 地名）</label>
          <div data-subs>
            <?php foreach ($subs as $sub):
                $sub = is_array($sub) ? $sub : [];
            ?>
            <div class="nf-sub" style="border:1px dashed #d8dee9;border-radius:8px;padding:10px;margin:8px 0;background:#fafbfc;">
              <div style="display:flex;gap:8px;align-items:center;margin-bottom:6px;">
                <input type="text" class="nf-sub-title" name="sub_t[<?= (int)$gi ?>][]" value="<?= e((string)($sub['t'] ?? '')) ?>" placeholder="二级分组标题，如 日本" style="width:240px;">
                <button type="button" class="btn gray nf-sub-del" style="padding:4px 10px;margin-left:auto;">删除该分组</button>
              </div>
              <textarea name="sub_l[<?= (int)$gi ?>][]" rows="3" style="width:100%;" placeholder="该分组下的地名，每行一个（或用逗号分隔）"><?= $nfTextarea($sub['l'] ?? []) ?></textarea>
            </div>
            <?php endforeach; ?>
          </div>
          <button type="button" class="btn gray nf-sub-add" data-gi="<?= (int)$gi ?>" style="margin-top:6px;">＋ 添加二级分组</button>
        </div>
      </div>
    </details>
    <?php endforeach; ?>

    <div style="margin-top:14px;">
      <button class="btn" type="submit">保存全部导航文字</button>
      <span class="muted" style="margin-left:10px;">保存后前台首页左侧导航立即生效；若某组所有内容清空并保存，该组将被移除。</span>
    </div>
  </form>
</div>

<!-- 卡片二：地名图片 -->
<div class="card">
  <h3 style="margin-bottom:12px;color:#3d5a80;">二、地名图片（上传 / 替换）</h3>
  <form method="post" action="/admin/" enctype="multipart/form-data" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;margin-bottom:14px;">
    <input type="hidden" name="do" value="navflyout_img_upload">
    <?= csrf_field() ?>
    <div class="form-row" style="margin:0;">
      <label>绑定地名</label>
      <input type="text" name="img_name" list="nf-name-list" placeholder="如 三亚" style="width:200px;">
    </div>
    <div class="form-row" style="margin:0;">
      <label>选择图片（建议 120×90，jpg/png/gif/webp，≤5MB）</label>
      <input type="file" name="imgfile" accept="image/*" style="max-width:320px;">
    </div>
    <button class="btn" type="submit">上传并绑定</button>
    <span class="muted">绑定后前台该地名格子优先显示此图；未上传的地名仍使用内置目的地图片与兜底图。</span>
  </form>

  <?php if ($navImgMap): ?>
  <table>
    <thead>
      <tr><th style="width:110px;">预览</th><th style="width:180px;">地名</th><th>服务器路径</th><th style="width:110px;">操作</th></tr>
    </thead>
    <tbody>
      <?php foreach ($navImgMap as $nm => $path): ?>
      <tr>
        <td><img src="<?= e(asset_url((string)$path)) ?>" alt="<?= e((string)$nm) ?>" style="width:80px;height:60px;object-fit:cover;border-radius:4px;border:1px solid #eee;"></td>
        <td><?= e((string)$nm) ?></td>
        <td class="muted" style="word-break:break-all;"><?= e((string)$path) ?></td>
        <td>
          <form method="post" action="/admin/" onsubmit="return confirm('确定移除「<?= e((string)$nm) ?>」的自定义图片映射？服务器图片文件会保留。');">
            <input type="hidden" name="do" value="navflyout_img_del">
            <?= csrf_field() ?>
            <input type="hidden" name="img_name" value="<?= e((string)$nm) ?>">
            <button class="btn gray" type="submit" style="padding:4px 10px;">移除映射</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php else: ?>
  <p class="muted">尚未上传自定义图片，当前使用内置目的地图片与兜底图。</p>
  <?php endif; ?>
</div>

<!-- 卡片三：自定义链接 -->
<div class="card">
  <h3 style="margin-bottom:12px;color:#3d5a80;">三、自定义跳转链接（可选）</h3>
  <p class="muted" style="margin:0 0 12px;line-height:1.7;">
    为某个地名单独指定点击跳转地址。<b>留空 = 按地名自动匹配栏目列表</b>；可填站内路径（如 <code>/list?mudidi=三亚</code>）或完整网址（<code>https://…</code>）。
    仅允许站内 <code>/</code> 开头路径或 http(s) 网址。
  </p>
  <form method="post" action="/admin/">
    <input type="hidden" name="do" value="navflyout_links_save">
    <?= csrf_field() ?>
    <table>
      <thead>
        <tr><th style="width:220px;">地名</th><th>跳转链接（留空走自动匹配）</th><th style="width:90px;">操作</th></tr>
      </thead>
      <tbody id="nf-links">
        <?php foreach ($navLinks as $nm => $url): ?>
        <tr class="nf-link-row">
          <td><input type="text" name="lk_name[]" list="nf-name-list" value="<?= e((string)$nm) ?>" placeholder="地名，如 三亚" style="width:100%;"></td>
          <td><input type="text" name="lk_url[]" value="<?= e((string)$url) ?>" placeholder="/list?mudidi=三亚 或 https://…" style="width:100%;"></td>
          <td><button type="button" class="btn gray nf-link-del" style="padding:4px 10px;">删除</button></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <div style="margin-top:10px;">
      <button type="button" class="btn gray" id="nf-link-add">＋ 添加一行</button>
      <button class="btn" type="submit" style="margin-left:10px;">保存自定义链接</button>
    </div>
  </form>
</div>

<!-- 卡片四：恢复默认 -->
<div class="card">
  <h3 style="margin-bottom:10px;color:#3d5a80;">四、恢复内置默认</h3>
  <p class="muted" style="margin:0 0 12px;">清除本页保存的全部自定义内容（八组文字、图片映射、自定义链接），恢复为系统内置的八组导航；已上传到服务器的图片文件不会被删除。</p>
  <form method="post" action="/admin/" onsubmit="return confirm('确定恢复为内置默认导航？后台自定义的文字、图片映射与链接将被清除（已上传图片文件保留）。');">
    <input type="hidden" name="do" value="navflyout_reset">
    <?= csrf_field() ?>
    <button class="btn orange" type="submit">恢复内置默认导航</button>
  </form>
</div>

<!-- 卡片五：周边目的地一键同步（C2：预览 diff → 二次确认） -->
<?php
$nfGroundNames  = NavFlyout::groundSyncNames();
$nfGroundTarget = NavFlyout::findGroundSub(is_array($navGroups ?? null) ? $navGroups : []);
$nfGroundOld    = ($nfGroundTarget['found'] && isset($nfGroundTarget['sub']['l']) && is_array($nfGroundTarget['sub']['l'])) ? $nfGroundTarget['sub']['l'] : [];
$nfGroundAdd    = array_values(array_diff($nfGroundNames, $nfGroundOld));
$nfGroundRemove = array_values(array_diff($nfGroundOld, $nfGroundNames));
$nfGroundKeep   = array_values(array_intersect($nfGroundOld, $nfGroundNames));
?>
<div class="card">
  <h3 style="margin-bottom:10px;color:#3d5a80;">五、周边目的地一键同步（按「其他设置 - 周边辐射省份」）</h3>
  <p class="muted" style="margin:0 0 12px;line-height:1.7;">
    按后台 <b>系统设置 → 其他设置 → 周边辐射省份</b> 生成「周边目的地」二级分组地名，与前台 CK03 周边聚合列表同口径。
    <b>仅覆盖该分组的地名列表</b>，不动其他七组、图片映射与自定义链接；写前自动备份当前配置到 <code>D:/temp/1</code>。
  </p>

  <?php if (!$nfGroundTarget['found']): ?>
    <div class="err" style="margin-bottom:10px;">未找到标题含「周边」的二级分组<?= !empty($nfGroundTarget['multi']) ? '（找到多个，为避免误改请先在卡片一调整为唯一）' : '' ?>，暂不能同步。</div>
  <?php elseif (!$nfGroundNames): ?>
    <div class="err" style="margin-bottom:10px;">当前周边辐射省份未配置，或在目的地库中无有效节点，暂不能同步。</div>
  <?php else: ?>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
      <div style="border:1px solid #e3e8ef;border-radius:8px;padding:10px 12px;background:#fafbfc;">
        <div style="font-weight:600;margin-bottom:6px;">同步后地名（<?= count($nfGroundNames) ?>）</div>
        <div class="muted" style="line-height:1.9;"><?= e(implode('、', $nfGroundNames)) ?></div>
      </div>
      <div style="border:1px solid #e3e8ef;border-radius:8px;padding:10px 12px;background:#fafbfc;">
        <div style="font-weight:600;margin-bottom:6px;">当前「<?= e($nfGroundTarget['title']) ?>」地名（<?= count($nfGroundOld) ?>）</div>
        <div class="muted" style="line-height:1.9;"><?= $nfGroundOld ? e(implode('、', $nfGroundOld)) : '<span style="color:#999;">（空）</span>' ?></div>
      </div>
    </div>
    <div style="margin-bottom:12px;line-height:1.9;font-size:13px;">
      <?php if ($nfGroundAdd): ?><div style="color:#2a7f3d;">＋ 新增：<?= e(implode('、', $nfGroundAdd)) ?></div><?php endif; ?>
      <?php if ($nfGroundRemove): ?><div style="color:#c0392b;">－ 移除：<?= e(implode('、', $nfGroundRemove)) ?></div><?php endif; ?>
      <?php if ($nfGroundKeep): ?><div class="muted">＝ 保留：<?= e(implode('、', $nfGroundKeep)) ?></div><?php endif; ?>
      <?php if (!$nfGroundAdd && !$nfGroundRemove): ?><div class="muted">新旧一致，无需同步。</div><?php endif; ?>
    </div>
    <form method="post" action="/admin/" onsubmit="return confirm('确认用当前周边辐射省份/城市覆盖「<?= e($nfGroundTarget['title']) ?>」的地名列表？\n\n写前会自动备份当前导航配置到 D:/temp/1，其他分组、图片与自定义链接不受影响。');">
      <input type="hidden" name="do" value="navflyout_sync_ground">
      <?= csrf_field() ?>
      <input type="hidden" name="confirm" value="1">
      <button class="btn" type="submit" <?= ($nfGroundAdd || $nfGroundRemove) ? '' : 'disabled' ?>>确认同步（覆盖该分组地名）</button>
      <span class="muted" style="margin-left:10px;">请先核对上方新增 / 移除清单，点击后会再次弹窗确认。</span>
    </form>
  <?php endif; ?>
</div>

<datalist id="nf-name-list">
  <?php foreach ($allNames as $n): ?><option value="<?= e($n) ?>"></option><?php endforeach; ?>
</datalist>

<template id="nf-sub-tpl">
  <div class="nf-sub" style="border:1px dashed #d8dee9;border-radius:8px;padding:10px;margin:8px 0;background:#fafbfc;">
    <div style="display:flex;gap:8px;align-items:center;margin-bottom:6px;">
      <input type="text" class="nf-sub-title" name="sub_t[__GI__][]" placeholder="二级分组标题，如 日本" style="width:240px;">
      <button type="button" class="btn gray nf-sub-del" style="padding:4px 10px;margin-left:auto;">删除该分组</button>
    </div>
    <textarea name="sub_l[__GI__][]" rows="3" style="width:100%;" placeholder="该分组下的地名，每行一个（或用逗号分隔）"></textarea>
  </div>
</template>

<template id="nf-link-tpl">
  <tr class="nf-link-row">
    <td><input type="text" name="lk_name[]" list="nf-name-list" placeholder="地名，如 三亚" style="width:100%;"></td>
    <td><input type="text" name="lk_url[]" placeholder="/list?mudidi=三亚 或 https://…" style="width:100%;"></td>
    <td><button type="button" class="btn gray nf-link-del" style="padding:4px 10px;">删除</button></td>
  </tr>
</template>

<script>
(function () {
  // 二级分组：添加（按所在组 gi 替换模板占位）
  document.querySelectorAll('.nf-sub-add').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var gi = btn.getAttribute('data-gi');
      var group = btn.closest('.nf-group');
      var box = group ? group.querySelector('[data-subs]') : null;
      var tpl = document.getElementById('nf-sub-tpl');
      if (!box || !tpl) return;
      var node = tpl.content.firstElementChild.cloneNode(true);
      node.querySelectorAll('input,textarea').forEach(function (el) {
        el.name = el.name.replace('__GI__', gi);
      });
      box.appendChild(node);
    });
  });

  // 事件委托：删除二级分组 / 删除链接行
  document.addEventListener('click', function (e) {
    var subDel = e.target.closest('.nf-sub-del');
    if (subDel) { var sub = subDel.closest('.nf-sub'); if (sub) sub.remove(); return; }
    var linkDel = e.target.closest('.nf-link-del');
    if (linkDel) { var tr = linkDel.closest('tr'); if (tr) tr.remove(); }
  });

  // 自定义链接：添加一行
  var linkAdd = document.getElementById('nf-link-add');
  if (linkAdd) {
    linkAdd.addEventListener('click', function () {
      var tb = document.getElementById('nf-links');
      var tpl = document.getElementById('nf-link-tpl');
      if (!tb || !tpl) return;
      tb.appendChild(tpl.content.firstElementChild.cloneNode(true));
    });
  }
})();
</script>
