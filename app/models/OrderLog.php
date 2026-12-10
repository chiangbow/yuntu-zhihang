<?php
// 订单状态时间线模型（order_log）：下单、状态流转、取消、释放库存、确认改单等操作留痕
class OrderLog
{
    // 取某订单全部日志（按主键升序，即发生顺序）
    public static function forOrder(int $orderId): array
    {
        $st = DB::pdo()->prepare("SELECT * FROM order_log WHERE order_id = ? ORDER BY id ASC");
        $st->execute([$orderId]);
        return $st->fetchAll();
    }

    // 追加一条日志；$pdo 传入时加入外部事务，否则自取连接
    public static function add(int $orderId, string $action, string $from, string $to, string $note, string $operator = 'system', ?PDO $pdo = null): int
    {
        $pdo = $pdo ?: DB::pdo();
        $st = $pdo->prepare("INSERT INTO order_log (order_id, action, from_status, to_status, note, operator, created_at)
            VALUES (?,?,?,?,?,?,?)");
        $st->execute([$orderId, $action, $from, $to, $note, $operator, date('Y-m-d H:i:s')]);
        return (int)$pdo->lastInsertId();
    }
}
