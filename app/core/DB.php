<?php
// 数据库连接：PDO 单例。本地 SQLite，上线 MySQL。
class DB
{
    private static $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        $cfg = require __DIR__ . '/../config.php';
        if ($cfg['db_driver'] === 'mysql') {
            $m = $cfg['mysql'];
            $dsn = "mysql:host={$m['host']};port={$m['port']};dbname={$m['dbname']};charset={$m['charset']}";
            self::$pdo = new PDO($dsn, $m['user'], $m['pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } else {
            $dsn = 'sqlite:' . $cfg['sqlite']['path'];
            self::$pdo = new PDO($dsn, null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            self::$pdo->exec('PRAGMA foreign_keys = ON');
        }
        return self::$pdo;
    }

    /** 当前数据库驱动：sqlite | mysql */
    public static function driver(): string
    {
        return self::pdo()->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    /** 是否 MySQL 驱动（用于 SQL 方言分支；SQLite 下返回 false，保持原有行为） */
    public static function isMysql(): bool
    {
        return self::driver() === 'mysql';
    }
}
