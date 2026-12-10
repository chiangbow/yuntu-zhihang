<?php
/**
 * 数据备份 / 恢复 / 一键重置 核心类（仅 CLI 脚本 scripts/backup.php 调用）。
 *
 * 设计原则：
 *  - 自包含：SQLite 一律用独立 PDO 连接站点 data/ 下的库文件，不依赖 DB 单例，
 *    因此恢复到任意 --target-root 临时目录时也能正确校验，不污染主库连接。
 *  - 安全第一：备份包只含 数据库 + public/uploads + data/contracts，
 *    绝不打包 public/.emergency 钥匙、授权私钥（仅作者私下持有，不随开源版分发）、app/config.php。
 *  - 恢复/重置前强制自动备份（pre_restore_* / pre_reset_*），失败即中止，可回滚。
 *  - 恢复解压逐条目做 zip-slip 防护（规范化后必须落在目标根内）。
 *  - 一键重置默认 dry-run；只有显式 confirm=RESET 才执行，且固定保留 sys_admin/section/admin_menu。
 *
 * 说明：当前本地为 SQLite；MySQL 备份/恢复在部署环境（mysqldump/导入）补齐，本类给出明确异常。
 */
class Backup
{
    private string $siteRoot;
    private string $backupDir;
    private array $cfg;
    private string $driver;

    /** 重置时固定保留、不清空的表（管理员账号 + 后台权限结构） */
    private const KEEP_TABLES = ['sys_admin', 'section', 'admin_menu'];

    /** 重置清空 uploads 后重建的标准子目录（与实际上传目录并集） */
    private const UPLOAD_STD_DIRS = ['banner', 'doc', 'favicon', 'flags', 'logo', 'navflyout', 'qrcode', 'rich', 'tour'];

    public function __construct(array $opts = [])
    {
        // CLI 未走 Web 引导，显式固定站点时区（与 app 内 Asia/Shanghai 口径一致）
        date_default_timezone_set('Asia/Shanghai');
        $this->cfg = require __DIR__ . '/../config.php';
        $this->driver = (string)($opts['driver'] ?? ($this->cfg['db_driver'] ?? 'sqlite'));
        $this->siteRoot = rtrim((string)($opts['siteRoot'] ?? dirname(__DIR__, 2)), '/\\');
        $this->backupDir = rtrim((string)($opts['backupDir'] ?? ($this->siteRoot . '/data/backups')), '/\\');
    }

    public function siteRoot(): string { return $this->siteRoot; }
    public function backupDir(): string { return $this->backupDir; }
    public function driver(): string { return $this->driver; }

    /** 当前实例站点根下的 SQLite 库文件（config 只提供驱动与文件名） */
    private function sourceDbPath(): string
    {
        if ($this->driver === 'sqlite') {
            $base = basename((string)($this->cfg['sqlite']['path'] ?? 'vgrxgj4me9.db'));
            return $this->siteRoot . '/data/' . $base;
        }
        return '';
    }

    private function startsWith(string $s, string $p): bool
    {
        return $p !== '' && strncmp($s, $p, strlen($p)) === 0;
    }

    // ===================== MySQL 驱动支持（#443） =====================

    /** MySQL 连接参数（来自 config.php / config.local.php / 环境变量） */
    private function mysqlConfig(): array
    {
        $m = $this->cfg['mysql'] ?? [];
        return [
            'host'    => (string)($m['host'] ?? '127.0.0.1'),
            'port'    => (int)($m['port'] ?? 3306),
            'dbname'  => (string)($m['dbname'] ?? ''),
            'user'    => (string)($m['user'] ?? 'root'),
            'pass'    => (string)($m['pass'] ?? ''),
            'charset' => (string)($m['charset'] ?? 'utf8mb4'),
            'dump_bin'=> (string)($m['dump_bin'] ?? ''),
        ];
    }

    /** 独立 MySQL PDO（自包含，不依赖 DB 单例；恢复到当前配置库时使用） */
    private function mysqlPdo(): PDO
    {
        $m = $this->mysqlConfig();
        if ($m['dbname'] === '') {
            throw new RuntimeException('MySQL 未配置 dbname（请在 config.local.php 或环境变量 DB_NAME 中提供）。');
        }
        $dsn = "mysql:host={$m['host']};port={$m['port']};dbname={$m['dbname']};charset={$m['charset']}";
        $pdo = new PDO($dsn, $m['user'], $m['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET NAMES {$m['charset']}");
        return $pdo;
    }

    /**
     * 探测 mysqldump 可执行文件：config.mysql.dump_bin > 环境变量 MYSQLDUMP_BIN >
     * phpStudy/宝塔/常见安装路径 > PATH 中的 mysqldump。找不到返回 ''。
     */
    private function mysqlDumpBin(): string
    {
        $m = $this->mysqlConfig();
        $candidates = [];
        if ($m['dump_bin'] !== '') {
            $candidates[] = $m['dump_bin'];
        }
        $env = getenv('MYSQLDUMP_BIN');
        if ($env !== false && $env !== '') {
            $candidates[] = $env;
        }
        if (DIRECTORY_SEPARATOR === '\\') {
            $candidates[] = 'D:\\phpstudy_pro\\Extensions\\MySQL5.7.26\\bin\\mysqldump.exe';
            foreach (glob('D:\\phpstudy_pro\\Extensions\\MySQL*\\bin\\mysqldump.exe') ?: [] as $g) {
                $candidates[] = $g;
            }
            foreach (glob('C:\\phpstudy_pro\\Extensions\\MySQL*\\bin\\mysqldump.exe') ?: [] as $g) {
                $candidates[] = $g;
            }
        } else {
            $candidates[] = '/www/server/mysql/bin/mysqldump';
            $candidates[] = '/usr/bin/mysqldump';
            $candidates[] = '/usr/local/bin/mysqldump';
            $candidates[] = '/usr/local/mysql/bin/mysqldump';
        }
        $candidates[] = 'mysqldump'; // PATH 兜底（Windows 需 .exe，exec 通常能解析）

        foreach ($candidates as $c) {
            if ($c === 'mysqldump') {
                $which = DIRECTORY_SEPARATOR === '\\' ? 'where.exe mysqldump 2>NUL' : 'command -v mysqldump 2>/dev/null';
                $out = @shell_exec($which);
                if (is_string($out) && trim($out) !== '') {
                    return trim(strtok(trim($out), "\r\n"));
                }
                continue;
            }
            if (is_file($c)) {
                return $c;
            }
        }
        return '';
    }

    /**
     * 执行外部进程，stdout 写入 $outFile，stderr 捕获；返回 [exit_code, stderr]。
     * 用 proc_open + 数组命令（不经 shell），避免密码/路径转义问题。
     */
    private function runProcess(array $cmd, string $outFile): array
    {
        $errFile = $outFile . '.err';
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $outFile, 'w'],
            2 => ['file', $errFile, 'w'],
        ];
        $proc = @proc_open($cmd, $descriptors, $pipes);
        if (!is_resource($proc)) {
            throw new RuntimeException('无法启动外部进程：' . implode(' ', $cmd));
        }
        fclose($pipes[0]);
        $code = proc_close($proc);
        $stderr = is_file($errFile) ? (string)file_get_contents($errFile) : '';
        @unlink($errFile);
        return [$code, $stderr];
    }

