<?php
// 极简 PDF 生成器（零依赖）：PDF-1.4 + 中文 STSong-Light(UniGB-UCS2-H) + 半角 Helvetica。
// 说明：中文字体不嵌入文件，依赖阅读器（Chrome/Edge/WPS/Adobe）内置或映射的 Adobe-GB1 字体；
// ASCII 数字/字母使用标准 Helvetica（阅读器内置）。适用于合同/确认单等固定版式文本。
class PdfSimple
{
    protected array $pages = [];
    protected int $pageIdx = -1;
    protected float $pageW = 595.28; // A4 宽 pt
    protected float $pageH = 841.89; // A4 高 pt
    protected float $margin = 48.0;
    protected float $y;
    protected float $fontSize = 10.5;
    protected float $leading = 17.0;

    protected int $fontObjId = 3;     // F1 中文 Type0
    protected int $cidFontObjId = 4;  // CIDFont
    protected int $fontDescObjId = 5; // FontDescriptor
    protected int $helvObjId = 6;     // F2 Helvetica

    public function __construct()
    {
        $this->newPage();
    }

    public function newPage(): void
    {
        $this->pages[] = '';
        $this->pageIdx = count($this->pages) - 1;
        $this->y = $this->pageH - $this->margin;
    }

    // UTF-8 文本 -> PDF 十六进制字符串（UCS-2BE，用于 F1 中文）
    protected function hex(string $s): string
    {
        return '<' . bin2hex(mb_convert_encoding($s, 'UTF-16BE', 'UTF-8')) . '>';
    }

