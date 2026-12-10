<?php
// 支付网关统一接口（#270 地基）：Mock 为本地实现，支付宝 / 微信为预留骨架
interface PaymentGateway
{
    public function getName(): string;

    public function isEnabled(): bool;

    // 生成支付参数（不写库；支付流水由 OrderPayment 模型落库）
    public function createPayment(array $order): array;

    // 解析异步通知 / 回调，返回统一结构 ['success','payment_no','trade_no','amount','raw']
    public function handleNotify(array $params): array;

    // 查询渠道支付状态
    public function queryPayment(string $tradeNo): array;
}