    /**
     * 把 mysqldump 导出到 $outFile（单事务一致性快照、不锁表、不导 CREATE DATABASE/USE）。
     * 密码经 --defaults-extra-file 临时配置传入，避免出现在命令行/进程列表与警告中。
     */
    private function dumpMysql(string $outFile): void
    {
        $bin = $this->mysqlDumpBin();
        if ($bin === '') {
            throw new RuntimeException(
                '未找到 mysqldump 可执行文件，无法备份 MySQL。请在 app/config.local.php 的 mysql.dump_bin 指定 mysqldump 路径，'
                . '或在服务器安装 MySQL 客户端工具；虚拟主机若禁用 exec 且无 mysqldump，需改用纯 PHP 导出（当前版本尚未内置该兜底）。'
            );
        }
        $m = $this->mysqlConfig();
        $cnf = $outFile . '.cnf';
        $cnfBody = "[client]\nhost={$m['host']}\nport={$m['port']}\nuser={$m['user']}\npassword={$m['pass']}\n";
        if (file_put_contents($cnf, $cnfBody) === false) {
            throw new RuntimeException('无法写入 MySQL 临时凭据文件：' . $cnf);
        }
        $cmd = [
            $bin,
            '--defaults-extra-file=' . $cnf,
            '--default-character-set=' . $m['charset'],
            '--single-transaction',
            '--quick',
            '--no-tablespaces',
            '--set-gtid-purged=OFF',
            $m['dbname'],
        ];
        try {
            [$code, $stderr] = $this->runProcess($cmd, $outFile);
        } finally {
            @unlink($cnf);
        }
        if ($code !== 0 || !is_file($outFile) || filesize($outFile) === 0) {
            $tail = trim(mb_substr((string)$stderr, -800));
            throw new RuntimeException('mysqldump 导出失败（退出码 ' . $code . '）：' . $tail);
        }
    }

    /**
     * 把 mysqldump 风格 SQL 拆成可逐条执行的语句（字符状态机，正确处理引号/转义/注释）。
     * 支持：单引号字符串（\' 与 '' 转义）、双引号字符串、反引号标识符、-- 与 # 行注释、/* 块注释（含 /*! 条件注释整体跳过）。
     * 注意：本系统不导出存储过程/触发器/事件，故不处理 DELIMITER。
     */
    public static function splitSqlStatements(string $sql): array
    {
        $statements = [];
        $len = strlen($sql);
        $buf = '';
        $i = 0;
        while ($i < $len) {
            $ch = $sql[$i];
            $next = $i + 1 < $len ? $sql[$i + 1] : '';

            // 行注释 -- （MySQL 要求 -- 后至少一个空白，这里宽松处理）与 #
            if ($ch === '#' || ($ch === '-' && $next === '-')) {
                while ($i < $len && $sql[$i] !== "\n") {
                    $i++;
                }
                continue;
            }
            // 块注释 /* ... */（含 /*! 条件注释，整体跳过；连接后已 SET NAMES/外键）
            if ($ch === '/' && $next === '*') {
                $i += 2;
                while ($i < $len && !($sql[$i] === '*' && $i + 1 < $len && $sql[$i + 1] === '/')) {
                    $i++;
                }
                $i += 2;
                continue;
            }
            // 单引号字符串
            if ($ch === "'") {
                $buf .= $ch;
                $i++;
                while ($i < $len) {
                    $c = $sql[$i];
                    $buf .= $c;
                    if ($c === '\\' && $i + 1 < $len) {
                        $buf .= $sql[$i + 1];
                        $i += 2;
                        continue;
                    }
                    if ($c === "'") {
                        if ($i + 1 < $len && $sql[$i + 1] === "'") {
                            $buf .= "'";
                            $i += 2;
                            continue;
                        }
                        $i++;
                        break;
                    }
                    $i++;
                }
                continue;
            }
            // 双引号字符串（默认 sql_mode 下为字符串）
            if ($ch === '"') {
                $buf .= $ch;
                $i++;
                while ($i < $len) {
                    $c = $sql[$i];
                    $buf .= $c;
                    if ($c === '\\' && $i + 1 < $len) {
                        $buf .= $sql[$i + 1];
                        $i += 2;
                        continue;
                    }
                    if ($c === '"') {
                        if ($i + 1 < $len && $sql[$i + 1] === '"') {
                            $buf .= '"';
                            $i += 2;
                            continue;
                        }
                        $i++;
                        break;
                    }
                    $i++;
                }
                continue;
            }
            // 反引号标识符
            if ($ch === '`') {
                $buf .= $ch;
                $i++;
                while ($i < $len) {
                    $c = $sql[$i];
                    $buf .= $c;
                    if ($c === '`') {
                        if ($i + 1 < $len && $sql[$i + 1] === '`') {
                            $buf .= '`';
                            $i += 2;
                            continue;
                        }
                        $i++;
                        break;
                    }
                    $i++;
                }
                continue;
            }
            // 语句结束
            if ($ch === ';') {
                $stmt = trim($buf);
                if ($stmt !== '') {
                    $statements[] = $stmt;
                }
                $buf = '';
                $i++;
                continue;
            }
            $buf .= $ch;
            $i++;
        }
        $tail = trim($buf);
        if ($tail !== '') {
            $statements[] = $tail;
        }
        return $statements;
    }

