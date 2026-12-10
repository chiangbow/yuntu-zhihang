<?php
// CLI 安装器（SQLite）：与 scripts/install_mysql.php 对齐，用于全新空库一键最小 seed 建站。
// 仅允许命令行运行。SQLite 库路径由 app/config.php 的 sqlite.path 决定（默认 data/vgrxgj4me9.db）。
//
// 用法（在站点根目录下）：
//   php scripts/install_sqlite.php --admin=admin --admin-pass=至少6位密码 [--admin-name=超级管理员]
//                                  [--emergency=administrator --emergency-pass=应急密码]
//                                  [--no-seed-nav] [--force]
//
// 说明：
//   - 建表全部 IF NOT EXISTS，导航/栏目/管理员均幂等（可重复执行补建/补播）；
//   - 默认检测到 sys_admin 已有账号时拒绝执行，防止误覆盖真实库；确认要幂等补建请加 --force；
//   - 应急超管 emergency=1 默认锁定，安装后按部署文档 8.4.4 用 `php scripts/emergency.php genkey --write` 配置钥匙；
//   - 安装完成后请删除 public/install 目录（SQLite 模式通常不跑 Web 向导，但该目录仍应删除）。
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("仅允许命令行运行。\n");
}

require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/core/Installer.php';

function sqlite_install_usage(): void
{
    echo <<<TXT
云途智航旅行社管理系统 · SQLite 命令行安装器
用法：
  php scripts/install_sqlite.php --admin=管理员账号 --admin-pass=管理员密码 [选项]

必填：
  --admin=CODE           首个超级管理员登录名（默认 admin）
  --admin-pass=PASS      管理员密码（至少 6 位）

可选：
  --admin-name=NAME      管理员显示名，默认“超级管理员”
  --emergency=CODE       同时创建应急超管登录名（如 administrator），默认锁定需钥匙激活
  --emergency-pass=PASS  应急超管密码（至少 6 位；与 --emergency 同时提供）
  --emergency-name=NAME   应急超管显示名，默认“CODE（应急）”
  --no-seed-nav          不写入最小导航（menu_function/section）与后台菜单
  --force                库内已有管理员时仍幂等执行（补建表/补播，不删除数据）
  --help                 显示本帮助

说明：SQLite 库文件路径由 app/config.php 的 sqlite.path 决定（默认 data/vgrxgj4me9.db）。
安装完成后请删除 public/install 目录，并登录后台立即修改密码。

TXT;
}

// 解析 --key=value 与 --key value / 布尔开关
$opts = [];
for ($i = 1; $i < $argc; $i++) {
    $a = $argv[$i];
    if (preg_match('/^--([a-z0-9_-]+)=(.*)$/', $a, $m)) {
        $opts[$m[1]] = $m[2];
    } elseif (preg_match('/^--([a-z0-9_-]+)$/', $a, $m)) {
        $key = $m[1];
        if (isset($argv[$i + 1]) && !str_starts_with((string)$argv[$i + 1], '--')) {
            $opts[$key] = $argv[++$i];
        } else {
            $opts[$key] = '1';
        }
    }
}

if (isset($opts['help']) || $argc === 1) {
    sqlite_install_usage();
    exit(0);
}

$adminCode = trim((string)($opts['admin'] ?? 'admin'));
$adminPass = (string)($opts['admin-pass'] ?? '');
$adminName = trim((string)($opts['admin-name'] ?? ''));
if ($adminPass === '' || strlen($adminPass) < 6) {
    fwrite(STDERR, "错误：--admin-pass 必填且至少 6 位。\n\n");
    sqlite_install_usage();
    exit(1);
}

$emergency = null;
if (!empty($opts['emergency']) && !empty($opts['emergency-pass'])) {
    if (strlen((string)$opts['emergency-pass']) < 6) {
        fwrite(STDERR, "错误：--emergency-pass 至少 6 位。\n");
        exit(1);
    }
    $emergency = [
        'code' => (string)$opts['emergency'],
        'pass' => (string)$opts['emergency-pass'],
        'name' => (string)($opts['emergency-name'] ?? ''),
    ];
} elseif (!empty($opts['emergency']) || !empty($opts['emergency-pass'])) {
    fwrite(STDERR, "错误：创建应急超管需同时提供 --emergency=CODE 与 --emergency-pass=PASS。\n\n");
    sqlite_install_usage();
    exit(1);
}

