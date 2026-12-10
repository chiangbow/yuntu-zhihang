<?php
// 图片使用流水 CSV 构建层：一条记录 = 一张图在本站一个位置的一次使用；UTF-8 BOM、中文表头、每处使用一行。
// 仅负责把 ImageUsageLog 取数结果渲染为 CSV 字符串；HTTP 响应头与导出审计由后台入口处理。
class ImageUsageExport
{
    // 防 CSV 公式注入：= + @ 开头，或 - 开头且非纯数字的单元格前置单引号（Excel 按文本处理）
    public static function cell($v): string
    {
        $s = (string)$v;
        if ($s === '') { return ''; }
        $isFormula = preg_match('/^[=+@]/', $s) === 1;
        $isNegText = $s[0] === '-' && preg_match('/^-?\d+(\.\d+)?$/', $s) !== 1;
        return ($isFormula || $isNegText) ? "'" . $s : $s;
    }

    private static function toCsv(array $header, array $rows): string
    {
        $fp = fopen('php://temp', 'w+');
        fwrite($fp, "\xEF\xBB\xBF"); // UTF-8 BOM，Excel 识别中文
        if ($header) {
            fputcsv($fp, array_map([self::class, 'cell'], $header), ',', '"', '\\');
        }
        foreach ($rows as $r) {
            if (empty($r)) {
                fwrite($fp, "\n");
                continue;
            }
            fputcsv($fp, array_map([self::class, 'cell'], $r), ',', '"', '\\');
        }
        rewind($fp);
        $csv = (string)stream_get_contents($fp);
        fclose($fp);
        return $csv;
    }

    // 按当前筛选导出；返回 csv 字符串 / 行数 / ascii 与 utf8 文件名
    public static function build(array $filter): array
    {
        $rows = ImageUsageLog::adminExportRows($filter, 50000);

        $header = [
            '记录ID', '入库时间', '最后更新时间', '来源类型', 'Pixabay图片ID', '作者', '作者ID', '原始页面URL', '原图URL', '图片标签', '许可类型',
            '本地相对路径', '文件名', '所在目录', '本站访问URL', '文件大小(字节)', 'MIME类型', '文件SHA256', '是否复用已有文件(0否1是)', '复用来源记录ID', '首次下载时间', '下载IP',
            '用途类型', '位置说明', '关联对象类型', '关联对象ID', '关联对象名称', '前台访问链接', '后台编辑链接', '本次使用时间', '当前是否在用(1是0否)',
            '操作人账号', '操作人姓名', '触发来源', '状态', '备注',
        ];

        $data = [];
        foreach ($rows as $r) {
            $data[] = [
                $r['id'],
                $r['created_at'],
                $r['updated_at'],
                ImageUsageLog::SOURCE_TYPES[$r['source_type']] ?? (string)$r['source_type'],
                $r['pixabay_id'],
                $r['author'],
                $r['author_id'],
                $r['page_url'],
                $r['image_url'],
                $r['tags'],
                $r['license'],
                $r['local_path'],
                $r['file_name'],
                $r['file_dir'],
                $r['local_url'],
                $r['file_size'],
                $r['mime_type'],
                $r['file_hash'],
                (int)$r['file_reused'],
                $r['source_usage_id'],
                $r['downloaded_at'],
                $r['download_ip'],
                ImageUsageLog::USAGE_TYPES[$r['usage_type']] ?? (string)$r['usage_type'],
                $r['position_desc'],
                $r['target_type'],
                $r['target_id'],
                $r['target_title'],
                $r['target_url'],
                $r['admin_edit_url'],
                $r['used_at'],
                (int)$r['is_active'],
                $r['admin_code'],
                $r['admin_name'],
                $r['trigger_source'],
                ImageUsageLog::STATUS[$r['status']] ?? (string)$r['status'],
                $r['remark'],
            ];
        }

        $stamp = date('Ymd_His');
        return [
            'csv'   => self::toCsv($header, $data),
            'count' => count($rows),
            'ascii' => 'image_usage_' . $stamp . '.csv',
            'utf8'  => '图片使用流水导出_' . $stamp . '.csv',
        ];
    }
}
