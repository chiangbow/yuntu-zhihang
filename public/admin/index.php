<?php
// 后台入口：登录鉴权 + 各管理页面
require __DIR__ . '/../../app/bootstrap.php';
require __DIR__ . '/../../app/core/Auth.php';

$cfg = require __DIR__ . '/../../app/config.php';
// 后台固定版本号（代码常量，后台无修改入口；发版时仅在此处更新）
define('ADMIN_APP_VERSION', 'V1.0.0');
// 开源署名（代码 MIT、文档 CC BY 4.0）：登录页与登录后页脚统一引用，改署名只改这里
define('APP_AUTHOR', 'ChiangBow');
define('APP_LICENSE_YEAR', '2026');
$action = $_GET['a'] ?? 'dashboard';

// 后台可授权板块：栏目部分从 section 配置表读取，功能板块固定
$lineIds = Section::idsByModel('line');
$newsIds = Section::idsByModel('news');
$FIXED_SECTIONS = [
    'orders' => '订单管理', 'banners' => '图片/轮播', 'recommend' => '推荐线路', 'members' => '会员管理', 'custom' => '定制旅游',
    'about' => '公司介绍', 'blockwords' => '屏蔽词管理',
    // 系统管理类功能：可授权给普通管理员（role=admin），超管默认全部拥有
    'sections' => '栏目管理', 'admins' => '管理员账号', 'settings' => '站点设置', 'other' => '其他设置', 'layout' => '页面排版',
    'navflyout' => '首页导航弹层',
];
$ADMIN_SECTIONS = [];
foreach (Section::byModel('line') as $s) { $ADMIN_SECTIONS[$s['pkid']] = $s['cname']; }
foreach (Section::byModel('news') as $s) { $ADMIN_SECTIONS[$s['pkid']] = $s['cname']; }
$ADMIN_SECTIONS = array_merge($ADMIN_SECTIONS, $FIXED_SECTIONS);
// 路由 action 与板块码的归属映射（用于越权拦截）
$ACTION_SECTION = [
    'tours' => $lineIds,
    'news'  => $newsIds,
    'orders' => ['orders'], 'banners' => ['banners'],
    'recommend' => ['recommend'], 'members' => ['members'], 'messages' => ['members'],
    'categories' => $lineIds,
    'about' => ['about'], 'blockwords' => ['blockwords'],
    'custom' => ['custom'],
];
// 栏目子页高亮：tours/categories 默认首个线路栏目，news 默认首个资讯栏目
$sec = trim($_GET['sec'] ?? '');
$defaultLine = $lineIds[0] ?? 'CK01';
$defaultNews = $newsIds[0] ?? 'CK04';
if ($action === 'tours' && !in_array($sec, $lineIds, true)) $sec = $defaultLine;
if ($action === 'categories' && !in_array($sec, $lineIds, true)) $sec = $defaultLine;
if ($action === 'news' && !in_array($sec, $newsIds, true)) $sec = $defaultNews;

// 登录页验证码图片（未登录可访问，GET 输出 PNG）
if ($action === 'captcha' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    Captcha::generate();
}

// 登录/登出不要求鉴权
if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim($_POST['code'] ?? '');
    $codeKey = mb_strtolower($code); // 限流按小写账号统一计数，避免大小写变体分散/绕过锁定
    $pass = (string)($_POST['pass'] ?? '');
    $captcha = trim($_POST['captcha'] ?? '');
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');

    $lockedUntil = LoginThrottle::lockedUntil($codeKey, $ip);
    if ($lockedUntil > time()) {
        $mins = (int)ceil(($lockedUntil - time()) / 60);
        $loginError = "失败次数过多，请 {$mins} 分钟后再试";
    } elseif (Setting::enabled('admin_captcha_enabled') && !Captcha::check($captcha)) {
        LoginThrottle::fail($codeKey, $ip);
        $loginError = '验证码错误或已失效，请重新输入';
    } elseif (Auth::attempt($code, $pass)) {
        LoginThrottle::reset($codeKey, $ip);
        AdminActionLog::recordLogin(true, $code, $ip);
        header('Location: /admin/');
        exit;
    } else {
        $count = LoginThrottle::fail($codeKey, $ip);
        $left = LoginThrottle::MAX_FAIL - $count;
        $loginError = $left > 0 ? "账号或密码错误，还可尝试 {$left} 次" : '失败次数过多，账号已临时锁定';
    }
    // 登录未成功（密码错误 / 验证码错误 / 锁定）统一留痕；成功分支已 exit 并单独记录
    if (!Auth::check()) {
        AdminActionLog::recordLogin(false, $code, $ip);
    }
    $action = 'login';
} elseif ($action === 'logout') {
    Auth::logout();
    header('Location: /admin/?a=login');
    exit;
}

if (!Auth::check() && $action !== 'login') {
    header('Location: /admin/?a=login');
    exit;
}

// 板块权限拦截：非超管只能访问被授权的板块；越权访问返回 403
if (Auth::check() && !Auth::isSuper()) {
    $granted = Auth::sections();
    $has = false;
    // 系统管理类页面：普通管理员需被授予对应板块（admins/sections/settings/layout）
    $sysActionMap = [
        'admins' => 'admins', 'sections' => 'sections', 'settings' => 'settings', 'other' => 'other',
        'layout' => 'layout', 'layout_preview' => 'layout', 'layout_export' => 'layout',
        'navflyout' => 'navflyout', 'pixabay_log' => 'other', 'admin_log' => 'admin_log',
    ];
    if (isset($sysActionMap[$action])) {
        $has = Auth::can($sysActionMap[$action]);
    } elseif ($action === 'tours' || $action === 'news' || $action === 'categories') {
        // 线路/资讯/分类字典按具体子栏目 sec 判断
        $has = in_array($sec, $granted, true);
    } elseif (isset($ACTION_SECTION[$action])) {
        foreach ($ACTION_SECTION[$action] as $s) { if (in_array($s, $granted, true)) { $has = true; break; } }
    } else {
        $has = true; // 仪表盘/修改密码等公共页放行
    }
    if (!$has) { http_response_code(403); echo '无权限访问该板块'; exit; }
}

// GET 页面权限前置校验：必须在后台框架 HTML 输出前完成。
// 若放到页面分支内再判 403，框架首部已先发出 200，状态码无法再改为 403，且会泄露后台框架壳。
if (Auth::check() && strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET') {
    $superOnlyGet = ['admins', 'sections', 'settings', 'layout', 'other', 'navflyout', 'categories', 'pixabay_log', 'admin_log'];
    if (in_array($action, $superOnlyGet, true) && !Auth::can($action)) {
        http_response_code(403); echo '无权限访问该页面'; exit;
    }
    if ($action === 'license' && !Auth::isEmergencyAdmin()) {
        http_response_code(403); echo '无权限访问该页面'; exit;
    }
}

// #294 后台合同 PDF 下载：必须在后台框架 HTML 输出之前拦截，
// 否则布局 HTML 会先发出、污染 PDF 二进制并使 Content-Type 响应头失效。
if ($action === 'orders' && strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET' && !empty($_GET['contract_pdf'])) {
    if (!Auth::can('orders')) { http_response_code(403); echo '无权限'; exit; }
    $pdfOrder = Order::adminDetail((int)($_GET['view'] ?? 0));
    if (!$pdfOrder) { http_response_code(404); echo '订单不存在'; exit; }
    $pdfContracts = Contract::forOrder((int)($_GET['view'] ?? 0), (string)($pdfOrder['ordernum'] ?? ''));
    $pdfContract = $pdfContracts ? $pdfContracts[0] : null;
    PdfContract::download($pdfOrder, $pdfContract, Setting::siteAll());
    exit;
}

// #298 后台上传合同 PDF 受控下载：文件在 web 根外 data/contracts，登录 + orders 权限 + 订单归属校验
if ($action === 'orders' && strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET' && !empty($_GET['contract_file'])) {
    if (!Auth::can('orders')) { http_response_code(403); echo '无权限'; exit; }
    $cfCid = (int)$_GET['contract_file'];
    $cf = Contract::find($cfCid);
    if (!$cf || (int)($cf['order_id'] ?? 0) !== (int)($_GET['view'] ?? 0)) { http_response_code(404); echo '合同不存在'; exit; }
    $cfPath = Contract::fileAbsolutePath($cf);
    if (!$cfPath) { http_response_code(404); echo '合同文件缺失'; exit; }
    $cfName = (string)($cf['file_name'] ?? ('contract_' . $cfCid . '.pdf'));
    header('Content-Type: application/pdf; charset=utf-8');
    header("Content-Disposition: inline; filename=\"contract_{$cfCid}.pdf\"; filename*=UTF-8''" . rawurlencode($cfName));
    header('Content-Length: ' . filesize($cfPath));
    header('X-Content-Type-Options: nosniff');
    readfile($cfPath);
    exit;
}

// 财务对账导出：orders=订单明细 / payments=收付款流水 / summary=对账汇总；仅 orders 权限，导出后 exit
if ($action === 'orders' && strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET' && !empty($_GET['export'])) {
    if (!Auth::can('orders')) { http_response_code(403); echo '无权限'; exit; }
    $exportType = (string)$_GET['export'];
    if ($exportType === '1') { $exportType = 'orders'; } // 兼容早期 export=1
    if (in_array($exportType, ['orders', 'payments', 'summary'], true)) {
        $expFilter = [
            'status'    => trim((string)($_GET['status'] ?? '')),
            'type'      => trim((string)($_GET['type'] ?? '')),
            'kw'        => trim((string)($_GET['kw'] ?? '')),
            'date_from' => trim((string)($_GET['date_from'] ?? '')),
            'date_to'   => trim((string)($_GET['date_to'] ?? '')),
            'trash'     => trim((string)($_GET['trash'] ?? '')),
        ];
        $expResult = match ($exportType) {
            'orders'   => OrderExport::orders($expFilter),
            'payments' => OrderExport::payments($expFilter),
            'summary'  => OrderExport::summary($expFilter),
        };

        // 导出审计留痕（失败不阻断导出）：账号/类型/筛选/行数/IP/UA；不存客户明细行
        try {
            $expAdmin = Auth::user();
            AdminExportLog::record([
                'admin_code'  => $expAdmin['code'] ?? '',
                'admin_name'  => $expAdmin['name'] ?? '',
                'admin_role'  => $expAdmin['role'] ?? '',
                'export_type' => $exportType,
                'filter_json' => json_encode($expFilter, JSON_UNESCAPED_UNICODE),
                'row_count'   => (int)($expResult['count'] ?? 0),
                'ip'          => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
                'user_agent'  => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
            ]);
        } catch (\Throwable $e) {
            error_log('[admin_export_log] ' . $e->getMessage());
        }

        while (ob_get_level() > 0) { ob_end_clean(); }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $expResult['ascii'] . '"; filename*=UTF-8\'\'' . rawurlencode($expResult['utf8']));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        echo $expResult['csv'];
        exit;
    }
}

// 图片使用流水导出：?a=pixabay_log&export=1，仅超管（pixabay_log 为超管专属板块）；每处使用一行 CSV
if ($action === 'pixabay_log' && strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET' && !empty($_GET['export'])) {
    if (!Auth::can('pixabay_log')) { http_response_code(403); echo '无权限'; exit; }
    $imgFilter = [
        'kw'          => trim((string)($_GET['kw'] ?? '')),
        'pixabay_id'  => trim((string)($_GET['pixabay_id'] ?? '')),
        'author'      => trim((string)($_GET['author'] ?? '')),
        'page_url'    => trim((string)($_GET['page_url'] ?? '')),
        'local_path'  => trim((string)($_GET['local_path'] ?? '')),
        'file_hash'   => trim((string)($_GET['file_hash'] ?? '')),
        'download_ip' => trim((string)($_GET['download_ip'] ?? '')),
        'usage_type'  => trim((string)($_GET['usage_type'] ?? '')),
        'source_type' => trim((string)($_GET['source_type'] ?? '')),
        'target_type' => trim((string)($_GET['target_type'] ?? '')),
        'target_id'   => trim((string)($_GET['target_id'] ?? '')),
        'status'      => trim((string)($_GET['status'] ?? '')),
        'is_active'   => trim((string)($_GET['is_active'] ?? '')),
        'date_from'   => trim((string)($_GET['date_from'] ?? '')),
        'date_to'     => trim((string)($_GET['date_to'] ?? '')),
    ];
    $imgResult = ImageUsageExport::build($imgFilter);
    try {
        $imgAdmin = Auth::user();
        AdminExportLog::record([
            'admin_code'  => $imgAdmin['code'] ?? '',
            'admin_name'  => $imgAdmin['name'] ?? '',
            'admin_role'  => $imgAdmin['role'] ?? '',
            'export_type' => 'pixabay_usage',
            'filter_json' => json_encode($imgFilter, JSON_UNESCAPED_UNICODE),
            'row_count'   => (int)($imgResult['count'] ?? 0),
            'ip'          => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            'user_agent'  => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
        ]);
    } catch (\Throwable $e) {
        error_log('[admin_export_log] pixabay_usage ' . $e->getMessage());
    }
    while (ob_get_level() > 0) { ob_end_clean(); }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $imgResult['ascii'] . '"; filename*=UTF-8\'\'' . rawurlencode($imgResult['utf8']));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    echo $imgResult['csv'];
    exit;
}

// 后台线路编辑：Pixabay 人工选图搜索（GET JSON，只读；需登录 + 对应栏目授权）
if ($action === 'tour_pixabay_search' && strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET') {
    header('Content-Type: application/json; charset=utf-8');
    $sec = trim((string)($_GET['sec'] ?? ''));
    if (!Auth::isSuper() && !Auth::can($sec)) { http_response_code(403); echo json_encode(['ok' => false, 'msg' => '无权限']); exit; }
    $q = trim((string)($_GET['q'] ?? ''));
    if ($q === '' || mb_strlen($q) > 100) { echo json_encode(['ok' => false, 'msg' => '请输入 1-100 字关键词']); exit; }
    $page = max(1, (int)($_GET['page'] ?? 1));
    $res = Pixabay::search($q, 12, null, $page);
    if (empty($res['ok'])) { echo json_encode(['ok' => false, 'msg' => (string)($res['msg'] ?? '搜索失败')]); exit; }
    $hits = [];
    foreach (($res['hits'] ?? []) as $h) {
        $hits[] = [
            'id'        => (string)($h['id'] ?? ''),
            'thumb'     => (string)($h['previewURL'] ?? ($h['webformatURL'] ?? '')),
            'preview'   => (string)($h['webformatURL'] ?? ''),
            'large'     => (string)($h['largeImageURL'] ?? ($h['webformatURL'] ?? '')),
            'page_url'  => (string)($h['pageURL'] ?? ''),
            'author'    => (string)($h['user'] ?? ''),
            'author_id' => (string)($h['user_id'] ?? ''),
            'tags'      => (string)($h['tags'] ?? ''),
            'width'     => (int)($h['imageWidth'] ?? 0),
            'height'    => (int)($h['imageHeight'] ?? 0),
        ];
    }
    echo json_encode(['ok' => true, 'hits' => $hits, 'page' => $page, 'total' => (int)($res['total'] ?? 0)], JSON_UNESCAPED_UNICODE);
    exit;
}

// 后台管理日志导出：?a=admin_log&export=1，仅超管（admin_log 为超管专属板块）；按当前筛选导出操作流水 CSV
if ($action === 'admin_log' && strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET' && !empty($_GET['export'])) {
    if (!Auth::can('admin_log')) { http_response_code(403); echo '无权限'; exit; }
    $alExportFilter = [
        'kw'         => trim((string)($_GET['kw'] ?? '')),
        'module'     => trim((string)($_GET['module'] ?? '')),
        'admin_code' => trim((string)($_GET['admin_code'] ?? '')),
        'ip'         => trim((string)($_GET['ip'] ?? '')),
        'result'     => trim((string)($_GET['result'] ?? '')),
        'date_from'  => trim((string)($_GET['date_from'] ?? '')),
        'date_to'    => trim((string)($_GET['date_to'] ?? '')),
    ];
    $alResult = AdminActionExport::build($alExportFilter);
    try {
        $alAdmin = Auth::user();
        AdminExportLog::record([
            'admin_code'  => $alAdmin['code'] ?? '',
            'admin_name'  => $alAdmin['name'] ?? '',
            'admin_role'  => $alAdmin['role'] ?? '',
            'export_type' => 'admin_action_log',
            'filter_json' => json_encode($alExportFilter, JSON_UNESCAPED_UNICODE),
            'row_count'   => (int)($alResult['count'] ?? 0),
            'ip'          => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            'user_agent'  => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
        ]);
    } catch (\Throwable $e) {
        error_log('[admin_export_log] admin_action_log ' . $e->getMessage());
    }
    while (ob_get_level() > 0) { ob_end_clean(); }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $alResult['ascii'] . '"; filename*=UTF-8\'\'' . rawurlencode($alResult['utf8']));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    echo $alResult['csv'];
    exit;
}

