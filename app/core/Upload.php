<?php
// 后台上传唯一公开根目录：public/uploads/（订单合同 PDF 例外，存 web 根外 data/contracts 并经受控下载）。
// 后台上传入口 → 子目录对照（新增上传入口必须先在下方白名单登记，禁止任意子目录/路径穿越）：
//   线路封面/签证图/附加图集 -> tour；首页轮播 -> banner；导航弹层 -> navflyout；
//   站点 Logo -> logo；favicon -> favicon；微信/抖音/小红书/客服二维码 -> qrcode；
//   富文本插图 -> rich；会员头像 -> member；历史签证国旗 -> flags；
//   富文本/线路资料文档 -> doc；订单确认单凭证 -> vouchers。
const UPLOAD_IMAGE_SUBDIRS = ['tour','banner','navflyout','qrcode','favicon','logo','rich','member','flags'];
const UPLOAD_DOC_SUBDIRS   = ['doc','vouchers'];

// 子目录白名单校验：仅允许小写字母/数字/下划线且必须在白名单内，杜绝 ../、/、\ 等穿越与任意目录写入
function upload_safe_subdir(string $subdir, array $allowed): string
{
    $subdir = trim($subdir);
    if ($subdir === '' || !preg_match('/^[a-z0-9_]+$/', $subdir) || !in_array($subdir, $allowed, true)) {
        return '';
    }
    return $subdir;
}

// 后台图片上传助手：仅允许图片，重命名存储，返回相对站点路径；失败返回 null
function admin_upload_image(string $field, string $subdir = 'img'): ?string
{
    $subdir = upload_safe_subdir($subdir, UPLOAD_IMAGE_SUBDIRS);
    if ($subdir === '') {
        return null;
    }
    if (empty($_FILES[$field]['name']) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $err = $_FILES[$field]['error'];
    if ($err !== UPLOAD_ERR_OK) {
        return null;
    }
    $tmp = $_FILES[$field]['tmp_name'];
    if (!is_uploaded_file($tmp) && !file_exists($tmp)) {
        return null;
    }
    // 大小限制 5MB
    if ($_FILES[$field]['size'] > 5 * 1024 * 1024) {
        return null;
    }
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
    ];
    $finfo = new Finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp);
    if (!isset($allowed[$mime])) {
        return null;
    }
    $ext = $allowed[$mime];
    $dir = __DIR__ . '/../../public/uploads/' . $subdir;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $name = date('Ymd') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $dest = $dir . '/' . $name;
    if (is_uploaded_file($tmp)) {
        $ok = move_uploaded_file($tmp, $dest);
    } else {
        $ok = @rename($tmp, $dest);
    }
    if (!$ok) {
        return null;
    }
    return 'uploads/' . $subdir . '/' . $name;
}

// 后台多图上传助手：兼容 multiple 数组字段与单文件字段；逐张校验重命名，返回相对路径数组（不合格的单张跳过）
function admin_upload_images_multi(string $field, string $subdir = 'img'): array
{
    $subdir = upload_safe_subdir($subdir, UPLOAD_IMAGE_SUBDIRS);
    if ($subdir === '') {
        return [];
    }
    if (empty($_FILES[$field]) || !isset($_FILES[$field]['name'])) {
        return [];
    }
    $f = $_FILES[$field];
    // 单文件结构（name 为字符串）统一包成单元素数组
    if (!is_array($f['name'])) {
        $f = [
            'name'     => [$f['name']],
            'tmp_name' => [$f['tmp_name']],
            'error'    => [$f['error'] ?? UPLOAD_ERR_NO_FILE],
            'size'     => [$f['size'] ?? 0],
            'type'     => [$f['type'] ?? ''],
        ];
    }
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
    ];
    $dir = __DIR__ . '/../../public/uploads/' . $subdir;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $finfo = new Finfo(FILEINFO_MIME_TYPE);
    $out = [];
    $count = count($f['name']);
    for ($i = 0; $i < $count; $i++) {
        if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            continue;
        }
        $tmp = (string)($f['tmp_name'][$i] ?? '');
        if ($tmp === '' || (!is_uploaded_file($tmp) && !file_exists($tmp))) {
            continue;
        }
        if (($f['size'][$i] ?? 0) > 5 * 1024 * 1024) {
            continue;
        }
        $mime = $finfo->file($tmp);
        if (!isset($allowed[$mime])) {
            continue;
        }
        $ext = $allowed[$mime];
        $name = date('Ymd') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $dest = $dir . '/' . $name;
        $ok = is_uploaded_file($tmp) ? move_uploaded_file($tmp, $dest) : @rename($tmp, $dest);
        if ($ok) {
            $out[] = 'uploads/' . $subdir . '/' . $name;
        }
    }
    return $out;
}

