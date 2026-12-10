<?php
// 短信通道抽象：当前仅提供 Mock 虚拟驱动（不联网、不产生费用），用于完整跑通开关 / 配置 / 留痕链路。
// 真实服务商（阿里云 / 腾讯云）需在取得 API 凭证、签名与模板后补充 sendAliyun / sendTencent 实现；
// 驱动未接入时选择这些 provider，发送结果明确记为 skipped，绝不臆造请求或假装发送成功。
class SmsSender
{
    // 支持的服务商：mock=虚拟发送（默认）；aliyun / tencent=预留（待接入）
    public const PROVIDERS = [
        'mock'    => '虚拟发送（不联网，默认）',
        'aliyun'  => '阿里云短信（待接入）',
        'tencent' => '腾讯云短信（待接入）',
    ];

    public static function normalizePhone(string $phone): string
    {
        $p = preg_replace('/[^\d]/', '', $phone) ?? '';
        if (str_starts_with($p, '86') && strlen($p) === 13) {
            $p = substr($p, 2);
        }
        return $p;
    }

    /**
     * 发送一条短信。
     * @return array{ok:bool,status:string,driver:string,error:string}
     *         status: mock | sent | failed | skipped
     */
    public function send(string $phone, string $content, array $cfg = []): array
    {
        $provider = strtolower(trim((string)($cfg['provider'] ?? 'mock'))) ?: 'mock';
        $phone = self::normalizePhone($phone);

        if ($phone === '' || !preg_match('/^1[3-9]\d{9}$/', $phone)) {
            return ['ok' => false, 'status' => 'skipped', 'driver' => $provider, 'error' => '会员手机号缺失或格式不正确'];
        }

        if ($provider === 'mock') {
            // 虚拟驱动：不发起任何网络请求，仅返回成功，由 Notifier 写 mock 留痕
            return ['ok' => true, 'status' => 'mock', 'driver' => 'mock', 'error' => ''];
        }

        if (in_array($provider, ['aliyun', 'tencent'], true)) {
            // 预留扩展点：取得凭证后在此实现签名请求（阿里云 dysmsapi / 腾讯云 sms.tencentcloudapi）；当前不实际发送
            return ['ok' => false, 'status' => 'skipped', 'driver' => $provider, 'error' => '真实短信驱动尚未接入（当前仅支持 mock 虚拟发送），请先在后台选择「虚拟发送」或补充服务商驱动'];
        }

        return ['ok' => false, 'status' => 'failed', 'driver' => $provider, 'error' => '未知短信服务商：' . $provider];
    }
}
