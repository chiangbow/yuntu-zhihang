<?php
/**
 * 应急超管兜底脚本（仅命令行 CLI 使用，浏览器不可访问）。
 *
 * 用途：日常超管正常在用，老 administrator 被标记为应急账号、默认锁定。
 * 若出现把自己锁在门外、钥匙丢失等情况，通过主机 PHP CLI 或数据库工具执行本脚本兜底。
 *
 * 用法（在站点根目录下）：
 *   php scripts/emergency.php list                         列出全部账号（含应急标记）
 *   php scripts/emergency.php unlock <登录账号>            临时解除应急锁定（emergency=0）
 *   php scripts/emergency.php relock <登录账号>             重新标记为应急账号（emergency=1）
 *   php scripts/emergency.php resetpass <登录账号> <新密码> 重置某账号密码（至少 6 位）
 *   php scripts/emergency.php genkey                       生成应急钥匙明文与 sha256 指纹（仅打印，不写文件）
 *   php scripts/emergency.php genkey --write              生成并一键配置：指纹写入 app/config.local.php，
 *                                                          钥匙明文写入 public/.emergency/k_<随机>.txt
 *
 * 说明：本脚本位于站点根 scripts/ 下，不在 Web 根 public 内，Web 服务器不会对外暴露。
 * 无 CLI 的虚拟主机请按部署文档《应急超管与钥匙使用指南》手动生成指纹、写入 config.local.php
 * （或设置环境变量 EMERGENCY_KEY_HASH），再用 FTP 把钥匙文件投放到 public/.emergency/。
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo '仅允许命令行运行。';
    exit(1);
}

require __DIR__ . '/../app/config.php';
require __DIR__ . '/../app/core/DB.php';

$cfg = require __DIR__ . '/../app/config.php';
$pdo = DB::pdo();

// 兼容旧表：确保 emergency 列存在（SQLite / MySQL 双驱动）
if ($cfg['db_driver'] === 'mysql') {
    $chk = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'sys_admin' AND COLUMN_NAME = 'emergency'");
    $chk->execute([$cfg['mysql']['dbname']]);
    if ((int)$chk->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE sys_admin ADD COLUMN emergency INT NOT NULL DEFAULT 0");
    }
} else {
    $colCheck = $pdo->query("PRAGMA table_info(sys_admin)")->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('emergency', $colCheck, true)) {
        $pdo->exec("ALTER TABLE sys_admin ADD COLUMN emergency INTEGER NOT NULL DEFAULT 0");
    }
}

$cmd = $argv[1] ?? '';

function find_admin(PDO $pdo, string $code): ?array
{
    $st = $pdo->prepare("SELECT * FROM sys_admin WHERE adminc = ?");
    $st->execute([$code]);
    $row = $st->fetch();
    return $row ?: null;
}

switch ($cmd) {
    case 'list': {
        $rows = $pdo->query("SELECT id, adminc, ushowname, role, emergency FROM sys_admin ORDER BY id")->fetchAll();
        foreach ($rows as $r) {
            $tag = (int)$r['emergency'] === 1 ? '[应急-锁定]' : '[日常]';
            echo sprintf("%s id=%d %s (%s)\n", $tag, (int)$r['id'], $r['adminc'], $r['ushowname']);
        }
        break;
    }
    case 'unlock':
    case 'relock': {
        $code = trim($argv[2] ?? '');
        $row = find_admin($pdo, $code);
        if (!$row) { echo "未找到账号：{$code}\n"; exit(1); }
        $val = $cmd === 'unlock' ? 0 : 1;
        $pdo->prepare("UPDATE sys_admin SET emergency = ? WHERE id = ?")->execute([$val, $row['id']]);
        echo ($val === 0 ? "已解除应急锁定：" : "已重新标记为应急：") . $code . "\n";
        break;
    }
    case 'resetpass': {
        $code = trim($argv[2] ?? '');
        $pass = (string)($argv[3] ?? '');
        $row = find_admin($pdo, $code);
        if (!$row) { echo "未找到账号：{$code}\n"; exit(1); }
        if (mb_strlen($pass) < 6) { echo "新密码至少 6 位。\n"; exit(1); }
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE sys_admin SET password_hash = ?, adminm = '' WHERE id = ?")->execute([$hash, $row['id']]);
        echo "密码已重置：{$code}\n";
        break;
    }
    case 'genkey': {
        $secret = bin2hex(random_bytes(24));
        $fingerprint = hash('sha256', $secret);
        $write = in_array('--write', $argv, true);

        if (!$write) {
            echo "密钥明文（写入钥匙文件内容，妥善保管，勿泄露）：\n";
            echo $secret . "\n\n";
            echo "指纹 sha256（填入 app/config.php 的 emergency.fingerprint，或环境变量 EMERGENCY_KEY_HASH）：\n";
            echo $fingerprint . "\n\n";
            echo "下一步：在 public/.emergency/ 目录新建钥匙文件（文件名任意，如 k_xxxx.txt），内容只填上面密钥明文。\n";
            echo "如需一键写入 config.local.php 并落钥匙文件，使用：php scripts/emergency.php genkey --write\n";
            break;
        }

        // ---- --write：指纹写入 app/config.local.php（深度覆盖，不改动源码 config.php，不进 git）----
        $root = dirname(__DIR__);
        $localFile = $root . '/app/config.local.php';
        $local = is_file($localFile) ? (array)require $localFile : [];
        $local['emergency'] = array_merge(is_array($local['emergency'] ?? null) ? $local['emergency'] : [], [
            'fingerprint' => $fingerprint,
        ]);

        // 用 var_export 重建 config.local.php（该文件本就是安装器/本机生成的覆盖配置；保留其余键）
        $export = var_export($local, true);
        $php = "<?php\n"
             . "// 由 scripts/emergency.php genkey --write 于 " . date('Y-m-d H:i:s') . " 生成/更新；含应急指纹等本机秘密，请勿提交公开仓库。\n"
             . "return " . $export . ";\n";
        if (file_put_contents($localFile, $php, LOCK_EX) === false) {
            fwrite(STDERR, "无法写入 {$localFile}，请检查 app/ 目录写权限。\n");
            exit(1);
        }

        // ---- 钥匙明文写入 public/.emergency/k_<随机>.txt ----
        $keyDir = $root . '/public/.emergency';
        if (!is_dir($keyDir) && !@mkdir($keyDir, 0775, true) && !is_dir($keyDir)) {
            fwrite(STDERR, "无法创建目录 {$keyDir}，请检查 public/ 写权限。指纹已写入 config.local.php。\n");
            exit(1);
        }
        $keyFile = $keyDir . '/k_' . bin2hex(random_bytes(6)) . '.txt';
        if (file_put_contents($keyFile, $secret . "\n", LOCK_EX) === false) {
            fwrite(STDERR, "无法写入钥匙文件 {$keyFile}。指纹已写入 config.local.php，请手动创建钥匙文件。\n");
            exit(1);
        }
        @chmod($keyFile, 0640);

        echo "== 应急钥匙已生成并配置 ==\n";
        echo "钥匙明文（请立即离线备份，仅显示这一次）：\n{$secret}\n\n";
        echo "指纹 sha256 已写入：{$localFile}\n";
        echo "钥匙文件已写入：{$keyFile}\n";
        echo "应急账号（emergency=1，默认 administrator）现在可用该钥匙登录 /admin/。\n";
        echo "安全收尾：\n";
        echo "  1) 确认登录成功后，立即删除钥匙文件：" . basename($keyFile) . "（应急登录后操作不写管理日志）；\n";
        echo "  2) 钥匙明文请离线保存，便于下次应急投放；指纹轮换需重新 genkey --write 并更新 config.local.php；\n";
        echo "  3) 无 CLI 的虚拟主机请改用文档手动步骤（面板生成随机串→config.local.php 指纹→FTP 投放钥匙）。\n";
        break;
    }
    default:
        echo "未知命令。可用：list / unlock / relock / resetpass / genkey [--write]\n";
        exit(1);
}
