<?php
// 公共引导：加载配置、模型、辅助函数
mb_internal_encoding('UTF-8');
// 全站统一北京时间：date() 写入与 strtotime() 解析均按 Asia/Shanghai（本地联调与线上一致）
date_default_timezone_set('Asia/Shanghai');

// 会话保存目录自愈（必须在 session_start() 之前调用 session_save_path()）。
// 典型场景：Windows + phpStudy 精简 php.ini 未设 session.save_path，空值回退到 C:\WINDOWS，
// 而 Apache/FastCGI 身份无写权限，session_start() 报 Permission denied，验证码答案存不进、
// Warning 文本混入 PNG 前导致验证码裂图、后台登录页顶部一片警告甚至白屏。
// 策略：①php.ini 已显式配置且可写（或可创建）→ 完全尊重，不干预；
//      ②未配置时系统临时目录可写（Linux/宝塔默认 /tmp）→ 保持 PHP 默认，不干预；
//      ③当前目录不可写 → 依次兜底到 系统临时目录/yuntu_sessions、项目 data/sessions（data 在 public 之外，URL 不可达）；
//      ④全部不可写则不强行设置，交由 session_start() 按默认行为报错（运维需修目录权限）。
(function () {
    $configured = trim((string)ini_get('session.save_path'));
    // 注意：PHP 对 "N;/path" 深度子目录写法，ini_get 只返回前缀数字（如 "2"），真实路径由
    // session 处理器内部解析。此时把它视为"PHP 已显式配置"，直接交给 PHP，不在此干预。
    $isRealPath = $configured !== ''
        && (strpos($configured, '/') !== false || strpos($configured, '\\') !== false
            || (strlen($configured) >= 2 && ctype_alpha($configured[0]) && $configured[1] === ':'));

    $dirWritable = function (string $dir): bool {
        if ($dir === '') return false;
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        return is_dir($dir) && is_writable($dir);
    };

    // ① 显式配置了真实路径且可用：尊重配置；若只是 "N;" 深度前缀（ini_get 返回纯数字），也交给 PHP
    if ($configured !== '') {
        if (!$isRealPath || $dirWritable($configured)) {
            return;
        }
    } else {
        // ② 未显式配置：files 处理器默认走系统临时目录，可写则保持默认
        $sysTmp = (string)sys_get_temp_dir();
        if ($sysTmp !== '' && $dirWritable($sysTmp)) {
            return;
        }
    }

    // ③ 兜底候选：系统临时目录下独立子目录 → 项目内 data/sessions
    $candidates = [];
    $sysTmp = (string)sys_get_temp_dir();
    if ($sysTmp !== '') {
        $candidates[] = rtrim($sysTmp, '/\\') . DIRECTORY_SEPARATOR . 'yuntu_sessions';
    }
    $candidates[] = __DIR__ . '/../data/sessions';
    foreach ($candidates as $candidate) {
        if ($dirWritable($candidate)) {
            session_save_path($candidate);
            return;
        }
    }
    // ④ 均不可写：不设置，保留 PHP 默认行为（错误会在 session_start 时暴露，便于定位权限问题）
})();

// 会话 Cookie 加固：禁止脚本读取、限制跨站携带
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// 登录态会话空闲超时：2 小时无操作自动失效
$SESSION_TIMEOUT = 7200;
if (!empty($_SESSION['admin_id']) || !empty($_SESSION['member_id'])) {
    $now = time();
    if (empty($_SESSION['last_active'])) {
        $_SESSION['last_active'] = $now;
    } elseif ($now - (int)$_SESSION['last_active'] > $SESSION_TIMEOUT) {
        $_SESSION = [];
        session_destroy();
    } else {
        $_SESSION['last_active'] = $now;
    }
}

// 生产环境关闭错误显示；本地开发可改为 1
ini_set('display_errors', getenv('APP_DEBUG') ? '1' : '0');
error_reporting(E_ALL);

