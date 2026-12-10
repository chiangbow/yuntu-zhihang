<?php
// 订单游客明细模型（order_traveler）：逐人录入，成人/儿童均记录证件类型与号码
class OrderTraveler
{
    // 事务内批量写入某订单的游客明细（按录入顺序 sortid）
    public static function saveForOrder(int $orderId, array $travelers): void
    {
        if (!$travelers) {
            return;
        }
        $pdo = DB::pdo();
        $st = $pdo->prepare("INSERT INTO order_traveler
            (order_id, name, id_type, id_no, traveler_type, phone, sortid, created_at)
            VALUES (?,?,?,?,?,?,?,?)");
        $sort = 0;
        foreach ($travelers as $t) {
            $st->execute([
                $orderId,
                trim((string)($t['name'] ?? '')),
                trim((string)($t['id_type'] ?? '')),
                trim((string)($t['id_no'] ?? '')),
                (($t['traveler_type'] ?? 'adult') === 'child') ? 'child' : 'adult',
                trim((string)($t['phone'] ?? '')),
                $sort++,
                date('Y-m-d H:i:s'),
            ]);
        }
    }

    // 取某订单全部游客（按录入顺序）
    public static function byOrder(int $orderId): array
    {
        $st = DB::pdo()->prepare("SELECT * FROM order_traveler WHERE order_id = ? ORDER BY sortid ASC, id ASC");
        $st->execute([$orderId]);
        return $st->fetchAll();
    }

    // 删除某订单游客（取消/重下备用）
    public static function deleteByOrder(int $orderId): void
    {
        DB::pdo()->prepare("DELETE FROM order_traveler WHERE order_id = ?")->execute([$orderId]);
    }
}
