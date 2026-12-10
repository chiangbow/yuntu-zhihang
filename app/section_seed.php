<?php
// 栏目元数据初始化：从 menu_function 现有导航同步到 section 表（可重复执行）。
// model/route 按老站文件名 filen 判定；上线 MySQL 重建时同样调用本脚本。
require __DIR__ . '/bootstrap.php';
// SQLite 运行时建表；MySQL 表结构由安装器导入 app/core/schema_mysql.sql，跳过 SQLite 方言脚本
if (!DB::isMysql()) {
    require __DIR__ . '/core/schema.php';
}

$pdo = DB::pdo();

// filen => [model, route]
$map = [
    'Tourism.aspx'  => ['line', 'tour'],
    'Visas.aspx'   => ['line', 'tour'],
    'Ground.aspx'  => ['line', 'tour'],
    'Newslist.aspx'=> ['news', 'news'],
    'Introduc.aspx'=> ['page', 'page'],
    'Regis.aspx'   => ['page', 'page'],
];
// 特殊用途角色：国际/国内/签证/地接/攻略/资讯
$roleByPkid = [
    'CK01' => 'international', 'CK02' => 'domestic', 'CK06' => 'visa',
    'CK03' => 'ground', 'CK08' => 'live', 'CK04' => 'news',
];

$menus = $pdo->query("SELECT pkid, cname, filen, sortid, parentid FROM menu_function ORDER BY sortid ASC")->fetchAll();

// UPSERT 方言：SQLite 用 ON CONFLICT(pkid) DO UPDATE；MySQL 用 ON DUPLICATE KEY UPDATE（pkid 为主键）
if (DB::isMysql()) {
    $upsertSql = "INSERT INTO section (pkid, cname, model, route, filen, role, sortid, in_nav, visible, home_show, parentid)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE
       cname = VALUES(cname), model = VALUES(model), route = VALUES(route),
       filen = VALUES(filen), role = VALUES(role), sortid = VALUES(sortid),
       visible = VALUES(visible), parentid = VALUES(parentid)";
} else {
    $upsertSql = "INSERT INTO section (pkid, cname, model, route, filen, role, sortid, in_nav, visible, home_show, parentid)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
     ON CONFLICT(pkid) DO UPDATE SET
       cname = excluded.cname, model = excluded.model, route = excluded.route,
       filen = excluded.filen, role = excluded.role, sortid = excluded.sortid,
       visible = excluded.visible, parentid = excluded.parentid";
}
$ins = $pdo->prepare($upsertSql);

foreach ($menus as $m) {
    [$model, $route] = $map[$m['filen']] ?? ['page', 'page'];
    $role = $roleByPkid[$m['pkid']] ?? '';
    // 会员中心前台导航隐藏，与 header 现有跳过逻辑保持一致
    $inNav = ($m['pkid'] === 'CK07' || $m['filen'] === 'Regis.aspx') ? 0 : 1;
    $visible = 1;
    // 会议服务 CK04 / 旅游攻略 CK08 默认在首页资讯区展示；UPSERT 更新子句不含 home_show，重复执行不覆盖后台手动开关
    $homeShow = in_array($m['pkid'], ['CK04', 'CK08'], true) ? 1 : 0;
    $ins->execute([
        $m['pkid'], $m['cname'], $model, $route, $m['filen'], $role,
        (int)$m['sortid'], $inNav, $visible, $homeShow, $m['parentid'],
    ]);
}

$rows = $pdo->query("SELECT pkid, cname, model, route, filen, sortid, in_nav FROM section ORDER BY sortid ASC, pkid ASC")->fetchAll();
foreach ($rows as $r) {
    echo sprintf("%-6s %-10s %-5s %-5s %-14s nav=%d\n", $r['pkid'], $r['cname'], $r['model'], $r['route'], $r['filen'], $r['in_nav']);
}
echo "section 栏目数: " . count($rows) . "\n";
