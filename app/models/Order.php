<?php
// 订单模型（WEB_ORDER）
class Order
{
    public static function create(array $in): int
    {
        $pdo = DB::pdo();
        $ordernum = date('ymdHis');
        $ordertype = ($in['ordertype'] ?? '') === 'visa' ? 'visa' : 'line';
        $st = $pdo->prepare("INSERT INTO web_order
            (webuserid,proid,ordertype,orderdate,orderstatus,ordermoney,ordername,renshu,ordernum,
             xingming,dianhua,shouji,zhengjian,zhengjianhao,youxiang,dizhi,youbian,addtime,remark,member_id,pay_status)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $st->execute([
            $_SESSION['member_user'] ?? '', (int)($in['proid'] ?? 0), $ordertype, date('Y-m-d H:i:s'), '待确认',
            $in['ordermoney'] ?? '', $in['ordername'] ?? '', $in['renshu'] ?? '1', $ordernum,
            $in['xingming'] ?? '', $in['dianhua'] ?? '', $in['shouji'] ?? '',
            $in['zhengjian'] ?? '', $in['zhengjianhao'] ?? '', $in['youxiang'] ?? '',
            $in['dizhi'] ?? '', $in['youbian'] ?? '', date('Y-m-d H:i:s'), $in['remark'] ?? '',
            (int)($_SESSION['member_id'] ?? 0), 'unpaid',
        ]);
        return (int)$pdo->lastInsertId();
    }

    public static function validate(array $in): array
    {
        $err = [];
        if (trim($in['xingming'] ?? '') === '') $err[] = '请填写联系人姓名';
        if (trim($in['dianhua'] ?? '') === '' && trim($in['shouji'] ?? '') === '') $err[] = '联系电话和手机至少填写一项';
        if (!empty($in['youxiang']) && !filter_var($in['youxiang'], FILTER_VALIDATE_EMAIL)) $err[] = '邮箱格式不正确';
        return $err;
    }

    // 会员订单：只按会员账号归属，不再用联系人姓名匹配，避免同名串看他人订单
    public static function memberOrders(string $user, string $type = 'all'): array
    {
        self::ensureTrashColumns();
        $where = 'o.webuserid = ? AND o.deleted_at IS NULL';
        $params = [$user];
        if ($type === 'line' || $type === 'qianzheng') {
            $where .= ' AND o.ordertype = ?';
            $params[] = $type === 'qianzheng' ? 'visa' : 'line';
        }
        $st = DB::pdo()->prepare("SELECT o.*, p.title AS tourtitle, p.parentid
            FROM web_order o LEFT JOIN pro_data p ON o.proid = p.id
            WHERE $where ORDER BY o.id DESC");
        $st->execute($params);
        return $st->fetchAll();
    }

    // 订单类型中文（对齐老站 GetType）
    public static function typeLabel(string $ordertype): string
    {
        return match ($ordertype) {
            'line' => '旅游线路',
            'visa', 'qianzheng' => '签证',
            default => '其他',
        };
    }

    // 订单详情跳转（对齐老站 GetUrl）：线路→详情；签证→签证详情
    public static function detailUrl(array $o): string
    {
        $pid = (int)($o['proid'] ?? 0);
        if ($pid <= 0) return '#';
        $parentid = $o['parentid'] ?? '';
        if (($o['ordertype'] ?? '') === 'visa' || Section::roleOf($parentid) === 'visa') {
            $visaPkid = Section::pkidByRole('visa', 'CK06');
            return '/tour?pkid=' . urlencode($visaPkid) . '&id=' . $pid;
        }
        $fallback = Section::pkidByRole('domestic', 'CK02');
        return '/tour?pkid=' . urlencode($parentid ?: $fallback) . '&id=' . $pid;
    }

    // ---- 后台写操作（数据下沉；鉴权与跳转仍在后台入口）----

    // 更新订单状态与备注
    public static function updateStatus(int $id, string $status, string $remark): void
    {
        DB::pdo()->prepare("UPDATE web_order SET orderstatus = ?, remark = ? WHERE id = ?")
            ->execute([$status, $remark, $id]);
    }

    // 删除订单
    public static function delete(int $id): void
    {
        DB::pdo()->prepare("DELETE FROM web_order WHERE id = ?")->execute([$id]);
    }

    // 按主键取订单（会员归属校验 / 成功页 / 释放库存用）
    public static function find(int $id): ?array
    {
        $st = DB::pdo()->prepare("SELECT * FROM web_order WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    // 班期下单：事务内扣库存 + 写订单主表 + 游客明细 + 操作日志；失败回滚并抛异常。
    // $in 由路由层完成校验与金额重算；$travelers 为已规范化游客数组；$schedule 为班期行。
    public static function createBooking(array $in, array $travelers, array $schedule): int
    {
        $pdo = DB::pdo();
        $people = (int)($in['adult_count'] ?? 0) + (int)($in['child_count'] ?? 0);
        $pdo->beginTransaction();
        try {
            // 1) 预占库存（条件更新，不足/停用返回 false）
            if (!TourSchedule::deductStock((int)$schedule['id'], $people)) {
                throw new \RuntimeException('所选班期余位不足或已停用，请更换班期或调整人数');
            }
            // 2) 写订单主表（ordermoney 兼容旧字段，存订单总额）
            $ordernum = date('ymdHis') . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            $placeholders = implode(',', array_fill(0, 36, '?'));
            $st = $pdo->prepare("INSERT INTO web_order
                (webuserid, member_id, proid, ordertype, orderdate, orderstatus, ordermoney, ordername, renshu, ordernum,
                 xingming, dianhua, shouji, zhengjian, zhengjianhao, youxiang, dizhi, youbian, addtime, remark,
                 schedule_id, depart_date, adult_count, child_count, adult_price, child_price,
                 room_count, single_room_diff, insurance_count, insurance_price, insurance_enabled,
                 total_amount, paid_amount, pay_status, stock_released, confirm_deadline)
                VALUES ($placeholders)");
            $st->execute([
                $in['webuserid'] ?? '',
                (int)($in['member_id'] ?? 0),
                (int)($in['proid'] ?? 0),
                $in['ordertype'] ?? 'line',
                date('Y-m-d H:i:s'),
                '待确认',
                $in['total_amount'] ?? '0',
                $in['ordername'] ?? '',
                (string)$people,
                $ordernum,
                $in['xingming'] ?? '',
                $in['dianhua'] ?? '',
                $in['shouji'] ?? '',
                $in['zhengjian'] ?? '',
                $in['zhengjianhao'] ?? '',
                $in['youxiang'] ?? '',
                $in['dizhi'] ?? '',
                $in['youbian'] ?? '',
                date('Y-m-d H:i:s'),
                $in['remark'] ?? '',
                (int)($in['schedule_id'] ?? 0),
                $in['depart_date'] ?? '',
                (int)($in['adult_count'] ?? 0),
                (int)($in['child_count'] ?? 0),
                $in['adult_price'] ?? '',
                $in['child_price'] ?? '',
                (int)($in['room_count'] ?? 0),
                $in['single_room_diff'] ?? '',
                (int)($in['insurance_count'] ?? 0),
                $in['insurance_price'] ?? '',
                (int)($in['insurance_enabled'] ?? 0),
                $in['total_amount'] ?? '0',
                '0',
                'unpaid',
                0,
                date('Y-m-d H:i:s', time() + self::flowHours('order_confirm_hours') * 3600),
            ]);
            $orderId = (int)$pdo->lastInsertId();
            // 3) 游客明细
            OrderTraveler::saveForOrder($orderId, $travelers);
            // 4) 操作日志
            $pdo->prepare("INSERT INTO order_log (order_id, action, from_status, to_status, note, operator, created_at)
                VALUES (?,?,?,?,?,?,?)")->execute([
                $orderId, 'submit', '', '待确认',
                '会员提交班期订单，预占库存 ' . $people . ' 人，总额 ' . ($in['total_amount'] ?? '0'),
                $in['webuserid'] ?? '', date('Y-m-d H:i:s'),
            ]);
            $pdo->commit();
            return $orderId;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    // 删除/取消订单时幂等释放预占库存；返回是否实际释放（独立事务，供路由直接调用）
    public static function releaseStockForOrder(int $orderId): bool
    {
        $order = self::find($orderId);
        if (!$order || (int)($order['schedule_id'] ?? 0) <= 0 || (int)($order['stock_released'] ?? 0) === 1) {
            return false;
        }
        $pdo = DB::pdo();
        $pdo->beginTransaction();
        try {
            self::releaseStockInTx($pdo, $order, 'system', '订单删除/取消');
            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    // 事务内释放库存（供取消/删除/状态流转复用，避免嵌套事务）；幂等由 stock_released 标记保证
    public static function releaseStockInTx(PDO $pdo, array $order, string $operator = 'system', string $note = ''): bool
    {
        if ((int)($order['schedule_id'] ?? 0) <= 0 || (int)($order['stock_released'] ?? 0) === 1) {
            return false;
        }
        $people = (int)($order['adult_count'] ?? 0) + (int)($order['child_count'] ?? 0);
        TourSchedule::releaseStock((int)$order['schedule_id'], $people);
        $pdo->prepare("UPDATE web_order SET stock_released = 1 WHERE id = ?")->execute([(int)$order['id']]);
        $fullNote = ($note !== '' ? $note . '；' : '') . '释放预占库存 ' . $people . ' 人';
        OrderLog::add((int)$order['id'], 'release_stock', (string)($order['orderstatus'] ?? ''), (string)($order['orderstatus'] ?? ''), $fullNote, $operator, $pdo);
        return true;
    }

    // 后台订单状态中文与色调（视图渲染用）
    public static function statusMeta(): array
    {
        return [
            '待确认' => ['label' => '待后台确认', 'tone' => 'warn'],
            '未处理' => ['label' => '未处理', 'tone' => 'warn'],
            '已确认' => ['label' => '已确认·待签约', 'tone' => 'info'],
            '已签约' => ['label' => '已签约·待付款', 'tone' => 'info'],
            '已交费' => ['label' => '已付款·待发确认单', 'tone' => 'info'],
            '待出行' => ['label' => '待出行', 'tone' => 'ok'],
            '已完成' => ['label' => '已完成', 'tone' => 'ok'],
            '完成'   => ['label' => '已完成(旧)', 'tone' => 'ok'],
            '已取消' => ['label' => '已取消', 'tone' => 'mute'],
        ];
    }

    // 严格阶段状态机（#291）：
    // 待确认 → 已确认(后台确认) → 已签约(会员签合同) → 已交费(会员付款) → 待出行(后台发确认单) → 已完成
    // 任意非终态可 → 已取消；终态不可流转。跳步由各专用动作的门禁方法拦截。
    public static function allowedTransitions(string $from): array
    {
        return match ($from) {
            '待确认', '未处理' => ['已确认', '已取消'],
            '已确认' => ['已签约', '已取消'],
            '已签约' => ['已交费', '已取消'],
            '已交费' => ['待出行', '已取消'],
            '待出行' => ['已完成', '已取消'],
            default => [],
        };
    }

    // 流程时限（小时）：后台可配，默认 24，限制 1–720
    public static function flowHours(string $key): int
    {
        $def = 24;
        $v = (int)Setting::get($key, (string)$def);
        if ($v < 1) { $v = $def; }
        if ($v > 720) { $v = 720; }
        return $v;
    }

    // 班期线路单走严格预订流程；签证/定制/无班期旧单保留原有宽松路径
    public static function isBookable(array $order): bool
    {
        return (int)($order['schedule_id'] ?? 0) > 0;
    }

    // 纳入「预订 → 后台确认 → 签合同 → 付款 → 发确认单」严格流程的订单：
    // 旅游班期单（schedule_id>0）+ 签证单（ordertype=visa）。
    // 注意：班期/库存/算价/超时等仍以 isBookable()（schedule_id>0）为准；本方法只用于流程门禁与状态推进。
    public static function strictFlow(array $order): bool
    {
        return ($order['ordertype'] ?? '') === 'visa' || (int)($order['schedule_id'] ?? 0) > 0;
    }

    // 后台订单筛选条件（adminList / 订单导出 / 流水导出共用）；返回 [whereSql, params]。
    // 约定表别名：o=web_order、p=pro_data（流水导出时 order_payment 用 pay 别名，避免与 p 冲突）。
    private static function adminFilterWhere(array $filter): array
    {
        $where = '1=1';
        $params = [];
        $status = trim((string)($filter['status'] ?? ''));
        if ($status !== '') {
            $where .= ' AND o.orderstatus = ?';
            $params[] = $status;
        }
        $type = trim((string)($filter['type'] ?? ''));
        if ($type === 'line' || $type === 'visa') {
            $where .= ' AND o.ordertype = ?';
            $params[] = $type;
        }
        $kw = trim((string)($filter['kw'] ?? ''));
        if ($kw !== '') {
            $where .= ' AND (o.ordernum LIKE ? OR o.xingming LIKE ? OR o.shouji LIKE ? OR o.dianhua LIKE ? OR p.title LIKE ?)';
            $like = '%' . $kw . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }
        $dateFrom = trim((string)($filter['date_from'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $where .= ' AND o.addtime >= ?';
            $params[] = $dateFrom . ' 00:00:00';
        }
        $dateTo = trim((string)($filter['date_to'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $where .= ' AND o.addtime <= ?';
            $params[] = $dateTo . ' 23:59:59';
        }
        // #300 回收站：trash=1 只看已软删；默认只看正常订单
        if (trim((string)($filter['trash'] ?? '')) === '1') {
            $where .= ' AND o.deleted_at IS NOT NULL';
        } else {
            $where .= ' AND o.deleted_at IS NULL';
        }
        return [$where, $params];
    }

    // 后台订单列表：状态/类型/关键词/日期筛选 + 分页，返回 rows/total/page/perPage/pages
    public static function adminList(array $filter, int $page, int $perPage): array
    {
        $pdo = DB::pdo();
        self::ensureTrashColumns();
        [$where, $params] = self::adminFilterWhere($filter);
        $totalSt = $pdo->prepare("SELECT COUNT(*) FROM web_order o LEFT JOIN pro_data p ON o.proid = p.id WHERE $where");
        $totalSt->execute($params);
        $total = (int)$totalSt->fetchColumn();

        $perPage = max(5, min(100, $perPage));
        $pages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($page, $pages));
        $offset = ($page - 1) * $perPage;
        $st = $pdo->prepare("SELECT o.*, p.title AS tourtitle, p.parentid, m.uinputname AS member_user, m.ushowname AS member_name
            FROM web_order o
            LEFT JOIN pro_data p ON o.proid = p.id
            LEFT JOIN web_datauser m ON o.member_id = m.id
            WHERE $where ORDER BY o.id DESC LIMIT $perPage OFFSET $offset");
        $st->execute($params);
        return ['rows' => $st->fetchAll(), 'total' => $total, 'page' => $page, 'perPage' => $perPage, 'pages' => $pages];
    }

    // 财务对账导出：复用 adminList 筛选口径但不分页（上限 $limit 行），并批量附带每单最近一笔支付流水与成功收/退合计
    public static function adminExportRows(array $filter, int $limit = 10000): array
    {
        $pdo = DB::pdo();
        self::ensureTrashColumns();
        [$where, $params] = self::adminFilterWhere($filter);

        $limit = max(1, min(50000, $limit));
        $st = $pdo->prepare("SELECT o.*, p.title AS tourtitle, m.uinputname AS member_user, m.ushowname AS member_name
            FROM web_order o
            LEFT JOIN pro_data p ON o.proid = p.id
            LEFT JOIN web_datauser m ON o.member_id = m.id
            WHERE $where ORDER BY o.id DESC LIMIT $limit");
        $st->execute($params);
        $rows = $st->fetchAll();

        // 批量取本批订单的支付/退款流水，按订单归组（id 升序）
        $payByOrder = [];
        if ($rows) {
            $ids = array_map(static fn($r) => (int)$r['id'], $rows);
            $in = implode(',', array_fill(0, count($ids), '?'));
            $ps = $pdo->prepare("SELECT * FROM order_payment WHERE order_id IN ($in) ORDER BY id ASC");
            $ps->execute($ids);
            foreach ($ps->fetchAll() as $pay) {
                $payByOrder[(int)$pay['order_id']][] = $pay;
            }
        }
        foreach ($rows as &$r) {
            $list = $payByOrder[(int)$r['id']] ?? [];
            // 最近一笔「成功收款」（kind=pay 且 status=success）；退款/失败流水不计入最近支付
            $lastPay = null;
            $payOk = 0;
            $refundCnt = 0;
            $paySum = 0.0;
            $refundSum = 0.0;
            foreach ($list as $p) {
                $kind = $p['kind'] ?? 'pay';
                $status = (string)($p['status'] ?? '');
                $amt = (float)($p['amount'] ?? 0);
                if ($kind === 'pay' && $status === 'success') {
                    $lastPay = $p;
                    $payOk++;
                    $paySum += $amt;
                } elseif ($kind === 'refund' && $status === 'success') {
                    $refundCnt++;
                    $refundSum += $amt;
                }
            }
            $r['last_payment'] = $lastPay;
            $r['pay_count'] = $payOk;
            $r['refund_count'] = $refundCnt;
            $r['pay_sum'] = number_format($paySum, 2, '.', '');
            $r['refund_sum'] = number_format($refundSum, 2, '.', '');
        }
        unset($r);
        return $rows;
    }

    // 收付款流水明细导出：复用订单筛选口径，JOIN 订单/线路/会员，每笔支付或退款一行
    public static function adminExportPayments(array $filter, int $limit = 50000): array
    {
        $pdo = DB::pdo();
        self::ensureTrashColumns();
        [$where, $params] = self::adminFilterWhere($filter);
        $limit = max(1, min(200000, $limit));
        // 注意：order_payment 别名 pay，pro_data 别名 p（adminFilterWhere 关键词条件引用 p.title）
        $st = $pdo->prepare("SELECT pay.*, o.ordernum, o.orderstatus, o.xingming, o.shouji, o.dianhua, o.member_id,
                m.uinputname AS member_user, m.ushowname AS member_name, p.title AS tourtitle
            FROM order_payment pay
            INNER JOIN web_order o ON pay.order_id = o.id
            LEFT JOIN pro_data p ON o.proid = p.id
            LEFT JOIN web_datauser m ON o.member_id = m.id
            WHERE $where ORDER BY pay.id DESC LIMIT $limit");
        $st->execute($params);
        return $st->fetchAll();
    }

    // 对账汇总：基于筛选订单（含成功收/退流水合计）按日 / 月 / 线路聚合；应收取订单总额，收退以成功流水为准
    public static function adminExportSummary(array $filter): array
    {
        $rows = self::adminExportRows($filter, 50000);
        $byDay = [];
        $byMonth = [];
        $byTour = [];
        $total = ['orders' => 0, 'receivable' => 0.0, 'paid' => 0.0, 'refund' => 0.0];
        $add = static function (array &$bucket, string $key, int $orders, float $recv, float $paid, float $refund): void {
            if (!isset($bucket[$key])) {
                $bucket[$key] = ['key' => $key, 'orders' => 0, 'receivable' => 0.0, 'paid' => 0.0, 'refund' => 0.0];
            }
            $bucket[$key]['orders'] += $orders;
            $bucket[$key]['receivable'] += $recv;
            $bucket[$key]['paid'] += $paid;
            $bucket[$key]['refund'] += $refund;
        };
        foreach ($rows as $o) {
            $recv = (float)(($o['total_amount'] !== '' && $o['total_amount'] !== null) ? $o['total_amount'] : ($o['ordermoney'] ?? 0));
            $paid = (float)($o['pay_sum'] ?? 0);
            $refund = (float)($o['refund_sum'] ?? 0);
            // 合计只按订单累加一次；日/月/线路三个分桶各自累加，避免合计被重复放大
            $total['orders']++;
            $total['receivable'] += $recv;
            $total['paid'] += $paid;
            $total['refund'] += $refund;
            $day = substr((string)($o['addtime'] ?? ''), 0, 10) ?: '未知日期';
            $month = substr((string)($o['addtime'] ?? ''), 0, 7) ?: '未知月份';
            $tour = trim((string)($o['tourtitle'] ?? '')) ?: '未关联线路/旧单';
            $add($byDay, $day, 1, $recv, $paid, $refund);
            $add($byMonth, $month, 1, $recv, $paid, $refund);
            $add($byTour, $tour, 1, $recv, $paid, $refund);
        }
        ksort($byDay);
        ksort($byMonth);
        uasort($byTour, static fn($a, $b) => $b['receivable'] <=> $a['receivable']);
        $fmt = static function (array $b): array {
            return [
                'key' => $b['key'],
                'orders' => $b['orders'],
                'receivable' => number_format($b['receivable'], 2, '.', ''),
                'paid' => number_format($b['paid'], 2, '.', ''),
                'refund' => number_format($b['refund'], 2, '.', ''),
                'net' => number_format($b['paid'] - $b['refund'], 2, '.', ''),
            ];
        };
        return [
            'count' => count($rows),
            'total' => [
                'orders' => $total['orders'],
                'receivable' => number_format($total['receivable'], 2, '.', ''),
                'paid' => number_format($total['paid'], 2, '.', ''),
                'refund' => number_format($total['refund'], 2, '.', ''),
                'net' => number_format($total['paid'] - $total['refund'], 2, '.', ''),
            ],
            'by_day' => array_map($fmt, array_values($byDay)),
            'by_month' => array_map($fmt, array_values($byMonth)),
            'by_tour' => array_map($fmt, array_values($byTour)),
        ];
    }

    // 后台订单详情聚合（订单 + 线路 + 会员）；游客与日志由视图调 OrderTraveler/OrderLog
    public static function adminDetail(int $id): ?array
    {
        $st = DB::pdo()->prepare("SELECT o.*, p.title AS tourtitle, p.parentid, m.uinputname AS member_user, m.ushowname AS member_name
            FROM web_order o
            LEFT JOIN pro_data p ON o.proid = p.id
            LEFT JOIN web_datauser m ON o.member_id = m.id
            WHERE o.id = ?");
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    // 后台状态流转（含取消释放库存）；非法流转抛 RuntimeException
    public static function transitionStatus(int $id, string $to, string $note, string $operator): array
    {
        $order = self::find($id);
        if (!$order) {
            throw new \RuntimeException('订单不存在');
        }
        $from = (string)$order['orderstatus'];
        if (!in_array($to, self::allowedTransitions($from), true)) {
            throw new \RuntimeException('当前状态「' . $from . '」不允许流转到「' . $to . '」');
        }
        $pdo = DB::pdo();
        $pdo->beginTransaction();
        try {
            if ($to === '已取消') {
                self::releaseStockInTx($pdo, $order, $operator, '后台取消订单');
            }
            $pdo->prepare("UPDATE web_order SET orderstatus = ? WHERE id = ?")->execute([$to, $id]);
            $logNote = trim($note) !== '' ? trim($note) : ('后台状态流转：' . $from . ' → ' . $to);
            OrderLog::add($id, $to === '已取消' ? 'cancel' : 'status', $from, $to, $logNote, $operator, $pdo);
            $pdo->commit();
            return ['from' => $from, 'to' => $to];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    // 后台确认并调整人数/附加费：服务端按班期单价重算总额，库存按差额增减，写日志；可顺带推进到已确认
    public static function confirmAdjust(int $id, array $in, string $operator): array
    {
        $order = self::find($id);
        if (!$order) {
            throw new \RuntimeException('订单不存在');
        }
        if ((int)($order['schedule_id'] ?? 0) <= 0) {
            throw new \RuntimeException('该订单为签证/无班期旧单，不支持改人数调库存，请直接调整状态或取消');
        }
        if (in_array((string)$order['orderstatus'], ['已完成', '完成', '已取消'], true)) {
            throw new \RuntimeException('已完成/已取消订单不可改单');
        }
        $sched = TourSchedule::find((int)$order['schedule_id']);
        if (!$sched) {
            throw new \RuntimeException('关联班期不存在，无法改单');
        }

        $adult = max(0, (int)($in['adult_count'] ?? 0));
        $child = max(0, (int)($in['child_count'] ?? 0));
        $people = $adult + $child;
        if ($people <= 0) {
            throw new \RuntimeException('总人数至少为 1（若需取消请走取消操作）');
        }
        $room = max(0, (int)($in['room_count'] ?? 0));
        if ($room > $adult) {
            $room = $adult;
        }
        $insEnabled = (!empty($in['insurance_enabled']) && (float)$sched['insurance_price'] > 0) ? 1 : 0;
        $insCount = $insEnabled ? $people : 0;

        $adultPrice = (float)$sched['adult_price'];
        $childPrice = (float)$sched['child_price'];
        $singleDiff = (float)$sched['single_room_diff'];
        $insPrice = (float)$sched['insurance_price'];
        // 按班期单价重算基础金额；已人工追加的约定费用 extra_fee 保留，避免改人数时被覆盖
        $baseTotal = round($adultPrice * $adult + $childPrice * $child + $singleDiff * $room + $insPrice * $insCount, 2);
        $extraFee = round((float)($order['extra_fee'] ?? 0), 2);
        $total = round($baseTotal + $extraFee, 2);

        $oldPeople = (int)($order['adult_count'] ?? 0) + (int)($order['child_count'] ?? 0);
        $delta = $people - $oldPeople;

        $pdo = DB::pdo();
        $pdo->beginTransaction();
        try {
            if ($delta > 0) {
                if (!TourSchedule::deductStock((int)$sched['id'], $delta)) {
                    throw new \RuntimeException('班期余位不足，无法增加 ' . $delta . ' 人');
                }
            } elseif ($delta < 0) {
                TourSchedule::releaseStock((int)$sched['id'], -$delta);
            }
            $newStatus = (string)$order['orderstatus'];
            if (in_array($newStatus, ['待确认', '未处理'], true)) {
                $newStatus = '已确认';
            }
            $pdo->prepare("UPDATE web_order SET
                adult_count=?, child_count=?, room_count=?, single_room_diff=?, insurance_count=?, insurance_price=?,
                insurance_enabled=?, adult_price=?, child_price=?, total_amount=?, ordermoney=?, renshu=?, orderstatus=?
                WHERE id=?")->execute([
                $adult, $child, $room, number_format($singleDiff, 2, '.', ''), $insCount, number_format($insPrice, 2, '.', ''),
                $insEnabled, number_format($adultPrice, 2, '.', ''), number_format($childPrice, 2, '.', ''),
                number_format($total, 2, '.', ''), number_format($total, 2, '.', ''), (string)$people, $newStatus, $id,
            ]);
            $note = sprintf(
                '后台确认改单：人数 %d→%d（成人%d/儿童%d，单间%d，保险%d）；总额 %s→%s；库存差额 %+d 人；状态→%s',
                $oldPeople, $people, $adult, $child, $room, $insCount,
                $order['total_amount'] ?? ($order['ordermoney'] ?? '0'), number_format($total, 2, '.', ''), $delta, $newStatus
            );
            if ((string)($order['pay_status'] ?? 'unpaid') === 'paid') {
                $note .= '；该单已收款，金额差额请线下核对补退（本轮不自动退款）';
            }
            OrderLog::add($id, 'confirm_adjust', (string)$order['orderstatus'], $newStatus, $note, $operator, $pdo);
            $pdo->commit();
            return ['total' => number_format($total, 2, '.', ''), 'delta' => $delta, 'status' => $newStatus];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    // 后台人工调整订单金额（#292）：付款前可「追加约定费用」或「直接设定应收总额」。
    // 仅未支付、非终态订单可改；已付款单不直接改总额（补收/退款走取消退款或线下），避免账实不符。
    public static function adjustAmount(int $id, array $in, string $operator): array
    {
        $order = self::find($id);
        if (!$order) {
            throw new \RuntimeException('订单不存在');
        }
        $st = (string)($order['orderstatus'] ?? '');
        if (in_array($st, ['已完成', '完成', '已取消'], true)) {
            throw new \RuntimeException('已完成/已取消订单不可调整金额');
        }
        $payStatus = (string)($order['pay_status'] ?? 'unpaid');
        if ($payStatus === 'paid') {
            throw new \RuntimeException('该订单已支付，不能直接修改应收金额；如需差额补收或退款，请走「取消订单」退款或线下核对');
        }
        if ($payStatus === 'refunded') {
            throw new \RuntimeException('该订单已退款，不可调整金额');
        }

        $type = (($in['adjust_type'] ?? 'add') === 'set') ? 'set' : 'add';
        $oldTotal = (float)($order['total_amount'] ?? 0);
        if ($oldTotal <= 0) {
            $oldTotal = (float)($order['ordermoney'] ?? 0);
        }
        $oldExtra = round((float)($order['extra_fee'] ?? 0), 2);
        $amount = round((float)($in['amount'] ?? 0), 2);
        if ($amount < 0) {
            throw new \RuntimeException('金额不能为负数');
        }
        $feeName = trim((string)($in['fee_name'] ?? ''));
        $reason  = trim((string)($in['reason'] ?? ''));

        if ($type === 'add') {
            if ($amount <= 0) {
                throw new \RuntimeException('请填写追加费用金额（大于 0）');
            }
            $newTotal = round($oldTotal + $amount, 2);
            $delta = $amount;
            $label = $feeName !== '' ? $feeName : '额外约定费用';
            $detail = '追加「' . $label . '」¥' . number_format($amount, 2);
        } else {
            if ($amount <= 0) {
                throw new \RuntimeException('请填写调整后的应收总额（大于 0）');
            }
            $newTotal = $amount;
            $delta = round($newTotal - $oldTotal, 2);
            $detail = '直接设定应收总额 ¥' . number_format($newTotal, 2);
        }
        if ($newTotal < 0) {
            throw new \RuntimeException('调整后应收总额不能为负');
        }
        $newExtra = round($oldExtra + $delta, 2);
        $now = date('Y-m-d H:i:s');
        $line = '[' . $now . '] ' . $detail . '（操作人：' . $operator . '）' . ($reason !== '' ? '；说明：' . $reason : '');
        $oldNote = trim((string)($order['extra_fee_note'] ?? ''));
        $newNote = $oldNote !== '' ? $oldNote . "\n" . $line : $line;

        $pdo = DB::pdo();
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE web_order SET total_amount=?, ordermoney=?, extra_fee=?, extra_fee_note=? WHERE id=?")
                ->execute([
                    number_format($newTotal, 2, '.', ''),
                    number_format($newTotal, 2, '.', ''),
                    number_format($newExtra, 2, '.', ''),
                    $newNote,
                    $id,
                ]);
            $logNote = sprintf(
                '后台金额调整：总额 %s→%s（差额 %+s）；附加/约定费用累计 %s；%s',
                number_format($oldTotal, 2, '.', ''),
                number_format($newTotal, 2, '.', ''),
                number_format($delta, 2, '.', ''),
                number_format($newExtra, 2, '.', ''),
                $reason !== '' ? '说明：' . $reason : '无备注'
            );
            OrderLog::add($id, 'amount_adjust', $st, $st, $logNote, $operator, $pdo);
            OrderMessage::add(
                $id,
                (int)($order['member_id'] ?? 0),
                'amount_adjust',
                '订单金额已调整',
                '订单 ' . ($order['ordernum'] ?? ('#' . $id)) . ' 应收金额已调整为 ¥' . number_format($newTotal, 2, '.', '') . '。'
                    . ($reason !== '' ? '说明：' . $reason : '')
            );
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        return ['old_total' => $oldTotal, 'new_total' => $newTotal, 'delta' => $delta, 'extra_fee' => $newExtra];
    }

    // #300 回收站：幂等补齐软删列（运行时自动迁移，不依赖 schema.php 安装脚本）
    private static bool $trashReady = false;
    public static function ensureTrashColumns(): void
    {
        if (DB::isMysql()) {
            return; // MySQL 软删列由 schema_mysql.sql 统一创建，跳过 SQLite PRAGMA/ALTER
        }
        if (self::$trashReady) {
            return;
        }
        self::$trashReady = true;
        $cols = DB::pdo()->query("PRAGMA table_info(web_order)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array('deleted_at', $cols, true)) {
            DB::pdo()->exec("ALTER TABLE web_order ADD COLUMN deleted_at TEXT");
        }
        if (!in_array('deleted_by', $cols, true)) {
            DB::pdo()->exec("ALTER TABLE web_order ADD COLUMN deleted_by TEXT DEFAULT ''");
        }
    }

    // #300 移入回收站（软删）：保留订单/合同/支付/日志与库存占用，可恢复；彻底删除才释放库存
    public static function softDelete(int $id, string $operator = ''): void
    {
        self::ensureTrashColumns();
        $order = self::find($id);
        if (!$order || !empty($order['deleted_at'])) {
            return; // 不存在或已在回收站，幂等
        }
        DB::pdo()->prepare("UPDATE web_order SET deleted_at=?, deleted_by=? WHERE id=?")
            ->execute([date('Y-m-d H:i:s'), $operator, $id]);
    }

    // #300 从回收站恢复订单（状态/库存/关联数据原样保留）
    public static function restore(int $id, string $operator = ''): void
    {
        self::ensureTrashColumns();
        DB::pdo()->prepare("UPDATE web_order SET deleted_at=NULL, deleted_by='' WHERE id=?")->execute([$id]);
    }

    // 彻底删除订单：事务内幂等释放库存 + 级联删除游客/日志/订单
    public static function deleteWithRelease(int $id): void
    {
        $order = self::find($id);
        if (!$order) {
            return;
        }
        $pdo = DB::pdo();
        $pdo->beginTransaction();
        try {
            self::releaseStockInTx($pdo, $order, 'system', '后台删除订单');
            // #302 彻底删除订单时连带清理合同（含物理 PDF），避免残留合同被后续复用 id 的新订单串单；
            // 软删（回收站）不删合同，订单可恢复。支付流水 / 站内消息仍保留留档。
            foreach (Contract::forOrder($id) as $__c) {
                $__cp = Contract::fileAbsolutePath($__c);
                if ($__cp && is_file($__cp)) {
                    @unlink($__cp);
                }
            }
            $pdo->prepare("DELETE FROM contract WHERE order_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM order_traveler WHERE order_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM order_log WHERE order_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM order_voucher WHERE order_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM web_order WHERE id = ?")->execute([$id]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    // 支付成功入账（Mock/真实网关回调共用）：幂等置 pay_status=paid、写支付日志与会员站内消息。
    // 注意：只联动支付状态 pay_status/paid_amount，不自动推进订单状态机 orderstatus（待确认→已确认仍由后台流转）。
    public static function markPaid(int $id, string $paidAmount, string $tradeNo, string $operator = 'system'): array
    {
        $order = self::find($id);
        if (!$order) {
            throw new RuntimeException('订单不存在');
        }
        if (($order['pay_status'] ?? 'unpaid') === 'paid') {
            return ['paid_amount' => (string)($order['paid_amount'] ?? $paidAmount), 'status' => 'paid', 'idempotent' => true];
        }
        $pdo = DB::pdo();
        $amount = number_format((float)$paidAmount, 2, '.', '');
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE web_order SET pay_status='paid', paid_amount=? WHERE id=?")->execute([$amount, $id]);
            // #291 先签后付：严格流程单（旅游班期 / 签证）在「已签约」状态付款成功后推进到「已交费（待发确认单）」
            $payTo = 'paid';
            if (self::strictFlow($order) && (string)($order['orderstatus'] ?? '') === '已签约') {
                $pdo->prepare("UPDATE web_order SET orderstatus='已交费' WHERE id=?")->execute([$id]);
                $payTo = '已交费';
            }
            OrderLog::add($id, 'payment', 'unpaid', $payTo,
                '支付成功：金额 ¥' . $amount . '，渠道单号 ' . ($tradeNo !== '' ? $tradeNo : '—') . '，操作人 ' . $operator,
                $operator, $pdo);
            OrderMessage::add($id, (int)($order['member_id'] ?? 0), 'payment', '支付成功',
                '订单 ' . $order['ordernum'] . ' 已支付 ¥' . $amount . '，我们将尽快为您确认。');
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        return ['paid_amount' => $amount, 'status' => 'paid', 'idempotent' => false];
    }

    // ===== #291 硬门禁流程动作（确认 → 签约 → 付款 → 发确认单 → 完成）=====

    // 后台确认订单（可顺带改人数/价格/库存）：待确认 → 已确认，写确认时间与签约付款时限
    public static function confirmByAdmin(int $id, array $in, string $operator): array
    {
        $order = self::find($id);
        if (!$order) {
            throw new \RuntimeException('订单不存在');
        }
        if (!in_array((string)$order['orderstatus'], ['待确认', '未处理'], true)) {
            throw new \RuntimeException('仅「待后台确认」订单可执行确认，当前状态：' . $order['orderstatus']);
        }
        // 签约付款必须在出发前完成：出发日已过则拒绝确认；付款截止取「确认后时限」与「出发日 00:00」的较早者
        $departDate = trim((string)($order['depart_date'] ?? ''));
        $departTs = $departDate !== '' ? strtotime($departDate) : false;
        if ($departTs !== false && $departTs < time()) {
            throw new \RuntimeException('该单出发日期（' . $departDate . '）已过，不能确认；请取消或调整班期后再操作');
        }
        $payHours = self::flowHours('order_pay_hours');
        $payDeadline = date('Y-m-d H:i:s', time() + $payHours * 3600);
        if ($departTs !== false && $departTs < strtotime($payDeadline)) {
            $payDeadline = date('Y-m-d H:i:s', $departTs);
        }
        if (($order['ordertype'] ?? '') === 'visa') {
            // 签证单：不扣库存、不在线算价，仅推进状态；应收金额由后台「金额调整」在付款前录入
            $res = ['total' => (string)($order['total_amount'] ?? $order['ordermoney'] ?? '0'), 'delta' => 0, 'status' => '已确认'];
            DB::pdo()->prepare("UPDATE web_order SET orderstatus='已确认' WHERE id=?")->execute([$id]);
        } else {
            // 旅游线路单（含班期单；无班期旧单由 confirmAdjust 内部给出明确提示）：复用确认改单，按班期重算/调库存并推进
            $res = self::confirmAdjust($id, $in, $operator);
        }
        DB::pdo()->prepare("UPDATE web_order SET confirmed_at=?, pay_deadline=? WHERE id=?")
            ->execute([date('Y-m-d H:i:s'), $payDeadline, $id]);
        OrderLog::add($id, 'admin_confirm', '待确认', '已确认',
            '后台确认订单，确认后 ' . $payHours . ' 小时内须完成签约与付款（截止 ' . $payDeadline . '）', $operator);
        OrderMessage::add($id, (int)($order['member_id'] ?? 0), 'confirm', '订单已确认',
            '订单 ' . $order['ordernum'] . ' 已由后台确认，请在 ' . $payHours . ' 小时内完成合同签署与付款。');
        return $res;
    }

    // 会员签署合同后推进订单状态：已确认→已签约；若已付款（老单兼容）则直接→已交费
    public static function afterContractSigned(int $id): void
    {
        $order = self::find($id);
        if (!$order) {
            return;
        }
        $st = (string)$order['orderstatus'];
        if ($st === '已确认') {
            if (($order['pay_status'] ?? 'unpaid') === 'paid') {
                DB::pdo()->prepare("UPDATE web_order SET orderstatus='已交费' WHERE id=?")->execute([$id]);
                OrderLog::add($id, 'contract', '已确认', '已交费', '合同签署完成且订单已付款，进入待发确认单', 'member');
            } else {
                DB::pdo()->prepare("UPDATE web_order SET orderstatus='已签约' WHERE id=?")->execute([$id]);
                OrderLog::add($id, 'contract', '已确认', '已签约', '合同签署完成，进入待付款', 'member');
            }
        }
    }

    // 后台发出正式确认单（文字 + 可选 Word）：已签约且已付款 → 待出行；可修改重发
    public static function sendVoucher(int $id, string $content, string $filePath, string $fileName, string $operator): int
    {
        $order = self::find($id);
        if (!$order) {
            throw new \RuntimeException('订单不存在');
        }
        // #302 统一按 order_id + order_no 归属判定有效已签合同，防止残留合同串单
        $signed = Contract::signedForOrder($order);
        if (!$signed) {
            throw new \RuntimeException('会员尚未签署电子合同，不能发出确认单');
        }
        if (($order['pay_status'] ?? 'unpaid') !== 'paid') {
            throw new \RuntimeException('订单尚未付款，不能发出确认单');
        }
        if (!in_array((string)$order['orderstatus'], ['已交费', '待出行'], true)) {
            throw new \RuntimeException('当前状态「' . $order['orderstatus'] . '」不能发出确认单');
        }
        $vid = OrderVoucher::upsert($id, $content, $filePath, $fileName, $operator);
        $now = date('Y-m-d H:i:s');
        DB::pdo()->prepare("UPDATE web_order SET orderstatus='待出行', voucher_sent_at=? WHERE id=?")->execute([$now, $id]);
        OrderLog::add($id, 'voucher_send', (string)$order['orderstatus'], '待出行',
            '后台发出确认单' . ($fileName !== '' ? '（附件：' . $fileName . '）' : '（文字版）'), $operator);
        OrderMessage::add($id, (int)($order['member_id'] ?? 0), 'voucher', '确认单已发出',
            '订单 ' . $order['ordernum'] . ' 的正式确认单已发出，可在订单详情查看/下载。');
        return $vid;
    }

    // 后台完成订单（出行结束）：待出行 → 已完成
    public static function completeOrder(int $id, string $operator): void
    {
        $order = self::find($id);
        if (!$order) {
            throw new \RuntimeException('订单不存在');
        }
        if ((string)$order['orderstatus'] !== '待出行') {
            throw new \RuntimeException('仅「待出行」订单可完成，当前状态：' . $order['orderstatus']);
        }
        DB::pdo()->prepare("UPDATE web_order SET orderstatus='已完成' WHERE id=?")->execute([$id]);
        OrderLog::add($id, 'complete', '待出行', '已完成', '出行结束，后台标记完成', $operator);
    }

    // 统一取消（后台手动 / 超时自动）：释放库存；已付款则登记 Mock 退款流水并置 refunded
    public static function cancelOrder(int $id, string $reason, string $operator = 'system', bool $auto = false): array
    {
        $order = self::find($id);
        if (!$order) {
            throw new \RuntimeException('订单不存在');
        }
        if (in_array((string)$order['orderstatus'], ['已取消', '已完成', '完成'], true)) {
            return ['refunded' => false, 'amount' => '0.00', 'skipped' => true];
        }
        $pdo = DB::pdo();
        $pdo->beginTransaction();
        try {
            self::releaseStockInTx($pdo, $order, $operator, $auto ? '系统超时自动取消' : '后台取消');
            $refunded = false;
            $refundAmount = '0.00';
            if (($order['pay_status'] ?? 'unpaid') === 'paid') {
                $refundAmount = number_format((float)($order['paid_amount'] ?? $order['total_amount'] ?? 0), 2, '.', '');
                $refundNo = 'RF' . date('ymdHis') . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
                OrderPayment::create([
                    'order_id' => $id, 'payment_no' => $refundNo, 'gateway' => 'mock_refund',
                    'kind' => 'refund', 'amount' => $refundAmount, 'status' => 'success',
                    'trade_no' => $refundNo, 'pay_method' => 'mock', 'paid_at' => date('Y-m-d H:i:s'),
                    'operator' => $operator,
                ]);
                $pdo->prepare("UPDATE web_order SET pay_status='refunded', refund_amount=?, refund_at=? WHERE id=?")
                    ->execute([$refundAmount, date('Y-m-d H:i:s'), $id]);
                $refunded = true;
            }
            $pdo->prepare("UPDATE web_order SET orderstatus='已取消' WHERE id=?")->execute([$id]);
            $note = ($auto ? '系统超时自动取消' : '后台取消') . '：' . $reason;
            if ($refunded) {
                $note .= '；已付款 ¥' . $refundAmount . ' 已按 Mock 原路退款登记（真实退款待接入支付网关）';
            }
            OrderLog::add($id, 'cancel', (string)$order['orderstatus'], '已取消', $note, $operator, $pdo);
            OrderMessage::add($id, (int)($order['member_id'] ?? 0), 'cancel', '订单已取消',
                '订单 ' . $order['ordernum'] . ' 已取消。' . ($refunded ? '已付款项将按原路退回（本地模拟）。' : ''));
            $pdo->commit();
            return ['refunded' => $refunded, 'amount' => $refundAmount, 'skipped' => false];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    // 超时扫描（惰性：会员访问限本人；后台全局）。返回实际取消单数
    public static function scanTimeouts(int $memberId = 0): int
    {
        self::ensureTrashColumns();
        $pdo = DB::pdo();
        $now = date('Y-m-d H:i:s');
        $canceled = 0;
        // 1) 后台确认超时：待确认且超过 confirm_deadline
        $sql = "SELECT * FROM web_order WHERE schedule_id > 0 AND orderstatus IN ('待确认','未处理')
                AND deleted_at IS NULL AND confirm_deadline <> '' AND confirm_deadline <= ?";
        $params = [$now];
        if ($memberId > 0) {
            $sql .= " AND member_id = ?";
            $params[] = $memberId;
        }
        $st = $pdo->prepare($sql);
        $st->execute($params);
        foreach ($st->fetchAll() as $o) {
            try {
                self::cancelOrder((int)$o['id'], '后台超过规定时限未确认，系统自动取消', 'system_timeout', true);
                $canceled++;
            } catch (\Throwable $e) {
                error_log('[scanTimeouts confirm] #' . $o['id'] . ': ' . $e->getMessage());
            }
        }
        // 2) 签约付款超时：已确认/已签约且未付款，超过 pay_deadline
        $sql2 = "SELECT * FROM web_order WHERE schedule_id > 0 AND orderstatus IN ('已确认','已签约')
                 AND deleted_at IS NULL AND pay_status='unpaid' AND pay_deadline <> '' AND pay_deadline <= ?";
        $params2 = [$now];
        if ($memberId > 0) {
            $sql2 .= " AND member_id = ?";
            $params2[] = $memberId;
        }
        $st2 = $pdo->prepare($sql2);
        $st2->execute($params2);
        foreach ($st2->fetchAll() as $o) {
            try {
                self::cancelOrder((int)$o['id'], '确认后超过规定时限未完成签约付款，系统自动取消', 'system_timeout', true);
                $canceled++;
            } catch (\Throwable $e) {
                error_log('[scanTimeouts pay] #' . $o['id'] . ': ' . $e->getMessage());
            }
        }
        return $canceled;
    }
}
