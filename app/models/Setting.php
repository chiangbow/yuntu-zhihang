<?php
// 站点通用开关配置：key-value 存库，后台可改；缺省值走 DEFAULTS
class Setting
{
    // 内置开关缺省值；member_open: 1=开放前台会员注册/登录，0=关闭
    const DEFAULTS = [
        'member_open' => '0',
        // 找回密码防枚举：1=账号/邮箱不匹配统一模糊提示；0=分层明确报错（默认，便于会员自助纠正）
        'member_forgot_anti_enum' => '0',
        // 前台注册额外保留用户名（后台可配，换行/逗号分隔）；内置名单在 Member::RESERVED_USERNAMES 兜底
        'member_reserved_names' => '',
        // 登录图形验证码开关：1=开启（默认，保持原有安全策略），0=关闭；后台登录与前台会员分别控制
        'admin_captcha_enabled' => '1',
        'member_captcha_enabled' => '1',
        // 订单通知通道（邮件 / 短信）：付费与外部依赖，默认全部关闭；短信默认 mock 虚拟驱动
        'notify_email_enabled' => '0',
        'notify_sms_enabled' => '0',
        'sms_provider' => 'mock',
        'sms_access_key' => '',
        'sms_secret' => '',
        'sms_sign' => '',
        'sms_template_code' => '',
    ];

    private static function ensureTable(): void
    {
        if (DB::isMysql()) {
            return; // MySQL 表结构由 app/core/schema_mysql.sql 统一创建，跳过 SQLite 方言 DDL
        }
        DB::pdo()->exec("CREATE TABLE IF NOT EXISTS sys_setting (
            k TEXT PRIMARY KEY,
            v TEXT
        )");
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        self::ensureTable();
        $st = DB::pdo()->prepare("SELECT v FROM sys_setting WHERE k = ?");
        $st->execute([$key]);
        $v = $st->fetchColumn();
        if ($v === false) {
            return $default ?? (self::DEFAULTS[$key] ?? null);
        }
        return (string)$v;
    }

    public static function set(string $key, string $value): void
    {
        self::ensureTable();
        $pdo = DB::pdo();
        $st = $pdo->prepare("SELECT COUNT(*) FROM sys_setting WHERE k = ?");
        $st->execute([$key]);
        if ((int)$st->fetchColumn() > 0) {
            $pdo->prepare("UPDATE sys_setting SET v = ? WHERE k = ?")->execute([$value, $key]);
        } else {
            $pdo->prepare("INSERT INTO sys_setting (k, v) VALUES (?, ?)")->execute([$key, $value]);
        }
    }

    // 布尔型开关：取值为 '1' 视为开启；库内无记录时回退 DEFAULTS（不可硬编码 '0'，否则 DEFAULTS 中默认 '1' 的键会被覆盖为关）
    public static function enabled(string $key): bool
    {
        return self::get($key, null) === '1';
    }

