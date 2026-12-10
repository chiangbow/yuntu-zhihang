<?php
// 页面排版编排器：在现有 PHP 站内自建「页面—版块块」轻量拖拽编排后台。
// 画布数据来自 PHP 初始渲染（草稿优先，其次已发布，再内置默认种子）；前端 JS 维护块数组，提交序列化为 JSON 存库。
// 变量由 admin/index.php 的 layout 分支注入：
// $lRoute $lPkid $lModel $editBlocks $blockSource $lPage $lVersions $lSections
// $layoutSaved $layoutPublished $layoutRestored

$sourceLabel = ['draft' => '当前草稿', 'published' => '线上已发布版本', 'default' => '内置默认布局（尚未在后台配置）'];
$availSections = $lModel !== '' ? ($lSections[$lModel] ?? []) : [];
$pageTitle = $lPage['title'] ?? '';

// 块类型库：name 展示名；fields 为配置面板字段定义。
// 字段类型：text / number / textarea / select / checkbox；select 的 options 为 [value => label]。
$BLOCK_TYPES = [
    'carousel' => [
        'name' => '顶部/横幅轮播',
        'fields' => [
            ['k' => 'group', 't' => 'select', 'label' => '轮播位置', 'options' => ['top' => '顶部轮播', 'home' => '975 横幅']],
        ],
    ],
    'banner' => ['name' => '横幅广告位', 'fields' => []],
    'spacer' => [
        'name' => '间隔留白',
        'fields' => [['k' => 'height', 't' => 'number', 'label' => '高度（px）']],
    ],
    'rich_text' => [
        'name' => '富文本',
        'fields' => [
            ['k' => 'bind_pkid', 't' => 'text', 'label' => '绑定栏目码'],
            ['k' => 'html', 't' => 'textarea', 'label' => '正文 HTML'],
        ],
    ],
    'news_list' => [
        'name' => '资讯列表',
        'fields' => [
            ['k' => 'role', 't' => 'select', 'label' => '角色（未填栏目码时生效）', 'options' => ['' => '按栏目码', 'news' => '资讯', 'live' => '旅游攻略', 'ground' => '地接']],
            ['k' => 'pkid', 't' => 'text', 'label' => '栏目码（优先）'],
            ['k' => 'limit', 't' => 'number', 'label' => '展示条数'],
            ['k' => 'paged', 't' => 'checkbox', 'label' => '开启分页'],
            ['k' => 'style', 't' => 'select', 'label' => '样式', 'options' => ['home' => '首页式', 'list' => '列表式']],
        ],
    ],
    'tour_list' => [
        'name' => '线路列表',
        'fields' => [
            ['k' => 'source', 't' => 'select', 'label' => '来源', 'options' => ['' => '按栏目', 'recommend' => '推荐位']],
            ['k' => 'role', 't' => 'select', 'label' => '角色（未填栏目码时生效）', 'options' => ['' => '按栏目', 'domestic' => '国内', 'international' => '国际', 'ground' => '地接', 'visa' => '签证']],
            ['k' => 'pkid', 't' => 'text', 'label' => '栏目码（优先）'],
            ['k' => 'limit', 't' => 'number', 'label' => '展示条数'],
        ],
    ],
    'tour_groups' => [
        'name' => '线路分组',
        'fields' => [
            ['k' => 'role', 't' => 'select', 'label' => '角色（未填栏目码时生效）', 'options' => ['' => '按栏目', 'domestic' => '国内', 'international' => '国际', 'ground' => '地接']],
            ['k' => 'pkid', 't' => 'text', 'label' => '栏目码（优先）'],
            ['k' => 'limit', 't' => 'number', 'label' => '展示条数'],
        ],
    ],
    'search_box' => ['name' => '首页搜索框', 'fields' => []],
    'sidebar_cats' => ['name' => '侧栏分类', 'fields' => []],
    'breadcrumb' => ['name' => '面包屑导航', 'fields' => []],
    'detail_header' => ['name' => '详情标题', 'fields' => []],
    'detail_meta' => ['name' => '详情信息', 'fields' => []],
    'detail_tabs' => ['name' => '详情页签', 'fields' => []],
    'gallery' => ['name' => '线路图集', 'fields' => []],
    'intro_nav' => ['name' => '介绍侧导航', 'fields' => []],
    'news_detail' => ['name' => '资讯正文', 'fields' => []],
];
?>
<div class="card">
  <h3 style="color:#3d5a80;margin-bottom:6px;">页面排版编排
    <span class="muted" style="font-size:12px;font-weight:normal;">按版块增删 / 排序 / 配置；先存草稿预览，确认后发布，历史版本可一键回退。</span>
  </h3>

  <?php if (!empty($layoutSaved)): ?><div style="color:#1a7f37;margin:10px 0;">草稿已保存（尚未发布，线上仍是已发布版本）。</div><?php endif; ?>
  <?php if (!empty($layoutPublished)): ?><div style="color:#1a7f37;margin:10px 0;">已发布，线上布局已更新。</div><?php endif; ?>
  <?php if (!empty($layoutRestored)): ?><div style="color:#1a7f37;margin:10px 0;">已回退到所选历史版本（同时写回草稿与线上）。</div><?php endif; ?>

  <!-- 页面选择 -->
  <form method="get" action="/admin/" class="form-row" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;margin:12px 0;">
    <input type="hidden" name="a" value="layout">
    <div>
      <label>页面类型</label>
      <select name="route" id="selRoute" style="max-width:220px;">
        <?php foreach (Cms::ROUTES as $rk => $rn): ?>
          <option value="<?= e($rk) ?>" <?= $lRoute === $rk ? 'selected' : '' ?>><?= e($rn) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php if ($lModel !== ''): ?>
    <div>
      <label>栏目（留空 = 该类型默认布局）</label>
      <select name="pkid" id="selPkid" style="max-width:220px;">
        <option value="">（默认布局）</option>
        <?php foreach ($availSections as $s): ?>
          <option value="<?= e($s['pkid']) ?>" <?= $lPkid === $s['pkid'] ? 'selected' : '' ?>><?= e($s['cname']) ?>（<?= e($s['pkid']) ?>）</option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php else: ?>
      <input type="hidden" name="pkid" value="">
    <?php endif; ?>
    <button class="btn gray" type="submit">切换页面</button>
    <span class="muted">当前载入：<?= e($sourceLabel[$blockSource] ?? $blockSource) ?></span>
  </form>

  <!-- 编辑主表单 -->
  <form id="editorForm" method="post" action="/admin/">
    <?= csrf_field() ?>
    <input type="hidden" name="do" id="formDo" value="layout_save">
    <input type="hidden" name="route" value="<?= e($lRoute) ?>">
    <input type="hidden" name="pkid" value="<?= e($lPkid) ?>">
    <input type="hidden" name="blocks_json" id="blocksJson">

    <div class="form-row" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;margin:10px 0;">
      <div style="min-width:260px;">
        <label>页面标题（后台备注，不直接上屏）</label>
        <input type="text" name="title" value="<?= e($pageTitle) ?>" placeholder="如：首页 / 国内旅游列表">
      </div>
      <button class="btn" type="submit" id="btnSave" data-do="layout_save">保存草稿</button>
      <button class="btn orange" type="submit" id="btnPublish" data-do="layout_publish">发布到线上</button>
    </div>

    <div style="display:flex;gap:14px;align-items:flex-start;flex-wrap:wrap;">
      <!-- 左：块类型库 -->
      <div style="width:180px;flex:0 0 180px;border:1px solid #e3e8ee;border-radius:6px;padding:12px;">
        <div style="font-weight:bold;margin-bottom:10px;font-size:13px;">可添加版块</div>
        <div id="typeLib" style="display:flex;flex-direction:column;gap:8px;">
          <?php foreach ($BLOCK_TYPES as $tk => $tv): ?>
            <div style="border:1px dashed #c8d2dc;border-radius:4px;padding:8px;font-size:13px;display:flex;justify-content:space-between;align-items:center;">
              <span><?= e($tv['name']) ?></span>
              <button type="button" class="btn gray" style="padding:2px 10px;font-size:12px;" data-add="<?= e($tk) ?>">＋</button>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- 中：画布 -->
      <div style="flex:1;min-width:320px;border:1px solid #e3e8ee;border-radius:6px;padding:12px;">
        <div style="font-weight:bold;margin-bottom:10px;font-size:13px;">版块顺序（点行选中，右侧配置）</div>
        <div id="canvas" style="display:flex;flex-direction:column;gap:8px;"></div>
        <div id="canvasEmpty" class="muted" style="display:none;padding:16px;">画布为空：从左侧添加版块，或切换到已配置页面。</div>
      </div>

      <!-- 右：配置面板 -->
      <div style="width:280px;flex:0 0 280px;border:1px solid #e3e8ee;border-radius:6px;padding:12px;">
        <div style="font-weight:bold;margin-bottom:10px;font-size:13px;">版块配置</div>
        <div id="panel" class="muted">在中间选中一个版块后，在此配置。</div>
      </div>
    </div>
  </form>

  <!-- 草稿预览 -->
  <div style="margin-top:16px;">
    <div style="font-weight:bold;margin-bottom:8px;font-size:13px;">草稿预览（渲染当前草稿；无草稿时显示线上版本）
      <span style="float:right;font-weight:normal;font-size:12px;">
        <a href="/admin/?a=layout_export&route=<?= e($lRoute) ?>&pkid=<?= e($lPkid) ?>" target="_blank">查看 HTML 源码</a>
        &nbsp;·&nbsp;
        <a href="/admin/?a=layout_export&route=<?= e($lRoute) ?>&pkid=<?= e($lPkid) ?>&download=1">下载 .html</a>
        &nbsp;·&nbsp;
        <a href="/admin/?a=layout_export&route=<?= e($lRoute) ?>&pkid=<?= e($lPkid) ?>&standalone=1&download=1">下载离线单文件</a>
      </span>
    </div>
    <iframe id="previewFrame" src="/admin/?a=layout_preview&route=<?= e($lRoute) ?>&pkid=<?= e($lPkid) ?>" style="width:100%;height:360px;border:1px solid #e3e8ee;border-radius:6px;background:#fff;"></iframe>
    <div class="muted" style="font-size:12px;margin-top:6px;">「下载 .html」引用本站 css/images，离线打开需连同资源目录一起带走；「下载离线单文件」把用到的样式、脚本、图片内联进一个 HTML，双击即可离线查看。导出为当前数据快照，详情页导出链接需在地址后加 <code>&amp;id=记录号</code>。</div>
  </div>

  <!-- 历史版本 -->
  <div style="margin-top:18px;">
    <div style="font-weight:bold;margin-bottom:8px;font-size:13px;">历史版本</div>
    <?php if (!$lVersions): ?>
      <div class="muted">该页面还没有发布记录。首次发布后会在此生成可回退的快照。</div>
    <?php else: ?>
      <table>
        <tr><th>版本</th><th>标题</th><th>操作人</th><th>时间</th><th>备注</th><th>操作</th></tr>
        <?php foreach ($lVersions as $v): ?>
        <tr>
          <td>v<?= e((string)$v['version_no']) ?></td>
          <td><?= e($v['title'] ?? '') ?></td>
          <td><?= e($v['created_by'] ?? '') ?></td>
          <td><?= e($v['created_at'] ?? '') ?></td>
          <td><?= e($v['note'] ?? '') ?></td>
          <td>
            <form method="post" action="/admin/" style="display:inline;" onsubmit="return confirm('确定回退到 v<?= e((string)$v['version_no']) ?>？当前草稿与线上布局将被该快照覆盖。');">
              <?= csrf_field() ?>
              <input type="hidden" name="do" value="layout_restore">
              <input type="hidden" name="version_id" value="<?= (int)$v['id'] ?>">
              <input type="hidden" name="route" value="<?= e($lRoute) ?>">
              <input type="hidden" name="pkid" value="<?= e($lPkid) ?>">
              <button class="btn gray" type="submit" style="padding:3px 10px;font-size:12px;">回退到此版本</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </table>
    <?php endif; ?>
  </div>
