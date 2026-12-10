<?php
// 迁移：读取 data/export/*.tsv 写入当前数据库（本地 SQLite / 上线 MySQL 由 config 决定）。
require __DIR__ . '/bootstrap.php';
ini_set('display_errors', '1');
error_reporting(E_ALL);
require __DIR__ . '/core/schema.php';

$pdo = DB::pdo();
$dir = __DIR__ . '/../data/export';

function read_tsv(string $file): array
{
    if (!is_file($file)) return [];
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!$lines) return [];
    // strip UTF-8 BOM from header
    $lines[0] = preg_replace('/^\xEF\xBB\xBF/', '', $lines[0]);
    $header = explode("\t", $lines[0]);
    $rows = [];
    for ($i = 1; $i < count($lines); $i++) {
        $vals = explode("\t", $lines[$i]);
        $row = [];
        foreach ($header as $k => $h) {
            $row[trim($h)] = $vals[$k] ?? '';
        }
        $rows[] = $row;
    }
    return $rows;
}

function clean_date(string $s): string
{
    $s = trim($s);
    if ($s === '') return '';
    $t = strtotime($s);
    return $t ? date('Y-m-d H:i:s', $t) : $s;
}

$pdo->beginTransaction();
echo "parsed pro_data: " . count(read_tsv("$dir/pro_data.tsv")) . "\n";

// 1. 菜单
$pdo->exec("DELETE FROM menu_function");
$ms = $pdo->prepare("INSERT INTO menu_function (pkid,cname,filen,parentid,sortid,levels,leaf,newcontent) VALUES (?,?,?,?,?,?,?,?)");
foreach (read_tsv("$dir/menu_function.tsv") as $r) {
    $ms->execute([
        $r['PKID'], $r['CNAME'], $r['FILEN'], $r['PARENTID'],
        (int)$r['SORTID'], (int)$r['LEVELS'], (int)$r['LEAF'],
        $r['newcontent'] ?? $r['NEWCONTENT'] ?? '',
    ]);
}

// 2. 线路
$pdo->exec("DELETE FROM pro_data");
$ts = $pdo->prepare("INSERT INTO pro_data
  (id,parentid,sortid,title,twotitle,newsdate,addressz,addressg,content,twocontent,fengge,imgpath,bigimgpath,
   jijie,leixing,lvban,renqun,qianzhi,tianshu,shixian,jibie,qujian,liangdian,guanjia,sixiang,cehuashi,
   anpai,hotels,doings,qianzheng,qianzhengprice,daoda,jiudian,tansuo,jingcai,chufa,fanhui,chufadate,
   chutuandate,ertong,userid,status)
  VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1)");
foreach (read_tsv("$dir/pro_data.tsv") as $r) {
    $ts->execute([
        (int)$r['ID'],$r['PARENTID'],(int)$r['SORTID'],$r['TITLE'],$r['TWOTITLE'],clean_date($r['NEWSDATE']),
        $r['ADDRESSZ'],$r['ADDRESSG'],$r['CONTENT'],$r['TwoContent'],$r['FENGGE'],$r['IMGPATH'],$r['BIGIMGPATH'],
        $r['JIJIE'],$r['LEIXING'],$r['LVBAN'],$r['RENQUN'],$r['QIANZHI'],$r['TIANSHU'],$r['SHIXIAN'],$r['JIBIE'],
        $r['QUJIAN'],$r['LIANGDIAN'],$r['GUANJIA'],$r['SIXIANG'],$r['CEHUASHI'],
        $r['ANPAI'],$r['HOTELS'],$r['DOINGS'],$r['QIANZHENG'],$r['QIANZHENGPRICE'],$r['DAODA'],$r['JIUDIAN'],
        $r['TANSUO'],$r['JINGCAI'],$r['CHUFA'],$r['FANHUI'],$r['CHUFADATE'],
        $r['CHUTUANDATE'],$r['ERTONG'],$r['USERID'],
    ]);
}

