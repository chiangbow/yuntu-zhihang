<?php
/**
 * 授权密钥对生成工具（开源工具，仅 CLI 运行；本脚本不含任何真实密钥）
 *
 * 用途：在【签发方】（集成商 / 站长本机）生成一对 RSA-2048 密钥：
 *   - license_private.pem  私钥：用于签发授权凭证，必须离线保密；切勿放入 Web 根目录、
 *                            切勿提交 Git、切勿随开源包或客户站点分发。
 *   - license_public.pem   公钥：用于客户站点验签；把其 PEM 内容填入客户站点
 *                            app/config.local.php 的 license.public_key（深度覆盖默认空值）。
 *
 * 用法：
 *   php scripts/license_genkey.php [--out=输出目录] [--name=文件名前缀] [--force]
 *
 * 示例：
 *   php scripts/license_genkey.php --out=D:\license-keys
 *   php scripts/license_genkey.php                      # 生成在当前工作目录
 *
 * 生成后用 scripts/license_sign.php 签发授权；客户站点后台「授权期限管理」导入凭证。
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('仅命令行使用');
}

$opts = getopt('', ['out:', 'name:', 'force']);
$outDir = rtrim((string)($opts['out'] ?? getcwd()), '/\\');
$name = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($opts['name'] ?? 'license')) ?: 'license';
$force = isset($opts['force']);

if (!is_dir($outDir)) {
    fwrite(STDERR, "输出目录不存在: {$outDir}\n");
    exit(1);
}
if (!extension_loaded('openssl')) {
    fwrite(STDERR, "PHP 未启用 openssl 扩展，无法生成密钥对。\n");
    exit(1);
}

// Windows 上 PHP 常未设置 OPENSSL_CONF，导致 openssl_pkey_new/export 报
// error:80000003 No such process；这里自动探测随 PHP 分发或系统自带的 openssl.cnf。
$opensslCfg = (string)(getenv('OPENSSL_CONF') ?: '');
if ($opensslCfg === '' || !is_file($opensslCfg)) {
    $cfgCandidates = [
        dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf',
        dirname(PHP_BINARY) . '/../extras/ssl/openssl.cnf',
        __DIR__ . '/../extras/ssl/openssl.cnf',
        '/etc/ssl/openssl.cnf',
        '/usr/lib/ssl/openssl.cnf',
    ];
    foreach ($cfgCandidates as $c) {
        if (is_file($c)) {
            $opensslCfg = $c;
            break;
        }
    }
}
if ($opensslCfg !== '' && is_file($opensslCfg)) {
    putenv('OPENSSL_CONF=' . $opensslCfg);
}

$privPath = $outDir . DIRECTORY_SEPARATOR . $name . '_private.pem';
$pubPath  = $outDir . DIRECTORY_SEPARATOR . $name . '_public.pem';
if (!$force && (is_file($privPath) || is_file($pubPath))) {
    fwrite(STDERR, "目标文件已存在（{$privPath} 或 {$pubPath}）。确认覆盖请加 --force。\n");
    exit(1);
}

$newOpts = [
    'private_key_bits' => 2048,
    'private_key_type'  => OPENSSL_KEYTYPE_RSA,
];
if ($opensslCfg !== '') {
    $newOpts['config'] = $opensslCfg;
}
$res = openssl_pkey_new($newOpts);
if ($res === false) {
    fwrite(STDERR, '生成密钥对失败: ' . openssl_error_string() . "\n");
    fwrite(STDERR, "可手动设置环境变量 OPENSSL_CONF 指向 openssl.cnf 后重试。\n");
    exit(1);
}

$privPem = '';
$exportOpts = $opensslCfg !== '' ? ['config' => $opensslCfg] : [];
if (!openssl_pkey_export($res, $privPem, null, $exportOpts)) {
    fwrite(STDERR, '导出私钥失败: ' . openssl_error_string() . "\n");
    exit(1);
}
$details = openssl_pkey_get_details($res);
$pubPem = (string)($details['key'] ?? '');
if ($pubPem === '') {
    fwrite(STDERR, "导出公钥失败。\n");
    exit(1);
}

if (file_put_contents($privPath, $privPem) === false) {
    fwrite(STDERR, "写入私钥失败: {$privPath}\n");
    exit(1);
}
if (file_put_contents($pubPath, $pubPem) === false) {
    fwrite(STDERR, "写入公钥失败: {$pubPath}\n");
    exit(1);
}
@chmod($privPath, 0600);

$cfgSnippet = "return [\n"
    . "    'license' => [\n"
    . "        'public_key' => <<<'PEM'\n"
    . trim($pubPem) . "\n"
    . "PEM,\n"
    . "    ],\n"
    . "];\n";

echo "密钥对已生成：\n";
echo "  私钥（保密，勿提交 / 勿放 Web 根）: {$privPath}\n";
echo "  公钥（填入客户站点 config.local.php）: {$pubPath}\n\n";
echo "----- 公钥 PEM（复制到客户站点 app/config.local.php 的 license.public_key）-----\n";
echo $pubPem;
echo "------------------------------------------------------------------------\n";
echo "可直接保存为客户站点 app/config.local.php（若已有该文件，把 license 段合并进去）：\n";
echo $cfgSnippet;
echo "下一步：\n";
echo "  1) 把上面公钥配置到客户站点 app/config.local.php；\n";
echo "  2) 用私钥签发：php scripts/license_sign.php 2027-12-31 客户域名 --key=\"{$privPath}\"\n";
echo "  3) 把输出的 JSON 粘贴到客户站点后台「授权期限管理」。\n";
