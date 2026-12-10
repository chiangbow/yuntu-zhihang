<?php
$pdo = DB::pdo();
$sections = Section::all();
// 仅在后台“栏目管理”列表隐藏 CK05 单页子栏目（其正文在“公司介绍管理”维护，顶部主导航不使用）。
// 纯展示层过滤：不改动 section 表 in_nav/visible，也不影响前台渲染与其他后台页面。
$adminHiddenSectionPkids = ['CK0501', 'CK0502', 'CK0503'];
$sections = array_values(array_filter($sections, static function (array $s) use ($adminHiddenSectionPkids): bool {
    return !in_array($s['pkid'], $adminHiddenSectionPkids, true);
}));
$menuItems = AdminMenu::all();

$modelName = ['line' => '线路栏目', 'news' => '资讯栏目', 'page' => '单页栏目', 'custom' => '内置功能页'];
$routeName = ['tour' => '线路页', 'news' => '资讯页', 'page' => '单页', 'custom' => '定制旅游页'];

// 各栏目内容条数（用于删除校验提示）
$countOf = function (array $s) use ($pdo): int {
    if ($s['model'] === 'line') {
        $st = $pdo->prepare("SELECT COUNT(*) FROM pro_data WHERE parentid = ?");
        $st->execute([$s['pkid']]);
        return (int)$st->fetchColumn();
    }
    if ($s['model'] === 'news') {
        $st = $pdo->prepare("SELECT COUNT(*) FROM news_data WHERE parentid = ?");
        $st->execute([$s['pkid']]);
        return (int)$st->fetchColumn();
    }
    return 0;
};
?>
<div class="card">
  <h3 style="color:#3d5a80;margin-bottom:14px;">栏目管理
    <span class="muted" style="font-size:12px;font-weight:normal;">配置前台导航与后台业务栏目；新增栏目仅支持线路 / 资讯两种类型</span>
  </h3>

  <?php if (!empty($sectionError)): ?><div class="err" style="color:#c00;margin-bottom:12px;"><?= e($sectionError) ?></div><?php endif; ?>
  <?php if (!empty($sectionOk)): ?><div style="color:#1a7f37;margin-bottom:12px;">保存成功。</div><?php endif; ?>

  <!-- 新增栏目 -->
  <form method="post" action="/admin/" style="border:1px solid #eee;border-radius:6px;padding:14px;margin-bottom:18px;">
    <input type="hidden" name="do" value="section_add">
    <?= csrf_field() ?>
    <div class="form-row" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;">
      <div>
        <label>栏目类型</label>
        <select name="model">
          <option value="line">线路栏目（线路 / 签证）</option>
          <option value="news">资讯栏目（资讯 / 地接 / 动态）</option>
        </select>
      </div>
      <div>
        <label>栏目名称</label>
        <input type="text" name="cname" placeholder="如：国内旅游" required style="max-width:200px;">
      </div>
      <div>
        <label>排序</label>
        <input type="text" name="sortid" value="100" style="max-width:80px;">
      </div>
      <label style="display:inline-flex;align-items:center;gap:5px;font-weight:normal;">
        <input type="checkbox" name="in_nav" value="1" checked> 前台导航显示
      </label>
      <button class="btn" type="submit">新增栏目</button>
    </div>
  </form>

  <table>
    <tr><th>栏目码</th><th>栏目名称</th><th>类型</th><th>页面</th><th>排序</th><th>导航</th><th>首页</th><th>启用</th><th style="width:230px;">操作</th></tr>
    <?php foreach ($sections as $s):
      $cnt = $countOf($s);
      $canDel = in_array($s['model'], ['line', 'news'], true);
    ?>
    <tr>
      <td class="muted"><?= e($s['pkid']) ?></td>
      <td>
        <form method="post" action="/admin/" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
          <input type="hidden" name="do" value="section_save">
          <?= csrf_field() ?>
          <input type="hidden" name="pkid" value="<?= e($s['pkid']) ?>">
          <input type="text" name="cname" value="<?= e($s['cname']) ?>" style="max-width:160px;">
          <input type="text" name="sortid" value="<?= (int)$s['sortid'] ?>" style="max-width:70px;" title="排序">
          <label style="font-weight:normal;"><input type="checkbox" name="in_nav" value="1" <?= $s['in_nav'] ? 'checked' : '' ?>> 导航</label>
          <?php if ($s['model'] === 'news'): ?>
          <label style="font-weight:normal;" title="勾选后该资讯栏目在首页资讯区展示（会议服务 / 旅游攻略）"><input type="checkbox" name="home_show" value="1" <?= !empty($s['home_show']) ? 'checked' : '' ?>> 首页</label>
          <?php endif; ?>
          <label style="font-weight:normal;"><input type="checkbox" name="visible" value="1" <?= $s['visible'] ? 'checked' : '' ?>> 启用</label>
          <button class="btn" type="submit" style="padding:6px 10px;">保存</button>
        </form>
      </td>
      <td><?= e($modelName[$s['model']] ?? $s['model']) ?></td>
      <td class="muted"><?= e($routeName[$s['route']] ?? $s['route']) ?></td>
      <td><?= (int)$s['sortid'] ?></td>
      <td><?= $s['in_nav'] ? '是' : '否' ?></td>
      <td><?php if ($s['model'] === 'news'): ?><?= !empty($s['home_show']) ? '是' : '否' ?><?php else: ?><span class="muted">—</span><?php endif; ?></td>
      <td><?= $s['visible'] ? '是' : '否' ?></td>
      <td>
        <?php $isBuiltinCustom = (($s['role'] ?? '') === 'custom'); ?>
        <form method="post" action="/admin/" style="display:inline;">
          <input type="hidden" name="do" value="section_move">
          <input type="hidden" name="pkid" value="<?= e($s['pkid']) ?>">
          <input type="hidden" name="dir" value="up">
          <?= csrf_field() ?>
          <button class="btn gray" type="submit" style="padding:3px 8px;font-size:12px;" title="上移">↑</button>
        </form>
        <form method="post" action="/admin/" style="display:inline;">
          <input type="hidden" name="do" value="section_move">
          <input type="hidden" name="pkid" value="<?= e($s['pkid']) ?>">
          <input type="hidden" name="dir" value="down">
          <?= csrf_field() ?>
          <button class="btn gray" type="submit" style="padding:3px 8px;font-size:12px;" title="下移">↓</button>
        </form>
        <?php if ($canDel): ?>
        <form method="post" action="/admin/" style="display:inline;" onsubmit="return confirm('确认删除栏目「<?= e($s['cname']) ?>」？<?= $cnt > 0 ? '该栏目下还有 ' . $cnt . ' 条内容，无法删除。' : '' ?>')">
          <input type="hidden" name="do" value="section_del">
          <?= csrf_field() ?>
          <input type="hidden" name="pkid" value="<?= e($s['pkid']) ?>">
          <button class="btn gray" type="submit" style="background:#c00;"><?= $cnt > 0 ? '删除（有内容）' : '删除' ?></button>
        </form>
        <?php else: ?>
        <span class="muted"><?= $isBuiltinCustom ? '内置功能栏目不可删除' : '单页栏目不可在此删除' ?></span>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$sections): ?><tr><td colspan="9" class="muted" style="text-align:center;padding:20px;">暂无栏目。</td></tr><?php endif; ?>
  </table>

  <div class="card" style="margin-top:18px;">
    <h3 style="color:#3d5a80;margin-bottom:14px;">后台功能菜单排序
      <span class="muted" style="font-size:12px;font-weight:normal;">调整左侧固定功能菜单（订单 / 轮播 / 推荐 / 会员 / 介绍 / 屏蔽词）的显示顺序</span>
    </h3>
    <table>
      <tr><th>菜单名称</th><th style="width:180px;">排序操作</th></tr>
      <?php foreach ($menuItems as $m): ?>
      <tr>
        <td><?= e($m['cname']) ?> <span class="muted" style="font-size:12px;"><?= e($m['mkey']) ?></span></td>
        <td>
          <form method="post" action="/admin/" style="display:inline;">
            <input type="hidden" name="do" value="menu_move">
            <input type="hidden" name="mkey" value="<?= e($m['mkey']) ?>">
            <input type="hidden" name="dir" value="up">
            <?= csrf_field() ?>
            <button class="btn gray" type="submit" style="padding:3px 8px;font-size:12px;" title="上移">↑</button>
          </form>
          <form method="post" action="/admin/" style="display:inline;">
            <input type="hidden" name="do" value="menu_move">
            <input type="hidden" name="mkey" value="<?= e($m['mkey']) ?>">
            <input type="hidden" name="dir" value="down">
            <?= csrf_field() ?>
            <button class="btn gray" type="submit" style="padding:3px 8px;font-size:12px;" title="下移">↓</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </table>
  </div>

  <p class="muted" style="margin-top:12px;">说明：停用（取消"启用"）的栏目前台列表与详情不可访问；资讯类栏目（会议服务、旅游攻略等）可勾选"首页"在首页资讯区展示，线路板块为固定推荐位、不受此开关控制；栏目下存在线路或资讯时不允许删除，需先迁移或清空内容。公司介绍等单页栏目请在"公司介绍"中维护。</p>
</div>
