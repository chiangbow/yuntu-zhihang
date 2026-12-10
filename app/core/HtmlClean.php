<?php
// 编辑器正文安全净化：白名单标签/属性/样式，剥离脚本、事件属性、危险 URL
function clean_editor_html(string $html): string
{
    $html = trim($html);
    if ($html === '') return '';

    $allowedTags = ['p','br','div','span','font','h1','h2','h3','h4','blockquote','ul','ol','li',
        'table','thead','tbody','tfoot','tr','td','th','colgroup','col','strong','b','em','i','u','s',
        'strike','del','ins','sub','sup','a','img','hr','pre','center'];
    // 危险标签：整段连同内容删除，不提升子节点
    // 注意：form 不在此列——老站正文常被残留 <FORM> 壳包裹，只剥标签、提升子节点，避免连带删掉里面的表格与正文；
    // 表单内的 input/textarea/button/select/option 等控件仍由下方各自危险标签整段删除
    $dangerTags = ['script','style','iframe','object','embed','link','meta','input','textarea',
        'button','select','option','video','audio','svg','canvas','template','noscript','applet',
        'frame','frameset','param','source','track'];
    $allowedAttr = ['href','title','target','alt','src','width','height','colspan','rowspan',
        'cellspacing','cellpadding','border','align','style','color','face','size'];
    $styleProps = ['color','background-color','font-size','font-weight','font-family','font-style',
        'text-align','line-height','text-decoration','vertical-align','letter-spacing','text-indent',
        'padding','padding-left','padding-right','padding-top','padding-bottom','margin','margin-left',
        'margin-right','margin-top','margin-bottom','border','border-collapse','border-left','border-right',
        'border-top','border-bottom','width','height','display','float'];

    $dom = new DOMDocument('1.0', 'UTF-8');
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="UTF-8"><div id="__root">' . $html . '</div>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    $root = $dom->getElementById('__root');
    if (!$root) return '';

    $walk = function (DOMNode $node) use (&$walk, $allowedTags, $allowedAttr, $styleProps, $dangerTags) {
        $children = [];
        foreach ($node->childNodes as $c) $children[] = $c;
        foreach ($children as $child) {
            if ($child instanceof DOMComment) { $node->removeChild($child); continue; }
            if (!($child instanceof DOMElement)) continue;

            $tag = strtolower($child->tagName);
            if (in_array($tag, $dangerTags, true)) { $node->removeChild($child); continue; }
            if (!in_array($tag, $allowedTags, true)) {
                // 非白名单标签：删除标签，把其子节点提升出来，避免整段内容丢失
                while ($child->firstChild) $node->insertBefore($child->firstChild, $child);
                $node->removeChild($child);
                continue;
            }

            $attrs = [];
            foreach ($child->attributes as $a) $attrs[] = $a;
            $isCell = in_array($tag, ['td', 'th', 'col'], true);
            foreach ($attrs as $a) {
                $name = strtolower($a->name);
                $val = (string)$a->value;
                if (str_starts_with($name, 'on')) { $child->removeAttribute($a->name); continue; }
                if (!in_array($name, $allowedAttr, true)) { $child->removeAttribute($a->name); continue; }
                // 老表格单元格/列的固定宽高剥离：交给新版 CSS 自适应分配，避免窄列被压成逐字竖排
                if ($isCell && in_array($name, ['width', 'height'], true)) { $child->removeAttribute($a->name); continue; }
                if (($name === 'href' || $name === 'src') && preg_match('/^\s*(javascript|vbscript|data):/i', $val)) {
                    $child->removeAttribute($a->name); continue;
                }
                if ($name === 'style') {
                    $cellProps = $isCell ? array_values(array_diff($styleProps, ['width', 'height'])) : $styleProps;
                    $child->setAttribute('style', clean_style_decl($val, $cellProps));
                }
            }
            $walk($child);
        }
    };
    $walk($root);

    $out = '';
    foreach ($root->childNodes as $c) $out .= $dom->saveHTML($c);
    return trim($out);
}

// 按白名单过滤内联样式声明，剔除危险函数与外部引用
function clean_style_decl(string $style, array $allowedProps): string
{
    // 西文/无效字体名：中文正文只保留中文字体，其余回退到页面基线
    $latinFonts = ['times new roman','times','calibri','cambria math','cambria','arial','helvetica',
        'verdana','sans-serif','serif','roman','auto','sans','@宋体','@simsun','courier','garamond'];
    $decls = [];
    foreach (preg_split('/;/', $style) as $decl) {
        $decl = trim($decl);
        if ($decl === '' || !str_contains($decl, ':')) continue;
        [$prop, $val] = array_map('trim', explode(':', $decl, 2));
        $prop = strtolower($prop);
        if (!in_array($prop, $allowedProps, true)) continue;
        if ($val === '') continue;
        if (preg_match('/expression|javascript|vbscript|url\s*\(|@import|@charset/i', $val)) continue;
        if ($prop === 'font-family') {
            $parts = array_map('trim', explode(',', $val));
            $keep = [];
            foreach ($parts as $f) {
                $fq = strtolower(trim($f, "\"' "));
                if ($fq === '' || in_array($fq, $latinFonts, true)) continue;
                $keep[] = $f;
            }
            if (!$keep) continue; // 无有效中文字体，去掉该声明，由容器基线兜底
            $val = implode(',', $keep);
        }
        $decls[] = $prop . ':' . $val;
    }
    return implode(';', $decls);
}
