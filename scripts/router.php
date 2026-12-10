<?php
// PHP 内置服务器路由：存在的静态资源直接交由服务器返回，其余交给前端控制器 index.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path = urldecode($path);
$file = __DIR__ . '/../public' . $path;

// 安全：本机 php -S 开发服务器不读取 public/.htaccess，这里补齐敏感路径直访拦截（与 .htaccess 规则对齐）。
// 仅拦截 HTTP 直访；PHP 内部 file_get_contents 读取应急钥匙/配置不受影响。
$denyPatterns = [
    '#^/\.emergency(/|$)#',                 // 应急钥匙隐藏目录
    '#^/(app|data|scripts|database)(/|$)#', // 源码/数据库/备份/脚本目录（web 根外本就不可达，双保险）
    '#(^|/)\.git(/|$)#',
    '#(^|/)\.env$#',
    '#(^|/)\.htaccess$#',
    '#\.(db|sqlite|sqlite3|sql|md|log|ini|env|bak|old|orig|swp|swo|zip|tar|gz|rar|7z|pem|key|p12|crt)([._-].*)?$#i',
];
foreach ($denyPatterns as $deny) {
    if (preg_match($deny, $path)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('403 Forbidden');
    }
}

if ($path !== '/' && file_exists($file)) {
    if (is_dir($file)) {
        // 目录地址：自动解析目录下的 index.php（等价 Apache DirectoryIndex）
        $idx = rtrim($file, '/\\') . '/index.php';
        if (file_exists($idx)) { require $idx; return true; }
    } else {
        return false;
    }
}

require __DIR__ . '/../public/index.php';
