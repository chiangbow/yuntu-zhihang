<?php
// 本地模拟支付网关：不接真实渠道；createPayment 返回模拟支付参数，handleNotify 模拟成功
class MockGateway implements PaymentGateway
{
    public function getName(): string
    {
        return 'mock';
    }

    public function isEnabled(): bool
    {
        return true; // 本地演示始终可用
    }

    public function createPayment(array $order): array
    {
        $paymentNo = trim((string)($order['payment_no'] ?? ''));
        if ($paymentNo === '') {
            $paymentNo = 'P' . date('ymdHis') . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        }
        $amount = number_format((float)($order['amount'] ?? 0), 2, '.', '');
        return [
            'gateway'     => 'mock',
            'payment_no'  => $paymentNo,
            'trade_no'    => 'MOCK' . date('YmdHis') . random_int(1000, 9999),
            'amount'      => $amount,
            'pay_url'     => '/pay/mock?payment_no=' . urlencode($paymentNo),
            'pay_params'  => [
                'payment_no' => $paymentNo,
                'order_no'   => (string)($order['order_no'] ?? ''),
                'amount'     => $amount,
                'mock'       => 1,
            ],
            'raw'         => 'mock createPayment',
        ];
    }

    public function handleNotify(array $params): array
    {
        // 模拟回调：带 payment_no 即视为支付成功（真实网关必须验签）
        $paymentNo = trim((string)($params['payment_no'] ?? ''));
        if ($paymentNo === '') {
            return ['success' => false, 'payment_no' => '', 'trade_no' => '', 'amount' => '0.00', 'raw' => 'missing payment_no'];
        }
        $tradeNo = trim((string)($params['trade_no'] ?? ''));
        if ($tradeNo === '') {
            // 模拟网关在未显式传入渠道单号时自动生成（真实网关回调必带 trade_no）
            $tradeNo = 'MOCK' . date('YmdHis') . random_int(1000, 9999);
        }
        return [
            'success'    => true,
            'payment_no' => $paymentNo,
            'trade_no'   => $tradeNo,
            'amount'     => number_format((float)($params['amount'] ?? 0), 2, '.', ''),
            'raw'        => 'mock notify success',
        ];
    }

    public function queryPayment(string $tradeNo): array
    {
        return ['status' => 'success', 'trade_no' => $tradeNo, 'raw' => 'mock query'];
    }
}