    // 解析后台配置的前台注册保留名：兼容换行/中英文逗号/分号/空白分隔，去空、去重、统一小写、限长 32、上限 500
    public static function parseReservedNames(string $raw): array
    {
        $parts = preg_split('/[\r\n,，;；\s]+/u', $raw) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $p = strtolower(trim($p));
            if ($p === '' || strlen($p) > 32) {
                continue;
            }
            $out[$p] = true; // 键去重并保序
        }
        return array_keys($out);
    }

    // 规范化为换行分隔的小写文本（用于入库与后台回显）
    public static function normalizeReservedNames(string $raw): string
    {
        return implode("\n", self::parseReservedNames($raw));
    }

    // 保存后台自定义保留名（规范化后写入 sys_setting），返回规范化文本
    public static function saveReservedNames(string $raw): string
    {
        $norm = self::normalizeReservedNames($raw);
        self::set('member_reserved_names', $norm);
        return $norm;
    }

    // ---- 站点展示信息（品牌 / 联系 / SEO）后台可编辑；安全根配置不在此列 ----
    // 可编辑键白名单：emergency、license、数据库连接、admin_path 等一律不进后台
    const SITE_KEYS = [
        'name', 'slogan', 'title_suffix', 'logo', 'favicon', 'keywords', 'description',
        'phone1', 'phone2', 'address', 'email', 'wechat', 'worktime', 'fax',
        'permit_no', 'icp', 'copyright', 'front_theme', 'footer_intro',
        'qrcode_wechat', 'qrcode_douyin', 'qrcode_xhs', 'qrcode_service',
    ];

    // 图片类键：路径由控制器上传后单独写入，不走文本净化
    private static function isImageKey(string $k): bool
    {
        return in_array($k, ['logo', 'favicon', 'qrcode_wechat', 'qrcode_douyin', 'qrcode_xhs', 'qrcode_service'], true);
    }

    // 缺省值取自 config.php 的 site 段，库内未填时回退到此
    private static function siteDefaults(): array
    {
        $cfg = require __DIR__ . '/../config.php';
        return is_array($cfg['site'] ?? null) ? $cfg['site'] : [];
    }

    // 合并读取：库值优先，缺省回退 config；返回白名单内全部键
    public static function siteAll(): array
    {
        $def = self::siteDefaults();
        $out = [];
        foreach (self::SITE_KEYS as $k) {
            $v = self::get('site_' . $k, null);
            $out[$k] = $v !== null ? $v : (string)($def[$k] ?? '');
        }
        return $out;
    }

    // 保存后台提交的文本项；仅写白名单，去标签、限长；图片路径由控制器上传后单独写入
    public static function saveSite(array $input): void
    {
        foreach (self::SITE_KEYS as $k) {
            if (!array_key_exists($k, $input)) continue;
            if (self::isImageKey($k)) continue; // 图片不走文本净化
            if ($k === 'front_theme') {
                // 主题色为枚举值，白名单归一化后入库（非法值回退默认蓝）
                self::set('site_front_theme', self::frontThemeKey((string)($input[$k] ?? 'blue')));
                continue;
            }
            $v = trim(strip_tags((string)$input[$k]));
            if (mb_strlen($v, 'UTF-8') > 300) $v = mb_substr($v, 0, 300, 'UTF-8');
            self::set('site_' . $k, $v);
        }
    }

    // 回退默认：删除库内站点键值，前台自动回到 config 缺省（不改文件）
    public static function resetSite(): void
    {
        $pdo = DB::pdo();
        $st = $pdo->prepare("DELETE FROM sys_setting WHERE k = ?");
        foreach (self::SITE_KEYS as $k) {
            $st->execute(['site_' . $k]);
        }
    }

    // ---- 前台主题色（后台「站点设置」可选；仅覆盖前台 CSS 变量，不影响后台 admin 界面）----
    // 每色：primary 主色（按钮/链接/图标）、dark 悬停深色与文字强调、soft 浅底（导航 active/占位）；统一白字，黄色用深金保证对比。
    const FRONT_THEMES = [
        'blue'   => ['name' => '商务蓝（默认）', 'primary' => '#004da5', 'dark' => '#003c98', 'soft' => '#e8f1fb', 'rgb' => '0, 77, 165'],
        'green'  => ['name' => '清新绿', 'primary' => '#0f9d58', 'dark' => '#0b7a43', 'soft' => '#e6f6ec', 'rgb' => '15, 157, 88'],
        'yellow' => ['name' => '深金黄', 'primary' => '#c99400', 'dark' => '#a87c00', 'soft' => '#fbf3d9', 'rgb' => '201, 148, 0'],
        'red'    => ['name' => '中国红', 'primary' => '#d93025', 'dark' => '#b3261e', 'soft' => '#fdecea', 'rgb' => '217, 48, 37'],
        'black'  => ['name' => '沉稳黑', 'primary' => '#1f2937', 'dark' => '#000000', 'soft' => '#eceef1', 'rgb' => '31, 41, 55'],
        'purple' => ['name' => '典雅紫', 'primary' => '#7c3aed', 'dark' => '#6d28d9', 'soft' => '#f1eafe', 'rgb' => '124, 58, 237'],
        // 黑白模式：整站灰度去色（类似黑白电视）；gray 标记触发 frontThemeCss 的全局 grayscale，灰阶变量作不支持 filter 时的兜底
        'mono'   => ['name' => '黑白模式（整站灰度）', 'primary' => '#333333', 'dark' => '#000000', 'soft' => '#f2f2f2', 'rgb' => '51, 51, 51', 'gray' => true],
    ];

    // 主题键白名单归一化；非法 / 空值回退 blue
    public static function frontThemeKey(?string $key): string
    {
        $key = strtolower(trim((string)$key));
        return isset(self::FRONT_THEMES[$key]) ? $key : 'blue';
    }

    // 生成前台主题覆盖 <style>；默认蓝返回空串（front.css 原样，零影响）。色值来自常量白名单，无注入风险。
    public static function frontThemeCss(?string $key): string
    {
        $key = self::frontThemeKey($key);
        if ($key === 'blue') {
            return '';
        }
        $t = self::FRONT_THEMES[$key];
        $css = ':root{'
            . '--orange:' . $t['primary'] . ';'
            . '--orange-d:' . $t['dark'] . ';'
            . '--orange-soft:' . $t['soft'] . ';'
            . '--orange-rgb:' . $t['rgb'] . ';'
            . '--blue:' . $t['primary'] . ';}'
            . 'a{color:var(--orange-d);}'
            . '.btn-ghost{color:var(--orange-d);border-color:var(--orange-d);}'
            . '.main-nav a.active{color:var(--orange-d);}';
        // 黑白模式：对 <html> 根元素整体灰度（根元素 filter 不为 fixed 后代建立包含块，右侧悬浮栏定位不受影响）
        if (!empty($t['gray'])) {
            $css .= 'html{filter:grayscale(1);-webkit-filter:grayscale(1);}';
        }
        return '<style id="front-theme-vars">' . $css . '</style>';
    }

    // ---- 邮件 SMTP 配置（后台「站点设置-邮件发送」可编辑；授权码属敏感凭据，不回显明文）----
    const SMTP_KEYS = ['smtp_host', 'smtp_port', 'smtp_user', 'smtp_from', 'smtp_from_name', 'smtp_secure'];
    const SMTP_PASS_KEY = 'smtp_pass';

    // 读取 SMTP 配置供后台表单；密码不回显，仅返回是否已设置
    public static function smtpAll(): array
    {
        $out = [];
        foreach (self::SMTP_KEYS as $k) {
            $out[$k] = (string)self::get($k, '');
        }
        $out['smtp_pass_set'] = trim((string)self::get(self::SMTP_PASS_KEY, '')) !== '';
        if ($out['smtp_port'] === '') {
            $out['smtp_port'] = '465';
        }
        if ($out['smtp_secure'] === '') {
            $out['smtp_secure'] = 'ssl';
        }
        if ($out['smtp_from_name'] === '') {
            $out['smtp_from_name'] = '本站';
        }
        return $out;
    }

    // 保存 SMTP 配置；密码字段留空表示保留原值，非空才更新（授权码原样存储，不做 strip_tags）
    public static function saveSmtp(array $input): void
    {
        $host = trim(strip_tags((string)($input['smtp_host'] ?? '')));
        $port = (int)($input['smtp_port'] ?? 0);
        $user = trim(strip_tags((string)($input['smtp_user'] ?? '')));
        $from = trim(strip_tags((string)($input['smtp_from'] ?? '')));
        $fromName = trim(strip_tags((string)($input['smtp_from_name'] ?? '')));
        $secure = strtolower(trim((string)($input['smtp_secure'] ?? 'ssl')));
        if (!in_array($secure, ['ssl', 'tls', 'none'], true)) {
            $secure = 'ssl';
        }
        if ($port <= 0 || $port > 65535) {
            $port = 465;
        }
        self::set('smtp_host', mb_substr($host, 0, 190));
        self::set('smtp_port', (string)$port);
        self::set('smtp_user', mb_substr($user, 0, 190));
        self::set('smtp_from', mb_substr($from, 0, 190));
        self::set('smtp_from_name', mb_substr($fromName !== '' ? $fromName : '本站', 0, 100));
        self::set('smtp_secure', $secure);
        $pass = (string)($input['smtp_pass'] ?? '');
        if (trim($pass) !== '') {
            self::set(self::SMTP_PASS_KEY, mb_substr(trim($pass), 0, 200));
        }
    }

    // ---- 订单通知通道（邮件 / 短信）：后台「其他设置-订单通知通道」可配；默认关闭 ----
    const NOTIFY_KEYS = ['notify_email_enabled', 'notify_sms_enabled', 'sms_provider', 'sms_access_key', 'sms_sign', 'sms_template_code'];
    const SMS_SECRET_KEY = 'sms_secret';

    // 读取通知通道配置供后台表单；短信密钥不回显明文，仅返回是否已设置
    public static function notifyAll(): array
    {
        $out = [];
        foreach (self::NOTIFY_KEYS as $k) {
            $out[$k] = (string)self::get($k, '');
        }
        $out['sms_secret_set'] = trim((string)self::get(self::SMS_SECRET_KEY, '')) !== '';
        if ($out['sms_provider'] === '') {
            $out['sms_provider'] = 'mock';
        }
        return $out;
    }

    // 保存通知通道配置；短信密钥留空表示保留原值，非空才更新
    public static function saveNotify(array $input): void
    {
        self::set('notify_email_enabled', isset($input['notify_email_enabled']) ? '1' : '0');
        self::set('notify_sms_enabled', isset($input['notify_sms_enabled']) ? '1' : '0');

        $provider = strtolower(trim((string)($input['sms_provider'] ?? 'mock')));
        if (!in_array($provider, ['mock', 'aliyun', 'tencent'], true)) {
            $provider = 'mock';
        }
        self::set('sms_provider', $provider);
        self::set('sms_access_key', mb_substr(trim(strip_tags((string)($input['sms_access_key'] ?? ''))), 0, 190));
        self::set('sms_sign', mb_substr(trim(strip_tags((string)($input['sms_sign'] ?? ''))), 0, 100));
        self::set('sms_template_code', mb_substr(trim(strip_tags((string)($input['sms_template_code'] ?? ''))), 0, 190));

        $secret = (string)($input['sms_secret'] ?? '');
        if (trim($secret) !== '') {
            self::set(self::SMS_SECRET_KEY, mb_substr(trim($secret), 0, 200));
        }
    }

    // ---- 封面自动配图 Pixabay API Key（后台「其他设置」可配；密钥不回显明文，留空表示保留）----
    const PIXABAY_KEY = 'pixabay_api_key';

    public static function pixabayAll(): array
    {
        $key = trim((string)self::get(self::PIXABAY_KEY, ''));
        return [
            'pixabay_key_set' => $key !== '',
            'pixabay_key_tail' => $key !== '' ? substr($key, -4) : '',
        ];
    }

    public static function savePixabay(array $input): void
    {
        $key = trim((string)($input['pixabay_api_key'] ?? ''));
        if ($key !== '') {
            self::set(self::PIXABAY_KEY, mb_substr($key, 0, 200));
        }
    }
}
