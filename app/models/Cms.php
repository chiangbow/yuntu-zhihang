<?php
// 前台可视化块体系：页面 / 版块块 / 历史版本快照。
// 路线甲：块配置存库，前台按块渲染；草稿与发布分离，发布生成整页快照，可一键回退。
class Cms
{
    // 纳入块体系的页面类型（功能流程页 member/order/book 不在内）
    const ROUTES = [
        'home'         => '首页',
        'tour_list'    => '线路/签证列表',
        'tour_detail'  => '线路/签证详情',
        'news_list'    => '资讯列表',
        'news_detail'  => '资讯详情',
        'intro_page'   => '公司介绍单页',
    ];

    private static function ensureTables(): void
    {
        if (DB::isMysql()) {
            return; // MySQL 表结构由 app/core/schema_mysql.sql 统一创建，跳过 SQLite 方言 DDL
        }
        $pdo = DB::pdo();
        $pdo->exec("CREATE TABLE IF NOT EXISTS cms_page (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            route TEXT NOT NULL,
            pkid TEXT NOT NULL DEFAULT '',
            title TEXT,
            created_at TEXT,
            updated_at TEXT
        )");
        $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_cms_page_route_pkid ON cms_page(route, pkid)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS cms_block (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            page_id INTEGER NOT NULL,
            slot INTEGER DEFAULT 0,
            type TEXT NOT NULL,
            cols TEXT DEFAULT '12',
            config TEXT DEFAULT '{}',
            visible INTEGER DEFAULT 1,
            version TEXT DEFAULT 'published',
            sort INTEGER DEFAULT 0
        )");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_cms_block_page ON cms_block(page_id, version)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS cms_page_version (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            page_id INTEGER NOT NULL,
            version_no INTEGER NOT NULL,
            title TEXT,
            blocks TEXT,
            created_at TEXT,
            created_by TEXT,
            note TEXT
        )");
    }

    // ---------- 页面 ----------

    public static function findPage(string $route, string $pkid): ?array
    {
        self::ensureTables();
        $st = DB::pdo()->prepare("SELECT * FROM cms_page WHERE route = ? AND pkid = ?");
        $st->execute([$route, $pkid]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private static function findOrCreatePage(string $route, string $pkid, string $title): int
    {
        $pdo = DB::pdo();
        $row = self::findPage($route, $pkid);
        if ($row) {
            if ($title !== '' && $title !== $row['title']) {
                $pdo->prepare("UPDATE cms_page SET title = ?, updated_at = ? WHERE id = ?")
                    ->execute([$title, date('Y-m-d H:i:s'), (int)$row['id']]);
            }
            return (int)$row['id'];
        }
        $now = date('Y-m-d H:i:s');
        $pdo->prepare("INSERT INTO cms_page(route, pkid, title, created_at, updated_at) VALUES (?,?,?,?,?)")
            ->execute([$route, $pkid, $title, $now, $now]);
        return (int)$pdo->lastInsertId();
    }

    // 后台页面清单：每个 route + pkid 一行，附块数与更新时间
    public static function listPages(): array
    {
        self::ensureTables();
        $pdo = DB::pdo();
        $rows = $pdo->query("SELECT p.*,
                (SELECT COUNT(*) FROM cms_block b WHERE b.page_id = p.id AND b.version = 'published') AS pub_blocks,
                (SELECT COUNT(*) FROM cms_block b WHERE b.page_id = p.id AND b.version = 'draft') AS draft_blocks
            FROM cms_page p ORDER BY p.route, p.pkid")->fetchAll(PDO::FETCH_ASSOC);
        return $rows;
    }

    // ---------- 块读取 ----------

    /**
     * 取某页面某版本的块，按 slot、sort、id 排序。
     * 返回：[ ['id','type','cols','config'=>array,'visible','slot','sort'], ... ]
     */
    public static function blocks(string $route, string $pkid, string $version = 'published'): array
    {
        self::ensureTables();
        $page = self::findPage($route, $pkid);
        if (!$page) return [];
        $st = DB::pdo()->prepare("SELECT * FROM cms_block WHERE page_id = ? AND version = ? ORDER BY slot ASC, sort ASC, id ASC");
        $st->execute([(int)$page['id'], $version]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $b) {
            $cfg = json_decode((string)$b['config'], true);
            $out[] = [
                'id'      => (int)$b['id'],
                'type'    => (string)$b['type'],
                'cols'    => (string)$b['cols'],
                'config'  => is_array($cfg) ? $cfg : [],
                'visible' => (int)$b['visible'] === 1,
                'slot'    => (int)$b['slot'],
                'sort'    => (int)$b['sort'],
            ];
        }
        return $out;
    }

    // ---------- 草稿保存 ----------

    /**
     * 保存草稿（不影响线上发布版本）。
     * $blocks: [ ['type','cols','config'=>array,'visible'=>bool,'slot'=>int,'sort'=>int], ... ]
     */
    public static function saveDraft(string $route, string $pkid, string $title, array $blocks, string $operator = ''): void
    {
        self::ensureTables();
        $pdo = DB::pdo();
        $pdo->beginTransaction();
        try {
            $pageId = self::findOrCreatePage($route, $pkid, $title);
            $pdo->prepare("DELETE FROM cms_block WHERE page_id = ? AND version = 'draft'")->execute([$pageId]);
            $ins = $pdo->prepare("INSERT INTO cms_block(page_id, slot, type, cols, config, visible, version, sort) VALUES (?,?,?,?,?,?, 'draft', ?)");
            foreach (array_values($blocks) as $i => $b) {
                $cfg = is_array($b['config'] ?? null) ? $b['config'] : [];
                $ins->execute([
                    $pageId,
                    (int)($b['slot'] ?? $i),
                    (string)($b['type'] ?? ''),
                    (string)($b['cols'] ?? '12'),
                    json_encode($cfg, JSON_UNESCAPED_UNICODE),
                    !empty($b['visible']) ? 1 : 0,
                    (int)($b['sort'] ?? $i),
                ]);
            }
            $pdo->prepare("UPDATE cms_page SET title = ?, updated_at = ? WHERE id = ?")
                ->execute([$title, date('Y-m-d H:i:s'), $pageId]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    // ---------- 发布 ----------

    /**
     * 发布：draft 快照写入历史版本表，再用 draft 覆盖 published。
     * draft 为空时拒绝发布，避免线上被空布局覆盖。
     */
    public static function publish(string $route, string $pkid, string $operator = '', string $note = ''): void
    {
        self::ensureTables();
        $pdo = DB::pdo();
        $page = self::findPage($route, $pkid);
        if (!$page) throw new \RuntimeException('页面不存在');
        $pageId = (int)$page['id'];

        $draft = self::blocks($route, $pkid, 'draft');
        if (!$draft) throw new \RuntimeException('草稿为空，无法发布');

        $pdo->beginTransaction();
        try {
            // 1. 历史快照
            $maxNo = (int)$pdo->query("SELECT COALESCE(MAX(version_no),0) FROM cms_page_version WHERE page_id = $pageId")->fetchColumn();
            $snapshot = json_encode($draft, JSON_UNESCAPED_UNICODE);
            $pdo->prepare("INSERT INTO cms_page_version(page_id, version_no, title, blocks, created_at, created_by, note) VALUES (?,?,?,?,?,?,?)")
                ->execute([$pageId, $maxNo + 1, (string)$page['title'], $snapshot, date('Y-m-d H:i:s'), $operator, $note]);

            // 2. published 用 draft 覆盖
            $pdo->prepare("DELETE FROM cms_block WHERE page_id = ? AND version = 'published'")->execute([$pageId]);
            $ins = $pdo->prepare("INSERT INTO cms_block(page_id, slot, type, cols, config, visible, version, sort) VALUES (?,?,?,?,?,?, 'published', ?)");
            foreach ($draft as $i => $b) {
                $ins->execute([
                    $pageId,
                    (int)$b['slot'],
                    (string)$b['type'],
                    (string)$b['cols'],
                    json_encode($b['config'], JSON_UNESCAPED_UNICODE),
                    $b['visible'] ? 1 : 0,
                    (int)$b['sort'],
                ]);
            }
            $pdo->prepare("UPDATE cms_page SET updated_at = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $pageId]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    // ---------- 历史版本 / 回退 ----------

    public static function versions(int $pageId): array
    {
        self::ensureTables();
        $st = DB::pdo()->prepare("SELECT id, page_id, version_no, title, created_at, created_by, note FROM cms_page_version WHERE page_id = ? ORDER BY version_no DESC");
        $st->execute([$pageId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * 一键回退：把某历史快照同时写回 draft 与 published，并新增一条回退记录。
     */
    public static function restoreVersion(int $versionId, string $operator = ''): void
    {
        self::ensureTables();
        $pdo = DB::pdo();
        $vs = $pdo->prepare("SELECT * FROM cms_page_version WHERE id = ?");
        $vs->execute([$versionId]);
        $ver = $vs->fetch(PDO::FETCH_ASSOC);
        if (!$ver) throw new \RuntimeException('版本记录不存在');
        $pageId = (int)$ver['page_id'];
        $blocks = json_decode((string)$ver['blocks'], true);
        if (!is_array($blocks)) throw new \RuntimeException('版本快照损坏');

        $pdo->beginTransaction();
        try {
            foreach (['draft', 'published'] as $version) {
                $pdo->prepare("DELETE FROM cms_block WHERE page_id = ? AND version = ?")->execute([$pageId, $version]);
                $ins = $pdo->prepare("INSERT INTO cms_block(page_id, slot, type, cols, config, visible, version, sort) VALUES (?,?,?,?,?,?, ?, ?)");
                foreach (array_values($blocks) as $i => $b) {
                    $cfg = is_array($b['config'] ?? null) ? $b['config'] : [];
                    $ins->execute([
                        $pageId,
                        (int)($b['slot'] ?? $i),
                        (string)($b['type'] ?? ''),
                        (string)($b['cols'] ?? '12'),
                        json_encode($cfg, JSON_UNESCAPED_UNICODE),
                        !empty($b['visible']) ? 1 : 0,
                        $version,
                        (int)($b['sort'] ?? $i),
                    ]);
                }
            }
            // 回退本身记一条版本，便于追溯
            $maxNo = (int)$pdo->query("SELECT COALESCE(MAX(version_no),0) FROM cms_page_version WHERE page_id = $pageId")->fetchColumn();
            $pdo->prepare("INSERT INTO cms_page_version(page_id, version_no, title, blocks, created_at, created_by, note) VALUES (?,?,?,?,?,?,?)")
                ->execute([$pageId, $maxNo + 1, (string)$ver['title'], (string)$ver['blocks'], date('Y-m-d H:i:s'), $operator, '回退自 v' . (int)$ver['version_no']]);
            $pdo->prepare("UPDATE cms_page SET updated_at = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $pageId]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}
