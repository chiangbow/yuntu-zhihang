<?php
// 后台登录防爆破：按 账号+IP 统计失败次数，连续失败达到阈值后锁定一段时间
class LoginThrottle
{
    const MAX_FAIL = 5;        // 连续失败上限
    const LOCK_SECONDS = 900;  // 锁定时长 15 分钟

    private static function ensureTable(): void
    {
        if (DB::isMysql()) {
            return; // MySQL 表结构由 app/core/schema_mysql.sql 统一创建，跳过 SQLite 方言 DDL
        }
        DB::pdo()->exec("CREATE TABLE IF NOT EXISTS sys_login_attempt (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            account TEXT,
            ip TEXT,
            fail_count INTEGER DEFAULT 0,
            locked_until INTEGER DEFAULT 0,
            updated_at INTEGER DEFAULT 0
        )");
    }

    private static function row(string $account, string $ip): ?array
    {
        self::ensureTable();
        $st = DB::pdo()->prepare("SELECT * FROM sys_login_attempt WHERE account = ? AND ip = ?");
        $st->execute([$account, $ip]);
        $row = $st->fetch();
        return $row ?: null;
    }

    // 锁定截止时间戳；0 表示未锁定
    public static function lockedUntil(string $account, string $ip): int
    {
        $row = self::row($account, $ip);
        if (!$row) return 0;
        $until = (int)$row['locked_until'];
        return $until > time() ? $until : 0;
    }

    // 记录一次失败，返回当前连续失败次数
    public static function fail(string $account, string $ip): int
    {
        self::ensureTable();
        $pdo = DB::pdo();
        $now = time();
        $row = self::row($account, $ip);
        if (!$row) {
            $count = 1;
            $locked = 0;
            if ($count >= self::MAX_FAIL) $locked = $now + self::LOCK_SECONDS;
            $pdo->prepare("INSERT INTO sys_login_attempt (account, ip, fail_count, locked_until, updated_at) VALUES (?, ?, ?, ?, ?)")
                ->execute([$account, $ip, $count, $locked, $now]);
            return $count;
        }
        $count = (int)$row['fail_count'] + 1;
        $locked = (int)$row['locked_until'];
        // 已过锁定期则重新计数
        if ($locked > 0 && $locked <= $now) {
            $count = 1;
            $locked = 0;
        }
        if ($count >= self::MAX_FAIL) $locked = $now + self::LOCK_SECONDS;
        $pdo->prepare("UPDATE sys_login_attempt SET fail_count = ?, locked_until = ?, updated_at = ? WHERE account = ? AND ip = ?")
            ->execute([$count, $locked, $now, $account, $ip]);
        return $count;
    }

    // 登录成功后清零该账号+IP 的记录
    public static function reset(string $account, string $ip): void
    {
        self::ensureTable();
        DB::pdo()->prepare("DELETE FROM sys_login_attempt WHERE account = ? AND ip = ?")
            ->execute([$account, $ip]);
    }
}
