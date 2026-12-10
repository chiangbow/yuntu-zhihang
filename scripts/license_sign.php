<?php
/**
 * 授权凭证签发工具（开源工具，仅 CLI；使用【部署者自己的私钥】签发）
 *
 * 用法：
 *   php scripts/license_sign.php <YYYY-MM-DD> [site_code] [--key=私钥路径] [--pass=私钥口令] [--out=输出json路径]
 *
 * 私钥查找顺序：
 *   1) --key= 参数；2) 环境变量 LICENSE_PRIVATE_KEY；
 *   3) 当前工作目录 ./license_private.pem；4) 脚本同目录 license_private.pem。
 *
 * site_code 缺省 www.example.com（与 app/config.php 的 license.site_code 占位一致）；
 * 正式签发务必传客户真实域名，且与客户站点 config 的 license.site_code 完全一致。
 * 输出可粘贴到客户站点后台「授权期限管理」的凭证 JSON。
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('仅命令行使用');
}

$args = array_slice($argv, 1);
$positional = [];
$opts = ['key' => null, 'pass' => '', 'out' => null];
foreach ($args as $a) {
    if (preg_match('/^--key=(.+)$/', $a, $m)) {
        $opts['key'] = $m[1];
    } elseif (preg_match('/^--pass=(.*)$/', $a, $m)) {
        $opts['pass'] = $m[1];
    } elseif (preg_match('/^--out=(.+)$/', $a, $m)) {
        $opts['out'] = $m[1];
    } elseif (strpos($a, '--') !== 0) {
        $positional[] = $a;
    }
}

$expire = trim((string)($positional[0] ?? ''));
if ($expire === '') {
    fwrite(STDERR, "用法: php license_sign.php <YYYY-MM-DD> [site_code] [--key=私钥路径] [--out=json路径]\n");
    exit(1);
}
$dt = DateTime::createFromFormat('Y-m-d', $expire);
if (!$dt || !empty(DateTime::getLastErrors()['warning_count']) || !empty(DateTime::getLastErrors()['error_count'])) {
    fwrite(STDERR, "日期格式不正确: {$expire}\n");
    exit(1);
}
$expire = $dt->format('Y-m-d');

$site = trim((string)($positional[1] ?? 'www.example.com'));
if ($site === '') {
    fwrite(STDERR, "缺少站点标识\n");
    exit(1);
}

// 定位私钥
$candidates = [];
if ($opts['key'] !== null && $opts['key'] !== '') {
    $candidates[] = $opts['key'];
}
if (getenv('LICENSE_PRIVATE_KEY')) {
    $candidates[] = (string)getenv('LICENSE_PRIVATE_KEY');
}
$candidates[] = getcwd() . DIRECTORY_SEPARATOR . 'license_private.pem';
$candidates[] = __DIR__ . DIRECTORY_SEPARATOR . 'license_private.pem';

$privPath = null;
foreach ($candidates as $p) {
    if ($p && is_file($p)) {
        $privPath = $p;
        break;
    }
}
if ($privPath === null) {
    fwrite(STDERR, "未找到私钥。请先用 php scripts/license_genkey.php 生成，或用 --key=路径 指定。\n");
    exit(1);
}

// Windows 兼容：尽量定位 openssl.cnf 并设置环境变量（签名本身通常不依赖，兜底）。
if (!getenv('OPENSSL_CONF')) {
    foreach ([
        dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf',
        dirname(PHP_BINARY) . '/../extras/ssl/openssl.cnf',
        '/etc/ssl/openssl.cnf',
    ] as $c) {
        if (is_file($c)) {
            putenv('OPENSSL_CONF=' . $c);
            break;
        }
    }
}

$privPem = file_get_contents($privPath);
$priv = openssl_pkey_get_private($privPem, $opts['pass'] ?? '');
if ($priv === false) {
    fwrite(STDERR, "读取私钥失败（若私钥有口令请用 --pass= 提供）: {$privPath}\n");
    exit(1);
}

// 待签名字符串字段顺序必须与 app/core/LicenseKeypair.php::payload() 完全一致
$issued = date('Y-m-d H:i:s');
$payload = 'expire_at=' . $expire . '&site=' . $site . '&issued_at=' . $issued;

$sig = '';
if (!openssl_sign($payload, $sig, $priv, OPENSSL_ALGO_SHA256)) {
    fwrite(STDERR, '签名失败: ' . openssl_error_string() . "\n");
    exit(1);
}

$token = [
    'expire_at' => $expire,
    'site'      => $site,
    'issued_at' => $issued,
    'signature' => base64_encode($sig),
];
$json = json_encode($token, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

if ($opts['out'] !== null && $opts['out'] !== '') {
    if (file_put_contents($opts['out'], $json . "\n") === false) {
        fwrite(STDERR, "写入输出文件失败: {$opts['out']}\n");
        exit(1);
    }
    echo "凭证已写入: {$opts['out']}\n";
} else {
    echo $json . "\n";
}