    /** 枚举当前库全部用户表（SQLite 排除内部 sqlite_*；MySQL 查 information_schema） */
    public function tables(PDO $pdo): array
    {
        if ($this->driver === 'sqlite') {
            $rows = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")
                ->fetchAll(PDO::FETCH_COLUMN);
            return array_map('strval', $rows);
        }
        $db = (string)($this->cfg['mysql']['dbname'] ?? '');
        $st = $pdo->prepare("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME");
        $st->execute([$db]);
        return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    /** 各表行数（表名来自内部枚举，反引号包裹） */
    public function tableCounts(PDO $pdo): array
    {
        $out = [];
        foreach ($this->tables($pdo) as $t) {
            $out[$t] = (int)$pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
        }
        return $out;
    }

    /** 打开一个指向指定 db 文件的独立 PDO（SQLite） */
    private function openSqlite(string $dbPath): PDO
    {
        if (!is_file($dbPath)) {
            throw new RuntimeException("数据库文件不存在: $dbPath");
        }
        $pdo = new PDO('sqlite:' . $dbPath, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        return $pdo;
    }

    /** 确保备份目录存在并写入 Apache 禁访规则（Nginx 需等价配置，见脚本帮助/笔记） */
    private function ensureBackupDir(): void
    {
        if (!is_dir($this->backupDir)) {
            @mkdir($this->backupDir, 0755, true);
        }
        $ht = $this->backupDir . '/.htaccess';
        if (!is_file($ht)) {
            $body = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
                  . "<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n";
            @file_put_contents($ht, $body);
        }
    }

    /** 递归收集目录文件，返回 [abs, rel(zip 内 / 分隔), size, sha256] */
    private function collectFiles(string $baseDir, string $prefixRel): array
    {
        $out = [];
        if (!is_dir($baseDir)) {
            return $out;
        }
        $baseReal = rtrim(str_replace('\\', '/', $baseDir), '/');
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($baseDir, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $f) {
            if (!$f->isFile()) {
                continue;
            }
            $abs = $f->getPathname();
            $rel = str_replace('\\', '/', substr(str_replace('\\', '/', $abs), strlen($baseReal) + 1));
            $out[] = [
                'abs'    => $abs,
                'rel'    => $prefixRel . $rel,
                'size'   => (int)$f->getSize(),
                'sha256' => hash_file('sha256', $abs),
            ];
        }
        return $out;
    }

    /**
     * 创建备份快照。
     * @param array $opts db_only / include_uploads / include_data_files / note / keep
     */
    public function createBackup(array $opts = []): array
    {
        $dbOnly = !empty($opts['db_only']);
        $includeUploads = !$dbOnly && ($opts['include_uploads'] ?? true);
        $includeDataFiles = !$dbOnly && ($opts['include_data_files'] ?? true);
        $note = trim((string)($opts['note'] ?? ''));
        $keep = (int)($opts['keep'] ?? 0);

        $this->ensureBackupDir();

        if ($this->driver === 'mysql') {
            return $this->createMysqlBackup($opts);
        }
        if ($this->driver !== 'sqlite') {
            throw new RuntimeException("不支持的数据库驱动：{$this->driver}（仅 sqlite / mysql）。");
        }

        $srcDb = $this->sourceDbPath();
        $srcPdo = $this->openSqlite($srcDb);

        $ts = date('Ymd_His');
        $tag = $dbOnly ? 'snapshot_db_' : 'snapshot_';
        $zipPath = $this->backupDir . '/' . $tag . $ts . '.zip';
        if (is_file($zipPath)) {
            $zipPath = $this->backupDir . '/' . $tag . $ts . '_' . substr(bin2hex(random_bytes(2)), 0, 4) . '.zip';
        }

        // 1) 数据库一致性副本（VACUUM INTO 合并 WAL，目标必须不存在；路径转义单引号）
        $tmpDb = $this->backupDir . '/.tmp_' . $ts . '_' . bin2hex(random_bytes(3)) . '.db';
        if (is_file($tmpDb)) {
            @unlink($tmpDb);
        }
        $esc = str_replace("'", "''", $tmpDb);
        $srcPdo->exec("VACUUM INTO '$esc'");
        $dbEntryName = 'db/' . basename($srcDb);
        $dbSha = hash_file('sha256', $tmpDb);
        $dbSize = filesize($tmpDb);

        // 2) 收集 uploads / data_files
        $files = [];
        if ($includeUploads) {
            $files = array_merge($files, $this->collectFiles($this->siteRoot . '/public/uploads', 'uploads/'));
        }
        if ($includeDataFiles) {
            $contracts = $this->siteRoot . '/data/contracts';
            if (is_dir($contracts)) {
                $files = array_merge($files, $this->collectFiles($contracts, 'data_files/contracts/'));
            }
        }

        // 3) 表统计
        $counts = $this->tableCounts($srcPdo);
        $srcPdo = null;

        $upFiles = array_values(array_filter($files, fn($f) => $this->startsWith($f['rel'], 'uploads/')));
        $dfFiles = array_values(array_filter($files, fn($f) => $this->startsWith($f['rel'], 'data_files/')));

        // 4) manifest
        $manifest = [
            'format_version' => 1,
            'created_at'     => date('Y-m-d H:i:s'),
            'timezone'       => date_default_timezone_get(),
            'site_name'      => (string)($this->cfg['site']['name'] ?? ''),
            'driver'         => $this->driver,
            'db_file'        => $dbEntryName,
            'db_sha256'      => $dbSha,
            'db_size'        => $dbSize,
            'tables'         => $counts,
            'uploads'        => [
                'included'    => (bool)$includeUploads,
                'file_count'  => count($upFiles),
                'total_bytes' => array_sum(array_map(fn($f) => $f['size'], $upFiles)),
            ],
            'data_files'     => [
                'included'   => (bool)$includeDataFiles,
                'file_count' => count($dfFiles),
            ],
            'note'        => $note,
            'trigger'     => 'cli',
            'app_version' => defined('ADMIN_APP_VERSION') ? ADMIN_APP_VERSION : null,
        ];

        // 5) 写 zip（先加文件，最后写 manifest）
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpDb);
            throw new RuntimeException("无法创建备份包: $zipPath");
        }
        $zip->addFile($tmpDb, $dbEntryName);
        foreach ($files as $f) {
            $zip->addFile($f['abs'], $f['rel']);
        }
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $zip->close();

        // 6) 整包 SHA256 旁车
        $zipSha = hash_file('sha256', $zipPath);
        @file_put_contents($zipPath . '.sha256', $zipSha . '  ' . basename($zipPath) . "\n");

        // 7) 清理临时库
        if (is_file($tmpDb)) {
            @unlink($tmpDb);
        }

        // 8) 可选保留份数清理（仅 snapshot_*，pre_* 安全网包不自动删）
        $pruned = $keep > 0 ? $this->pruneBackups($keep) : [];

        return [
            'zip'         => $zipPath,
            'size'        => filesize($zipPath),
            'sha256'      => $zipSha,
            'manifest'    => $manifest,
            'file_count'  => count($files) + 2, // 数据文件 + 数据库条目 + manifest
            'pruned'      => $pruned,
        ];
    }

