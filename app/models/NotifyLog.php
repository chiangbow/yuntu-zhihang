<?php
// 通知发送留痕（notify_log）：订单事件触发的邮件 / 短信通道分发记录。
// status：mock=虚拟驱动未实际外发；sent=真实发送成功；failed=发送失败；skipped=开关开但缺联系方式 / 驱动未接入等跳过。
class NotifyLog
{
    public static function ensureTable(): void
    {
        if (DB::isMysql()) {
            return; // MySQL 表结构由 app/core/schema_mysql.sql 统一创建，跳过 SQLite 方言 DDL
        }
        DB::pdo()->exec("CREATE TABLE IF NOT EXISTS notify_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            member_id INTEGER DEFAULT 0,
            order_id INTEGER DEFAULT 0,
            channel TEXT DEFAULT '',
            event_type TEXT DEFAULT '',
            target TEXT DEFAULT '',
            title TEXT DEFAULT '',
            content TEXT DEFAULT '',
            status TEXT DEFAULT 'mock',
            driver TEXT DEFAULT '',
            error TEXT DEFAULT '',
            created_at TEXT
        )");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_notify_log_member ON notify_log(member_id)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_notify_log_order ON notify_log(order_id)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_notify_log_created ON notify_log(created_at)");
    }

    public static function add(array $d): int
    {
        self::ensureTable();
        $st = DB::pdo()->prepare("INSERT INTO notify_log
            (member_id,order_id,channel,event_type,target,title,content,status,driver,error,created_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?)");
        $st->execute([
            (int)($d['member_id'] ?? 0),
            (int)($d['order_id'] ?? 0),
            (string)($d['channel'] ?? ''),
            (string)($d['event_type'] ?? ''),
            mb_substr((string)($d['target'] ?? ''), 0, 190),
            mb_substr((string)($d['title'] ?? ''), 0, 190),
            mb_substr((string)($d['content'] ?? ''), 0, 1000),
            (string)($d['status'] ?? 'mock'),
            mb_substr((string)($d['driver'] ?? ''), 0, 40),
            mb_substr((string)($d['error'] ?? ''), 0, 500),
            date('Y-m-d H:i:s'),
        ]);
        return (int)DB::pdo()->lastInsertId();
    }

    public static function recent(int $limit = 30): array
    {
        self::ensureTable();
        $limit = max(1, min(200, $limit));
        $st = DB::pdo()->prepare("SELECT * FROM notify_log ORDER BY id DESC LIMIT $limit");
        $st->execute();
        return $st->fetchAll();
    }
}
