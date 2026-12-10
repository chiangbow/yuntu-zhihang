<?php
// 授权凭证存取与解析层：只管库里凭证的读写和 JSON 结构校验，不涉及加密签名。
class LicenseToken
{
    const TOKEN_KEY = 'license_token';

    // 读取原始凭证字符串（已去首尾空白）
    public static function raw(): string
    {
        return trim((string)Setting::get(self::TOKEN_KEY, ''));
    }

    // 解析凭证；结构不完整或非法 JSON 返回 null
    public static function parse(): ?array
    {
        $raw = self::raw();
        if ($raw === '') return null;
        $data = json_decode($raw, true);
        if (!is_array($data)) return null;

        $expire = trim((string)($data['expire_at'] ?? ''));
        $site   = trim((string)($data['site'] ?? ''));
        $issued = trim((string)($data['issued_at'] ?? ''));
        $sig    = trim((string)($data['signature'] ?? ''));
        if ($expire === '' || $site === '' || $issued === '' || $sig === '') return null;

        return compact('expire', 'site', 'issued', 'sig');
    }

    // 保存凭证 JSON
    public static function save(string $json): void
    {
        Setting::set(self::TOKEN_KEY, $json);
    }

    // 清除凭证
    public static function clear(): void
    {
        Setting::set(self::TOKEN_KEY, '');
    }
}
