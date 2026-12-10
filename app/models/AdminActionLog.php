<?php
// 后台管理员操作日志（admin_action_log）
// 记录后台写操作（保存/删除/上传/权限变更等）与登录留痕，供安全审计与追责。
// 权限：仅超级管理员可查看/导出（Auth::can('admin_log')，已加入 SUPER_ONLY_SECTIONS）；
//       删除/清空仅应急超管（Auth::isEmergencyAdmin()，隐藏 administrator），
//       普通超管（role=super 但 emergency=0）也只能查看/导出，不能删除。
// 应急口径（2026-12-08）：应急超管（emergency=1）成功登录后的操作不写入本日志（recordFromRequest/recordLogin 入口跳过），
//       列表/计数/CSV 导出统一过滤 is_emergency=1（历史行保留在库但不展示，可逆）；登录失败（未认证）仍留痕。
class AdminActionLog
{
    // 动作 => [模块, 中文动作名]；未登记动作按 do 原文记录，模块归 other
    const ACTION_MAP = [
        // 管理员 / 权限
        'admin_save' => ['admins', '保存管理员账号'],
        'admin_del' => ['admins', '删除管理员账号'],
        'admin_password' => ['admins', '修改自身密码'],
        // 栏目 / 分类 / 菜单
        'section_save' => ['sections', '保存栏目'],
        'section_add' => ['sections', '新增栏目'],
        'section_del' => ['sections', '删除栏目'],
        'section_move' => ['sections', '移动栏目'],
        'menu_move' => ['sections', '移动菜单'],
        'cat_save' => ['categories', '保存线路分类'],
        'cat_del' => ['categories', '删除线路分类'],
        'ground_config_save' => ['categories', '保存线路分类配置'],
        // 站点 / 系统设置
        'setting_save' => ['settings', '保存站点设置'],
        'reset_site' => ['settings', '重置站点设置'],
        'other_save' => ['other', '保存其他设置'],
        'smtp_save' => ['other', '保存SMTP配置'],
        'smtp_test' => ['other', '测试SMTP'],
        'pixabay_save' => ['other', '保存Pixabay配置'],
        'pixabay_test' => ['other', '测试Pixabay'],
        'notify_save' => ['other', '保存通知配置'],
        'layout_save' => ['layout', '保存页面排版'],
        'layout_publish' => ['layout', '发布页面排版'],
        'layout_restore' => ['layout', '恢复页面排版'],
        // 首页导航弹层
        'navflyout_save' => ['navflyout', '保存导航弹层'],
        'navflyout_img_upload' => ['navflyout', '上传导航弹层图片'],
        'navflyout_img_del' => ['navflyout', '删除导航弹层图片'],
        'navflyout_links_save' => ['navflyout', '保存导航弹层链接'],
        'navflyout_reset' => ['navflyout', '重置导航弹层'],
        'navflyout_sync_ground' => ['navflyout', '同步导航地名'],
        // 线路
        'tour_save' => ['tours', '保存线路'],
        'tour_del' => ['tours', '删除线路'],
        'tour_img_del' => ['tours', '删除线路图片'],
        'tour_cover_del' => ['tours', '删除线路封面'],
        'file_del' => ['tours', '删除线路附件'],
        'tour_bulk_del' => ['tours', '批量删除线路'],
        'tour_bulk_move' => ['tours', '批量移动线路'],
        'tour_recommend' => ['recommend', '设置线路推荐'],
        'tour_top' => ['recommend', '设置线路置顶'],
        // 资讯
        'news_save' => ['news', '保存资讯'],
        'news_del' => ['news', '删除资讯'],
        'news_bulk_del' => ['news', '批量删除资讯'],
        'news_bulk_move' => ['news', '批量移动资讯'],
        // 订单
        'order_status' => ['orders', '变更订单状态'],
        'order_transition' => ['orders', '订单状态流转'],
        'order_confirm_adjust' => ['orders', '确认金额调整'],
        'order_del' => ['orders', '删除订单'],
        'order_restore' => ['orders', '恢复订单'],
        'order_purge' => ['orders', '彻底删除订单'],
        'order_confirm' => ['orders', '确认订单'],
        'order_voucher_save' => ['orders', '保存确认单'],
        'order_complete' => ['orders', '完成订单'],
        'order_cancel' => ['orders', '取消订单'],
        'order_scan' => ['orders', '订单扫码'],
        'order_setting_save' => ['orders', '保存订单设置'],
        'order_amount_adjust' => ['orders', '调整订单金额'],
        'order_contract_upload' => ['orders', '上传合同'],
        'order_contract_delete' => ['orders', '删除合同'],
        // 会员 / 消息
        'member_update' => ['members', '更新会员'],
        'member_status' => ['members', '变更会员状态'],
        'member_reset_password' => ['members', '重置会员密码'],
        'member_delete' => ['members', '删除会员'],
        'member_restore' => ['members', '恢复会员'],
        'member_purge' => ['members', '彻底删除会员'],
        'message_send' => ['members', '发送会员消息'],
        // 定制咨询
        'custom_status' => ['custom', '变更定制咨询状态'],
        'custom_note' => ['custom', '添加定制备注'],
        'custom_convert' => ['custom', '定制转订单'],
        'custom_delete' => ['custom', '删除定制咨询'],
        'custom_restore' => ['custom', '恢复定制咨询'],
        'custom_purge' => ['custom', '彻底删除定制咨询'],
        // 首页 / 内容
        'banner_save' => ['banners', '保存Banner'],
        'banner_del' => ['banners', '删除Banner'],
        'banner_pixabay_pick' => ['banners', '从Pixabay选择Banner图'],
        'pixabay_log_clear' => ['pixabay_log', '清空图片使用记录'],
        'about_save' => ['about', '保存关于页'],
        'blockword_save' => ['blockwords', '保存敏感词'],
        'blockword_del' => ['blockwords', '删除敏感词'],
        'blockword_bulk_del' => ['blockwords', '批量删除敏感词'],
        'blockword_import' => ['blockwords', '导入敏感词'],
        // 管理日志自身
        'admin_log_del' => ['admin_log', '删除管理日志'],
        'admin_log_clear' => ['admin_log', '清空管理日志'],
    ];

