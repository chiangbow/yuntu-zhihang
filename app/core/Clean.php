<?php
// 老站 Word 粘贴富文本清洗：去掉样式/命名空间标签与冗余属性，保留可读正文结构
// $escape=true  输出层使用：对图片/链接路径做 HTML 转义；$escape=false 入库存储使用：存未转义原始路径，避免保存后前台二次清洗造成双重转义
// $blockwords=true 输出层按屏蔽词删词；入库存储时关闭，屏蔽词仍由展示层兜底过滤
function clean_old_html(string $html, bool $escape = true, bool $blockwords = true): string
{
    $html = trim($html);
    if ($html === '') return '';

    // 去除 <style>...</style>、<xml>...</xml>、<!-- --> 注释、mso 命名空间块
    // 老站 Word 粘贴常把 <br> 混进 style/注释内部，整块删除即可一并带走
    $html = preg_replace('~<style[^>]*>.*?</style>~is', '', $html) ?? $html;
    $html = preg_replace('~<xml[^>]*>.*?</xml>~is', '', $html) ?? $html;
    $html = preg_replace('~<!--.*?-->~s', '', $html) ?? $html;

    // 先用 DOM 白名单规范化：纠正 Word 残缺标签/属性，剥离私有样式与危险标签
    $html = clean_editor_html($html);

    // 内联样式：仅保留白名单安全声明，剔除 expression/url 等危险与私有样式
    $styleProps = ['color','background-color','font-size','font-weight','font-family','font-style',
        'text-align','line-height','text-decoration','vertical-align','letter-spacing','text-indent',
        'padding','padding-left','padding-right','padding-top','padding-bottom','margin','margin-left',
        'margin-right','margin-top','margin-bottom','border','border-collapse','border-left','border-right',
        'border-top','border-bottom','width','height','display','float'];
    $html = preg_replace_callback('~\s+style="([^"]*)"~i', function ($m) use ($styleProps) {
        $s = clean_style_decl($m[1], $styleProps);
        return $s !== '' ? ' style="' . $s . '"' : '';
    }, $html) ?? $html;
    // 去掉 mso-* / panose 私有属性与 class/lang；保留 color/face/size/align 等排版属性
    // 属性名严格限定为合法标识，避免宽松 [^=]* 跨标签吞掉残缺结构后的正文文本
    $html = preg_replace('~\s+(?:class|lang|mso-[a-z0-9_-]+|panose-[a-z0-9_-]*|mso-font-[a-z0-9_-]+)\s*=\s*"[^"]*"~i', '', $html) ?? $html;

    // 去掉老站 Word 私有标签：o:p、st1:chsdate 等命名空间标签，保留其内文本
    $html = preg_replace('~</?[a-z0-9]+:[^>]*>~i', '', $html) ?? $html;

    // 仅保留安全的正文标签
    $allowed = '<p><br><br/><b><strong><i><em><u><s><strike><del><ins><sub><sup><ul><ol><li><img><a><div><span><font><table><thead><tbody><tfoot><tr><td><th><colgroup><col><blockquote><h1><h2><h3><h4><hr><pre><center>';
    $html = strip_tags($html, $allowed);

    // 图片路径归一化：本站域名前缀去掉、相对路径补根；外部链接保留
    // 同时白名单保留 width/height/alt/style（正文图片等比缩放与左/中/右对齐所需），其余属性一律丢弃
    $html = preg_replace_callback('~<img\b[^>]*\bsrc="([^"]*)"[^>]*>~i', function ($m) use ($escape) {
        $tag = $m[0];
        $src = asset_url($m[1]);
        $attrs = ['src' => ($escape ? e($src) : $src)];
        // 尺寸属性：仅接受纯数字或数字+px/%，杜绝属性注入
        foreach (['width', 'height'] as $dim) {
            if (preg_match('~\b' . $dim . '\s*=\s*"([^"]*)"~i', $tag, $dm)
                && preg_match('~^\s*\d+(?:\.\d+)?(?:px|%)?\s*$~', $dm[1])) {
                $attrs[$dim] = trim($dm[1]);
            }
        }
        // alt 文本：输出层转义后保留
        if (preg_match('~\balt\s*=\s*"([^"]*)"~i', $tag, $am)) {
            $attrs['alt'] = $escape ? e($am[1]) : $am[1];
        }
        // 内联样式：前面已按全站白名单清洗，这里再按图片相关声明收紧过滤一次
        if (preg_match('~\bstyle\s*=\s*"([^"]*)"~i', $tag, $sm)) {
            $safeStyle = clean_style_decl($sm[1], ['width', 'height', 'display', 'float', 'vertical-align',
                'margin', 'margin-left', 'margin-right', 'margin-top', 'margin-bottom', 'text-align']);
            if ($safeStyle !== '') $attrs['style'] = $safeStyle;
        }
        $out = '<img';
        foreach ($attrs as $k => $v) $out .= ' ' . $k . '="' . $v . '"';
        return $out . '>';
    }, $html) ?? $html;

    // 正文附件/链接路径归一化：相对路径补根；锚点、mailto 保留；脚本/伪协议链接剥离 href
    $html = preg_replace_callback('~<a\b[^>]*\bhref="([^"]*)"~i', function ($m) use ($escape) {
        $href = trim($m[1]);
        $low = strtolower($href);
        // javascript:/vbscript:/data: 等危险协议直接去掉链接，避免历史正文残留脚本
        if (preg_match('/^\s*(javascript|vbscript|data):/i', $href)) {
            return preg_replace('~\s+href="[^"]*"~i', '', $m[0]);
        }
        if ($href === '' || $href[0] === '#' || str_starts_with($low, 'mailto:')) {
            return $m[0];
        }
        $url = asset_url($href);
        return preg_replace('~href="[^"]*"~i', 'href="' . ($escape ? e($url) : $url) . '"', $m[0], 1);
    }, $html) ?? $html;

    // 清理段落/单元格内只剩 &nbsp; 或空白的空标签
    $html = preg_replace('~<(p|div|span|font|li)[^>]*>\s*(?:&nbsp;|\s|&ensp;|&emsp;)*\s*</\1>~is', '', $html) ?? $html;

    // 去掉块级标签之间夹着的孤立 <br>（<br> 在两个标签之间不产生内容，只占空行）
    $html = preg_replace('~(>)\s*<br\s*/?>\s*(<(?:p|div|table|tbody|thead|tfoot|tr|td|th|ul|ol|li|h2|h3|img|a)[^>]*>)~is', '$1$2', $html) ?? $html;
    // 表格骨架标签（table/tbody/tr/td/th）前后成对出现的孤立 <br> 一并清除
    $html = preg_replace('~<br\s*/?>\s*(</?(?:table|tbody|thead|tfoot|tr|td|th)[^>]*>)~is', '$1', $html) ?? $html;
    $html = preg_replace('~(</?(?:table|tbody|thead|tfoot|tr|td|th)[^>]*>)\s*<br\s*/?>\s*~is', '$1', $html) ?? $html;

    // 压缩连续多个 <br> 为一个，避免开头/中部堆出大段空行；多跑两轮处理嵌套标签夹的孤立 br
    for ($i = 0; $i < 2; $i++) {
        $html = preg_replace('~(>)\s*<br\s*/?>\s*(<(?:p|div|table|tbody|thead|tfoot|tr|td|th|ul|ol|li|h2|h3|img|a)[^>]*>)~is', '$1$2', $html) ?? $html;
        $html = preg_replace('~<br\s*/?>\s*(</?(?:table|tbody|thead|tfoot|tr|td|th)[^>]*>)~is', '$1', $html) ?? $html;
        $html = preg_replace('~(</?(?:table|tbody|thead|tfoot|tr|td|th)[^>]*>)\s*<br\s*/?>\s*~is', '$1', $html) ?? $html;
    }
    $html = preg_replace('~(?:<br\s*/?>\s*){2,}~i', '<br>', $html) ?? $html;

    // 标签内部开头的 <br>、&nbsp; 缩进也去掉（如 <span><br>电话…、<span>&nbsp;&nbsp;正文）
    $html = preg_replace('~(<(?:p|div|span|font|li|td|th)[^>]*>)\s*(?:<br\s*/?>\s*|&nbsp;|\s)+~i', '$1', $html) ?? $html;

    // 去除正文最前面连续的 <br>、空段落、&nbsp; 缩进与空白，避免内容被压到页面下方
    $html = preg_replace('~^(?:<br\s*/?>\s*|<p[^>]*>\s*(?:&nbsp;|\s)*\s*</p>\s*|&nbsp;|\s)+~i', '', $html) ?? $html;
    // 末尾同样收敛
    $html = preg_replace('~(?:<p[^>]*>\s*(?:&nbsp;|\s)*\s*</p>\s*|<br\s*/?>\s*|&nbsp;|\s)+$~i', '', $html) ?? $html;

    if ($blockwords) $html = apply_blockwords($html);
    return trim($html);
}

// 按自定义词库从正文文本节点中删除命中词（不留替换标记，不改动 HTML 标签与属性）
function apply_blockwords(string $html): string
{
    $html = trim($html);
    if ($html === '') return '';
    $words = Blockword::words();
    if (!$words) return $html;

    $dom = new DOMDocument('1.0', 'UTF-8');
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="UTF-8"><div id="__bw">' . $html . '</div>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    $root = $dom->getElementById('__bw');
    if (!$root) return $html;

    $walker = function (DOMNode $node) use (&$walker, $words) {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMText) {
                $val = $child->nodeValue;
                foreach ($words as $w) {
                    if ($w !== '') $val = str_replace($w, '', $val);
                }
                $child->nodeValue = $val;
            } else {
                $walker($child);
            }
        }
    };
    $walker($root);

    $out = '';
    foreach ($root->childNodes as $c) $out .= $dom->saveHTML($c);
    return $out;
}