</div>

<script>
(function () {
  const TYPES = <?= json_encode($BLOCK_TYPES, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS) ?>;
  const COLS = ['12', '9', '6', '3'];
  let state = {
    blocks: <?= json_encode($editBlocks, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS) ?>,
    selected: -1
  };

  const $canvas = document.getElementById('canvas');
  const $panel = document.getElementById('panel');
  const $empty = document.getElementById('canvasEmpty');

  function typeName(t) { return (TYPES[t] && TYPES[t].name) || t; }

  function defaultConfig(t) {
    const cfg = {};
    const def = (TYPES[t] && TYPES[t].fields) || [];
    def.forEach(f => {
      if (f.t === 'checkbox') cfg[f.k] = false;
      else if (f.t === 'select' && f.options) cfg[f.k] = Object.keys(f.options)[0] || '';
      else cfg[f.k] = '';
    });
    return cfg;
  }

  function renderCanvas() {
    $canvas.innerHTML = '';
    $empty.style.display = state.blocks.length ? 'none' : 'block';
    state.blocks.forEach((b, i) => {
      const row = document.createElement('div');
      row.style.cssText = 'border:1px solid #d8e0e8;border-radius:5px;padding:8px 10px;display:flex;gap:10px;align-items:center;background:#fff;' + (i === state.selected ? 'border-color:#3d5a80;background:#f2f6fb;' : '');
      const vis = b.visible === false ? '（隐藏）' : '';
      row.innerHTML =
        '<span style="flex:0 0 22px;color:#888;font-size:12px;">' + (i + 1) + '</span>' +
        '<span style="flex:1;font-size:13px;">' + typeName(b.type) + ' <span class="muted">' + vis + '</span></span>' +
        '<button type="button" data-act="up" data-i="' + i + '" class="btn gray" style="padding:2px 8px;font-size:12px;">↑</button>' +
        '<button type="button" data-act="down" data-i="' + i + '" class="btn gray" style="padding:2px 8px;font-size:12px;">↓</button>' +
        '<button type="button" data-act="toggle" data-i="' + i + '" class="btn gray" style="padding:2px 8px;font-size:12px;">' + (b.visible === false ? '显示' : '隐藏') + '</button>' +
        '<button type="button" data-act="del" data-i="' + i + '" class="btn gray" style="padding:2px 8px;font-size:12px;">删</button>';
      row.addEventListener('click', e => {
        const btn = e.target.closest('button');
        if (!btn) { state.selected = i; renderCanvas(); renderPanel(); return; }
        const act = btn.dataset.act;
        const idx = parseInt(btn.dataset.i, 10);
        if (act === 'up' && idx > 0) { [state.blocks[idx - 1], state.blocks[idx]] = [state.blocks[idx], state.blocks[idx - 1]]; }
        else if (act === 'down' && idx < state.blocks.length - 1) { [state.blocks[idx + 1], state.blocks[idx]] = [state.blocks[idx], state.blocks[idx + 1]]; }
        else if (act === 'toggle') { state.blocks[idx].visible = state.blocks[idx].visible === false ? true : false; }
        else if (act === 'del') { if (confirm('删除该版块？')) { state.blocks.splice(idx, 1); if (state.selected === idx) state.selected = -1; else if (state.selected > idx) state.selected--; } }
        renderCanvas(); renderPanel();
      });
      $canvas.appendChild(row);
    });
  }

  function renderPanel() {
    if (state.selected < 0 || !state.blocks[state.selected]) {
      $panel.className = 'muted';
      $panel.textContent = '在中间选中一个版块后，在此配置。';
      return;
    }
    const b = state.blocks[state.selected];
    const meta = TYPES[b.type] || { name: b.type, fields: [] };
    let html = '<div style="font-size:13px;margin-bottom:10px;">' + typeName(b.type) + '</div>';

    // 列宽
    html += '<div class="form-row" style="margin-bottom:10px;"><label>栅格列宽</label><select data-f="cols" style="max-width:120px;">';
    COLS.forEach(c => { html += '<option value="' + c + '"' + (String(b.cols || '12') === c ? ' selected' : '') + '>' + c + ' 列</option>'; });
    html += '</select></div>';

    (meta.fields || []).forEach(f => {
      const val = b.config ? b.config[f.k] : '';
      html += '<div class="form-row" style="margin-bottom:10px;"><label>' + f.label + '</label>';
      if (f.t === 'text') {
        html += '<input type="text" data-f="' + f.k + '" value="' + escapeHtml(val == null ? '' : String(val)) + '">';
      } else if (f.t === 'number') {
        html += '<input type="number" data-f="' + f.k + '" value="' + escapeHtml(val == null ? '' : String(val)) + '">';
      } else if (f.t === 'textarea') {
        html += '<textarea data-f="' + f.k + '" rows="5" style="max-width:100%;">' + escapeHtml(val == null ? '' : String(val)) + '</textarea>';
      } else if (f.t === 'select') {
        html += '<select data-f="' + f.k + '">';
        Object.keys(f.options).forEach(ov => {
          html += '<option value="' + escapeHtml(ov) + '"' + (String(val) === ov ? ' selected' : '') + '>' + escapeHtml(f.options[ov]) + '</option>';
        });
        html += '</select>';
      } else if (f.t === 'checkbox') {
        html += '<label style="display:inline-flex;align-items:center;gap:5px;font-weight:normal;"><input type="checkbox" data-f="' + f.k + '"' + (val ? ' checked' : '') + '> 启用</label>';
      }
      html += '</div>';
    });

    $panel.className = '';
    $panel.innerHTML = html;

    $panel.querySelectorAll('[data-f]').forEach(el => {
      el.addEventListener('input', () => {
        const key = el.dataset.f;
        if (key === 'cols') { b.cols = el.value; return; }
        if (!b.config) b.config = {};
        if (el.type === 'checkbox') b.config[key] = el.checked;
        else if (el.type === 'number') b.config[key] = el.value === '' ? '' : parseInt(el.value, 10);
        else b.config[key] = el.value;
      });
    });
  }

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }

  // 类型库添加
  document.querySelectorAll('[data-add]').forEach(btn => {
    btn.addEventListener('click', () => {
      const t = btn.dataset.add;
      state.blocks.push({ type: t, cols: '12', config: defaultConfig(t), visible: true, slot: 0, sort: state.blocks.length });
      state.selected = state.blocks.length - 1;
      renderCanvas(); renderPanel();
    });
  });

  // 提交前序列化
  document.getElementById('editorForm').addEventListener('submit', e => {
    const doBtn = e.submitter && e.submitter.dataset.do;
    if (doBtn) document.getElementById('formDo').value = doBtn;
    if (doBtn === 'layout_publish' && !confirm('发布后线上布局立即更新为当前草稿，确定发布？')) { e.preventDefault(); return; }
    const payload = state.blocks.map((b, i) => ({
      type: b.type,
      cols: b.cols || '12',
      config: b.config || {},
      visible: b.visible !== false,
      slot: i,
      sort: i
    }));
    document.getElementById('blocksJson').value = JSON.stringify(payload);
  });

  renderCanvas();
  renderPanel();
})();
</script>
