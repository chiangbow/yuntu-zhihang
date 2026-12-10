<?php
// 图片使用流水（image_usage_log）：一条记录 = 一张图在本站一个位置的一次使用。
// 同一张图用于多处则多行（侵权通知时可按 Pixabay ID / 作者 / 原始页面 / SHA256 / 本地路径全局反查“在哪用、干什么用”）。
// 覆盖线路封面、首页导航弹层（仿携程导航栏）、Banner、推荐、新闻、关于等全部图片用途；
// source_type 区分来源（pixabay 自动下载 / upload 后台人工上传 / manual 手工登记 / other 其他），Pixabay 字段对人工上传可空。
// 同图再次使用时复用已下载文件（file_reused=1、source_usage_id 指向首条），但每次使用仍新增一条流水。
class ImageUsageLog
{
    const USAGE_TYPES = [
        'tour_cover'   => '线路封面',
        'tour_gallery' => '线路相册',
        'nav_flyout'   => '首页导航弹层',
        'banner_top'       => '顶部 Banner',
        'banner_home'      => '首页 Banner(旧)',
        'banner_hero'      => '首页五宫格小图',
        'recommend'    => '推荐位',
        'news'         => '新闻配图',
        'about'        => '公司介绍',
        'other'        => '其他',
    ];

    const SOURCE_TYPES = [
        'pixabay' => 'Pixabay 自动下载',
        'upload'  => '后台人工上传',
        'manual'  => '手工登记',
        'other'   => '其他来源',
    ];

    const STATUS = [
        'adopted' => '已采用',
        'reused'  => '复用文件',
        'removed' => '已移除',
    ];

