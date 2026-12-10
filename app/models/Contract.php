<?php
// 电子合同模型（contract）：模板渲染快照 + 签署状态 + 上传 PDF 归档（#298）
// 一期主流程：后台计调上传「外部已签 / 待签」PDF；前台会员仅查看与确认，不能上传。
// 二期预留：固定制式模板字段化自动生成（#294 的 PdfContract / PdfSimple / DEFAULT_TEMPLATE 保留），
//           待用户提供正式模板文件与需填充字段清单后再启用；当前自动生成入口已在 UI 隐藏。
// #302 归属加固：contract 增加 order_no 冗余列，查询/签署判定严格按 order_id + order_no 匹配，
//           防止订单物理删除后残留合同被新订单（id 复用）串单、误显示为“已签署”。
class Contract
{
    // 内置演示模板（占位符由 renderTemplate 替换）；正式模板后续在后台配置（二期预留）
    const DEFAULT_TEMPLATE = "旅游服务合同（演示模板）\n\n"
        . "合同编号：{contract_no}\n订单号：{order_no}\n会员：{member_name}\n"
        . "线路 / 产品：{tour_title}\n出发日期：{depart_date}\n订单金额：人民币 ¥{amount}\n\n"
        . "一、甲方（旅游者）与乙方（旅行社）就上述旅游产品的预订与服务达成约定，具体行程、标准与费用以订单及确认单为准。\n"
        . "二、本合同为本地演示环境生成的模板文本，正式电子合同模板、签署与存证流程在后续切片接入。\n"
        . "三、签署人：{sign_name}    签署时间：{sign_date}\n";