set_exception_handler(function (\Throwable $ex) {
    http_response_code(500);
    if (getenv('APP_DEBUG')) {
        echo '<pre>' . htmlspecialchars($ex->getMessage(), ENT_QUOTES) . '</pre>';
    } else {
        echo '系统繁忙，请稍后再试。';
    }
});

require __DIR__ . '/config.php';
require __DIR__ . '/core/DB.php';
require __DIR__ . '/core/Upload.php';
require __DIR__ . '/core/Clean.php';
require __DIR__ . '/core/HtmlClean.php';
require __DIR__ . '/core/LoginThrottle.php';
require __DIR__ . '/core/EmergencyKey.php';
require __DIR__ . '/core/LicenseToken.php';
require __DIR__ . '/core/LicenseKeypair.php';
require __DIR__ . '/core/Captcha.php';
require __DIR__ . '/models/Tour.php';
require __DIR__ . '/models/News.php';
require __DIR__ . '/models/Menu.php';
require __DIR__ . '/models/Order.php';
require __DIR__ . '/models/Member.php';
require __DIR__ . '/models/Blockword.php';
require __DIR__ . '/models/Section.php';
require __DIR__ . '/models/Category.php';
require __DIR__ . '/models/AdminMenu.php';
require __DIR__ . '/models/Setting.php';
require __DIR__ . '/models/NavFlyout.php';
require __DIR__ . '/models/License.php';
require __DIR__ . '/core/Content.php';
require __DIR__ . '/core/BlockRenderer.php';
require __DIR__ . '/core/StaticPack.php';
require __DIR__ . '/models/Cms.php';
require __DIR__ . '/models/TourSchedule.php';
require __DIR__ . '/models/OrderTraveler.php';
require __DIR__ . '/models/OrderLog.php';
// #270 地基：支付流水 / 站内消息 / 电子合同模型
require __DIR__ . '/models/OrderPayment.php';
require __DIR__ . '/models/OrderMessage.php';
require __DIR__ . '/models/Contract.php';
require __DIR__ . '/core/PdfSimple.php';
require __DIR__ . '/core/PdfContract.php';
require __DIR__ . '/models/OrderVoucher.php';
// #304 定制旅游咨询（独立留言板，与常规线路订单 web_order 分离）
require __DIR__ . '/models/CustomInquiry.php';
// 老客复购：会员等级/积分只读统计 + 最近线路（不落地、不侵入订单状态机）
require __DIR__ . '/models/MemberLoyalty.php';
// #270 地基：邮件抽象与支付网关（接口 → 实现 → 工厂）
require __DIR__ . '/core/Mailer.php';
// 订单通知通道：短信驱动（mock 虚拟）+ 通知分发服务（邮件复用 Mailer）
require __DIR__ . '/core/SmsSender.php';
require __DIR__ . '/core/Pixabay.php';
require __DIR__ . '/core/Notifier.php';
require __DIR__ . '/core/payment/PaymentGateway.php';
require __DIR__ . '/core/payment/MockGateway.php';
require __DIR__ . '/core/payment/AlipayGateway.php';
require __DIR__ . '/core/payment/WechatGateway.php';
require __DIR__ . '/core/payment/PaymentManager.php';
// 订单财务导出：导出审计留痕 + CSV 构建层（订单明细 / 收付款流水 / 对账汇总）
require __DIR__ . '/models/AdminExportLog.php';
require __DIR__ . '/models/OrderExport.php';
// 通知发送留痕（邮件 / 短信）
require __DIR__ . '/models/NotifyLog.php';
// 图片使用流水（Pixabay 自动下载 / 人工上传图片的采集与使用留痕，支持侵权全局反查与 CSV 导出）
require __DIR__ . '/models/ImageUsageLog.php';
require __DIR__ . '/models/ImageUsageExport.php';
// 后台管理员操作日志（写操作/登录审计；仅超管查看导出，删除/清空仅应急超管）
require __DIR__ . '/models/AdminActionLog.php';
require __DIR__ . '/models/AdminActionExport.php';

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

