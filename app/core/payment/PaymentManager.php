<?php
// 支付网关工厂（#270 地基）：按名称取网关实例；mock 本地可用，alipay / wechat 需配置并接入
class PaymentManager
{
    // mock 模拟支付是否允许（fail-closed 三层判定）：
    // 1) 环境变量 PAY_ALLOW_MOCK=1/0 最高优先（生产可强制关闭）；
    // 2) APP_DEBUG=1 时允许（本地调试）；
    // 3) 读 app/config.php 的 payment.allow_mock；均未配置则 false。
    private static ?array $payConfig = null;

    private static function payConfig(): array
    {
        if (self::$payConfig === null) {
            // 用普通 require（非 _once）：bootstrap 已加载过 config，_once 会返回 true 而非配置数组
            self::$payConfig = require __DIR__ . '/../../config.php';
        }
        return is_array(self::$payConfig) ? self::$payConfig : [];
    }

    public static function mockAllowed(): bool
    {
        $env = strtolower(trim((string)getenv('PAY_ALLOW_MOCK')));
        if (in_array($env, ['1', 'true', 'on', 'yes'], true)) {
            return true;
        }
        if (in_array($env, ['0', 'false', 'off', 'no'], true)) {
            return false;
        }
        $debug = strtolower(trim((string)getenv('APP_DEBUG')));
        if ($debug === '1' || $debug === 'true') {
            return true;
        }
        return (bool)(self::payConfig()['payment']['allow_mock'] ?? false);
    }

    public static function gateway(string $name): PaymentGateway
    {
        $name = strtolower(trim($name));
        if ($name === 'mock' && !self::mockAllowed()) {
            throw new RuntimeException('模拟支付（mock）已在当前环境禁用；生产环境请使用持牌支付通道。');
        }
        $gateway = match ($name) {
            'mock'    => new MockGateway(),
            'alipay'  => new AlipayGateway(),
            'wechat'  => new WechatGateway(),
            default   => throw new RuntimeException('未知支付网关：' . $name),
        };
        if ($name !== 'mock' && !$gateway->isEnabled()) {
            throw new RuntimeException('支付网关「' . $name . '」未启用或未配置，本地演示请使用 mock 网关。');
        }
        return $gateway;
    }

    public static function available(): array
    {
        $list = ['alipay', 'wechat'];
        if (self::mockAllowed()) {
            array_unshift($list, 'mock');
        }
        return $list;
    }

    // 当前实际可用（已启用且配置完整）的网关名
    public static function enabled(): array
    {
        $out = [];
        foreach (self::available() as $name) {
            try {
                if (self::gateway($name)->isEnabled()) {
                    $out[] = $name;
                }
            } catch (\Throwable $e) {
                // 未启用 / 未配置的网关跳过
            }
        }
        return $out;
    }
}
