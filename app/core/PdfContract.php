<?php
// 旅游服务合同 PDF 排版与下载（零依赖，基于 PdfSimple）。
// 数据来源：contract 表快照（已签署/草稿）；无合同记录时用内置模板生成“待签署预览”。
class PdfContract
{
    // 从合同模板快照中提取条款正文：去掉与 PDF 信息表重复的头部字段行
    protected static function extractClauses(string $content): string
    {
        $keep = [];
        foreach (explode("\n", $content) as $line) {
            // 模板首行标题（如“旅游服务合同（演示模板）”）直接去除
            if (preg_match('/^\s*旅游服务合同/u', $line)) {
                continue;
            }
            // 与 PDF 信息表重复的头部字段行（标签后须跟冒号，避免误删正文条款）
            if (preg_match('/^\s*(合同编号|订单号|会员|线路\s*\/\s*产品|出发日期|订单金额|三、签署人)\s*[:：]/u', $line)) {
                continue;
            }
            $keep[] = $line;
        }
        return trim(implode("\n", $keep));
    }

    public static function build(array $order, ?array $contract, array $site = []): PdfSimple
    {
        $pdf = new PdfSimple();
        $W = 595.28;
        $M = 48.0;
        $cw = $W - 2 * $M;
        $company = trim((string)($site['name'] ?? '')) !== '' ? trim((string)$site['name']) : '云途智航';
        $phone = trim((string)($site['phone1'] ?? ''));
        $addr = trim((string)($site['address'] ?? ''));
        $amount = (float)($order['total_amount'] ?? 0);
        if ($amount <= 0) {
            $amount = (float)($order['ordermoney'] ?? 0);
        }
        $signed = $contract && ($contract['status'] ?? '') === 'signed';

        // 抬头（绝对定位，仅首页顶部）
        $pdf->text(($W - $pdf->width($company, 11)) / 2, 806, $company, 11);
        $pdf->text(($W - $pdf->width('旅游服务合同', 20)) / 2, 784, '旅游服务合同', 20);
        $contractNo = (string)($contract['contract_no'] ?? '（签署后自动生成）');
        $status = $signed ? '已签署' : '待签署（预览）';
        $pdf->text($M, 766, '合同编号：' . $contractNo, 9.5);
        $pdf->text($W - $M - $pdf->width('状态：' . $status, 9.5), 766, '状态：' . $status, 9.5);
        $pdf->line($M, 758, $W - $M, 758, 0.8);
        $pdf->setY(746);

        if (!$signed) {
            $pdf->paragraph('【待签署预览版】本 PDF 仅供核对；会员在本站勾选确认并提交后，本合同即在本站生效，作为双方旅游服务履约的最终依据。', $M, $cw, 9.5, 15);
        }

        // 乙方信息
        $pdf->paragraph('乙方（旅行社）：' . $company
            . ($phone !== '' ? '　电话：' . $phone : '')
            . ($addr !== '' ? '　地址：' . $addr : ''), $M, $cw, 9.5, 14);

        // 订单 / 合同信息表
        $info = [
            '订单号' => (string)($order['ordernum'] ?? ''),
            '甲方（旅游者）' => trim((string)($order['xingming'] ?? '') . ' ' . (string)($order['member_name'] ?? '')),
            '联系电话' => (string)($order['shouji'] ?? ($order['dianhua'] ?? '')),
            '证件号码' => (string)($order['zhengjianhao'] ?? ''),
            '线路 / 产品' => (string)($order['ordername'] ?? ($order['tourtitle'] ?? '')),
            '出发日期' => (string)($order['depart_date'] ?? '') !== '' ? $order['depart_date'] : '以确认单为准',
            '订单金额' => '人民币 ¥' . number_format($amount, 2, '.', ''),
            '下单时间' => (string)($order['addtime'] ?? ''),
        ];
        if ($signed) {
            $info['签署人'] = (string)($contract['signed_name'] ?? '');
            $info['签署时间'] = (string)($contract['signed_at'] ?? '');
        }
        foreach ($info as $k => $v) {
            if (trim($v) !== '') {
                $pdf->paragraph($k . '：' . $v, $M, $cw, 10, 15.5);
            }
        }
        $pdf->gap(4);

        // 合同条款正文（优先合同快照；无则用内置模板渲染）
        $raw = (string)($contract['content'] ?? '');
        if (trim($raw) === '') {
            $raw = Contract::renderTemplate(Contract::DEFAULT_TEMPLATE, [
                'contract_no' => '（签署后自动生成）',
                'order_no' => (string)($order['ordernum'] ?? ''),
                'member_name' => (string)($order['xingming'] ?? ''),
                'tour_title' => (string)($order['ordername'] ?? ($order['tourtitle'] ?? '')),
                'depart_date' => (string)($order['depart_date'] ?? '') !== '' ? $order['depart_date'] : '以确认单为准',
                'amount' => number_format($amount, 2, '.', ''),
                'sign_name' => (string)($order['xingming'] ?? ''),
                'sign_date' => date('Y-m-d H:i:s'),
            ]);
        }
        $clauses = self::extractClauses($raw);
        if (trim($clauses) !== '') {
            $pdf->paragraph('合同条款', $M, $cw, 11, 18);
            $pdf->paragraph($clauses, $M, $cw, 10, 16.5);
        }

        // 签署 / 盖章区
        $pdf->gap(10);
        $pdf->paragraph('签署 / 盖章区', $M, $cw, 11.5, 18);
        $pdf->rule($M, $W - $M, 0.5, 12);
        $pdf->paragraph('甲方（旅游者）签字：________________________', $M, $cw, 10.5, 24);
        $pdf->paragraph('签署日期：________ 年 ____ 月 ____ 日', $M, $cw, 10.5, 24);
        $pdf->gap(8);
        $pdf->paragraph('乙方（旅行社）盖章：________________________', $M, $cw, 10.5, 24);
        $pdf->paragraph('经办人：________________　日期：________ 年 ____ 月 ____ 日', $M, $cw, 10.5, 24);
        $pdf->gap(10);
        $pdf->paragraph('说明：本合同 PDF 由本站电子合同系统生成，电子签署记录（签署人、时间、IP）以系统数据库为准；打印件经双方签字/盖章后与电子合同具有同等效力。', $M, $cw, 8.5, 14);

        return $pdf;
    }

    public static function download(array $order, ?array $contract, array $site = []): void
    {
        $pdf = self::build($order, $contract, $site);
        $no = preg_replace('/[^\w\-]/u', '_', (string)($order['ordernum'] ?? ('order' . ($order['id'] ?? 0))));
        $pdf->output('旅游服务合同_' . $no . '.pdf', true);
    }
}
