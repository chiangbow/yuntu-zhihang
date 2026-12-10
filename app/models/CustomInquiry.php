<?php
// 定制旅游咨询模型（custom_inquiry）：前台「定制旅游」留言板，独立于常规线路订单 web_order。
// 定位：游客/会员提交定制需求 → 后台人工跟进（状态流转 + 跟进备注 + 时间线）→ 确认报名后由后台人工录入新线路，
//       再走常规预订 / 签约 / 付款流程；本模型不直接生成 web_order，避免与线路订单混用。
// #304 新建：独立建表、状态机、跟进备注、软删回收站；converted_tour_id 预留人工录入线路后的关联。
// #400 跟进闭环（2026-12-08）：新增 custom_inquiry_followup 跟进时间线；主表补 next_follow_at / owner_admin_id / owner_name / dup_flag；
//       状态变更、转线路、分配负责人、提交均写流水；支持待跟进/逾期/负责人筛选、顶部统计、批量操作、CSV 导出、同手机查重。
class CustomInquiry
{
    // 咨询状态：new 待处理 / contacted 已联系 / confirmed 已确认报名 / converted 已转线路 / closed 已关闭
    const STATUS = [
        'new'       => '待处理',
        'contacted' => '已联系',
        'confirmed' => '已确认报名',
        'converted' => '已转线路',
        'closed'    => '已关闭',
    ];

    // 跟进时间线类型
    const FOLLOW_TYPE = [
        'note'     => '跟进记录',
        'status'   => '状态变更',
        'convert'  => '转线路',
        'assign'   => '负责人',
        'created'  => '提交咨询',
    ];

    // 跟进方式（备注流水的 channel）
    const CHANNELS = ['电话', '微信', '面谈', '邮件', '短信', '其他'];

    public static function ensureTable(): void
    {
        if (DB::isMysql()) {
            return; // MySQL 表结构由 app/core/schema_mysql.sql 统一创建，跳过 SQLite 方言 DDL
        }
        $pdo = DB::pdo();
        $pdo->exec("CREATE TABLE IF NOT EXISTS custom_inquiry (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            inquiry_no TEXT DEFAULT '',
            member_id INTEGER DEFAULT 0,
            member_user TEXT DEFAULT '',
            name TEXT DEFAULT '',
            phone TEXT DEFAULT '',
            people_count TEXT DEFAULT '',
            destination TEXT DEFAULT '',
            remark TEXT DEFAULT '',
            status TEXT DEFAULT 'new',
            admin_note TEXT DEFAULT '',
            converted_tour_id INTEGER DEFAULT 0,
            converted_at TEXT,
            handled_by TEXT DEFAULT '',
            created_at TEXT,
            updated_at TEXT,
            deleted_at TEXT
        )");
        $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_custom_inquiry_no ON custom_inquiry(inquiry_no)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_custom_inquiry_status ON custom_inquiry(status)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_custom_inquiry_deleted ON custom_inquiry(deleted_at)");

        // #400 增量补列（幂等；旧库已存在则跳过）
        $cols = $pdo->query("PRAGMA table_info(custom_inquiry)")->fetchAll(PDO::FETCH_COLUMN, 1);
        foreach ([
            'next_follow_at' => "TEXT DEFAULT ''",
            'owner_admin_id' => "INTEGER DEFAULT 0",
            'owner_name'     => "TEXT DEFAULT ''",
            'dup_flag'       => "INTEGER DEFAULT 0",
        ] as $col => $ddl) {
            if (!in_array($col, $cols, true)) {
                $pdo->exec("ALTER TABLE custom_inquiry ADD COLUMN $col $ddl");
            }
        }

        // 跟进时间线：每次跟进备注 / 状态流转 / 转线路 / 分配 / 提交都追加一条，永不覆盖
        $pdo->exec("CREATE TABLE IF NOT EXISTS custom_inquiry_followup (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            inquiry_id INTEGER NOT NULL,
            type TEXT DEFAULT 'note',
            channel TEXT DEFAULT '',
            content TEXT DEFAULT '',
            from_status TEXT DEFAULT '',
            to_status TEXT DEFAULT '',
            operator TEXT DEFAULT '',
            next_follow_at TEXT DEFAULT '',
            created_at TEXT
        )");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_cif_inquiry ON custom_inquiry_followup(inquiry_id, id)");

