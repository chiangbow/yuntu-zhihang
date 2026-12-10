<?php
// 本地初始化：建表 + 写入导航菜单 + 演示数据。正式迁移时由 Access 导入脚本覆盖。
require __DIR__ . '/bootstrap.php';
// SQLite 运行时建表；MySQL 表结构由安装器导入 app/core/schema_mysql.sql，跳过 SQLite 方言脚本
if (!DB::isMysql()) {
    require __DIR__ . '/core/schema.php';
}

$pdo = DB::pdo();

// 清空（本地演示用）
foreach (['menu_function','pro_data','news_data','news_data_page','flash_img','web_order','web_datauser','sys_admin'] as $t) {
    $pdo->exec("DELETE FROM $t");
}

// 导航菜单（对照老站 MENU_FUNCTION）
$menus = [
    ['CK01','国际旅游','Tourism.aspx','0',1,1,1],
    ['CK02','国内旅游','Tourism.aspx','0',3,1,1],
    ['CK03','周边旅游','Tourism.aspx','0',4,1,1],
    ['CK06','签 证','Visas.aspx','0',5,1,1],
    ['CK04','会议服务','Newslist.aspx','0',6,1,1],
    ['CK08','旅游攻略','Newslist.aspx','0',7,1,1],
    ['CK05','公司介绍','Introduc.aspx','0',8,1,0],
    ['CK07','会员中心','Regis.aspx','0',9,1,1],
];
$ms = $pdo->prepare("INSERT INTO menu_function (pkid,cname,filen,parentid,sortid,levels,leaf) VALUES (?,?,?,?,?,?,?)");
foreach ($menus as $m) $ms->execute($m);

// 演示线路
$tours = [
    ['CK02','至臻三亚一地双飞五日','2026-11-20','海南三亚','5天','￥3380'],
    ['CK02','心花路放--昆明、大理、丽江三飞六日游','2026-11-18','云南','6天','￥3680'],
    ['CK02','华东五市、中山陵双飞五日游','2026-11-15','华东','5天','￥2180'],
    ['CK01','金钻希腊双岛八日游','2026-11-19','希腊','8天','￥15300'],
    ['CK01','德法意瑞11晚14天','2026-11-12','欧洲','14天','￥11599'],
    ['CK01','北非情迷摩洛哥深度14日','2026-11-10','非洲','14天','￥14800'],
];
$ts = $pdo->prepare("INSERT INTO pro_data (parentid,title,newsdate,addressz,tianshu,qujian,content,status) VALUES (?,?,?,?,?,?,?,1)");
foreach ($tours as $t) {
    $ts->execute([$t[0],$t[1],$t[2],$t[3],$t[4],$t[5],'<p>这是演示行程正文，正式数据由老站 Access 库迁移导入。</p>']);
}

// 演示资讯
$news = [
    ['CK08','我社荣获中国旅行社协会2020行业榜单“最美旅游人”荣誉称号','2026-11-21'],
    ['CK08','“五一”假期旅游市场强劲复苏 津城揽客642.21万人次','2026-11-19'],
    ['CK04','文化和旅游部召开会议 学习贯彻全国两会精神','2026-11-16'],
    ['CK04','芳菲浅深处 春满桃花堤','2026-11-12'],
];
$ns = $pdo->prepare("INSERT INTO news_data (parentid,title,newsdate,status) VALUES (?,?,?,1)");
$nps = $pdo->prepare("INSERT INTO news_data_page (pid,sortid,pages,newcontent) VALUES (?,?,1,?)");
foreach ($news as $n) {
    $pdo->prepare("INSERT INTO news_data (parentid,title,newsdate,status) VALUES (?,?,?,1)")->execute([$n[0],$n[1],$n[2]]);
    $pid = (int)$pdo->lastInsertId();
    $nps->execute([$pid,1,'<p>这是演示资讯正文，正式数据由老站 Access 库迁移导入。</p>']);
}

echo "seed done. tours=" . count($tours) . " news=" . count($news) . "\n";
