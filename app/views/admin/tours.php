<?php
$pdo = DB::pdo();
$lineSections = Section::byModel('line');
// 方案C：CK03 周边仅作前台聚合入口，线路统一归属 CK02；后台线路管理 tab 不展示 CK03。
// 仅后台视图过滤，section.visible 保持 1，前台 /tour?pkid=CK03 周边页与顶部导航不受影响。
$lineSections = array_values(array_filter($lineSections, function ($s) { return ($s['pkid'] ?? '') !== 'CK03'; }));
$sectionName = [];
foreach ($lineSections as $s) { $sectionName[$s['pkid']] = $s['cname']; }
$lineIds = array_keys($sectionName);
$PAGE_SIZE = 20;

// 批量移动 / 列表筛选联动用：各线路栏目下的主分类 + 其下目的地名称映射（按栏目角色适配新树）
//  CK01 国际：主分类=国家/地区(levels=2，带洲 group)，subs=其下城市(levels=3)
//  CK02 国内：主分类=省/直辖市(levels=1)，subs=其下城市(levels=2)
//  周边/签证/其它：沿用旧结构 parentid='0' 主分类 + 全部子节点按 parentid 分组
$catTree = [];
foreach ($lineSections as $ls) {
    $pid = $ls['pkid'];
    $role = Section::roleOf($pid);
    $regs = [];
    if ($role === 'international') {
        $rp = $pdo->prepare("SELECT m.pkid, m.cname, p.cname AS gname FROM code_mudi m LEFT JOIN code_mudi p ON p.pkid=m.parentid WHERE m.pid=? AND m.levels=2 AND (m.ishot IS NULL OR m.ishot='0') ORDER BY m.parentid ASC, m.sortid ASC, m.id ASC");
        $rp->execute([$pid]);
        $countryRows = $rp->fetchAll(PDO::FETCH_ASSOC);
        $cp = $pdo->prepare("SELECT cname FROM code_mudi WHERE pid=? AND parentid=? AND levels=3 AND (ishot IS NULL OR ishot='0') ORDER BY sortid ASC, id ASC");
        foreach ($countryRows as $c) {
            $cp->execute([$pid, $c['pkid']]);
            $regs[] = ['pkid' => $c['pkid'], 'cname' => $c['cname'], 'group' => $c['gname'] ?: '', 'subs' => $cp->fetchAll(PDO::FETCH_COLUMN)];
        }
    } elseif ($role === 'domestic') {
        // 国内 CK02：大区(L1) -> 省/直辖市(L2，group=大区名) -> 城市(L3)
        $rp = $pdo->prepare("SELECT m.pkid, m.cname, p.cname AS gname FROM code_mudi m LEFT JOIN code_mudi p ON p.pkid=m.parentid WHERE m.pid=? AND m.levels=2 AND (m.ishot IS NULL OR m.ishot='0') ORDER BY m.parentid ASC, m.sortid ASC, m.id ASC");
        $rp->execute([$pid]);
        $provRows = $rp->fetchAll(PDO::FETCH_ASSOC);
        $cp = $pdo->prepare("SELECT cname FROM code_mudi WHERE pid=? AND parentid=? AND levels=3 AND (ishot IS NULL OR ishot='0') ORDER BY sortid ASC, id ASC");
        foreach ($provRows as $pv) {
            $cp->execute([$pid, $pv['pkid']]);
            $regs[] = ['pkid' => $pv['pkid'], 'cname' => $pv['cname'], 'group' => $pv['gname'] ?: '', 'subs' => $cp->fetchAll(PDO::FETCH_COLUMN)];
        }
    } else {
        $rp = $pdo->prepare("SELECT pkid, cname FROM code_mudi WHERE pid = ? AND parentid = '0' ORDER BY sortid ASC, pkid ASC");
        $rp->execute([$pid]);
        $regs = $rp->fetchAll(PDO::FETCH_ASSOC);
        $sp = $pdo->prepare("SELECT parentid, cname FROM code_mudi WHERE pid = ? ORDER BY parentid ASC, sortid ASC");
        $sp->execute([$pid]);
        $subMap = [];
        foreach ($sp->fetchAll(PDO::FETCH_ASSOC) as $s) { $subMap[$s['parentid']][] = $s['cname']; }
        foreach ($regs as &$rg) { $rg['subs'] = $subMap[$rg['pkid']] ?? []; $rg['group'] = ''; }
        unset($rg);
    }
    $catTree[$pid] = $regs;
}

// 栏目子页：默认第一个线路栏目；非法值回退首个栏目
$sec = trim($_GET['sec'] ?? ($lineIds[0] ?? ''));
if (!isset($sectionName[$sec])) {
    // CK03 已从后台线路管理 tab 隐藏（周边线路统一归 CK02）；旧书签/手输 sec=CK03 时落到国内旅游 CK02
    $sec = isset($sectionName['CK02']) ? 'CK02' : ($lineIds[0] ?? '');
}
// 线路关键字搜索（当前栏目内模糊匹配标题或线路ID）
$kw = trim($_GET['kw'] ?? '');
// 置顶 / 推荐筛选（''=全部，'1'=仅看，'0'=仅未看；白名单防注入）
$topFilter = trim($_GET['top'] ?? '');
$recFilter = trim($_GET['rec'] ?? '');
if (!in_array($topFilter, ['0', '1'], true)) { $topFilter = ''; }
if (!in_array($recFilter, ['0', '1'], true)) { $recFilter = ''; }

$editId = (int)($_GET['edit'] ?? 0);
$editNew = isset($_GET['edit']); // 是否点了“新增/编辑”入口（含 edit=0 新增）
$edit = null;
$editImages = [];
$isRecommend = false;
if ($editId > 0) {
    $st = $pdo->prepare("SELECT * FROM pro_data WHERE id = ?");
    $st->execute([$editId]);
    $edit = $st->fetch() ?: null;
    if ($edit) {
        $im = $pdo->prepare("SELECT id, imgpath, cname FROM pro_data_img WHERE parentid = ? ORDER BY sortid ASC, id ASC");
        $im->execute([$editId]);
        $editImages = $im->fetchAll();
        $rc = $pdo->prepare("SELECT COUNT(*) FROM pro_data_other WHERE pid = ? AND othertype='tuijian'");
        $rc->execute([$editId]);
        $isRecommend = (int)$rc->fetchColumn() > 0;
    }
}
$editFiles = $editId > 0 ? Tour::files($editId) : [];
// 新增/编辑态：显示编辑表单，隐藏下方线路列表浏览区（筛选/批量/表格/分页）
$isEditMode = ($edit !== null || $editNew);

// 主分类 / 目的地筛选（必须归属当前栏目，防越栏；主分类级按栏目角色：CK01=国家L2、CK02=省L1、其它=根L0）
$region = trim($_GET['region'] ?? '');
$sub = trim($_GET['sub'] ?? '');
$regionValid = '';
$secRole = Section::roleOf($sec);
if ($region !== '') {
    if ($secRole === 'international') {
        $rc = $pdo->prepare("SELECT pkid FROM code_mudi WHERE pid=? AND pkid=? AND levels=2 AND (ishot IS NULL OR ishot='0')");
    } elseif ($secRole === 'domestic') {
        $rc = $pdo->prepare("SELECT pkid FROM code_mudi WHERE pid=? AND pkid=? AND levels=2 AND (ishot IS NULL OR ishot='0')");
    } else {
        $rc = $pdo->prepare("SELECT pkid FROM code_mudi WHERE pid = ? AND pkid = ? AND parentid = '0'");
    }
    $rc->execute([$sec, $region]);
    if ($rc->fetchColumn() !== false) $regionValid = $region;
}
$subValid = '';
if ($sub !== '') {
    if ($regionValid !== '') {
        $sc = $pdo->prepare("SELECT cname FROM code_mudi WHERE pid = ? AND parentid = ? AND cname = ?");
        $sc->execute([$sec, $regionValid, $sub]);
    } else {
        $sc = $pdo->prepare("SELECT cname FROM code_mudi WHERE pid = ? AND cname = ?");
        $sc->execute([$sec, $sub]);
    }
    if ($sc->fetchColumn() !== false) $subValid = $sub;
}