        // #406 F 会员前台进度：跟进流水「对会员可见」标记（1=会员中心可见，0=仅后台内部）
        $fuCols = $pdo->query("PRAGMA table_info(custom_inquiry_followup)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array('visible_to_member', $fuCols, true)) {
            $pdo->exec("ALTER TABLE custom_inquiry_followup ADD COLUMN visible_to_member INTEGER DEFAULT 0");
        }
        // 历史流水回填：提交 / 状态变更 / 转线路默认对会员可见；内部备注(note)、分配(assign)默认隐藏
        $pdo->exec("UPDATE custom_inquiry_followup SET visible_to_member = 1 WHERE visible_to_member = 0 AND type IN ('created','status','convert')");

        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ci_next ON custom_inquiry(next_follow_at)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ci_owner ON custom_inquiry(owner_admin_id)");
    }

    public static function makeNo(): string
    {
        return 'DZ' . date('ymdHis') . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }

    public static function statusMap(): array
    {
        return self::STATUS;
    }

    public static function followTypeMap(): array
    {
        return self::FOLLOW_TYPE;
    }

    // 前台提交定制咨询（游客可提交；登录会员带 member_id / member_user）
    public static function create(array $d): int
    {
        self::ensureTable();
        $now = date('Y-m-d H:i:s');
        $no = trim((string)($d['inquiry_no'] ?? '')) ?: self::makeNo();
        $st = DB::pdo()->prepare("INSERT INTO custom_inquiry
            (inquiry_no, member_id, member_user, name, phone, people_count, destination, remark,
             status, admin_note, converted_tour_id, converted_at, handled_by, created_at, updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $st->execute([
            $no,
            (int)($d['member_id'] ?? 0),
            trim((string)($d['member_user'] ?? '')),
            trim((string)($d['name'] ?? '')),
            trim((string)($d['phone'] ?? '')),
            trim((string)($d['people_count'] ?? '')),
            trim((string)($d['destination'] ?? '')),
            trim((string)($d['remark'] ?? '')),
            'new',
            '',
            0,
            null,
            '',
            $now,
            $now,
        ]);
        $id = (int)DB::pdo()->lastInsertId();
        self::addFollowup($id, 'created', '客户提交定制咨询' . (trim((string)($d['destination'] ?? '')) !== '' ? '，目的地：' . trim((string)$d['destination']) : ''), '系统');
        return $id;
    }

    public static function find(int $id, bool $includeTrash = false): ?array
    {
        self::ensureTable();
        $sql = "SELECT * FROM custom_inquiry WHERE id = ?";
        if (!$includeTrash) {
            $sql .= " AND deleted_at IS NULL";
        }
        $st = DB::pdo()->prepare($sql);
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    // 跟进时间线（最新在前）
    public static function followups(int $id): array
    {
        self::ensureTable();
        $st = DB::pdo()->prepare("SELECT * FROM custom_inquiry_followup WHERE inquiry_id = ? ORDER BY id DESC");
        $st->execute([$id]);
        return $st->fetchAll();
    }

    // 会员前台：本人定制咨询列表（member_id 或 member_user 双匹配，仅未删除）
    public static function memberList(int $memberId, string $memberUser): array
    {
        self::ensureTable();
        $st = DB::pdo()->prepare("SELECT * FROM custom_inquiry WHERE deleted_at IS NULL AND (
                (member_id > 0 AND member_id = ?)
                OR (member_user <> '' AND member_user = ?)
            ) ORDER BY id DESC");
        $st->execute([$memberId, $memberUser]);
        return $st->fetchAll();
    }

    // 会员前台：单条归属校验（越权直链 / 他人咨询返回 null）
    public static function memberFind(int $id, int $memberId, string $memberUser): ?array
    {
        self::ensureTable();
        $st = DB::pdo()->prepare("SELECT * FROM custom_inquiry WHERE id = ? AND deleted_at IS NULL AND (
                (member_id > 0 AND member_id = ?)
                OR (member_user <> '' AND member_user = ?)
            ) LIMIT 1");
        $st->execute([$id, $memberId, $memberUser]);
        $row = $st->fetch();
        return $row ?: null;
    }

    // 会员前台：可见进度时间线（仅 visible_to_member=1，正序：提交 → 最新进度）
    public static function memberFollowups(int $id): array
    {
        self::ensureTable();
        $st = DB::pdo()->prepare("SELECT * FROM custom_inquiry_followup WHERE inquiry_id = ? AND visible_to_member = 1 ORDER BY id ASC");
        $st->execute([$id]);
        return $st->fetchAll();
    }

    // 追加一条时间线流水
    public static function addFollowup(int $id, string $type, string $content, string $operator = '', array $extra = []): int
    {
        self::ensureTable();
        if (!isset(self::FOLLOW_TYPE[$type])) {
            $type = 'note';
        }
        // 可见性：显式 extra['visible'] 优先；否则按类型默认（提交/状态/转线路可见，备注/分配内部）
        $visible = array_key_exists('visible', $extra)
            ? ((int)$extra['visible'] ? 1 : 0)
            : (in_array($type, ['created', 'status', 'convert'], true) ? 1 : 0);
        $st = DB::pdo()->prepare("INSERT INTO custom_inquiry_followup
            (inquiry_id, type, channel, content, from_status, to_status, operator, next_follow_at, visible_to_member, created_at)
            VALUES (?,?,?,?,?,?,?,?,?,?)");
        $st->execute([
            $id,
            $type,
            (string)($extra['channel'] ?? ''),
            $content,
            (string)($extra['from_status'] ?? ''),
            (string)($extra['to_status'] ?? ''),
            $operator,
            (string)($extra['next_follow_at'] ?? ''),
            $visible,
            date('Y-m-d H:i:s'),
        ]);
        $followId = (int)DB::pdo()->lastInsertId();

        // F+：对会员可见的流水，给绑定会员推送站内信（内部 note/assign 不可见，不推）；通知失败不阻断跟进写入
        if ($visible === 1) {
            try {
                $q = DB::pdo()->prepare("SELECT member_id, inquiry_no, destination FROM custom_inquiry WHERE id = ?");
                $q->execute([$id]);
                $inq = $q->fetch();
                $mid = $inq ? (int)($inq['member_id'] ?? 0) : 0;
                if ($mid > 0) {
                    [$title, $body] = self::memberNoticeText($type, $inq ?: [], $content, $extra);
                    OrderMessage::addCustomNotice($mid, $id, $title, $body);
                }
            } catch (\Throwable $e) {
                error_log('[custom_inquiry] member notice: ' . $e->getMessage());
            }
        }
        return $followId;
    }

    // F+：定制咨询会员站内信标题/正文（仅用于对会员可见的流水）
    private static function memberNoticeText(string $type, array $inq, string $content, array $extra): array
    {
        $dest = trim((string)($inq['destination'] ?? ''));
        $destTxt = $dest !== '' ? '（目的地：' . mb_substr($dest, 0, 40) . '）' : '';
        switch ($type) {
            case 'status':
                $to = (string)($extra['to_status'] ?? '');
                $label = self::STATUS[$to] ?? $to;
                return ['定制咨询进度更新', '您的定制咨询' . $destTxt . '当前状态已更新为：' . $label . '。可在会员中心「我的定制咨询」查看详情。'];
            case 'note':
                $body = trim($content) !== '' ? mb_substr(trim($content), 0, 200) : '顾问更新了您的定制咨询进度。';
                return ['定制咨询有新留言', $body . '（可在会员中心「我的定制咨询」查看完整进度）'];
            case 'convert':
                return ['定制咨询已转线路方案', '您的定制咨询' . $destTxt . '已为您生成线路方案，可在会员中心「我的定制咨询」查看并前往预订。'];
            case 'created':
                return ['定制咨询提交成功', '我们已收到您的定制咨询' . $destTxt . '，顾问将尽快与您联系。'];
            default:
                return ['定制咨询有新进展', mb_substr(trim($content), 0, 200) ?: '您的定制咨询有新的进度更新，可在会员中心查看。'];
        }
    }

    // 后台管理员选项（负责人下拉）
    public static function adminOptions(): array
    {
        self::ensureTable();
        return DB::pdo()->query("SELECT id, adminc, ushowname, role FROM sys_admin ORDER BY role DESC, id ASC")->fetchAll();
    }

    // 列表筛选条件构造（adminList 与 exportCsv 共用）
    private static function buildFilter(array $f): array
    {
        $where = [];
        $params = [];
        if (!empty($f['trash'])) {
            $where[] = "deleted_at IS NOT NULL";
        } else {
            $where[] = "deleted_at IS NULL";
        }

        $status = trim((string)($f['status'] ?? ''));
        if ($status !== '' && isset(self::STATUS[$status])) {
            $where[] = "status = ?";
            $params[] = $status;
        }

        $kw = trim((string)($f['kw'] ?? ''));
        if ($kw !== '') {
            $where[] = "(name LIKE ? OR phone LIKE ? OR destination LIKE ? OR inquiry_no LIKE ? OR remark LIKE ? OR admin_note LIKE ?)";
            $like = '%' . $kw . '%';
            array_push($params, $like, $like, $like, $like, $like, $like);
        }

        // 负责人：mine=当前管理员；数字=指定 admin id
        $owner = trim((string)($f['owner'] ?? ''));
        if ($owner === 'mine') {
            $where[] = "owner_admin_id = ?";
            $params[] = (int)($f['owner_id'] ?? 0);
        } elseif ($owner !== '' && ctype_digit($owner)) {
            $where[] = "owner_admin_id = ?";
            $params[] = (int)$owner;
        }

        // 跟进提醒：due=已逾期 / today=今日待跟进 / none=未设下次跟进（均排除已关闭/已转线路）
        $follow = trim((string)($f['follow'] ?? ''));
        $now = date('Y-m-d H:i:s');
        $today = date('Y-m-d');
        if ($follow === 'due') {
            $where[] = "status NOT IN ('closed','converted') AND next_follow_at <> '' AND next_follow_at <= ?";
            $params[] = $now;
        } elseif ($follow === 'today') {
            $where[] = "status NOT IN ('closed','converted') AND substr(next_follow_at,1,10) = ?";
            $params[] = $today;
        } elseif ($follow === 'none') {
            $where[] = "status NOT IN ('closed','converted') AND (next_follow_at = '' OR next_follow_at IS NULL)";
        }

        $wsql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
        $order = 'id DESC';
        if ($follow === 'due' || $follow === 'today') {
            $order = 'next_follow_at ASC, id DESC';
        }
        return [$wsql, $params, $order];
    }

    // 后台列表：支持回收站、状态、关键字、负责人、跟进提醒筛选与分页
    public static function adminList(array $f = []): array
    {
        self::ensureTable();
        [$wsql, $params, $order] = self::buildFilter($f);

        $page = max(1, (int)($f['page'] ?? 1));
        $size = 20;
        $offset = ($page - 1) * $size;

        $cs = DB::pdo()->prepare("SELECT COUNT(*) FROM custom_inquiry $wsql");
        $cs->execute($params);
        $total = (int)$cs->fetchColumn();

        $st = DB::pdo()->prepare("SELECT * FROM custom_inquiry $wsql ORDER BY $order LIMIT $size OFFSET $offset");
        $st->execute($params);
        $rows = $st->fetchAll();

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int)ceil($total / $size))];
    }

    // 列表顶部统计（仅未删除）
    public static function stats(): array
    {
        self::ensureTable();
        $pdo = DB::pdo();
        $today = date('Y-m-d');
        $now = date('Y-m-d H:i:s');
        $base = "deleted_at IS NULL";

        $total = (int)$pdo->query("SELECT COUNT(*) FROM custom_inquiry WHERE $base")->fetchColumn();
        $todayNewSt = $pdo->prepare("SELECT COUNT(*) FROM custom_inquiry WHERE $base AND substr(created_at,1,10) = ?");
        $todayNewSt->execute([$today]);
        $todayNew = (int)$todayNewSt->fetchColumn();

        $dueSt = $pdo->prepare("SELECT COUNT(*) FROM custom_inquiry WHERE $base AND status NOT IN ('closed','converted') AND next_follow_at <> '' AND next_follow_at <= ?");
        $dueSt->execute([$now]);
        $due = (int)$dueSt->fetchColumn();

        $tfSt = $pdo->prepare("SELECT COUNT(*) FROM custom_inquiry WHERE $base AND status NOT IN ('closed','converted') AND substr(next_follow_at,1,10) = ?");
        $tfSt->execute([$today]);
        $todayFollow = (int)$tfSt->fetchColumn();

        $converted = (int)$pdo->query("SELECT COUNT(*) FROM custom_inquiry WHERE $base AND status = 'converted'")->fetchColumn();

        $byStatus = [];
        foreach (self::STATUS as $k => $_v) {
            $st = $pdo->prepare("SELECT COUNT(*) FROM custom_inquiry WHERE $base AND status = ?");
            $st->execute([$k]);
            $byStatus[$k] = (int)$st->fetchColumn();
        }

        return [
            'total'         => $total,
            'today_new'     => $todayNew,
            'due'           => $due,
            'today_follow'  => $todayFollow,
            'converted'     => $converted,
            'conversion_rate' => $total > 0 ? round($converted * 100 / $total, 1) : 0.0,
            'by_status'      => $byStatus,
        ];
    }

    // 状态流转（白名单校验）；变更自动写时间线流水
    public static function updateStatus(int $id, string $status, string $operator = ''): void
    {
        self::ensureTable();
        if (!isset(self::STATUS[$status])) {
            throw new InvalidArgumentException('非法的咨询状态');
        }
        $cur = self::find($id);
        if (!$cur) {
            throw new RuntimeException('定制咨询不存在');
        }
        $old = (string)$cur['status'];
        DB::pdo()->prepare("UPDATE custom_inquiry SET status = ?, handled_by = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL")
            ->execute([$status, $operator, date('Y-m-d H:i:s'), $id]);
        if ($old !== $status) {
            self::addFollowup($id, 'status', '', $operator, ['from_status' => $old, 'to_status' => $status]);
        }
    }

    // 后台跟进备注：追加一条时间线流水，同时覆盖主表 admin_note（兼容列表/旧详情），可设下次跟进时间与方式
    public static function saveNote(int $id, string $note, string $operator = '', string $nextFollowAt = '', string $channel = '', int $visible = 0): void
    {
        self::ensureTable();
        if (!self::find($id)) {
            throw new RuntimeException('定制咨询不存在');
        }
        $note = trim($note);
        $nextFollowAt = trim($nextFollowAt);
        if ($nextFollowAt !== '') {
            $ts = str_replace('T', ' ', $nextFollowAt); // datetime-local: Y-m-dTH:i
            if (strlen($ts) === 16) {
                $ts .= ':00';
            }
            $parsed = strtotime($ts);
            $nextFollowAt = $parsed ? date('Y-m-d H:i:s', $parsed) : '';
        }
        DB::pdo()->prepare("UPDATE custom_inquiry SET admin_note = ?, next_follow_at = ?, handled_by = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL")
            ->execute([$note, $nextFollowAt, $operator, date('Y-m-d H:i:s'), $id]);

        if ($note !== '' || $nextFollowAt !== '') {
            $content = $note !== '' ? $note : ('设置下次跟进时间：' . $nextFollowAt);
            self::addFollowup($id, 'note', $content, $operator, ['channel' => $channel, 'next_follow_at' => $nextFollowAt, 'visible' => $visible ? 1 : 0]);
        }
    }

    // 分配负责人（$adminId=0 表示取消分配）；写时间线
    public static function assignOwner(int $id, int $adminId, string $adminName, string $operator = ''): void
    {
        self::ensureTable();
        if (!self::find($id)) {
            throw new RuntimeException('定制咨询不存在');
        }
        DB::pdo()->prepare("UPDATE custom_inquiry SET owner_admin_id = ?, owner_name = ?, handled_by = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL")
            ->execute([$adminId, $adminName, $operator, date('Y-m-d H:i:s'), $id]);
        $content = $adminId > 0 ? ('分配负责人：' . $adminName) : '取消负责人分配';
        self::addFollowup($id, 'assign', $content, $operator);
    }

    // 批量操作：status 改状态 / assign 分配 / delete 软删；返回成功条数（单条失败跳过）
    public static function batch(array $ids, string $action, string $operator = '', array $extra = []): int
    {
        self::ensureTable();
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($x) => $x > 0)));
        if (!$ids) {
            return 0;
        }
        if (count($ids) > 200) {
            $ids = array_slice($ids, 0, 200);
        }
        $n = 0;
        foreach ($ids as $id) {
            try {
                if ($action === 'status') {
                    self::updateStatus($id, (string)($extra['status'] ?? ''), $operator);
                    $n++;
                } elseif ($action === 'assign') {
                    self::assignOwner($id, (int)($extra['owner_admin_id'] ?? 0), (string)($extra['owner_name'] ?? ''), $operator);
                    $n++;
                } elseif ($action === 'delete') {
                    self::softDelete($id);
                    $n++;
                }
            } catch (\Throwable $e) {
                // 单条非法状态/不存在则跳过，不中断整批
            }
        }
        return $n;
    }

    // 人工录入线路后回填关联，并置为「已转线路」；写时间线
    public static function markConverted(int $id, int $tourId, string $operator = ''): void
    {
        self::ensureTable();
        DB::pdo()->prepare("UPDATE custom_inquiry SET status = 'converted', converted_tour_id = ?, converted_at = ?, handled_by = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL")
            ->execute([$tourId, date('Y-m-d H:i:s'), $operator, date('Y-m-d H:i:s'), $id]);
        self::addFollowup($id, 'convert', '关联并标记为已转线路 #' . $tourId, $operator);
    }

    // 同手机号查重（未关闭/未转线路的线索）；返回最近一条，供前台软拦截
    public static function findDuplicate(string $phone, string $destination = ''): ?array
    {
        self::ensureTable();
        $phone = trim($phone);
        if ($phone === '') {
            return null;
        }
        $st = DB::pdo()->prepare("SELECT * FROM custom_inquiry WHERE phone = ? AND deleted_at IS NULL AND status NOT IN ('closed','converted') ORDER BY id DESC LIMIT 1");
        $st->execute([$phone]);
        $row = $st->fetch();
        return $row ?: null;
    }

    // 按当前筛选导出 CSV（UTF-8 BOM，Excel 直接打开不乱码）
    public static function exportCsv(array $f = []): array
    {
        self::ensureTable();
        [$wsql, $params, $order] = self::buildFilter($f);
        $st = DB::pdo()->prepare("SELECT c.*, (SELECT COUNT(*) FROM custom_inquiry_followup f WHERE f.inquiry_id = c.id) AS follow_count
            FROM custom_inquiry c $wsql ORDER BY $order LIMIT 10000");
        $st->execute($params);
        $rows = $st->fetchAll();

        $header = ['ID', '咨询编号', '提交时间', '联系人', '电话', '出行人数', '目的地', '状态', '负责人', '下次跟进', '最近处理人', '最近更新', '跟进记录数', '留言备注'];
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM
        fputcsv($out, $header, ',', '"', '\\');
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['id'],
                $r['inquiry_no'],
                $r['created_at'],
                $r['name'],
                $r['phone'],
                $r['people_count'],
                $r['destination'],
                self::STATUS[$r['status']] ?? $r['status'],
                $r['owner_name'] ?: '',
                $r['next_follow_at'] ?: '',
                $r['handled_by'],
                $r['updated_at'],
                (int)($r['follow_count'] ?? 0),
                $r['remark'],
            ], ',', '"', '\\');
        }
        rewind($out);
        $csv = (string)stream_get_contents($out);
        fclose($out);

        $stamp = date('Ymd_His');
        return [
            'csv'   => $csv,
            'ascii' => "custom_inquiry_{$stamp}.csv",
            'utf8'  => "定制咨询线索_{$stamp}.csv",
            'count' => count($rows),
        ];
    }

    public static function softDelete(int $id): void
    {
        self::ensureTable();
        DB::pdo()->prepare("UPDATE custom_inquiry SET deleted_at = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL")
            ->execute([date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), $id]);
    }

    public static function restore(int $id): void
    {
        self::ensureTable();
        DB::pdo()->prepare("UPDATE custom_inquiry SET deleted_at = NULL, updated_at = ? WHERE id = ?")
            ->execute([date('Y-m-d H:i:s'), $id]);
    }

    public static function purge(int $id): void
    {
        self::ensureTable();
        DB::pdo()->prepare("DELETE FROM custom_inquiry WHERE id = ?")->execute([$id]);
        DB::pdo()->prepare("DELETE FROM custom_inquiry_followup WHERE inquiry_id = ?")->execute([$id]);
    }
}