    // PDF 字面字符串转义（用于 F2 Helvetica / ASCII）
    protected function literal(string $s): string
    {
        return '(' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s) . ')';
    }

    // 估算文本宽度（pt）：ASCII 约 0.52em，中文/全角约 1em
    public function width(string $s, float $size): float
    {
        $w = 0.0;
        foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
            $w += (ord($ch) < 128) ? $size * 0.52 : $size;
        }
        return $w;
    }

    // 写一行：ASCII 段用 F2(Helvetica)，非 ASCII 段用 F1(STSong)，按 x 累加
    public function text(float $x, float $y, string $s, ?float $size = null): void
    {
        $size = $size ?? $this->fontSize;
        $cx = $x;
        $segments = preg_split('/([\x00-\x7F]+)/u', $s, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        foreach ($segments as $seg) {
            if ($seg === '') {
                continue;
            }
            $isAscii = preg_match('/^[\x00-\x7F]+$/u', $seg) === 1;
            if ($isAscii) {
                $this->pages[$this->pageIdx] .= "BT /F2 {$size} Tf {$cx} {$y} Td " . $this->literal($seg) . " Tj ET\n";
            } else {
                $this->pages[$this->pageIdx] .= "BT /F1 {$size} Tf {$cx} {$y} Td " . $this->hex($seg) . " Tj ET\n";
            }
            $cx += $this->width($seg, $size);
        }
    }

    // 按最大宽度折行（尊重 \n），返回行数组
    public function wrap(string $s, float $size, float $maxWidth): array
    {
        $lines = [];
        foreach (explode("\n", $s) as $para) {
            $cur = '';
            $cw = 0.0;
            foreach (preg_split('//u', $para, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
                $cwCh = (ord($ch) < 128) ? $size * 0.52 : $size;
                if ($cur !== '' && $cw + $cwCh > $maxWidth) {
                    $lines[] = $cur;
                    $cur = $ch;
                    $cw = $cwCh;
                } else {
                    $cur .= $ch;
                    $cw += $cwCh;
                }
            }
            $lines[] = $cur;
        }
        return $lines;
    }

    // 段落：从当前游标向下写，自动分页；返回结束 y
    public function paragraph(string $s, float $x, float $maxWidth, float $size = 10.5, float $leading = 17.0, string $align = 'left'): float
    {
        $lines = $this->wrap($s, $size, $maxWidth);
        foreach ($lines as $ln) {
            if ($this->y < $this->margin + $leading) {
                $this->newPage();
            }
            $lx = $x;
            if ($align === 'center') {
                $lx = $x + ($maxWidth - $this->width($ln, $size)) / 2;
            }
            $this->text($lx, $this->y, $ln, $size);
            $this->y -= $leading;
        }
        return $this->y;
    }

    public function gap(float $h): void
    {
        $this->y -= $h;
    }

    public function getY(): float
    {
        return $this->y;
    }

    public function setY(float $y): void
    {
        $this->y = $y;
    }

    // 在当前游标位置画水平分隔线并下移；空间不足自动换页
    public function rule(float $x1, float $x2, float $w = 0.5, float $gapAfter = 8.0): void
    {
        if ($this->y < $this->margin + 24) {
            $this->newPage();
        }
        $this->line($x1, $this->y, $x2, $this->y, $w);
        $this->y -= $gapAfter;
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $w = 0.5): void
    {
        $this->pages[$this->pageIdx] .= "{$w} w {$x1} {$y1} m {$x2} {$y2} l S\n";
    }

    public function rect(float $x, float $y, float $w, float $h): void
    {
        $this->pages[$this->pageIdx] .= "{$x} {$y} {$w} {$h} re S\n";
    }

    protected function footer(int $pageNo, int $total): void
    {
        $label = "第 {$pageNo} 页 / 共 {$total} 页";
        $w = $this->width($label, 8);
        $x = ($this->pageW - $w) / 2;
        $this->text($x, 30, $label, 8);
    }

    // 组装并输出；$download=true 直接发 HTTP 下载并 exit，false 返回 PDF 字符串
    public function output(?string $filename = null, bool $download = true): string
    {
        $total = count($this->pages);
        for ($i = 1; $i <= $total; $i++) {
            $this->footer($i, $total);
        }

        $objs = [];
        $objs[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $kids = [];
        $nextId = 7;
        for ($i = 0; $i < $total; $i++) {
            $pageId = $nextId++;
            $contentId = $nextId++;
            $kids[] = "{$pageId} 0 R";
            $objs[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$this->pageW} {$this->pageH}] "
                . "/Resources << /Font << /F1 {$this->fontObjId} 0 R /F2 {$this->helvObjId} 0 R >> >> /Contents {$contentId} 0 R >>";
            $stream = $this->pages[$i];
            $objs[$contentId] = "<< /Length " . strlen($stream) . " >>\nstream\n{$stream}\nendstream";
        }
        $objs[2] = "<< /Type /Pages /Kids [" . implode(' ', $kids) . "] /Count {$total} >>";
        $objs[$this->fontObjId] = "<< /Type /Font /Subtype /Type0 /BaseFont /STSong-Light /Encoding /UniGB-UCS2-H "
            . "/DescendantFonts [{$this->cidFontObjId} 0 R] >>";
        $objs[$this->cidFontObjId] = "<< /Type /Font /Subtype /CIDFontType0 /BaseFont /STSong-Light "
            . "/CIDSystemInfo << /Registry (Adobe) /Ordering (GB1) /Supplement 4 >> "
            . "/FontDescriptor {$this->fontDescObjId} 0 R /DW 1000 >>";
        $objs[$this->fontDescObjId] = "<< /Type /FontDescriptor /FontName /STSong-Light /Flags 6 "
            . "/FontBBox [0 -200 1000 900] /ItalicAngle 0 /Ascent 880 /Descent -120 /CapHeight 700 /StemV 80 >>";
        $objs[$this->helvObjId] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>";

        ksort($objs);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }
        $xrefPos = strlen($pdf);
        $maxId = max(array_keys($objs));
        $pdf .= "xref\n0 {$maxId}\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $maxId; $i++) {
            $off = $offsets[$i] ?? 0;
            $pdf .= str_pad((string)$off, 10, '0', STR_PAD_LEFT) . " 00000 n \n";
        }
        $pdf .= "trailer\n<< /Size {$maxId} /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF\n";

        if ($filename !== null && $download) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            header('Content-Type: application/pdf; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
            header('Content-Length: ' . strlen($pdf));
            header('Cache-Control: private, max-age=0, must-revalidate');
            echo $pdf;
            exit;
        }
        return $pdf;
    }
}
