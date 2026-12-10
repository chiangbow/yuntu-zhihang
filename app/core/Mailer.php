<?php
// 邮件发送抽象（#270 地基）：SMTP（fsockopen）优先，失败回退 PHP mail()；配置存 sys_setting（smtp_*）。
// 本地演示无 SMTP 配置时 configured()=false，send() 直接返回 false，不实际发信。
class Mailer
{
    private array $cfg;

    public function __construct()
    {
        $this->cfg = [
            'host'      => trim((string)Setting::get('smtp_host', '')),
            'port'      => (int)Setting::get('smtp_port', '465'),
            'user'      => trim((string)Setting::get('smtp_user', '')),
            'pass'      => (string)Setting::get('smtp_pass', ''),
            'from'      => trim((string)Setting::get('smtp_from', '')),
            'from_name' => trim((string)Setting::get('smtp_from_name', '')) ?: '本站',
            'secure'    => strtolower(trim((string)Setting::get('smtp_secure', 'ssl'))) ?: 'ssl', // ssl | tls | none
        ];
    }

    public function configured(): bool
    {
        return $this->cfg['host'] !== '' && $this->cfg['user'] !== '' && $this->cfg['from'] !== '';
    }

    // 后台「发送测试邮件」：返回 ['ok'=>bool,'msg'=>string]；不回退 PHP mail()，便于暴露 SMTP 真实错误
    public function testSend(string $to): array
    {
        $to = trim($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'msg' => '测试收件邮箱格式不正确'];
        }
        if (!$this->configured()) {
            return ['ok' => false, 'msg' => 'SMTP 尚未配置完整（需填写服务器、发信账号、发件邮箱）'];
        }
        try {
            $ok = $this->sendSmtp($to, '【本站】SMTP 测试邮件', '这是一封来自后台的 SMTP 测试邮件，收到即表示发信配置正确。', []);
            return $ok
                ? ['ok' => true, 'msg' => '测试邮件已发送，请查收（含垃圾邮件文件夹）']
                : ['ok' => false, 'msg' => '发送失败，请检查服务器、端口与授权码'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'msg' => 'SMTP 错误：' . $e->getMessage()];
        }
    }

    public function send(string $to, string $subject, string $body, array $opts = []): bool
    {
        $to = trim($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        if (!$this->configured()) {
            return false; // 本地未配置 SMTP，不实际发信
        }
        try {
            return $this->sendSmtp($to, $subject, $body, $opts);
        } catch (\Throwable $e) {
            return $this->fallbackMail($to, $subject, $body, $opts);
        }
    }

    private function buildHeaders(string $to, array $opts, bool $includeSubject): string
    {
        $h = [];
        $h[] = 'From: =?UTF-8?B?' . base64_encode($this->cfg['from_name']) . '?= <' . $this->cfg['from'] . '>';
        $h[] = 'To: <' . $to . '>';
        if ($includeSubject) {
            $h[] = 'Subject: =?UTF-8?B?' . base64_encode($opts['_subject'] ?? '') . '?=';
        }
        $h[] = 'MIME-Version: 1.0';
        $h[] = 'Content-Type: text/plain; charset=UTF-8';
        $h[] = 'Content-Transfer-Encoding: 8bit';
        if (!empty($opts['cc'])) {
            $h[] = 'Cc: ' . $opts['cc'];
        }
        return implode("\r\n", $h);
    }

    private function sendSmtp(string $to, string $subject, string $body, array $opts): bool
    {
        $c = $this->cfg;
        // 端口统一由 fsockopen 第二参数传入，URL 内不再拼端口，避免 ssl://host:port:port 被解析成非法地址
        $remote = ($c['secure'] === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'];
        $fp = @fsockopen($remote, $c['port'], $errno, $errstr, 10);
        if (!$fp) {
            $lastErr = error_get_last();
            $detail = trim((string)$errstr) !== '' ? $errstr : ((string)($lastErr['message'] ?? '未知连接错误'));
            throw new RuntimeException('SMTP 连接失败：' . $detail . ' (' . $errno . ')');
        }
        stream_set_timeout($fp, 10);

        $read = function () use ($fp): string {
            $s = '';
            while (($line = fgets($fp, 515)) !== false) {
                $s .= $line;
                if (strlen($line) >= 4 && $line[3] === ' ') {
                    break; // 最后一行响应码后为空格（多行中间行为 '-'）
                }
            }
            return $s;
        };
        $cmd = function (string $cmd) use ($fp, $read): string {
            fwrite($fp, $cmd . "\r\n");
            return $read();
        };
        $expect = function (string $resp, string $code) {
            if (strpos($resp, $code) !== 0) {
                throw new RuntimeException('SMTP 期望 ' . $code . '，实际：' . trim($resp));
            }
        };

        $expect($read(), '220');
        $expect($cmd('EHLO ' . (gethostname() ?: 'localhost')), '250');

        if ($c['secure'] === 'tls') {
            $expect($cmd('STARTTLS'), '220');
            if (!stream_socket_enable_crypto($fp, true, ['verify_peer' => false, 'verify_peer_name' => false])) {
                throw new RuntimeException('STARTTLS 协商失败');
            }
            $expect($cmd('EHLO ' . (gethostname() ?: 'localhost')), '250');
        }

        $expect($cmd('AUTH LOGIN'), '334');
        $r = $cmd(base64_encode($c['user']));
        if (strpos($r, '334') !== 0) {
            throw new RuntimeException('SMTP 用户名阶段失败：' . trim($r));
        }
        $expect($cmd(base64_encode($c['pass'])), '235');

        $expect($cmd('MAIL FROM:<' . $c['from'] . '>'), '250');
        $expect($cmd('RCPT TO:<' . $to . '>'), '250');
        $expect($cmd('DATA'), '354');

        $opts['_subject'] = $subject;
        $headers = $this->buildHeaders($to, $opts, true);
        $data = $headers . "\r\n\r\n" . $body;
        $data = preg_replace('/^\./m', '..', $data); // SMTP 点转义
        fwrite($fp, $data . "\r\n.\r\n");
        $expect($read(), '250');
        $cmd('QUIT');
        fclose($fp);
        return true;
    }

    private function fallbackMail(string $to, string $subject, string $body, array $opts): bool
    {
        $encSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $headers = $this->buildHeaders($to, $opts, false);
        return @mail($to, $encSubject, $body, $headers) !== false;
    }
}