// 3. 线路图片
$pdo->exec("DELETE FROM pro_data_img");
$is = $pdo->prepare("INSERT INTO pro_data_img (id,parentid,imgpath,cname,sortid) VALUES (?,?,?,?,?)");
foreach (read_tsv("$dir/pro_data_img.tsv") as $r) {
    $is->execute([(int)$r['ID'],$r['PARENTID'],$r['IMGPATH'],$r['CNAME'],(int)$r['SORTID']]);
}

// 4. 资讯
$pdo->exec("DELETE FROM news_data");
$ns = $pdo->prepare("INSERT INTO news_data
  (id,parentid,sortid,title,author,newsdate,status,label,keyword,source,ip,mail,outlink,ckind,style,publisher,teakinds)
  VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
foreach (read_tsv("$dir/news_data.tsv") as $r) {
    $ns->execute([
        (int)$r['ID'],$r['PARENTID'],(int)$r['SORTID'],$r['TITLE'],$r['AUTHOR'],clean_date($r['NEWSDATE']),
        $r['STATUS'],$r['LABEL'],$r['KEYWORD'],$r['SOURCE'],$r['IP'],$r['MAIL'],$r['OUTLINK'],$r['CKIND'],
        $r['STYLE'],$r['publisher'],$r['TeaKinds'],
    ]);
}

// 5. 资讯正文页
$pdo->exec("DELETE FROM news_data_page");
$ps2 = $pdo->prepare("INSERT INTO news_data_page (id,pid,sortid,pages,newcontent) VALUES (?,?,?,?,?)");
foreach (read_tsv("$dir/news_data_page.tsv") as $r) {
    $ps2->execute([(int)$r['ID'],(int)$r['PID'],(int)$r['SORTID'],(int)$r['PAGES'],$r['NEWCONTENT']]);
}

// 6. 轮播
$pdo->exec("DELETE FROM flash_img");
$bs = $pdo->prepare("INSERT INTO flash_img (id,title,imgpath,href,types,window,sortid,issign,content) VALUES (?,?,?,?,?,?,?,?,?)");
foreach (read_tsv("$dir/flash_img.tsv") as $r) {
    $bs->execute([(int)$r['ID'],$r['TITLE'],$r['IMGPATH'],$r['HREF'],$r['TYPES'],$r['WINDOW'],(int)$r['SORTID'],(int)$r['ISSIGN'],$r['CONTENT']]);
}

// 7. 目的地字典（CODE_MUDI）
$pdo->exec("DELETE FROM code_mudi");
$ms2 = $pdo->prepare("INSERT INTO code_mudi (id,pkid,cname,levels,leaf,parentid,sortid,pid,ishot) VALUES (?,?,?,?,?,?,?,?,?)");
foreach (read_tsv("$dir/code_mudi.tsv") as $r) {
    $ms2->execute([
        (int)$r['ID'], $r['PKID'], $r['CNAME'], (int)$r['LEVELS'], (int)$r['LEAF'],
        $r['PARENTID'], (int)$r['SORTID'], $r['PID'], $r['ISHOT'],
    ]);
}

// 7c. 主题字典（CODE_FENGGE）
$pdo->exec("DELETE FROM code_fengge");
$fs = $pdo->prepare("INSERT INTO code_fengge (id,code,cname,sortid,parentid) VALUES (?,?,?,?,?)");
foreach (read_tsv("$dir/code_fengge.tsv") as $r) {
    $fs->execute([(int)$r['ID'],$r['CODE'],$r['CNAME'],(int)$r['SORTID'],$r['PARENTID']]);
}

// 7b. 线路附属推荐位（PRO_DATA_OTHER）
$pdo->exec("DELETE FROM pro_data_other");
$os2 = $pdo->prepare("INSERT INTO pro_data_other (id,pid,othertype,sortid,imgpath,addtime) VALUES (?,?,?,?,?,?)");
foreach (read_tsv("$dir/pro_data_other.tsv") as $r) {
    $os2->execute([(int)$r['ID'],(int)$r['PID'],$r['OTHERTYPE'],(int)$r['SORTID'],$r['IMGPATH'],clean_date($r['ADDTIME'])]);
}

// 8. 订单
$pdo->exec("DELETE FROM web_order");
$os = $pdo->prepare("INSERT INTO web_order
  (id,webuserid,proid,ordertype,orderdate,orderstatus,ordermoney,ordername,renshu,ordernum,
   xingming,dianhua,shouji,zhengjian,zhengjianhao,youxiang,dizhi,youbian,addtime,remark)
  VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
foreach (read_tsv("$dir/web_order.tsv") as $r) {
    $os->execute([
        (int)$r['ID'],$r['WEBUSERID'],(int)$r['PROID'],$r['ORDERTYPE'],$r['ORDERDATE'],$r['ORDERSTATUS'],
        $r['ORDERMONEY'],$r['ORDERNAME'],$r['RENSHU'],$r['ORDERNUM'],
        $r['XINGMING'],$r['DIANHUA'],$r['SHOUJI'],$r['ZHENGJIAN'],$r['ZHENGJIANHAO'],$r['YOUXIANG'],
        $r['DIZHI'],$r['YOUBIAN'],$r['ADDTIME'],$r['REMARK'],
    ]);
}

// 8. 前台会员（WEB_DATAUSER）
$pdo->exec("DELETE FROM web_datauser");
$us = $pdo->prepare("INSERT INTO web_datauser
  (id,webuserid,uinputname,ushowname,webpassword,ukind,sortid,utype,jifen,daima,ustatus,addtime,dianhua,shouji,youxiang,
   zhengjian,zhengjianhao,xingbie,chusheng,chuanzhen,qqhao,msnhao,dizhi,youbian,imgpath,jieshao,zhiye,xueli,hunyin)
  VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
foreach (read_tsv("$dir/web_datauser.tsv") as $r) {
    $us->execute([
        (int)$r['ID'],$r['WEBUSERID'],$r['UINPUTNAME'],$r['USHOWNAME'],$r['WEBPASSWORD'],$r['UKIND'],
        (int)$r['SORTID'],$r['UTYPE'],$r['JIFEN'],$r['DAIMA'],$r['USTATUS'],clean_date($r['ADDTIME']),
        $r['DIANHUA'],$r['SHOUJI'],$r['YOUXIANG'],$r['ZHENGJIAN'],$r['ZHENGJIANHAO'],$r['XINGBIE'],
        $r['CHUSHENG'],$r['CHUANZHEN'],$r['QQHAO'],$r['MSNHAO'],$r['DIZHI'],$r['YOUBIAN'],$r['IMGPATH'],
        $r['JIESHAO'],$r['ZHIYE'],$r['XUELI'],$r['HUNYIN'],
    ]);
}

$pdo->commit();

// 9. 后台管理员：登录名 ADMINC，密码 ADMINM（迁移期明文入库，password_hash 留空走兼容比对；上线前改密）
$pdo->exec("DELETE FROM sys_admin");
$as = $pdo->prepare("INSERT INTO sys_admin (code,sections,sortid,adminc,adminm,ushowname,password_hash) VALUES (?,?,?,?,?,?,?)");
foreach (read_tsv("$dir/sys_admin.tsv") as $r) {
    $name = $r['USHOWNAME'] ?? ($r['ushowname'] ?? '');
    $as->execute([$r['CODE'], $r['SECTIONS'], (int)$r['SORTID'], $r['ADMINC'], $r['ADMINM'], $name, '']);
}
echo "sys_admin = " . $pdo->query("SELECT COUNT(*) FROM sys_admin")->fetchColumn() . "\n";

// 统计输出
foreach (['menu_function','pro_data','pro_data_img','news_data','news_data_page','flash_img','web_order','web_datauser','code_mudi','pro_data_other','code_fengge'] as $t) {
    $n = $pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn();
    echo "$t = $n\n";
}
echo "import done\n";
