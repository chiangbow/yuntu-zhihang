<?php
// 老客复购（F+ 配套，2026-12-08）：会员等级 / 积分 / 累计消费的实时只读统计 + 最近已支付线路快捷再订。
// 设计口径：不落地新表、不侵入订单状态机；全部由 web_order 已支付订单实时聚合。
// 积分：1 元 = 1 分（POINTS_PER_YUAN）；等级按累计已支付金额阈值（LEVELS，可调）。
// 本期仅只读展示，不做积分抵扣 / 兑换 / 优惠券（依赖支付与营销规则，排到支付就绪后）。
class MemberLoyalty
{
    // 每元积分数
    const POINTS_PER_YUAN = 1;

    // 等级阈值（累计已支付金额，元），从低到高；min 为进入该等级的门槛
    const LEVELS = [
        ['code' => 'normal',  'name' => '普通会员', 'min' => 0],
        ['code' => 'silver',  'name' => '银卡会员', 'min' => 1000],
        ['code' => 'gold',    'name' => '金卡会员', 'min' => 5000],
        ['code' => 'diamond', 'name' => '钻石会员', 'min' => 20000],
    ];

    // 会员权益汇总：累计已支付金额 / 已支付订单数 / 积分 / 当前等级与升级进度
    public static function summary(int $memberId, string $memberUser): array
    {
        $zero = [
            'spent' => 0.0, 'order_count' => 0, 'points' => 0,
            'level' => self::LEVELS[0], 'next' => self::LEVELS[1] ?? null,
            'progress' => 0, 'need_amount' => (float)(self::LEVELS[1]['min'] ?? 0), 'next_min' => self::LEVELS[1]['min'] ?? null,
        ];
        if (!self::orderTableReady()) {
            return $zero;
        }
        $where = "o.deleted_at IS NULL AND o.pay_status = 'paid'
                  AND (o.member_id = ? OR (o.webuserid <> '' AND o.webuserid = ?))";
        $st = DB::pdo()->prepare(
            "SELECT COUNT(*) AS cnt,
                    COALESCE(SUM(COALESCE(NULLIF(o.paid_amount, 0), o.total_amount, o.ordermoney, 0)), 0) AS spent
             FROM web_order o WHERE $where"
        );
        $st->execute([$memberId, $memberUser]);
        $r = $st->fetch() ?: [];
        $spent = (float)($r['spent'] ?? 0);
        $count = (int)($r['cnt'] ?? 0);
        $points = (int)floor($spent * self::POINTS_PER_YUAN);

        $idx = 0;
        foreach (self::LEVELS as $i => $lv) {
            if ($spent >= (float)$lv['min']) {
                $idx = $i;
            }
        }
        $level = self::LEVELS[$idx];
        $next = self::LEVELS[$idx + 1] ?? null;

        $progress = 100;
        $need = 0.0;
        if ($next) {
            $base = (float)$level['min'];
            $span = (float)$next['min'] - $base;
            $progress = $span > 0 ? min(100, (int)round(($spent - $base) / $span * 100)) : 100;
            $need = max(0.0, (float)$next['min'] - $spent);
        }

        return [
            'spent'       => $spent,
            'order_count' => $count,
            'points'      => $points,
            'level'       => $level,
            'next'        => $next,
            'progress'    => $progress,
            'need_amount' => $need,
            'next_min'    => $next ? (float)$next['min'] : null,
        ];
    }

    // 最近已支付线路单（按 proid 去重，取每线路最新一单），供会员中心「一键再订」
    public static function recentTours(int $memberId, string $memberUser, int $limit = 6): array
    {
        $limit = max(1, min(20, $limit));
        if (!self::orderTableReady()) {
            return [];
        }
        $where = "o.deleted_at IS NULL AND o.pay_status = 'paid' AND o.ordertype = 'line' AND o.proid > 0
                  AND (o.member_id = ? OR (o.webuserid <> '' AND o.webuserid = ?))";
        $st = DB::pdo()->prepare(
            "SELECT o.proid, o.ordertype, o.ordername, o.addtime, o.paid_amount, o.total_amount,
                    p.title AS tourtitle, p.parentid
             FROM web_order o LEFT JOIN pro_data p ON o.proid = p.id
             WHERE $where ORDER BY o.id DESC"
        );
        $st->execute([$memberId, $memberUser]);
        $rows = $st->fetchAll();

        $seen = [];
        $out = [];
        foreach ($rows as $row) {
            $pid = (int)($row['proid'] ?? 0);
            if ($pid <= 0 || isset($seen[$pid])) {
                continue;
            }
            $seen[$pid] = true;
            $row['detail_url'] = Order::detailUrl($row);
            $out[] = $row;
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }

    // 全新库 / 订单表尚未建立时，会员中心账户页不应因聚合查询 500：探测表与软删列是否就绪
    private static function orderTableReady(): bool
    {
        try {
            if (DB::isMysql()) {
                $cnt = DB::pdo()->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'web_order' AND COLUMN_NAME = 'deleted_at'")->fetchColumn();
                return (int)$cnt > 0;
            }
            $cols = DB::pdo()->query("PRAGMA table_info(web_order)")->fetchAll(PDO::FETCH_COLUMN, 1);
            return in_array('deleted_at', $cols, true);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