// 后台文档上传助手：仅允许 Word/Excel/PDF 申请表类文档，重命名存储，返回 [path, fname]；失败返回 null
function admin_upload_doc(string $field, string $subdir = 'doc'): ?array
{
    $subdir = upload_safe_subdir($subdir, UPLOAD_DOC_SUBDIRS);
    if ($subdir === '') {
        return null;
    }
    if (empty($_FILES[$field]['name']) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $err = $_FILES[$field]['error'];
    if ($err !== UPLOAD_ERR_OK) {
        return null;
    }
    $tmp = $_FILES[$field]['tmp_name'];
    if (!is_uploaded_file($tmp) && !file_exists($tmp)) {
        return null;
    }
    // 大小限制 10MB
    if ($_FILES[$field]['size'] > 10 * 1024 * 1024) {
        return null;
    }
    $allowed = [
        'application/msword'                => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/pdf'                   => 'pdf',
        'application/vnd.ms-excel'          => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    ];
    $finfo = new Finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp);
    // 兜底：部分环境 MIME 识别为空，按扩展名放行
    $origName = (string)$_FILES[$field]['name'];
    $origExt = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $ext = $allowed[$mime] ?? (in_array($origExt, ['doc','docx','pdf','xls','xlsx'], true) ? $origExt : null);
    if (!$ext) {
        return null;
    }
    $dir = __DIR__ . '/../../public/uploads/' . $subdir;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $name = date('Ymd') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $dest = $dir . '/' . $name;
    if (is_uploaded_file($tmp)) {
        $ok = move_uploaded_file($tmp, $dest);
    } else {
        $ok = @rename($tmp, $dest);
    }
    if (!$ok) {
        return null;
    }
    return ['path' => 'uploads/' . $subdir . '/' . $name, 'fname' => $origName];
}

// ---- 替换型上传的旧文件清理（仅“修改型”入口在 DB 写成功后调用；追加型上传不调用）----

// 缓存全库文本列清单（同一请求内复用，避免每次替换都 PRAGMA）
function upload_text_columns(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = [];
    try {
        $pdo = DB::pdo();
        if (DB::isMysql()) {
            // MySQL：从 information_schema 枚举基表与文本列（表名/列名来自系统字典，可信）
            $tables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($tables as $t) {
                if ($t === 'image_usage_log') {
                    continue; // 版权/上传审计流水是历史快照，不作为文件仍被占用的依据
                }
                $cols = $pdo->query("SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($t))->fetchAll(PDO::FETCH_ASSOC);
                foreach ($cols as $c) {
                    $type = strtoupper((string)($c['DATA_TYPE'] ?? ''));
                    if ($type !== '' && !preg_match('/TEXT|CHAR|CLOB|VARCHAR|STRING/i', $type)) {
                        continue;
                    }
                    $cache[] = [$t, $c['COLUMN_NAME']];
                }
            }
            return $cache;
        }
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $t) {
            if ($t === 'image_usage_log') {
                continue; // 版权/上传审计流水是历史快照，不作为文件仍被占用的依据
            }
            foreach ($pdo->query("PRAGMA table_info(\"$t\")")->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $type = strtoupper((string)($c['type'] ?? ''));
                if ($type !== '' && !preg_match('/TEXT|CHAR|CLOB|VARCHAR|STRING/i', $type)) {
                    continue;
                }
                $cache[] = [$t, $c['name']];
            }
        }
    } catch (\Throwable $e) {
        $cache = [];
    }
    return $cache;
}

// 旧相对路径是否仍被任一业务文本列引用（富文本 HTML 内嵌也能命中）
function upload_path_still_referenced(string $rel): bool
{
    $pdo = DB::pdo();
    $needle = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $rel) . '%';
    $q = DB::isMysql() ? '`' : '"'; // 标识符引用符：MySQL 反引号，SQLite 双引号
    $escape = DB::isMysql() ? '' : " ESCAPE '\\'"; // MySQL 默认反斜杠转义；SQLite 需显式声明
    foreach (upload_text_columns() as [$t, $col]) {
        try {
            $st = $pdo->prepare("SELECT 1 FROM {$q}{$t}{$q} WHERE {$q}{$col}{$q} LIKE ?{$escape} LIMIT 1");
            $st->execute([$needle]);
            if ($st->fetchColumn()) {
                return true;
            }
        } catch (\Throwable $e) {
            // 列/表异常忽略，继续扫描其余列
        }
    }
    return false;
}

/**
 * 替换型上传成功、DB 已指向新文件后，安全删除旧物理文件。
 * 规则：
 *  - 仅处理 public/uploads/ 内的相对路径；http(s) 外链、纯文件名(内置素材)、绝对路径、../ 穿越一律跳过；
 *  - realpath 必须落在 public/uploads/ 内且文件存在；
 *  - 旧路径与新路径相同不删；
 *  - 全库业务文本列仍引用该路径（含富文本内嵌）则保留，防止共享图被误删；
 *  - 删除失败静默（不影响上传/保存主流程）。
 * 返回 true=已删除；false=跳过/保留/失败。
 */
function upload_safe_delete_old(?string $oldRel, string $newRel = ''): bool
{
    $oldRel = trim((string)$oldRel);
    if ($oldRel === '') {
        return false;
    }
    $oldRel = preg_replace('/[?#].*$/', '', $oldRel);
    $oldRel = ltrim($oldRel, '/');
    // 仅允许 uploads/ 前缀 + 安全字符（拒绝 ../、反斜杠、绝对路径、外链）
    if (!preg_match('#^uploads/[A-Za-z0-9_./-]+$#', $oldRel)) {
        return false;
    }
    $pubRoot = realpath(__DIR__ . '/../../public');
    $upRoot = $pubRoot !== false ? realpath($pubRoot . '/uploads') : false;
    if ($upRoot === false) {
        return false;
    }
    $real = realpath($pubRoot . '/' . $oldRel);
    // 必须严格落在 public/uploads/ 内（封死 uploads/../ 穿越到 public 根或站点外）
    if ($real === false || strpos($real, $upRoot . DIRECTORY_SEPARATOR) !== 0 || !is_file($real)) {
        return false;
    }
    $newNorm = ltrim((string)preg_replace('/[?#].*$/', '', (string)$newRel), '/');
    if ($newNorm !== '' && $oldRel === $newNorm) {
        return false;
    }
    if (upload_path_still_referenced($oldRel)) {
        return false; // 仍被其他业务记录引用，保留
    }
    return @unlink($real);
}