// ---- CSRF 令牌：登录态写操作防跨站伪造 ----
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = (string)($_POST['csrf_token'] ?? '');
    $keep = (string)($_SESSION['csrf_token'] ?? '');
    if ($keep === '' || !hash_equals($keep, $sent)) {
        http_response_code(403);
        echo '会话已过期或请求来源无效，请返回上一页重试。';
        exit;
    }
}

// 登录回跳等场景：只允许站内相对路径（防开放重定向）；非法或为空返回空串
function safe_internal_path(?string $p): string
{
    $p = trim((string)$p);
    if ($p === '' || $p[0] !== '/') {
        return '';
    }
    if (str_starts_with($p, '//') || str_starts_with($p, '/\\')) {
        return ''; // 协议相对 URL
    }
    if (!preg_match('#^/[A-Za-z0-9/_\-\.\?\=\&\%\~]+$#', $p)) {
        return '';
    }
    return $p;
}

// 老站 CutString：超 length 取前 length-2 加 "..."
function cut(?string $s, int $length): string
{
    $s = trim((string)$s);
    if (mb_strlen($s, 'UTF-8') <= $length) return e($s);
    return e(mb_substr($s, 0, $length - 2, 'UTF-8') . '...');
}

// 图片/附件路径归一化：相对路径补站点根；本站域名前缀去掉转相对；外部 http 链接原样
function asset_url(?string $p): string
{
    $p = trim((string)$p);
    if ($p === '') return '';
    // 脱敏说明：原硬编码本站域名前缀归一化已移除；数据库中的本站绝对 URL 已在脱敏时清理为相对路径。
    if (preg_match('#^https?://#', $p)) return $p;
    if ($p[0] === '/') return $p;
    return '/' . $p;
}

// 内置默认线路封面（B 方案：代码内置图片，换图直接替换 public/images/default_tour_cover.png）
function default_tour_cover_url(): string
{
    return '/images/default_tour_cover.png';
}

// 线路封面统一取值：详情大图 > 主图 > 内置默认图；始终返回可直接输出的 URL（只在渲染层兜底，不写库）
function tour_cover_url(?string $imgpath, ?string $bigimgpath = null): string
{
    $img = trim((string)$imgpath);
    $big = trim((string)$bigimgpath);
    $pick = $big !== '' ? $big : $img;
    if ($pick === '') {
        return default_tour_cover_url();
    }
    $url = asset_url($pick);
    return $url === '' ? default_tour_cover_url() : $url;
}

// 封面图片加载失败时的内联 onerror：回退到内置默认图（this.onerror=null 防止默认图自身失败时死循环）
function tour_cover_onerror(): string
{
    return "this.onerror=null;this.src='" . default_tour_cover_url() . "';";
}

// 线路产品标签：兼容两种存储——新格式 JSON 数组 [{"t":"文字","c":"auto|normal|promo|hot"}]，旧格式逗号/顿号/分号/换行分隔文本；去空白、去重，最多 20 个、每个 12 字，返回纯文字数组
function tour_tags_parse(?string $raw): array
{
    $raw = trim((string)$raw);
    if ($raw === '') return [];
    $out = [];
    if ($raw[0] === '[') {
        $data = json_decode($raw, true);
        if (is_array($data)) {
            foreach ($data as $item) {
                $t = is_array($item) ? (string)($item['t'] ?? '') : (string)$item;
                $t = trim(preg_replace('/\s+/u', '', $t));
                if ($t === '') continue;
                $t = mb_substr($t, 0, 12);
                if (!in_array($t, $out, true)) $out[] = $t;
                if (count($out) >= 20) break;
            }
            return $out;
        }
    }
    $raw = strip_tags($raw);
    foreach (preg_split('/[,，、;；\r\n]+/u', $raw) as $item) {
        $t = trim(preg_replace('/\s+/u', '', (string)$item));
        if ($t === '') continue;
        $t = mb_substr($t, 0, 12);
        if (!in_array($t, $out, true)) $out[] = $t;
        if (count($out) >= 20) break;
    }
    return $out;
}

