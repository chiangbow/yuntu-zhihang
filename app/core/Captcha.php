<?php
// 后台登录图形验证码：本地 GD 离线生成，校验一次性，验证码存会话哈希
class Captcha
{
    const LENGTH = 4;
    const CHARS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // 去掉易混淆的 0/O/1/I/l

    private static function makeCode(): string
    {
        $code = '';
        $max = strlen(self::CHARS) - 1;
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::CHARS[random_int(0, $max)];
        }
        return $code;
    }

    // 生成并直接输出 PNG；刷新图片即重新生成。$sessionKey 用于前后台/不同业务场景隔离会话
    public static function generate(string $sessionKey = 'captcha'): void
    {
        if (!extension_loaded('gd')) {
            http_response_code(500);
            echo 'captcha unavailable';
            exit;
        }
        $code = self::makeCode();
        $_SESSION[$sessionKey] = hash('sha256', $code);

        $w = 160;
        $h = 50;
        $im = imagecreatetruecolor($w, $h);
        $bg = imagecolorallocate($im, 245, 248, 251);
        imagefill($im, 0, 0, $bg);

        // 干扰曲线
        for ($i = 0; $i < 5; $i++) {
            $c = imagecolorallocate($im, random_int(180, 220), random_int(180, 220), random_int(180, 220));
            imageline($im, random_int(0, $w), random_int(0, $h), random_int(0, $w), random_int(0, $h), $c);
        }
        // 噪点
        for ($i = 0; $i < 30; $i++) {
            $c = imagecolorallocate($im, random_int(150, 210), random_int(150, 210), random_int(150, 210));
            imagesetpixel($im, random_int(0, $w - 1), random_int(0, $h - 1), $c);
        }
        // 字符
        $font = 5;
        for ($i = 0; $i < self::LENGTH; $i++) {
            $color = imagecolorallocate($im, random_int(40, 90), random_int(60, 110), random_int(90, 140));
            $x = 18 + $i * 34;
            $y = random_int(10, 18);
            imagestring($im, $font, $x, $y, $code[$i], $color);
        }

        header('Content-Type: image/png');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        imagepng($im);
        imagedestroy($im);
        exit;
    }

    // 校验输入（不区分大小写）；一次性，校验后无论对错都销毁会话中的验证码
    public static function check(?string $input, string $sessionKey = 'captcha'): bool
    {
        $input = strtoupper(trim((string)$input));
        if ($input === '' || empty($_SESSION[$sessionKey])) {
            self::clear($sessionKey);
            return false;
        }
        $hash = $_SESSION[$sessionKey];
        self::clear($sessionKey);
        return hash_equals($hash, hash('sha256', $input));
    }

    private static function clear(string $sessionKey = 'captcha'): void
    {
        unset($_SESSION[$sessionKey]);
    }
}