    public static function ensureTable(): void
    {
        if (DB::isMysql()) {
            return; // MySQL 表结构由 app/core/schema_mysql.sql 统一创建，跳过 SQLite 方言 DDL
        }
        DB::pdo()->exec("CREATE TABLE IF NOT EXISTS contract (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER NOT NULL,
            order_no TEXT DEFAULT '',
            contract_no TEXT DEFAULT '',
            template_code TEXT DEFAULT 'default',
            title TEXT DEFAULT '',
            content TEXT DEFAULT '',
            status TEXT DEFAULT 'draft',
            member_id INTEGER DEFAULT 0,
            signed_at TEXT,
            sign_ip TEXT DEFAULT '',
            signed_name TEXT DEFAULT '',
            source TEXT DEFAULT 'auto',
            file_path TEXT DEFAULT '',
            file_name TEXT DEFAULT '',
            file_size INTEGER DEFAULT 0,
            external_no TEXT DEFAULT '',
            source_note TEXT DEFAULT '',
            uploaded_by TEXT DEFAULT '',
            uploaded_at TEXT,
            created_at TEXT,
            updated_at TEXT
        )");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_contract_order ON contract(order_id)");
        DB::pdo()->exec("CREATE INDEX IF NOT EXISTS idx_contract_no ON contract(contract_no)");
        // 兼容旧库：幂等补齐 #298 上传归档列与 #302 订单号归属列（SQLite 不支持 ADD COLUMN IF NOT EXISTS）
        $cols = DB::pdo()->query("PRAGMA table_info(contract)")->fetchAll(PDO::FETCH_COLUMN, 1);
        $add = [
            'order_no'     => "TEXT DEFAULT ''",
            'source'       => "TEXT DEFAULT 'auto'",
            'file_path'    => "TEXT DEFAULT ''",
            'file_name'    => "TEXT DEFAULT ''",
            'file_size'    => "INTEGER DEFAULT 0",
            'external_no'  => "TEXT DEFAULT ''",
            'source_note'  => "TEXT DEFAULT ''",
            'uploaded_by'  => "TEXT DEFAULT ''",
            'uploaded_at'  => "TEXT",
        ];
        foreach ($add as $col => $ddl) {
            if (!in_array($col, $cols, true)) {
                DB::pdo()->exec("ALTER TABLE contract ADD COLUMN $col $ddl");
            }
        }
    }

    // 合同 PDF 物理目录：web 根之外的 data/contracts，仅经受控下载路由输出，不公开直链
    public static function contractDir(): string
    {
        $dir = __DIR__ . '/../../data/contracts';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    // 由 DB 相对路径解析绝对路径，并校验位于合同目录内（basename 防目录穿越）；文件不存在返回 null
    public static function fileAbsolutePath(array $c): ?string
    {
        $rel = trim((string)($c['file_path'] ?? ''));
        if ($rel === '') {
            return null;
        }
        $base = realpath(self::contractDir());
        $full = realpath(self::contractDir() . '/' . basename($rel));
        if ($base === false || $full === false) {
            return null;
        }
        if (strpos($full, $base . DIRECTORY_SEPARATOR) !== 0) {
            return null;
        }
        return is_file($full) ? $full : null;
    }

    // 后台上传合同 PDF（仅 PDF：扩展名 + %PDF 魔数 + 大小上限）。
    // $source=upload_signed：外部/线下已签，上传即 signed，免会员再签并放行付款；
    // $source=upload_pending：待会员在前台查看并勾选确认。
    public static function saveUploadedPdf(array $file, int $orderId, int $memberId, string $operator, string $source, array $extra = []): int
    {
        self::ensureTable();
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('合同文件上传失败（错误码 ' . (int)($file['error'] ?? -1) . '）');
        }
        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || (!is_uploaded_file($tmp) && !file_exists($tmp))) {
            throw new RuntimeException('合同临时文件无效');
        }
        $maxSize = 10 * 1024 * 1024;
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > $maxSize) {
            throw new RuntimeException('合同 PDF 大小需在 10MB 以内');
        }
        $origName = (string)($file['name'] ?? 'contract.pdf');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext !== 'pdf') {
            throw new RuntimeException('仅支持 PDF 格式合同');
        }
        $head = file_get_contents($tmp, false, null, 0, 5);
        if ($head === false || strncmp($head, '%PDF-', 5) !== 0) {
            throw new RuntimeException('文件内容不是有效的 PDF（缺少 %PDF 文件头）');
        }
        $dir = self::contractDir();
        $name = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.pdf';
        $dest = $dir . '/' . $name;
        if (is_uploaded_file($tmp)) {
            $ok = move_uploaded_file($tmp, $dest);
        } else {
            $ok = @rename($tmp, $dest); // CLI / 测试兜底
        }
        if (!$ok) {
            throw new RuntimeException('合同文件保存失败，请检查 data/contracts 目录写权限');
        }
        $orderNo = (string)DB::pdo()->query("SELECT ordernum FROM web_order WHERE id = " . (int)$orderId)->fetchColumn();
        $now = date('Y-m-d H:i:s');
        $source = $source === 'upload_pending' ? 'upload_pending' : 'upload_signed';
        $status = $source === 'upload_signed' ? 'signed' : 'draft';
        $signedName = $source === 'upload_signed' ? trim((string)($extra['signed_name'] ?? '')) : '';
        $st = DB::pdo()->prepare("INSERT INTO contract
            (order_id,order_no,contract_no,template_code,title,content,status,member_id,signed_at,sign_ip,signed_name,
             source,file_path,file_name,file_size,external_no,source_note,uploaded_by,uploaded_at,created_at,updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $st->execute([
            $orderId,
            $orderNo,
            self::makeNo(),
            'upload',
            '旅游服务合同（后台上传归档）',
            '',
            $status,
            $memberId,
            $source === 'upload_signed' ? $now : null,
            '',
            $signedName,
            $source,
            'contracts/' . $name,
            $origName,
            $size,
            trim((string)($extra['external_no'] ?? '')),
            trim((string)($extra['source_note'] ?? '')),
            $operator,
            $now,
            $now,
            $now,
        ]);
        return (int)DB::pdo()->lastInsertId();
    }

    // 删除合同记录及其物理 PDF（后台删除，视图已二次确认）
    public static function deleteWithFile(int $id): void
    {
        self::ensureTable();
        $c = self::find($id);
        if (!$c) {
            return;
        }
        $path = self::fileAbsolutePath($c);
        if ($path && is_file($path)) {
            @unlink($path);
        }
        DB::pdo()->prepare("DELETE FROM contract WHERE id=?")->execute([$id]);
    }

    // 订单最新一条合同（后台 / 前台主展示）；传入订单号时严格按 order_id + order_no 匹配
    public static function latestForOrder(int $orderId, string $orderNo = ''): ?array
    {
        self::ensureTable();
        if ($orderNo !== '') {
            $st = DB::pdo()->prepare("SELECT * FROM contract WHERE order_id=? AND order_no=? ORDER BY id DESC LIMIT 1");
            $st->execute([$orderId, $orderNo]);
        } else {
            $st = DB::pdo()->prepare("SELECT * FROM contract WHERE order_id=? ORDER BY id DESC LIMIT 1");
            $st->execute([$orderId]);
        }
        $row = $st->fetch();
        return $row ?: null;
    }

    // 占位符替换：$vars 键名不带花括号，如 ['order_no'=>'...']
    public static function renderTemplate(string $template, array $vars): string
    {
        $map = [];
        foreach ($vars as $k => $v) {
            $map['{' . $k . '}'] = (string)$v;
        }
        return strtr($template, $map);
    }

    public static function makeNo(): string
    {
        return 'HT' . date('ymdHis') . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }

    // 新建合同；content 未显式传入时按模板渲染快照（二期自动生成 / 历史 auto 兼容）
    public static function create(array $d): int
    {
        self::ensureTable();
        $contractNo = trim((string)($d['contract_no'] ?? '')) ?: self::makeNo();
        $orderNo = trim((string)($d['order_no'] ?? ''));
        if ($orderNo === '') {
            $orderNo = (string)DB::pdo()->query("SELECT ordernum FROM web_order WHERE id = " . (int)($d['order_id'] ?? 0))->fetchColumn();
        }
        $templateCode = trim((string)($d['template_code'] ?? 'default')) ?: 'default';
        $title = trim((string)($d['title'] ?? '旅游服务合同'));
        $content = (string)($d['content'] ?? '');
        if ($content === '') {
            $tpl = $templateCode === 'default' ? self::DEFAULT_TEMPLATE : self::DEFAULT_TEMPLATE;
            $content = self::renderTemplate($tpl, array_merge([
                'contract_no' => $contractNo,
                'sign_date' => date('Y-m-d H:i:s'),
            ], (array)($d['vars'] ?? [])));
        }
        $now = date('Y-m-d H:i:s');
        $st = DB::pdo()->prepare("INSERT INTO contract
            (order_id,order_no,contract_no,template_code,title,content,status,member_id,signed_at,sign_ip,signed_name,created_at,updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $st->execute([
            (int)($d['order_id'] ?? 0),
            $orderNo,
            $contractNo,
            $templateCode,
            $title,
            $content,
            trim((string)($d['status'] ?? 'draft')),
            (int)($d['member_id'] ?? 0),
            $d['signed_at'] ?? null,
            trim((string)($d['sign_ip'] ?? '')),
            trim((string)($d['signed_name'] ?? '')),
            $now,
            $now,
        ]);
        return (int)DB::pdo()->lastInsertId();
    }

    public static function find(int $id): ?array
    {
        self::ensureTable();
        $st = DB::pdo()->prepare("SELECT * FROM contract WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    // 订单全部合同（按 id 升序）；传入订单号时严格按 order_id + order_no 匹配，避免 id 复用串单
    public static function forOrder(int $orderId, string $orderNo = ''): array
    {
        self::ensureTable();
        if ($orderNo !== '') {
            $st = DB::pdo()->prepare("SELECT * FROM contract WHERE order_id = ? AND order_no = ? ORDER BY id ASC");
            $st->execute([$orderId, $orderNo]);
        } else {
            $st = DB::pdo()->prepare("SELECT * FROM contract WHERE order_id = ? ORDER BY id ASC");
            $st->execute([$orderId]);
        }
        return $st->fetchAll();
    }

    // 会员签署：置 signed、记录签署人 / IP / 时间（幂等：已签署不重复改）
    public static function markSigned(int $id, string $signedName, string $signIp = ''): void
    {
        self::ensureTable();
        $row = self::find($id);
        if (!$row) {
            throw new RuntimeException('合同不存在');
        }
        if ($row['status'] === 'signed') {
            return;
        }
        DB::pdo()->prepare("UPDATE contract SET status='signed', signed_at=?, sign_ip=?, signed_name=?, updated_at=? WHERE id=?")
            ->execute([date('Y-m-d H:i:s'), $signIp, $signedName, date('Y-m-d H:i:s'), $id]);
    }

    // 统一判定：本单是否存在「归属匹配且已签署」的有效合同。
    // 严格按 order_id + order_no 匹配，避免旧合同残留 / order_id 复用导致串单；order_no 缺失的历史记录不计入。
    public static function signedForOrder(array $order): bool
    {
        $oid = (int)($order['id'] ?? 0);
        if ($oid <= 0) {
            return false;
        }
        self::ensureTable();
        $orderNo = trim((string)($order['ordernum'] ?? ''));
        if ($orderNo !== '') {
            $st = DB::pdo()->prepare("SELECT COUNT(*) FROM contract WHERE order_id = ? AND order_no = ? AND status = 'signed'");
            $st->execute([$oid, $orderNo]);
        } else {
            $st = DB::pdo()->prepare("SELECT COUNT(*) FROM contract WHERE order_id = ? AND status = 'signed'");
            $st->execute([$oid]);
        }
        return (int)$st->fetchColumn() > 0;
    }
}