    const RESULT_MAP = [
        'submitted' => '已提交',
        'success' => '成功',
        'failed' => '失败',
        'denied' => '被拒绝',
        'cleared' => '已清空',
    ];

    public static function ensureTable(): void
    {
        if (DB::isMysql()) {
            return; // MySQL 表结构由 app/core/schema_mysql.sql 统一创建，跳过 SQLite 方言 DDL
        }
        DB::pdo()->exec("CREATE TABLE IF NOT EXISTS admin_action_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            created_at TEXT,
            admin_id INTEGER DEFAULT 0,
            admin_code TEXT DEFAULT '',
            admin_name TEXT DEFAULT '',
            admin_role TEXT DEFAULT '',
            is_emergency INTEGER DEFAULT 0,
            method TEXT DEFAULT 'POST',
            action TEXT DEFAULT '',
            module TEXT DEFAULT '',
            target_type TEXT DEFAULT '',
            target_id TEXT DEFAULT '',
            summary TEXT DEFAULT '',
            params_json TEXT DEFAULT '',
            ip TEXT DEFAULT '',
            user_agent TEXT DEFAULT '',
            result TEXT DEFAULT 'submitted'
        )");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_admin_action_log_created ON admin_action_log(created_at)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_admin_action_log_admin ON admin_action_log(admin_code)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_admin_action_log_action ON admin_action_log(action)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_admin_action_log_module ON admin_action_log(module)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_admin_action_log_ip ON admin_action_log(ip)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_admin_action_log_target ON admin_action_log(target_type, target_id)");
    }

    public static function record(array $d): int
    {
        self::ensureTable();
        $st = DB::pdo()->prepare("INSERT INTO admin_action_log
            (created_at, admin_id, admin_code, admin_name, admin_role, is_emergency, method, action, module,
             target_type, target_id, summary, params_json, ip, user_agent, result)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $st->execute([
            (string)($d['created_at'] ?? date('Y-m-d H:i:s')),
            (int)($d['admin_id'] ?? 0),
            trim((string)($d['admin_code'] ?? '')),
            trim((string)($d['admin_name'] ?? '')),
            trim((string)($d['admin_role'] ?? '')),
            (int)($d['is_emergency'] ?? 0),
            trim((string)($d['method'] ?? 'POST')),
            trim((string)($d['action'] ?? '')),
            trim((string)($d['module'] ?? '')),
            trim((string)($d['target_type'] ?? '')),
            trim((string)($d['target_id'] ?? '')),
            mb_substr(trim((string)($d['summary'] ?? '')), 0, 255),
            (string)($d['params_json'] ?? ''),
            trim((string)($d['ip'] ?? '')),
            substr(trim((string)($d['user_agent'] ?? '')), 0, 255),
            trim((string)($d['result'] ?? 'submitted')),
        ]);
        return (int)DB::pdo()->lastInsertId();
    }

    // 后台写操作统一埋点：在 csrf + 写守卫通过后、switch 分发前调用。
    // 审计写入失败绝不阻断业务（try-catch 兜底）。
    public static function recordFromRequest(string $do): void
    {
        if ($do === '') return;
        // 应急超管（隐藏 administrator）成功登录后的后台写操作不进入管理日志；
        // 登录失败（未认证）走 recordLogin，不受此拦截（见该方法）。
        if (Auth::isEmergencyAdmin()) return;
        try {
            $u = Auth::user();
            $post = $_POST ?? [];
            [$module, $targetType, $targetId, $summary] = self::describe($do, $post);
            self::record([
                'admin_id'     => (int)($_SESSION['admin_id'] ?? 0),
                'admin_code'   => $u['code'] ?? ($_SESSION['admin_code'] ?? ''),
                'admin_name'   => $u['name'] ?? ($_SESSION['admin_name'] ?? ''),
                'admin_role'   => $u['role'] ?? ($_SESSION['admin_role'] ?? ''),
                'is_emergency' => Auth::isEmergencyAdmin() ? 1 : 0,
                'method'       => 'POST',
                'action'       => $do,
                'module'       => $module,
                'target_type'  => $targetType,
                'target_id'    => $targetId,
                'summary'      => $summary,
                'params_json'  => self::sanitizeParams($post),
                'ip'           => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
                'user_agent'   => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
                'result'       => 'submitted',
            ]);
        } catch (\Throwable $e) {
            error_log('[admin_action_log] recordFromRequest ' . $e->getMessage());
        }
    }

    // 登录留痕：成功（attempt 已写会话）/ 失败（未登录，admin_id=0）
    public static function recordLogin(bool $ok, string $code, string $ip): void
    {
        // 应急超管成功登录不记录；登录失败时未登录、Auth::isEmergencyAdmin()=false，仍留痕用于防爆破。
        if (Auth::isEmergencyAdmin()) return;
        try {
            $u = Auth::user();
            self::record([
                'admin_id'     => (int)($_SESSION['admin_id'] ?? 0),
                'admin_code'   => $code !== '' ? mb_substr($code, 0, 64) : ($u['code'] ?? ''),
                'admin_name'   => $u['name'] ?? '',
                'admin_role'   => $u['role'] ?? '',
                'is_emergency' => Auth::isEmergencyAdmin() ? 1 : 0,
                'method'       => 'POST',
                'action'       => 'login',
                'module'       => 'auth',
                'target_type'  => 'admin',
                'target_id'    => (string)($_SESSION['admin_id'] ?? ''),
                'summary'      => $ok ? '管理员登录成功' : '管理员登录失败（账号/密码/验证码错误或被锁定）',
                'params_json'  => '',
                'ip'           => $ip,
                'user_agent'   => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
                'result'       => $ok ? 'success' : 'failed',
            ]);
        } catch (\Throwable $e) {
            error_log('[admin_action_log] recordLogin ' . $e->getMessage());
        }
    }

    // 脱敏 POST 参数：密码/密钥/令牌/验证码一律掩码；数组扁平化；超长截断
    private static function sanitizeParams(array $post): string
    {
        $clean = [];
        foreach ($post as $k => $v) {
            $key = (string)$k;
            if ($key === 'do') continue; // 动作已单列
            if (preg_match('/password|passwd|pwd|secret|token|api[_-]?key|csrf|captcha|oldpass|newpass/i', $key)) {
                $clean[$key] = '***';
                continue;
            }
            if (is_array($v)) {
                $flat = [];
                array_walk_recursive($v, function ($x) use (&$flat) {
                    if (is_scalar($x)) $flat[] = mb_substr((string)$x, 0, 100);
                });
                $clean[$key] = implode(',', array_slice($flat, 0, 50));
            } elseif (is_scalar($v)) {
                $clean[$key] = mb_substr(trim((string)$v), 0, 200);
            }
        }
        $json = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return mb_substr((string)$json, 0, 2000);
    }

    // 由动作与表单推断模块、对象类型、对象 ID 与可读摘要
    private static function describe(string $do, array $post): array
    {
        $map = self::ACTION_MAP[$do] ?? null;
        $module = $map[0] ?? 'other';
        $label = $map[1] ?? $do;
        $targetType = self::targetTypeFor($do, $module);

        $targetId = '';
        $idKeys = ['id', 'order_id', 'member_id', 'admin_id', 'tour_id', 'tourid', 'cat_id', 'section_id', 'news_id', 'banner_id', 'bannerid', 'log_id'];
        foreach ($idKeys as $k) {
            if (isset($post[$k]) && $post[$k] !== '' && !is_array($post[$k])) {
                $targetId = (string)$post[$k];
                break;
            }
        }
        if ($targetId === '' && isset($post['ids']) && is_array($post['ids'])) {
            $ids = array_filter(array_map('intval', $post['ids']));
            $targetId = implode(',', array_slice($ids, 0, 20));
        }
        if ($targetId === '' && isset($post['img_name']) && is_scalar($post['img_name'])) {
            $targetId = (string)$post['img_name'];
        }
        if ($targetId === '' && !empty($_FILES)) {
            foreach ($_FILES as $f) {
                if (is_array($f) && !empty($f['name']) && is_string($f['name'])) {
                    $targetId = mb_substr($f['name'], 0, 120);
                    break;
                }
            }
        }

        $summary = $label;
        if ($targetId !== '') $summary .= ' #' . $targetId;
        $title = '';
        foreach (['title', 'name', 'adminc', 'code', 'lk_name', 'img_name'] as $tk) {
            if (isset($post[$tk]) && is_scalar($post[$tk]) && trim((string)$post[$tk]) !== '') {
                $title = mb_substr(trim((string)$post[$tk]), 0, 60);
                break;
            }
        }
        if ($title !== '' && $title !== $targetId) $summary .= '（' . $title . '）';

        return [$module, $targetType, mb_substr($targetId, 0, 120), mb_substr($summary, 0, 255)];
    }

    private static function targetTypeFor(string $do, string $module): string
    {
        if (strpos($do, 'order') === 0) return 'order';
        if (strpos($do, 'member') === 0 || strpos($do, 'message') === 0) return 'member';
        if (strpos($do, 'admin') === 0) return 'admin';
        if (strpos($do, 'tour') === 0 || $do === 'file_del') return 'tour';
        if (strpos($do, 'news') === 0) return 'news';
        if (strpos($do, 'cat') === 0 || strpos($do, 'section') === 0 || strpos($do, 'menu') === 0) return 'category';
        if (strpos($do, 'navflyout') === 0) return 'navflyout';
        if (strpos($do, 'banner') === 0) return 'banner';
        if (strpos($do, 'blockword') === 0) return 'blockword';
        if (strpos($do, 'custom') === 0) return 'custom';
        if (strpos($do, 'setting') === 0 || strpos($do, 'smtp') === 0 || strpos($do, 'pixabay') === 0
            || strpos($do, 'notify') === 0 || in_array($do, ['other_save', 'reset_site', 'ground_config_save'], true)) {
            return 'setting';
        }
        if (strpos($do, 'layout') === 0) return 'layout';
        if ($do === 'admin_log_del' || $do === 'admin_log_clear') return 'admin_log';
        return $module !== 'other' ? $module : '';
    }

    private static function buildWhere(array $f): array
    {
        $where = [];
        $p = [];
        // 应急超管记录统一不重现：列表/计数/导出均排除 is_emergency=1（历史行保留在库，可逆）
        $where[] = 'COALESCE(is_emergency,0) = 0';
        $kw = trim((string)($f['kw'] ?? ''));
        if ($kw !== '') {
            $where[] = '(admin_code LIKE ? OR admin_name LIKE ? OR summary LIKE ? OR action LIKE ? OR target_id LIKE ? OR ip LIKE ?)';
            $like = '%' . $kw . '%';
            array_push($p, $like, $like, $like, $like, $like, $like);
        }
        foreach (['action' => 'action', 'module' => 'module', 'admin_code' => 'admin_code', 'ip' => 'ip', 'result' => 'result'] as $fk => $col) {
            $v = trim((string)($f[$fk] ?? ''));
            if ($v !== '') {
                $where[] = "$col = ?";
                $p[] = $v;
            }
        }
        $df = trim((string)($f['date_from'] ?? ''));
        $dt = trim((string)($f['date_to'] ?? ''));
        if ($df !== '') { $where[] = 'created_at >= ?'; $p[] = $df . ' 00:00:00'; }
        if ($dt !== '') { $where[] = 'created_at <= ?'; $p[] = $dt . ' 23:59:59'; }
        $sql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
        return [$sql, $p];
    }

    public static function adminList(array $filter, int $page, int $perPage): array
    {
        self::ensureTable();
        $page = max(1, $page);
        $perPage = max(5, min(100, $perPage));
        [$sql, $p] = self::buildWhere($filter);

        $st = DB::pdo()->prepare("SELECT COUNT(*) FROM admin_action_log $sql");
        $st->execute($p);
        $total = (int)$st->fetchColumn();
        $pages = max(1, (int)ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        $st = DB::pdo()->prepare("SELECT * FROM admin_action_log $sql ORDER BY id DESC LIMIT $perPage OFFSET $offset");
        $st->execute($p);
        return ['rows' => $st->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public static function adminExportRows(array $filter): array
    {
        self::ensureTable();
        [$sql, $p] = self::buildWhere($filter);
        $st = DB::pdo()->prepare("SELECT * FROM admin_action_log $sql ORDER BY id DESC LIMIT 100000");
        $st->execute($p);
        return $st->fetchAll();
    }

    public static function deleteOne(int $id): void
    {
        if ($id <= 0) return;
        self::ensureTable();
        DB::pdo()->prepare("DELETE FROM admin_action_log WHERE id = ?")->execute([$id]);
    }

    public static function clearAll(): void
    {
        self::ensureTable();
        $pdo = DB::pdo();
        $pdo->exec("DELETE FROM admin_action_log");
        // 清空后序号归零：SQLite 清 sqlite_sequence（AUTOINCREMENT 计数表），MySQL 重置 AUTO_INCREMENT；
        // 否则新记录会沿清空之前的最大 id 继续递增，而非从 1 开始。
        if (DB::isMysql()) {
            $pdo->exec("ALTER TABLE admin_action_log AUTO_INCREMENT = 1");
        } else {
            $pdo->exec("DELETE FROM sqlite_sequence WHERE name = 'admin_action_log'");
        }
    }
}
