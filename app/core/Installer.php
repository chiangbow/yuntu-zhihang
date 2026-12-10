<?php
// 安装器核心：Web 向导（public/install/index.php）与 CLI（scripts/install_mysql.php）共用。
// 仅面向 MySQL 全新安装；SQLite 为免安装默认驱动（复制源码即可用，无需本安装器）。
class Installer
{
    /** 安装锁文件（存在即视为已安装，防止重复覆盖） */
    public static function lockFile(): string
    {
        return dirname(__DIR__, 2) . '/data/install.lock';
    }

    /** 本地覆盖配置（安装器写入数据库连接，虚拟主机无环境变量时使用） */
    public static function localConfigFile(): string
    {
        return __DIR__ . '/../config.local.php';
    }

    public static function isInstalled(): bool
    {
        return is_file(self::lockFile()) || is_file(self::localConfigFile());
    }

    /** 环境检测：返回 [['name'=>, 'ok'=>bool, 'detail'=>string], ...] */
    public static function checkEnvironment(): array
    {
        $checks = [];
        $checks[] = ['name' => 'PHP 版本 ≥ 8.0（代码使用 PHP 8 语法）', 'ok' => version_compare(PHP_VERSION, '8.0.0', '>='), 'detail' => '当前 ' . PHP_VERSION];
        $checks[] = ['name' => 'PDO MySQL 扩展', 'ok' => extension_loaded('pdo_mysql'), 'detail' => extension_loaded('pdo_mysql') ? '已启用' : '未启用（虚拟主机通常默认开启）'];
        $checks[] = ['name' => 'mbstring 扩展', 'ok' => extension_loaded('mbstring'), 'detail' => extension_loaded('mbstring') ? '已启用' : '未启用'];
        $checks[] = ['name' => 'JSON 扩展', 'ok' => extension_loaded('json'), 'detail' => extension_loaded('json') ? '已启用' : '未启用'];
        $checks[] = ['name' => 'GD 扩展（验证码/图片处理）', 'ok' => extension_loaded('gd'), 'detail' => extension_loaded('gd') ? '已启用' : '未启用'];
        $checks[] = ['name' => 'fileinfo 扩展（上传识别）', 'ok' => extension_loaded('fileinfo'), 'detail' => extension_loaded('fileinfo') ? '已启用' : '未启用'];

        $root = dirname(__DIR__, 2);
        foreach (['app', 'data', 'public/uploads', 'public'] as $d) {
            $path = $root . '/' . $d;
            $ok = is_dir($path) && is_writable($path);
            $checks[] = ['name' => "目录可写：{$d}/", 'ok' => $ok, 'detail' => $ok ? '可写' : '不可写（安装器需写 config.local.php / data/install.lock，上传目录需可写）'];
        }
        return $checks;
    }