// 定制咨询线索导出：?a=custom&export=1，按当前筛选导出 CSV（UTF-8 BOM）；必须在任何 HTML 输出前处理
if ($action === 'custom' && strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET' && !empty($_GET['export'])) {
    if (!Auth::can('custom')) { http_response_code(403); echo '无权限'; exit; }
    $ciExportFilter = [
        'trash'    => !empty($_GET['trash']),
        'status'   => trim((string)($_GET['status'] ?? '')),
        'kw'       => trim((string)($_GET['kw'] ?? '')),
        'owner'    => trim((string)($_GET['owner'] ?? '')),
        'owner_id' => (int)($_SESSION['admin_id'] ?? 0),
        'follow'   => trim((string)($_GET['follow'] ?? '')),
    ];
    $ciExportResult = CustomInquiry::exportCsv($ciExportFilter);
    while (ob_get_level() > 0) { ob_end_clean(); }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $ciExportResult['ascii'] . '"; filename*=UTF-8\'\'' . rawurlencode($ciExportResult['utf8']));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    echo $ciExportResult['csv'];
    exit;
}

$me = Auth::user();
$pdo = DB::pdo();

// 写操作板块二次鉴权：防止只改网址参数绕过板块授权（超管全部放行）
function admin_write_guard(string $do, PDO $pdo): void
{
    if (Auth::isSuper()) return;
    if ($do === 'admin_password') return; // 仅改自身密码

    // 系统管理类写动作：普通管理员需拥有对应板块授权（超管在函数首行已放行）
    $sysWriteMap = [
        'admin_save' => 'admins', 'admin_del' => 'admins',
        'section_save' => 'sections', 'section_add' => 'sections', 'section_del' => 'sections',
        'section_move' => 'sections', 'menu_move' => 'sections',
        'setting_save' => 'settings', 'reset_site' => 'settings',
        'other_save' => 'other',
        'ground_config_save' => 'categories',
        'smtp_save' => 'other', 'smtp_test' => 'other',
        'pixabay_save' => 'other', 'pixabay_test' => 'other',
        'notify_save' => 'other',
        'layout_save' => 'layout', 'layout_publish' => 'layout', 'layout_restore' => 'layout',
        'navflyout_save' => 'navflyout', 'navflyout_img_upload' => 'navflyout', 'navflyout_img_del' => 'navflyout',
        'navflyout_links_save' => 'navflyout', 'navflyout_reset' => 'navflyout',
        'navflyout_sync_ground' => 'navflyout',
        'admin_log_del' => 'admin_log', 'admin_log_clear' => 'admin_log',
        'pixabay_log_clear' => 'pixabay_log',
    ];
    if (isset($sysWriteMap[$do])) {
        if (!Auth::can($sysWriteMap[$do])) { http_response_code(403); echo '无权限'; exit; }
        return;
    }

    // 固定功能板块映射
    $fixed = [
        'tour_recommend' => 'recommend',
        'tour_top'       => 'recommend',
        'order_status'         => 'orders',
        'order_transition'     => 'orders',
        'order_confirm_adjust' => 'orders',
        'order_del'            => 'orders',
        'order_restore'        => 'orders',
        'order_purge'          => 'orders',
        'order_confirm'        => 'orders',
        'order_voucher_save'   => 'orders',
        'order_complete'       => 'orders',
        'order_cancel'         => 'orders',
        'order_scan'           => 'orders',
        'order_setting_save'   => 'orders',
        'order_amount_adjust'  => 'orders',
        'order_contract_upload' => 'orders',
        'order_contract_delete' => 'orders',
        'member_update'         => 'members',
        'member_status'         => 'members',
        'member_reset_password' => 'members',
        'member_delete'         => 'members',
        'member_restore'        => 'members',
        'member_purge'          => 'members',
        'message_send'          => 'members',
        'custom_status'         => 'custom',
        'custom_note'           => 'custom',
        'custom_convert'        => 'custom',
        'custom_delete'         => 'custom',
        'custom_restore'        => 'custom',
        'custom_purge'          => 'custom',
        'custom_assign'         => 'custom',
        'custom_batch'          => 'custom',
        'banner_save'    => 'banners',
        'banner_del'     => 'banners',
        'banner_pixabay_pick' => 'banners',
        'about_save'     => 'about',
        'blockword_save' => 'blockwords',
        'blockword_del'  => 'blockwords',
        'blockword_bulk_del' => 'blockwords',
        'blockword_import'   => 'blockwords',
    ];
    if (isset($fixed[$do])) {
        if (!Auth::can($fixed[$do])) { http_response_code(403); echo '无权限'; exit; }
        return;
    }

    $lineDo = ['tour_save', 'tour_del', 'tour_img_del', 'tour_img_set_cover', 'tour_cover_del', 'tour_pixabay_pick', 'file_del', 'cat_save', 'cat_del', 'tour_bulk_del', 'tour_bulk_move'];
    $newsDo = ['news_save', 'news_del', 'news_bulk_del', 'news_bulk_move'];

    if (in_array($do, $lineDo, true)) {
        // 线路分类管理（cat_save/cat_del）仅超级管理员：普通管理员即使有线路栏目授权也禁止写
        if ($do === 'cat_save' || $do === 'cat_del') {
            if (!Auth::isSuper()) { http_response_code(403); echo '无权限：线路分类管理仅超级管理员可用'; exit; }
            return;
        }
        if ($do === 'tour_bulk_del' || $do === 'tour_bulk_move') {
            // 批量删除/移动：逐条按记录真实栏目复核授权，避免跨栏目越权
            $targetIds = array_map('intval', (array)($_POST['ids'] ?? []));
            foreach ($targetIds as $tid) {
                if ($tid <= 0) continue;
                $st = $pdo->prepare("SELECT parentid FROM pro_data WHERE id = ?");
                $st->execute([$tid]);
                $sec = (string)$st->fetchColumn();
                if ($sec === '' || !Auth::can($sec)) { http_response_code(403); echo '无权限'; exit; }
            }
            return;
        }
        $sec = trim($_POST['parentid'] ?? $_POST['pid'] ?? $_POST['back_sec'] ?? '');
        // 删除类优先按记录真实栏目复核，避免回传栏目码伪造
        $id = (int)($_POST['id'] ?? 0);
        if ($do === 'tour_del') {
            $st = $pdo->prepare("SELECT parentid FROM pro_data WHERE id = ?");
            $st->execute([$id]); $sec = (string)$st->fetchColumn() ?: $sec;
        } elseif ($do === 'tour_cover_del') {
            // 封面删除：按线路主表真实栏目复核授权，避免回传栏目码伪造
            $st = $pdo->prepare("SELECT parentid FROM pro_data WHERE id = ?");
            $st->execute([$id]); $sec = (string)$st->fetchColumn() ?: $sec;
        } elseif ($do === 'tour_img_del' || $do === 'tour_img_set_cover' || $do === 'file_del') {
            $tbl = $do === 'file_del' ? 'pro_data_file' : 'pro_data_img';
            $st = $pdo->prepare("SELECT parentid FROM $tbl WHERE id = ?");
            $st->execute([$id]);
            $pid = (int)$st->fetchColumn();
            if ($pid > 0) {
                $st2 = $pdo->prepare("SELECT parentid FROM pro_data WHERE id = ?");
                $st2->execute([$pid]); $sec = (string)$st2->fetchColumn() ?: $sec;
            }
        } elseif ($do === 'tour_pixabay_pick') {
            // 人工选图：按线路主表真实栏目复核授权，避免回传栏目码伪造
            $st = $pdo->prepare("SELECT parentid FROM pro_data WHERE id = ?");
            $st->execute([(int)($_POST['tourid'] ?? 0)]); $sec = (string)$st->fetchColumn() ?: $sec;
        } elseif ($do === 'cat_save') {
            // 分类保存：授权栏目取表单 pid（栏目码）；不能用 parentid（那是父分类 pkid，一级分类为 0）
            $sec = trim($_POST['pid'] ?? '');
        } elseif ($do === 'cat_del') {
            $st = $pdo->prepare("SELECT pid FROM code_mudi WHERE id = ?");
            $st->execute([$id]); $sec = (string)$st->fetchColumn() ?: $sec;
        }
        if (!Auth::can($sec)) { http_response_code(403); echo '无权限'; exit; }
        return;
    }

    if (in_array($do, $newsDo, true)) {
        if ($do === 'news_bulk_del' || $do === 'news_bulk_move') {
            $targetIds = array_map('intval', (array)($_POST['ids'] ?? []));
            foreach ($targetIds as $nid) {
                if ($nid <= 0) continue;
                $st = $pdo->prepare("SELECT parentid FROM news_data WHERE id = ?");
                $st->execute([$nid]);
                $sec = (string)$st->fetchColumn();
                if ($sec === '' || !Auth::can($sec)) { http_response_code(403); echo '无权限'; exit; }
            }
            return;
        }
        $sec = trim($_POST['parentid'] ?? $_POST['back_sec'] ?? '');
        if ($do === 'news_del') {
            $st = $pdo->prepare("SELECT parentid FROM news_data WHERE id = ?");
            $st->execute([(int)($_POST['id'] ?? 0)]);
            $sec = (string)$st->fetchColumn() ?: $sec;
        }
        if (!Auth::can($sec)) { http_response_code(403); echo '无权限'; exit; }
        return;
    }

    // 未登记的写操作一律拒绝
    http_response_code(403); echo '无权限'; exit;
}

// ---- 富文本内嵌图片上传（编辑器 ajax 调用，返回 JSON）----
$uploadDo = $_POST['do'] ?? $_GET['do'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && Auth::check() && $uploadDo === 'editor_upload') {
    csrf_check();
    $up = admin_upload_image('file', 'rich');
    header('Content-Type: application/json; charset=utf-8');
    if ($up) {
        echo json_encode(['ok' => true, 'url' => asset_url($up), 'name' => basename($up)]);
    } else {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => '仅支持 jpg/png/gif/webp，且不超过 5MB']);
    }
    exit;
}

// ---- 富文本内嵌文档附件上传（Word/Excel/PDF，返回 JSON 链接）----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && Auth::check() && $uploadDo === 'editor_upload_doc') {
    csrf_check();
    $up = admin_upload_doc('file', 'doc');
    header('Content-Type: application/json; charset=utf-8');
    if ($up) {
        echo json_encode(['ok' => true, 'url' => asset_url($up['path']), 'name' => $up['fname']]);
    } else {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => '仅支持 doc/docx/pdf/xls/xlsx，且不超过 10MB']);
    }
    exit;
}

// ---- 页面排版草稿预览（只读渲染 draft 块，返回独立 HTML 片段供 iframe）----
if ($_SERVER['REQUEST_METHOD'] === 'GET' && Auth::check() && ($_GET['a'] ?? '') === 'layout_preview') {
    if (!Auth::can('layout')) { http_response_code(403); echo '无权限'; exit; }
    $pvRoute = trim($_GET['route'] ?? 'home');
    if (!isset(Cms::ROUTES[$pvRoute])) $pvRoute = 'home';
    $pvPkid = trim($_GET['pkid'] ?? '');
    $pvDraft = Cms::blocks($pvRoute, $pvPkid, 'draft');
    $pvVer = $pvDraft ? 'draft' : 'published';
    $pvPage = Cms::findPage($pvRoute, $pvPkid);
    $pvCtx = ['pkid' => $pvPkid, 'title' => $pvPage['title'] ?? ''];
    $pvHtml = BlockRenderer::renderVersion($pvRoute, $pvPkid, $pvVer, $pvCtx);
    header('Content-Type: text/html; charset=utf-8');
    $pvAssets = [
        '/css/css.css', '/css/main.css', '/css/index.css', '/css/ctstour.css', '/css/dhcombobox.css', '/css/responsive.css',
    ];
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8">';
    foreach ($pvAssets as $pvCss) {
        echo '<link rel="stylesheet" type="text/css" href="' . $pvCss . '">';
    }
    echo '<script src="/js/imgjs/jquery-1.4a2.min.js" type="text/javascript"></script>';
    echo '<script src="/js/imgjs/jquery.KinSlideshow-1.2.1.min.js" type="text/javascript"></script>';
    echo '<style>body{margin:0;padding:12px;font-family:"Microsoft YaHei",sans-serif;color:#333;background:#f7f8fa;}</style></head><body>';
    echo $pvHtml !== '' ? $pvHtml : '<div style="color:#888;padding:20px;">当前页面暂无可见块。</div>';
    echo '</body></html>';
    exit;
}

// ---- 页面排版导出：把当前草稿（无草稿则线上版本）渲染成完整静态 HTML 快照 ----
if ($_SERVER['REQUEST_METHOD'] === 'GET' && Auth::check() && ($_GET['a'] ?? '') === 'layout_export') {
    if (!Auth::can('layout')) { http_response_code(403); echo '无权限'; exit; }
    $eRoute = trim($_GET['route'] ?? 'home');
    if (!isset(Cms::ROUTES[$eRoute])) $eRoute = 'home';
    $ePkid = trim($_GET['pkid'] ?? '');
    $eDraft = Cms::blocks($eRoute, $ePkid, 'draft');
    $eVer = $eDraft ? 'draft' : 'published';
    $ePage = Cms::findPage($eRoute, $ePkid);
    $eCtx = ['pkid' => $ePkid, 'title' => $ePage['title'] ?? ''];
    // 详情页：按记录 id 取整行数据
    $eId = (int)($_GET['id'] ?? 0);
    if (str_starts_with($eRoute, 'tour_detail') || str_starts_with($eRoute, 'news_detail')) {
        if ($eId > 0) {
            $eCtx['row'] = Content::find($eId, $ePkid);
            if (!empty($eCtx['row']['title'])) $eCtx['title'] = $eCtx['row']['title'];
        }
    }
    $eMenus = Section::navList();
    ob_start();
    view('layouts/header', ['menus' => $eMenus, 'cfg' => $cfg, 'active' => $ePkid]);
    echo BlockRenderer::renderVersion($eRoute, $ePkid, $eVer, $eCtx);
    view('layouts/footer', ['cfg' => $cfg]);
    $eHtml = (string)ob_get_clean();

    $eStandalone = isset($_GET['standalone']);
    if ($eStandalone) $eHtml = StaticPack::pack($eHtml);

    $eName = $eRoute . ($ePkid !== '' ? '_' . $ePkid : '') . ($eId > 0 ? '_' . $eId : '') . ($eStandalone ? '_standalone' : '') . '.html';
    header('Content-Type: text/html; charset=utf-8');
    if (isset($_GET['download'])) {
        header('Content-Disposition: attachment; filename="' . $eName . '"');
    }
    echo $eHtml;
    exit;
}

