<?php
// 授权期限门面：串联凭证解析、站点比对、签名校验、日期判断。
// 未配置凭证 = 长期有效；凭证存在但站点不符 / 验签失败 / 日期非法 = 授权无效，按到期处理。
class License
{
    // 是否已配置授权凭证
    public static function configured(): bool
    {
        return LicenseToken::parse() !== null;
    }

    // 已配置凭证是否可用（站点匹配且验签通过、日期合法）；未配置返回 true
    public static function tokenValid(): bool
    {
        return self::authorizable();
    }

    // 授权是否可用：凭证存在 → 站点匹配 → 签名有效 → 日期合法，任一环节不过即不可用
    private static function authorizable(): bool
    {
        $t = LicenseToken::parse();
        if ($t === null) return true; // 未配置授权
        if (!LicenseKeypair::siteMatches($t['site'])) return false;
        if (!LicenseKeypair::verify($t)) return false;
        return self::parseDate($t['expire']) !== null;
    }

    // 截止日期字符串；未配置或凭证无效返回 null
    public static function expireDate(): ?string
    {
        $t = LicenseToken::parse();
        if ($t === null || !self::authorizable()) return null;
        $d = self::parseDate($t['expire']);
        return $d ? $d->format('Y-m-d') : null;
    }

    // 是否已到期：无凭证未到期；站点不符 / 验签失败 / 日期非法按到期处理；有效则按日期比较
    public static function expired(): bool
    {
        $t = LicenseToken::parse();
        if ($t === null) return false;

        if (!LicenseKeypair::siteMatches($t['site'])) return true;
        if (!LicenseKeypair::verify($t)) return true;

        $exp = self::parseDate($t['expire']);
        if (!$exp) return true;

        return (new DateTime('today')) > $exp;
    }

    // 距到期剩余天数；未配置或无效返回 null
    public static function daysLeft(): ?int
    {
        $exp = self::parseDate(self::expireDate());
        if (!$exp) return null;
        return (int)(new DateTime('today'))->diff($exp)->format('%r%a');
    }

    // 导入开发方签发的凭证 JSON；留空表示清除授权、恢复长期有效。返回错误提示串，成功返回 null。
    public static function importToken(string $json): ?string
    {
        $json = trim($json);
        if ($json === '') {
            LicenseToken::clear();
            return null;
        }

        $data = json_decode($json, true);
        if (!is_array($data)) return '授权凭证格式不正确';

        $expire = trim((string)($data['expire_at'] ?? ''));
        $site   = trim((string)($data['site'] ?? ''));
        $issued = trim((string)($data['issued_at'] ?? ''));
        $sig    = trim((string)($data['signature'] ?? ''));
        if ($expire === '' || $site === '' || $issued === '' || $sig === '') return '授权凭证不完整';

        if (!self::parseDate($expire)) return '授权截止日期无效';
        if (!LicenseKeypair::siteMatches($site)) return '授权凭证与本站标识不符';
        // 导入非空凭证前必须已配置验签公钥；公钥为空时无法验签，拒绝导入，防止伪造凭证。
        if (LicenseKeypair::publicKey() === '') {
            return '尚未配置授权验签公钥：请先用 scripts/license_genkey.php 生成密钥对，并把公钥写入 app/config.local.php 的 license.public_key 后再导入';
        }

        $t = compact('expire', 'site', 'issued', 'sig');
        if (!LicenseKeypair::verify($t)) return '授权凭证验签未通过，可能已被改动';

        LicenseToken::save($json);
        return null;
    }

    // 清除授权凭证
    public static function clear(): void
    {
        LicenseToken::clear();
    }

    // 解析为 DateTime；非法/空返回 null
    private static function parseDate(?string $value): ?DateTime
    {
        if ($value === null || trim($value) === '') return null;
        $value = trim($value);
        $dt = DateTime::createFromFormat('Y-m-d', $value);
        if (!$dt) return null;
        $err = DateTime::getLastErrors();
        if (!empty($err['warning_count']) || !empty($err['error_count'])) return null;
        return $dt;
    }
}
