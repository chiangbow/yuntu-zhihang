<?php
// 订单财务对账 CSV 构建层：订单明细 / 收付款流水 / 对账汇总。
// 仅负责把 Order 模型取数结果渲染为带 UTF-8 BOM 的 CSV 字符串；HTTP 响应头与导出审计由后台入口处理。
class OrderExport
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

    private static function fileNames(string $asciiPrefix, string $utf8Prefix): array
    {
        $stamp = date('Ymd_His');
        return [
            'ascii' => $asciiPrefix . '_' . $stamp . '.csv',
            'utf8'  => $utf8Prefix . '_' . $stamp . '.csv',
        ];
    }

    // 订单明细（每单一行，27 列）
    public static function orders(array $filter): array
    {
        $rows = Order::adminExportRows($filter, 10000);
        $statusMeta = Order::statusMeta();
        $typeMap = ['line' => '旅游线路', 'visa' => '签证'];
        $payMap = ['unpaid' => '未支付', 'paid' => '已支付', 'partial' => '部分支付', 'refunded' => '已退款', 'refunding' => '退款中'];

        $header = ['订单ID','订单号','下单时间','订单状态','支付状态','订单类型','线路/产品','出发日期','会员账号','会员姓名','联系人','联系电话','手机号码','成人数','儿童数','房间数','订单总额(元)','附加/改价(元)','已付金额(元)','退款金额(元)','最近支付方式','最近支付流水号','最近支付时间','支付笔数','退款笔数','退款时间','订单备注'];
        $data = [];
        foreach ($rows as $o) {
            $pay = $o['last_payment'] ?? null;
            $total = ($o['total_amount'] !== '' && $o['total_amount'] !== null) ? $o['total_amount'] : ($o['ordermoney'] ?? '0.00');
            $data[] = [
                $o['id'],
                $o['ordernum'],
                $o['addtime'],
                $statusMeta[$o['orderstatus']]['label'] ?? $o['orderstatus'],
                $payMap[$o['pay_status'] ?? ''] ?? ($o['pay_status'] ?? ''),
                $typeMap[$o['ordertype'] ?? ''] ?? ($o['ordertype'] ?? ''),
                $o['tourtitle'] ?? '',
                $o['depart_date'] ?? '',
                $o['member_user'] ?? '',
                $o['member_name'] ?? '',
                $o['xingming'] ?? '',
                $o['dianhua'] ?? '',
                $o['shouji'] ?? '',
                $o['adult_count'] ?? '',
                $o['child_count'] ?? '',
                $o['room_count'] ?? '',
                $total,
                $o['extra_fee'] ?? '',
                $o['paid_amount'] ?? '',
                $o['refund_amount'] ?? '',
                $pay['pay_method'] ?? '',
                $pay['trade_no'] ?? '',
                $pay['paid_at'] ?? '',
                $o['pay_count'] ?? 0,
                $o['refund_count'] ?? 0,
                $o['refund_at'] ?? '',
                $o['remark'] ?? '',
            ];
        }
        $names = self::fileNames('order_orders', '订单明细导出');
        return ['csv' => self::toCsv($header, $data), 'count' => count($rows), 'ascii' => $names['ascii'], 'utf8' => $names['utf8']];
    }

    // 收付款流水明细（每笔支付/退款一行，20 列）
    public static function payments(array $filter): array
    {
        $rows = Order::adminExportPayments($filter, 50000);
        $statusMeta = Order::statusMeta();
        $kindMap = ['pay' => '收款', 'refund' => '退款'];
        $statusMap = ['success' => '成功', 'pending' => '待处理', 'failed' => '失败'];

        $header = ['流水ID','订单号','订单状态','线路/产品','会员账号','会员姓名','联系人','手机号码','流水类型','流水号','网关','支付方式','金额(元)','带符号金额(元)','币种','状态','第三方流水号','发生时间','操作人','创建时间'];
        $data = [];
        foreach ($rows as $p) {
            $kind = (string)($p['kind'] ?? 'pay');
            $amt = (float)($p['amount'] ?? 0);
            $signed = $kind === 'refund' ? -$amt : $amt;
            $data[] = [
                $p['id'],
                $p['ordernum'] ?? '',
                $statusMeta[$p['orderstatus'] ?? '']['label'] ?? ($p['orderstatus'] ?? ''),
                $p['tourtitle'] ?? '',
                $p['member_user'] ?? '',
                $p['member_name'] ?? '',
                $p['xingming'] ?? '',
                $p['shouji'] ?? '',
                $kindMap[$kind] ?? $kind,
                $p['payment_no'] ?? '',
                $p['gateway'] ?? '',
                $p['pay_method'] ?? '',
                number_format($amt, 2, '.', ''),
                number_format($signed, 2, '.', ''),
                $p['currency'] ?? 'CNY',
                $statusMap[$p['status'] ?? ''] ?? ($p['status'] ?? ''),
                $p['trade_no'] ?? '',
                $p['paid_at'] ?? '',
                $p['operator'] ?? '',
                $p['created_at'] ?? '',
            ];
        }
        $names = self::fileNames('order_payments', '收付款流水导出');
        return ['csv' => self::toCsv($header, $data), 'count' => count($rows), 'ascii' => $names['ascii'], 'utf8' => $names['utf8']];
    }

    // 对账汇总（单文件多区块：合计 + 按日 + 按月 + 按线路）
    public static function summary(array $filter): array
    {
        $s = Order::adminExportSummary($filter);
        $t = $s['total'];
        $rows = [];
        $rows[] = ['订单对账汇总（按当前筛选条件）'];
        $rows[] = ['导出时间', date('Y-m-d H:i:s'), '订单数', $s['count']];
        $rows[] = [];

        $rows[] = ['一、合计'];
        $rows[] = ['订单数', '应收金额(元)', '成功收款(元)', '成功退款(元)', '净收(元)'];
        $rows[] = [$t['orders'], $t['receivable'], $t['paid'], $t['refund'], $t['net']];
        $rows[] = [];

        $rows[] = ['二、按下单日期'];
        $rows[] = ['日期', '订单数', '应收金额(元)', '成功收款(元)', '成功退款(元)', '净收(元)'];
        foreach ($s['by_day'] as $b) {
            $rows[] = [$b['key'], $b['orders'], $b['receivable'], $b['paid'], $b['refund'], $b['net']];
        }
        $rows[] = [];

        $rows[] = ['三、按月份'];
        $rows[] = ['月份', '订单数', '应收金额(元)', '成功收款(元)', '成功退款(元)', '净收(元)'];
        foreach ($s['by_month'] as $b) {
            $rows[] = [$b['key'], $b['orders'], $b['receivable'], $b['paid'], $b['refund'], $b['net']];
        }
        $rows[] = [];

        $rows[] = ['四、按线路/产品'];
        $rows[] = ['线路/产品', '订单数', '应收金额(元)', '成功收款(元)', '成功退款(元)', '净收(元)'];
        foreach ($s['by_tour'] as $b) {
            $rows[] = [$b['key'], $b['orders'], $b['receivable'], $b['paid'], $b['refund'], $b['net']];
        }

        $names = self::fileNames('order_summary', '对账汇总导出');
        return ['csv' => self::toCsv([], $rows), 'count' => $s['count'], 'ascii' => $names['ascii'], 'utf8' => $names['utf8']];
    }
}
