<?php
// CLI 安装器（MySQL）：与 Web 向导 public/install/index.php 共用 app/core/Installer.php。
// 仅允许命令行运行。示例：
//   php scripts/install_mysql.php --host=127.0.0.1 --port=3306 --dbname=vgrxgj4me9 \
//     --user=root --pass=root --create-db --admin=admin --admin-pass=123456 --admin-name=超管
// 本机联调（库/表/管理员已存在，仅验证幂等，不写 config.local.php）：
//   php scripts/install_mysql.php --dbname=vgrxgj4me9 --user=root --pass=root \
//     --admin=admin --admin-pass=123456 --no-write-config
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("仅允许命令行运行。\n");
}

require __DIR__ . '/../app/core/Installer.php';

function install_usage(): void
{
    echo <<<TXT
云途智航旅行社管理系统 · MySQL 命令行安装器
用法：
  php scripts/install_mysql.php --dbname=库名 --user=用户名 --pass=密码 --admin=管理员账号 --admin-pass=管理员密码 [选项]

必填：
  --dbname=NAME          目标数据库名（库需已存在，或加 --create-db 自动创建）
  --user=USER            数据库用户名
  --pass=PASS            数据库密码
  --admin=CODE           首个超级管理员登录名
  --admin-pass=PASS      管理员密码（至少 6 位）

可选：
  --host=HOST            数据库主机，默认 127.0.0.1
  --port=PORT            端口，默认 3306
  --create-db            库不存在时自动 CREATE DATABASE（需账号有建库权限）
  --admin-name=NAME      管理员显示名，默认同登录名
  --emergency=CODE       可选：同时创建应急超管登录名（如 administrator），默认锁定需钥匙激活
  --emergency-pass=PASS  应急超管密码（至少 6 位；与 --emergency 同时提供）
  --emergency-name=NAME  应急超管显示名，默认“CODE（应急）”
  --no-write-config      不生成 app/config.local.php（本机联调/仅导表时使用）
  --no-seed-nav          不写入最小导航（menu_function/section）
  --no-check             跳过环境检测输出
  --help                 显示本帮助

说明：脚本幂等，可重复执行（建表 IF NOT EXISTS、导航/管理员 UPSERT）。
安装完成后请删除 public/install 目录，并登录后台立即修改管理员密码。

TXT;
}

// 解析 --key=value 与 --key value / 布尔开关
$opts = [];
for ($i = 1; $i < $argc; $i++) {
    $a = $argv[$i];
    if (preg_match('/^--([a-z0-9_-]+)=(.*)$/', $a, $m)) {
        $opts[$m[1]] = $m[2];
    } elseif (preg_match('/^--([a-z0-9_-]+)$/', $a, $m)) {
        $key = $m[1];
        if (isset($argv[$i + 1]) && !str_starts_with((string)$argv[$i + 1], '--')) {
            $opts[$key] = $argv[++$i];
        } else {
            $opts[$key] = '1';
        }
    }
}

if (isset($opts['help']) || $argc === 1) {
    install_usage();
    exit(0);
}

if (!isset($opts['no-check'])) {
    echo "== 环境检测 ==\n";
    foreach (Installer::checkEnvironment() as $c) {
        echo ($c['ok'] ? '[OK]  ' : '[WARN]') . ' ' . $c['name'] . ' — ' . $c['detail'] . "\n";
    }
    echo "\n";
}

$db = [
    'host'      => $opts['host'] ?? '127.0.0.1',
    'port'      => $opts['port'] ?? 3306,
    'dbname'    => $opts['dbname'] ?? '',
    'user'      => $opts['user'] ?? 'root',
    'pass'      => $opts['pass'] ?? '',
    'create_db' => isset($opts['create-db']),
];
$admin = [
    'code' => $opts['admin'] ?? 'admin',
    'pass' => $opts['admin-pass'] ?? '',
    'name' => $opts['admin-name'] ?? '',
];

// 应急超管可选：--emergency=CODE 且 --emergency-pass 非空时创建
$emergency = null;
if (!empty($opts['emergency']) && !empty($opts['emergency-pass'])) {
    $emergency = [
        'code' => (string)$opts['emergency'],
        'pass' => (string)$opts['emergency-pass'],
        'name' => (string)($opts['emergency-name'] ?? ''),
    ];
} elseif (!empty($opts['emergency']) || !empty($opts['emergency-pass'])) {
    fwrite(STDERR, "错误：创建应急超管需同时提供 --emergency=CODE 与 --emergency-pass=PASS。\n\n");
    install_usage();
    exit(1);
}

if ($db['dbname'] === '' || $db['user'] === '' || $admin['pass'] === '') {
    fwrite(STDERR, "错误：--dbname、--user、--admin-pass 为必填。\n\n");
    install_usage();
    exit(1);
}

$writeConfig = !isset($opts['no-write-config']);
$seedNav = !isset($opts['no-seed-nav']);

try {
    $installOpts = [
        'db'           => $db,
        'admin'        => $admin,
        'write_config' => $writeConfig,
        'seed_nav'     => $seedNav,
    ];
    if ($emergency !== null) {
        $installOpts['emergency'] = $emergency;
    }
    $r = Installer::install($installOpts);
} catch (Throwable $e) {
    fwrite(STDERR, "安装失败：" . $e->getMessage() . "\n");
    exit(1);
}

echo "== 安装完成 ==\n";
echo "数据表：{$r['tables']} 张（执行建表语句 {$r['schema_statements']} 条）\n";
echo "导航栏目：{$r['nav_sections']} 条；后台菜单：{$r['admin_menu']} 项\n";
echo "管理员：{$admin['code']} id={$r['admin']['id']}（" . ($r['admin']['created'] ? '新建' : '已存在，密码/角色已更新') . "）\n";
if (!empty($r['emergency_admin'])) {
    echo "应急超管：{$emergency['code']} id={$r['emergency_admin']['id']}（" . ($r['emergency_admin']['created'] ? '新建' : '已存在并更新') . "，默认锁定，需 genkey 钥匙激活）\n";
}
if ($r['config_file']) {
    echo "配置文件：{$r['config_file']}\n";
}
echo $r['lock_file'] ? "安装锁：{$r['lock_file']}\n" : "安装锁：未写入（--no-write-config 联调模式）\n";
echo "下一步：删除 public/install 目录，访问 /admin/ 登录并立即修改密码。\n";
exit(0);
