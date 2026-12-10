<?php
// 静态打包：把整页 HTML 中本站引用的 CSS / JS / 图片内联，产出可离线打开的单文件。
// 外链 http(s) 资源原样保留；找不到的本地资源保留原引用，不中断打包。
class StaticPack
{
    private static function publicDir(): string
    {
        return __DIR__ . '/../../public';
    }

    private static function mime(string $file): string
    {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $map = [
            'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon',
            'webp' => 'image/webp', 'bmp' => 'image/bmp',
        ];
        return $map[$ext] ?? 'application/octet-stream';
    }

    /**
     * 把站点资源路径解析到 public 下的绝对文件路径；外链返回空串。
     * 绝对路径 /images/x 直接定位；相对路径 ../images/x 按 CSS 所在 /css 目录解析。
     */
    private static function resolveFile(string $url): string
    {
        $url = trim($url, "\"' ");
        if ($url === '' || preg_match('#^https?://#i', $url)) return '';
        $path = (string)parse_url($url, PHP_URL_PATH);
        if ($path === '') return '';
        if ($path[0] === '/') return self::publicDir() . $path;
        return self::publicDir() . '/css/' . $path;
    }

    private static function dataUri(string $url): ?string
    {
        $abs = self::resolveFile($url);
        if ($abs === '' || !is_file($abs)) return null;
        $bin = file_get_contents($abs);
        if ($bin === false || $bin === '') return null;
        return 'data:' . self::mime($abs) . ';base64,' . base64_encode($bin);
    }

    public static function pack(string $html): string
    {
        // 1. 内联样式表，并改写 CSS 内 url()（含 ../images 相对路径）
        $html = preg_replace_callback(
            '#<link\b[^>]*rel="stylesheet"[^>]*href="(/[^"]+)"[^>]*>#i',
            function (array $m): string {
                $abs = self::publicDir() . parse_url($m[1], PHP_URL_PATH);
                if (!is_file($abs)) return $m[0];
                $css = (string)file_get_contents($abs);
                $css = self::rewriteUrls($css);
                return '<style>' . "\n" . $css . "\n</style>";
            },
            $html
        );

        // 2. 内联脚本
        $html = preg_replace_callback(
            '#<script\b[^>]*src="(/[^"]+)"[^>]*></script>#i',
            function (array $m): string {
                $abs = self::publicDir() . parse_url($m[1], PHP_URL_PATH);
                if (!is_file($abs)) return $m[0];
                $js = (string)file_get_contents($abs);
                $js = str_replace('</script>', '<\/script>', $js);
                return '<script>' . "\n" . $js . "\n</script>";
            },
            $html
        );

        // 3. <img> 本站图片转 base64（绝对 /images 与相对 images 均兼容）
        $html = preg_replace_callback(
            '#(<img\b[^>]*src=")([^"]+)("[^>]*>)#i',
            function (array $m): string {
                $uri = self::dataUri($m[2]);
                return $uri ? $m[1] . $uri . $m[3] : $m[0];
            },
            $html
        );

        // 4. 内联 style 属性 / 其余位置的 url(...) 转 base64
        $html = self::rewriteUrls($html);

        return $html;
    }

    /**
     * 把文本中 url(...) 引用的本站图片替换为 data URI。
     */
    private static function rewriteUrls(string $text): string
    {
        return preg_replace_callback(
            '#url\(\s*["\']?([^"\')]+)["\']?\s*\)#',
            function (array $u): string {
                $uri = self::dataUri($u[1]);
                return $uri ? 'url(' . $uri . ')' : $u[0];
            },
            $text
        );
    }
}
