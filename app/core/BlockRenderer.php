<?php
// 前台块渲染引擎：按页面取已发布版块块，逐块调用对应片段视图渲染。
// 未配置 published 块时，回退到内置默认布局种子（等价现状），保证站点不破。
class BlockRenderer
{
    /**
     * 渲染某页面全部可见块。
     * @param string $route  页面类型 Cms::ROUTES 的 key
     * @param string $pkid   栏目码，默认布局留空
     * @param array  $context 页面级共享数据（如当前记录 row、pkid、cfg）
     */
    public static function render(string $route, string $pkid, array $context = []): string
    {
        return self::renderVersion($route, $pkid, 'published', $context);
    }

    /**
     * 按指定版本（draft/published）渲染块；published 为空时回退默认种子。
     * 后台草稿预览走 draft；线上渲染走 published。
     */
    public static function renderVersion(string $route, string $pkid, string $version = 'published', array $context = []): string
    {
        $blocks = Cms::blocks($route, $pkid, $version);
        if (!$blocks && $version === 'published') $blocks = self::defaultBlocks($route, $pkid);
        $html = '';
        foreach ($blocks as $b) {
            if (empty($b['visible'])) continue;
            $html .= self::renderBlock($b, $context);
        }
        $html .= self::scripts();
        return $html;
    }

    /**
     * 引擎片段交互脚本：搜索框 Tab 切换 + 轮播初始化。
     * 防御：预览片段级环境未引入 jQuery/KinSlideshow 时自动跳过绑定；DOM 元素缺失判空。
     */
    private static function scripts(): string
    {
        return <<<'JS'
<script>
function showSearchTool(spanid){
  for(i=1;i<=3;i++){
    var el=document.getElementById("divTools"+i);
    if(el) el.style.display = (i==spanid)?"block":"none";
  }
}
</script>
JS;
    }

    private static function renderBlock(array $block, array $context): string
    {
        $tpl = __DIR__ . '/../views/blocks/' . $block['type'] . '.php';
        if (!is_file($tpl)) return '';
        $cfg = is_array($block['config'] ?? null) ? $block['config'] : [];
        $cols = (string)($block['cols'] ?? '12');
        $ctx = $context;
        ob_start();
        require $tpl;
        return (string)ob_get_clean();
    }

    /**
     * 默认布局种子：某页面尚未在后台配置时，按现状版块顺序兜底。
     * 栏目一律用角色标识（role），片段渲染时再解析为栏目码，避免栏目码改动写死。
     */
    public static function defaultBlocks(string $route, string $pkid): array
    {
        switch ($route) {
            case 'home':
                return [
                    ['type' => 'carousel', 'cols' => '12', 'config' => ['group' => 'top'], 'visible' => true, 'slot' => 0, 'sort' => 0],
                    ['type' => 'search_box', 'cols' => '12', 'config' => ['mode' => 'mixed'], 'visible' => true, 'slot' => 1, 'sort' => 0],
                    ['type' => 'tour_groups', 'cols' => '6', 'config' => ['role' => 'domestic', 'themes' => true], 'visible' => true, 'slot' => 2, 'sort' => 0],
                    ['type' => 'tour_groups', 'cols' => '6', 'config' => ['role' => 'international', 'themes' => true], 'visible' => true, 'slot' => 2, 'sort' => 1],
                    ['type' => 'tour_list', 'cols' => '3', 'config' => ['source' => 'recommend', 'limit' => 13], 'visible' => true, 'slot' => 3, 'sort' => 0],
                    ['type' => 'banner', 'cols' => '12', 'config' => ['group' => 'home'], 'visible' => true, 'slot' => 4, 'sort' => 0],
                    ['type' => 'news_list', 'cols' => '3', 'config' => ['role' => 'news', 'limit' => 9], 'visible' => true, 'slot' => 5, 'sort' => 0],
                    ['type' => 'news_list', 'cols' => '3', 'config' => ['role' => 'ground', 'limit' => 10], 'visible' => true, 'slot' => 5, 'sort' => 1],
                    ['type' => 'tour_list', 'cols' => '3', 'config' => ['role' => 'visa', 'limit' => 18, 'style' => 'dual'], 'visible' => true, 'slot' => 5, 'sort' => 2],
                ];
            case 'tour_list':
                return [
                    ['type' => 'sidebar_cats', 'cols' => '3', 'config' => [], 'visible' => true, 'slot' => 0, 'sort' => 0],
                    ['type' => 'tour_groups', 'cols' => '9', 'config' => ['role' => '', 'pkid' => $pkid], 'visible' => true, 'slot' => 0, 'sort' => 1],
                ];
            case 'tour_detail':
                return [
                    ['type' => 'sidebar_cats', 'cols' => '3', 'config' => [], 'visible' => true, 'slot' => 0, 'sort' => 0],
                    ['type' => 'detail_header', 'cols' => '9', 'config' => [], 'visible' => true, 'slot' => 0, 'sort' => 1],
                    ['type' => 'detail_meta', 'cols' => '9', 'config' => [], 'visible' => true, 'slot' => 1, 'sort' => 0],
                    ['type' => 'detail_tabs', 'cols' => '9', 'config' => [], 'visible' => true, 'slot' => 2, 'sort' => 0],
                    ['type' => 'gallery', 'cols' => '9', 'config' => [], 'visible' => true, 'slot' => 3, 'sort' => 0],
                ];
            case 'news_list':
                return [
                    ['type' => 'breadcrumb', 'cols' => '12', 'config' => [], 'visible' => true, 'slot' => 0, 'sort' => 0],
                    ['type' => 'news_list', 'cols' => '12', 'config' => ['pkid' => $pkid, 'paged' => true], 'visible' => true, 'slot' => 1, 'sort' => 0],
                ];
            case 'news_detail':
                return [
                    ['type' => 'breadcrumb', 'cols' => '12', 'config' => [], 'visible' => true, 'slot' => 0, 'sort' => 0],
                    ['type' => 'news_detail', 'cols' => '12', 'config' => [], 'visible' => true, 'slot' => 1, 'sort' => 0],
                ];
            case 'intro_page':
                return [
                    ['type' => 'intro_nav', 'cols' => '3', 'config' => [], 'visible' => true, 'slot' => 0, 'sort' => 0],
                    ['type' => 'rich_text', 'cols' => '9', 'config' => ['bind_pkid' => $pkid], 'visible' => true, 'slot' => 0, 'sort' => 1],
                ];
            default:
                return [];
        }
    }
}
