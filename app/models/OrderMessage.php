<?php
// 订单站内消息模型（order_message）：状态变更 / 支付 / 合同等通知留痕，会员中心可查
class OrderMessage
{
    public static function ensureTable(): void
    {
        if (DB::isMysql()) {
            return; // MySQL 表结构由 app/core/schema_mysql.sql 统一创建，跳过 SQLite 方言 DDL
        }
        DB::pdo()->exec("CREATE TABLE IF NOT EXISTS order_message (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER NOT NULL,
            member_id INTEGER DEFAULT 0,
            type TEXT DEFAULT 'system',
            title TEXT DEFAULT '',
            content TEXT DEFAULT '',
            is_read INTEGER DEFAULT 0,
            created_at TEXT,
            ref_type TEXT DEFAULT '',
            ref_id INTEGER DEFAULT 0
        )");
        // 兼容旧表：先幂等补定制咨询关联列（F+），再建引用这些列的索引
        $cols = DB::pdo()->query("PRAGMA table_info(order_message)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array('ref_type', $cols, true)) {
            DB::pdo()->exec("ALTER TABLE order_message ADD COLUMN ref_type TEXT DEFAULT ''");
        }
        if (!in_array('ref_id', $cols, true)) {
            DB::pdo()->exec("ALTER TABLE order_message ADD COLUMN ref_id INTEGER DEFAULT 0");
        }
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_order_message_order ON order_message(order_id)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_order_message_member ON order_message(member_id, is_read)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_order_message_ref ON order_message(ref_type, ref_id)");
    }

    public static function add(int $orderId, int $memberId, string $type, string $title, string $content): int
    {
        self::ensureTable();
        $st = DB::pdo()->prepare("INSERT INTO order_message (order_id,member_id,type,title,content,is_read,created_at)
            VALUES (?,?,?,?,?,0,?)");
        $st->execute([$orderId, $memberId, $type, $title, $content, date('Y-m-d H:i:s')]);
        $id = (int)DB::pdo()->lastInsertId();
        // 站内信写入后，按后台开关分发邮件 / 短信通知；通知异常不得影响订单主流程
        try {
            Notifier::dispatchForMessage([
                'id' => $id, 'order_id' => $orderId, 'member_id' => $memberId,
                'type' => $type, 'title' => $title, 'content' => $content,
            ]);
        } catch (\Throwable $e) {
            // 通知失败静默，不阻断订单状态机
        }
        return $id;
    }

    // 定制咨询进度站内信（F+）：order_id=0、type='custom'、ref_type='custom'；纯站内，不触发邮件/短信分发
    public static function addCustomNotice(int $memberId, int $inquiryId, string $title, string $content): int
    {
        self::ensureTable();
        if ($memberId <= 0 || $inquiryId <= 0) {
            return 0;
        }
        $st = DB::pdo()->prepare("INSERT INTO order_message
            (order_id, member_id, type, title, content, is_read, created_at, ref_type, ref_id)
            VALUES (0, ?, 'custom', ?, ?, 0, ?, 'custom', ?)");
        $st->execute([$memberId, $title, $content, date('Y-m-d H:i:s'), $inquiryId]);
        return (int)DB::pdo()->lastInsertId();
    }

    public static function forOrder(int $orderId): array
    {
        self::ensureTable();
        $st = DB::pdo()->prepare("SELECT * FROM order_message WHERE order_id = ? ORDER BY id ASC");
        $st->execute([$orderId]);
        return $st->fetchAll();
    }

    public static function forMember(int $memberId, int $limit = 50): array
    {
        self::ensureTable();
        $limit = max(1, min(200, $limit));
        $st = DB::pdo()->prepare("SELECT * FROM order_message WHERE member_id = ? ORDER BY id DESC LIMIT $limit");
        $st->execute([$memberId]);
        return $st->fetchAll();
    }

    // 按会员归属取单条消息（越权或不存在返回 null），供前台点击已读前校验
    public static function findOwned(int $id, int $memberId): ?array
    {
        self::ensureTable();
        $st = DB::pdo()->prepare("SELECT * FROM order_message WHERE id = ? AND member_id = ?");
        $st->execute([$id, $memberId]);
        $row = $st->fetch();
        return $row === false ? null : $row;
    }

    public static function unreadCount(int $memberId): int
    {
        self::ensureTable();
        $st = DB::pdo()->prepare("SELECT COUNT(*) FROM order_message WHERE member_id = ? AND is_read = 0");
        $st->execute([$memberId]);
        return (int)$st->fetchColumn();
    }

    // 标记单条已读；memberId>0 时限定归属，防越权
    public static function markRead(int $id, int $memberId = 0): void
    {
        self::ensureTable();
        if ($memberId > 0) {
            DB::pdo()->prepare("UPDATE order_message SET is_read=1 WHERE id=? AND member_id=?")->execute([$id, $memberId]);
        } else {
            DB::pdo()->prepare("UPDATE order_message SET is_read=1 WHERE id=?")->execute([$id]);
        }
    }

    public static function markAllRead(int $memberId): void
    {
        self::ensureTable();
        DB::pdo()->prepare("UPDATE order_message SET is_read=1 WHERE member_id=? AND is_read=0")->execute([$memberId]);
    }

    // 后台主动发送站内信（单发）：order_id=0 表示后台公告；直接写入，不触发 Notifier 邮件/短信分发
    public static function addAdmin(int $memberId, string $title, string $content): int
    {
        self::ensureTable();
        $st = DB::pdo()->prepare("INSERT INTO order_message (order_id,member_id,type,title,content,is_read,created_at)
            VALUES (0,?,'admin',?,?,0,?)");
        $st->execute([$memberId, $title, $content, date('Y-m-d H:i:s')]);
        return (int)DB::pdo()->lastInsertId();
    }

    // 后台群发：事务内逐会员写入（每会员一行，各自已读状态），返回写入条数；纯站内信，不触发付费通道
    public static function addAdminBroadcast(array $memberIds, string $title, string $content): int
    {
        self::ensureTable();
        $pdo = DB::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("INSERT INTO order_message (order_id,member_id,type,title,content,is_read,created_at)
                VALUES (0,?,'admin',?,?,0,?)");
            $now = date('Y-m-d H:i:s');
            $n = 0;
            foreach ($memberIds as $mid) {
                $mid = (int)$mid;
                if ($mid <= 0) {
                    continue;
                }
                $st->execute([$mid, $title, $content, $now]);
                $n++;
            }
            $pdo->commit();
            return $n;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    // 后台发送历史（order_id=0 且 type=admin），左连会员名
    public static function adminHistory(int $limit = 50): array
    {
        self::ensureTable();
        $limit = max(1, min(200, $limit));
        $st = DB::pdo()->prepare("SELECT m.*, w.ushowname AS member_name, w.uinputname AS member_account
            FROM order_message m LEFT JOIN web_datauser w ON w.id = m.member_id
            WHERE m.order_id = 0 AND m.type = 'admin'
            ORDER BY m.id DESC LIMIT $limit");
        $st->execute();
        return $st->fetchAll();
    }
}