    /**
     * MySQL 备份：mysqldump 导出一致性 .sql，再复用 uploads/data_files 收集与 zip/manifest 打包。
     * 与 SQLite 版产物结构一致（manifest.driver=mysql，db/ 条目为 .sql），list/verify 通用。
     */
    private function createMysqlBackup(array $opts = []): array
    {
        $dbOnly = !empty($opts['db_only']);
        $includeUploads = !$dbOnly && ($opts['include_uploads'] ?? true);
        $includeDataFiles = !$dbOnly && ($opts['include_data_files'] ?? true);
        $note = trim((string)($opts['note'] ?? ''));
        $keep = (int)($opts['keep'] ?? 0);

        $this->ensureBackupDir();
        $m = $this->mysqlConfig();
        $pdo = $this->mysqlPdo();

        $ts = date('Ymd_His');
        $tag = $dbOnly ? 'snapshot_db_' : 'snapshot_';
        $zipPath = $this->backupDir . '/' . $tag . $ts . '.zip';
        if (is_file($zipPath)) {
            $zipPath = $this->backupDir . '/' . $tag . $ts . '_' . substr(bin2hex(random_bytes(2)), 0, 4) . '.zip';
        }

        // 1) mysqldump 一致性导出到临时 .sql
        $tmpSql = $this->backupDir . '/.tmp_' . $ts . '_' . bin2hex(random_bytes(3)) . '.sql';
        $this->dumpMysql($tmpSql);
        $dbEntryName = 'db/' . $m['dbname'] . '.sql';
        $dbSha = hash_file('sha256', $tmpSql);
        $dbSize = filesize($tmpSql);

        // 2) 收集 uploads / data_files（与 SQLite 版一致）
        $files = [];
        if ($includeUploads) {
            $files = array_merge($files, $this->collectFiles($this->siteRoot . '/public/uploads', 'uploads/'));
        }
        if ($includeDataFiles) {
            $contracts = $this->siteRoot . '/data/contracts';
            if (is_dir($contracts)) {
                $files = array_merge($files, $this->collectFiles($contracts, 'data_files/contracts/'));
            }
        }

        // 3) 表统计（MySQL information_schema 分支）
        $counts = $this->tableCounts($pdo);
        $pdo = null;

        $upFiles = array_values(array_filter($files, fn($f) => $this->startsWith($f['rel'], 'uploads/')));
        $dfFiles = array_values(array_filter($files, fn($f) => $this->startsWith($f['rel'], 'data_files/')));

        // 4) manifest
        $manifest = [
            'format_version' => 1,
            'created_at'     => date('Y-m-d H:i:s'),
            'timezone'       => date_default_timezone_get(),
            'site_name'      => (string)($this->cfg['site']['name'] ?? ''),
            'driver'         => 'mysql',
            'db_file'        => $dbEntryName,
            'db_sha256'      => $dbSha,
            'db_size'        => $dbSize,
            'tables'         => $counts,
            'mysql'          => [
                'host'   => $m['host'],
                'port'   => $m['port'],
                'dbname' => $m['dbname'],
                'user'   => $m['user'],
                'charset'=> $m['charset'],
                'dump'   => basename($this->mysqlDumpBin() ?: 'mysqldump'),
            ],
            'uploads'        => [
                'included'    => (bool)$includeUploads,
                'file_count'  => count($upFiles),
                'total_bytes' => array_sum(array_map(fn($f) => $f['size'], $upFiles)),
            ],
            'data_files'     => [
                'included'   => (bool)$includeDataFiles,
                'file_count' => count($dfFiles),
            ],
            'note'        => $note,
            'trigger'     => 'cli',
            'app_version' => defined('ADMIN_APP_VERSION') ? ADMIN_APP_VERSION : null,
        ];

        // 5) 写 zip（先加数据库条目，最后写 manifest）
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpSql);
            throw new RuntimeException("无法创建备份包: $zipPath");
        }
        $zip->addFile($tmpSql, $dbEntryName);
        foreach ($files as $f) {
            $zip->addFile($f['abs'], $f['rel']);
        }
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $zip->close();

        // 6) 整包 SHA256 旁车
        $zipSha = hash_file('sha256', $zipPath);
        @file_put_contents($zipPath . '.sha256', $zipSha . '  ' . basename($zipPath) . "\n");

        // 7) 清理临时 SQL
        if (is_file($tmpSql)) {
            @unlink($tmpSql);
        }

        // 8) 可选保留份数清理
        $pruned = $keep > 0 ? $this->pruneBackups($keep) : [];

        return [
            'zip'         => $zipPath,
            'size'        => filesize($zipPath),
            'sha256'      => $zipSha,
            'manifest'    => $manifest,
            'file_count'  => count($files) + 2,
            'pruned'      => $pruned,
        ];
    }

    /** 按修改时间保留最新 $keep 份 snapshot_*.zip（含旁车），返回被删文件名 */
    public function pruneBackups(int $keep): array
    {
        $zips = glob($this->backupDir . '/snapshot_*.zip') ?: [];
        usort($zips, fn($a, $b) => filemtime($b) <=> filemtime($a));
        $removed = [];
        foreach (array_slice($zips, $keep) as $z) {
            @unlink($z);
            if (is_file($z . '.sha256')) {
                @unlink($z . '.sha256');
            }
            $removed[] = basename($z);
        }
        return $removed;
    }

    /** 列出备份包（新→旧），读 manifest 摘要 */
    public function listBackups(): array
    {
        $zips = glob($this->backupDir . '/snapshot_*.zip') ?: [];
        usort($zips, fn($a, $b) => filemtime($b) <=> filemtime($a));
        $out = [];
        foreach ($zips as $z) {
            $row = [
                'file' => basename($z), 'path' => $z, 'size' => filesize($z),
                'mtime' => date('Y-m-d H:i:s', (int)filemtime($z)),
                'sha256' => null, 'created_at' => null, 'driver' => null,
                'note' => null, 'db_sha256' => null, 'file_count' => null,
            ];
            $shaFile = $z . '.sha256';
            if (is_file($shaFile)) {
                $c = trim((string)file_get_contents($shaFile));
                $row['sha256'] = explode(' ', $c)[0] ?? null;
            }
            $zip = new ZipArchive();
            if ($zip->open($z) === true) {
                $mj = $zip->getFromName('manifest.json');
                if ($mj !== false) {
                    $m = json_decode($mj, true);
                    if (is_array($m)) {
                        $row['created_at'] = $m['created_at'] ?? null;
                        $row['driver'] = $m['driver'] ?? null;
                        $row['note'] = $m['note'] ?? null;
                        $row['db_sha256'] = $m['db_sha256'] ?? null;
                        $row['file_count'] = (int)($m['uploads']['file_count'] ?? 0)
                            + (int)($m['data_files']['file_count'] ?? 0) + 2; // +db +manifest
                    }
                }
                $zip->close();
            }
            $out[] = $row;
        }
        return $out;
    }

    /** 校验备份包：zip 可开、manifest 完整、库条目 SHA256、整包旁车 */
    public function verifyBackup(string $zipPath): array
    {
        $errors = [];
        $manifest = null;
        if (!is_file($zipPath)) {
            return ['ok' => false, 'errors' => ["备份包不存在: $zipPath"], 'manifest' => null];
        }
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['ok' => false, 'errors' => ['无法打开 zip（可能损坏）'], 'manifest' => null];
        }
        $mj = $zip->getFromName('manifest.json');
        if ($mj === false) {
            $errors[] = '缺少 manifest.json';
        } else {
            $manifest = json_decode($mj, true);
            if (!is_array($manifest)) {
                $errors[] = 'manifest.json 解析失败';
            }
        }
        if (is_array($manifest)) {
            $dbEntry = (string)($manifest['db_file'] ?? '');
            if ($dbEntry === '') {
                $errors[] = 'manifest 缺少 db_file';
            } else {
                $content = $zip->getFromName($dbEntry);
                if ($content === false) {
                    $errors[] = "包内缺少数据库条目: $dbEntry";
                } else {
                    $actual = hash('sha256', $content);
                    $expect = (string)($manifest['db_sha256'] ?? '');
                    if ($expect !== '' && !hash_equals($expect, $actual)) {
                        $errors[] = '数据库 SHA256 与 manifest 不一致（包可能损坏/被篡改）';
                    }
                }
            }
        }
        $zip->close();

        if (is_file($zipPath . '.sha256')) {
            $expected = trim(explode(' ', trim((string)file_get_contents($zipPath . '.sha256')))[0]);
            $actual = hash_file('sha256', $zipPath);
            if ($expected !== '' && !hash_equals($expected, $actual)) {
                $errors[] = '整包 SHA256 旁车校验失败';
            }
        }
        return ['ok' => count($errors) === 0, 'errors' => $errors, 'manifest' => $manifest];
    }

    /** 规范化拼接目标路径并防 zip-slip；越界/绝对路径/.. 返回 null */
    private function safeJoin(string $baseDir, string $rel): ?string
    {
        $rel = str_replace('\\', '/', $rel);
        if ($rel === '' || $rel[0] === '/' || preg_match('#^[A-Za-z]:#', $rel)
            || preg_match('#(^|/)\.\.(/|$)#', $rel)) {
            return null;
        }
        $baseNorm = rtrim(str_replace('/', DIRECTORY_SEPARATOR, $baseDir), DIRECTORY_SEPARATOR);
        $parts = [];
        foreach (explode('/', $baseDir . '/' . $rel) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $seg;
        }
        $norm = implode(DIRECTORY_SEPARATOR, $parts);
        if ($norm !== $baseNorm && strpos($norm, $baseNorm . DIRECTORY_SEPARATOR) !== 0) {
            return null;
        }
        return $norm;
    }

    private function zipEntryToFile(ZipArchive $zip, int $index, string $dest): void
    {
        $content = $zip->getFromIndex($index);
        if ($content === false) {
            return;
        }
        $dir = dirname($dest);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        file_put_contents($dest, $content);
    }

    /** 递归清空目录内容但保留目录本身（仅用于已限定的 uploads/contracts） */
    private function emptyDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            if ($f->isDir()) {
                @rmdir($f->getPathname());
            } else {
                @unlink($f->getPathname());
            }
        }
    }

    private function appendLog(string $logPath, array $row): void
    {
        $dir = dirname($logPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        file_put_contents(
            $logPath,
            json_encode($row, JSON_UNESCAPED_UNICODE) . "\n",
            FILE_APPEND | LOCK_EX
        );
    }

    /**
     * 恢复备份到目标根（默认本站 siteRoot；测试可传 target_root 临时目录）。
     * opts: target_root / dry_run / mirror / no_prebackup
     */
    public function restoreBackup(string $zipPath, array $opts = []): array
    {
        $dryRun = !empty($opts['dry_run']);
        $mirror = !empty($opts['mirror']);
        $preBackup = empty($opts['no_prebackup']);
        $targetRoot = rtrim((string)($opts['target_root'] ?? $this->siteRoot), '/\\');
        $targetData = $targetRoot . '/data';
        $targetPublic = $targetRoot . '/public';
        $targetUploads = $targetPublic . '/uploads';

        $verify = $this->verifyBackup($zipPath);
        if (!$verify['ok']) {
            throw new RuntimeException('备份包校验失败：' . implode('；', $verify['errors']));
        }
        $m = $verify['manifest'];
        $pkgDriver = (string)($m['driver'] ?? 'sqlite');

        // 跨驱动恢复拦截：备份包格式与当前实例驱动必须一致，防止 MySQL 误覆盖 SQLite 文件或反向误导入
        if ($pkgDriver !== $this->driver) {
            throw new RuntimeException("备份包驱动为「{$pkgDriver}」，当前恢复驱动为「{$this->driver}」，不能跨数据库驱动恢复。请使用与备份一致的驱动（CLI 加 --driver={$pkgDriver}，或切换对应 config.local.php / DB_DRIVER）后重试。");
        }

        // MySQL 备份包走 PDO 导入恢复（SQLite 包继续走文件覆盖）
        if ($pkgDriver === 'mysql') {
            return $this->restoreMysqlBackup($zipPath, $m, $opts);
        }

        $dbBase = basename((string)($this->cfg['sqlite']['path'] ?? 'vgrxgj4me9.db'));
        $targetDb = $targetData . '/' . $dbBase;

        // 恢复前自动备份当前目标（安全网）；目标尚无库时跳过
        $preInfo = null;
        if ($preBackup && !$dryRun && is_file($targetDb)) {
            $pre = new self(['siteRoot' => $targetRoot, 'backupDir' => $targetData . '/backups']);
            $preInfo = $pre->createBackup(['note' => 'pre_restore 自动备份（恢复 ' . ($m['created_at'] ?? '') . '）']);
        }

        if ($dryRun) {
            return [
                'dry_run' => true, 'zip' => $zipPath, 'manifest' => $m,
                'target_db' => $targetDb, 'target_uploads' => $targetUploads,
                'mirror' => $mirror,
                'pre_backup' => $preInfo ? ['zip' => $preInfo['zip']] : null,
                'actions' => [
                    '备份包校验通过（manifest + 库 SHA256 + 整包旁车）',
                    '恢复数据库到 ' . $targetDb,
                    '解压 uploads 到 ' . $targetUploads . ($mirror ? '（镜像模式：先清空目标 uploads）' : '（合并覆盖，不删除多余文件）'),
                    '解压 data_files 到 ' . $targetData,
                ],
            ];
        }

        @mkdir($targetData, 0755, true);
        @mkdir($targetPublic, 0755, true);
        @mkdir($targetUploads, 0755, true);

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('无法打开备份包');
        }

        // 1) 库条目先落到临时文件并 integrity_check，通过后旧库留底再覆盖
        $dbEntry = (string)$m['db_file'];
        $dbContent = $zip->getFromName($dbEntry);
        if ($dbContent === false) {
            $zip->close();
            throw new RuntimeException('包内无数据库条目: ' . $dbEntry);
        }
        $dbTmp = $targetData . '/.restore_' . bin2hex(random_bytes(3)) . '.db';
        file_put_contents($dbTmp, $dbContent);
        $checkPdo = new PDO('sqlite:' . $dbTmp, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $integTmp = (string)$checkPdo->query('PRAGMA integrity_check')->fetchColumn();
        $checkPdo = null;
        if ($integTmp !== 'ok') {
            @unlink($dbTmp);
            $zip->close();
            throw new RuntimeException('备份数据库 integrity_check 失败: ' . $integTmp);
        }
        $bakDb = null;
        if (is_file($targetDb)) {
            $bakDb = $targetData . '/' . $dbBase . '.pre_restore_' . date('Ymd_His') . '.bak';
            @rename($targetDb, $bakDb);
        }
        if (!@rename($dbTmp, $targetDb)) {
            // Windows 偶发占用时回退复制
            @copy($dbTmp, $targetDb);
            @unlink($dbTmp);
        }

        // 2) 解压 uploads / data_files（逐条目安全拼接）
        if ($mirror && is_dir($targetUploads)) {
            $this->emptyDir($targetUploads);
        }
        $restored = ['uploads' => 0, 'data_files' => 0];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string)$zip->getNameIndex($i);
            if ($name === '' || substr($name, -1) === '/') {
                continue;
            }
            if ($this->startsWith($name, 'uploads/')) {
                $dest = $this->safeJoin($targetPublic, $name);
                if ($dest === null) {
                    continue;
                }
                $this->zipEntryToFile($zip, $i, $dest);
                $restored['uploads']++;
            } elseif ($this->startsWith($name, 'data_files/')) {
                $rel = substr($name, strlen('data_files/'));
                if ($rel === '') {
                    continue;
                }
                $dest = $this->safeJoin($targetData, $rel);
                if ($dest === null) {
                    continue;
                }
                $this->zipEntryToFile($zip, $i, $dest);
                $restored['data_files']++;
            }
        }
        $zip->close();

        // 3) 用独立连接校验还原后的目标库
        $pdo = $this->openSqlite($targetDb);
        $integ = (string)$pdo->query('PRAGMA integrity_check')->fetchColumn();
        $counts = $this->tableCounts($pdo);
        $countMismatch = [];
        foreach (($m['tables'] ?? []) as $t => $c) {
            if (!isset($counts[$t]) || $counts[$t] !== (int)$c) {
                $countMismatch[$t] = ['backup' => (int)$c, 'restored' => $counts[$t] ?? null];
            }
        }
        $pdo = null;

        $this->appendLog($targetData . '/backups/restore_log.jsonl', [
            'time' => date('Y-m-d H:i:s'), 'zip' => basename($zipPath), 'target' => $targetRoot,
            'pre_backup' => $preInfo['zip'] ?? null, 'bak_db' => $bakDb ? basename($bakDb) : null,
            'restored' => $restored, 'integrity' => $integ,
            'count_mismatch' => $countMismatch, 'mirror' => $mirror,
        ]);

        return [
            'ok' => true, 'target_db' => $targetDb, 'bak_db' => $bakDb,
            'restored' => $restored, 'integrity' => $integ,
            'count_mismatch' => $countMismatch, 'pre_backup' => $preInfo['zip'] ?? null,
        ];
    }

    /**
     * MySQL 恢复：把备份包内 .sql 经 PDO 导入当前配置库（恢复前自动 mysqldump 安全网），
     * 并解压 uploads/data_files；恢复后按 manifest 比对各表行数。
     * 注意：MySQL 恢复是覆盖当前库同名表（mysqldump 含 DROP/CREATE TABLE），不是文件覆盖。
     */
    private function restoreMysqlBackup(string $zipPath, array $m, array $opts): array
    {
        $dryRun = !empty($opts['dry_run']);
        $mirror = !empty($opts['mirror']);
        $preBackup = empty($opts['no_prebackup']);
        $targetRoot = rtrim((string)($opts['target_root'] ?? $this->siteRoot), '/\\');
        $targetData = $targetRoot . '/data';
        $targetPublic = $targetRoot . '/public';
        $targetUploads = $targetPublic . '/uploads';
        $mCfg = $this->mysqlConfig();
        $targetDsn = "mysql:host={$mCfg['host']};port={$mCfg['port']};dbname={$mCfg['dbname']}";

        if ($dryRun) {
            return [
                'dry_run' => true, 'zip' => $zipPath, 'manifest' => $m, 'driver' => 'mysql',
                'target_db' => $targetDsn, 'target_uploads' => $targetUploads, 'mirror' => $mirror,
                'pre_backup' => null,
                'actions' => [
                    '备份包校验通过（manifest + 库 SHA256 + 整包旁车）',
                    '恢复前自动 mysqldump 当前库到 data/backups（pre_restore，失败即中止）',
                    '导入 ' . ($m['db_file'] ?? 'db/*.sql') . ' 到 ' . $mCfg['dbname'] . '（SET FOREIGN_KEY_CHECKS=0，逐条执行）',
                    '解压 uploads 到 ' . $targetUploads . ($mirror ? '（镜像模式：先清空目标 uploads）' : '（合并覆盖，不删除多余文件）'),
                    '解压 data_files 到 ' . $targetData,
                    '恢复后按 manifest 比对各表行数',
                ],
            ];
        }

        @mkdir($targetData, 0755, true);
        @mkdir($targetPublic, 0755, true);
        @mkdir($targetUploads, 0755, true);

        // 1) 恢复前自动备份当前 MySQL 库（安全网，db_only 快速快照）
        $preInfo = null;
        if ($preBackup) {
            $pre = $this->createMysqlBackup(['note' => 'pre_restore 自动备份（恢复 ' . ($m['created_at'] ?? '') . '）', 'db_only' => true]);
            $preInfo = ['zip' => $pre['zip']];
        }

        // 2) 取出包内 .sql 到临时文件
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('无法打开备份包');
        }
        $dbEntry = (string)($m['db_file'] ?? '');
        $sqlContent = $zip->getFromName($dbEntry);
        if ($sqlContent === false) {
            $zip->close();
            throw new RuntimeException('包内无数据库条目: ' . $dbEntry);
        }
        $sqlTmp = $targetData . '/.restore_' . bin2hex(random_bytes(3)) . '.sql';
        file_put_contents($sqlTmp, $sqlContent);

        // 3) PDO 导入（关外键检查，逐条执行；遇错即停，可用 pre_restore 包回滚）
        $pdo = $this->mysqlPdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $statements = self::splitSqlStatements($sqlContent);
        $imported = 0;
        try {
            foreach ($statements as $stmt) {
                $pdo->exec($stmt);
                $imported++;
            }
        } catch (Throwable $e) {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            @unlink($sqlTmp);
            $zip->close();
            throw new RuntimeException('MySQL 导入在第 ' . ($imported + 1) . ' 条语句失败：' . $e->getMessage()
                . '；可使用恢复前备份 ' . ($preInfo['zip'] ?? '（无）') . ' 回滚。');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        // 4) 解压 uploads / data_files（逐条目安全拼接，与 SQLite 版一致）
        if ($mirror && is_dir($targetUploads)) {
            $this->emptyDir($targetUploads);
        }
        $restored = ['uploads' => 0, 'data_files' => 0];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string)$zip->getNameIndex($i);
            if ($name === '' || substr($name, -1) === '/') {
                continue;
            }
            if ($this->startsWith($name, 'uploads/')) {
                $dest = $this->safeJoin($targetPublic, $name);
                if ($dest === null) {
                    continue;
                }
                $this->zipEntryToFile($zip, $i, $dest);
                $restored['uploads']++;
            } elseif ($this->startsWith($name, 'data_files/')) {
                $rel = substr($name, strlen('data_files/'));
                if ($rel === '') {
                    continue;
                }
                $dest = $this->safeJoin($targetData, $rel);
                if ($dest === null) {
                    continue;
                }
                $this->zipEntryToFile($zip, $i, $dest);
                $restored['data_files']++;
            }
        }
        $zip->close();
        @unlink($sqlTmp);

        // 5) 恢复后行数校验
        $counts = $this->tableCounts($pdo);
        $countMismatch = [];
        foreach (($m['tables'] ?? []) as $t => $c) {
            if (!isset($counts[$t]) || $counts[$t] !== (int)$c) {
                $countMismatch[$t] = ['backup' => (int)$c, 'restored' => $counts[$t] ?? null];
            }
        }
        $pdo = null;

        $this->appendLog($targetData . '/backups/restore_log.jsonl', [
            'time' => date('Y-m-d H:i:s'), 'driver' => 'mysql', 'zip' => basename($zipPath), 'target' => $targetRoot,
            'pre_backup' => $preInfo['zip'] ?? null, 'imported_statements' => $imported,
            'restored' => $restored, 'count_mismatch' => $countMismatch, 'mirror' => $mirror,
        ]);

        return [
            'ok' => true, 'driver' => 'mysql', 'target_db' => $targetDsn,
            'imported_statements' => $imported, 'restored' => $restored,
            'count_mismatch' => $countMismatch, 'pre_backup' => $preInfo['zip'] ?? null,
        ];
    }

    /** 重置后重建的 uploads 子目录（标准目录 ∪ 当前实际目录） */
    private function uploadDirsToRebuild(): array
    {
        $cur = [];
        $up = $this->siteRoot . '/public/uploads';
        if (is_dir($up)) {
            foreach (glob($up . '/*', GLOB_ONLYDIR) ?: [] as $d) {
                $cur[] = basename($d);
            }
        }
        return array_values(array_unique(array_merge(self::UPLOAD_STD_DIRS, $cur)));
    }

    /**
     * 一键清除（出厂重置）。
     * 必须 confirm=RESET 且未显式 dry_run 才真正执行；否则只返回 dry-run 报告。
     * 固定保留 sys_admin / section / admin_menu；sys_setting 仅删 site_* 展示键。
     * opts: confirm / dry_run / no_prebackup / keep_uploads
     */
    public function resetSite(array $opts = []): array
    {
        $confirm = (string)($opts['confirm'] ?? '');
        $execute = ($confirm === 'RESET') && empty($opts['dry_run']);
        $preBackup = empty($opts['no_prebackup']);
        $keepUploads = !empty($opts['keep_uploads']);
        $resetSettings = $opts['reset_settings'] ?? true;

        if ($this->driver === 'mysql') {
            return $this->resetMysqlSite($opts);
        }

        $srcDb = $this->sourceDbPath();
        $pdo = $this->openSqlite($srcDb);
        $allTables = $this->tables($pdo);
        $counts = $this->tableCounts($pdo);

        $clearTables = [];
        foreach ($allTables as $t) {
            if (in_array($t, self::KEEP_TABLES, true) || $t === 'sys_setting') {
                continue;
            }
            $clearTables[$t] = $counts[$t] ?? 0;
        }

        // uploads / contracts 体量
        $upDir = $this->siteRoot . '/public/uploads';
        $upFiles = is_dir($upDir) ? $this->collectFiles($upDir, '') : [];
        $upBytes = array_sum(array_map(fn($f) => $f['size'], $upFiles));
        $ctDir = $this->siteRoot . '/data/contracts';
        $ctFiles = is_dir($ctDir) ? $this->collectFiles($ctDir, '') : [];

        $siteSettingCount = 0;
        if ($resetSettings) {
            $st = $pdo->prepare("SELECT COUNT(*) FROM sys_setting WHERE k LIKE 'site_%'");
            $st->execute();
            $siteSettingCount = (int)$st->fetchColumn();
        }

        $report = [
            'dry_run' => !$execute,
            'will_clear_tables' => $clearTables,
            'keep_tables' => self::KEEP_TABLES,
            'sys_setting' => $resetSettings ? "删除 site_* 展示键 {$siteSettingCount} 条（其余设置保留）" : '保留全部设置',
            'will_delete_uploads' => $keepUploads ? '保留 uploads（--keep-uploads）' : ['files' => count($upFiles), 'bytes' => $upBytes],
            'will_clear_contracts' => ['files' => count($ctFiles)],
            'rebuild_upload_dirs' => $keepUploads ? [] : $this->uploadDirsToRebuild(),
            'keep' => ['public/images 框架图', 'public/.emergency 钥匙（若部署者已放置）', 'app/config.php', '代码', 'data/backups 备份包'],
            'pre_backup' => $execute
                ? ($preBackup ? '执行前自动创建 pre_reset_* 备份（失败即中止）' : '已指定 --no-prebackup，不自动备份（危险）')
                : '正式执行时默认先自动创建 pre_reset_* 备份（失败即中止）；本演练不写数据',
        ];

        if (!$execute) {
            $pdo = null;
            return $report;
        }

        // 1) 强制前置备份（安全网）
        $preInfo = null;
        if ($preBackup) {
            $preInfo = $this->createBackup(['note' => 'pre_reset 自动备份（一键清除前）']);
        }

        // 2) 清业务表（关外键检查，逐表 DELETE；重置自增序列）
        $pdo->exec('PRAGMA foreign_keys = OFF');
        foreach (array_keys($clearTables) as $t) {
            $pdo->exec("DELETE FROM `$t`");
        }
        if (in_array('sqlite_sequence', $this->tables($pdo), true)) {
            $pdo->exec('DELETE FROM sqlite_sequence');
        }
        $pdo->exec('PRAGMA foreign_keys = ON');

        // 3) 站点展示键回到 config 默认
        if ($resetSettings) {
            $pdo->exec("DELETE FROM sys_setting WHERE k LIKE 'site_%'");
        }

        // 4) 清 uploads 并重建白名单目录
        if (!$keepUploads) {
            $this->emptyDir($upDir);
            foreach ($this->uploadDirsToRebuild() as $d) {
                @mkdir($upDir . '/' . $d, 0755, true);
            }
        }

        // 5) 清合同 PDF（保留 contracts 目录）
        $this->emptyDir($ctDir);

        // 6) 校验
        $integ = (string)$pdo->query('PRAGMA integrity_check')->fetchColumn();
        $after = $this->tableCounts($pdo);
        $nonZero = [];
        foreach (array_keys($clearTables) as $t) {
            if (($after[$t] ?? 0) !== 0) {
                $nonZero[$t] = $after[$t];
            }
        }
        $pdo = null;

        $this->appendLog($this->siteRoot . '/data/backups/reset_log.jsonl', [
            'time' => date('Y-m-d H:i:s'), 'pre_backup' => $preInfo['zip'] ?? null,
            'cleared_tables' => array_keys($clearTables), 'keep_uploads' => $keepUploads,
            'integrity' => $integ, 'non_zero' => $nonZero,
        ]);

        $report['dry_run'] = false;
        $report['pre_backup_zip'] = $preInfo['zip'] ?? null;
        $report['integrity'] = $integ;
        $report['non_zero_tables'] = $nonZero;
        return $report;
    }

    /**
     * MySQL 一键清除（出厂重置）。与 SQLite 版语义一致：
     * 固定保留 sys_admin / section / admin_menu；sys_setting 仅删 site_* 展示键；
     * 清业务表（SET FOREIGN_KEY_CHECKS=0 + DELETE + ALTER AUTO_INCREMENT=1），uploads/contracts 走文件系统清理。
     * 注意：uploads/contracts 是文件系统操作，与驱动无关，正式执行会清空本站 public/uploads（务必先备份）。
     */
    private function resetMysqlSite(array $opts = []): array
    {
        $confirm = (string)($opts['confirm'] ?? '');
        $execute = ($confirm === 'RESET') && empty($opts['dry_run']);
        $preBackup = empty($opts['no_prebackup']);
        $keepUploads = !empty($opts['keep_uploads']);
        $resetSettings = $opts['reset_settings'] ?? true;

        $pdo = $this->mysqlPdo();
        $allTables = $this->tables($pdo);
        $counts = $this->tableCounts($pdo);

        $clearTables = [];
        foreach ($allTables as $t) {
            if (in_array($t, self::KEEP_TABLES, true) || $t === 'sys_setting') {
                continue;
            }
            $clearTables[$t] = $counts[$t] ?? 0;
        }

        $upDir = $this->siteRoot . '/public/uploads';
        $upFiles = is_dir($upDir) ? $this->collectFiles($upDir, '') : [];
        $upBytes = array_sum(array_map(fn($f) => $f['size'], $upFiles));
        $ctDir = $this->siteRoot . '/data/contracts';
        $ctFiles = is_dir($ctDir) ? $this->collectFiles($ctDir, '') : [];

        $siteSettingCount = 0;
        if ($resetSettings) {
            $st = $pdo->prepare("SELECT COUNT(*) FROM sys_setting WHERE k LIKE 'site_%'");
            $st->execute();
            $siteSettingCount = (int)$st->fetchColumn();
        }

        $report = [
            'driver' => 'mysql',
            'dry_run' => !$execute,
            'will_clear_tables' => $clearTables,
            'keep_tables' => self::KEEP_TABLES,
            'sys_setting' => $resetSettings ? "删除 site_* 展示键 {$siteSettingCount} 条（其余设置保留）" : '保留全部设置',
            'will_delete_uploads' => $keepUploads ? '保留 uploads（--keep-uploads）' : ['files' => count($upFiles), 'bytes' => $upBytes],
            'will_clear_contracts' => ['files' => count($ctFiles)],
            'rebuild_upload_dirs' => $keepUploads ? [] : $this->uploadDirsToRebuild(),
            'keep' => ['public/images 框架图', 'public/.emergency 钥匙（若部署者已放置）', 'app/config.php', '代码', 'data/backups 备份包'],
            'pre_backup' => $execute
                ? ($preBackup ? '执行前自动创建 pre_reset_* 备份（失败即中止）' : '已指定 --no-prebackup，不自动备份（危险）')
                : '正式执行时默认先自动创建 pre_reset_* 备份（失败即中止）；本演练不写数据',
        ];

        if (!$execute) {
            $pdo = null;
            return $report;
        }

        // 1) 强制前置备份（安全网，db_only）
        $preInfo = null;
        if ($preBackup) {
            $preInfo = $this->createMysqlBackup(['note' => 'pre_reset 自动备份（一键清除前）', 'db_only' => true]);
        }

        // 2) 清业务表（关外键检查，逐表 DELETE 并重置自增）
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach (array_keys($clearTables) as $t) {
            $pdo->exec("DELETE FROM `$t`");
            try {
                $pdo->exec("ALTER TABLE `$t` AUTO_INCREMENT=1");
            } catch (Throwable $e) {
                // 无自增列或权限不足时忽略，不影响清表
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        // 3) 站点展示键回到 config 默认
        if ($resetSettings) {
            $pdo->exec("DELETE FROM sys_setting WHERE k LIKE 'site_%'");
        }

        // 4) 清 uploads 并重建白名单目录
        if (!$keepUploads) {
            $this->emptyDir($upDir);
            foreach ($this->uploadDirsToRebuild() as $d) {
                @mkdir($upDir . '/' . $d, 0755, true);
            }
        }

        // 5) 清合同 PDF（保留 contracts 目录）
        $this->emptyDir($ctDir);

        // 6) 校验：业务表应归零（MySQL 无 PRAGMA integrity_check，以行数为准）
        $after = $this->tableCounts($pdo);
        $nonZero = [];
        foreach (array_keys($clearTables) as $t) {
            if (($after[$t] ?? 0) !== 0) {
                $nonZero[$t] = $after[$t];
            }
        }
        $pdo = null;

        $this->appendLog($this->siteRoot . '/data/backups/reset_log.jsonl', [
            'time' => date('Y-m-d H:i:s'), 'driver' => 'mysql', 'pre_backup' => $preInfo['zip'] ?? null,
            'cleared_tables' => array_keys($clearTables), 'keep_uploads' => $keepUploads,
            'non_zero' => $nonZero,
        ]);

        $report['dry_run'] = false;
        $report['pre_backup_zip'] = $preInfo['zip'] ?? null;
        $report['integrity'] = 'ok（MySQL 以业务表行数归零为准，无 PRAGMA integrity_check）';
        $report['non_zero_tables'] = $nonZero;
        return $report;
    }
}