    /**
     * 连接 MySQL。$db 含 host/port/user/pass/dbname；$createDb=true 时先连服务器建库再连目标库。
     * 返回已选目标库的 PDO；失败抛 RuntimeException。
     */
    public static function connect(array $db, bool $createDb = false): PDO
    {
        $host = trim((string)($db['host'] ?? '127.0.0.1')) ?: '127.0.0.1';
        $port = (int)($db['port'] ?? 3306) ?: 3306;
        $user = trim((string)($db['user'] ?? 'root'));
        $pass = (string)($db['pass'] ?? '');
        $name = trim((string)($db['dbname'] ?? ''));
        if ($user === '' || $name === '') {
            throw new RuntimeException('数据库用户名与库名不能为空。');
        }

        $serverDsn = "mysql:host={$host};port={$port};charset=utf8mb4";
        try {
            $serverPdo = new PDO($serverDsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (Throwable $e) {
            throw new RuntimeException('无法连接 MySQL 服务器：' . $e->getMessage());
        }

        if ($createDb) {
            $safeName = str_replace('`', '', $name);
            $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `{$safeName}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
        }

        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
        try {
            return new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (Throwable $e) {
            throw new RuntimeException('无法连接数据库「' . $name . '」：' . $e->getMessage() . '（若库尚未创建，请勾选“自动建库”或先在主机面板建库）');
        }
    }

    /**
     * 导入 schema_mysql.sql。跳过 CREATE DATABASE / USE（已连接目标库），按分号拆分逐条执行。
     * 返回 ['statements'=>int, 'errors'=>array]。
     */
    public static function importSchema(PDO $pdo): array
    {
        $file = __DIR__ . '/schema_mysql.sql';
        if (!is_file($file)) {
            throw new RuntimeException('找不到建表脚本 app/core/schema_mysql.sql。');
        }
        $sql = (string)file_get_contents($file);

        // 去掉整行 -- 注释
        $lines = preg_split('/\r\n|\r|\n/', $sql) ?: [];
        $clean = [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*--/', $line)) {
                continue;
            }
            $clean[] = $line;
        }
        $sql = implode("\n", $clean);

        // 去掉 CREATE DATABASE / USE 语句（安装器已连接目标库）
        $sql = preg_replace('/^\s*CREATE\s+DATABASE\b[^;]*;/is', '', $sql);
        $sql = preg_replace('/^\s*USE\s+`?[A-Za-z0-9_]+`?\s*;/i', '', $sql);

        // 按分号拆分（本脚本无存储过程/触发器，列定义内无分号）
        $statements = array_filter(array_map('trim', explode(';', $sql)), function ($s) {
            return $s !== '' && !preg_match('/^\s*--/', $s);
        });

        $done = 0;
        $errors = [];
        foreach ($statements as $stmt) {
            try {
                $pdo->exec($stmt);
                $done++;
            } catch (Throwable $e) {
                $errors[] = [
                    'sql'   => mb_substr(preg_replace('/\s+/', ' ', $stmt), 0, 120),
                    'error' => $e->getMessage(),
                ];
            }
        }
        return ['statements' => $done, 'errors' => $errors];
    }

    /** 目标库基表数量 */
    public static function tableCount(PDO $pdo): int
    {
        return (int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE='BASE TABLE'")->fetchColumn();
    }

    /**
     * 幂等播种最小导航：menu_function 8 条 + section 对应 8 条（MySQL UPSERT）。
     * 让全新安装的站点前台/后台有基础导航；不含演示线路/资讯（开源交付不带假数据）。
     */
    public static function seedNavigation(PDO $pdo): int
    {
        $menus = [
            ['CK01', '国际旅游', 'Tourism.aspx', '0', 1, 1, 1],
            ['CK02', '国内旅游', 'Tourism.aspx', '0', 3, 1, 1],
            ['CK03', '周边旅游', 'Tourism.aspx', '0', 4, 1, 1],
            ['CK06', '签 证', 'Visas.aspx', '0', 5, 1, 1],
            ['CK04', '会议服务', 'Newslist.aspx', '0', 6, 1, 1],
            ['CK08', '旅游攻略', 'Newslist.aspx', '0', 7, 1, 1],
            ['CK05', '公司介绍', 'Introduc.aspx', '0', 8, 1, 0],
            ['CK07', '会员中心', 'Regis.aspx', '0', 9, 1, 1],
        ];

        $menuSql = "INSERT INTO menu_function (pkid,cname,filen,parentid,sortid,levels,leaf) VALUES (?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE cname=VALUES(cname), filen=VALUES(filen), parentid=VALUES(parentid),
              sortid=VALUES(sortid), levels=VALUES(levels), leaf=VALUES(leaf)";
        $menuStmt = $pdo->prepare($menuSql);
        foreach ($menus as $m) {
            $menuStmt->execute($m);
        }

        $map = [
            'Tourism.aspx'  => ['line', 'tour'],
            'Visas.aspx'    => ['line', 'tour'],
            'Ground.aspx'   => ['line', 'tour'],
            'Newslist.aspx' => ['news', 'news'],
            'Introduc.aspx' => ['page', 'page'],
            'Regis.aspx'    => ['page', 'page'],
        ];
        $roleByPkid = ['CK01' => 'international', 'CK02' => 'domestic', 'CK06' => 'visa', 'CK03' => 'ground', 'CK08' => 'live', 'CK04' => 'news'];

        $secSql = "INSERT INTO section (pkid,cname,model,route,filen,role,sortid,in_nav,visible,home_show,parentid)
            VALUES (?,?,?,?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE cname=VALUES(cname), model=VALUES(model), route=VALUES(route), filen=VALUES(filen),
              role=VALUES(role), sortid=VALUES(sortid), in_nav=VALUES(in_nav), visible=VALUES(visible), parentid=VALUES(parentid)";
        $secStmt = $pdo->prepare($secSql);

        $n = 0;
        foreach ($menus as $m) {
            [$pkid, $cname, $filen, $parentid, $sortid] = $m;
            [$model, $route] = $map[$filen] ?? ['page', 'page'];
            $role = $roleByPkid[$pkid] ?? '';
            $inNav = ($pkid === 'CK07' || $filen === 'Regis.aspx') ? 0 : 1;
            // 会议服务 CK04 / 旅游攻略 CK08 默认在首页资讯区展示；home_show 不进 ON DUPLICATE UPDATE，避免重装覆盖后台手动开关
            $homeShow = in_array($pkid, ['CK04', 'CK08'], true) ? 1 : 0;
            $secStmt->execute([$pkid, $cname, $model, $route, $filen, $role, (int)$sortid, $inNav, 1, $homeShow, $parentid]);
            $n++;
        }
        return $n;
    }

    /**
     * 播种后台固定功能菜单 admin_menu（表空时预置 6 项，与 AdminMenu::DEFAULTS 同口径）。
     * 用传入的安装连接 $pdo，避免依赖尚未写入的 config.local / DB 全局连接；MySQL 通用 INSERT IGNORE。
     * 返回插入条数。
     */
    public static function seedAdminMenu(PDO $pdo): int
    {
        $cnt = (int)$pdo->query("SELECT COUNT(*) FROM admin_menu")->fetchColumn();
        if ($cnt > 0) {
            return 0;
        }
        $defaults = [
            'orders'     => '订单管理',
            'banners'    => '图片/轮播',
            'recommend'  => '推荐线路',
            'members'    => '会员管理',
            'about'      => '公司介绍',
            'blockwords' => '屏蔽词管理',
        ];
        $st = $pdo->prepare("INSERT IGNORE INTO admin_menu (mkey, cname, sortid, enabled) VALUES (?, ?, ?, 1)");
        $i = 10;
        $n = 0;
        foreach ($defaults as $key => $name) {
            $st->execute([$key, $name, $i]);
            $i += 10;
            $n++;
        }
        return $n;
    }

    /**
     * 创建/更新首个 super 管理员（幂等）。返回 ['id'=>int, 'created'=>bool]。
     * 密码 password_hash；emergency=0（日常超管，非应急锁定账号）。
     */
    public static function createAdmin(PDO $pdo, string $code, string $password, string $displayName = ''): array
    {
        $code = trim($code);
        if ($code === '' || strlen($password) < 6) {
            throw new RuntimeException('管理员账号不能为空，密码至少 6 位。');
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $displayName = trim($displayName) !== '' ? trim($displayName) : $code;

        $chk = $pdo->prepare("SELECT id FROM sys_admin WHERE LOWER(adminc)=LOWER(?)");
        $chk->execute([$code]);
        $id = $chk->fetchColumn();
        if ($id) {
            $pdo->prepare("UPDATE sys_admin SET password_hash=?, role='super', emergency=0, ushowname=?, sections='' WHERE id=?")
                ->execute([$hash, $displayName, (int)$id]);
            return ['id' => (int)$id, 'created' => false];
        }

        $pdo->prepare("INSERT INTO sys_admin (code,sections,sortid,adminc,adminm,ushowname,password_hash,role,emergency)
            VALUES (?,?,?,?,?,?,?,?,?)")
            ->execute([$code, '', 1, $code, '', $displayName, $hash, 'super', 0]);
        return ['id' => (int)$pdo->lastInsertId(), 'created' => true];
    }

    /**
     * 创建/更新应急超管（幂等）。应急账号 emergency=1、role=super，
     * 默认锁定：仅当 public/.emergency/ 内钥匙内容指纹与 config emergency.fingerprint 匹配时可登录。
     * 后台管理员列表默认隐藏（见 app/views/admin/admins.php）。返回 ['id'=>int,'created'=>bool]。
     * 注意：安装向导只负责建账号；钥匙生成与指纹配置见 scripts/emergency.php genkey [--write] 与部署文档。
     */
    public static function createEmergencyAdmin(PDO $pdo, string $code, string $password, string $displayName = ''): array
    {
        $code = trim($code);
        if ($code === '' || strlen($password) < 6) {
            throw new RuntimeException('应急管理员账号不能为空，密码至少 6 位。');
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $displayName = trim($displayName) !== '' ? trim($displayName) : ($code . '（应急）');

        $chk = $pdo->prepare("SELECT id FROM sys_admin WHERE LOWER(adminc)=LOWER(?)");
        $chk->execute([$code]);
        $id = $chk->fetchColumn();
        if ($id) {
            // 已存在则确保为应急超管（emergency=1），并更新密码/显示名；不改动其 sections
            $pdo->prepare("UPDATE sys_admin SET password_hash=?, role='super', emergency=1, ushowname=? WHERE id=?")
                ->execute([$hash, $displayName, (int)$id]);
            return ['id' => (int)$id, 'created' => false];
        }

        $pdo->prepare("INSERT INTO sys_admin (code,sections,sortid,adminc,adminm,ushowname,password_hash,role,emergency)
            VALUES (?,?,?,?,?,?,?,?,?)")
            ->execute([$code, '', 99, $code, '', $displayName, $hash, 'super', 1]);
        return ['id' => (int)$pdo->lastInsertId(), 'created' => true];
    }

    /** 生成 app/config.local.php（深度覆盖 config.php 默认值） */
    public static function writeLocalConfig(array $db): string
    {
        $file = self::localConfigFile();
        $host = var_export(trim((string)($db['host'] ?? '127.0.0.1')), true);
        $port = (int)($db['port'] ?? 3306);
        $name = var_export(trim((string)($db['dbname'] ?? '')), true);
        $user = var_export(trim((string)($db['user'] ?? 'root')), true);
        $pass = var_export((string)($db['pass'] ?? ''), true);

        $php = "<?php\n"
            . "// 由安装向导于 " . date('Y-m-d H:i:s') . " 生成；含数据库口令，请勿提交到公开仓库。\n"
            . "return [\n"
            . "    'db_driver' => 'mysql',\n"
            . "    'mysql' => [\n"
            . "        'host'    => {$host},\n"
            . "        'port'    => {$port},\n"
            . "        'dbname'  => {$name},\n"
            . "        'user'    => {$user},\n"
            . "        'pass'    => {$pass},\n"
            . "        'charset' => 'utf8mb4',\n"
            . "    ],\n"
            . "];\n";

        if (file_put_contents($file, $php, LOCK_EX) === false) {
            throw new RuntimeException('无法写入配置文件 app/config.local.php，请检查 app/ 目录写权限。');
        }
        return $file;
    }

    /** 写安装锁 data/install.lock */
    public static function writeLock(): string
    {
        $dir = dirname(self::lockFile());
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file = self::lockFile();
        file_put_contents($file, 'installed at ' . date('Y-m-d H:i:s') . "\n", LOCK_EX);
        return $file;
    }

    /**
     * 一键安装（CLI 与 Web 共用）。
     * $opts: db(host/port/dbname/user/pass/create_db)、admin(code/pass/name)、write_config、seed_nav
     */
    public static function install(array $opts): array
    {
        $db = $opts['db'] ?? [];
        $admin = $opts['admin'] ?? [];

        $pdo = self::connect($db, !empty($db['create_db']));
        $schema = self::importSchema($pdo);
        if (!empty($schema['errors'])) {
            $first = $schema['errors'][0];
            throw new RuntimeException('建表脚本出现 ' . count($schema['errors']) . ' 个错误，首个：' . $first['error']);
        }

        $tables = self::tableCount($pdo);
        $nav = !empty($opts['seed_nav']) ? self::seedNavigation($pdo) : 0;
        $adminMenu = !empty($opts['seed_nav']) ? self::seedAdminMenu($pdo) : 0;
        $adminResult = self::createAdmin($pdo, $admin['code'] ?? 'admin', $admin['pass'] ?? '', $admin['name'] ?? '');

        // 应急超管可选：传 emergency.code/pass 且密码非空时创建（emergency=1，默认锁定，需钥匙激活）
        $emergency = $opts['emergency'] ?? [];
        $emergencyResult = null;
        if (is_array($emergency) && trim((string)($emergency['code'] ?? '')) !== '' && (string)($emergency['pass'] ?? '') !== '') {
            $emergencyResult = self::createEmergencyAdmin(
                $pdo,
                (string)$emergency['code'],
                (string)$emergency['pass'],
                (string)($emergency['name'] ?? '')
            );
        }

        $configFile = null;
        if (!empty($opts['write_config'])) {
            $configFile = self::writeLocalConfig($db);
        }
        // 安装锁仅在正式安装（写 config.local）时落盘；--no-write-config 为联调/仅导表，不写锁，避免污染母版/开发库。
        $lockFile = null;
        if (!empty($opts['write_config'])) {
            $lockFile = self::writeLock();
        }

        return [
            'tables'             => $tables,
            'schema_statements'  => $schema['statements'],
            'nav_sections'       => $nav,
            'admin_menu'         => $adminMenu,
            'admin'              => $adminResult,
            'emergency_admin'    => $emergencyResult,
            'config_file'        => $configFile,
            'lock_file'          => $lockFile,
        ];
    }
}