// 后台保存规范化：接收逐行编辑器提交的 JSON（或旧逗号文本），清洗后统一存为 JSON；空值返回空串
function tour_tags_normalize(?string $raw): string
{
    $raw = trim((string)$raw);
    if ($raw === '') return '';
    $modes = ['auto', 'normal', 'promo', 'hot'];
    $clean = [];
    if ($raw[0] === '[') {
        $data = json_decode($raw, true);
        if (is_array($data)) {
            $seen = [];
            foreach ($data as $item) {
                if (!is_array($item)) continue;
                $t = trim(preg_replace('/\s+/u', '', (string)($item['t'] ?? '')));
                if ($t === '') continue;
                $t = mb_substr($t, 0, 12);
                if (isset($seen[$t])) continue;
                $seen[$t] = true;
                $c = in_array($item['c'] ?? 'auto', $modes, true) ? $item['c'] : 'auto';
                $clean[] = ['t' => $t, 'c' => $c];
                if (count($clean) >= 20) break;
            }
        }
    }
    if (!$clean) {
        foreach (tour_tags_parse($raw) as $t) {
            $clean[] = ['t' => $t, 'c' => 'auto'];
        }
    }
    return $clean ? json_encode($clean, JSON_UNESCAPED_UNICODE) : '';
}

// 前台标签样式类（自动识别）：强促销红底白字 / 一般促销红框红字 / 普通空
function tour_tag_class(string $tag): string
{
    if (preg_match('/(双12|双十二|春节|大促|加码|补贴|秒杀|特价|立减|免单|狂欢|特惠)/u', $tag)) {
        return 'is-promo-hot';
    }
    if (preg_match('/(优惠|限时|促销|赠|折|抢购|团购|活动)/u', $tag)) {
        return 'is-promo';
    }
    return '';
}

// 按后台手动模式决定最终样式：hot 红底 / promo 红框 / normal 强制普通 / auto 走关键词
function tour_tag_mode_class(string $mode, string $tag): string
{
    switch ($mode) {
        case 'hot':
            return 'is-promo-hot';
        case 'promo':
            return 'is-promo';
        case 'normal':
            return '';
        case 'auto':
        default:
            return tour_tag_class($tag);
    }
}

// 解析为带样式的标签项（按后台录入顺序）：[['text'=>, 'mode'=>, 'cls'=>], ...]
function tour_tags_items(?string $raw): array
{
    $raw = trim((string)$raw);
    if ($raw === '') return [];
    $items = [];
    if ($raw[0] === '[') {
        $data = json_decode($raw, true);
        if (is_array($data)) {
            $seen = [];
            foreach ($data as $item) {
                if (!is_array($item)) continue;
                $t = trim(preg_replace('/\s+/u', '', (string)($item['t'] ?? '')));
                if ($t === '') continue;
                $t = mb_substr($t, 0, 12);
                if (isset($seen[$t])) continue;
                $seen[$t] = true;
                $mode = in_array($item['c'] ?? 'auto', ['auto', 'normal', 'promo', 'hot'], true) ? $item['c'] : 'auto';
                $items[] = ['text' => $t, 'mode' => $mode, 'cls' => tour_tag_mode_class($mode, $t)];
                if (count($items) >= 20) break;
            }
            return $items;
        }
    }
    foreach (tour_tags_parse($raw) as $t) {
        $items[] = ['text' => $t, 'mode' => 'auto', 'cls' => tour_tag_class($t)];
    }
    return $items;
}

