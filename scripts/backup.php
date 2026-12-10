<?php
/**
 * 数据备份 / 恢复 / 一键重置 命令行工具（仅 CLI，浏览器访问返回 403）。
 *
 * 用法（在站点根目录，即含 app/、public/、data/ 的目录下）：
 *   php scripts/backup.php backup [--db-only] [--note=备注] [--keep=N] [--dir=目录]
 *       保存数据：一致性备份数据库 + public/uploads + data/contracts
 *       --db-only   仅备份数据库（快速快照，不含上传文件）
 *       --keep=N    备份后仅保留最新 N 份 snapshot_*.zip（pre_* 安全网包不自动删）
 *
 *   php scripts/backup.php list [--dir=目录]
 *       列出已有备份包（新→旧）
 *
 *   php scripts/backup.php verify <备份包文件名或路径> [--dir=目录]
 *       校验备份包完整性（manifest + 库 SHA256 + 整包旁车）
 *
 *   php scripts/backup.php restore <备份包文件名或路径> [--dir=目录]
 *       恢复数据：恢复前自动备份当前状态（pre_restore_*），校验通过后覆盖还原
 *       --dry-run          只演练，不写任何文件
 *       --target-root=目录 还原到临时目标根（测试用，不碰本站主库/上传）
 *       --mirror           镜像模式：先清空目标 uploads 再解压（默认合并覆盖，不删多余文件）
 *       --no-prebackup     跳过恢复前自动备份（不建议）
 *
 *   php scripts/backup.php reset [--confirm=RESET] [--dry-run] [--keep-uploads] [--no-prebackup]
 *       一键清除数据（出厂重置）。不带 --confirm=RESET 时永远只演练（dry-run）。
 *       正式执行前强制自动备份 pre_reset_*；固定保留 sys_admin / section / admin_menu、
 *       public/images 框架图、应急钥匙、license、config、代码与 data/backups。
 *       --keep-uploads     保留 public/uploads（默认清空并重建白名单子目录）
 *       --no-prebackup     跳过清除前自动备份（强烈不建议）
 *
 *   php scripts/backup.php help
 *
 * 安全：本脚本位于 Web 根 public 之外，Web 服务器不会对外暴露；备份包默认存 data/backups/
 *       （public 之外，.htaccess 已禁访；Nginx 需等价配置 deny all）。
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('仅允许命令行运行。');
}
if (function_exists('sapi_windows_cp_set')) {
    @sapi_windows_cp_set(65001); // Windows 控制台 UTF-8
}

require __DIR__ . '/../app/core/Backup.php';

$cmd = strtolower(trim((string)($argv[1] ?? '')));
$opts = [];
$pos = [];
for ($i = 2; $i < $argc; $i++) {
    $a = (string)$argv[$i];
    if ($a === '') {
        continue;
    }
    if (strpos($a, '--') === 0) {
        $body = substr($a, 2);
        if (strpos($body, '=') !== false) {
            [$k, $v] = explode('=', $body, 2);
            $opts[str_replace('-', '_', $k)] = $v;
        } else {
            $opts[str_replace('-', '_', $body)] = true;
        }
    } else {
        $pos[] = $a;
    }
}

function human_bytes(int $bytes): string
{
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    $v = (float)$bytes;
    while ($v >= 1024 && $i < count($units) - 1) {
        $v /= 1024;
        $i++;
    }
    return round($v, 2) . ' ' . $units[$i];
}

function resolve_zip(string $arg, Backup $b): string
{
    if ($arg === '') {
        throw new RuntimeException('缺少备份包文件名或路径');
    }
    if (is_file($arg)) {
        return $arg;
    }
    $cand = $b->backupDir() . '/' . basename($arg);
    if (is_file($cand)) {
        return $cand;
    }
    $cwd = getcwd() . '/' . $arg;
    if (is_file($cwd)) {
        return $cwd;
    }
    throw new RuntimeException("找不到备份包: {$arg}（也不在 {$b->backupDir()}）");
}

function print_help(): void
{
    echo <<<'TXT'
云途智航旅行社管理系统 — 数据备份 / 恢复 / 重置工具

  backup   保存数据（数据库 + 上传文件 + 导航映射 + 合同）
           可选 --db-only --note=备注 --keep=N --dir=目录
  list     列出备份包
  verify   校验备份包完整性        verify <包名或路径>
  restore  恢复数据（恢复前自动备份） restore <包名或路径> [--dry-run] [--target-root=目录] [--mirror] [--no-prebackup]
  reset    一键清除（默认仅演练）    reset [--confirm=RESET] [--dry-run] [--keep-uploads] [--no-prebackup]
  help     显示本帮助

备份包默认目录：data/backups/（Web 根之外，已禁 Web 访问）。
重置为高危操作：必须显式 --confirm=RESET，且执行前自动生成 pre_reset_* 备份。

驱动：默认读 app/config.php 的 db_driver（环境变量 DB_DRIVER）；可用 --driver=sqlite|mysql 显式指定。
  MySQL 备份用 mysqldump 导出 .sql（需本机/服务器有 mysqldump，或在 config.local.php 的 mysql.dump_bin 指定路径）；
  MySQL 恢复为 PDO 导入当前配置库（恢复前自动备份），--target-root 仅对 SQLite 文件恢复有效。
  示例（MySQL）：
    $env:DB_DRIVER='mysql'; $env:DB_PASS='root'
    php scripts/backup.php backup --driver=mysql --db-only --note=自测
    php scripts/backup.php restore <包名.zip> --driver=mysql --dry-run

TXT;
}

try {
    $b = new Backup([
        'backupDir' => $opts['dir'] ?? null,
        'driver'    => $opts['driver'] ?? null, // 可选：sqlite | mysql；缺省读 config/db_driver（环境变量 DB_DRIVER）
    ]);

    switch ($cmd) {
        case '':
        case 'help':
        case '-h':
        case '--help':
            print_help();
            exit(0);

        case 'backup':
        case 'save':
            $r = $b->createBackup([
                'db_only' => !empty($opts['db_only']),
                'note'    => (string)($opts['note'] ?? ''),
                'keep'    => (int)($opts['keep'] ?? 0),
            ]);
            echo "== 备份完成 ==\n";
            echo "包路径 : {$r['zip']}\n";
            echo "大小   : " . human_bytes((int)$r['size']) . "\n";
            echo "SHA256 : {$r['sha256']}\n";
            echo "条目数 : {$r['file_count']}（含 manifest）\n";
            $m = $r['manifest'];
            echo "数据库 : {$m['db_file']}（" . human_bytes((int)($m['db_size'] ?? 0)) . "）\n";
            echo "表数量 : " . count($m['tables']) . "；uploads 文件 {$m['uploads']['file_count']} 个 / "
                . human_bytes((int)$m['uploads']['total_bytes'])
                . "；data_files {$m['data_files']['file_count']} 个\n";
            if (!empty($r['pruned'])) {
                echo "已按 --keep 清理旧包: " . implode(', ', $r['pruned']) . "\n";
            }
            exit(0);

        case 'list':
        case 'ls':
            $rows = $b->listBackups();
            if (!$rows) {
                echo "暂无备份包（目录：{$b->backupDir()}）。\n";
                exit(0);
            }
            printf("%-22s %-10s %-9s %-8s %s\n", '创建时间', '大小', '驱动', '文件数', '包名 / 备注');
            echo str_repeat('-', 100) . "\n";
            foreach ($rows as $r) {
                printf(
                    "%-22s %-10s %-9s %-8s %s%s\n",
                    $r['created_at'] ?? $r['mtime'],
                    human_bytes((int)$r['size']),
                    $r['driver'] ?? '-',
                    $r['file_count'] ?? '-',
                    $r['file'],
                    $r['note'] !== null && $r['note'] !== '' ? '  [' . $r['note'] . ']' : ''
                );
            }
            exit(0);

        case 'verify':
        case 'check':
            $zip = resolve_zip($pos[0] ?? '', $b);
            $v = $b->verifyBackup($zip);
            if (!$v['ok']) {
                fwrite(STDERR, "校验失败：\n - " . implode("\n - ", $v['errors']) . "\n");
                exit(1);
            }
            $m = $v['manifest'];
            echo "== 校验通过 ==\n";
            echo "包路径 : {$zip}\n";
            echo "创建于 : " . ($m['created_at'] ?? '?') . "（{$m['driver']}）\n";
            echo "数据库 : {$m['db_file']} sha256=" . substr((string)$m['db_sha256'], 0, 16) . "...\n";
            echo "表数量 : " . count($m['tables']) . "；uploads {$m['uploads']['file_count']} 个；data_files {$m['data_files']['file_count']} 个\n";
            if (!empty($m['note'])) {
                echo "备注   : {$m['note']}\n";
            }
            exit(0);

        case 'restore':
        case 'recover':
            $zip = resolve_zip($pos[0] ?? '', $b);
            $r = $b->restoreBackup($zip, [
                'target_root'    => $opts['target_root'] ?? null,
                'dry_run'        => !empty($opts['dry_run']),
                'mirror'         => !empty($opts['mirror']),
                'no_prebackup'   => !empty($opts['no_prebackup']),
            ]);
            if (!empty($r['dry_run'])) {
                echo "== 恢复演练（dry-run，未写任何文件）==\n";
                echo "备份包 : {$r['zip']}\n";
                echo "目标库 : {$r['target_db']}\n";
                echo "目标上传目录 : {$r['target_uploads']}\n";
                echo "镜像模式 : " . ($r['mirror'] ? '是（先清空 uploads）' : '否（合并覆盖）') . "\n";
                echo "恢复前自动备份 : 演练不执行；正式恢复默认先自动备份当前状态（--no-prebackup 可关闭）\n";
                echo "将执行：\n";
                foreach ($r['actions'] as $a) {
                    echo "  - {$a}\n";
                }
                echo "\n确认无误后去掉 --dry-run 正式执行（默认会先自动备份当前状态）。\n";
                exit(0);
            }
            echo "== 恢复完成 ==\n";
            echo "目标库   : {$r['target_db']}\n";
            if (!empty($r['bak_db'])) {
                echo "旧库留底 : {$r['bak_db']}\n";
            }
            echo "还原文件 : uploads {$r['restored']['uploads']} 个，data_files {$r['restored']['data_files']} 个\n";
            if (array_key_exists('integrity', $r)) {
                echo "完整性   : {$r['integrity']}\n";
            } elseif (($r['driver'] ?? '') === 'mysql') {
                echo "导入语句 : {$r['imported_statements']} 条（MySQL 以恢复后表行数比对为准）\n";
            }
            if (!empty($r['pre_backup'])) {
                echo "恢复前备份: {$r['pre_backup']}\n";
            }
            if (!empty($r['count_mismatch'])) {
                echo "警告：以下表行数与备份不一致：\n";
                foreach ($r['count_mismatch'] as $t => $c) {
                    echo "  - {$t}: 备份 {$c['backup']} / 还原 {$c['restored']}\n";
                }
            } else {
                echo "表行数与备份一致。\n";
            }
            exit(0);

        case 'reset':
        case 'clear':
            $r = $b->resetSite([
                'confirm'       => (string)($opts['confirm'] ?? ''),
                'dry_run'       => !empty($opts['dry_run']),
                'no_prebackup'  => !empty($opts['no_prebackup']),
                'keep_uploads'  => !empty($opts['keep_uploads']),
            ]);
            echo "== 一键清除" . (!empty($r['dry_run']) ? "（演练 dry-run，未执行）" : "（已执行）") . " ==\n";
            echo "将清空业务表 " . count($r['will_clear_tables']) . " 张：\n";
            foreach ($r['will_clear_tables'] as $t => $rows) {
                echo "  - {$t}（{$rows} 行）\n";
            }
            echo "固定保留表 : " . implode(', ', $r['keep_tables']) . "\n";
            echo "系统设置   : {$r['sys_setting']}\n";
            if (is_array($r['will_delete_uploads'])) {
                echo "uploads    : 删除 {$r['will_delete_uploads']['files']} 个文件 / "
                    . human_bytes((int)$r['will_delete_uploads']['bytes']) . "\n";
            } else {
                echo "uploads    : {$r['will_delete_uploads']}\n";
            }
            echo "合同文件   : 清空 data/contracts（{$r['will_clear_contracts']['files']} 个）\n";
            if (!empty($r['rebuild_upload_dirs'])) {
                echo "重建上传子目录: " . implode(', ', $r['rebuild_upload_dirs']) . "\n";
            }
            echo "保留项     : " . implode('；', $r['keep']) . "\n";
            echo "前置备份   : {$r['pre_backup']}\n";
            if (empty($r['dry_run'])) {
                echo "完整性校验 : {$r['integrity']}\n";
                if (!empty($r['pre_backup_zip'])) {
                    echo "清除前备份 : {$r['pre_backup_zip']}\n";
                }
                if (!empty($r['non_zero_tables'])) {
                    echo "警告：仍有表未清空：" . implode(', ', array_keys($r['non_zero_tables'])) . "\n";
                }
            } else {
                echo "\n这是演练，未改动任何数据。确认后执行：php scripts/backup.php reset --confirm=RESET\n";
                echo "（正式执行前会自动生成 pre_reset_* 备份；如需保留上传文件加 --keep-uploads）\n";
            }
            exit(0);

        default:
            fwrite(STDERR, "未知命令: {$cmd}\n\n");
            print_help();
            exit(1);
    }
} catch (\Throwable $e) {
    fwrite(STDERR, "错误: " . $e->getMessage() . "\n");
    exit(1);
}
