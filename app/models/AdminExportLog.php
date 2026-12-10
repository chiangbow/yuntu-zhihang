<?php
// 后台订单导出审计：记录谁在何时导出了哪类订单数据、筛选范围、行数与来源 IP。
// 仅记录导出动作与筛选条件（可能含关键词），不把导出的客户明细行复制进审计表，避免审计表本身成为 PII 库。
class AdminExportLog
{
    public static function ensureTable(): void
    {
        if (DB::isMysql()) {
            return; // MySQL 表结构由 app/core/schema_mysql.sql 统一创建，跳过 SQLite 方言 DDL
        }
        DB::pdo()->exec("CREATE TABLE IF NOT EXISTS admin_export_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            admin_code TEXT DEFAULT '',
            admin_name TEXT DEFAULT '',
            admin_role TEXT DEFAULT '',
            export_type TEXT DEFAULT '',
            filter_json TEXT DEFAULT '',
            row_count INTEGER DEFAULT 0,
            ip TEXT DEFAULT '',
            user_agent TEXT DEFAULT '',
            created_at TEXT
        )");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_admin_export_log_created ON admin_export_log(created_at)");
    }

    public static function record(array $d): int
    {
        self::ensureTable();
        $st = DB::pdo()->prepare("INSERT INTO admin_export_log
            (admin_code, admin_name, admin_role, export_type, filter_json, row_count, ip, user_agent, created_at)
            VALUES (?,?,?,?,?,?,?,?,?)");
        $st->execute([
            trim((string)($d['admin_code'] ?? '')),
            trim((string)($d['admin_name'] ?? '')),
            trim((string)($d['admin_role'] ?? '')),
            trim((string)($d['export_type'] ?? '')),
            (string)($d['filter_json'] ?? ''),
            (int)($d['row_count'] ?? 0),
            trim((string)($d['ip'] ?? '')),
            substr(trim((string)($d['user_agent'] ?? '')), 0, 255),
            date('Y-m-d H:i:s'),
        ]);
        return (int)DB::pdo()->lastInsertId();
    }

    public static function recent(int $limit = 100): array
    {
        self::ensureTable();
        $limit = max(1, min(500, $limit));
        $st = DB::pdo()->prepare("SELECT * FROM admin_export_log ORDER BY id DESC LIMIT $limit");
        $st->execute();
        return $st->fetchAll();
    }
}
