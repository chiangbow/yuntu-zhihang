<?php
// 后台管理日志 CSV 导出层（UTF-8 BOM，Excel 直接打开不乱码；防公式注入）。
// 仅由后台 ?a=admin_log&export=1 调用，权限在入口 Auth::can('admin_log') 校验。
class AdminActionExport
{
    // 防 CSV 公式注入：以 = + - @ Tab CR 开头的单元格前加单引号
    private static function cell($v): string
    {
        $s = (string)$v;
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $s;
        }
        return $s;
    }

    public static function build(array $filter): array
    {
        $rows = AdminActionLog::adminExportRows($filter);

        $head = [
            '记录ID', '时间', '操作人ID', '账号', '姓名', '角色', '应急超管',
            '请求方式', '动作标识', '动作名称', '模块', '对象类型', '对象ID',
            '操作摘要', '参数摘要(JSON)', '结果', 'IP', 'User-Agent',
        ];

        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM
        fputcsv($out, $head, ',', '"', '\\');

        foreach ($rows as $r) {
            $action = (string)($r['action'] ?? '');
            $actionName = AdminActionLog::ACTION_MAP[$action][1] ?? $action;
            $resultName = AdminActionLog::RESULT_MAP[(string)($r['result'] ?? '')] ?? ($r['result'] ?? '');
            fputcsv($out, [
                self::cell($r['id'] ?? ''),
                self::cell($r['created_at'] ?? ''),
                self::cell($r['admin_id'] ?? ''),
                self::cell($r['admin_code'] ?? ''),
                self::cell($r['admin_name'] ?? ''),
                self::cell($r['admin_role'] ?? ''),
                self::cell(((int)($r['is_emergency'] ?? 0) === 1) ? '是' : '否'),
                self::cell($r['method'] ?? ''),
                self::cell($action),
                self::cell($actionName),
                self::cell($r['module'] ?? ''),
                self::cell($r['target_type'] ?? ''),
                self::cell($r['target_id'] ?? ''),
                self::cell($r['summary'] ?? ''),
                self::cell($r['params_json'] ?? ''),
                self::cell($resultName),
                self::cell($r['ip'] ?? ''),
                self::cell($r['user_agent'] ?? ''),
            ], ',', '"', '\\');
        }

        rewind($out);
        $csv = (string)stream_get_contents($out);
        fclose($out);

        $stamp = date('Ymd_His');
        return [
            'csv'   => $csv,
            'count' => count($rows),
            'ascii' => 'admin_action_log_' . $stamp . '.csv',
            'utf8'  => '后台管理日志_' . $stamp . '.csv',
        ];
    }
}
