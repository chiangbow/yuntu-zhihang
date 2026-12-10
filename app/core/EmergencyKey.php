<?php
// 应急超管钥匙判定：应急账号仅在钥匙文件就位且内容指纹匹配时才允许登录。
// fail-closed：指纹未配置、目录缺失、文件不可读或指纹不匹配，一律视为未解锁。
class EmergencyKey
{
    // 钥匙目录绝对路径（Web 根 public 下的隐藏目录）
    private static function dir(): string
    {
        $cfg = require __DIR__ . '/../config.php';
        $sub = (string)($cfg['emergency']['key_dir'] ?? '.emergency');
        return __DIR__ . '/../../public/' . $sub;
    }

    // 已配置的指纹（sha256 hex）；空串表示未配置
    private static function fingerprint(): string
    {
        $cfg = require __DIR__ . '/../config.php';
        return trim((string)($cfg['emergency']['fingerprint'] ?? ''));
    }

    // 钥匙是否就位：目录内存在一个内容指纹匹配的钥匙文件
    public static function active(): bool
    {
        $fp = self::fingerprint();
        if ($fp === '') {
            return false; // 未配置指纹，保持锁定
        }
        $dir = self::dir();
        if (!is_dir($dir) || !is_readable($dir)) {
            return false;
        }
        $dh = @opendir($dir);
        if (!$dh) {
            return false;
        }
        try {
            while (($entry = readdir($dh)) !== false) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $path = $dir . '/' . $entry;
                if (!is_file($path) || !is_readable($path)) {
                    continue;
                }
                $content = trim((string)file_get_contents($path));
                if ($content === '') {
                    continue;
                }
                if (hash_equals($fp, hash('sha256', $content))) {
                    return true;
                }
            }
        } finally {
            closedir($dh);
        }
        return false;
    }
}
