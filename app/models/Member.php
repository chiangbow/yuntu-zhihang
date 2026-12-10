<?php
// 前台会员模型（WEB_DATAUSER）
class Member
{
    public static function attempt(string $user, string $pass): ?array
    {
        self::ensureTrashColumns();
        $st = DB::pdo()->prepare("SELECT * FROM web_datauser WHERE LOWER(uinputname) = LOWER(?) AND deleted_at IS NULL");
        $st->execute([$user]);
        $row = $st->fetch();
        if (!$row) return null;
        // 仅支持哈希校验；不再兼容老站明文直接比对
        $ok = !empty($row['webpassword']) && password_verify($pass, $row['webpassword']);
        if (!$ok) return null;
        // 后台暂停的会员（ustatus=0）禁止登录
        if ((string)($row['ustatus'] ?? '1') === '0') return null;
        return $row;
    }

    public static function find(string $user): ?array
    {
        self::ensureTrashColumns();
        $st = DB::pdo()->prepare("SELECT * FROM web_datauser WHERE LOWER(uinputname) = LOWER(?) AND deleted_at IS NULL");
        $st->execute([$user]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function findById(int $id): ?array
    {
        $st = DB::pdo()->prepare("SELECT * FROM web_datauser WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    // #299 回收站：幂等补齐软删列（运行时自动迁移，不依赖 schema.php 安装脚本）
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
        $cols = DB::pdo()->query("PRAGMA table_info(web_datauser)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array('deleted_at', $cols, true)) {
            DB::pdo()->exec("ALTER TABLE web_datauser ADD COLUMN deleted_at TEXT");
        }
        if (!in_array('deleted_by', $cols, true)) {
            DB::pdo()->exec("ALTER TABLE web_datauser ADD COLUMN deleted_by TEXT DEFAULT ''");
        }
    }

    // 保存会员资料（不含密码）
    public static function profile(int $id, array $in): void
    {
        DB::pdo()->prepare("UPDATE web_datauser SET
            ushowname=?, dianhua=?, shouji=?, youxiang=?, zhengjian=?, zhengjianhao=?,
            xingbie=?, chusheng=?, dizhi=?, youbian=?, jieshao=?,
            chuanzhen=?, qqhao=?, msnhao=?, zhiye=?, xueli=?, hunyin=?, imgpath=?
            WHERE id=?")->execute([
            $in['ushowname'] ?? '', $in['dianhua'] ?? '', $in['shouji'] ?? '', $in['youxiang'] ?? '',
            $in['zhengjian'] ?? '', $in['zhengjianhao'] ?? '', $in['xingbie'] ?? '保密',
            $in['chusheng'] ?? '', $in['dizhi'] ?? '', $in['youbian'] ?? '', $in['jieshao'] ?? '',
            $in['chuanzhen'] ?? '', $in['qqhao'] ?? '', $in['msnhao'] ?? '',
            $in['zhiye'] ?? '', $in['xueli'] ?? '', $in['hunyin'] ?? '保密',
            $in['imgpath'] ?? '', $id,
        ]);
    }

    // 修改密码：校验旧密码，返回错误数组
    public static function changePassword(int $id, string $old, string $new, string $confirm): array
    {
        $err = [];
        $row = self::findById($id);
        if (!$row) return ['用户不存在'];
        $ok = !empty($row['webpassword']) && password_verify($old, $row['webpassword']);
        if (!$ok) $err[] = '旧密码不正确';
        if (strlen($new) < 6) $err[] = '新密码至少 6 位';
        if ($new !== $confirm) $err[] = '两次输入的新密码不一致';
        if ($err) return $err;
        DB::pdo()->prepare("UPDATE web_datauser SET webpassword=? WHERE id=?")
            ->execute([password_hash($new, PASSWORD_DEFAULT), $id]);
        return [];
    }

    // 前台会员注册内置保留用户名（仅拦会员注册；后台管理员账号不受此限），匹配时统一转小写
    const RESERVED_USERNAMES = [
        'admin', 'administrator', 'superadmin', 'root', 'sysadmin', 'system', 'sa',
        'manager', 'test', 'guest', 'user', 'support', 'service', 'official',
        'www', 'ftp', 'mail', 'postmaster', 'webmaster', 'hostmaster', 'operator',
        'nobody', 'info', 'help', 'admin1', 'demo', 'example', 'null', 'undefined',
    ];

    // 保留名命中（大小写不敏感）：内置常量兜底 + 后台自定义（sys_setting.member_reserved_names）合并校验
    public static function reservedNameExists(string $name): bool
    {
        $name = strtolower(trim($name));
        if ($name === '') {
            return false;
        }
        if (in_array($name, self::RESERVED_USERNAMES, true)) {
            return true;
        }
        $custom = Setting::parseReservedNames((string)Setting::get('member_reserved_names', ''));
        return in_array($name, $custom, true);
    }

    // 内置保留名清单（后台只读展示用）
    public static function reservedNamesBuiltin(): array
    {
        return self::RESERVED_USERNAMES;
    }

    // 后台自定义保留名清单（后台回显 / 校验用）
    public static function reservedNamesCustom(): array
    {
        return Setting::parseReservedNames((string)Setting::get('member_reserved_names', ''));
    }

    // 用户名是否与后台管理员账号重名（大小写不敏感）；会员注册时拦截，防止冒充/混淆后台账号
    public static function adminNameExists(string $name): bool
    {
        $name = trim($name);
        if ($name === '') {
            return false;
        }
        $st = DB::pdo()->prepare("SELECT COUNT(*) FROM sys_admin WHERE LOWER(adminc) = LOWER(?)");
        $st->execute([$name]);
        return (int)$st->fetchColumn() > 0;
    }

    public static function register(array $in): array
    {
        $errors = [];
        $inputName = trim((string)($in['uinputname'] ?? ''));
        if ($inputName === '') {
            $errors[] = '请填写登录账号';
        } elseif (self::find($inputName)) {
            $errors[] = '该账号已被注册';
        }
        // 与后台管理员账号重名（大小写不敏感）优先提示；命中管理员时不再重复提示内置保留名
        $adminDup = self::adminNameExists($inputName);
        if ($adminDup) {
            $errors[] = '该用户名已被占用，请更换其他用户名';
        } elseif (self::reservedNameExists($inputName)) {
            $errors[] = '该用户名为系统保留名称，不可注册，请更换其他用户名';
        }
        if (strlen($in['webpassword'] ?? '') < 6) $errors[] = '密码至少 6 位';
        if (($in['webpassword'] ?? '') !== ($in['upassword'] ?? '')) $errors[] = '两次输入的密码不一致';
        if (trim($in['shouji'] ?? '') === '' && trim($in['dianhua'] ?? '') === '') $errors[] = '手机或电话至少填一项';
        if (!empty($in['youxiang']) && !filter_var($in['youxiang'], FILTER_VALIDATE_EMAIL)) $errors[] = '邮箱格式不正确';
        if ($errors) return $errors;

        $pdo = DB::pdo();
        $st = $pdo->prepare("INSERT INTO web_datauser
            (webuserid,uinputname,ushowname,webpassword,ukind,ustatus,addtime,
             dianhua,shouji,youxiang,zhengjian,zhengjianhao,xingbie,dizhi,youbian,jieshao)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $st->execute([
            $in['uinputname'], $in['uinputname'], ($in['ushowname'] ?? '') ?: $in['uinputname'],
            password_hash($in['webpassword'], PASSWORD_DEFAULT), 'member', '1', date('Y-m-d H:i:s'),
            $in['dianhua'] ?? '', $in['shouji'] ?? '', $in['youxiang'] ?? '',
            $in['zhengjian'] ?? '', $in['zhengjianhao'] ?? '', $in['xingbie'] ?? '',
            $in['dizhi'] ?? '', $in['youbian'] ?? '', $in['jieshao'] ?? '',
        ]);
        return [];
    }

    public static function login(array $row): void
    {
        session_regenerate_id(true); // 登录成功更换会话 ID，防会话固定
        $_SESSION['member_id'] = $row['id'];
        $_SESSION['member_user'] = $row['uinputname'];
        $_SESSION['member_name'] = $row['ushowname'];
    }

    public static function logout(): void
    {
        unset($_SESSION['member_id'], $_SESSION['member_user'], $_SESSION['member_name']);
    }

    public static function check(): bool
    {
        return !empty($_SESSION['member_id']);
    }

    // ================= 后台会员管理（#276） =================

    // 后台会员列表：关键词（账号/昵称/手机/电话/邮箱）+ 状态筛选 + 分页
    public static function adminList(array $filter, int $page, int $perPage): array
    {
        $where = '1=1';
        $params = [];
        $kw = trim((string)($filter['kw'] ?? ''));
        if ($kw !== '') {
            $where .= ' AND (uinputname LIKE ? OR ushowname LIKE ? OR shouji LIKE ? OR dianhua LIKE ? OR youxiang LIKE ?)';
            $like = '%' . $kw . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }
        $status = trim((string)($filter['status'] ?? ''));
        if ($status === '1' || $status === '0') {
            $where .= ' AND ustatus = ?';
            $params[] = $status;
        }
        // #299 回收站：trash=1 只看已软删；默认只看正常会员
        self::ensureTrashColumns();
        if (trim((string)($filter['trash'] ?? '')) === '1') {
            $where .= ' AND deleted_at IS NOT NULL';
        } else {
            $where .= ' AND deleted_at IS NULL';
        }
        $pdo = DB::pdo();
        $cnt = $pdo->prepare("SELECT COUNT(*) FROM web_datauser WHERE $where");
        $cnt->execute($params);
        $totalRows = (int)$cnt->fetchColumn();
        $page = max(1, $page);
        $perPage = max(1, $perPage);
        $offset = ($page - 1) * $perPage;
        $st = $pdo->prepare("SELECT w.*, (SELECT COUNT(*) FROM web_order o WHERE o.member_id = w.id OR o.webuserid = w.uinputname) AS order_count
            FROM web_datauser w WHERE $where ORDER BY w.id DESC LIMIT $perPage OFFSET $offset");
        $st->execute($params);
        return ['rows' => $st->fetchAll(), 'total' => $totalRows, 'page' => $page, 'perPage' => $perPage];
    }

    // 后台会员详情：会员行 + 其订单（member_id 或 webuserid 匹配）+ 订单数/已付汇总
    public static function adminDetail(int $id): ?array
    {
        $m = self::findById($id);
        if (!$m) return null;
        $pdo = DB::pdo();
        $st = $pdo->prepare("SELECT * FROM web_order WHERE member_id = ? OR webuserid = ? ORDER BY id DESC");
        $st->execute([$id, (string)$m['uinputname']]);
        $orders = $st->fetchAll();
        $paidCount = 0;
        $paidAmount = 0.0;
        foreach ($orders as $o) {
            if (($o['pay_status'] ?? 'unpaid') === 'paid') {
                $paidCount++;
                $paidAmount += (float)($o['paid_amount'] ?: ($o['total_amount'] ?: $o['ordermoney']));
            }
        }
        $m['orders'] = $orders;
        $m['order_count'] = count($orders);
        $m['paid_count'] = $paidCount;
        $m['paid_amount'] = number_format($paidAmount, 2, '.', '');
        return $m;
    }

    // 后台编辑会员资料（不含登录账号/密码/状态；登录账号不可改，避免订单归属断裂）
    public static function adminUpdate(int $id, array $in): array
    {
        if (!self::findById($id)) return ['会员不存在'];
        $errors = [];
        $youxiang = trim((string)($in['youxiang'] ?? ''));
        if ($youxiang !== '' && !filter_var($youxiang, FILTER_VALIDATE_EMAIL)) $errors[] = '邮箱格式不正确';
        $shouji = trim((string)($in['shouji'] ?? ''));
        if ($shouji !== '' && !preg_match('/^[0-9+\-\s]{6,20}$/', $shouji)) $errors[] = '手机号格式不正确';
        if ($errors) return $errors;
        DB::pdo()->prepare("UPDATE web_datauser SET
            ushowname=?, dianhua=?, shouji=?, youxiang=?, zhengjian=?, zhengjianhao=?,
            xingbie=?, chusheng=?, dizhi=?, youbian=?, zhiye=?, xueli=?, hunyin=?, jieshao=?
            WHERE id=?")->execute([
            trim((string)($in['ushowname'] ?? '')),
            trim((string)($in['dianhua'] ?? '')),
            $shouji,
            $youxiang,
            trim((string)($in['zhengjian'] ?? '')),
            trim((string)($in['zhengjianhao'] ?? '')),
            trim((string)($in['xingbie'] ?? '保密')),
            trim((string)($in['chusheng'] ?? '')),
            trim((string)($in['dizhi'] ?? '')),
            trim((string)($in['youbian'] ?? '')),
            trim((string)($in['zhiye'] ?? '')),
            trim((string)($in['xueli'] ?? '')),
            trim((string)($in['hunyin'] ?? '保密')),
            trim((string)($in['jieshao'] ?? '')),
            $id,
        ]);
        return [];
    }

    // 暂停/启用会员（ustatus：1 启用 / 0 暂停）
    public static function adminSetStatus(int $id, string $status): void
    {
        $status = $status === '1' ? '1' : '0';
        DB::pdo()->prepare("UPDATE web_datauser SET ustatus=? WHERE id=?")->execute([$status, $id]);
    }

    // 后台重置会员密码
    public static function adminResetPassword(int $id, string $newPass): array
    {
        if (!self::findById($id)) return ['会员不存在'];
        if (strlen($newPass) < 6) return ['新密码至少 6 位'];
        DB::pdo()->prepare("UPDATE web_datauser SET webpassword=? WHERE id=?")
            ->execute([password_hash($newPass, PASSWORD_DEFAULT), $id]);
        return [];
    }

    // #299 移入回收站（软删）：保留会员行与订单归属，可在回收站恢复；有订单也允许软删
    public static function adminDelete(int $id, string $operator = ''): void
    {
        self::ensureTrashColumns();
        $m = self::findById($id);
        if (!$m || !empty($m['deleted_at'])) {
            return; // 不存在或已在回收站，幂等
        }
        DB::pdo()->prepare("UPDATE web_datauser SET deleted_at=?, deleted_by=? WHERE id=?")
            ->execute([date('Y-m-d H:i:s'), $operator, $id]);
    }

    // #299 从回收站恢复会员
    public static function adminRestore(int $id, string $operator = ''): void
    {
        self::ensureTrashColumns();
        DB::pdo()->prepare("UPDATE web_datauser SET deleted_at=NULL, deleted_by='' WHERE id=?")->execute([$id]);
    }

    // #299 彻底删除会员（物理）：名下有订单/电子合同/定制咨询时拒绝，避免业务归属断裂；
    // 无业务关联时清理站内消息/重置令牌/通知留痕等临时附属数据，删除后回退自增序列以释放 ID。
    // 注意：后台普通“删除”走 adminDelete() 软删进回收站，行保留、ID 不释放（可恢复）；只有本方法物理删才释放。
    public static function adminPurge(int $id): void
    {
        self::ensureTrashColumns();
        $m = self::findById($id);
        if (!$m) {
            return;
        }
        $pdo = DB::pdo();
        $name = (string)$m['uinputname'];

        // 1) 业务归属保护：订单 / 电子合同 / 定制咨询存在时拒绝物理删除（有留存与归属价值，不静默删）
        $st = $pdo->prepare("SELECT COUNT(*) FROM web_order WHERE member_id = ? OR webuserid = ?");
        $st->execute([$id, $name]);
        if ((int)$st->fetchColumn() > 0) {
            throw new RuntimeException('该会员名下有订单，不能彻底删除；请先处理订单，或保留在回收站');
        }
        if (self::tableExists('contract')) {
            $st = $pdo->prepare("SELECT COUNT(*) FROM contract WHERE member_id = ?");
            $st->execute([$id]);
            if ((int)$st->fetchColumn() > 0) {
                throw new RuntimeException('该会员名下有电子合同，不能彻底删除；请先处理合同，或保留在回收站');
            }
        }
        if (self::tableExists('custom_inquiry')) {
            $st = $pdo->prepare("SELECT COUNT(*) FROM custom_inquiry WHERE member_id = ?");
            $st->execute([$id]);
            if ((int)$st->fetchColumn() > 0) {
                throw new RuntimeException('该会员有定制旅游咨询记录，不能彻底删除；请先处理咨询，或保留在回收站');
            }
        }

        // 2) 清理纯附属/临时数据（无业务留存价值，避免尾部 ID 复用时被新会员继承）
        $pdo->prepare("DELETE FROM order_message WHERE member_id = ?")->execute([$id]);
        if (self::tableExists('member_reset_token')) {
            $pdo->prepare("DELETE FROM member_reset_token WHERE member_id = ?")->execute([$id]);
        }
        if (self::tableExists('notify_log')) {
            $pdo->prepare("DELETE FROM notify_log WHERE member_id = ?")->execute([$id]);
        }

        // 3) 物理删除会员主行
        $pdo->prepare("DELETE FROM web_datauser WHERE id = ?")->execute([$id]);

        // 4) 回退自增序列，释放 ID（删最大 ID / 清空后，下一个新会员从 max+1 或 1 开始）
        self::resetIdSequence();
    }

    /**
     * 物理删除会员后回退 web_datauser 自增序列：
     * - MySQL：AUTO_INCREMENT 置为当前 MAX(id)+1（表空为 1）；
     * - SQLite：建表为 INTEGER PRIMARY KEY（无 AUTOINCREMENT）时本就按 max(rowid)+1 分配，无需处理；
     *   若旧库残留 sqlite_sequence 行（曾用 AUTOINCREMENT），则同步回退到 MAX(id)，表空删行。
     * 仅回退尾部序列，不回填中间空洞、不重排存量 ID（主键复用在有订单/合同/审计/签署文件时存在串号风险）。
     */
    public static function resetIdSequence(): void
    {
        $pdo = DB::pdo();
        $maxId = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM web_datauser")->fetchColumn();
        if (DB::isMysql()) {
            $pdo->exec("ALTER TABLE web_datauser AUTO_INCREMENT = " . ($maxId + 1));
            return;
        }
        // SQLite：仅当 sqlite_sequence 表存在且含 web_datauser 序列行时才需要回退
        $hasSeqTable = (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='sqlite_sequence'")->fetchColumn();
        if (!$hasSeqTable) {
            return;
        }
        $st = $pdo->prepare("SELECT seq FROM sqlite_sequence WHERE name = 'web_datauser'");
        $st->execute();
        if ($st->fetchColumn() === false) {
            return; // 无 AUTOINCREMENT 序列行，max(rowid)+1 天然正确
        }
        if ($maxId > 0) {
            $pdo->prepare("UPDATE sqlite_sequence SET seq = ? WHERE name = 'web_datauser'")->execute([$maxId]);
        } else {
            $pdo->exec("DELETE FROM sqlite_sequence WHERE name = 'web_datauser'");
        }
    }

    /** 表是否存在（兼容 SQLite / MySQL，用于运行时按需建表的附属表容错） */
    private static function tableExists(string $table): bool
    {
        $pdo = DB::pdo();
        if (DB::isMysql()) {
            $db = (string)$pdo->query("SELECT DATABASE()")->fetchColumn();
            $st = $pdo->prepare("SELECT 1 FROM information_schema.tables WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? LIMIT 1");
            $st->execute([$db, $table]);
            return (bool)$st->fetchColumn();
        }
        $st = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1");
        $st->execute([$table]);
        return (bool)$st->fetchColumn();
    }

    // 后台会员消息下拉：未软删会员（含暂停，视图中标注），按 id 倒序
    public static function adminOptions(): array
    {
        self::ensureTrashColumns();
        return DB::pdo()->query("SELECT id,ushowname,uinputname,shouji,ustatus FROM web_datauser
            WHERE deleted_at IS NULL ORDER BY id DESC")->fetchAll();
    }

    // 群发对象：正常启用（ustatus=1）且未软删的会员 ID
    public static function activeIdsForBroadcast(): array
    {
        self::ensureTrashColumns();
        $st = DB::pdo()->query("SELECT id FROM web_datauser
            WHERE deleted_at IS NULL AND ustatus = '1' ORDER BY id");
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    // ================= 前台会员自助找回密码（A：邮箱重置链接） =================

    // 重置令牌表（SQLite 自动建表；线上 MySQL 需另建对应表）
    public static function ensureResetTable(): void
    {
        if (DB::isMysql()) {
            return; // MySQL 表结构由 app/core/schema_mysql.sql 统一创建，跳过 SQLite 方言 DDL
        }
        DB::pdo()->exec("CREATE TABLE IF NOT EXISTS member_reset_token (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            member_id INTEGER NOT NULL,
            token_hash TEXT NOT NULL,
            expires_at TEXT NOT NULL,
            used INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL,
            ip TEXT NOT NULL DEFAULT ''
        )");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_mrt_member ON member_reset_token(member_id)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_mrt_token ON member_reset_token(token_hash)");
    }

    // 生成一次性重置令牌：作废旧令牌，返回明文 token（仅本次返回，库内只存哈希）
    public static function createResetToken(int $memberId, string $ip): array
    {
        self::ensureResetTable();
        $pdo = DB::pdo();
        $pdo->prepare("UPDATE member_reset_token SET used=1 WHERE member_id=? AND used=0")->execute([$memberId]);
        $token = bin2hex(random_bytes(32)); // 64 位随机串
        $now = time();
        $expires = date('Y-m-d H:i:s', $now + 1800); // 30 分钟有效
        $st = $pdo->prepare("INSERT INTO member_reset_token (member_id,token_hash,expires_at,used,created_at,ip) VALUES (?,?,?,0,?,?)");
        $st->execute([$memberId, hash('sha256', $token), $expires, date('Y-m-d H:i:s', $now), $ip]);
        return ['token' => $token, 'expires_at' => $expires];
    }

    // 按明文 token 查有效记录（未使用、未过期）
    public static function findValidResetToken(string $token): ?array
    {
        self::ensureResetTable();
        $token = trim($token);
        if ($token === '') return null;
        $st = DB::pdo()->prepare("SELECT * FROM member_reset_token WHERE token_hash=? AND used=0 ORDER BY id DESC LIMIT 1");
        $st->execute([hash('sha256', $token)]);
        $row = $st->fetch();
        if (!$row) return null;
        if (strtotime((string)$row['expires_at']) < time()) return null;
        return $row;
    }

    // 消费令牌并重置密码：成功返回 []，失败返回错误数组
    public static function resetPasswordByToken(string $token, string $newPassword, string $confirm): array
    {
        $row = self::findValidResetToken($token);
        if (!$row) return ['重置链接无效或已过期，请重新申请'];
        if (strlen($newPassword) < 6) return ['新密码至少 6 位'];
        if ($newPassword !== $confirm) return ['两次输入的新密码不一致'];
        $pdo = DB::pdo();
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE web_datauser SET webpassword=? WHERE id=?")
                ->execute([password_hash($newPassword, PASSWORD_DEFAULT), (int)$row['member_id']]);
            // 该会员所有未用令牌一次性作废
            $pdo->prepare("UPDATE member_reset_token SET used=1 WHERE member_id=? AND used=0")
                ->execute([(int)$row['member_id']]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            return ['重置失败，请稍后重试'];
        }
        return [];
    }

    // 同会员最近 $seconds 内已生成令牌次数（冷却/频次）
    public static function recentResetCount(int $memberId, int $seconds): int
    {
        self::ensureResetTable();
        $since = date('Y-m-d H:i:s', time() - $seconds);
        $st = DB::pdo()->prepare("SELECT COUNT(*) FROM member_reset_token WHERE member_id=? AND created_at >= ?");
        $st->execute([$memberId, $since]);
        return (int)$st->fetchColumn();
    }

    // 同 IP 最近 $seconds 内请求次数（防刷邮件）
    public static function ipResetCount(string $ip, int $seconds): int
    {
        self::ensureResetTable();
        if ($ip === '') return 0;
        $since = date('Y-m-d H:i:s', time() - $seconds);
        $st = DB::pdo()->prepare("SELECT COUNT(*) FROM member_reset_token WHERE ip=? AND created_at >= ?");
        $st->execute([$ip, $since]);
        return (int)$st->fetchColumn();
    }
}