    public static function ensureTable(): void
    {
        if (DB::isMysql()) {
            return; // MySQL 表结构由 app/core/schema_mysql.sql 统一创建，跳过 SQLite 方言 DDL
        }
        DB::pdo()->exec("CREATE TABLE IF NOT EXISTS image_usage_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            created_at TEXT,
            updated_at TEXT,
            source_type TEXT DEFAULT 'other',
            pixabay_id TEXT DEFAULT '',
            author TEXT DEFAULT '',
            author_id TEXT DEFAULT '',
            page_url TEXT DEFAULT '',
            image_url TEXT DEFAULT '',
            tags TEXT DEFAULT '',
            license TEXT DEFAULT '',
            local_path TEXT DEFAULT '',
            file_name TEXT DEFAULT '',
            file_dir TEXT DEFAULT '',
            local_url TEXT DEFAULT '',
            file_size INTEGER DEFAULT 0,
            mime_type TEXT DEFAULT '',
            file_hash TEXT DEFAULT '',
            file_reused INTEGER DEFAULT 0,
            source_usage_id INTEGER DEFAULT 0,
            downloaded_at TEXT DEFAULT '',
            download_ip TEXT DEFAULT '',
            usage_type TEXT DEFAULT '',
            position_desc TEXT DEFAULT '',
            target_type TEXT DEFAULT '',
            target_id TEXT DEFAULT '',
            target_title TEXT DEFAULT '',
            target_url TEXT DEFAULT '',
            admin_edit_url TEXT DEFAULT '',
            used_at TEXT DEFAULT '',
            is_active INTEGER DEFAULT 1,
            admin_code TEXT DEFAULT '',
            admin_name TEXT DEFAULT '',
            trigger_source TEXT DEFAULT '',
            status TEXT DEFAULT 'adopted',
            remark TEXT DEFAULT ''
        )");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_iul_pixabay_id ON image_usage_log(pixabay_id)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_iul_page_url ON image_usage_log(page_url)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_iul_author ON image_usage_log(author)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_iul_file_hash ON image_usage_log(file_hash)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_iul_local_path ON image_usage_log(local_path)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_iul_target ON image_usage_log(target_type, target_id)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_iul_usage ON image_usage_log(usage_type)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_iul_used_at ON image_usage_log(used_at)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_iul_active ON image_usage_log(is_active)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_iul_download_ip ON image_usage_log(download_ip)");
    }

    // 站点 public 根目录（模型位于 app/models/，向上两级到站点根，再进 public）
    public static function publicRoot(): string
    {
        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public';
    }

    // 相对 public 的路径 -> 物理绝对路径（兼容 / 前缀与误带 public/ 前缀）
    public static function physicalPath(string $rel): string
    {
        $rel = trim(str_replace('\\', '/', $rel));
        if ($rel === '') return '';
        $rel = ltrim($rel, '/');
        if (stripos($rel, 'public/') === 0) {
            $rel = substr($rel, 7);
        }
        return self::publicRoot() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    }

    public static function fileExists(string $rel): bool
    {
        $abs = self::physicalPath($rel);
        return $abs !== '' && is_file($abs);
    }

    // 计算本地文件元数据：size / mime / sha256；文件不存在返回空数组
    public static function fileMeta(string $rel): array
    {
        $abs = self::physicalPath($rel);
        if ($abs === '' || !is_file($abs)) return [];
        $size = (int)filesize($abs);
        $mime = '';
        try {
            $finfo = new Finfo(FILEINFO_MIME_TYPE);
            $mime = (string)$finfo->file($abs);
        } catch (\Throwable $e) {
            $mime = '';
        }
        $hash = (string)hash_file('sha256', $abs);
        return ['size' => $size, 'mime' => $mime, 'hash' => $hash];
    }

    // 写入一条使用流水；返回新记录 ID。任何异常由调用方静默（不阻断线路保存 / 上传）。
    public static function add(array $d): int
    {
        self::ensureTable();

        $localPath = trim(str_replace('\\', '/', (string)($d['local_path'] ?? '')));
        $localPath = ltrim($localPath, '/');
        if (stripos($localPath, 'public/') === 0) {
            $localPath = substr($localPath, 7);
        }
        $fileName = trim((string)($d['file_name'] ?? ''));
        if ($fileName === '' && $localPath !== '') {
            $fileName = basename($localPath);
        }
        $fileDir = trim((string)($d['file_dir'] ?? ''));
        if ($fileDir === '' && $localPath !== '') {
            $fileDir = str_replace('\\', '/', dirname($localPath));
            if ($fileDir === '.') $fileDir = '';
        }
        $localUrl = trim((string)($d['local_url'] ?? ''));
        if ($localUrl === '' && $localPath !== '') {
            $localUrl = '/' . $localPath;
        }

        $meta = self::fileMeta($localPath);
        $fileSize = (int)($d['file_size'] ?? 0);
        if ($fileSize <= 0 && !empty($meta['size'])) $fileSize = (int)$meta['size'];
        $mime = trim((string)($d['mime_type'] ?? ''));
        if ($mime === '' && !empty($meta['mime'])) $mime = (string)$meta['mime'];
        $fileHash = trim((string)($d['file_hash'] ?? ''));
        if ($fileHash === '' && !empty($meta['hash'])) $fileHash = (string)$meta['hash'];

        $adminCode = trim((string)($d['admin_code'] ?? ''));
        $adminName = trim((string)($d['admin_name'] ?? ''));
        if ($adminCode === '' && class_exists('Auth') && Auth::check()) {
            $u = Auth::user();
            $adminCode = (string)($u['code'] ?? '');
            $adminName = (string)($u['name'] ?? '');
        }

        $now = date('Y-m-d H:i:s');
        $downloadedAt = trim((string)($d['downloaded_at'] ?? ''));
        if ($downloadedAt === '') $downloadedAt = $now;
        $usedAt = trim((string)($d['used_at'] ?? ''));
        if ($usedAt === '') $usedAt = $now;
        $downloadIp = trim((string)($d['download_ip'] ?? ($_SERVER['REMOTE_ADDR'] ?? '')));

        $placeholders = implode(',', array_fill(0, 35, '?'));
        $st = DB::pdo()->prepare("INSERT INTO image_usage_log
            (created_at,updated_at,source_type,pixabay_id,author,author_id,page_url,image_url,tags,license,
             local_path,file_name,file_dir,local_url,file_size,mime_type,file_hash,file_reused,source_usage_id,downloaded_at,download_ip,
             usage_type,position_desc,target_type,target_id,target_title,target_url,admin_edit_url,used_at,is_active,
             admin_code,admin_name,trigger_source,status,remark)
            VALUES ($placeholders)");
        $st->execute([
            $now, $now,
            (string)($d['source_type'] ?? 'other'),
            mb_substr(trim((string)($d['pixabay_id'] ?? '')), 0, 64),
            mb_substr(trim((string)($d['author'] ?? '')), 0, 120),
            mb_substr(trim((string)($d['author_id'] ?? '')), 0, 64),
            mb_substr(trim((string)($d['page_url'] ?? '')), 0, 500),
            mb_substr(trim((string)($d['image_url'] ?? '')), 0, 500),
            mb_substr(trim((string)($d['tags'] ?? '')), 0, 500),
            mb_substr(trim((string)($d['license'] ?? '')), 0, 120),
            mb_substr($localPath, 0, 500),
            mb_substr($fileName, 0, 200),
            mb_substr($fileDir, 0, 300),
            mb_substr($localUrl, 0, 500),
            $fileSize,
            mb_substr($mime, 0, 60),
            mb_substr($fileHash, 0, 128),
            !empty($d['file_reused']) ? 1 : 0,
            (int)($d['source_usage_id'] ?? 0),
            $downloadedAt,
            mb_substr($downloadIp, 0, 64),
            mb_substr(trim((string)($d['usage_type'] ?? '')), 0, 40),
            mb_substr(trim((string)($d['position_desc'] ?? '')), 0, 200),
            mb_substr(trim((string)($d['target_type'] ?? '')), 0, 40),
            mb_substr(trim((string)($d['target_id'] ?? '')), 0, 64),
            mb_substr(trim((string)($d['target_title'] ?? '')), 0, 200),
            mb_substr(trim((string)($d['target_url'] ?? '')), 0, 500),
            mb_substr(trim((string)($d['admin_edit_url'] ?? '')), 0, 500),
            $usedAt,
            isset($d['is_active']) ? ((int)$d['is_active'] ? 1 : 0) : 1,
            mb_substr($adminCode, 0, 64),
            mb_substr($adminName, 0, 120),
            mb_substr(trim((string)($d['trigger_source'] ?? '')), 0, 40),
            mb_substr(trim((string)($d['status'] ?? 'adopted')), 0, 20),
            mb_substr(trim((string)($d['remark'] ?? '')), 0, 1000),
        ]);
        return (int)DB::pdo()->lastInsertId();
    }

    // 同 Pixabay ID 且本地文件仍存在的最早一条流水（用于复用已下载文件，避免重复下载）；无则 null
    public static function findReusableByPixabayId(string $pixabayId): ?array
    {
        $pid = trim($pixabayId);
        if ($pid === '') return null;
        self::ensureTable();
        $st = DB::pdo()->prepare("SELECT * FROM image_usage_log WHERE pixabay_id = ? AND local_path <> '' ORDER BY id ASC LIMIT 20");
        $st->execute([$pid]);
        foreach ($st->fetchAll() as $row) {
            if (self::fileExists((string)($row['local_path'] ?? ''))) {
                return $row;
            }
        }
        return null;
    }

    // 同 SHA256 且文件存在的最早一条（备用复用：同文件不同来源 ID）
    public static function findReusableByHash(string $hash): ?array
    {
        $hash = trim($hash);
        if ($hash === '') return null;
        self::ensureTable();
        $st = DB::pdo()->prepare("SELECT * FROM image_usage_log WHERE file_hash = ? AND local_path <> '' ORDER BY id ASC LIMIT 20");
        $st->execute([$hash]);
        foreach ($st->fetchAll() as $row) {
            if (self::fileExists((string)($row['local_path'] ?? ''))) {
                return $row;
            }
        }
        return null;
    }

    // 后台筛选条件 -> [WHERE SQL(不含 WHERE 关键字), 参数数组]
    private static function buildWhere(array $f): array
    {
        $where = [];
        $p = [];

        $kw = trim((string)($f['kw'] ?? ''));
        if ($kw !== '') {
            $like = '%' . $kw . '%';
            $where[] = "(pixabay_id LIKE ? OR author LIKE ? OR author_id LIKE ? OR page_url LIKE ? OR image_url LIKE ? OR tags LIKE ? OR local_path LIKE ? OR file_name LIKE ? OR file_hash LIKE ? OR target_title LIKE ? OR position_desc LIKE ? OR remark LIKE ?)";
            for ($i = 0; $i < 12; $i++) { $p[] = $like; }
        }
        $eq = function (string $col, string $key) use (&$where, &$p, $f) {
            $v = trim((string)($f[$key] ?? ''));
            if ($v !== '') { $where[] = "$col = ?"; $p[] = $v; }
        };
        $likeCol = function (string $col, string $key) use (&$where, &$p, $f) {
            $v = trim((string)($f[$key] ?? ''));
            if ($v !== '') { $where[] = "$col LIKE ?"; $p[] = '%' . $v . '%'; }
        };

        $eq('pixabay_id', 'pixabay_id');
        $likeCol('author', 'author');
        $likeCol('page_url', 'page_url');
        $likeCol('local_path', 'local_path');
        $eq('file_hash', 'file_hash');
        $eq('download_ip', 'download_ip');
        $eq('usage_type', 'usage_type');
        $eq('source_type', 'source_type');
        $eq('target_type', 'target_type');
        $eq('target_id', 'target_id');
        $eq('status', 'status');
        if (trim((string)($f['is_active'] ?? '')) !== '') {
            $where[] = "is_active = ?";
            $p[] = (int)$f['is_active'];
        }

        $dateFrom = trim((string)($f['date_from'] ?? ''));
        if ($dateFrom !== '') {
            $where[] = "used_at >= ?";
            $p[] = $dateFrom . ' 00:00:00';
        }
        $dateTo = trim((string)($f['date_to'] ?? ''));
        if ($dateTo !== '') {
            $where[] = "used_at <= ?";
            $p[] = $dateTo . ' 23:59:59';
        }

        return [implode(' AND ', $where), $p];
    }

    public static function adminCount(array $f): int
    {
        self::ensureTable();
        [$where, $p] = self::buildWhere($f);
        $sql = "SELECT COUNT(*) FROM image_usage_log" . ($where !== '' ? " WHERE $where" : '');
        $st = DB::pdo()->prepare($sql);
        $st->execute($p);
        return (int)$st->fetchColumn();
    }

    public static function adminList(array $f, int $page = 1, int $perPage = 20): array
    {
        self::ensureTable();
        $perPage = max(5, min(200, $perPage));
        $total = self::adminCount($f);
        $pages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($page, $pages));
        $offset = ($page - 1) * $perPage;

        [$where, $p] = self::buildWhere($f);
        $sql = "SELECT * FROM image_usage_log" . ($where !== '' ? " WHERE $where" : '') . " ORDER BY id DESC LIMIT $perPage OFFSET $offset";
        $st = DB::pdo()->prepare($sql);
        $st->execute($p);
        $rows = $st->fetchAll();

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'perPage' => $perPage, 'pages' => $pages];
    }

    // 导出取数（按当前筛选，上限 50000 行）
    public static function adminExportRows(array $f, int $limit = 50000): array
    {
        self::ensureTable();
        $limit = max(1, min(100000, $limit));
        [$where, $p] = self::buildWhere($f);
        $sql = "SELECT * FROM image_usage_log" . ($where !== '' ? " WHERE $where" : '') . " ORDER BY id DESC LIMIT $limit";
        $st = DB::pdo()->prepare($sql);
        $st->execute($p);
        return $st->fetchAll();
    }

    // 清空全部图片使用流水（仅应急超管，控制器已做 Auth::isEmergencyAdmin 校验）。
    // 只删 image_usage_log 流水记录，不删除 uploads/ 下已下载的物理图片（图片仍被线路/Banner 等引用）。
    // 清空后自增序号归零：SQLite 清 sqlite_sequence，MySQL 重置 AUTO_INCREMENT，新记录从 1 开始。
    public static function clearAll(): void
    {
        self::ensureTable();
        $pdo = DB::pdo();
        $pdo->exec("DELETE FROM image_usage_log");
        if (DB::isMysql()) {
            $pdo->exec("ALTER TABLE image_usage_log AUTO_INCREMENT = 1");
        } else {
            $pdo->exec("DELETE FROM sqlite_sequence WHERE name = 'image_usage_log'");
        }
    }
}
