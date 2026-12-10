<?php
// 后台发出的正式订单确认单（order_voucher）：文字正文 + 可选 Word 附件；一单一条，后台可修改重发
class OrderVoucher
{
    public static function ensureTable(): void
    {
        if (DB::isMysql()) {
            return; // MySQL 表结构由 app/core/schema_mysql.sql 统一创建，跳过 SQLite 方言 DDL
        }
        DB::pdo()->exec("CREATE TABLE IF NOT EXISTS order_voucher (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER NOT NULL,
            content TEXT DEFAULT '',
            file_path TEXT DEFAULT '',
            file_name TEXT DEFAULT '',
            sent_by TEXT DEFAULT '',
            sent_at TEXT,
            updated_at TEXT
        )");
        DB::pdo()->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_order_voucher_order ON order_voucher(order_id)");
    }

    public static function findByOrder(int $orderId): ?array
    {
        self::ensureTable();
        $st = DB::pdo()->prepare("SELECT * FROM order_voucher WHERE order_id = ? ORDER BY id DESC LIMIT 1");
        $st->execute([$orderId]);
        $row = $st->fetch();
        return $row ?: null;
    }

    // 新增或更新（一单一条）；未重新上传附件时保留原文件；返回记录 id
    public static function upsert(int $orderId, string $content, string $filePath, string $fileName, string $sentBy): int
    {
        self::ensureTable();
        $pdo = DB::pdo();
        $now = date('Y-m-d H:i:s');
        $exist = self::findByOrder($orderId);
        if ($exist) {
            if ($filePath === '') {
                $pdo->prepare("UPDATE order_voucher SET content=?, sent_by=?, sent_at=?, updated_at=? WHERE id=?")
                    ->execute([$content, $sentBy, $now, $now, (int)$exist['id']]);
            } else {
                $pdo->prepare("UPDATE order_voucher SET content=?, file_path=?, file_name=?, sent_by=?, sent_at=?, updated_at=? WHERE id=?")
                    ->execute([$content, $filePath, $fileName, $sentBy, $now, $now, (int)$exist['id']]);
            }
            return (int)$exist['id'];
        }
        $st = $pdo->prepare("INSERT INTO order_voucher (order_id,content,file_path,file_name,sent_by,sent_at,updated_at) VALUES (?,?,?,?,?,?,?)");
        $st->execute([$orderId, $content, $filePath, $fileName, $sentBy, $now, $now]);
        return (int)$pdo->lastInsertId();
    }
}
