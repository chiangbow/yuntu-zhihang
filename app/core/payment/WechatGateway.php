<?php
// 微信支付网关预留骨架（#270）：本地演示不接真实渠道；配置位经 Setting 读取，真实签名 / 下单 / 验签后续实现
class WechatGateway implements PaymentGateway
{
    private array $cfg;

    public function __construct()
    {
        $this->cfg = [
            'enabled'    => Setting::enabled('wechat_enabled'),
            'app_id'     => trim((string)Setting::get('wechat_app_id', '')),
            'mch_id'     => trim((string)Setting::get('wechat_mch_id', '')),
            'api_key'    => (string)Setting::get('wechat_api_key', ''),
            'notify_url' => trim((string)Setting::get('wechat_notify_url', '')),
        ];
    }

    public function getName(): string
    {
        return 'wechat';
    }

    public function isEnabled(): bool
    {
        return $this->cfg['enabled'] && $this->cfg['app_id'] !== '' && $this->cfg['mch_id'] !== '' && $this->cfg['api_key'] !== '';
    }

    private function notReady(): void
    {
        throw new RuntimeException('微信支付网关尚未接入：当前仅提供骨架（未实现签名 / 下单 / 验签），本地演示请使用 mock 网关。');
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
