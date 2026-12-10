<?php
// 授权加密验签层：公钥读取、站点标识比对、签名校验。私钥不进入本层，也不随站点交付。
class LicenseKeypair
{
    private static function config(): array
    {
        $cfg = require __DIR__ . '/../config.php';
        return (array)($cfg['license'] ?? []);
    }

    // 内置公钥（对应开发方本地私钥）
    public static function publicKey(): string
    {
        return trim((string)(self::config()['public_key'] ?? ''));
    }

    // 本站标识，用于防止一份授权拿到别的站点复用
    public static function siteCode(): string
    {
        return trim((string)(self::config()['site_code'] ?? ''));
    }

    // 站点标识是否与本站一致
    public static function siteMatches(string $site): bool
    {
        return hash_equals(self::siteCode(), trim($site));
    }

    // 规范化待签名字符串，字段顺序固定，避免拼接差异导致验签失败
    public static function payload(array $t): string
    {
        return 'expire_at=' . $t['expire'] . '&site=' . $t['site'] . '&issued_at=' . $t['issued'];
    }

    // 签名校验：公钥未配置视为不启用签名校验（兼容现状）；其余情况必须验签通过
    public static function verify(array $t): bool
    {
        $pub = self::publicKey();
        if ($pub === '') return true;

        $rawSig = base64_decode($t['sig'], true);
        if ($rawSig === false || $rawSig === '') return false;

        $ok = openssl_verify(self::payload($t), $rawSig, $pub, OPENSSL_ALGO_SHA256);
        return $ok === 1;
    }
}