// 前台展示排序：强促销红底 > 一般促销红框 > 普通；同级别保持后台录入顺序；返回带样式的 items
function tour_tags_sorted(?string $raw): array
{
    $items = tour_tags_items($raw);
    if (count($items) <= 1) return $items;
    $rank = ['is-promo-hot' => 0, 'is-promo' => 1, '' => 2];
    $rows = [];
    foreach ($items as $i => $it) {
        $rows[] = ['it' => $it, 'r' => $rank[$it['cls']] ?? 2, 'i' => $i];
    }
    usort($rows, function ($a, $b) {
        return [$a['r'], $a['i']] <=> [$b['r'], $b['i']];
    });
    return array_column($rows, 'it');
}

// 无封面线路的占位名：优先三级目的地，其次大区名，再回退栏目名
function tour_place_name(array $r): string
{
    $sub = trim((string)($r['addressg'] ?? ''));
    if ($sub !== '') return $sub;
    $regPk = trim((string)($r['addressz'] ?? ''));
    if ($regPk !== '') {
        $cat = Category::findByPkid($regPk);
        if ($cat && trim((string)$cat['cname']) !== '') return (string)$cat['cname'];
    }
    $sec = trim((string)($r['parentid'] ?? ''));
    if ($sec !== '') return Section::name($sec, '旅游线路');
    return '旅游线路';
}

// 老站 .aspx 链接归一化到本地路由；未绑定域名的外部链接原样返回。
function link_url(?string $p): string
{
    $p = trim((string)$p);
    if ($p === '') return '#';

    $isHttp = (bool)preg_match('#^https?://#i', $p);
    if (!$isHttp) {
        $parsed = parse_url($p);
        if (empty($parsed['path']) || !preg_match('/\.aspx$/i', $parsed['path'])) return asset_url($p);
        $p = 'http://x.local' . $p;
    }

    $host = strtolower(parse_url($p, PHP_URL_HOST) ?: '');
    // 老站域名白名单改为 config.legacy_link_domains 驱动（脱敏默认空 = 外部链接原样返回，不做 .aspx 归一化）
    if ($host) {
        static $legacyDomains = null;
        if ($legacyDomains === null) {
            $legacyCfg = require __DIR__ . '/config.php';
            $legacyDomains = array_map('strtolower', (array)($legacyCfg['legacy_link_domains'] ?? []));
        }
        $legacyMatched = false;
        foreach ($legacyDomains as $legacyDomain) {
            $legacyDomain = trim((string)$legacyDomain);
            if ($legacyDomain !== '' && ($host === $legacyDomain || str_ends_with($host, '.' . $legacyDomain))) {
                $legacyMatched = true;
                break;
            }
        }
        if (!$legacyMatched) return $p;
    }

    $path = parse_url($p, PHP_URL_PATH) ?: '';
    $query = [];
    parse_str((string)parse_url($p, PHP_URL_QUERY), $query);

    $file = strtolower(basename($path));
    $id     = isset($query['id'])     ? (int)$query['id']     : 0;
    $pkid   = isset($query['pkid'])   ? trim((string)$query['pkid'])   : '';
    $mudidi = isset($query['mudidi']) ? trim((string)$query['mudidi']) : '';
    $zhuti  = isset($query['zhuti'])  ? trim((string)$query['zhuti'])  : '';

    switch ($file) {
        case 'news.aspx':
        case 'newslist.aspx':   $route = '/news';   break;
        case 'tourism.aspx':
        case 'showntourism.aspx': $route = '/tour'; break;
        case 'visas.aspx':
        case 'shownvisas.aspx': $route = '/tour';   break;
        case 'ground.aspx':      $route = '/tour';  break;
        case 'introduc.aspx':   $route = '/page';  break;
        default: return $p;
    }

    $params = [];
    if ($pkid)   $params['pkid'] = $pkid;
    if ($id > 0) $params['id'] = $id;
    if ($mudidi) $params['mudidi'] = $mudidi;
    if ($zhuti)  $params['zhuti'] = $zhuti;

    return $params ? ($route . '?' . http_build_query($params)) : $route;
}

function view(string $name, array $data = []): void
{
    extract($data, EXTR_SKIP);
    $tpl = __DIR__ . '/views/' . $name . '.php';
    require $tpl;
}