// ---- 后台写操作（需登录）----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && Auth::check()) {
    $do = $_POST['do'] ?? '';
    csrf_check();
    admin_write_guard($do, $pdo);
    // 写操作统一审计埋点（csrf + 板块守卫通过后；审计写入失败不阻断业务）
    AdminActionLog::recordFromRequest($do);
    switch ($do) {
        case 'tour_save': {
            $id = (int)($_POST['id'] ?? 0);
            $isNewTour = ($id === 0);
            $parentid = trim($_POST['parentid'] ?? 'CK02');
            // 方案C：CK03 周边仅作前台聚合入口，线路统一归属 CK02；后台即使提交 CK03 也归一到 CK02，
            // 避免写入聚合空壳后前台周边聚合（按 CK02+ground 省份）查不到。
            if ($parentid === 'CK03') { $parentid = 'CK02'; }
            $isVisa  = $parentid === 'CK06';
            // 读取现有记录，供本栏目不编辑的正文字段保留原值
            $orig = [];
            if ($id > 0) {
                $or = $pdo->prepare("SELECT * FROM pro_data WHERE id = ?");
                $or->execute([$id]);
                $orig = $or->fetch() ?: [];
            }
            // 各栏目可编辑正文白名单；白名单外的正文字段保留原值，不被空表单清空
            if ($isVisa) {
                $bodyWhitelist = ['anpai', 'qianzheng', 'daoda'];
            } elseif ($parentid === 'CK02') {
                // 国内线路无签证材料
                $bodyWhitelist = ['anpai', 'guanjia', 'jingcai', 'daoda', 'jiudian'];
            } else {
                $bodyWhitelist = ['anpai', 'guanjia', 'liangdian', 'jingcai', 'daoda', 'jiudian'];
            }
            $allBody = ['liangdian', 'guanjia', 'daoda', 'qianzheng', 'jiudian', 'jingcai', 'anpai'];
            $bodyValues = [];
            foreach ($allBody as $bf) {
                $bodyValues[$bf] = in_array($bf, $bodyWhitelist, true) ? clean_old_html((string)($_POST[$bf] ?? ''), false, false) : ($orig[$bf] ?? '');
            }
            $fields = [
                'parentid'    => $parentid,
                'title'       => trim($_POST['title'] ?? ''),
                'twotitle'    => trim($_POST['twotitle'] ?? ''),
                'tianshu'     => trim($_POST['tianshu'] ?? ''),
                'qujian'      => trim($_POST['qujian'] ?? ''),
                'ertong'      => trim($_POST['ertong'] ?? ''),
                'addressz'    => trim($_POST['addressz'] ?? ''),
                'addressg'    => trim($_POST['addressg'] ?? ''),
                'fengge'      => trim($_POST['fengge'] ?? ''),
                'chufa'       => trim($_POST['chufa'] ?? ''),
                'fanhui'      => trim($_POST['fanhui'] ?? ''),
                'chufadate'   => trim($_POST['chufadate'] ?? ''),
                'chutuandate' => trim($_POST['chutuandate'] ?? ''),
                'liangdian'   => $bodyValues['liangdian'],
                'guanjia'     => $bodyValues['guanjia'],
                'daoda'       => $bodyValues['daoda'],
                'qianzheng'   => $bodyValues['qianzheng'],
                'jiudian'     => $bodyValues['jiudian'],
                'jingcai'     => $bodyValues['jingcai'],
                'tags'        => $isVisa ? ($orig['tags'] ?? '') : tour_tags_normalize($_POST['tags'] ?? ''),
                'anpai'       => $bodyValues['anpai'],
                'imgpath'     => trim($_POST['imgpath'] ?? '') !== '' ? trim($_POST['imgpath']) : ($orig['imgpath'] ?? ''),
                'status'      => '1',
            ];
            $tourReplaced = '';
            if ($isVisa) {
                $up = admin_upload_image('imgfile', 'tour');
                if ($up) { $fields['imgpath'] = $up; $tourReplaced = $up; }
            } else {
                // 普通旅游线路封面：coverfile 上传覆盖（优先于手填路径）
                $coverUp = admin_upload_image('coverfile', 'tour');
                if ($coverUp) { $fields['imgpath'] = $coverUp; $tourReplaced = $coverUp; }
            }
            $id = Tour::save($fields, $id);
            if ($tourReplaced !== '' && $id > 0) { upload_safe_delete_old((string)($orig['imgpath'] ?? ''), $tourReplaced); }
            // 普通旅游线路保存时若封面为空（新增未上传，或编辑时封面被删/原无封面）：按目的地/栏目自动从 Pixabay 配封面；失败静默回退默认封面，不阻断保存
            if (!$isVisa && trim((string)($fields['imgpath'] ?? '')) === '') {
                try {
                    $autoCover = Pixabay::autoForTour((int)$id, (string)$parentid, [
                        'title'    => (string)($fields['title'] ?? ''),
                        'addressz' => (string)($fields['addressz'] ?? ''),
                        'addressg' => (string)($fields['addressg'] ?? ''),
                    ], null, $isNewTour ? [] : [
                        'trigger_source' => 'auto_tour_save_edit',
                        'position_desc'  => '线路封面主图（编辑保存时封面为空自动补图）',
                        'remark'         => '编辑线路保存时封面为空，Pixabay 自动匹配并采用；如不满意可人工选图或上传替换',
                    ]);
                    if ($autoCover !== null && $autoCover !== '') {
                        $pdo->prepare("UPDATE pro_data SET imgpath = ? WHERE id = ?")->execute([$autoCover, $id]);
                        $fields['imgpath'] = $autoCover;
                    }
                } catch (\Throwable $e) {
                    error_log('[Pixabay auto cover] tour=' . $id . ' ' . $e->getMessage());
                }
            }
            // 出发班期（仅旅游线路）：整表先删后插；最早启用日期回写 chufadate 兼容旧展示
            if (!$isVisa) {
                $schedRows = (isset($_POST['sched']) && is_array($_POST['sched'])) ? $_POST['sched'] : [];
                try {
                    TourSchedule::saveRows($id, $schedRows);
                } catch (\Throwable $e) {
                    // 班期保存异常（如数据库错误）：不跳转，回编辑页提示（班期事务已回滚；线路主信息已保存）。
                    // 过期出发日期自 2026-12-03 起不再拦截保存，仅前端红色提示；前台报名门禁仍在。
                    $tourSaveError = $e->getMessage();
                    $action = 'tours';
                    $_GET['edit'] = $id;
                    $_GET['sec'] = $parentid;
                    break;
                }
                $earliest = TourSchedule::earliestActiveDate($id);
                if ($earliest !== '') {
                    $pdo->prepare("UPDATE pro_data SET chufadate = ? WHERE id = ?")->execute([$earliest, $id]);
                }
            }
            // 附表多图：支持一次多选，逐张上传并写入 pro_data_img
            $imgPaths = admin_upload_images_multi('imgfile2', 'tour');
            foreach ($imgPaths as $imgPath) {
                Tour::addImage($id, basename($imgPath), $imgPath);
            }
            // 申请表/资料文档附件（Word/PDF，可多个）写入 pro_data_file
            $docUp = admin_upload_doc('docfile', 'doc');
            if ($docUp) {
                Tour::addFile($id, $docUp['fname'], $docUp['path']);
            }
            // 目的地关联（CK01/CK02）：保存时按 addressz/addressg/title 自动重建（source=auto），无需人工勾选
            if (in_array($parentid, ['CK01', 'CK02'], true)) {
                try {
                    Tour::autoLinkDestinations((int)$id, $parentid, (string)($fields['addressz'] ?? ''), (string)($fields['addressg'] ?? ''), (string)($fields['title'] ?? ''));
                } catch (\Throwable $e) {
                    $tourSaveError = '目的地自动关联失败：' . $e->getMessage();
                    $action = 'tours';
                    $_GET['edit'] = $id;
                    $_GET['sec'] = $parentid;
                    break;
                }
            }
            $backSec = urlencode(trim($_POST['back_sec'] ?? '') ?: $fields['parentid']);
            // 保存后留在编辑页，便于立即看到新上传的图集；带 img_added 成功提示
            $redirect = '/admin/?a=tours&sec=' . $backSec . '&edit=' . $id;
            if ($imgPaths) {
                $redirect .= '&img_added=' . count($imgPaths);
            }
            header('Location: ' . $redirect); exit;
        }
        case 'cat_save': {
            $id = (int)($_POST['id'] ?? 0);
            $pid = trim($_POST['pid'] ?? '');            // 所属线路栏目码（须在 $lineIds 内，权限另由写守卫按栏目校验）
            $parent = trim($_POST['parentid'] ?? '0');   // 父分类 pkid，0 为栏目根下一级
            $name = trim($_POST['cname'] ?? '');
            $err = '';
            if (!in_array($pid, $lineIds, true)) $err = '所属栏目非法';
            elseif ($name === '') $err = '请填写分类名称';
            // 父分类必须存在且同栏目
            if ($err === '' && $parent !== '0') {
                $pf = $pdo->prepare("SELECT pkid, pid FROM code_mudi WHERE pkid = ?");
                $pf->execute([$parent]);
                $prow = $pf->fetch(PDO::FETCH_ASSOC);
                if (!$prow || $prow['pid'] !== $pid) $err = '上级分类不存在或不属于该栏目';
            }
            // 同一栏目 + 同一上级下名称唯一（编辑时排除自身 id），防止人工重复建地区
            if ($err === '') {
                $dup = $pdo->prepare("SELECT id FROM code_mudi WHERE pid = ? AND parentid = ? AND cname = ? AND id <> ? LIMIT 1");
                $dup->execute([$pid, $parent, $name, $id]);
                if ($dup->fetch()) $err = '同一上级下已存在同名分类，请更换名称';
            }
            if ($err !== '') {
                $catError = $err;
                $action = 'categories';
                break;
            }
            // 层级深度：由父节点推导；写库下沉 Category 模型
            $level = Category::levelOfParent($parent);
            Category::save([
                'pid' => $pid, 'parentid' => $parent, 'cname' => $name, 'levels' => $level,
            ], $id);
            header('Location: /admin/?a=categories&sec=' . urlencode($pid)); exit;
        }
        case 'cat_del': {
            $cid = (int)($_POST['id'] ?? 0);
            $row = Category::find($cid);
            $err = '';
            if (!$row) $err = '分类不存在';
            else {
                $childCnt = Category::childCount($row['pkid']);
                $usedTour = Category::usageCount($row) - $childCnt;
                if ($childCnt > 0) $err = '该分类下还有子分类，请先删除子分类';
                elseif ($usedTour > 0) $err = '该分类下还有 ' . $usedTour . ' 条线路，请先调整这些线路的归属';
            }
            if ($err !== '') {
                $catError = $err;
                $action = 'categories';
                break;
            }
            Category::delete($cid);
            header('Location: /admin/?a=categories&sec=' . urlencode($row['pid'])); exit;
        }
        case 'tour_cover_del': {
            // 删除线路封面：清空主表 imgpath 关联（磁盘文件保留）；随后立即尝试 Pixabay 自动补一张，失败静默保持空（前台默认封面兜底）
            $cid = (int)($_POST['id'] ?? 0);
            $backSec = urlencode(trim($_POST['back_sec'] ?? '') ?: 'CK01');
            $autoCover = '';
            if ($cid > 0) {
                $pdo->prepare("UPDATE pro_data SET imgpath = '' WHERE id = ?")->execute([$cid]);
                try {
                    $tr = $pdo->prepare("SELECT parentid,title,addressz,addressg FROM pro_data WHERE id = ?");
                    $tr->execute([$cid]);
                    $tourRow = $tr->fetch(PDO::FETCH_ASSOC) ?: [];
                    $sec = (string)($tourRow['parentid'] ?? '');
                    if ($sec !== '' && $sec !== 'CK06') {
                        $autoCover = (string)Pixabay::autoForTour($cid, $sec, [
                            'title'    => (string)($tourRow['title'] ?? ''),
                            'addressz' => (string)($tourRow['addressz'] ?? ''),
                            'addressg' => (string)($tourRow['addressg'] ?? ''),
                        ], null, [
                            'trigger_source' => 'auto_cover_del',
                            'position_desc'  => '线路封面主图（删除封面后自动补图）',
                            'remark'         => '编辑线路删除原封面后，Pixabay 自动匹配并采用；如不满意可在编辑页人工选图或上传替换',
                        ]);
                        if ($autoCover !== '') {
                            $pdo->prepare("UPDATE pro_data SET imgpath = ? WHERE id = ?")->execute([$autoCover, $cid]);
                        }
                    }
                } catch (\Throwable $e) {
                    error_log('[Pixabay auto cover after del] tour=' . $cid . ' ' . $e->getMessage());
                    $autoCover = '';
                }
            }
            $qs = '/admin/?a=tours&sec=' . $backSec . '&edit=' . $cid;
            $qs .= $autoCover !== '' ? '&cover_auto=1' : '&cover_deleted=1';
            header('Location: ' . $qs); exit;
        }
        case 'tour_img_del': {
            Tour::deleteImage((int)($_POST['id'] ?? 0));
            $backSec = urlencode(trim($_POST['back_sec'] ?? '') ?: 'CK01');
            header('Location: /admin/?a=tours&sec=' . $backSec . '&edit=' . (int)($_POST['tourid'] ?? 0)); exit;
        }
        case 'tour_img_set_cover': {
            // 从附加图集选一张设为主封面：仅把 pro_data.imgpath 指向该图集已存在文件，不移动/不删除磁盘文件
            $imgId = (int)($_POST['id'] ?? 0);
            $tourId = (int)($_POST['tourid'] ?? 0);
            $backSec = urlencode(trim($_POST['back_sec'] ?? '') ?: 'CK01');
            if ($imgId > 0 && $tourId > 0) {
                $st = $pdo->prepare("SELECT imgpath FROM pro_data_img WHERE id = ? AND parentid = ?");
                $st->execute([$imgId, $tourId]);
                $coverPath = (string)$st->fetchColumn();
                if ($coverPath !== '') {
                    $pdo->prepare("UPDATE pro_data SET imgpath = ? WHERE id = ?")->execute([$coverPath, $tourId]);
                }
            }
            header('Location: /admin/?a=tours&sec=' . $backSec . '&edit=' . $tourId . '&cover_set=1'); exit;
        }
        case 'tour_pixabay_pick': {
            // 后台人工从 Pixabay 选定封面：服务端校验来源主机并下载本地化、写版权流水、更新 imgpath
            $tourId = (int)($_POST['tourid'] ?? 0);
            $backSec = urlencode(trim($_POST['back_sec'] ?? '') ?: 'CK01');
            $hit = [
                'pixabay_id'   => trim((string)($_POST['pixabay_id'] ?? '')),
                'image_url'    => trim((string)($_POST['image_url'] ?? '')),
                'webformatURL' => trim((string)($_POST['preview_url'] ?? '')),
                'page_url'     => trim((string)($_POST['page_url'] ?? '')),
                'author'       => trim((string)($_POST['author'] ?? '')),
                'author_id'    => trim((string)($_POST['author_id'] ?? '')),
                'tags'         => trim((string)($_POST['tags'] ?? '')),
            ];
            $res = Pixabay::pickForTour($tourId, '', $hit);
            if (!empty($res['ok'])) {
                header('Location: /admin/?a=tours&sec=' . $backSec . '&edit=' . $tourId . '&cover_picked=1'); exit;
            }
            header('Location: /admin/?a=tours&sec=' . $backSec . '&edit=' . $tourId . '&cover_pick_err=' . urlencode((string)($res['msg'] ?? '选图失败'))); exit;
        }
        case 'file_del': {
            Tour::deleteFile((int)($_POST['id'] ?? 0));
            $backSec = urlencode(trim($_POST['back_sec'] ?? '') ?: 'CK01');
            header('Location: /admin/?a=tours&sec=' . $backSec . '&edit=' . (int)($_POST['tourid'] ?? 0)); exit;
        }
        case 'tour_recommend': {
            $tid = (int)($_POST['id'] ?? 0);
            Tour::setRecommend($tid, ($_POST['recommend'] ?? '') === '1');
            // 从线路管理列表提交时带 back_sec，回跳原列表（保留分页/筛选）；否则回推荐管理页
            $backSec = trim((string)($_POST['back_sec'] ?? ''));
            $backRow = $backSec !== '' ? Section::find($backSec) : null;
            if ($backRow && ($backRow['model'] ?? '') === 'line') {
                $q = '/admin/?a=tours&sec=' . urlencode($backSec);
                $backPage = (int)($_POST['back_page'] ?? 0);
                if ($backPage > 1) { $q .= '&page=' . $backPage; }
                foreach (['back_kw' => 'kw', 'back_region' => 'region', 'back_sub' => 'sub', 'back_top' => 'top', 'back_rec' => 'rec'] as $pk => $gk) {
                    $gv = trim((string)($_POST[$pk] ?? ''));
                    if ($gv !== '') { $q .= '&' . $gk . '=' . urlencode($gv); }
                }
                header('Location: ' . $q); exit;
            }
            header('Location: /admin/?a=recommend'); exit;
        }
        case 'tour_top': {
            $tid = (int)($_POST['id'] ?? 0);
            Tour::setTop($tid, ($_POST['top'] ?? '') === '1');
            // 与推荐一致：从线路管理列表提交时回跳原列表（保留分页/筛选）；否则回线路列表
            $backSec = trim((string)($_POST['back_sec'] ?? ''));
            $backRow = $backSec !== '' ? Section::find($backSec) : null;
            if ($backRow && ($backRow['model'] ?? '') === 'line') {
                $q = '/admin/?a=tours&sec=' . urlencode($backSec);
                $backPage = (int)($_POST['back_page'] ?? 0);
                if ($backPage > 1) { $q .= '&page=' . $backPage; }
                foreach (['back_kw' => 'kw', 'back_region' => 'region', 'back_sub' => 'sub', 'back_top' => 'top', 'back_rec' => 'rec'] as $pk => $gk) {
                    $gv = trim((string)($_POST[$pk] ?? ''));
                    if ($gv !== '') { $q .= '&' . $gk . '=' . urlencode($gv); }
                }
                header('Location: ' . $q); exit;
            }
            header('Location: /admin/?a=tours'); exit;
        }
        case 'tour_del': {
            $tid = (int)($_POST['id'] ?? 0);
            Tour::delete($tid);
            $backSec = urlencode(trim($_POST['back_sec'] ?? '') ?: 'CK01');
            header('Location: /admin/?a=tours&sec=' . $backSec); exit;
        }
        case 'tour_bulk_del': {
            $ids = array_filter(array_map('intval', (array)($_POST['ids'] ?? [])));
            Tour::deleteBatch($ids);
            $backSec = urlencode(trim($_POST['back_sec'] ?? '') ?: 'CK01');
            $backKw = trim($_POST['back_kw'] ?? '');
            $query = '/admin/?a=tours&sec=' . $backSec . ($backKw !== '' ? '&kw=' . urlencode($backKw) : '');
            header('Location: ' . $query); exit;
        }
        case 'tour_bulk_move': {
            $ids = array_filter(array_map('intval', (array)($_POST['ids'] ?? [])));
            $target = trim($_POST['target_parentid'] ?? '');
            $backSec = urlencode(trim($_POST['back_sec'] ?? '') ?: 'CK01');
            $targetRow = Section::find($target);
            if (!$targetRow || $targetRow['model'] !== 'line') {
                header('Location: /admin/?a=tours&sec=' . $backSec . '&err=movetarget'); exit;
            }
            if (!Auth::can($target)) { http_response_code(403); echo '无权限移动到该栏目'; exit; }
            // 目标栏目下的大区/三级目的地（可选）；必须归属目标栏目，防止编码越栏
            $region = trim($_POST['target_region'] ?? '');
            $subName = trim($_POST['target_sub'] ?? '');
            if ($region !== '') {
                $rs = $pdo->prepare("SELECT pkid, pid, parentid, levels FROM code_mudi WHERE pkid = ?");
                $rs->execute([$region]);
                $regionRow = $rs->fetch(PDO::FETCH_ASSOC);
                // 主分类级按目标栏目角色：CK01 国家=levels2、CK02 省=levels1、其它沿用根下一级(parentid=0)
                $targetRole = Section::roleOf($target);
                $levelOk = true;
                if ($targetRole === 'international') {
                    $levelOk = ((int)($regionRow['levels'] ?? 0) === 2);
                } elseif ($targetRole === 'domestic') {
                    $levelOk = ((int)($regionRow['levels'] ?? 0) === 1);
                } else {
                    $levelOk = (($regionRow['parentid'] ?? '') === '0');
                }
                if (!$regionRow || $regionRow['pid'] !== $target || !$levelOk) {
                    header('Location: /admin/?a=tours&sec=' . $backSec . '&err=movetarget'); exit;
                }
                if ($subName !== '') {
                    $ss = $pdo->prepare("SELECT COUNT(*) FROM code_mudi WHERE pid = ? AND parentid = ? AND cname = ?");
                    $ss->execute([$target, $region, $subName]);
                    if ((int)$ss->fetchColumn() === 0) {
                        header('Location: /admin/?a=tours&sec=' . $backSec . '&err=movetarget'); exit;
                    }
                }
            } else {
                $subName = '';
            }
            // 逐条复核原栏目授权
            $st = $pdo->prepare("SELECT parentid FROM pro_data WHERE id = ?");
            foreach ($ids as $tid) {
                $st->execute([$tid]);
                $orig = (string)$st->fetchColumn();
                if ($orig === '' || !Auth::can($orig)) { http_response_code(403); echo '无权限操作所选线路'; exit; }
            }
            $moved = Tour::moveBatch($ids, $target, $region, $subName);
            $backKw = trim($_POST['back_kw'] ?? '');
            $query = '/admin/?a=tours&sec=' . urlencode($target) . '&moved=' . $moved . ($backKw !== '' ? '&kw=' . urlencode($backKw) : '');
            header('Location: ' . $query); exit;
        }
        case 'news_save': {
            $id = (int)($_POST['id'] ?? 0);
            $fields = [
                'parentid' => trim($_POST['parentid'] ?? 'CK04'),
                'title'    => trim($_POST['title'] ?? ''),
                'author'   => trim($_POST['author'] ?? ''),
                'source'   => trim($_POST['source'] ?? ''),
                'keyword'  => trim($_POST['keyword'] ?? ''),
                'label'    => trim($_POST['label'] ?? ''),
                'status'   => trim($_POST['status'] ?? '发布'),
            ];
            $body = clean_old_html((string)($_POST['newcontent'] ?? ''), false, false);
            News::save($fields, $body, $id);
            $backSec = urlencode(trim($_POST['back_sec'] ?? '') ?: $fields['parentid']);
            header('Location: /admin/?a=news&sec=' . $backSec); exit;
        }
        case 'news_del': {
            $id = (int)($_POST['id'] ?? 0);
            News::delete($id);
            $backSec = urlencode(trim($_POST['back_sec'] ?? '') ?: 'CK04');
            header('Location: /admin/?a=news&sec=' . $backSec); exit;
        }
        case 'news_bulk_del': {
            $ids = array_filter(array_map('intval', (array)($_POST['ids'] ?? [])));
            News::deleteBatch($ids);
            $backSec = urlencode(trim($_POST['back_sec'] ?? '') ?: 'CK04');
            $backKw = trim($_POST['back_kw'] ?? '');
            $query = '/admin/?a=news&sec=' . $backSec . ($backKw !== '' ? '&kw=' . urlencode($backKw) : '');
            header('Location: ' . $query); exit;
        }
        case 'news_bulk_move': {
            $ids = array_filter(array_map('intval', (array)($_POST['ids'] ?? [])));
            $target = trim($_POST['target_parentid'] ?? '');
            $backSec = urlencode(trim($_POST['back_sec'] ?? '') ?: 'CK04');
            $targetRow = Section::find($target);
            if (!$targetRow || $targetRow['model'] !== 'news') {
                header('Location: /admin/?a=news&sec=' . $backSec . '&err=movetarget'); exit;
            }
            if (!Auth::can($target)) { http_response_code(403); echo '无权限移动到该栏目'; exit; }
            $st = $pdo->prepare("SELECT parentid FROM news_data WHERE id = ?");
            foreach ($ids as $tid) {
                $st->execute([$tid]);
                $orig = (string)$st->fetchColumn();
                if ($orig === '' || !Auth::can($orig)) { http_response_code(403); echo '无权限操作所选资讯'; exit; }
            }
            $moved = News::moveBatch($ids, $target);
            $backKw = trim($_POST['back_kw'] ?? '');
            $query = '/admin/?a=news&sec=' . urlencode($target) . '&moved=' . $moved . ($backKw !== '' ? '&kw=' . urlencode($backKw) : '');
            header('Location: ' . $query); exit;
        }
        case 'about_save': {
            if (!Auth::can('about')) { http_response_code(403); echo '无权限'; exit; }
            $pkid = trim($_POST['pkid'] ?? '');
            $allowedAbout = ['CK0501', 'CK0502', 'CK0503'];
            if (!in_array($pkid, $allowedAbout, true)) { http_response_code(403); echo '无效页面'; exit; }
            $cname = trim($_POST['cname'] ?? '');
            $body = clean_old_html((string)($_POST['newcontent'] ?? ''), false, false);
            if ($cname === '') { $aboutError = '标题不能为空'; $action = 'about'; break; }
            Menu::updatePage($pkid, $cname, $body);
            header('Location: /admin/?a=about&ok=1'); exit;
        }
        case 'layout_save': {
            if (!Auth::can('layout')) { http_response_code(403); echo '无权限'; exit; }
            $route = trim($_POST['route'] ?? '');
            $pkid = trim($_POST['pkid'] ?? '');
            $title = trim($_POST['title'] ?? '');
            if (!isset(Cms::ROUTES[$route])) { http_response_code(403); echo '无效页面类型'; exit; }
            $raw = json_decode((string)($_POST['blocks_json'] ?? '[]'), true);
            $blocks = [];
            foreach ((array)$raw as $b) {
                if (!is_array($b) || empty($b['type'])) continue;
                $blocks[] = [
                    'type'    => (string)$b['type'],
                    'cols'    => (string)($b['cols'] ?? '12'),
                    'config'  => is_array($b['config'] ?? null) ? $b['config'] : [],
                    'visible' => !empty($b['visible']),
                    'slot'    => (int)($b['slot'] ?? 0),
                    'sort'    => (int)($b['sort'] ?? 0),
                ];
            }
            Cms::saveDraft($route, $pkid, $title, $blocks, (string)($me['code'] ?? ''));
            header('Location: /admin/?a=layout&route=' . urlencode($route) . '&pkid=' . urlencode($pkid) . '&saved=1'); exit;
        }
        case 'layout_publish': {
            if (!Auth::can('layout')) { http_response_code(403); echo '无权限'; exit; }
            $route = trim($_POST['route'] ?? '');
            $pkid = trim($_POST['pkid'] ?? '');
            if (!isset(Cms::ROUTES[$route])) { http_response_code(403); echo '无效页面类型'; exit; }
            Cms::publish($route, $pkid, (string)($me['code'] ?? ''));
            header('Location: /admin/?a=layout&route=' . urlencode($route) . '&pkid=' . urlencode($pkid) . '&published=1'); exit;
        }
        case 'layout_restore': {
            if (!Auth::can('layout')) { http_response_code(403); echo '无权限'; exit; }
            $vid = (int)($_POST['version_id'] ?? 0);
            $route = trim($_POST['route'] ?? '');
            $pkid = trim($_POST['pkid'] ?? '');
            Cms::restoreVersion($vid, (string)($me['code'] ?? ''));
            header('Location: /admin/?a=layout&route=' . urlencode($route) . '&pkid=' . urlencode($pkid) . '&restored=1'); exit;
        }
        case 'order_status': {
            Order::updateStatus((int)($_POST['id'] ?? 0), trim($_POST['status'] ?? '待确认'), trim($_POST['remark'] ?? ''));
            header('Location: /admin/?a=orders'); exit;
        }
        case 'order_transition': {
            $tid = (int)($_POST['id'] ?? 0);
            $to = trim((string)($_POST['status'] ?? ''));
            $note = trim((string)($_POST['note'] ?? ''));
            $op = (Auth::user()['name'] ?? '') !== '' ? Auth::user()['name'] : (Auth::user()['code'] ?? 'admin');
            try {
                Order::transitionStatus($tid, $to, $note, $op);
            } catch (\Throwable $e) {
                header('Location: /admin/?a=orders&view=' . $tid . '&err=' . urlencode($e->getMessage())); exit;
            }
            header('Location: /admin/?a=orders&view=' . $tid . '&done=1'); exit;
        }
        case 'order_confirm_adjust': {
            $aid = (int)($_POST['id'] ?? 0);
            $op = (Auth::user()['name'] ?? '') !== '' ? Auth::user()['name'] : (Auth::user()['code'] ?? 'admin');
            try {
                Order::confirmAdjust($aid, $_POST, $op);
            } catch (\Throwable $e) {
                header('Location: /admin/?a=orders&view=' . $aid . '&err=' . urlencode($e->getMessage())); exit;
            }
            header('Location: /admin/?a=orders&view=' . $aid . '&done=1'); exit;
        }
        case 'order_del': {
            $delId = (int)($_POST['id'] ?? 0);
            $op = (Auth::user()['name'] ?? '') !== '' ? Auth::user()['name'] : (Auth::user()['code'] ?? 'admin');
            Order::softDelete($delId, $op); // #300 移入回收站（软删，保留库存占用与凭证，可恢复）
            header('Location: /admin/?a=orders&done=1'); exit;
        }
        case 'order_restore': {
            $rid = (int)($_POST['id'] ?? 0);
            $op = (Auth::user()['name'] ?? '') !== '' ? Auth::user()['name'] : (Auth::user()['code'] ?? 'admin');
            Order::restore($rid, $op);
            header('Location: /admin/?a=orders&trash=1&done=1'); exit;
        }
        case 'order_purge': {
            $pid = (int)($_POST['id'] ?? 0);
            Order::deleteWithRelease($pid); // 物理彻底删除：释放库存 + 级联游客/日志/确认单（支付/合同/消息保留）
            header('Location: /admin/?a=orders&trash=1&done=1'); exit;
        }
        case 'order_confirm': {
            $cid = (int)($_POST['id'] ?? 0);
            $op = (Auth::user()['name'] ?? '') !== '' ? Auth::user()['name'] : (Auth::user()['code'] ?? 'admin');
            try {
                Order::confirmByAdmin($cid, $_POST, $op);
            } catch (\Throwable $e) {
                header('Location: /admin/?a=orders&view=' . $cid . '&err=' . urlencode($e->getMessage())); exit;
            }
            header('Location: /admin/?a=orders&view=' . $cid . '&done=1'); exit;
        }
        case 'order_voucher_save': {
            $vid = (int)($_POST['id'] ?? 0);
            $op = (Auth::user()['name'] ?? '') !== '' ? Auth::user()['name'] : (Auth::user()['code'] ?? 'admin');
            $content = trim((string)($_POST['content'] ?? ''));
            $filePath = '';
            $fileName = '';
            try {
                if (!empty($_FILES['voucher_file']['name']) && (($_FILES['voucher_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK)) {
                    $up = admin_upload_doc('voucher_file', 'vouchers');
                    if (is_array($up)) {
                        $filePath = (string)$up['path'];
                        $fileName = (string)$up['fname'];
                    }
                }
                if ($content === '' && $filePath === '') {
                    throw new RuntimeException('请填写确认单文字，或上传 Word/PDF 文档');
                }
                Order::sendVoucher($vid, $content, $filePath, $fileName, $op);
            } catch (\Throwable $e) {
                header('Location: /admin/?a=orders&view=' . $vid . '&err=' . urlencode($e->getMessage())); exit;
            }
            header('Location: /admin/?a=orders&view=' . $vid . '&done=1'); exit;
        }
        case 'order_complete': {
            $cid = (int)($_POST['id'] ?? 0);
            $op = (Auth::user()['name'] ?? '') !== '' ? Auth::user()['name'] : (Auth::user()['code'] ?? 'admin');
            try {
                Order::completeOrder($cid, $op);
            } catch (\Throwable $e) {
                header('Location: /admin/?a=orders&view=' . $cid . '&err=' . urlencode($e->getMessage())); exit;
            }
            header('Location: /admin/?a=orders&view=' . $cid . '&done=1'); exit;
        }
        case 'order_cancel': {
            $cid = (int)($_POST['id'] ?? 0);
            $op = (Auth::user()['name'] ?? '') !== '' ? Auth::user()['name'] : (Auth::user()['code'] ?? 'admin');
            $reason = trim((string)($_POST['reason'] ?? ''));
            if ($reason === '') { $reason = '后台手动取消'; }
            try {
                Order::cancelOrder($cid, $reason, $op, false);
            } catch (\Throwable $e) {
                header('Location: /admin/?a=orders&view=' . $cid . '&err=' . urlencode($e->getMessage())); exit;
            }
            header('Location: /admin/?a=orders&view=' . $cid . '&done=1'); exit;
        }
        case 'order_scan': {
            $n = Order::scanTimeouts(0);
            header('Location: /admin/?a=orders&scanned=' . (int)$n); exit;
        }
        case 'order_setting_save': {
            $ch = max(1, min(720, (int)($_POST['order_confirm_hours'] ?? 24)));
            $ph = max(1, min(720, (int)($_POST['order_pay_hours'] ?? 24)));
            Setting::set('order_confirm_hours', (string)$ch);
            Setting::set('order_pay_hours', (string)$ph);
            header('Location: /admin/?a=orders&done=1'); exit;
        }
        case 'order_amount_adjust': {
            $aid = (int)($_POST['id'] ?? 0);
            $op = (Auth::user()['name'] ?? '') !== '' ? Auth::user()['name'] : (Auth::user()['code'] ?? 'admin');
            try {
                Order::adjustAmount($aid, $_POST, $op);
            } catch (\Throwable $e) {
                header('Location: /admin/?a=orders&view=' . $aid . '&err=' . urlencode($e->getMessage())); exit;
            }
            header('Location: /admin/?a=orders&view=' . $aid . '&done=1'); exit;
        }
        case 'order_contract_upload': {
            $cid = (int)($_POST['id'] ?? 0);
            $op = (Auth::user()['name'] ?? '') !== '' ? Auth::user()['name'] : (Auth::user()['code'] ?? 'admin');
            try {
                $order = Order::find($cid);
                if (!$order) { throw new RuntimeException('订单不存在'); }
                $source = (string)($_POST['contract_source'] ?? 'upload_signed');
                if (!in_array($source, ['upload_signed', 'upload_pending'], true)) { $source = 'upload_signed'; }
                $externalNo = trim((string)($_POST['external_no'] ?? ''));
                $sourceNote = trim((string)($_POST['source_note'] ?? ''));
                $memberName = trim((string)($order['xingming'] ?? ''));
                if ($memberName === '') { $memberName = trim((string)($order['member_name'] ?? '')); }
                $newCid = Contract::saveUploadedPdf(
                    $_FILES['contract_file'] ?? [],
                    $cid,
                    (int)($order['member_id'] ?? 0),
                    $op,
                    $source,
                    ['external_no' => $externalNo, 'source_note' => $sourceNote, 'signed_name' => $memberName]
                );
                $fname = (string)($_FILES['contract_file']['name'] ?? ('合同记录#' . $newCid));
                if ($source === 'upload_signed') {
                    // 外部 / 线下已签：上传即置已签署并推进状态机（已确认→已签约；已付款→已交费），免会员再签
                    Order::afterContractSigned($cid);
                    OrderLog::add($cid, 'contract_upload', '', 'signed',
                        '后台上传已签合同 PDF（合同记录 #' . $newCid . '，文件：' . $fname
                        . ($externalNo !== '' ? '，外部合同号：' . $externalNo : '') . '），上传人：' . $op . '，免会员再签', $op);
                    OrderMessage::add($cid, (int)($order['member_id'] ?? 0), 'contract', '合同已归档',
                        '订单 ' . $order['ordernum'] . ' 的合同已由后台上传归档，您可在订单详情查看/下载，随后可完成付款。');
                } else {
                    // 待签：会员在前台查看并确认签署后即作为最终合同生效
                    OrderLog::add($cid, 'contract_upload', '', 'draft',
                        '后台上传待签合同 PDF（合同记录 #' . $newCid . '，文件：' . $fname . '），上传人：' . $op . '，等待会员前台确认签署', $op);
                    OrderMessage::add($cid, (int)($order['member_id'] ?? 0), 'contract', '待签合同已上传',
                        '订单 ' . $order['ordernum'] . ' 的合同 PDF 已上传，请在订单详情查看并确认签署，签署后即生效。');
                }
            } catch (\Throwable $e) {
                header('Location: /admin/?a=orders&view=' . $cid . '&err=' . urlencode($e->getMessage())); exit;
            }
            header('Location: /admin/?a=orders&view=' . $cid . '&done=1'); exit;
        }
        case 'order_contract_delete': {
            $cid = (int)($_POST['id'] ?? 0);
            $contractId = (int)($_POST['contract_id'] ?? 0);
            $op = (Auth::user()['name'] ?? '') !== '' ? Auth::user()['name'] : (Auth::user()['code'] ?? 'admin');
            try {
                $order = Order::find($cid);
                if (!$order) { throw new RuntimeException('订单不存在'); }
                $c = Contract::find($contractId);
                if (!$c || (int)($c['order_id'] ?? 0) !== $cid) { throw new RuntimeException('合同不存在或不属于该订单'); }
                // 已签署合同是归档凭证（外部/线下已签 或 会员站内确认），一律不物理删除；
                // 如需更换请重新上传新 PDF，旧版本保留留档。仅未生效的待签(draft)合同可删除。
                if (($c['status'] ?? '') === 'signed') {
                    throw new RuntimeException('该合同已签署并归档，不能删除；如需更换请重新上传新的合同 PDF，原合同保留留档');
                }
                $fname = (string)($c['file_name'] ?? ('#' . $contractId));
                Contract::deleteWithFile($contractId);
                OrderLog::add($cid, 'contract_delete', '', '', '后台删除待签合同记录 #' . $contractId . '（文件：' . $fname . '），操作人：' . $op, $op);
            } catch (\Throwable $e) {
                header('Location: /admin/?a=orders&view=' . $cid . '&err=' . urlencode($e->getMessage())); exit;
            }
            header('Location: /admin/?a=orders&view=' . $cid . '&done=1'); exit;
        }
        case 'member_update': {
            $mid = (int)($_POST['id'] ?? 0);
            $errs = Member::adminUpdate($mid, $_POST);
            if ($errs) {
                header('Location: /admin/?a=members&view=' . $mid . '&err=' . urlencode(implode('；', $errs)));
                exit;
            }
            header('Location: /admin/?a=members&view=' . $mid . '&done=1'); exit;
        }
        case 'member_status': {
            $mid = (int)($_POST['id'] ?? 0);
            $st = ($_POST['status'] ?? '1') === '1' ? '1' : '0';
            Member::adminSetStatus($mid, $st);
            header('Location: /admin/?a=members&view=' . $mid . '&done=1'); exit;
        }
        case 'member_reset_password': {
            $mid = (int)($_POST['id'] ?? 0);
            $errs = Member::adminResetPassword($mid, (string)($_POST['new_password'] ?? ''));
            if ($errs) {
                header('Location: /admin/?a=members&view=' . $mid . '&err=' . urlencode(implode('；', $errs)));
                exit;
            }
            header('Location: /admin/?a=members&view=' . $mid . '&done=1'); exit;
        }
        case 'member_delete': {
            $mid = (int)($_POST['id'] ?? 0);
            $op = (Auth::user()['name'] ?? '') !== '' ? Auth::user()['name'] : (Auth::user()['code'] ?? 'admin');
            try {
                Member::adminDelete($mid, $op); // #299 移入回收站（软删）
            } catch (\Throwable $e) {
                header('Location: /admin/?a=members&err=' . urlencode($e->getMessage()));
                exit;
            }
            header('Location: /admin/?a=members&done=1'); exit;
        }
        case 'member_restore': {
            $mid = (int)($_POST['id'] ?? 0);
            $op = (Auth::user()['name'] ?? '') !== '' ? Auth::user()['name'] : (Auth::user()['code'] ?? 'admin');
            try {
                Member::adminRestore($mid, $op);
            } catch (\Throwable $e) {
                header('Location: /admin/?a=members&trash=1&err=' . urlencode($e->getMessage())); exit;
            }
            header('Location: /admin/?a=members&trash=1&done=1'); exit;
        }
        case 'member_purge': {
            $mid = (int)($_POST['id'] ?? 0);
            try {
                Member::adminPurge($mid); // 物理彻底删除（有订单会拒绝）
            } catch (\Throwable $e) {
                header('Location: /admin/?a=members&trash=1&err=' . urlencode($e->getMessage())); exit;
            }
            header('Location: /admin/?a=members&trash=1&done=1'); exit;
        }
        case 'message_send': {
            if (!Auth::can('members')) { http_response_code(403); echo '无权限'; exit; }
            $target = (($_POST['target'] ?? '') === 'all') ? 'all' : 'one';
            $title = trim((string)($_POST['title'] ?? ''));
            $content = trim((string)($_POST['content'] ?? ''));
            if ($title === '' || $content === '') {
                header('Location: /admin/?a=messages&err=' . urlencode('标题和内容不能为空')); exit;
            }
            $title = mb_substr($title, 0, 190);
            $content = mb_substr($content, 0, 1000);
            if ($target === 'all') {
                $ids = Member::activeIdsForBroadcast();
                if (!$ids) {
                    header('Location: /admin/?a=messages&err=' . urlencode('没有可发送的正常启用会员')); exit;
                }
                $n = OrderMessage::addAdminBroadcast($ids, $title, $content);
                header('Location: /admin/?a=messages&done=' . $n); exit;
            }
            $mid = (int)($_POST['member_id'] ?? 0);
            $m = $mid > 0 ? Member::findById($mid) : null;
            if (!$m || !empty($m['deleted_at'])) {
                header('Location: /admin/?a=messages&err=' . urlencode('请选择有效的未删除会员')); exit;
            }
            OrderMessage::addAdmin($mid, $title, $content);
            header('Location: /admin/?a=messages&done=1'); exit;
        }
        case 'custom_status': {
            $cid = (int)($_POST['id'] ?? 0);
            $cStatus = trim((string)($_POST['status'] ?? ''));
            $cOp = (Auth::user()['name'] ?? '') !== '' ? Auth::user()['name'] : (Auth::user()['code'] ?? 'admin');
            try {
                CustomInquiry::updateStatus($cid, $cStatus, $cOp);
            } catch (\Throwable $e) {
                header('Location: /admin/?a=custom&view=' . $cid . '&err=' . urlencode($e->getMessage())); exit;
            }
            header('Location: /admin/?a=custom&view=' . $cid . '&done=1'); exit;
        }
        case 'custom_note': {
            $cid = (int)($_POST['id'] ?? 0);
            $cOp = (Auth::user()['name'] ?? '') !== '' ? Auth::user()['name'] : (Auth::user()['code'] ?? 'admin');
            CustomInquiry::saveNote(
                $cid,
                (string)($_POST['admin_note'] ?? ''),
                $cOp,
                (string)($_POST['next_follow_at'] ?? ''),
                (string)($_POST['channel'] ?? ''),
                (int)($_POST['visible'] ?? 0)
            );
            header('Location: /admin/?a=custom&view=' . $cid . '&done=1'); exit;
        }
        case 'custom_assign': {
            $cid = (int)($_POST['id'] ?? 0);
            $ownerId = (int)($_POST['owner_admin_id'] ?? 0);
            $cOp = (Auth::user()['name'] ?? '') !== '' ? Auth::user()['name'] : (Auth::user()['code'] ?? 'admin');
            $ownerName = '';
            if ($ownerId > 0) {
                $oa = $pdo->prepare("SELECT ushowname, adminc FROM sys_admin WHERE id = ?");
                $oa->execute([$ownerId]);
                $orow = $oa->fetch();
                if (!$orow) {
                    header('Location: /admin/?a=custom&view=' . $cid . '&err=' . urlencode('所选负责人不存在')); exit;
                }
                $ownerName = (string)($orow['ushowname'] ?: $orow['adminc']);
            }
            CustomInquiry::assignOwner($cid, $ownerId, $ownerName, $cOp);
            header('Location: /admin/?a=custom&view=' . $cid . '&done=1'); exit;
        }
        case 'custom_convert': {
            $cid = (int)($_POST['id'] ?? 0);
            $tourId = (int)($_POST['tour_id'] ?? 0);
            $cOp = (Auth::user()['name'] ?? '') !== '' ? Auth::user()['name'] : (Auth::user()['code'] ?? 'admin');
            if ($tourId <= 0) {
                header('Location: /admin/?a=custom&view=' . $cid . '&err=' . urlencode('请填写已录入的线路 ID')); exit;
            }
            CustomInquiry::markConverted($cid, $tourId, $cOp);
            header('Location: /admin/?a=custom&view=' . $cid . '&done=1'); exit;
        }
        case 'custom_delete': {
            $cid = (int)($_POST['id'] ?? 0);
            CustomInquiry::softDelete($cid);
            header('Location: /admin/?a=custom&done=1'); exit;
        }
        case 'custom_restore': {
            $cid = (int)($_POST['id'] ?? 0);
            CustomInquiry::restore($cid);
            header('Location: /admin/?a=custom&trash=1&done=1'); exit;
        }
        case 'custom_purge': {
            $cid = (int)($_POST['id'] ?? 0);
            CustomInquiry::purge($cid);
            header('Location: /admin/?a=custom&trash=1&done=1'); exit;
        }
        case 'custom_batch': {
            $ids = $_POST['ids'] ?? [];
            if (!is_array($ids)) { $ids = []; }
            $bact = trim((string)($_POST['batch_action'] ?? ''));
            $cOp = (Auth::user()['name'] ?? '') !== '' ? Auth::user()['name'] : (Auth::user()['code'] ?? 'admin');
            $extra = [];
            if ($bact === 'status') {
                $extra['status'] = trim((string)($_POST['status'] ?? ''));
            } elseif ($bact === 'assign') {
                $ownerId = (int)($_POST['owner_admin_id'] ?? 0);
                $ownerName = '';
                if ($ownerId > 0) {
                    $oa = $pdo->prepare("SELECT ushowname, adminc FROM sys_admin WHERE id = ?");
                    $oa->execute([$ownerId]);
                    $orow = $oa->fetch();
                    if ($orow) { $ownerName = (string)($orow['ushowname'] ?: $orow['adminc']); }
                }
                $extra['owner_admin_id'] = $ownerId;
                $extra['owner_name'] = $ownerName;
            }
            $n = CustomInquiry::batch($ids, $bact, $cOp, $extra);
            header('Location: /admin/?a=custom&done=1&batch=' . $n); exit;
        }
        case 'banner_save': {
            $id = (int)($_POST['id'] ?? 0);
            $oldBannerImg = '';
            if ($id > 0) {
                $bStmt = $pdo->prepare("SELECT imgpath FROM flash_img WHERE id = ?");
                $bStmt->execute([$id]);
                $oldBannerImg = (string)($bStmt->fetchColumn() ?: '');
            }
            $fields = [
                'title' => trim($_POST['title'] ?? ''),
                'imgpath' => trim($_POST['imgpath'] ?? ''),
                'href' => trim($_POST['href'] ?? ''),
                'types' => trim($_POST['types'] ?? 'top'),
                'sortid' => (int)($_POST['sortid'] ?? 0),
            ];
            $up = admin_upload_image('imgfile', 'banner');
            if ($up) { $fields['imgpath'] = $up; }
            Banner::save($fields, $id);
            if ($up) { upload_safe_delete_old($oldBannerImg, $up); }
            header('Location: /admin/?a=banners'); exit;
        }
        case 'banner_del': {
            Banner::delete((int)($_POST['id'] ?? 0));
            header('Location: /admin/?a=banners'); exit;
        }
        case 'banner_pixabay_pick': {
            // 图片/轮播管理：后台人工从 Pixabay 选定图片，服务端校验来源主机并下载本地化、更新 flash_img.imgpath、写版权流水
            $bannerId = (int)($_POST['bannerid'] ?? 0);
            $hit = [
                'pixabay_id'   => trim((string)($_POST['pixabay_id'] ?? '')),
                'image_url'    => trim((string)($_POST['image_url'] ?? '')),
                'preview_url'  => trim((string)($_POST['preview_url'] ?? '')),
                'page_url'     => trim((string)($_POST['page_url'] ?? '')),
                'author'       => trim((string)($_POST['author'] ?? '')),
                'author_id'    => trim((string)($_POST['author_id'] ?? '')),
                'tags'         => trim((string)($_POST['tags'] ?? '')),
            ];
            $res = Pixabay::pickForBanner($bannerId, $hit);
            if (!empty($res['ok'])) {
                header('Location: /admin/?a=banners&edit=' . $bannerId . '&banner_picked=1'); exit;
            }
            header('Location: /admin/?a=banners&edit=' . $bannerId . '&banner_pick_err=' . urlencode((string)($res['msg'] ?? '选图失败'))); exit;
        }
        case 'admin_save': {
            // 管理员账号管理：超管，或被授予 admins 板块的普通管理员
            if (!Auth::can('admins')) { http_response_code(403); echo '无权限管理管理员账号'; exit; }
            $actorSuper = Auth::isSuper();
            $id = (int)($_POST['id'] ?? 0);
            $adminc = trim($_POST['adminc'] ?? '');
            $ushowname = trim($_POST['ushowname'] ?? '');
            $role = ($_POST['role'] ?? 'admin') === 'super' ? 'super' : 'admin';
            // 普通管理员即使被授予 admins 权限，也不能创建/设置超级管理员账号（防提权）
            if (!$actorSuper && $role === 'super') {
                http_response_code(403); echo '仅超级管理员可创建或设置超级管理员账号'; exit;
            }
            $password = (string)($_POST['password'] ?? '');
            // 勾选的板块码，过滤非法值；系统设置类板块仅超管可拥有，普通管理员保存时强制剔除
            $allowedSec = array_keys($ADMIN_SECTIONS);
            if ($role !== 'super') {
                $allowedSec = array_values(array_diff($allowedSec, Auth::SUPER_ONLY_SECTIONS));
            }
            $secs = array_values(array_intersect(array_map('strval', (array)($_POST['sections'] ?? [])), $allowedSec));
            $sections = $role === 'super' ? '*' : implode(',', $secs);
            $err = '';

            if ($id > 0) {
                // 应急账号不允许在后台修改（含改密、改角色、改板块）
                $chk = $pdo->prepare("SELECT emergency FROM sys_admin WHERE id = ?");
                $chk->execute([$id]);
                if ((int)($chk->fetchColumn() ?: 0) === 1) {
                    $err = '应急账号不允许在后台修改';
                }
                // 普通管理员不能修改超级管理员账号（防提权）
                if ($err === '' && !$actorSuper) {
                    $chkRole = $pdo->prepare("SELECT role FROM sys_admin WHERE id = ?");
                    $chkRole->execute([$id]);
                    if (($chkRole->fetchColumn() ?: 'admin') === 'super') {
                        $err = '仅超级管理员可修改超级管理员账号';
                    }
                }
                // 编辑：账号不可改，校验重名
                $dup = $pdo->prepare("SELECT COUNT(*) FROM sys_admin WHERE LOWER(adminc) = LOWER(?) AND id <> ?");
                $dup->execute([$adminc, $id]);
                if ($dup->fetchColumn() > 0) $err = '登录账号已存在';
                if ($err === '') {
                    $up = $pdo->prepare("UPDATE sys_admin SET ushowname = ?, role = ?, sections = ? WHERE id = ?");
                    $up->execute([$ushowname, $role, $sections, $id]);
                    if ($password !== '') {
                        if (mb_strlen($password) < 6) { $err = '密码至少 6 位'; }
                        else {
                            $pdo->prepare("UPDATE sys_admin SET password_hash = ?, adminm = '' WHERE id = ?")
                                ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
                        }
                    }
                }
            } else {
                if ($adminc === '') $err = '请填写登录账号';
                elseif (mb_strlen($password) < 6) $err = '初始密码至少 6 位';
                else {
                    $dup = $pdo->prepare("SELECT COUNT(*) FROM sys_admin WHERE LOWER(adminc) = LOWER(?)");
                    $dup->execute([$adminc]);
                    if ($dup->fetchColumn() > 0) {
                        $err = '登录账号已存在';
                    } else {
                        // 反向校验：后台管理员账号不得与前台会员用户名重复（大小写不敏感）
                        $dupMember = $pdo->prepare("SELECT COUNT(*) FROM web_datauser WHERE LOWER(uinputname) = LOWER(?)");
                        $dupMember->execute([$adminc]);
                        if ($dupMember->fetchColumn() > 0) $err = '该账号与前台会员用户名重复，请更换';
                    }
                }
                if ($err === '') {
                    $newId = (int)$pdo->query("SELECT COALESCE(MAX(id),0)+1 FROM sys_admin")->fetchColumn();
                    $maxSort = (int)$pdo->query("SELECT COALESCE(MAX(sortid),0) FROM sys_admin")->fetchColumn();
                    // code 列有 UNIQUE 约束；历史账号 code（如 U4/U5）可能与新 id 脱钩，
                    // 不能用 'U'.id 直接拼接（会撞唯一键抛 500）。改为随机 code 并查重，与 id 解耦。
                    do {
                        $newCode = 'U' . strtoupper(substr(bin2hex(random_bytes(6)), 0, 10));
                        $codeChk = $pdo->prepare("SELECT 1 FROM sys_admin WHERE code = ?");
                        $codeChk->execute([$newCode]);
                    } while ($codeChk->fetchColumn());
                    try {
                        $pdo->prepare("INSERT INTO sys_admin (id, code, sections, sortid, adminc, adminm, ushowname, password_hash, role)
                            VALUES (?,?,?,?,?,?,?,?,?)")
                            ->execute([$newId, $newCode, $sections, $maxSort + 1, $adminc, '', $ushowname ?: $adminc, password_hash($password, PASSWORD_DEFAULT), $role]);
                    } catch (\Throwable $e) {
                        // 唯一冲突等写入异常转为表单错误回显，避免白屏 500
                        $err = '保存失败：账号编号冲突或数据库写入异常，请重试；若反复出现请联系技术人员。';
                    }
                }
            }
            if ($err !== '') {
                $adminError = $err;
                $action = 'admins';
                break;
            }
            header('Location: /admin/?a=admins&ok=1'); exit;
        }
        case 'admin_del': {
            if (!Auth::can('admins')) { http_response_code(403); echo '无权限'; exit; }
            $delId = (int)($_POST['id'] ?? 0);
            $chk = $pdo->prepare("SELECT emergency, role FROM sys_admin WHERE id = ?");
            $chk->execute([$delId]);
            $delRow = $chk->fetch() ?: [];
            $isEmergency = (int)($delRow['emergency'] ?? 0);
            $isSuperTarget = (($delRow['role'] ?? 'admin') === 'super');
            // 普通管理员不能删除超级管理员/应急账号，也不能删除自己
            if (!Auth::isSuper() && $isSuperTarget) { http_response_code(403); echo '仅超级管理员可删除超级管理员账号'; exit; }
            if ($delId !== (int)$_SESSION['admin_id'] && $isEmergency !== 1) {
                $pdo->prepare("DELETE FROM sys_admin WHERE id = ?")->execute([$delId]);
            }
            header('Location: /admin/?a=admins'); exit;
        }
        case 'admin_log_del': {
            // 管理日志单条删除：仅应急超管（隐藏 administrator）；普通超管/管理员一律 403
            if (!Auth::isEmergencyAdmin()) { http_response_code(403); echo '仅应急超管可删除管理日志'; exit; }
            AdminActionLog::deleteOne((int)($_POST['id'] ?? 0));
            header('Location: /admin/?a=admin_log&del=1'); exit;
        }
        case 'admin_log_clear': {
            // 管理日志清空：仅应急超管；物理删除全部日志且不保留任何凭证，不可恢复。
            // 应急超管操作已在 AdminActionLog::record() 底层跳过埋点（不写 admin_action_log），clearAll() 直接清空全表。
            if (!Auth::isEmergencyAdmin()) { http_response_code(403); echo '仅应急超管可清空管理日志'; exit; }
            AdminActionLog::clearAll();
            header('Location: /admin/?a=admin_log&cleared=1'); exit;
        }
        case 'pixabay_log_clear': {
            // 图片使用流水清空：仅应急超管；物理删除 image_usage_log 全部流水并重置自增序列。
            // 注意：只清流水记录，不删 uploads/ 下物理图片（图片仍被线路/Banner 等业务引用）。
            // 应急超管操作在 AdminActionLog::recordFromRequest() 底层跳过埋点；普通超管在本 case 被 403（其越权尝试会留审计）。
            if (!Auth::isEmergencyAdmin()) { http_response_code(403); echo '仅应急超管可清空图片使用记录'; exit; }
            ImageUsageLog::clearAll();
            header('Location: /admin/?a=pixabay_log&cleared=1'); exit;
        }
        case 'section_save': {
            // 栏目改名 / 排序 / 导航显隐 / 启停（超管或被授予 sections 板块）
            if (!Auth::can('sections')) { http_response_code(403); echo '无权限管理栏目'; exit; }
            $pkid = trim($_POST['pkid'] ?? '');
            $row = Section::find($pkid);
            if (!$row) { header('Location: /admin/?a=sections&ok=0'); exit; }
            $cname = trim($_POST['cname'] ?? '');
            $sortid = (int)($_POST['sortid'] ?? 0);
            $inNav = isset($_POST['in_nav']) ? 1 : 0;
            $visible = isset($_POST['visible']) ? 1 : 0;
            $homeShow = isset($_POST['home_show']) ? 1 : 0;
            if ($cname === '') { $sectionError = '栏目名称不能为空'; $action = 'sections'; break; }
            Section::saveMeta($pkid, $cname, $sortid, $inNav, $visible, $homeShow);
            header('Location: /admin/?a=sections&ok=1'); exit;
        }
        case 'section_add': {
            if (!Auth::can('sections')) { http_response_code(403); echo '无权限管理栏目'; exit; }
            $model = ($_POST['model'] ?? '') === 'news' ? 'news' : 'line';
            $cname = trim($_POST['cname'] ?? '');
            $sortid = (int)($_POST['sortid'] ?? 0);
            $inNav = isset($_POST['in_nav']) ? 1 : 0;
            if ($cname === '') { $sectionError = '请填写栏目名称'; $action = 'sections'; break; }
            Section::add(['model' => $model, 'cname' => $cname, 'sortid' => $sortid, 'inNav' => $inNav]);
            header('Location: /admin/?a=sections&ok=1'); exit;
        }
        case 'section_del': {
            if (!Auth::can('sections')) { http_response_code(403); echo '无权限管理栏目'; exit; }
            $pkid = trim($_POST['pkid'] ?? '');
            $row = Section::find($pkid);
            if (!$row) { header('Location: /admin/?a=sections'); exit; }
            // 栏目下仍有内容时禁止删除
            $cnt = Section::contentCount($pkid, $row['model']);
            if ($cnt > 0) {
                $sectionError = '该栏目下仍有内容（' . $cnt . ' 条），请先迁移或删除内容后再删栏目';
                $action = 'sections'; break;
            }
            Section::delete($pkid);
            header('Location: /admin/?a=sections&ok=1'); exit;
        }
        case 'section_move': {
            // 业务栏目上移/下移（同模型内交换排序值，超管或被授予 sections 板块）
            if (!Auth::can('sections')) { http_response_code(403); echo '无权限管理栏目'; exit; }
            $pkid = trim($_POST['pkid'] ?? '');
            $dir = ($_POST['dir'] ?? '') === 'up' ? 'up' : 'down';
            $row = Section::find($pkid);
            if (!$row) { header('Location: /admin/?a=sections'); exit; }
            Section::move($pkid, $dir);
            header('Location: /admin/?a=sections'); exit;
        }
        case 'menu_move': {
            // 固定功能菜单上移/下移（超管或被授予 sections 板块）
            if (!Auth::can('sections')) { http_response_code(403); echo '无权限管理菜单'; exit; }
            $mkey = trim($_POST['mkey'] ?? '');
            $dir = ($_POST['dir'] ?? '') === 'up' ? 'up' : 'down';
            AdminMenu::move($mkey, $dir);
            header('Location: /admin/?a=sections'); exit;
        }
        case 'blockword_save': {
            if (!Auth::can('blockwords')) { http_response_code(403); echo '无权限'; exit; }
            [$ok, $err] = Blockword::add((string)($_POST['word'] ?? ''));
            if (!$ok) { $bwError = $err; $action = 'blockwords'; break; }
            header('Location: /admin/?a=other&bwok=1#card-blockwords'); exit;
        }
        case 'blockword_del': {
            if (!Auth::can('blockwords')) { http_response_code(403); echo '无权限'; exit; }
            Blockword::remove((int)($_POST['id'] ?? 0));
            header('Location: /admin/?a=other&bwok=1#card-blockwords'); exit;
        }
        case 'blockword_bulk_del': {
            if (!Auth::can('blockwords')) { http_response_code(403); echo '无权限'; exit; }
            $ids = $_POST['ids'] ?? [];
            Blockword::bulkRemove(is_array($ids) ? $ids : []);
            header('Location: /admin/?a=other&bwok=1#card-blockwords'); exit;
        }
        case 'blockword_import': {
            if (!Auth::can('blockwords')) { http_response_code(403); echo '无权限'; exit; }
            $f = $_FILES['wordfile'] ?? null;
            $err = '';
            if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                $err = '请选择要上传的 txt 文件';
            } elseif ($f['error'] !== UPLOAD_ERR_OK) {
                $err = '文件上传失败';
            } elseif (($f['size'] ?? 0) > 512 * 1024) {
                $err = '文件过大，限 512KB';
            } elseif (strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)) !== 'txt') {
                $err = '仅支持 txt 纯文本文件';
            } else {
                $raw = (string)file_get_contents((string)$f['tmp_name']);
                $enc = mb_detect_encoding($raw, ['UTF-8', 'GBK', 'GB18030', 'BIG5', 'UTF-16'], true);
                if ($enc && $enc !== 'UTF-8') $raw = mb_convert_encoding($raw, 'UTF-8', $enc);
                $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw); // 去 BOM
                $parts = preg_split('/[\r\n,，、;；\t]+/u', $raw) ?: [];
                $res = Blockword::bulkAdd($parts);
                header('Location: /admin/?a=other&bwok=1&added=' . $res['added'] . '&dup=' . $res['dup'] . '#card-blockwords'); exit;
            }
            $bwError = $err;
            $action = 'blockwords';
            break;
        }
        case 'setting_save': {
            if (!Auth::can('settings')) { http_response_code(403); echo '无权限'; exit; }
            Setting::saveSite($_POST);
            $oldLogo = Setting::get('site_logo');
            $logo = admin_upload_image('logo_file', 'logo');
            if ($logo) { Setting::set('site_logo', $logo); upload_safe_delete_old($oldLogo, $logo); }
            $oldFav = Setting::get('site_favicon');
            $fav = admin_upload_image('favicon_file', 'favicon');
            if ($fav) { Setting::set('site_favicon', $fav); upload_safe_delete_old($oldFav, $fav); }
            $oldQw = Setting::get('site_qrcode_wechat');
            $qw = admin_upload_image('qrcode_wechat_file', 'qrcode');
            if ($qw) { Setting::set('site_qrcode_wechat', $qw); upload_safe_delete_old($oldQw, $qw); }
            $oldQd = Setting::get('site_qrcode_douyin');
            $qd = admin_upload_image('qrcode_douyin_file', 'qrcode');
            if ($qd) { Setting::set('site_qrcode_douyin', $qd); upload_safe_delete_old($oldQd, $qd); }
            $oldQx = Setting::get('site_qrcode_xhs');
            $qx = admin_upload_image('qrcode_xhs_file', 'qrcode');
            if ($qx) { Setting::set('site_qrcode_xhs', $qx); upload_safe_delete_old($oldQx, $qx); }
            $oldQs = Setting::get('site_qrcode_service');
            $qs = admin_upload_image('qrcode_service_file', 'qrcode');
            if ($qs) { Setting::set('site_qrcode_service', $qs); upload_safe_delete_old($oldQs, $qs); }
            header('Location: /admin/?a=settings&ok=1'); exit;
        }
        case 'other_save': {
            if (!Auth::can('other')) { http_response_code(403); echo '无权限'; exit; }
            Setting::set('member_open', isset($_POST['member_open']) ? '1' : '0');
            Setting::set('member_forgot_anti_enum', isset($_POST['member_forgot_anti_enum']) ? '1' : '0');
            Setting::saveReservedNames((string)($_POST['member_reserved_names'] ?? ''));
            header('Location: /admin/?a=other&ok=1#card-member'); exit;
        }
        case 'ground_config_save': {
            if (!Auth::isSuper()) { http_response_code(403); echo '无权限：区域聚合配置仅超级管理员可修改'; exit; }
            $enabled = isset($_POST['enabled']) ? '1' : '0';
            $hideDom = isset($_POST['hide_domestic']) ? '1' : '0';
            $provinces = isset($_POST['provinces']) && is_array($_POST['provinces']) ? $_POST['provinces'] : [];
            $valid = [];
            if ($provinces) {
                $domPkid = Section::pkidByRole('domestic', 'CK02');
                $ph = implode(',', array_fill(0, count($provinces), '?'));
                $gq = $pdo->prepare("SELECT pkid FROM code_mudi WHERE pid = ? AND levels = 2 AND pkid IN ($ph)");
                $gq->execute(array_merge([$domPkid], array_values($provinces)));
                $valid = $gq->fetchAll(PDO::FETCH_COLUMN);
            }
            Setting::set('ground_province_config', json_encode([
                'enabled' => $enabled,
                'hide_domestic' => $hideDom,
                'provinces' => array_values(array_map('strval', $valid)),
            ], JSON_UNESCAPED_UNICODE));
            // 已迁移至「线路分类管理」：保存后回到分类管理页并保留当前栏目 tab（默认国内 CK02）
            $backSec = trim((string)($_POST['sec'] ?? 'CK02'));
            if (!in_array($backSec, $lineIds, true)) { $backSec = 'CK02'; }
            header('Location: /admin/?a=categories&sec=' . urlencode($backSec) . '&groundok=1'); exit;
        }
        case 'captcha_save': {
            if (!Auth::can('other')) { http_response_code(403); echo '无权限'; exit; }
            Setting::set('admin_captcha_enabled', isset($_POST['admin_captcha_enabled']) ? '1' : '0');
            Setting::set('member_captcha_enabled', isset($_POST['member_captcha_enabled']) ? '1' : '0');
            header('Location: /admin/?a=other&captcha_ok=1#card-captcha'); exit;
        }
        case 'reset_site': {
            if (!Auth::can('settings')) { http_response_code(403); echo '无权限'; exit; }
            Setting::resetSite();
            header('Location: /admin/?a=settings&ok=1&reset=1'); exit;
        }
        case 'smtp_save': {
            if (!Auth::can('other')) { http_response_code(403); echo '无权限'; exit; }
            Setting::saveSmtp($_POST);
            header('Location: /admin/?a=other&smtp_ok=1#card-smtp'); exit;
        }
        case 'smtp_test': {
            if (!Auth::can('other')) { http_response_code(403); echo '无权限'; exit; }
            $testEmail = trim((string)($_POST['test_email'] ?? ''));
            $res = (new Mailer())->testSend($testEmail);
            if (!empty($res['ok'])) {
                header('Location: /admin/?a=other&smtp_test=ok#card-smtp'); exit;
            }
            header('Location: /admin/?a=other&smtp_err=' . urlencode((string)($res['msg'] ?? '发送失败')) . '#card-smtp'); exit;
        }
        case 'pixabay_save': {
            if (!Auth::can('other')) { http_response_code(403); echo '无权限'; exit; }
            Setting::savePixabay($_POST);
            header('Location: /admin/?a=other&pixabay_ok=1#card-pixabay'); exit;
        }
        case 'pixabay_test': {
            if (!Auth::can('other')) { http_response_code(403); echo '无权限'; exit; }
            $res = Pixabay::ping();
            if (!empty($res['ok'])) {
                header('Location: /admin/?a=other&pixabay_test=ok#card-pixabay'); exit;
            }
            header('Location: /admin/?a=other&pixabay_err=' . urlencode((string)($res['msg'] ?? '连接失败')) . '#card-pixabay'); exit;
        }
        case 'notify_save': {
            if (!Auth::can('other')) { http_response_code(403); echo '无权限'; exit; }
            Setting::saveNotify($_POST);
            header('Location: /admin/?a=other&notify_ok=1#card-notify'); exit;
        }
        case 'navflyout_save': {
            if (!Auth::can('navflyout')) { http_response_code(403); echo '无权限'; exit; }
            $titles = $_POST['g_title'] ?? [];
            $pids   = $_POST['g_pid'] ?? [];
            $globals= $_POST['g_global'] ?? [];
            $panels = $_POST['g_panel'] ?? [];
            $hots   = $_POST['g_hot'] ?? [];
            $photos = $_POST['g_photos'] ?? [];
            $subT   = $_POST['sub_t'] ?? [];
            $subL   = $_POST['sub_l'] ?? [];
            $groups = [];
            if (is_array($titles)) {
                foreach ($titles as $gi => $title) {
                    $subs = [];
                    $tArr = is_array($subT[$gi] ?? null) ? $subT[$gi] : [];
                    $lArr = is_array($subL[$gi] ?? null) ? $subL[$gi] : [];
                    foreach ($tArr as $si => $st) {
                        $subs[] = ['t' => (string)$st, 'l' => (string)($lArr[$si] ?? '')];
                    }
                    $groups[] = [
                        'title'  => (string)$title,
                        'pid'    => (string)($pids[$gi] ?? ''),
                        'global' => isset($globals[$gi]),
                        'panel'  => (string)($panels[$gi] ?? ''),
                        'hot'    => (string)($hots[$gi] ?? ''),
                        'photos' => (string)($photos[$gi] ?? ''),
                        'subs'   => $subs,
                    ];
                }
            }
            NavFlyout::saveGroups($groups);
            header('Location: /admin/?a=navflyout&navok=1'); exit;
        }
        case 'navflyout_img_upload': {
            if (!Auth::can('navflyout')) { http_response_code(403); echo '无权限'; exit; }
            $imgName = trim((string)($_POST['img_name'] ?? ''));
            $oldNavImg = (string)(NavFlyout::imgMap()[$imgName] ?? '');
            $up = admin_upload_image('imgfile', 'navflyout');
            if ($imgName === '' || !$up) {
                header('Location: /admin/?a=navflyout&img_err=1'); exit;
            }
            NavFlyout::saveImg($imgName, $up);
            upload_safe_delete_old($oldNavImg, $up);
            // 导航弹层人工上传图也记入图片使用流水（source_type=upload，Pixabay 字段为空），便于侵权/用途全局反查
            try {
                ImageUsageLog::add([
                    'source_type'    => 'upload',
                    'local_path'     => $up,
                    'usage_type'     => 'nav_flyout',
                    'position_desc'  => '首页导航弹层地名图：' . $imgName,
                    'target_type'    => 'navflyout_place',
                    'target_id'      => $imgName,
                    'target_title'   => '首页导航弹层·' . $imgName,
                    'target_url'     => '/',
                    'admin_edit_url' => '/admin/?a=navflyout',
                    'trigger_source' => 'navflyout_upload',
                    'status'         => 'adopted',
                    'remark'         => '后台人工上传导航弹层图片（非 Pixabay 来源，Pixabay 字段为空）',
                ]);
            } catch (\Throwable $e) {
                error_log('[ImageUsageLog nav_flyout] ' . $e->getMessage());
            }
            header('Location: /admin/?a=navflyout&imgok=1'); exit;
        }
        case 'navflyout_img_del': {
            if (!Auth::can('navflyout')) { http_response_code(403); echo '无权限'; exit; }
            NavFlyout::removeImg((string)($_POST['img_name'] ?? ''));
            header('Location: /admin/?a=navflyout&imgdel=1'); exit;
        }
        case 'navflyout_links_save': {
            if (!Auth::can('navflyout')) { http_response_code(403); echo '无权限'; exit; }
            $lkName = $_POST['lk_name'] ?? [];
            $lkUrl  = $_POST['lk_url'] ?? [];
            $links = [];
            if (is_array($lkName)) {
                foreach ($lkName as $i => $n) {
                    $links[(string)$n] = (string)($lkUrl[$i] ?? '');
                }
            }
            NavFlyout::saveLinks($links);
            header('Location: /admin/?a=navflyout&linksok=1'); exit;
        }
        case 'navflyout_reset': {
            if (!Auth::can('navflyout')) { http_response_code(403); echo '无权限'; exit; }
            NavFlyout::reset();
            header('Location: /admin/?a=navflyout&reset=1'); exit;
        }
        case 'navflyout_sync_ground': {
            if (!Auth::can('navflyout')) { http_response_code(403); echo '无权限'; exit; }
            // 写前把当前导航配置原始 JSON 备份到 D:\temp\1（草稿备份，便于回滚）
            $rawJson = Setting::get(NavFlyout::KEY, '');
            if (is_string($rawJson) && $rawJson !== '') {
                $bakDir = 'D:/temp/1';
                if (!is_dir($bakDir)) { @mkdir($bakDir, 0777, true); }
                @file_put_contents($bakDir . '/navflyout_config.bak_' . date('Ymd_His') . '.json', $rawJson);
            }
            $syncRes = NavFlyout::syncGroundSub();
            if (empty($syncRes['ok'])) {
                header('Location: /admin/?a=navflyout&groundsync_err=1'); exit;
            }
            header('Location: /admin/?a=navflyout&groundsync=1'); exit;
        }
        case 'license_save': {
            // 授权期限管理仅应急超管（隐藏 administrator）可操作
            if (!Auth::isEmergencyAdmin()) { http_response_code(403); echo '无权限'; exit; }
            $licError = License::importToken((string)($_POST['license_token'] ?? ''));
            if ($licError !== null) {
                $action = 'license';
                break;
            }
            header('Location: /admin/?a=license&ok=1'); exit;
        }
        case 'admin_password': {
            $me = Auth::user();
            $st = $pdo->prepare("SELECT * FROM sys_admin WHERE id = ?");
            $st->execute([$_SESSION['admin_id']]);
            $row = $st->fetch();
            $old = (string)($_POST['oldpass'] ?? '');
            $new = (string)($_POST['newpass'] ?? '');
            $new2 = (string)($_POST['newpass2'] ?? '');
            $ok = !empty($row['password_hash']) && password_verify($old, $row['password_hash']);
            $pwdErr = '';
            if (!$ok) {
                $pwdErr = '原密码不正确';
            } elseif (mb_strlen($new) < 6) {
                $pwdErr = '新密码至少 6 位';
            } elseif ($new !== $new2) {
                $pwdErr = '两次输入的新密码不一致';
            } else {
                $pdo->prepare("UPDATE sys_admin SET password_hash = ?, adminm = '' WHERE id = ?")
                    ->execute([password_hash($new, PASSWORD_DEFAULT), $row['id']]);
                header('Location: /admin/?a=password&ok=1'); exit;
            }
            $me = Auth::user();
            $pwdError = $pwdErr;
            $action = 'password';
            break;
        }
    }
}

