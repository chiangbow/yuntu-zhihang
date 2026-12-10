<?php
// 订单支付流水模型（order_payment）：一笔订单可有多条支付/退款流水；kind=pay 支付 / refund 退款
class OrderPayment
{
    public static function ensureTable(): void
    {
        if (DB::isMysql()) {
            return; // MySQL 表结构由 app/core/schema_mysql.sql 统一创建，跳过 SQLite 方言 DDL
        }
        DB::pdo()->exec("CREATE TABLE IF NOT EXISTS order_payment (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER NOT NULL,
            payment_no TEXT DEFAULT '',
            gateway TEXT DEFAULT 'mock',
            kind TEXT DEFAULT 'pay',
            amount TEXT DEFAULT '0.00',
            currency TEXT DEFAULT 'CNY',
            status TEXT DEFAULT 'pending',
            trade_no TEXT DEFAULT '',
            pay_method TEXT DEFAULT '',
            paid_at TEXT,
            raw_response TEXT DEFAULT '',
            operator TEXT DEFAULT '',
            created_at TEXT,
            updated_at TEXT
        )");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_order_payment_order ON order_payment(order_id)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_order_payment_no ON order_payment(payment_no)");
        // 兼容已建旧表：补 kind 列（pay/refund）
        $cols = DB::pdo()->query("PRAGMA table_info(order_payment)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array('kind', $cols, true)) {
            DB::pdo()->exec("ALTER TABLE order_payment ADD COLUMN kind TEXT DEFAULT 'pay'");
        }
    }

    // 新建一条流水（默认 pending）；payment_no 缺省自动生成
    public static function create(array $d): int
    {
        self::ensureTable();
        $pdo = DB::pdo();
        $no = trim((string)($d['payment_no'] ?? ''));
        if ($no === '') {
            $no = 'P' . date('ymdHis') . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        }
        $now = date('Y-m-d H:i:s');
        $st = $pdo->prepare("INSERT INTO order_payment
            (order_id,payment_no,gateway,kind,amount,currency,status,trade_no,pay_method,paid_at,raw_response,operator,created_at,updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $st->execute([
            (int)($d['order_id'] ?? 0),
            $no,
            trim((string)($d['gateway'] ?? 'mock')),
            trim((string)($d['kind'] ?? 'pay')),
            number_format((float)($d['amount'] ?? 0), 2, '.', ''),
            trim((string)($d['currency'] ?? 'CNY')),
            trim((string)($d['status'] ?? 'pending')),
            trim((string)($d['trade_no'] ?? '')),
            trim((string)($d['pay_method'] ?? '')),
            $d['paid_at'] ?? null,
            trim((string)($d['raw_response'] ?? '')),
            trim((string)($d['operator'] ?? 'system')),
            $now,
            $now,
        ]);
        return (int)$pdo->lastInsertId();
    }

    public static function find(int $id): ?array
    {
        self::ensureTable();
        $st = DB::pdo()->prepare("SELECT * FROM order_payment WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function findByNo(string $paymentNo): ?array
    {
        self::ensureTable();
        $st = DB::pdo()->prepare("SELECT * FROM order_payment WHERE payment_no = ? ORDER BY id DESC LIMIT 1");
        $st->execute([$paymentNo]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function forOrder(int $orderId): array
    {
        self::ensureTable();
        $st = DB::pdo()->prepare("SELECT * FROM order_payment WHERE order_id = ? ORDER BY id ASC");
        $st->execute([$orderId]);
        return $st->fetchAll();
    }

    // 标记支付成功（幂等：已 success 不重复写）
    public static function markSuccess(int $id, string $tradeNo = '', string $raw = '', string $operator = 'system'): void
    {
        self::ensureTable();
        $row = self::find($id);
        if (!$row) {
            throw new RuntimeException('支付流水不存在');
        }
        if ($row['status'] === 'success') {
            return;
        }
        DB::pdo()->prepare("UPDATE order_payment SET status='success', trade_no=?, paid_at=?, raw_response=?, operator=?, updated_at=? WHERE id=?")
            ->execute([$tradeNo, date('Y-m-d H:i:s'), $raw, $operator, date('Y-m-d H:i:s'), $id]);
    }

    public static function markFailed(int $id, string $raw = ''): void
    {
        self::ensureTable();
        DB::pdo()->prepare("UPDATE order_payment SET status='failed', raw_response=?, updated_at=? WHERE id=?")
            ->execute([$raw, date('Y-m-d H:i:s'), $id]);
    }
}
