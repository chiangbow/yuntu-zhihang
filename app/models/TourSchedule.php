<?php
// 线路出发班期模型（tour_schedule）：一条线路可维护多个出发日期，各带成人/儿童价、余位与附加费单价
class TourSchedule
{
    // 后台编辑：取某线路全部班期（含停用），按日期升序
    public static function byTour(int $tourId): array
    {
        $st = DB::pdo()->prepare("SELECT * FROM tour_schedule WHERE tour_id = ? ORDER BY depart_date ASC, id ASC");
        $st->execute([$tourId]);
        return $st->fetchAll();
    }

    // 前台展示：仅启用且出发日期未过的班期，按日期升序（过期班期自动隐藏，不可预订）
    public static function activeByTour(int $tourId): array
    {
        $st = DB::pdo()->prepare("SELECT * FROM tour_schedule WHERE tour_id = ? AND status = 1 AND depart_date >= ? ORDER BY depart_date ASC, id ASC");
        $st->execute([$tourId, date('Y-m-d')]);
        return $st->fetchAll();
    }

    // 按主键取班期（下单校验/库存扣减用）
    public static function find(int $id): ?array
    {
        $st = DB::pdo()->prepare("SELECT * FROM tour_schedule WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    // 班期是否可预订：存在、启用、且出发日期未过（下单硬门禁，防绕过前台直接提交）
    public static function isBookable(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }
        $row = self::find($id);
        return $row && (int)$row['status'] === 1 && (string)$row['depart_date'] >= date('Y-m-d');
    }

    // 该线路是否配置过任意班期（区分“启用了班期体系”与“从未配班期的旧报名线路/签证”）
    public static function hasSchedule(int $tourId): bool
    {
        $st = DB::pdo()->prepare("SELECT 1 FROM tour_schedule WHERE tour_id = ? LIMIT 1");
        $st->execute([$tourId]);
        return (bool)$st->fetchColumn();
    }

    // 是否存在“启用且未过期”的班期（线路当前仍可在线预订）
    public static function hasActiveFuture(int $tourId): bool
    {
        $st = DB::pdo()->prepare("SELECT 1 FROM tour_schedule WHERE tour_id = ? AND status = 1 AND depart_date >= ? LIMIT 1");
        $st->execute([$tourId, date('Y-m-d')]);
        return (bool)$st->fetchColumn();
    }

    // 前台线路列表可见性片段（拼接到外层 pro_data 查询的 WHERE 后）。
    // 2026-12-02 用户拍板策略变更：即使班期全部过期，线路也【不隐藏】——前台列表 / 首页 / 搜索 / 筛选 / 推荐照常展示与浏览；
    // 过期只在“报名 / 下单”环节拦截：activeByTour 仅返回未来启用班期、isBookable 硬校验、bookClosed 关闭报名页、
    // 详情页预订按钮禁用、deductStock 库存门禁。故浏览层条件恒真；保留本方法与 $idCol 签名以兼容 Tour.php 既有调用点。
    // 若日后恢复“全部过期即从列表隐藏”，把 return 改回原 EXISTS 片段即可（原逻辑见开发日志 14.22.4）：
    //   (NOT EXISTS(SELECT 1 FROM tour_schedule s WHERE s.tour_id={$idCol})
    //    OR EXISTS(SELECT 1 FROM tour_schedule s WHERE s.tour_id={$idCol} AND s.status=1 AND s.depart_date>='今天'))
    public static function frontVisibleWhere(string $idCol = 'pro_data.id'): string
    {
        return '1=1';
    }

    // 最早启用且未过期班期日期（用于回写 pro_data.chufadate 兼容旧展示）；无则返回空串
    public static function earliestActiveDate(int $tourId): string
    {
        $st = DB::pdo()->prepare("SELECT MIN(depart_date) FROM tour_schedule WHERE tour_id = ? AND status = 1 AND depart_date >= ?");
        $st->execute([$tourId, date('Y-m-d')]);
        return (string)$st->fetchColumn();
    }

    // 整表保存某线路班期：事务内先删后插；跳过空日期，同线路同日去重（保留首条）。
    // 2026-12-03 调整：过期出发日期不再阻断保存——后台仅在前端红色提示，允许正常录入/保存；
    // 过期班期的前台报名门禁仍由 activeByTour/isBookable/deductStock 等日期判断兜底（过期不可下单、不扣库存）。
    public static function saveRows(int $tourId, array $rows): void
    {
        $pdo = DB::pdo();

        $pdo->beginTransaction();
        try {
            $pdo->prepare("DELETE FROM tour_schedule WHERE tour_id = ?")->execute([$tourId]);
            $ins = $pdo->prepare("INSERT INTO tour_schedule
                (tour_id, depart_date, adult_price, child_price, stock, status, single_room_diff, insurance_price, remark, created_at)
                VALUES (?,?,?,?,?,?,?,?,?,?)");
            $seen = [];
            foreach ($rows as $i => $row) {
                $date = self::normDate($row['depart_date'] ?? '');
                if ($date === '' || isset($seen[$date])) {
                    continue;
                }
                $seen[$date] = true;
                $stockRaw = trim((string)($row['stock'] ?? ''));
                $stock = $stockRaw === '' ? -1 : (int)$stockRaw;
                if ($stock < -1) {
                    $stock = -1;
                }
                $status = !empty($row['status']) ? 1 : 0;
                $ins->execute([
                    $tourId,
                    $date,
                    self::normPrice($row['adult_price'] ?? ''),
                    self::normPrice($row['child_price'] ?? ''),
                    $stock,
                    $status,
                    self::normPrice($row['single_room_diff'] ?? ''),
                    self::normPrice($row['insurance_price'] ?? ''),
                    trim((string)($row['remark'] ?? '')),
                    date('Y-m-d H:i:s'),
                ]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    // 下单事务内扣减库存：stock=-1 表示不限余位（只校验启用，不扣数值）；
    // 有限库存用条件更新保证不超卖，影响行数 0 即余位不足/班期停用/已过期。须在订单事务内调用。
    public static function deductStock(int $id, int $people): bool
    {
        if ($people <= 0) {
            return true;
        }
        $pdo = DB::pdo();
        $row = self::find($id);
        if (!$row || (int)$row['status'] !== 1 || (string)$row['depart_date'] < date('Y-m-d')) {
            return false;
        }
        if ((int)$row['stock'] === -1) {
            return true; // 不限余位
        }
        $st = $pdo->prepare("UPDATE tour_schedule SET stock = stock - ? WHERE id = ? AND status = 1 AND stock >= ?");
        $st->execute([$people, $id, $people]);
        return $st->rowCount() === 1;
    }

    // 取消/删除订单时回补库存（stock=-1 不回补）；幂等由订单 stock_released 标记保证。
    public static function releaseStock(int $id, int $people): void
    {
        if ($people <= 0) {
            return;
        }
        $row = self::find($id);
        if (!$row || (int)$row['stock'] === -1) {
            return;
        }
        DB::pdo()->prepare("UPDATE tour_schedule SET stock = stock + ? WHERE id = ?")
            ->execute([$people, $id]);
    }

    // 删除单条班期（备用；本期后台以整表先删后插为主）
    public static function delete(int $id): void
    {
        DB::pdo()->prepare("DELETE FROM tour_schedule WHERE id = ?")->execute([$id]);
    }

    private static function normDate($value): string
    {
        $value = trim((string)$value);
        if ($value === '') {
            return '';
        }
        $ts = strtotime($value);
        return $ts ? date('Y-m-d', $ts) : '';
    }

    private static function normPrice($value): string
    {
        $value = trim((string)$value);
        if ($value === '') {
            return '';
        }
        $value = str_replace([',', '，', '元', ' '], '', $value);
        return is_numeric($value) ? $value : '';
    }
}