// 公共视图助手
function admin_view(string $name, array $data = []): void
{
    extract($data, EXTR_SKIP);
    require __DIR__ . '/../../app/views/admin/' . $name . '.php';
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title>云途智航旅行社管理系统 · 后台管理 <?= ADMIN_APP_VERSION ?></title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { font-family: "Microsoft YaHei", Verdana, Arial, sans-serif; background: #eef1f5; color: #333; }
  .admin-top { background: #3d5a80; color: #fff; padding: 12px 20px; display: flex; justify-content: space-between; align-items: center; }
  .admin-top a { color: #fff; text-decoration: none; }
  .admin-ver { font-size: 12px; font-weight: 400; opacity: .85; margin-left: 6px; }
  .admin-footer { background: #f4f6f9; border-top: 1px solid #e3e8ee; color: #7a8699; font-size: 12px; line-height: 1.9; padding: 12px 20px; text-align: center; }
  .admin-footer .af-ver { color: #3d5a80; font-weight: 700; }
  .admin-footer .af-note { color: #9aa5b1; }
  .admin-body { display: flex; min-height: calc(100vh - 48px); }
  .admin-side { width: 180px; background: #46637f; padding: 16px 0; }
  .admin-side a { display: block; color: #eaf0f5; padding: 11px 20px; text-decoration: none; font-size: 14px; }
  .admin-side a:hover, .admin-side a.on { background: #5b7d9c; color: #fff; }
  .admin-side details.group { margin: 0; }
  .admin-side summary.group-title { list-style: none; cursor: pointer; user-select: none;
    color: #eaf0f5; font-size: 14px; font-weight: 400; padding: 11px 20px; letter-spacing: normal;
    display: flex; justify-content: space-between; align-items: center; }
  .admin-side summary.group-title::-webkit-details-marker { display: none; }
  .admin-side summary.group-title::after { content: '▸'; color: #eaf0f5; font-size: 12px; }
  .admin-side details.group[open] summary.group-title::after { content: '▾'; }
  .admin-side .group-body a { padding-left: 30px; }
  .admin-main { flex: 1; padding: 20px; }
  .card { background: #fff; border: 1px solid #e3e8ee; border-radius: 6px; padding: 18px; }
  table { width: 100%; border-collapse: collapse; font-size: 13px; table-layout: auto; }
  th, td { padding: 9px 10px; border-bottom: 1px solid #eee; text-align: left; }
  main table img { max-width: 120px; height: auto; }
  .admin-main { min-width: 0; }
  .card { max-width: 100%; overflow-x: auto; }
  th { background: #f2f5f8; color: #3d5a80; }
  .btn { display: inline-block; background: #3d5a80; color: #fff; padding: 7px 14px; border-radius: 4px; text-decoration: none; border: 0; cursor: pointer; font-size: 13px; }
  .btn.orange { background: #e08a3c; }
  .btn.gray { background: #8a97a5; }
  .stat { display: flex; gap: 16px; margin-bottom: 18px; }
  .stat .box { background: #fff; border: 1px solid #e3e8ee; border-radius: 6px; padding: 18px 24px; flex: 1; }
  .stat .num { font-size: 26px; color: #3d5a80; font-weight: 700; }
  .form-row { margin-bottom: 14px; }
  .form-row label { display: block; font-size: 13px; margin-bottom: 5px; }
  .form-row input, .form-row select, .form-row textarea { width: 100%; max-width: 480px; border: 1px solid #ccc; padding: 8px; font-size: 13px; }
  .login-wrap { width: 340px; margin: 100px auto 0; background: #fff; padding: 28px; border-radius: 8px; box-shadow: 0 2px 12px rgba(0,0,0,.1); }
  .login-wrap h2 { color: #3d5a80; margin-bottom: 18px; }
  .err { color: #c00; margin-bottom: 12px; font-size: 13px; }
  .muted { color: #888; font-size: 12px; }
  /* 本地离线富文本编辑器 */
  .rd-wrap { border: 1px solid #ccc; border-radius: 4px; overflow: hidden; max-width: 760px; }
  .rd-toolbar { display: flex; flex-wrap: wrap; gap: 3px; align-items: center; background: #f0f4f8; border-bottom: 1px solid #ddd; padding: 6px 8px; }
  .rd-toolbar > * { flex: 0 0 auto; }
  .rd-btn { min-width: 30px; height: 28px; padding: 2px 8px; border: 1px solid #c8d2dc; background: #fff; border-radius: 3px; cursor: pointer; font-size: 13px; color: #333; }
  .rd-btn:hover { background: #e6f0fa; }
  .rd-btn.on { background: #3d5a80; color: #fff; border-color: #3d5a80; }
  .rd-toolbar .rd-select { width: 100px; max-width: 100px; height: 28px; border: 1px solid #c8d2dc; border-radius: 3px; background: #fff; font-size: 12px; padding: 0 4px; margin: 0 2px; }
  .rd-toolbar .rd-color { width: 30px; height: 28px; flex: 0 0 auto; padding: 1px; border: 1px solid #c8d2dc; border-radius: 3px; background: #fff; cursor: pointer; }
  .rd-sep { width: 1px; height: 18px; background: #c8d2dc; margin: 0 5px; }
  .rd-editor { min-height: 180px; max-height: 420px; overflow-y: auto; padding: 12px; background: #fff; font-size: 14px; line-height: 1.7; }
  .rd-editor:focus { outline: none; }
  .rd-editor table { border-collapse: collapse; width: 100%; margin: 8px 0; }
  .rd-editor td, .rd-editor th { border: 1px solid #999; padding: 6px; }
  .rd-editor img { max-width: 100%; height: auto; }
  .rd-editor img.rd-img-sel { outline: 2px solid #3d5a80; outline-offset: 1px; }
</style>
<script src="/js/richeditor.js?v=20261205b"></script>
</head>
<body>
<?php if ($action === 'login'): ?>
  <div class="login-wrap">
    <h2>后台登录</h2>
    <?php if (!empty($loginError)): ?><div class="err"><?= e($loginError) ?></div><?php endif; ?>
    <form method="post" action="/admin/?a=login">
      <div class="form-row"><label>账号</label><input type="text" name="code" autofocus></div>
      <div class="form-row"><label>密码</label><input type="password" name="pass"></div>
      <?php if (Setting::enabled('admin_captcha_enabled')): ?>
      <div class="form-row">
        <label>验证码</label>
        <div style="display:flex;align-items:center;gap:10px;">
          <input type="text" name="captcha" maxlength="4" autocomplete="off" style="max-width:120px;">
          <img src="/admin/?a=captcha" alt="验证码" title="点击刷新" onclick="this.src='/admin/?a=captcha&t='+Date.now()" style="height:38px;border:1px solid #ccc;border-radius:4px;cursor:pointer;">
        </div>
      </div>
      <?php endif; ?>
      <button class="btn" type="submit" style="width:100%;">登 录</button>
    </form>
  </div>
  <div class="login-sign" style="width:max-content;max-width:94vw;margin:18px auto 0;text-align:center;color:#9aa5b1;font-size:12px;line-height:1.9;">
    <div style="white-space:nowrap;">云途智航旅行社管理系统 · 免费开源版（MIT）｜开发版权 © <?= e(APP_LICENSE_YEAR) ?> <?= e(APP_AUTHOR) ?></div>
    <div>代码基于 MIT 许可证开源，文档采用 CC BY 4.0；详见 README 与 LICENSE</div>
  </div>
<?php else: ?>
  <div class="admin-top">
    <strong>云途智航旅行社管理系统<span class="admin-ver"><?= ADMIN_APP_VERSION ?></span> · 后台管理</strong>
    <span><?= e($me['name'] ?? '') ?>　<a href="/admin/?a=logout">退出</a>　<a href="/" target="_blank">查看前台</a></span>
  </div>
  <div class="admin-body">
    <aside class="admin-side">
      <a href="/admin/" class="<?= $action==='dashboard'?'on':'' ?>">仪表盘</a>
      <?php
      // 栏目按所属模型分组：line 模型进线路管理，news 模型进新闻管理
      $tourCodes = $lineIds;
      $newsCodes = $newsIds;

      // 固定功能菜单按职能分桶：新闻配套 / 首页展示 / 业务管理 / 系统设置
      $NEWS_MKEYS     = ['about'];
      $HOME_MKEYS     = ['banners', 'recommend'];
      $BIZ_MKEYS      = ['members', 'orders'];
      $SYSTEM_MKEYS   = []; // 屏蔽词管理已并入「其他设置」页内（?a=other），侧边栏不再单列
      $newsMenu = $homeMenu = $bizMenu = $systemMenu = [];
      foreach (AdminMenu::all() as $m) {
          if (!$m['enabled'] || !Auth::can($m['mkey'])) continue;
          if (in_array($m['mkey'], $NEWS_MKEYS, true)) $newsMenu[] = $m;
          elseif (in_array($m['mkey'], $HOME_MKEYS, true)) $homeMenu[] = $m;
          elseif (in_array($m['mkey'], $BIZ_MKEYS, true)) $bizMenu[] = $m;
          elseif (in_array($m['mkey'], $SYSTEM_MKEYS, true)) $systemMenu[] = $m;
      }

      $sideOn = function(string $code) use ($action, $sec, $lineIds, $newsIds): string {
          if ($code === 'categories') return $action === 'categories' ? 'on' : '';
          if (in_array($code, $lineIds, true)) return (($action === 'tours' || $action === 'categories') && $sec === $code) ? 'on' : '';
          if (in_array($code, $newsIds, true)) return ($action === 'news' && $sec === $code) ? 'on' : '';
          return $action === $code ? 'on' : '';
      };
      $renderLink = function(string $code, string $href, string $label) use ($sideOn) {
          echo '<a href="' . e($href) . '" class="' . e($sideOn($code)) . '">' . e($label) . '</a>';
      };

      // 当前页所属分组，进入具体管理页时自动展开该组；仪表盘/登录首页不默认展开任何分组
      $curGroup = '';
      if ($action === 'tours') {
          $curGroup = 'line';
      } elseif ($action === 'news') {
          $curGroup = 'news';
      } elseif ($action === 'about') {
          $curGroup = 'news';
      } elseif ($action === 'custom') {
          $curGroup = 'custom';
      } elseif (in_array($action, ['banners', 'recommend'], true)) {
          $curGroup = 'home';
      } elseif (in_array($action, ['members', 'orders', 'messages'], true)) {
          $curGroup = 'biz';
      } elseif (in_array($action, ['sections', 'admins', 'settings', 'other', 'blockwords', 'password', 'license', 'layout', 'navflyout', 'categories', 'pixabay_log', 'admin_log'], true)) {
          $curGroup = 'system';
      }

      // 先按组收集条目，空组不渲染
      $groups = [
          'line'   => ['title' => '线路管理', 'items' => []],
          'news'   => ['title' => '新闻管理', 'items' => []],
          'custom' => ['title' => '定制旅游', 'items' => []],
          'home'   => ['title' => '首页展示', 'items' => []],
          'biz'    => ['title' => '业务管理', 'items' => []],
          'system' => ['title' => '系统设置', 'items' => []],
      ];
      $push = function(string $group, string $code, string $href, string $label) use (&$groups) {
          $groups[$group]['items'][] = ['code' => $code, 'href' => $href, 'label' => $label];
      };

      foreach ($tourCodes as $code) {
          // 方案C：CK03 周边仅作前台聚合入口，线路统一归 CK02；后台线路管理侧边栏不展示 CK03
          if ($code === 'CK03') continue;
          if (!Auth::can($code)) continue;
          $push('line', $code, '/admin/?a=tours&sec=' . urlencode($code), $ADMIN_SECTIONS[$code] ?? $code);
      }
      foreach ($newsCodes as $code) {
          if (!Auth::can($code)) continue;
          $push('news', $code, '/admin/?a=news&sec=' . urlencode($code), $ADMIN_SECTIONS[$code] ?? $code);
      }
      foreach ($newsMenu as $m) $push('news', $m['mkey'], '/admin/?a=' . $m['mkey'], $m['cname']);
      if (Auth::can('custom')) $push('custom', 'custom', '/admin/?a=custom', '定制咨询');
      foreach ($homeMenu as $m) $push('home', $m['mkey'], '/admin/?a=' . $m['mkey'], $m['cname']);
      foreach ($bizMenu as $m) $push('biz', $m['mkey'], '/admin/?a=' . $m['mkey'], $m['cname']);
      if (Auth::can('members')) $push('biz', 'messages', '/admin/?a=messages', '会员消息');
      // 系统管理菜单：超管默认全部拥有；普通管理员需被授予对应板块
      if (Auth::can('sections')) $push('system', 'sections', '/admin/?a=sections', '栏目管理');
      // 线路分类管理仅超级管理员可见（分类树新增 / 编辑 / 删除不开放给普通管理员）；菜单位置归入系统设置组，位于栏目管理与管理员账号之间
      if (Auth::isSuper()) {
          $catMenuSec = $sec ?: $defaultLine;
          $push('system', 'categories', '/admin/?a=categories&sec=' . urlencode($catMenuSec), '线路分类管理');
      }
      // 首页左侧导航弹层管理：独立菜单，位于「线路分类管理」与「管理员账号」之间；仅超级管理员可见
      if (Auth::can('navflyout')) $push('system', 'navflyout', '/admin/?a=navflyout', '首页导航弹层');
      if (Auth::can('admins')) $push('system', 'admins', '/admin/?a=admins', '管理员账号');
      if (Auth::can('settings')) $push('system', 'settings', '/admin/?a=settings', '站点设置');
      if (Auth::can('other')) $push('system', 'other', '/admin/?a=other', '其他设置');
      // 图片使用流水（Pixabay / 人工上传图片采集与使用留痕、侵权反查、CSV 导出）：仅超级管理员可见
      if (Auth::can('pixabay_log')) $push('system', 'pixabay_log', '/admin/?a=pixabay_log', '图片使用记录');
      // 后台管理员操作日志（写操作/登录审计）：仅超级管理员可见；删除/清空仅应急超管
      if (Auth::can('admin_log')) $push('system', 'admin_log', '/admin/?a=admin_log', '管理日志');
      // 页面排版编排：暂不启用，隐藏后台菜单入口（动作/表/代码保留，恢复时放开下一行即可）
      // if (Auth::can('layout')) $push('system', 'layout', '/admin/?a=layout', '页面排版编排');
      // 授权期限管理：仅应急超管（隐藏 administrator）可见
      if (Auth::isEmergencyAdmin()) {
          $push('system', 'license', '/admin/?a=license', '授权期限管理');
      }
      foreach ($systemMenu as $m) $push('system', $m['mkey'], '/admin/?a=' . $m['mkey'], $m['cname']);
      $push('system', 'password', '/admin/?a=password', '修改密码');
      ?>

      <?php foreach ($groups as $gkey => $g):
          if (!$g['items']) continue;
          $open = $curGroup === $gkey ? ' open' : '';
      ?>
      <details class="group"<?= $open ?>>
        <summary class="group-title"><?= e($g['title']) ?></summary>
        <div class="group-body">
          <?php foreach ($g['items'] as $it): $renderLink($it['code'], $it['href'], $it['label']); endforeach; ?>
        </div>
      </details>
      <?php endforeach; ?>
    </aside>
    <main class="admin-main">
      <?php
        switch ($action) {
            case 'categories':
                // 区域聚合栏目（按省份多选）已从「其他设置」迁入本页：固定取国内 CK02 省级节点
                $groundCfgRaw = (string)Setting::get('ground_province_config', '');
                $groundCfg = $groundCfgRaw !== '' ? (json_decode($groundCfgRaw, true) ?: []) : [];
                $groundProvinces = [];
                $gpGround = $pdo->prepare("SELECT m.pkid, m.cname, p.cname AS gname FROM code_mudi m LEFT JOIN code_mudi p ON p.pkid = m.parentid WHERE m.pid = ? AND m.levels = 2 AND (m.ishot IS NULL OR m.ishot = '0') ORDER BY p.sortid ASC, m.sortid ASC, m.id ASC");
                $gpGround->execute([Section::pkidByRole('domestic', 'CK02')]);
                $groundProvinces = $gpGround->fetchAll(PDO::FETCH_ASSOC);
                admin_view('categories', ['cfg' => $cfg, 'catError' => $catError ?? '', 'catOk' => isset($_GET['ok']), 'groundCfg' => $groundCfg, 'groundProvinces' => $groundProvinces, 'groundOk' => isset($_GET['groundok'])]);
                break;
            case 'tours':     admin_view('tours', ['cfg' => $cfg, 'tourSaveError' => $tourSaveError ?? '']); break;
            case 'news':      admin_view('news', ['cfg' => $cfg]); break;
            case 'orders':
                Order::scanTimeouts(0); // 打开订单工作台时惰性全局扫描超时单（自动取消）
                admin_view('orders', ['cfg' => $cfg]); break;
            case 'banners':   admin_view('banners', ['cfg' => $cfg]); break;
            case 'recommend': admin_view('recommend', ['cfg' => $cfg]); break;
            case 'members':   admin_view('members', ['cfg' => $cfg]); break;
            case 'messages':
                if (!Auth::can('members')) { http_response_code(403); echo '无权限访问该页面'; exit; }
                admin_view('member_messages', [
                    'cfg' => $cfg,
                    'members' => Member::adminOptions(),
                    'activeCount' => count(Member::activeIdsForBroadcast()),
                    'history' => OrderMessage::adminHistory(50),
                    'done' => isset($_GET['done']) ? (int)$_GET['done'] : 0,
                    'err' => isset($_GET['err']) ? urldecode((string)$_GET['err']) : '',
                ]);
                break;
            case 'admins':
                if (!Auth::can('admins')) { http_response_code(403); echo '无权限访问该页面'; exit; }
                admin_view('admins', ['cfg' => $cfg, 'adminError' => $adminError ?? '', 'adminOk' => isset($_GET['ok'])]);
                break;
            case 'sections':
                if (!Auth::can('sections')) { http_response_code(403); echo '无权限访问该页面'; exit; }
                admin_view('sections', ['cfg' => $cfg, 'sectionError' => $sectionError ?? '', 'sectionOk' => isset($_GET['ok'])]);
                break;
            case 'settings':
                if (!Auth::can('settings')) { http_response_code(403); echo '无权限访问该页面'; exit; }
                $navGroups = NavFlyout::groups() ?: Menu::navConfig()['groups'];
                admin_view('settings', [
                    'cfg' => $cfg,
                    'site' => Setting::siteAll(),
                    'setOk' => isset($_GET['ok']),
                    'navGroups' => $navGroups,
                    'navImgMap' => NavFlyout::imgMap(),
                    'navLinks' => NavFlyout::links(),
                    'navOk' => isset($_GET['navok']),
                    'navImgOk' => isset($_GET['imgok']),
                    'navImgErr' => isset($_GET['img_err']),
                    'navImgDel' => isset($_GET['imgdel']),
                    'navLinksOk' => isset($_GET['linksok']),
                    'navReset' => isset($_GET['reset']),
                ]);
                break;
            case 'other':
                if (!Auth::can('other')) { http_response_code(403); echo '无权限访问该页面'; exit; }
                admin_view('other', ['cfg' => $cfg, 'memberOpen' => Setting::enabled('member_open'), 'forgotAntiEnum' => Setting::enabled('member_forgot_anti_enum'), 'reservedNamesRaw' => (string)Setting::get('member_reserved_names', ''), 'reservedBuiltin' => Member::RESERVED_USERNAMES, 'otherOk' => isset($_GET['ok']), 'smtp' => Setting::smtpAll(), 'smtpOk' => isset($_GET['smtp_ok']), 'smtpTestOk' => isset($_GET['smtp_test']), 'smtpErr' => isset($_GET['smtp_err']) ? urldecode((string)$_GET['smtp_err']) : '', 'pixabay' => Setting::pixabayAll(), 'pixabayOk' => isset($_GET['pixabay_ok']), 'pixabayTestOk' => isset($_GET['pixabay_test']), 'pixabayErr' => isset($_GET['pixabay_err']) ? urldecode((string)$_GET['pixabay_err']) : '', 'notifyCfg' => Setting::notifyAll(), 'notifyLogs' => NotifyLog::recent(30), 'notifyOk' => isset($_GET['notify_ok']),
                    'adminCaptcha' => Setting::enabled('admin_captcha_enabled'),
                    'memberCaptcha' => Setting::enabled('member_captcha_enabled'),
                    'captchaOk' => isset($_GET['captcha_ok']),
                    'words' => Blockword::all(),
                    'bwError' => $bwError ?? '',
                    'bwOk' => isset($_GET['bwok'])]);
                break;
            case 'pixabay_log':
                if (!Auth::can('pixabay_log')) { http_response_code(403); echo '无权限访问该页面'; exit; }
                $imgFilter = [
                    'kw'          => trim((string)($_GET['kw'] ?? '')),
                    'pixabay_id'  => trim((string)($_GET['pixabay_id'] ?? '')),
                    'author'      => trim((string)($_GET['author'] ?? '')),
                    'page_url'    => trim((string)($_GET['page_url'] ?? '')),
                    'local_path'  => trim((string)($_GET['local_path'] ?? '')),
                    'file_hash'   => trim((string)($_GET['file_hash'] ?? '')),
                    'download_ip' => trim((string)($_GET['download_ip'] ?? '')),
                    'usage_type'  => trim((string)($_GET['usage_type'] ?? '')),
                    'source_type' => trim((string)($_GET['source_type'] ?? '')),
                    'target_type' => trim((string)($_GET['target_type'] ?? '')),
                    'target_id'   => trim((string)($_GET['target_id'] ?? '')),
                    'status'      => trim((string)($_GET['status'] ?? '')),
                    'is_active'   => trim((string)($_GET['is_active'] ?? '')),
                    'date_from'   => trim((string)($_GET['date_from'] ?? '')),
                    'date_to'     => trim((string)($_GET['date_to'] ?? '')),
                ];
                $imgPage = max(1, (int)($_GET['page'] ?? 1));
                $imgRes = ImageUsageLog::adminList($imgFilter, $imgPage, 20);
                admin_view('pixabay_log', ['cfg' => $cfg, 'imgFilter' => $imgFilter, 'imgRes' => $imgRes]);
                break;
            case 'admin_log':
                if (!Auth::can('admin_log')) { http_response_code(403); echo '无权限访问该页面'; exit; }
                $alFilter = [
                    'kw'         => trim((string)($_GET['kw'] ?? '')),
                    'module'     => trim((string)($_GET['module'] ?? '')),
                    'admin_code' => trim((string)($_GET['admin_code'] ?? '')),
                    'ip'         => trim((string)($_GET['ip'] ?? '')),
                    'result'     => trim((string)($_GET['result'] ?? '')),
                    'date_from'  => trim((string)($_GET['date_from'] ?? '')),
                    'date_to'    => trim((string)($_GET['date_to'] ?? '')),
                ];
                $alPage = max(1, (int)($_GET['page'] ?? 1));
                $alRes = AdminActionLog::adminList($alFilter, $alPage, 20);
                admin_view('admin_log', ['cfg' => $cfg, 'alFilter' => $alFilter, 'alRes' => $alRes]);
                break;
            case 'navflyout':
                if (!Auth::can('navflyout')) { http_response_code(403); echo '无权限访问该页面'; exit; }
                $navGroups = NavFlyout::groups() ?: Menu::navConfig()['groups'];
                admin_view('navflyout', [
                    'cfg' => $cfg,
                    'navGroups' => $navGroups,
                    'navImgMap' => NavFlyout::imgMap(),
                    'navLinks' => NavFlyout::links(),
                    'navOk' => isset($_GET['navok']),
                    'navImgOk' => isset($_GET['imgok']),
                    'navImgErr' => isset($_GET['img_err']),
                    'navImgDel' => isset($_GET['imgdel']),
                    'navLinksOk' => isset($_GET['linksok']),
                    'navReset' => isset($_GET['reset']),
                    'navGroundOk' => isset($_GET['groundsync']),
                    'navGroundErr' => isset($_GET['groundsync_err']),
                ]);
                break;
            case 'license':
                if (!Auth::isEmergencyAdmin()) { http_response_code(403); echo '无权限访问该页面'; exit; }
                admin_view('license', ['cfg' => $cfg, 'licError' => $licError ?? '', 'licOk' => isset($_GET['ok'])]);
                break;
            case 'blockwords':
                if (!Auth::can('blockwords')) { http_response_code(403); echo '无权限访问该页面'; exit; }
                admin_view('blockwords', ['cfg' => $cfg, 'words' => Blockword::all(), 'bwError' => $bwError ?? '', 'bwOk' => isset($_GET['ok'])]);
                break;
            case 'about':
                if (!Auth::can('about')) { http_response_code(403); echo '无权限访问该页面'; exit; }
                $aboutNodes = $pdo->query("SELECT pkid, cname, newcontent FROM menu_function WHERE parentid = 'CK05' ORDER BY sortid ASC")->fetchAll();
                admin_view('about', ['cfg' => $cfg, 'nodes' => $aboutNodes, 'aboutError' => $aboutError ?? '', 'aboutOk' => isset($_GET['ok'])]);
                break;
            case 'layout':
                if (!Auth::can('layout')) { http_response_code(403); echo '无权限'; exit; }
                $lRoute = trim($_GET['route'] ?? 'home');
                if (!isset(Cms::ROUTES[$lRoute])) $lRoute = 'home';
                $lPkid = trim($_GET['pkid'] ?? '');
                $draftBlocks = Cms::blocks($lRoute, $lPkid, 'draft');
                $pubBlocks = Cms::blocks($lRoute, $lPkid, 'published');
                if ($draftBlocks) { $editBlocks = $draftBlocks; $blockSource = 'draft'; }
                elseif ($pubBlocks) { $editBlocks = $pubBlocks; $blockSource = 'published'; }
                else { $editBlocks = BlockRenderer::defaultBlocks($lRoute, $lPkid); $blockSource = 'default'; }
                $lPage = Cms::findPage($lRoute, $lPkid);
                $lVersions = $lPage ? Cms::versions((int)$lPage['id']) : [];
                // route 对应可选栏目模型：home 无栏目；tour_*=line；news_*=news；intro_page=page
                if ($lRoute === 'home') $lModel = '';
                elseif (str_starts_with($lRoute, 'news')) $lModel = 'news';
                elseif ($lRoute === 'intro_page') $lModel = 'page';
                else $lModel = 'line';
                $lSections = ['line' => Section::byModel('line'), 'news' => Section::byModel('news'), 'page' => Section::byModel('page')];
                admin_view('layout', [
                    'cfg' => $cfg,
                    'lRoute' => $lRoute, 'lPkid' => $lPkid, 'lModel' => $lModel,
                    'editBlocks' => $editBlocks, 'blockSource' => $blockSource,
                    'lPage' => $lPage, 'lVersions' => $lVersions, 'lSections' => $lSections,
                    'layoutSaved' => isset($_GET['saved']), 'layoutPublished' => isset($_GET['published']),
                    'layoutRestored' => isset($_GET['restored']),
                ]);
                break;
            case 'custom':
                if (!Auth::can('custom')) { http_response_code(403); echo '无权限访问该页面'; exit; }
                admin_view('custom_inquiries', ['cfg' => $cfg]);
                break;
            case 'password':  admin_view('password', ['cfg' => $cfg, 'pwdError' => $pwdError ?? '', 'pwdOk' => isset($_GET['ok'])]); break;
            default:          admin_view('dashboard', ['cfg' => $cfg]);
        }
      ?>
    </main>
  </div>
  <footer class="admin-footer">
    <div>云途智航旅行社管理系统 · 后台管理 <span class="af-ver"><?= ADMIN_APP_VERSION ?></span> ｜ 代码基于 MIT 许可证开源，开发版权所有 © <?= e(APP_LICENSE_YEAR) ?> <?= e(APP_AUTHOR) ?></div>
    <div class="af-note">文档采用 CC BY 4.0 许可证；详见 README 与 LICENSE</div>
  </footer>
<?php endif; ?>
</body>
</html>