$pdo = DB::pdo();

// 防误覆盖：已有管理员且未 --force 时拒绝
try {
    $existing = (int)$pdo->query("SELECT COUNT(*) FROM sys_admin")->fetchColumn();
} catch (Throwable $e) {
    $existing = 0; // 表尚未建立，继续建表
}
if ($existing > 0 && empty($opts['force'])) {
    fwrite(STDERR, "检测到库内已有 {$existing} 个管理员，疑似已安装。\n");
    fwrite(STDERR, "如确需幂等补建表/补播导航（不删除现有数据），请加 --force；全新安装请使用空库或删除 data/vgrxgj4me9.db。\n");
    exit(1);
}

try {
    echo "== 1/5 建表（schema.php 核心 26 表 + 模型运行时补建表）==\n";
    require __DIR__ . '/../app/core/schema.php';

    // 各模型的 SQLite 运行时补建（MySQL 下这些方法直接 return，SQLite 下执行 CREATE TABLE IF NOT EXISTS）
    $ensure = [
        [AdminActionLog::class, 'ensureTable'],
        [AdminExportLog::class, 'ensureTable'],
        [Contract::class, 'ensureTable'],
        [CustomInquiry::class, 'ensureTable'],
        [ImageUsageLog::class, 'ensureTable'],
        [NotifyLog::class, 'ensureTable'],
        [OrderMessage::class, 'ensureTable'],
        [OrderPayment::class, 'ensureTable'],
        [OrderVoucher::class, 'ensureTable'],
        [Member::class, 'ensureResetTable'],
        [Member::class, 'ensureTrashColumns'],
    ];
    foreach ($ensure as [$cls, $method]) {
        if (method_exists($cls, $method)) {
            $cls::$method();
        }
    }
    // 私有静态建表方法（Cms 三表、Setting 配置表）用反射触发
    foreach ([[Cms::class, 'ensureTables'], [Setting::class, 'ensureTable']] as [$cls, $method]) {
        if (method_exists($cls, $method)) {
            $rm = new ReflectionMethod($cls, $method);
            $rm->setAccessible(true);
            $rm->invoke(null);
        }
    }

    // 线路目的地关联表（SQLite 侧无模型自动建表，显式补建；与 schema_mysql.sql 对齐）
    $pdo->exec("CREATE TABLE IF NOT EXISTS pro_data_destination (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tour_id INTEGER NOT NULL,
        node_pkid TEXT NOT NULL,
        source TEXT NOT NULL DEFAULT 'auto',
        created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
        UNIQUE(tour_id, node_pkid)
    )");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_pdd_tour ON pro_data_destination(tour_id)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_pdd_node ON pro_data_destination(node_pkid)");
    echo "建表完成。\n";

    $navCount = 0;
    if (empty($opts['no-seed-nav'])) {
        echo "== 2/5 播种最小导航（menu_function + section）==\n";
        // 最小导航：顺序与开源 demo 母版对齐（国内在前，定制旅游为 section 专属入口，见下方 CUSTOM）。
        // 字段：[pkid, cname, filen(旧路由留档), parentid, sortid, levels, leaf]
        $menus = [
            ['CK02', '国内旅游', 'Tourism.aspx', '0', 1, 1, 1],
            ['CK01', '国际旅游', 'Tourism.aspx', '0', 2, 1, 1],
            ['CK03', '周边旅游', 'Tourism.aspx', '0', 3, 1, 1],
            ['CK06', '签 证', 'Visas.aspx', '0', 4, 1, 1],
            ['CK04', '会议服务', 'Newslist.aspx', '0', 6, 1, 1],
            ['CK08', '旅游攻略', 'Newslist.aspx', '0', 7, 1, 1],
            ['CK05', '公司介绍', 'Introduc.aspx', '0', 8, 1, 1],
            ['CK07', '会员中心', 'Regis.aspx', '0', 9, 1, 1],
        ];
        $menuStmt = $pdo->prepare("INSERT OR IGNORE INTO menu_function (pkid,cname,filen,parentid,sortid,levels,leaf) VALUES (?,?,?,?,?,?,?)");
        foreach ($menus as $m) {
            $menuStmt->execute($m);
        }

        // section 栏目元数据（SQLite UPSERT，与 app/section_seed.php 同口径）
        $map = [
            'Tourism.aspx'  => ['line', 'tour'],
            'Visas.aspx'    => ['line', 'tour'],
            'Ground.aspx'   => ['line', 'tour'],
            'Newslist.aspx' => ['news', 'news'],
            'Introduc.aspx'=> ['page', 'page'],
            'Regis.aspx'    => ['page', 'page'],
        ];
        $roleByPkid = ['CK01' => 'international', 'CK02' => 'domestic', 'CK06' => 'visa', 'CK03' => 'ground', 'CK08' => 'live', 'CK04' => 'news'];
        $secStmt = $pdo->prepare("INSERT INTO section (pkid,cname,model,route,filen,role,sortid,in_nav,visible,home_show,parentid)
            VALUES (?,?,?,?,?,?,?,?,?,?,?)
            ON CONFLICT(pkid) DO UPDATE SET
              cname=excluded.cname, model=excluded.model, route=excluded.route, filen=excluded.filen,
              role=excluded.role, sortid=excluded.sortid, in_nav=excluded.in_nav, visible=excluded.visible,
              home_show=excluded.home_show, parentid=excluded.parentid");
        foreach ($menus as $m) {
            [$pkid, $cname, $filen, $parentid, $sortid] = $m;
            [$model, $route] = $map[$filen] ?? ['page', 'page'];
            $role = $roleByPkid[$pkid] ?? '';
            // CK07 会员中心在前台 header 有专属 /member 路由，与 demo 母版一致放入主导航。
            $inNav = 1;
            $homeShow = in_array($pkid, ['CK04', 'CK08'], true) ? 1 : 0;
            $secStmt->execute([$pkid, $cname, $model, $route, $filen, $role, (int)$sortid, $inNav, 1, $homeShow, $parentid]);
        }

        // 定制旅游为「留言板 + 人工跟进」专属入口（route=custom），仅在 section 表登记，
        // 与 demo 母版一致（menu_function 无对应记录，前台导航由 section.navList 驱动）。
        $secStmt->execute(['CUSTOM', '定制旅游', 'custom', 'custom', 'custom.php', 'custom', 5, 1, 1, 0, '0']);

        $navCount = count($menus) + 1;

        // 后台固定功能菜单（表空时预置 6 项）
        AdminMenu::ensureSeed();
        echo "导航 {$navCount} 条、section 与后台菜单已就绪。\n";
    } else {
        echo "== 2/5 跳过导航播种（--no-seed-nav）==\n";
    }

    echo "== 3/5 创建超级管理员 ==\n";
    $adminResult = Installer::createAdmin($pdo, $adminCode, $adminPass, $adminName);
    echo "日常超管：{$adminCode} id={$adminResult['id']}（" . ($adminResult['created'] ? '新建' : '已存在并更新') . "）\n";

    $emergencyResult = null;
    if ($emergency !== null) {
        echo "== 4/5 创建应急超管 ==\n";
        $emergencyResult = Installer::createEmergencyAdmin($pdo, $emergency['code'], $emergency['pass'], $emergency['name']);
        echo "应急超管：{$emergency['code']} id={$emergencyResult['id']}（" . ($emergencyResult['created'] ? '新建' : '已存在并更新') . "，默认锁定，需钥匙激活）\n";
    } else {
        echo "== 4/5 未创建应急超管（可选，加 --emergency/--emergency-pass）==\n";
    }

    echo "== 5/5 写安装锁 ==\n";
    $lockFile = Installer::writeLock();
    echo "安装锁：{$lockFile}\n";

    $tableCount = (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchColumn();
    echo "\n== SQLite 安装完成 ==\n";
    echo "数据表：{$tableCount} 张；导航：{$navCount} 条；管理员：{$adminCode} id={$adminResult['id']}\n";
    if ($emergencyResult) {
        echo "应急超管：{$emergency['code']} id={$emergencyResult['id']}（锁定中）\n";
    }
    echo "下一步：\n";
    echo "  1) 删除 public/install/ 目录；\n";
    echo "  2) 启动站点：php -S 127.0.0.1:8000 -t public scripts/router.php，访问 /admin/ 登录并立即改密；\n";
    if ($emergencyResult) {
        echo "  3) 应急钥匙：php scripts/emergency.php genkey --write（详见部署文档 8.4.4）；\n";
    }
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "SQLite 安装失败：" . $e->getMessage() . "\n");
    exit(1);
}