// 分页：当前栏目（可叠加大区 / 目的地 / 标题关键字）
$where = "parentid = :sec";
$params = [':sec' => $sec];
if ($regionValid !== '') { $where .= " AND addressz = :region"; $params[':region'] = $regionValid; }
if ($subValid !== '') { $where .= " AND addressg = :sub"; $params[':sub'] = $subValid; }
if ($kw !== '') {
    // 同一关键词合并匹配线路标题与线路ID（ID 转文本后模糊包含：输完整ID精确命中，输部分数字也可召回）
    $where .= " AND (title LIKE :kw OR CAST(id AS TEXT) LIKE :kwid)";
    $params[':kw'] = '%' . $kw . '%';
    $params[':kwid'] = '%' . $kw . '%';
}
// 置顶筛选：pro_data_other othertype=zhiding 存在 / 不存在
if ($topFilter === '1') {
    $where .= " AND EXISTS (SELECT 1 FROM pro_data_other o WHERE o.pid = pro_data.id AND o.othertype = 'zhiding')";
} elseif ($topFilter === '0') {
    $where .= " AND NOT EXISTS (SELECT 1 FROM pro_data_other o WHERE o.pid = pro_data.id AND o.othertype = 'zhiding')";
}
// 推荐筛选：pro_data_other othertype=tuijian 存在 / 不存在
if ($recFilter === '1') {
    $where .= " AND EXISTS (SELECT 1 FROM pro_data_other o WHERE o.pid = pro_data.id AND o.othertype = 'tuijian')";
} elseif ($recFilter === '0') {
    $where .= " AND NOT EXISTS (SELECT 1 FROM pro_data_other o WHERE o.pid = pro_data.id AND o.othertype = 'tuijian')";
}
$totalStmt = $pdo->prepare("SELECT COUNT(*) FROM pro_data WHERE $where");
$totalStmt->execute($params);
$total = (int)$totalStmt->fetchColumn();
$pages = max(1, (int)ceil($total / $PAGE_SIZE));
$page = max(1, min($pages, (int)($_GET['page'] ?? 1)));
$offset = ($page - 1) * $PAGE_SIZE;
// 后台线路列表：置顶优先（zhiding 子查询），置顶内部按置顶排序值，其余按最新发布/录入在前；不引入推荐(tuijian)权重
$list = $pdo->prepare("SELECT id,parentid,title,tianshu,qujian,addressz,addressg,newsdate,imgpath,
        (SELECT COUNT(*) FROM pro_data_other o WHERE o.pid=pro_data.id AND o.othertype='zhiding') AS is_top,
        (SELECT COALESCE(MIN(o.sortid),0) FROM pro_data_other o WHERE o.pid=pro_data.id AND o.othertype='zhiding') AS top_sort
    FROM pro_data WHERE $where
    ORDER BY is_top DESC, top_sort DESC, newsdate DESC, id DESC LIMIT $PAGE_SIZE OFFSET $offset");
$list->execute($params);
$list = $list->fetchAll();

// 当前页线路的首页推荐状态（pro_data_other othertype=tuijian），供操作列「推荐/取消推荐」按钮回显
$recTourIds = [];
// 当前页线路的置顶状态（pro_data_other othertype=zhiding），供操作列「置顶/取消置顶」按钮回显
$topTourIds = [];
if ($list) {
    $tourIds = array_map('intval', array_column($list, 'id'));
    $inIds = implode(',', $tourIds);
    $recRows = $pdo->query("SELECT DISTINCT pid FROM pro_data_other WHERE othertype='tuijian' AND pid IN ($inIds)")->fetchAll(PDO::FETCH_COLUMN);
    $recTourIds = array_flip(array_map('intval', $recRows));
    $topRows = $pdo->query("SELECT DISTINCT pid FROM pro_data_other WHERE othertype='zhiding' AND pid IN ($inIds)")->fetchAll(PDO::FETCH_COLUMN);
    $topTourIds = array_flip(array_map('intval', $topRows));
}

// 目的地主分类（按当前栏目角色取 addressz 存储级）：CK01=国家L2(带洲名)、CK02=省L1、其它=根下一级
$curParent = $edit['parentid'] ?? $sec;
$curRole = Section::roleOf($curParent);
if ($curRole === 'international') {
    $rs = $pdo->prepare("SELECT m.pkid, m.cname, p.cname AS gname FROM code_mudi m LEFT JOIN code_mudi p ON p.pkid=m.parentid WHERE m.pid=? AND m.levels=2 AND (m.ishot IS NULL OR m.ishot='0') ORDER BY m.parentid ASC, m.sortid ASC, m.id ASC");
    $rs->execute([$curParent]);
    $regions = $rs->fetchAll(PDO::FETCH_ASSOC);
} elseif ($curRole === 'domestic') {
    // 编辑表单主分类下拉：CK02 省/直辖市 L2（group=大区名，供 optgroup 分组）
    $rs = $pdo->prepare("SELECT m.pkid, m.cname, p.cname AS gname FROM code_mudi m LEFT JOIN code_mudi p ON p.pkid=m.parentid WHERE m.pid=? AND m.levels=2 AND (m.ishot IS NULL OR m.ishot='0') ORDER BY m.parentid ASC, m.sortid ASC, m.id ASC");
    $rs->execute([$curParent]);
    $regions = $rs->fetchAll(PDO::FETCH_ASSOC);
} else {
    $rs = $pdo->prepare("SELECT pkid, cname, '' AS gname FROM code_mudi WHERE pid = ? AND parentid = '0' ORDER BY sortid ASC");
    $rs->execute([$curParent]);
    $regions = $rs->fetchAll(PDO::FETCH_ASSOC);
}
// 三级（挂在二级下），按二级编码分组：[二级pkid => [三级名称...]]
$subByRegion = [];
$allSub = $pdo->prepare("SELECT parentid, pkid, cname FROM code_mudi WHERE pid = ? ORDER BY parentid ASC, sortid ASC");
$allSub->execute([$curParent]);
foreach ($allSub->fetchAll() as $s) { $subByRegion[$s['parentid']][] = $s; }
// 编辑时已选二级下的三级（兼容旧二级编码不在 leaf=0 的情况）
$subRegions = $subByRegion[$edit['addressz'] ?? ''] ?? [];
// 目的地关联（pro_data_destination）：编辑页只读展示当前自动关联的目的地标签（保存时由后端自动重建）
$editDestNames = [];
if ($editId > 0 && ($curRole === 'international' || $curRole === 'domestic')) {
    $dq = $pdo->prepare("SELECT m.pkid, m.cname, m.levels FROM pro_data_destination d JOIN code_mudi m ON m.pkid = d.node_pkid WHERE d.tour_id = ? ORDER BY m.levels ASC, m.parentid ASC, m.sortid ASC, m.id ASC");
    $dq->execute([$editId]);
    $editDestNames = $dq->fetchAll(PDO::FETCH_ASSOC);
}
$themes = $pdo->prepare("SELECT code, cname FROM code_fengge WHERE parentid = ? ORDER BY sortid ASC");
$themes->execute([$curParent]);
$themes = $themes->fetchAll();

// 各栏目条数（侧边标签展示）
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM pro_data WHERE parentid = ?");
$secCounts = [];
foreach (array_keys($sectionName) as $k) { $countStmt->execute([$k]); $secCounts[$k] = (int)$countStmt->fetchColumn(); }

if (!function_exists('tour_page_url')) {
    function tour_page_url(string $sec, int $page, string $kw = ''): string
    {
        $url = '/admin/?a=tours&sec=' . urlencode($sec) . '&page=' . $page;
        if ($kw !== '') $url .= '&kw=' . urlencode($kw);
        $region = trim($_GET['region'] ?? '');
        $sub = trim($_GET['sub'] ?? '');
        if ($region !== '') $url .= '&region=' . urlencode($region);
        if ($sub !== '') $url .= '&sub=' . urlencode($sub);
        $top = trim($_GET['top'] ?? '');
        $rec = trim($_GET['rec'] ?? '');
        if ($top === '0' || $top === '1') $url .= '&top=' . $top;
        if ($rec === '0' || $rec === '1') $url .= '&rec=' . $rec;
        return $url;
    }
}
?>
<div class="card">
  <h3 style="color:#3d5a80;margin-bottom:14px;">线路管理
    <a class="btn orange" href="/admin/?a=tours&sec=<?= e($sec) ?>&edit=0" style="float:right;">+ 新增线路</a>
  </h3>

  <div class="form-row" style="margin-bottom:14px;">
    <?php foreach ($sectionName as $k => $v): ?>
      <a class="btn <?= $sec === $k ? '' : 'gray' ?>" href="/admin/?a=tours&sec=<?= e($k) ?>"
         style="margin-right:8px;<?= $sec === $k ? '' : 'background:#888;' ?>"><?= e($v) ?>（<?= $secCounts[$k] ?>）</a>
    <?php endforeach; ?>
  </div>

  <?php
  $filterSubs = [];
  foreach (($catTree[$sec] ?? []) as $rg) {
      if ($regionValid === '' || $rg['pkid'] === $regionValid) {
          $filterSubs = array_merge($filterSubs, $rg['subs']);
      }
  }
  $filterSubs = array_values(array_unique($filterSubs));
  ?>
  <?php if (!$isEditMode): /* 列表筛选区仅在非编辑态显示 */ ?>
  <form method="get" action="/admin/" class="form-row" style="margin-bottom:14px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
    <input type="hidden" name="a" value="tours">
    <input type="hidden" name="sec" value="<?= e($sec) ?>">
    <label style="margin:0;"><?= $secRole === 'international' ? '国家/地区' : ($secRole === 'domestic' ? '省份' : '大区') ?></label>
    <select name="region" id="filterRegion" style="padding:6px 8px;width:auto;max-width:150px;">
      <option value=""><?= $secRole === 'international' ? '全部国家/地区' : ($secRole === 'domestic' ? '全部省份' : '全部大区') ?></option>
      <?php $lastG = null; foreach (($catTree[$sec] ?? []) as $rg): $g = $rg['group'] ?? '';
        if ($g !== $lastG) { if ($lastG !== null && $lastG !== '') echo '</optgroup>'; if ($g !== '') echo '<optgroup label="' . e($g) . '">'; $lastG = $g; } ?>
      <option value="<?= e($rg['pkid']) ?>"<?= $regionValid === $rg['pkid'] ? ' selected' : '' ?>><?= e($rg['cname']) ?></option>
      <?php endforeach; if ($lastG !== null && $lastG !== '') echo '</optgroup>'; ?>
    </select>
    <label style="margin:0;">目的地</label>
    <select name="sub" id="filterSub" style="padding:6px 8px;width:auto;max-width:150px;">
      <option value="">全部目的地</option>
      <?php foreach ($filterSubs as $n): ?>
      <option value="<?= e($n) ?>"<?= $subValid === $n ? ' selected' : '' ?>><?= e($n) ?></option>
      <?php endforeach; ?>
    </select>
    <label style="margin:0;">标题/ID</label>
    <input type="text" name="kw" value="<?= e($kw) ?>" placeholder="标题关键字或线路ID" style="max-width:190px;">
    <label style="margin:0;">置顶</label>
    <select name="top" style="padding:6px 8px;width:auto;max-width:120px;">
      <option value="">全部</option>
      <option value="1"<?= $topFilter === '1' ? ' selected' : '' ?>>仅置顶</option>
      <option value="0"<?= $topFilter === '0' ? ' selected' : '' ?>>未置顶</option>
    </select>
    <label style="margin:0;">推荐</label>
    <select name="rec" style="padding:6px 8px;width:auto;max-width:120px;">
      <option value="">全部</option>
      <option value="1"<?= $recFilter === '1' ? ' selected' : '' ?>>仅推荐</option>
      <option value="0"<?= $recFilter === '0' ? ' selected' : '' ?>>未推荐</option>
    </select>
    <button class="btn" type="submit">筛选</button>
    <?php if ($kw !== '' || $regionValid !== '' || $subValid !== '' || $topFilter !== '' || $recFilter !== ''): ?><a class="btn gray" href="/admin/?a=tours&sec=<?= e($sec) ?>">清除</a><?php endif; ?>
  </form>
  <script>
  (function () {
    var tree = <?= json_encode($catTree, JSON_UNESCAPED_UNICODE) ?>;
    var sec = '<?= e($sec) ?>';
    var reg = document.getElementById('filterRegion');
    var sub = document.getElementById('filterSub');
    if (!reg || !sub) return;
    function refreshSub() {
      var regs = tree[sec] || [];
      var list = [];
      if (reg.value) {
        var rg = regs.filter(function (x) { return x.pkid === reg.value; })[0];
        list = rg ? rg.subs : [];
      } else {
        regs.forEach(function (r) { list = list.concat(r.subs); });
      }
      var cur = sub.value;
      sub.innerHTML = '<option value="">全部目的地</option>';
      var seen = {};
      list.forEach(function (n) {
        if (seen[n]) return;
        seen[n] = 1;
        var o = document.createElement('option'); o.value = n; o.textContent = n; sub.appendChild(o);
      });
      if (cur && list.indexOf(cur) !== -1) sub.value = cur;
    }
    reg.addEventListener('change', refreshSub);
  })();
  </script>
  <?php endif; ?>

  <?php $curParentid = $edit['parentid'] ?? $sec; ?>
  <?php $isVisaEdit = Section::roleOf($curParentid) === 'visa'; ?>
  <?php $isDomestic = Section::roleOf($curParentid) === 'domestic'; ?>
  <?php $schedules = ($editId > 0 && !$isVisaEdit) ? TourSchedule::byTour($editId) : []; ?>
  <?php if ($isEditMode): /* 仅编辑现有或点了新增(edit=0)才显示表单；默认列表只显示已有记录 */ ?>
  <form method="post" action="/admin/" enctype="multipart/form-data" id="tourEditForm">
    <input type="hidden" name="do" value="tour_save">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <input type="hidden" name="back_sec" value="<?= e($sec) ?>">
    <?php if (!empty($tourSaveError)): ?>
    <div style="margin:12px 0;padding:10px 14px;border:1px solid #e0b4b4;background:#fff6f6;color:#9f3a38;border-radius:6px;font-size:13px;line-height:1.7;">
      <b>班期保存失败：</b><?= e($tourSaveError) ?><br>线路主信息已保存，请按提示调整班期后重新点击「保存线路」。
    </div>
    <?php endif; ?>
    <?php if (!empty($_GET['img_added'])): ?>
    <div style="margin:12px 0;padding:10px 14px;border:1px solid #b7dfb7;background:#f3faf3;color:#2c6e2c;border-radius:6px;font-size:13px;line-height:1.7;">
      已成功上传 <?= (int)$_GET['img_added'] ?> 张附加图集图片，可在下方「已上传图集」查看；若未显示，请确认已点底部「保存线路」。
    </div>
    <?php endif; ?>
    <?php if (!empty($_GET['cover_deleted'])): ?>
    <div style="margin:12px 0;padding:10px 14px;border:1px solid #e0b4b4;background:#fff6f6;color:#9f3a38;border-radius:6px;font-size:13px;line-height:1.7;">
      封面已删除，系统已尝试自动从 Pixabay 补配；若仍显示系统默认封面，说明自动配图未成功，可在下方「从 Pixabay 选择封面」人工挑选，或上传 / 填写封面路径后保存。
    </div>
    <?php endif; ?>
    <?php if (!empty($_GET['cover_auto'])): ?>
    <div style="margin:12px 0;padding:10px 14px;border:1px solid #b7dfb7;background:#f3faf3;color:#2c6e2c;border-radius:6px;font-size:13px;line-height:1.7;">
      已删除原封面，并自动从 Pixabay 匹配了一张新封面（已下载到本站并记录版权）；如不满意，可在下方「从 Pixabay 选择封面」人工挑选，或直接上传替换。
    </div>
    <?php endif; ?>
    <?php if (!empty($_GET['cover_picked'])): ?>
    <div style="margin:12px 0;padding:10px 14px;border:1px solid #b7dfb7;background:#f3faf3;color:#2c6e2c;border-radius:6px;font-size:13px;line-height:1.7;">
      已选用 Pixabay 图片作为线路封面（已下载到本站并记录版权），前台列表 / 详情已更新。
    </div>
    <?php endif; ?>
    <?php if (!empty($_GET['cover_pick_err'])): ?>
    <div style="margin:12px 0;padding:10px 14px;border:1px solid #e0b4b4;background:#fff6f6;color:#9f3a38;border-radius:6px;font-size:13px;line-height:1.7;">
      Pixabay 选图失败：<?= e((string)$_GET['cover_pick_err']) ?>；可重试或改用本地上传。
    </div>
    <?php endif; ?>
    <?php if (!empty($_GET['cover_set'])): ?>
    <div style="margin:12px 0;padding:10px 14px;border:1px solid #b7dfb7;background:#f3faf3;color:#2c6e2c;border-radius:6px;font-size:13px;line-height:1.7;">
      已将所选图集图片设为线路封面，前台列表 / 详情已更新；原封面文件保留，可随时重新上传或删除封面。
    </div>
    <?php endif; ?>
    <div class="form-row" style="display:flex;flex-direction:row;align-items:center;gap:12px;flex-wrap:nowrap;margin-bottom:12px;">
      <label style="flex:0 0 auto;margin:0;white-space:nowrap;font-size:13px;font-weight:400;color:#333;">线路 ID</label>
      <?php if ($editId > 0): ?>
      <span style="display:inline-flex;align-items:baseline;gap:10px;flex:1 1 auto;min-width:0;flex-wrap:wrap;font-size:13px;line-height:1.6;font-weight:400;">
        <span style="font-size:13px;font-weight:400;color:#333;white-space:nowrap;">#<?= (int)$editId ?></span>
        <span style="font-size:13px;font-weight:400;color:#666;">系统内部编号，用于订单与班期关联，保存后不可修改。</span>
      </span>
      <?php else: ?>
      <span style="display:inline-flex;align-items:baseline;gap:10px;flex:1 1 auto;min-width:0;flex-wrap:wrap;font-size:13px;line-height:1.6;font-weight:400;">
        <span style="font-size:13px;font-weight:400;color:#333;min-width:64px;display:inline-block;">&nbsp;</span>
        <span style="font-size:13px;font-weight:400;color:#666;">新增线路保存后由系统自动生成 ID</span>
      </span>
      <?php endif; ?>
    </div>
    <div class="form-row">
      <label>所属栏目 / 目的地（二级分类 / 三级分类）</label>
      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;max-width:1180px;">
        <select name="parentid" title="所属栏目" style="width:200px;flex:0 0 auto;">
          <?php foreach ($sectionName as $k => $v): ?>
            <option value="<?= $k ?>" <?= ($edit['parentid'] ?? $sec) === $k ? 'selected' : '' ?>><?= $v ?></option>
          <?php endforeach; ?>
        </select>
        <span style="width:1px;align-self:stretch;min-height:24px;background:#d8dee6;flex:0 0 auto;"></span>
        <select name="addressz" id="addrRegion" title="目的地分类" style="width:180px;flex:0 0 auto;">
          <option value=""><?= $curRole === 'international' ? '— 国家/地区 —' : ($curRole === 'domestic' ? '— 省份 —' : '— 二级分类 —') ?></option>
          <?php $lastG = null; foreach ($regions as $rg): $g = $rg['gname'] ?? '';
            if ($g !== $lastG) { if ($lastG !== null && $lastG !== '') echo '</optgroup>'; if ($g !== '') echo '<optgroup label="' . e($g) . '">'; $lastG = $g; } ?>
            <option value="<?= e($rg['pkid']) ?>" <?= ($edit['addressz'] ?? '') === $rg['pkid'] ? 'selected' : '' ?>><?= e($rg['cname']) ?></option>
          <?php endforeach; if ($lastG !== null && $lastG !== '') echo '</optgroup>'; ?>
        </select>
        <input type="text" name="addressg" id="addrSub" list="mudiSub" value="<?= e($edit['addressg'] ?? '') ?>" placeholder="三级目的地（可手填）" style="flex:1 1 180px;min-width:160px;max-width:280px;">
        <datalist id="mudiSub">
          <?php foreach ($subRegions as $sg): ?><option value="<?= e($sg['cname']) ?>"><?php endforeach; ?>
        </datalist>
      </div>
    </div>
    <?php if ($curRole === 'international' || $curRole === 'domestic'): ?>
    <div class="form-row">
      <label>关联目的地（系统自动）</label>
      <div style="max-width:1180px;border:1px solid #e3e8ef;border-radius:8px;padding:12px 14px;background:#fafbfc;">
        <div class="hint" style="margin:0 0 10px;color:#888;font-size:12px;line-height:1.7;">保存时系统按「所属栏目 + 目的地(addressz/addressg) + 线路标题」自动关联前台目的地，无需手动勾选；历史线路已批量回填。若个别线路需人工精确指定城市，可再联系开发开放手动入口。</div>
        <?php if (!empty($editDestNames)): ?>
          <div style="display:flex;flex-wrap:wrap;gap:6px 8px;">
            <?php foreach ($editDestNames as $dn): ?>
              <span style="display:inline-block;padding:2px 10px;border-radius:12px;background:#eef4fb;color:#3d5a80;font-size:12px;border:1px solid #d6e4f2;white-space:nowrap;"><?= e($dn['cname']) ?></span>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div class="hint" style="color:#b0b7c0;font-size:12px;">暂无关联，保存后将按线路信息自动匹配。</div>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
    <div class="form-row"><label>线路标题</label><input type="text" name="title" value="<?= e($edit['title'] ?? '') ?>"></div>
    <div class="form-row"><label>副标题</label><input type="text" name="twotitle" value="<?= e($edit['twotitle'] ?? '') ?>"></div>
    <div class="form-row">
      <label><?= $isVisaEdit ? '行程天数 / 成人价格 / 儿童价格 / 出发地 / 返回城市 / 所需工作日' : '行程天数 / 成人价格 / 儿童价格 / 出发地 / 返回城市 / 班期说明' ?></label>
      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;max-width:1180px;">
        <input type="text" name="tianshu" value="<?= e($edit['tianshu'] ?? '') ?>" placeholder="天数" maxlength="2" inputmode="numeric" title="最多2位数字" style="width:64px;flex:0 0 auto;">
        <input type="text" name="qujian" value="<?= e($edit['qujian'] ?? '') ?>" placeholder="成人价" maxlength="6" inputmode="numeric" title="最多6位数字" style="width:92px;flex:0 0 auto;">
        <input type="text" name="ertong" value="<?= e($edit['ertong'] ?? '') ?>" placeholder="儿童价" maxlength="6" inputmode="numeric" title="最多6位数字" style="width:92px;flex:0 0 auto;">
        <input type="text" name="chufa" value="<?= e($edit['chufa'] ?? '') ?>" placeholder="出发地" style="max-width:100px;flex:0 0 auto;">
        <input type="text" name="fanhui" value="<?= e($edit['fanhui'] ?? '') ?>" placeholder="返回城市" style="max-width:100px;flex:0 0 auto;">
        <?php if ($isVisaEdit): ?>
          <input type="hidden" name="chufadate" value="">
          <input type="text" name="chutuandate" value="<?= e($edit['chutuandate'] ?? '') ?>" placeholder="所需工作日，如：13天 / 4个工作日" style="flex:1 1 220px;min-width:200px;">
        <?php else: ?>
          <input type="hidden" name="chufadate" value="<?= e($edit['chufadate'] ?? '') ?>">
          <input type="text" name="chutuandate" value="<?= e($edit['chutuandate'] ?? '') ?>" placeholder="班期说明（文字规律，如：每周四发 / 9月每天发 / 咨询）" style="flex:1 1 240px;min-width:220px;">
        <?php endif; ?>
      </div>
      <span class="hint" style="display:block;margin-top:6px;color:#888;font-size:12px;line-height:1.6;">
        <?php if ($isVisaEdit): ?>签证的「所需工作日」填办理时长（如 13天 / 4个工作日）；出发日期对签证无意义，已隐藏。<?php else: ?>旅游线路：下方「出发班期」可维护多个具体出发日期（含成人/儿童价、余位）；此处「班期说明」填文字规律（如每周四发、每天发、咨询），无法确定具体日期时保留文本即可。<?php endif; ?>
      </span>
    </div>
    <div class="form-row" style="display:none;">
      <label>旅程风格 / 主题（已隐藏，字段保留提交）</label>
      <select name="fengge" style="max-width:240px;">
        <option value="">— 未选择 —</option>
        <?php foreach ($themes as $th): ?>
          <option value="<?= e($th['code']) ?>" <?= ($edit['fengge'] ?? '') === $th['code'] ? 'selected' : '' ?>><?= e($th['cname']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php if (!$isVisaEdit): ?>
    <!-- 产品标签：移至出发班期之前；一行4组，每组=4字输入+样式下拉(下拉本身显示前台配色)，组间卡片分隔 -->
    <div class="form-row" style="margin-top:16px;">
      <label>产品标签（详情页标题下方胶囊；每个最多4字，一行4组；下拉即前台样式，红标自动排最前）</label>
      <input type="hidden" name="tags" id="tagsJson" value="<?= e($edit['tags'] ?? '') ?>">
      <div id="tagsEditor" class="te-grid">
        <?php foreach (tour_tags_items($edit['tags'] ?? '') as $ti):
          $selCls = $ti['cls'] === 'is-promo-hot' ? 'sel-hot' : ($ti['cls'] === 'is-promo' ? 'sel-promo' : 'sel-normal');
        ?>
        <div class="te-row te-group">
          <div class="te-controls">
            <input type="text" class="te-text" value="<?= e($ti['text']) ?>" maxlength="4" placeholder="≤4字" title="每个标签最多4个字">
            <select class="te-mode <?= $selCls ?>" title="标签样式（下拉框即前台胶囊效果）">
              <option value="auto"<?= $ti['mode'] === 'auto' ? ' selected' : '' ?>>自动</option>
              <option value="normal"<?= $ti['mode'] === 'normal' ? ' selected' : '' ?>>灰标</option>
              <option value="promo"<?= $ti['mode'] === 'promo' ? ' selected' : '' ?>>红框</option>
              <option value="hot"<?= $ti['mode'] === 'hot' ? ' selected' : '' ?>>红底</option>
            </select>
            <button type="button" class="btn gray te-del" title="删除该标签">删</button>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <button type="button" id="tagsAdd" class="btn gray" style="margin-top:10px;padding:5px 14px;font-size:13px;">+ 添加标签</button>
      <div class="muted" style="margin-top:6px;max-width:1180px;line-height:1.7;">每组 = 标签文字（≤4字）+ 样式；下拉框本身即前台胶囊配色（红底 / 红框 / 灰标）。<b>自动</b>按“双12/春节/大促/补贴/秒杀/立减”等词自动红底、“优惠/限时/促销/折”等红框；也可手动指定灰标 / 红框 / 红底。前台红标自动排在最前，最多 20 个。</div>
      <style>
        #tagsEditor.te-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px 10px;max-width:1180px;}
        #tagsEditor .te-group{display:flex;align-items:center;padding:7px 9px;border:1px solid #e3e8ee;border-radius:7px;background:#fafbfc;}
        #tagsEditor .te-controls{display:flex;gap:6px;align-items:center;width:100%;}
        #tagsEditor .te-text{flex:1 1 auto;min-width:0;max-width:96px;width:100%;padding:5px 8px;font-size:13px;}
        #tagsEditor .te-mode{flex:0 0 auto;width:62px;padding:5px 2px;font-size:12px;}
        #tagsEditor .te-del{flex:0 0 auto;padding:4px 9px;font-size:12px;}
        /* 下拉收起态直接呈现前台胶囊配色 */
        #tagsEditor .te-mode.sel-hot{background:#e23b2e;color:#fff;border-color:#e23b2e;font-weight:700;}
        #tagsEditor .te-mode.sel-promo{background:#fef4f2;color:#d93025;border-color:#f0b3a7;font-weight:700;}
        #tagsEditor .te-mode.sel-normal{background:#fff;color:#4b5563;border-color:#d8e1ea;}
        #tagsEditor .te-mode option[value="hot"]{background:#e23b2e;color:#fff;}
        #tagsEditor .te-mode option[value="promo"]{background:#fef4f2;color:#d93025;}
        #tagsEditor .te-mode option[value="normal"]{background:#fff;color:#4b5563;}
        #tagsEditor .te-mode option[value="auto"]{background:#fff;color:#4b5563;}
        @media (max-width:1200px){#tagsEditor.te-grid{grid-template-columns:repeat(3,minmax(0,1fr));}}
        @media (max-width:900px){#tagsEditor.te-grid{grid-template-columns:repeat(2,minmax(0,1fr));}}
        @media (max-width:640px){#tagsEditor.te-grid{grid-template-columns:1fr;}}
      </style>
      <script>
      (function () {
        var box = document.getElementById('tagsEditor');
        var hidden = document.getElementById('tagsJson');
        var addBtn = document.getElementById('tagsAdd');
        if (!box || !hidden || !addBtn) return;
        var HOT = /(双12|双十二|春节|大促|加码|补贴|秒杀|特价|立减|免单|狂欢|特惠)/u;
        var PROMO = /(优惠|限时|促销|赠|折|抢购|团购|活动)/u;
        function autoSel(t) { if (HOT.test(t)) return 'sel-hot'; if (PROMO.test(t)) return 'sel-promo'; return 'sel-normal'; }
        function modeSel(mode, t) {
          if (mode === 'hot') return 'sel-hot';
          if (mode === 'promo') return 'sel-promo';
          if (mode === 'normal') return 'sel-normal';
          return autoSel(t);
        }
        function collect() {
          var arr = [];
          box.querySelectorAll('.te-row').forEach(function (row) {
            var t = row.querySelector('.te-text').value.trim();
            var c = row.querySelector('.te-mode').value;
            if (t) arr.push({ t: t, c: c });
          });
          hidden.value = arr.length ? JSON.stringify(arr) : '';
        }
        function syncMode(row) {
          var t = row.querySelector('.te-text').value.trim();
          var mode = row.querySelector('.te-mode');
          mode.className = 'te-mode ' + modeSel(mode.value, t);
        }
        function bindRow(row) {
          var text = row.querySelector('.te-text');
          var mode = row.querySelector('.te-mode');
          text.addEventListener('input', function () { collect(); syncMode(row); });
          mode.addEventListener('change', function () { collect(); syncMode(row); });
          row.querySelector('.te-del').addEventListener('click', function () { row.remove(); collect(); });
          syncMode(row);
        }
        box.querySelectorAll('.te-row').forEach(bindRow);
        addBtn.addEventListener('click', function () {
          var row = document.createElement('div');
          row.className = 'te-row te-group';
          row.innerHTML =
            '<div class="te-controls">' +
              '<input type="text" class="te-text" maxlength="4" placeholder="≤4字" title="每个标签最多4个字">' +
              '<select class="te-mode sel-normal" title="标签样式（下拉框即前台胶囊效果）">' +
                '<option value="auto" selected>自动</option>' +
                '<option value="normal">灰标</option>' +
                '<option value="promo">红框</option>' +
                '<option value="hot">红底</option>' +
              '</select>' +
              '<button type="button" class="btn gray te-del" title="删除该标签">删</button>' +
            '</div>';
          box.appendChild(row);
          bindRow(row);
          row.querySelector('.te-text').focus();
          collect();
        });
        collect();
      })();
      </script>
    </div>
    <div class="form-row" style="margin-top:16px;">
      <label>出发班期（一条线路可维护多个出发日期，前台详情展示）</label>
      <?php if ($editId <= 0): ?>
      <span style="display:block;color:#b26a00;font-size:12px;line-height:1.7;">请先点击下方「保存线路」建立线路，保存后回到本页即可添加多个出发日期。</span>
      <?php else: ?>
      <div style="max-width:1180px;overflow-x:auto;">
        <table style="width:100%;border-collapse:collapse;font-size:13px;">
          <thead>
            <tr style="background:#eef3f8;">
              <th style="text-align:left;padding:7px 8px;border:1px solid #e1e7ee;">出发日期</th>
              <th style="text-align:left;padding:7px 8px;border:1px solid #e1e7ee;">成人价</th>
              <th style="text-align:left;padding:7px 8px;border:1px solid #e1e7ee;">儿童价</th>
              <th style="text-align:left;padding:7px 8px;border:1px solid #e1e7ee;">单房差(元/人)</th>
              <th style="text-align:left;padding:7px 8px;border:1px solid #e1e7ee;">意外险(元/人)</th>
              <th style="text-align:left;padding:7px 8px;border:1px solid #e1e7ee;">余位</th>
              <th style="text-align:left;padding:7px 8px;border:1px solid #e1e7ee;">状态</th>
              <th style="text-align:left;padding:7px 8px;border:1px solid #e1e7ee;">备注</th>
              <th style="text-align:center;padding:7px 8px;border:1px solid #e1e7ee;">操作</th>
            </tr>
          </thead>
          <tbody id="schedTbody">
            <?php foreach ($schedules as $i => $s): ?>
            <tr class="sched-row">
              <?php $schedExpired = ($s['depart_date'] !== '' && $s['depart_date'] < date('Y-m-d')); ?>
              <td class="sched-date-cell" style="padding:4px 8px;border:1px solid #eef1f5;<?= $schedExpired ? 'background:#fdecea;' : '' ?>">
                <input type="date" class="sched-date-input" name="sched[<?= $i ?>][depart_date]" value="<?= e($s['depart_date']) ?>" style="width:132px;<?= $schedExpired ? 'color:#c0392b;font-weight:700;' : '' ?>">
                <div class="sched-expired-tip" style="color:#c0392b;font-size:11px;margin-top:2px;<?= $schedExpired ? '' : 'display:none;' ?>">已过期（仅红色提示，可正常保存；前台仍不可报名）</div>
              </td>
              <td style="padding:4px 8px;border:1px solid #eef1f5;"><input type="text" name="sched[<?= $i ?>][adult_price]" value="<?= e($s['adult_price']) ?>" placeholder="如1280" style="width:92px;"></td>
              <td style="padding:4px 8px;border:1px solid #eef1f5;"><input type="text" name="sched[<?= $i ?>][child_price]" value="<?= e($s['child_price']) ?>" placeholder="如680" style="width:88px;"></td>
              <td style="padding:4px 8px;border:1px solid #eef1f5;"><input type="text" name="sched[<?= $i ?>][single_room_diff]" value="<?= e($s['single_room_diff'] ?? '') ?>" placeholder="如800" style="width:82px;"></td>
              <td style="padding:4px 8px;border:1px solid #eef1f5;"><input type="text" name="sched[<?= $i ?>][insurance_price]" value="<?= e($s['insurance_price'] ?? '') ?>" placeholder="如30" style="width:74px;"></td>
              <td style="padding:4px 8px;border:1px solid #eef1f5;"><input type="number" name="sched[<?= $i ?>][stock]" value="<?= (int)$s['stock'] === -1 ? '' : e($s['stock']) ?>" min="-1" placeholder="不限" title="留空或 -1 表示不限余位" style="width:76px;"></td>
              <td style="padding:4px 8px;border:1px solid #eef1f5;">
                <select name="sched[<?= $i ?>][status]" style="width:72px;">
                  <option value="1" <?= (int)$s['status'] === 1 ? 'selected' : '' ?>>启用</option>
                  <option value="0" <?= (int)$s['status'] === 0 ? 'selected' : '' ?>>停用</option>
                </select>
              </td>
              <td style="padding:4px 8px;border:1px solid #eef1f5;"><input type="text" name="sched[<?= $i ?>][remark]" value="<?= e($s['remark']) ?>" placeholder="如：含往返机票" style="width:160px;"></td>
              <td style="padding:4px 8px;border:1px solid #eef1f5;text-align:center;"><button type="button" class="btn gray sched-del" style="background:#c00;padding:3px 9px;font-size:12px;">删除</button></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <button type="button" class="btn gray" id="schedAdd" style="margin-top:10px;">＋ 添加一个出发日期</button>
      <label style="display:inline-flex;align-items:center;gap:6px;margin-top:10px;margin-left:14px;font-size:13px;color:#475467;cursor:pointer;user-select:none;">
        <input type="checkbox" id="schedAutoWeek" style="width:auto;margin:0;cursor:pointer;"> 新增日期自动顺延 7 天（每周固定发团）
      </label>
      <div id="schedBatchBar" style="display:inline-flex;align-items:center;gap:8px;margin-top:10px;margin-left:14px;flex-wrap:wrap;font-size:13px;color:#475467;">
        <button type="button" class="btn gray" id="schedBatchToggle" style="padding:6px 12px;">批量生成每周班期</button>
        <span id="schedBatchPanel" style="display:none;align-items:center;gap:8px;flex-wrap:wrap;background:#f7f9fc;border:1px solid #e3e8ee;border-radius:6px;padding:8px 10px;">
          <label style="display:inline-flex;align-items:center;gap:4px;margin:0;">起始日期
            <input type="date" id="schedBatchStart" style="width:140px;padding:4px 6px;">
          </label>
          <label style="display:inline-flex;align-items:center;gap:4px;margin:0;">生成期数
            <input type="number" id="schedBatchCount" min="1" max="52" value="8" style="width:64px;padding:4px 6px;">
          </label>
          <button type="button" class="btn" id="schedBatchGen" style="padding:6px 12px;">生成</button>
          <span id="schedBatchMsg" style="color:#3d5a80;font-size:12px;"></span>
          <span style="color:#98a2b3;font-size:12px;">起始日即首个发团日，之后每 7 天一期；价格/余位/备注复制最后一条，重复日期自动跳过；生成后可再改，点底部「保存线路」统一提交。</span>
        </span>
      </div>
      <span style="display:block;margin-top:6px;color:#888;font-size:12px;line-height:1.7;">日期必填；成人/儿童价、单房差、意外险、余位、备注可选；单房差与意外险按「元/人」填写，留空表示不收取；余位留空或 -1 表示不限。勾选「自动顺延 7 天」后，每点一次「添加」，新行日期在上一条基础上 +7 天（便于按每周固定发团连续排期），不勾选则日期留空手选；保存时按日期整表覆盖，最早的「启用」班期会自动回写为线路出发日期（兼容旧展示）。</span>
      <script>
      (function () {
        var tbody = document.getElementById('schedTbody');
        var addBtn = document.getElementById('schedAdd');
        var autoWeek = document.getElementById('schedAutoWeek');
        if (!tbody || !addBtn) { return; }
        // 「自动顺延 7 天」开关记忆在本浏览器（本地联调）；默认不勾选（未选定不顺延）
        if (autoWeek) {
          try { autoWeek.checked = localStorage.getItem('tour_sched_auto_week') === '1'; } catch (e) {}
          autoWeek.addEventListener('change', function () {
            try { localStorage.setItem('tour_sched_auto_week', autoWeek.checked ? '1' : '0'); } catch (e) {}
          });
        }
        var seq = tbody.querySelectorAll('tr.sched-row').length;
        function rowHtml(idx) {
          return '<tr class="sched-row">'
            + '<td class="sched-date-cell" style="padding:4px 8px;border:1px solid #eef1f5;"><input type="date" class="sched-date-input" name="sched[' + idx + '][depart_date]" style="width:132px;"><div class="sched-expired-tip" style="color:#c0392b;font-size:11px;margin-top:2px;display:none;">已过期（仅红色提示，可正常保存；前台仍不可报名）</div></td>'
            + '<td style="padding:4px 8px;border:1px solid #eef1f5;"><input type="text" name="sched[' + idx + '][adult_price]" placeholder="如1280" style="width:92px;"></td>'
            + '<td style="padding:4px 8px;border:1px solid #eef1f5;"><input type="text" name="sched[' + idx + '][child_price]" placeholder="如680" style="width:88px;"></td>'
            + '<td style="padding:4px 8px;border:1px solid #eef1f5;"><input type="text" name="sched[' + idx + '][single_room_diff]" placeholder="如800" style="width:82px;"></td>'
            + '<td style="padding:4px 8px;border:1px solid #eef1f5;"><input type="text" name="sched[' + idx + '][insurance_price]" placeholder="如30" style="width:74px;"></td>'
            + '<td style="padding:4px 8px;border:1px solid #eef1f5;"><input type="number" name="sched[' + idx + '][stock]" min="-1" placeholder="不限" style="width:76px;"></td>'
            + '<td style="padding:4px 8px;border:1px solid #eef1f5;"><select name="sched[' + idx + '][status]" style="width:72px;"><option value="1" selected>启用</option><option value="0">停用</option></select></td>'
            + '<td style="padding:4px 8px;border:1px solid #eef1f5;"><input type="text" name="sched[' + idx + '][remark]" placeholder="如：含往返机票" style="width:160px;"></td>'
            + '<td style="padding:4px 8px;border:1px solid #eef1f5;text-align:center;"><button type="button" class="btn gray sched-del" style="background:#c00;padding:3px 9px;font-size:12px;">删除</button></td>'
            + '</tr>';
        }
        function todayStr() {
          var d = new Date();
          var m = String(d.getMonth() + 1).padStart(2, '0');
          var day = String(d.getDate()).padStart(2, '0');
          return d.getFullYear() + '-' + m + '-' + day;
        }
        // 过期日期仅红色提示：切换日期单元格红底/红字与提示文案，不阻止保存
        function refreshExpired(tr) {
          var inp = tr.querySelector('.sched-date-input');
          var cell = tr.querySelector('.sched-date-cell');
          var tip = tr.querySelector('.sched-expired-tip');
          if (!inp || !cell) { return; }
          var expired = inp.value !== '' && inp.value < todayStr();
          cell.style.background = expired ? '#fdecea' : '';
          inp.style.color = expired ? '#c0392b' : '';
          inp.style.fontWeight = expired ? '700' : '';
          if (tip) { tip.style.display = expired ? 'block' : 'none'; }
        }
        // 新增行时复制上一条的价格/库存/状态/备注（日期不复制，避免同日重复）
        function copyPrevRow(nr, last) {
          if (!last || !nr) { return; }
          var fields = ['adult_price', 'child_price', 'single_room_diff', 'insurance_price', 'stock', 'remark'];
          fields.forEach(function (f) {
            var src = last.querySelector('[name$="[' + f + ']"]');
            var dst = nr.querySelector('[name$="[' + f + ']"]');
            if (src && dst) { dst.value = src.value; }
          });
          var srcStatus = last.querySelector('select[name$="[status]"]');
          var dstStatus = nr.querySelector('select[name$="[status]"]');
          if (srcStatus && dstStatus) { dstStatus.value = srcStatus.value; }
        }
        function addDays(dateStr, n) {
          var d = new Date(dateStr + 'T00:00:00');
          if (isNaN(d.getTime())) { return ''; }
          d.setDate(d.getDate() + n);
          var m = String(d.getMonth() + 1).padStart(2, '0');
          var day = String(d.getDate()).padStart(2, '0');
          return d.getFullYear() + '-' + m + '-' + day;
        }
        addBtn.addEventListener('click', function () {
          var last = tbody.querySelector('tr.sched-row:last-child');
          tbody.insertAdjacentHTML('beforeend', rowHtml(seq++));
          var rows = tbody.querySelectorAll('tr.sched-row');
          var nr = rows[rows.length - 1];
          copyPrevRow(nr, last);
          // 勾选「自动顺延 7 天」且上一条有日期时，新行日期 = 上一条 +7 天；否则留空
          if (autoWeek && autoWeek.checked && last) {
            var lastDateInput = last.querySelector('.sched-date-input');
            var baseDate = lastDateInput ? lastDateInput.value : '';
            var nextDate = addDays(baseDate, 7);
            var nrDate = nr.querySelector('.sched-date-input');
            if (nextDate && nrDate) { nrDate.value = nextDate; }
          }
          refreshExpired(nr);
          if (nr) { var di = nr.querySelector('.sched-date-input'); if (di) { di.focus(); } }
        });
        // ===== 批量生成每周班期：起始日起每 7 天一期，价格复制最后一条，重复日期跳过 =====
        var batchToggle = document.getElementById('schedBatchToggle');
        var batchPanel = document.getElementById('schedBatchPanel');
        var batchStart = document.getElementById('schedBatchStart');
        var batchCount = document.getElementById('schedBatchCount');
        var batchGen = document.getElementById('schedBatchGen');
        var batchMsg = document.getElementById('schedBatchMsg');
        function defaultBatchStart() {
          var last = tbody.querySelector('tr.sched-row:last-child');
          var ld = last ? last.querySelector('.sched-date-input') : null;
          var base = (ld && ld.value) ? ld.value : todayStr();
          var next = addDays(base, 7);
          if (next < todayStr()) { next = addDays(todayStr(), 7); }
          return next;
        }
        if (batchToggle && batchPanel) {
          batchToggle.addEventListener('click', function () {
            var open = batchPanel.style.display === 'inline-flex';
            batchPanel.style.display = open ? 'none' : 'inline-flex';
            if (!open && batchStart && !batchStart.value) { batchStart.value = defaultBatchStart(); }
          });
        }
        if (batchGen) {
          batchGen.addEventListener('click', function () {
            var start = batchStart ? batchStart.value : '';
            if (!start) {
              if (batchMsg) { batchMsg.style.color = '#c0392b'; batchMsg.textContent = '请先选择起始日期'; }
              return;
            }
            var count = parseInt(batchCount ? batchCount.value : '8', 10);
            if (isNaN(count) || count < 1) { count = 8; }
            if (count > 52) { count = 52; }
            var templateRow = tbody.querySelector('tr.sched-row:last-child');
            var existing = {};
            Array.prototype.forEach.call(tbody.querySelectorAll('.sched-date-input'), function (inp) {
              if (inp.value) { existing[inp.value] = true; }
            });
            var added = 0, skipped = 0;
            for (var k = 0; k < count; k++) {
              var d = addDays(start, 7 * k);
              if (!d) { continue; }
              if (existing[d]) { skipped++; continue; }
              tbody.insertAdjacentHTML('beforeend', rowHtml(seq++));
              var rows = tbody.querySelectorAll('tr.sched-row');
              var nr = rows[rows.length - 1];
              copyPrevRow(nr, templateRow);
              var nrDate = nr.querySelector('.sched-date-input');
              if (nrDate) { nrDate.value = d; }
              refreshExpired(nr);
              existing[d] = true;
              added++;
            }
            if (batchMsg) {
              batchMsg.style.color = added > 0 ? '#3d5a80' : '#c0392b';
              batchMsg.textContent = '已生成 ' + added + ' 期' + (skipped > 0 ? '，跳过 ' + skipped + ' 个重复日期' : '') + '；请核对后点底部「保存线路」。';
            }
          });
        }
        tbody.addEventListener('change', function (e) {
          if (e.target.classList && e.target.classList.contains('sched-date-input')) {
            refreshExpired(e.target.closest('tr.sched-row'));
          }
        });
        tbody.addEventListener('input', function (e) {
          if (e.target.classList && e.target.classList.contains('sched-date-input')) {
            refreshExpired(e.target.closest('tr.sched-row'));
          }
        });
        tbody.addEventListener('click', function (e) {
          var btn = e.target.closest('.sched-del');
          if (!btn) { return; }
          var tr = btn.closest('tr.sched-row');
          if (tr) { tr.remove(); }
        });
        // 首屏统一刷新一次（PHP 已输出红标，这里兜底同步 JS 状态）
        Array.prototype.forEach.call(tbody.querySelectorAll('tr.sched-row'), refreshExpired);
      })();
      </script>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if ($isVisaEdit): ?>
    <div class="form-row"><label>国旗 / 签证图路径（上传后自动覆盖，可留空沿用）</label><input type="text" name="imgpath" value="<?= e($edit['imgpath'] ?? '') ?>" placeholder="uploads/tour/..."></div>
    <div class="form-row"><label>上传国旗 / 签证图（jpg/png/gif/webp，≤5MB）</label><input type="file" name="imgfile" accept="image/*"></div>
    <?php else: ?>
    <?php $coverPath = trim((string)($edit['imgpath'] ?? '')); ?>
    <div class="form-row">
      <label>线路封面图（列表 / 详情主图）</label>
      <?php if ($coverPath !== ''): ?>
      <div style="display:flex;gap:14px;align-items:flex-start;flex-wrap:wrap;margin:2px 0 8px;">
        <a href="<?= e(asset_url($coverPath)) ?>" target="_blank" rel="noopener" title="点击新窗口查看大图">
          <img src="<?= e(asset_url($coverPath)) ?>" alt="线路封面" style="height:96px;max-width:150px;object-fit:cover;border:1px solid #ddd;border-radius:4px;">
        </a>
        <div class="muted" style="align-self:center;line-height:1.7;">当前封面地址：<a href="<?= e(asset_url($coverPath)) ?>" target="_blank" rel="noopener"><?= e($coverPath) ?></a><br>点击缩略图或地址可在新窗口查看大图。
          <button type="button" class="btn gray" data-tour-del="cover" data-id="<?= (int)($editId ?? 0) ?>" style="background:#c00;padding:3px 10px;font-size:12px;margin-top:5px;">删除封面（恢复默认）</button>
        </div>
      </div>
      <?php else: ?>
      <div style="display:flex;gap:14px;align-items:flex-start;flex-wrap:wrap;margin:2px 0 8px;">
          <a href="<?= e(default_tour_cover_url()) ?>" target="_blank" rel="noopener" title="系统默认封面">
            <img src="<?= e(default_tour_cover_url()) ?>" alt="默认封面" style="height:96px;max-width:150px;object-fit:cover;border:1px solid #ddd;border-radius:4px;">
          </a>
          <div class="muted" style="align-self:center;line-height:1.7;">尚未上传封面图，前台将显示系统默认封面；可在下方上传或粘贴图片地址替换。</div>
        </div>
      <?php endif; ?>
      <input type="text" name="imgpath" value="<?= e($coverPath) ?>" style="width:100%;max-width:560px;" placeholder="封面相对路径或图片网址（如 uploads/tour/xxx.jpg）">
      <div style="margin-top:6px;"><input type="file" name="coverfile" accept="image/*"> <span class="muted">选择新图片上传后自动覆盖（jpg/png/gif/webp，≤5MB）；上传优先于上方路径。</span></div>
      <div style="margin-top:8px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <?php if ($editId > 0): ?>
        <button type="button" class="btn" id="tourPixabayPickBtn" style="background:#2c6e2c;padding:6px 14px;">从 Pixabay 选择封面</button>
        <span class="muted" style="font-size:12px;">按关键词搜索 Pixabay 横图，点选后自动下载到本站并记录版权；采用后覆盖当前封面。</span>
        <?php else: ?>
        <span class="muted" style="font-size:12px;">请先点底部「保存线路」建立线路，保存后即可从 Pixabay 选择封面。</span>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
    <?php if ($editId > 0 && !$isVisaEdit): ?>
    <div id="tourPxModal" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.45);align-items:center;justify-content:center;">
      <div style="background:#fff;border-radius:10px;width:min(980px,94vw);max-height:88vh;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 18px 50px rgba(0,0,0,.3);">
        <div style="display:flex;align-items:center;justify-content:space-between;padding:14px 18px;border-bottom:1px solid #eee;">
          <b style="font-size:15px;color:#3d5a80;">从 Pixabay 选择封面</b>
          <button type="button" id="tourPxClose" class="btn gray" style="padding:4px 12px;">关闭</button>
        </div>
        <div style="padding:12px 18px;border-bottom:1px solid #f0f0f0;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
          <input type="text" id="tourPxQ" maxlength="100" placeholder="输入关键词，如 北京 故宫 / 三亚 海滩" style="flex:1;min-width:220px;padding:7px 10px;border:1px solid #ccc;border-radius:5px;">
          <button type="button" id="tourPxSearch" class="btn" style="background:#2c6e2c;">搜索</button>
          <span class="muted" style="font-size:12px;">图片来自 Pixabay（Pixabay Content License），采用后下载到本站并记录版权。</span>
        </div>
        <div id="tourPxGrid" style="flex:1;overflow:auto;padding:14px 18px;display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px;align-content:start;">
          <div class="muted" style="grid-column:1/-1;text-align:center;padding:30px 0;">输入关键词后点「搜索」。</div>
        </div>
        <div style="padding:10px 18px;border-top:1px solid #eee;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
          <div style="display:flex;gap:8px;align-items:center;">
            <button type="button" id="tourPxPrev" class="btn gray" style="padding:5px 12px;">上一页</button>
            <span id="tourPxPage" class="muted" style="font-size:12px;">第 1 页</span>
            <button type="button" id="tourPxNext" class="btn gray" style="padding:5px 12px;">下一页</button>
          </div>
          <button type="button" id="tourPxUse" class="btn" disabled style="background:#004da5;padding:7px 18px;opacity:.5;">采用此图作为封面</button>
        </div>
      </div>
    </div>
    <script>
    (function () {
      var modal = document.getElementById('tourPxModal');
      var btn = document.getElementById('tourPixabayPickBtn');
      if (!modal || !btn) { return; }
      var qInp = document.getElementById('tourPxQ');
      var grid = document.getElementById('tourPxGrid');
      var pageLbl = document.getElementById('tourPxPage');
      var prevBtn = document.getElementById('tourPxPrev');
      var nextBtn = document.getElementById('tourPxNext');
      var useBtn = document.getElementById('tourPxUse');
      var closeBtn = document.getElementById('tourPxClose');
      var token = '<?= e(csrf_token()) ?>';
      var sec = '<?= e($sec) ?>';
      var tourId = <?= (int)$editId ?>;
      var defaultQ = <?= json_encode(trim((string)($edit['title'] ?? '')) !== '' ? trim((string)$edit['title']) : (trim((string)($edit['addressg'] ?? '')) ?: (string)($edit['addressz'] ?? '')), JSON_UNESCAPED_UNICODE) ?>;
      var page = 1, total = 0, selected = null, loading = false;

      function openModal() {
        modal.style.display = 'flex';
        if (!qInp.value.trim()) { qInp.value = defaultQ; }
        if (!grid.dataset.loaded) { doSearch(1); }
      }
      function closeModal() { modal.style.display = 'none'; }
      function setUseEnabled() {
        useBtn.disabled = !selected;
        useBtn.style.opacity = selected ? '1' : '.5';
      }
      function doSearch(p) {
        if (loading) { return; }
        var q = qInp.value.trim();
        if (!q) { grid.innerHTML = '<div class="muted" style="grid-column:1/-1;text-align:center;padding:30px 0;">请输入关键词。</div>'; return; }
        loading = true; page = p || 1; selected = null; setUseEnabled();
        grid.innerHTML = '<div class="muted" style="grid-column:1/-1;text-align:center;padding:30px 0;">搜索中…</div>';
        fetch('/admin/?a=tour_pixabay_search&sec=' + encodeURIComponent(sec) + '&q=' + encodeURIComponent(q) + '&page=' + page, { credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            loading = false;
            if (!data.ok) { grid.innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:30px 0;color:#9f3a38;">' + (data.msg || '搜索失败') + '</div>'; return; }
            total = data.total || 0;
            pageLbl.textContent = '第 ' + page + ' 页' + (total ? '（约 ' + total + ' 张）' : '');
            if (!data.hits || !data.hits.length) { grid.innerHTML = '<div class="muted" style="grid-column:1/-1;text-align:center;padding:30px 0;">没有找到图片，换个关键词试试。</div>'; return; }
            grid.dataset.loaded = '1';
            grid.innerHTML = '';
            data.hits.forEach(function (h) {
              var cell = document.createElement('div');
              cell.style.cssText = 'border:2px solid #eee;border-radius:8px;overflow:hidden;cursor:pointer;background:#fafafa;';
              cell.innerHTML = '<img src="' + (h.thumb || h.preview) + '" alt="" loading="lazy" style="width:100%;height:110px;object-fit:cover;display:block;">' +
                '<div style="padding:6px 8px;font-size:11px;color:#666;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">' + (h.author || 'Pixabay') + '</div>';
              cell.addEventListener('click', function () {
                selected = h;
                Array.prototype.forEach.call(grid.children, function (c) { c.style.borderColor = '#eee'; });
                cell.style.borderColor = '#004da5';
                setUseEnabled();
              });
              grid.appendChild(cell);
            });
          })
          .catch(function () { loading = false; grid.innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:30px 0;color:#9f3a38;">网络错误，请重试。</div>'; });
      }
      function submitPick() {
        if (!selected) { return; }
        var f = document.createElement('form');
        f.method = 'post'; f.action = '/admin/';
        function h(n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); }
        h('do', 'tour_pixabay_pick');
        h('tourid', tourId);
        h('pixabay_id', selected.id || '');
        h('image_url', selected.large || selected.preview || '');
        h('preview_url', selected.preview || '');
        h('page_url', selected.page_url || '');
        h('author', selected.author || '');
        h('author_id', selected.author_id || '');
        h('tags', selected.tags || '');
        h('csrf_token', token);
        h('back_sec', sec);
        document.body.appendChild(f); f.submit();
      }
      btn.addEventListener('click', openModal);
      closeBtn.addEventListener('click', closeModal);
      modal.addEventListener('click', function (e) { if (e.target === modal) { closeModal(); } });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && modal.style.display === 'flex') { closeModal(); } });
      document.getElementById('tourPxSearch').addEventListener('click', function () { doSearch(1); });
      qInp.addEventListener('keydown', function (e) { if (e.key === 'Enter') { doSearch(1); } });
      prevBtn.addEventListener('click', function () { if (page > 1) { doSearch(page - 1); } });
      nextBtn.addEventListener('click', function () { doSearch(page + 1); });
      useBtn.addEventListener('click', submitPick);
    })();
    </script>
    <?php endif; ?>
    <?php if ($editId > 0 && !$isVisaEdit): ?>
    <div class="form-row">
      <label>附加图集（可一次多选，随「保存线路」一起上传）</label>
      <div style="display:flex;flex-direction:column;gap:8px;max-width:1180px;">
        <input type="file" name="imgfile2[]" id="tourImgMulti" accept="image/jpeg,image/png,image/gif,image/webp" multiple style="max-width:560px;">
        <span class="muted" id="tourImgMultiHint" style="font-size:12px;line-height:1.7;">按住 Ctrl / Shift 可一次选多张（jpg/png/gif/webp，单张≤5MB）；选好后点底部「保存线路」，上传成功后显示在下方「已上传图集」。</span>
      </div>
      <script>
      (function () {
        var inp = document.getElementById('tourImgMulti');
        var hint = document.getElementById('tourImgMultiHint');
        if (!inp || !hint) { return; }
        var def = '按住 Ctrl / Shift 可一次选多张（jpg/png/gif/webp，单张≤5MB）；选好后点底部「保存线路」，上传成功后显示在下方「已上传图集」。';
        inp.addEventListener('change', function () {
          var n = inp.files ? inp.files.length : 0;
          if (n > 0) {
            var mb = 0;
            for (var i = 0; i < n; i++) { mb += inp.files[i].size; }
            hint.textContent = '已选择 ' + n + ' 张图片，共 ' + (mb / 1024 / 1024).toFixed(2) + ' MB；点底部「保存线路」上传。';
          } else { hint.textContent = def; }
        });
      })();
      </script>
    </div>
    <?php elseif ($editId <= 0 && !$isVisaEdit): ?>
    <div class="form-row"><label>附加图集</label><span class="muted" style="font-size:12px;">请先点底部「保存线路」建立线路，保存后回到本页即可一次多选上传附加图集。</span></div>
    <?php endif; ?>
    <?php if ($editId > 0 && !$isVisaEdit): ?>
    <div class="form-row">
      <label>已上传图集（<?= count($editImages) ?> 张；删除仅移除关联，服务器文件保留）</label>
      <?php if ($editImages): ?>
      <div style="display:flex;gap:12px;flex-wrap:wrap;max-width:1180px;">
        <?php foreach ($editImages as $idx => $im):
          $isCurrentCover = trim((string)($edit['imgpath'] ?? '')) !== '' && (string)$im['imgpath'] === (string)$edit['imgpath'];
        ?>
        <span style="display:inline-flex;flex-direction:column;align-items:center;gap:5px;width:120px;">
          <?php if ($im['imgpath']): ?>
          <a href="<?= e(asset_url($im['imgpath'])) ?>" target="_blank" rel="noopener" title="点击查看大图">
            <img src="<?= e(asset_url($im['imgpath'])) ?>" alt="图集<?= (int)($idx + 1) ?>" style="width:120px;height:86px;object-fit:cover;border:1px solid #ddd;border-radius:5px;">
          </a>
          <?php endif; ?>
          <?php if ($isCurrentCover): ?>
          <span class="muted" style="font-size:12px;color:#2c6e2c;">当前封面</span>
          <?php else: ?>
          <button type="button" class="btn gray" data-tour-setcover="1" data-id="<?= (int)$im['id'] ?>" data-tourid="<?= (int)$editId ?>" style="background:#004da5;padding:3px 10px;font-size:12px;">设为封面</button>
          <?php endif; ?>
          <button type="button" class="btn gray" data-tour-del="img" data-id="<?= (int)$im['id'] ?>" data-tourid="<?= (int)$editId ?>" style="background:#c00;padding:3px 10px;font-size:12px;">删除该图</button>
        </span>
        <?php endforeach; ?>
      </div>
      <?php else: ?>
      <span class="muted" style="font-size:12px;">暂无附加图集；在上方选择图片后点「保存线路」即可上传。</span>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if (!$isVisaEdit): ?>
    <!-- 线路正文框：行程安排 / 报价说明 /（国际）签证材料 / 友情提示 / 备注说明；国内线路无签证材料 -->
    <div class="form-row"><label>行程安排（正文，按日行程）</label><textarea class="richeditor" name="anpai" rows="8"><?= e($edit['anpai'] ?? '') ?></textarea></div>
    <div class="form-row"><label>报价说明（包含服务 / 管家安排）</label><textarea class="richeditor" name="guanjia" rows="3"><?= e($edit['guanjia'] ?? '') ?></textarea></div>
    <div class="form-row"><label>产品特色（线路亮点 / 卖点，显示在详情页顶部右侧）</label><textarea class="richeditor" name="jingcai" rows="3"><?= e($edit['jingcai'] ?? '') ?></textarea></div>
    <!-- 产品标签编辑区已移至「出发班期」之前（三列网格 + 前台样式预览） -->
    <?php if (!$isDomestic): ?>
    <div class="form-row"><label>签证材料</label><textarea class="richeditor" name="liangdian" rows="3"><?= e($edit['liangdian'] ?? '') ?></textarea></div>
    <?php endif; ?>
    <div class="form-row"><label>友情提示</label><textarea class="richeditor" name="daoda" rows="2"><?= e($edit['daoda'] ?? '') ?></textarea></div>
    <div class="form-row"><label>备注说明（酒店 / 住宿安排）</label><textarea class="richeditor" name="jiudian" rows="2"><?= e($edit['jiudian'] ?? '') ?></textarea></div>
    <?php else: ?>
    <!-- 签证：旅游签证 / 商务签证 / 注意事项 / 申请表下载 共 4 块 -->
    <div class="form-row"><label>旅游签证（必备资料）</label><textarea class="richeditor" name="anpai" rows="6"><?= e($edit['anpai'] ?? '') ?></textarea></div>
    <div class="form-row"><label>商务签证说明</label><textarea class="richeditor" name="qianzheng" rows="4" placeholder="商务签证所需材料与说明"><?= e($edit['qianzheng'] ?? '') ?></textarea></div>
    <div class="form-row"><label>签证办理注意事项</label><textarea class="richeditor" name="daoda" rows="3"><?= e($edit['daoda'] ?? '') ?></textarea></div>
    <div class="form-row"><label>上传申请表 / 资料文档（doc/docx/pdf/xls/xlsx，可多个，保存后可继续再传）</label><input type="file" name="docfile" accept=".doc,.docx,.pdf,.xls,.xlsx"></div>
    <?php if ($editFiles): ?>
    <div class="form-row"><label>已上传附件</label><span style="display:block;">
      <?php foreach ($editFiles as $f): ?>
        <span style="display:block;margin:4px 0;">
          <a href="<?= e(asset_url($f['fpath'])) ?>" target="_blank"><?= e($f['fname'] ?: basename($f['fpath'])) ?></a>
          <button type="button" class="btn gray" data-tour-del="file" data-id="<?= (int)$f['id'] ?>" data-tourid="<?= (int)$editId ?>" style="background:#c00;padding:3px 8px;font-size:12px;">删附件</button>
        </span>
      <?php endforeach; ?>
    </span></div>
    <?php endif; ?>
    <?php endif; ?>
    <button class="btn" type="submit">保存线路</button>
    <a class="btn gray" href="/admin/?a=tours&sec=<?= e($sec) ?>">取消</a>
  </form>
  <?php /* 右侧跟随保存按钮：滚动时常驻视口右下角，提交同一张编辑表单；底部原「保存线路」按钮保持不变 */ ?>
  <style>
    /* 右侧跟随保存按钮：外观直接复用全局 .btn（与底部「保存线路」一致），仅固定定位；底部原按钮不变 */
    #tourSaveFab{position:fixed;right:22px;top:72px;z-index:99999;margin:0;}
    #tourSaveFab:disabled{opacity:.7;cursor:default;}
    @media (max-width:768px){#tourSaveFab{right:12px;top:64px;}}
  </style>
  <button type="button" id="tourSaveFab" class="btn" title="滚动时可随时保存（与底部「保存线路」提交同一表单）">保存线路</button>
  <script>
  (function () {
    var fab = document.getElementById('tourSaveFab');
    var form = document.getElementById('tourEditForm');
    if (!fab || !form) return;
    var busy = false;
    fab.addEventListener('click', function () {
      if (busy) return;
      busy = true;
      fab.disabled = true;
      var oldHtml = fab.innerHTML;
      fab.textContent = '保存中…';
      try {
        if (typeof form.requestSubmit === 'function') { form.requestSubmit(); }
        else { form.submit(); }
      } catch (e) {
        busy = false; fab.disabled = false; fab.innerHTML = oldHtml;
      }
      // 普通 form 提交后页面会跳转/重载；若因前端校验未离开，2.5s 后恢复按钮，避免卡死
      setTimeout(function () { busy = false; fab.disabled = false; fab.innerHTML = oldHtml; }, 2500);
    });
  })();
  </script>
  <script>
  // 编辑页删除操作（封面/图集/附件）：动态独立表单提交，避免嵌套 <form> 提前关闭主表单
  (function () {
    var token = '<?= e(csrf_token()) ?>';
    var backSec = '<?= e($sec) ?>';
    var CONF = {
      cover: '确定删除当前封面？删除后前台列表/详情将显示系统默认封面（服务器上的图片文件保留，可重新上传）。',
      img: '删除该图集图片？',
      file: '删除该附件？'
    };
    var DO = { cover: 'tour_cover_del', img: 'tour_img_del', file: 'file_del' };
    document.addEventListener('click', function (e) {
      var btn = e.target && e.target.closest ? e.target.closest('[data-tour-del]') : null;
      if (!btn) return;
      var kind = btn.getAttribute('data-tour-del');
      if (!DO[kind]) return;
      if (!window.confirm(CONF[kind] || '确定删除？')) return;
      var f = document.createElement('form');
      f.method = 'post'; f.action = '/admin/';
      function h(n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); }
      h('do', DO[kind]);
      h('id', btn.getAttribute('data-id') || '0');
      var tid = btn.getAttribute('data-tourid');
      if (tid) { h('tourid', tid); }
      h('csrf_token', token);
      h('back_sec', backSec);
      document.body.appendChild(f);
      f.submit();
    });
  })();
  </script>
  <script>
  // 图集「设为封面」：独立表单 POST 到 tour_img_set_cover，避免嵌套 form
  (function () {
    var token = '<?= e(csrf_token()) ?>';
    var backSec = '<?= e($sec) ?>';
    document.addEventListener('click', function (e) {
      var btn = e.target && e.target.closest ? e.target.closest('[data-tour-setcover]') : null;
      if (!btn) { return; }
      if (!window.confirm('将该图集图片设为线路封面？原封面文件保留，前台列表 / 详情将显示新封面。')) { return; }
      var f = document.createElement('form');
      f.method = 'post'; f.action = '/admin/';
      function h(n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); }
      h('do', 'tour_img_set_cover');
      h('id', btn.getAttribute('data-id') || '0');
      h('tourid', btn.getAttribute('data-tourid') || '0');
      h('csrf_token', token);
      h('back_sec', backSec);
      document.body.appendChild(f);
      f.submit();
    });
  })();
  </script>
  <script>
  (function(){
    var subs = <?= json_encode(array_map(fn($arr) => array_column($arr, 'cname'), $subByRegion), JSON_UNESCAPED_UNICODE) ?>;
    var region = document.getElementById('addrRegion');
    var subInp = document.getElementById('addrSub');
    var box = document.getElementById('mudiSub');
    if (!region || !subInp) return;
    function refresh(){
      var list = subs[region.value] || [];
      box.innerHTML = '';
      list.forEach(function(n){ var o=document.createElement('option'); o.value=n; box.appendChild(o); });
      // 已填三级若不在新分组里则保留手填值，不清空
    }
    region.addEventListener('change', refresh);
    refresh();
  })();
  </script>
  <hr style="margin:18px 0;border:0;border-top:1px solid #eee;">
  <?php endif; ?>

  <?php if (!$isEditMode): /* 列表浏览区（批量操作条/线路表格/批量JS/分页）仅在非编辑态显示 */ ?>
  <?php if ($list): ?>
  <div style="display:flex;gap:10px;align-items:center;margin-bottom:10px;flex-wrap:wrap;">
    <button class="btn gray" type="button" id="tourBulkBtn">删除所选</button>
    <select id="tourMoveTarget" style="padding:6px 8px;width:auto;max-width:160px;">
      <option value="">移动到栏目…</option>
      <?php foreach ($sectionName as $pk => $cn): ?>
      <option value="<?= e($pk) ?>"<?= $pk === $sec ? ' selected' : '' ?>><?= e($cn) ?><?= $pk === $sec ? '（当前栏目）' : '' ?></option>
      <?php endforeach; ?>
    </select>
    <select id="tourMoveRegion" style="padding:6px 8px;width:auto;max-width:130px;"><option value="">不指定分类</option></select>
    <input type="text" id="tourMoveSub" list="tourMoveSubList" placeholder="三级目的地（可选）" style="padding:6px 8px;max-width:170px;">
    <datalist id="tourMoveSubList"></datalist>
    <button class="btn gray" type="button" id="tourMoveBtn">移动</button>
    <span class="muted" id="tourBulkCount">已选 0 条</span>
  </div>
  <?php endif; ?>
  <table>
    <tr><th style="width:40px;"><input type="checkbox" id="tourCheckAll"></th><th>ID</th><th>封面</th><th>栏目</th><th>标题</th><th>目的地</th><th>天数</th><th>价格</th><th>发布日期</th><th>操作</th></tr>
    <?php foreach ($list as $r): ?>
    <tr>
      <td><input type="checkbox" class="tour-check" value="<?= (int)$r['id'] ?>"></td>
      <td><?= (int)$r['id'] ?></td>
      <td><?php if (!empty($r['imgpath'])): ?><a href="<?= e(asset_url($r['imgpath'])) ?>" target="_blank" rel="noopener" title="点击查看大图"><img src="<?= e(asset_url($r['imgpath'])) ?>" alt="封面" style="height:40px;max-width:64px;object-fit:cover;border:1px solid #eee;border-radius:3px;"></a><?php else: ?><img src="<?= e(default_tour_cover_url()) ?>" alt="默认封面" style="height:40px;max-width:64px;object-fit:cover;border:1px solid #eee;border-radius:3px;"><?php endif; ?></td>
      <td><?= e($sectionName[$r['parentid']] ?? $r['parentid']) ?></td>
      <td><?= e($r['title']) ?></td>
      <td><?= e(trim(($r['addressz'] ?? '') . ' ' . ($r['addressg'] ?? ''))) ?></td>
      <td><?= e($r['tianshu']) ?></td>
      <td style="color:#ff0000;"><?= e($r['qujian']) ?></td>
      <td><?= e(substr((string)$r['newsdate'],0,10)) ?></td>
      <td style="white-space:nowrap;">
        <a class="btn gray" href="/admin/?a=tours&sec=<?= e($sec) ?>&edit=<?= (int)$r['id'] ?>">编辑</a>
        <a class="btn gray" href="/tour?pkid=<?= e($r['parentid']) ?>&id=<?= (int)$r['id'] ?>" target="_blank">查看</a>
        <?php $isRecTour = isset($recTourIds[(int)$r['id']]); ?>
        <form method="post" action="/admin/" style="display:inline;" onsubmit="return confirm('<?= $isRecTour ? '取消该线路的首页推荐？' : '将该线路加入首页推荐？' ?>')">
          <input type="hidden" name="do" value="tour_recommend">
          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <input type="hidden" name="recommend" value="<?= $isRecTour ? '0' : '1' ?>">
          <input type="hidden" name="back_sec" value="<?= e($sec) ?>">
          <input type="hidden" name="back_page" value="<?= (int)$page ?>">
          <input type="hidden" name="back_kw" value="<?= e($kw) ?>">
          <input type="hidden" name="back_region" value="<?= e($regionValid) ?>">
          <input type="hidden" name="back_sub" value="<?= e($subValid) ?>">
          <input type="hidden" name="back_top" value="<?= e($topFilter) ?>">
          <input type="hidden" name="back_rec" value="<?= e($recFilter) ?>">
          <?= csrf_field() ?>
          <button class="btn <?= $isRecTour ? 'gray' : '' ?>" type="submit" style="<?= $isRecTour ? 'background:#c00;' : '' ?>"><?= $isRecTour ? '取消推荐' : '推荐' ?></button>
        </form>
        <?php $isTopTour = isset($topTourIds[(int)$r['id']]); ?>
        <form method="post" action="/admin/" style="display:inline;" onsubmit="return confirm('<?= $isTopTour ? '取消该线路的置顶？' : '将该线路置顶（列表中优先显示）？' ?>')">
          <input type="hidden" name="do" value="tour_top">
          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <input type="hidden" name="top" value="<?= $isTopTour ? '0' : '1' ?>">
          <input type="hidden" name="back_sec" value="<?= e($sec) ?>">
          <input type="hidden" name="back_page" value="<?= (int)$page ?>">
          <input type="hidden" name="back_kw" value="<?= e($kw) ?>">
          <input type="hidden" name="back_region" value="<?= e($regionValid) ?>">
          <input type="hidden" name="back_sub" value="<?= e($subValid) ?>">
          <input type="hidden" name="back_top" value="<?= e($topFilter) ?>">
          <input type="hidden" name="back_rec" value="<?= e($recFilter) ?>">
          <?= csrf_field() ?>
          <button class="btn <?= $isTopTour ? 'gray' : '' ?>" type="submit" style="<?= $isTopTour ? 'background:#e67e22;' : 'background:#004da5;' ?>"><?= $isTopTour ? '取消置顶' : '置顶' ?></button>
        </form>
        <form method="post" action="/admin/" style="display:inline;" onsubmit="return confirm('确认删除该线路？')">
          <input type="hidden" name="do" value="tour_del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="back_sec" value="<?= e($sec) ?>">
          <button class="btn gray" type="submit" style="background:#c00;">删除</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$list): ?><tr><td colspan="10" class="muted" style="text-align:center;padding:20px;"><?= ($regionValid !== '' || $subValid !== '' || $kw !== '' || $topFilter !== '' || $recFilter !== '') ? '当前筛选条件下暂无线路。' : '当前栏目暂无线路。' ?></td></tr><?php endif; ?>
  </table>

  <?php if ($list): ?>
  <script>
  (function () {
    var token = '<?= e(csrf_token()) ?>';
    var backSec = '<?= e($sec) ?>';
    var backKw = '<?= e($kw) ?>';
    var all = document.getElementById('tourCheckAll');
    var boxes = Array.prototype.slice.call(document.querySelectorAll('.tour-check'));
    var btn = document.getElementById('tourBulkBtn');
    var cnt = document.getElementById('tourBulkCount');
    function refresh() {
      var n = boxes.filter(function (b) { return b.checked; }).length;
      if (cnt) cnt.textContent = '已选 ' + n + ' 条';
      if (all) all.checked = boxes.length > 0 && n === boxes.length;
    }
    all.addEventListener('change', function () {
      boxes.forEach(function (b) { b.checked = all.checked; });
      refresh();
    });
    boxes.forEach(function (b) { b.addEventListener('change', refresh); });
    btn.addEventListener('click', function () {
      var ids = boxes.filter(function (b) { return b.checked; }).map(function (b) { return b.value; });
      if (!ids.length) { alert('请先勾选要删除的线路'); return; }
      if (!confirm('确定删除勾选的 ' + ids.length + ' 条线路？图集、附件、推荐位将一并删除，此操作不可恢复。')) return;
      var f = document.createElement('form');
      f.method = 'post'; f.action = '/admin/';
      function h(n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); }
      h('do', 'tour_bulk_del'); h('csrf_token', token); h('back_sec', backSec); h('back_kw', backKw);
      ids.forEach(function (v) { h('ids[]', v); });
      document.body.appendChild(f); f.submit();
    });
    var catTree = <?= json_encode($catTree, JSON_UNESCAPED_UNICODE) ?>;
    var moveBtn = document.getElementById('tourMoveBtn');
    var moveSel = document.getElementById('tourMoveTarget');
    var regionSel = document.getElementById('tourMoveRegion');
    var subInp = document.getElementById('tourMoveSub');
    var subList = document.getElementById('tourMoveSubList');
    function fillRegions() {
      var regs = (catTree[moveSel.value] || []);
      regionSel.innerHTML = '<option value="">不指定分类</option>';
      subInp.value = ''; subList.innerHTML = '';
      regs.forEach(function (rg) {
        var o = document.createElement('option'); o.value = rg.pkid; o.textContent = rg.cname; regionSel.appendChild(o);
      });
    }
    function fillSubs() {
      var regs = (catTree[moveSel.value] || []);
      var rg = regs.filter(function (x) { return x.pkid === regionSel.value; })[0];
      var subs = rg ? rg.subs : [];
      subInp.value = ''; subList.innerHTML = '';
      subs.forEach(function (n) { var o = document.createElement('option'); o.value = n; subList.appendChild(o); });
    }
    if (moveBtn && moveSel && regionSel) {
      moveSel.addEventListener('change', fillRegions);
      regionSel.addEventListener('change', fillSubs);
      fillRegions();
      moveBtn.addEventListener('click', function () {
        var ids = boxes.filter(function (b) { return b.checked; }).map(function (b) { return b.value; });
        if (!ids.length) { alert('请先勾选要移动的线路'); return; }
        var target = moveSel.value;
        if (!target) { alert('请先选择要移动到的目标栏目'); return; }
        var region = regionSel.value;
        var sub = subInp.value.trim();
        if (region && sub) {
          var regs = (catTree[target] || []);
          var rg = regs.filter(function (x) { return x.pkid === region; })[0];
          if (rg && rg.subs.indexOf(sub) === -1) { alert('所选三级目的地不属于「' + rg.cname + '」，请重新选择'); return; }
        }
        var targetText = moveSel.options[moveSel.selectedIndex].text;
        var regionText = region ? regionSel.options[regionSel.selectedIndex].text : '';
        var dest = targetText + (regionText ? ' / ' + regionText : '') + (sub ? ' / ' + sub : '');
        if (!confirm('确定把勾选的 ' + ids.length + ' 条线路移动到「' + dest + '」？')) return;
        var f = document.createElement('form');
        f.method = 'post'; f.action = '/admin/';
        function h(n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); }
        h('do', 'tour_bulk_move'); h('csrf_token', token); h('back_sec', backSec); h('back_kw', backKw);
        h('target_parentid', target); h('target_region', region); h('target_sub', sub);
        ids.forEach(function (v) { h('ids[]', v); });
        document.body.appendChild(f); f.submit();
      });
    }
    refresh();
  })();
  </script>
  <?php endif; ?>

  <?php if ($pages > 1): ?>
  <div class="form-row" style="margin-top:14px;">
    <?php
    $filterNotes = [];
    foreach (($catTree[$sec] ?? []) as $rg) { if ($rg['pkid'] === $regionValid) { $filterNotes[] = $rg['cname']; break; } }
    if ($subValid !== '') $filterNotes[] = $subValid;
    if ($kw !== '') $filterNotes[] = '关键字：' . $kw;
    ?>
    共 <?= $total ?> 条<?= $filterNotes ? '（' . e(implode(' / ', $filterNotes)) . '）' : '' ?>，第 <?= $page ?> / <?= $pages ?> 页　
    <?php if ($page > 1): ?><a class="btn gray" href="<?= e(tour_page_url($sec, $page - 1, $kw)) ?>">上一页</a><?php endif; ?>
    <?php
      $start = max(1, $page - 3); $end = min($pages, $page + 3);
      for ($p = $start; $p <= $end; $p++):
    ?>
      <a class="btn <?= $p === $page ? '' : 'gray' ?>" href="<?= e(tour_page_url($sec, $p, $kw)) ?>" style="padding:6px 10px;<?= $p === $page ? '' : 'background:#888;' ?>"><?= $p ?></a>
    <?php endfor; ?>
    <?php if ($page < $pages): ?><a class="btn gray" href="<?= e(tour_page_url($sec, $page + 1, $kw)) ?>">下一页</a><?php endif; ?>
    <span style="margin-left:12px;display:inline-flex;align-items:center;gap:6px;">
      跳至 <input type="number" id="tourJump" min="1" max="<?= (int)$pages ?>" value="<?= (int)$page ?>" style="width:64px;padding:6px;"> 页
      <button class="btn gray" type="button" id="tourJumpBtn">跳转</button>
    </span>
  </div>
  <script>
  (function () {
    var inp = document.getElementById('tourJump'), btn = document.getElementById('tourJumpBtn');
    if (!inp || !btn) return;
    var pages = <?= (int)$pages ?>;
    var base = '<?= e(tour_page_url($sec, 1, $kw)) ?>';
    function go() {
      var p = parseInt(inp.value, 10);
      if (isNaN(p)) p = 1;
      if (p < 1) p = 1;
      if (p > pages) p = pages;
      location.href = base.replace(/page=\d+/, 'page=' + p);
    }
    btn.addEventListener('click', go);
    inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') go(); });
  })();
  </script>
  <?php endif; ?>
  <?php endif; /* !$isEditMode 列表浏览区结束 */ ?>
</div>
