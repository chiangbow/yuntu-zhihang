<?php
// 订单事件通知分发：站内信（OrderMessage）之外，按后台开关向会员发送邮件 / 短信。
// 设计原则：
//  - 开关默认关闭（付费 / 外部依赖通道）；关闭时静默跳过，不调用驱动、不写记录。
//  - 任何通道异常都被捕获并留痕，绝不影响订单状态机与 OrderMessage::add。
//  - 邮件复用现有 Mailer（SMTP）；开关开但 SMTP 未配置时记 mock（虚拟，不联网、不实际外发）。
//  - 短信走 SmsSender，默认 mock 虚拟驱动；真实服务商未接入时明确记 skipped。
class Notifier
{
    // 由 OrderMessage::add() 在写入站内信后调用；$msg 为新消息行（id/order_id/member_id/type/title/content）
    public static function dispatchForMessage(array $msg): void
    {
        try {
            $memberId = (int)($msg['member_id'] ?? 0);
            if ($memberId <= 0) {
                return;
            }
            $member = Member::findById($memberId);
            if (!$member) {
                return;
            }
            $event = (string)($msg['type'] ?? 'system');
            $orderId = (int)($msg['order_id'] ?? 0);
            $title = (string)($msg['title'] ?? '订单通知');
            $content = (string)($msg['content'] ?? '');

            self::sendEmail($member, $orderId, $event, $title, $content);
            self::sendSms($member, $orderId, $event, $title, $content);
        } catch (\Throwable $e) {
            // 通知失败不得影响主业务；尽量留痕，留痕本身再失败也静默
            try {
                NotifyLog::add([
                    'member_id' => (int)($msg['member_id'] ?? 0),
                    'order_id'  => (int)($msg['order_id'] ?? 0),
                    'channel'   => 'system',
                    'event_type'=> (string)($msg['type'] ?? ''),
                    'status'    => 'failed',
                    'driver'    => 'notifier',
                    'error'     => '分发异常：' . $e->getMessage(),
                ]);
            } catch (\Throwable $ignore) {
            }
        }
    }

    private static function sendEmail(array $member, int $orderId, string $event, string $title, string $content): void
    {
        if (!Setting::enabled('notify_email_enabled')) {
            return; // 邮件通知总开关关闭：静默跳过
        }

        $email = trim((string)($member['youxiang'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            NotifyLog::add([
                'member_id' => (int)$member['id'], 'order_id' => $orderId, 'channel' => 'email',
                'event_type' => $event, 'target' => $email, 'title' => $title, 'content' => $content,
                'status' => 'skipped', 'driver' => 'smtp', 'error' => '会员未绑定有效邮箱',
            ]);
            return;
        }

        $siteName = (string)(Setting::get('site_name', '') ?: '本站');
        $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        $orderLink = $orderId > 0 ? 'http://' . $host . '/order?act=detail&id=' . $orderId : '';
        $body = "尊敬的会员您好：\n\n"
            . $title . "\n\n"
            . $content . "\n\n"
            . ($orderLink !== '' ? "您可登录会员中心查看订单详情：{$orderLink}\n" : '')
            . "\n本邮件为订单状态通知，请勿直接回复。\n"
            . $siteName;

        $mailer = new Mailer();
        if (!$mailer->configured()) {
            // 开关已开但 SMTP 未配置：虚拟留痕，不联网、不实际发送
            NotifyLog::add([
                'member_id' => (int)$member['id'], 'order_id' => $orderId, 'channel' => 'email',
                'event_type' => $event, 'target' => $email, 'title' => $title, 'content' => $content,
                'status' => 'mock', 'driver' => 'smtp', 'error' => 'SMTP 未配置，虚拟发送（未实际外发）',
            ]);
            return;
        }

        try {
            $ok = $mailer->send($email, '【' . $siteName . '】' . $title, $body);
            NotifyLog::add([
                'member_id' => (int)$member['id'], 'order_id' => $orderId, 'channel' => 'email',
                'event_type' => $event, 'target' => $email, 'title' => $title, 'content' => $content,
                'status' => $ok ? 'sent' : 'failed', 'driver' => 'smtp',
                'error' => $ok ? '' : 'SMTP 发送返回失败（请检查配置与授权码）',
            ]);
        } catch (\Throwable $e) {
            NotifyLog::add([
                'member_id' => (int)$member['id'], 'order_id' => $orderId, 'channel' => 'email',
                'event_type' => $event, 'target' => $email, 'title' => $title, 'content' => $content,
                'status' => 'failed', 'driver' => 'smtp', 'error' => $e->getMessage(),
            ]);
        }
    }

    private static function sendSms(array $member, int $orderId, string $event, string $title, string $content): void
    {
        if (!Setting::enabled('notify_sms_enabled')) {
            return; // 短信通知总开关关闭（付费通道，默认关）：静默跳过
        }

        $phone = trim((string)($member['shouji'] ?? ''));
        if ($phone === '') {
            $phone = trim((string)($member['dianhua'] ?? ''));
        }

        $sign = trim((string)Setting::get('sms_sign', ''));
        $signPrefix = $sign !== '' ? '【' . $sign . '】' : '【云途智航】';
        // 短信正文按常见长度截断（mock 不实际计费，仍按真实短信习惯控制长度）
        $smsBody = $signPrefix . $title . '：' . $content;
        if (mb_strlen($smsBody, 'UTF-8') > 180) {
            $smsBody = mb_substr($smsBody, 0, 177, 'UTF-8') . '...';
        }

        $cfg = [
            'provider'       => (string)Setting::get('sms_provider', 'mock'),
            'access_key'     => (string)Setting::get('sms_access_key', ''),
            'secret'         => (string)Setting::get('sms_secret', ''),
            'sign'           => $sign,
            'template_code'  => (string)Setting::get('sms_template_code', ''),
        ];
        $res = (new SmsSender())->send($phone, $smsBody, $cfg);

        NotifyLog::add([
            'member_id' => (int)$member['id'], 'order_id' => $orderId, 'channel' => 'sms',
            'event_type' => $event, 'target' => SmsSender::normalizePhone($phone),
            'title' => $title, 'content' => $smsBody,
            'status' => $res['status'] ?? 'failed', 'driver' => $res['driver'] ?? $cfg['provider'],
            'error' => $res['error'] ?? '',
        ]);
    }
}
