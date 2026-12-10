<?php
// 支付宝网关预留骨架（#270）：本地演示不接真实渠道；配置位经 Setting 读取，真实签名 / 下单 / 验签后续实现
class AlipayGateway implements PaymentGateway
{
    private array $cfg;

    public function __construct()
    {
        $this->cfg = [
            'enabled'     => Setting::enabled('alipay_enabled'),
            'app_id'      => trim((string)Setting::get('alipay_app_id', '')),
            'private_key' => (string)Setting::get('alipay_private_key', ''),
            'public_key'  => (string)Setting::get('alipay_public_key', ''),
            'notify_url'  => trim((string)Setting::get('alipay_notify_url', '')),
            'return_url'  => trim((string)Setting::get('alipay_return_url', '')),
        ];
    }

    public function getName(): string
    {
        return 'alipay';
    }

    public function isEnabled(): bool
    {
        return $this->cfg['enabled'] && $this->cfg['app_id'] !== '' && $this->cfg['private_key'] !== '';
    }

    private function notReady(): void
    {
        throw new RuntimeException('支付宝网关尚未接入：当前仅提供骨架（未实现签名 / 下单 / 验签），本地演示请使用 mock 网关。');
    }

    public function createPayment(array $order): array
    {
        $this->notReady();
    }

    public function handleNotify(array $params): array
    {
        $this->notReady();
    }

    public function queryPayment(string $tradeNo): array
    {
        $this->notReady();
    }
}
