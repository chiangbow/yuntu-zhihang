<?php
// 导航菜单（MENU_FUNCTION）
class Menu
{
    public static function top(): array
    {
        $st = DB::pdo()->query("SELECT pkid, cname, filen, parentid, sortid
            FROM menu_function WHERE parentid = '0' ORDER BY sortid ASC");
        return $st->fetchAll();
    }

    public static function all(): array
    {
        return DB::pdo()->query("SELECT * FROM menu_function ORDER BY sortid ASC")->fetchAll();
    }

    public static function find(string $pkid): ?array
    {
        $st = DB::pdo()->prepare("SELECT * FROM menu_function WHERE pkid = ?");
        $st->execute([$pkid]);
        $row = $st->fetch();
        return $row ?: null;
    }

    // 主题字典（CODE_FENGGE），按栏目取，按 sortid 排序
    public static function themes(string $pid): array
    {
        $st = DB::pdo()->prepare("SELECT code, cname, sortid FROM code_fengge WHERE parentid = ? ORDER BY sortid ASC");
        $st->execute([$pid]);
        return $st->fetchAll();
    }

    // 目的地导航/筛选级节点（按栏目角色取 addressz 实际存储层级）：
    //  - 国际 CK01：国家/地区(levels=2)，addressz 存国家 pkid；洲(levels=1)仅作分组，不参与筛选
    //  - 国内 CK02：省/直辖市(levels=1)，addressz 存省 pkid
    //  - 周边/签证/其它：沿用 leaf=0 一级板块（旧结构，如北京/天津/河北、签证五大区）
    public static function regions(string $pid): array
    {
        $pdo = DB::pdo();
        $role = class_exists('Section') ? (string) Section::roleOf($pid) : '';
        if ($role === 'international') {
            // CK01 国家/地区(levels=2)，带所属洲名 gname（洲 levels=1 仅分组）
            $st = $pdo->prepare("SELECT m.pkid, m.cname, p.cname AS gname FROM code_mudi m LEFT JOIN code_mudi p ON p.pkid=m.parentid WHERE m.pid = ? AND m.levels = 2 AND (m.ishot IS NULL OR m.ishot = '0') ORDER BY m.parentid ASC, m.sortid ASC, m.id ASC");
            $st->execute([$pid]);
            return $st->fetchAll();
        }
        if ($role === 'domestic') {
            // CK02 省/直辖市(levels=2)，带所属大区名 gname（七大区 levels=1 仅分组）
            $st = $pdo->prepare("SELECT m.pkid, m.cname, p.cname AS gname FROM code_mudi m LEFT JOIN code_mudi p ON p.pkid=m.parentid WHERE m.pid = ? AND m.levels = 2 AND (m.ishot IS NULL OR m.ishot = '0') ORDER BY m.parentid ASC, m.sortid ASC, m.id ASC");
            $st->execute([$pid]);
            $rows = $st->fetchAll();
            // 周边辐射省份：后台「其他设置」启用并勾选“国内隐藏”后，从国内前台入口（chips / 落地页分组）剔除；
            // 仅隐藏展示入口，不影响关键词搜索与直接 URL 访问（filterWhere 不读此配置）。
            $hide = self::groundHiddenProvinceMap();
            if ($hide) {
                $rows = array_values(array_filter($rows, fn($r) => !isset($hide[(string)$r['pkid']])));
            }
            return $rows;
        }
        if ($role === 'ground') {
            // CK03 周边为前台聚合入口（线路已统一归属国内栏目 CK02）：
            // 按后台「其他设置-周边辐射省份」勾选的 CK02 省份(levels=2，如 M9211 北京)返回，供落地页分组与列表 chips；
            // 未配置或无有效省份时回退 CK03 旧一级板块，兼容迁移前/未配置环境。
            $cfg = self::groundConfig();
            if (!empty($cfg['enabled']) && !empty($cfg['provinces']) && is_array($cfg['provinces'])) {
                $provs = [];
                foreach ($cfg['provinces'] as $p) { $p = trim((string)$p); if ($p !== '') $provs[$p] = true; }
                if ($provs) {
                    $ph = implode(',', array_fill(0, count($provs), '?'));
                    $st = $pdo->prepare("SELECT m.pkid, m.cname, p.cname AS gname FROM code_mudi m LEFT JOIN code_mudi p ON p.pkid=m.parentid WHERE m.pid='CK02' AND m.levels=2 AND m.pkid IN ($ph) ORDER BY p.sortid ASC, m.sortid ASC, m.id ASC");
                    $st->execute(array_keys($provs));
                    $rows = $st->fetchAll();
                    if ($rows) return $rows;
                }
            }
        }
        $st = $pdo->prepare("SELECT pkid, cname FROM code_mudi WHERE pid = ? AND leaf = 0 AND (ishot IS NULL OR ishot = '0') ORDER BY sortid ASC");
        $st->execute([$pid]);
        return $st->fetchAll();
    }

    // 周边辐射省份配置中需在国内前台隐藏的省份 pkid 映射（静态缓存，一次请求只读一次）
    private static ?array $groundHideMap = null;
    private static function groundHiddenProvinceMap(): array
    {
        if (self::$groundHideMap !== null) return self::$groundHideMap;
        self::$groundHideMap = [];
        try {
            $raw = class_exists('Setting') ? (string)Setting::get('ground_province_config', '') : '';
            $cfg = $raw !== '' ? json_decode($raw, true) : null;
            if (is_array($cfg) && !empty($cfg['enabled']) && !empty($cfg['hide_domestic']) && !empty($cfg['provinces']) && is_array($cfg['provinces'])) {
                foreach ($cfg['provinces'] as $p) {
                    $p = trim((string)$p);
                    if ($p !== '') self::$groundHideMap[$p] = true;
                }
            }
        } catch (\Throwable $e) {
            self::$groundHideMap = [];
        }
        return self::$groundHideMap;
    }

    // 周边辐射省份完整配置（后台「其他设置」ground_province_config），静态缓存，一次请求只读一次
    private static ?array $groundCfg = null;
    public static function groundConfig(): array
    {
        if (self::$groundCfg !== null) return self::$groundCfg;
        self::$groundCfg = [];
        try {
            $raw = class_exists('Setting') ? (string)Setting::get('ground_province_config', '') : '';
            $cfg = $raw !== '' ? json_decode($raw, true) : null;
            if (is_array($cfg)) self::$groundCfg = $cfg;
        } catch (\Throwable $e) {
            self::$groundCfg = [];
        }
        return self::$groundCfg;
    }

    // 周边辐射省份 + 其全部子孙节点 pkid（含省自身），与 Tour::filterWhere 周边聚合召回同口径；
    // 供首页弹层地名动态归栏（A 方案）与后台「周边目的地同步」（C2）共用。静态缓存，一次请求只读一次。
    private static ?array $groundNodeIdsCache = null;
    public static function groundNodeIds(): array
    {
        if (self::$groundNodeIdsCache !== null) return self::$groundNodeIdsCache;
        self::$groundNodeIdsCache = [];
        $cfg = self::groundConfig();
        if (empty($cfg['enabled']) || empty($cfg['provinces']) || !is_array($cfg['provinces'])) {
            return self::$groundNodeIdsCache;
        }
        $pdo = DB::pdo();
        $stack = [];
        foreach ($cfg['provinces'] as $p) {
            $p = trim((string)$p);
            if ($p !== '' && !isset(self::$groundNodeIdsCache[$p])) {
                self::$groundNodeIdsCache[$p] = true;
                $stack[] = $p;
            }
        }
        while ($stack) {
            $cur = array_pop($stack);
            $st = $pdo->prepare("SELECT pkid FROM code_mudi WHERE parentid = ?");
            $st->execute([$cur]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $child) {
                $child = (string)$child;
                if ($child !== '' && !isset(self::$groundNodeIdsCache[$child])) {
                    self::$groundNodeIdsCache[$child] = true;
                    $stack[] = $child;
                }
            }
        }
        return self::$groundNodeIdsCache;
    }

    // 某节点的直接下级启用节点（省->市、国家->城市），按 sortid 排序，供列表页三级城市子 chips
    public static function children(string $parentPkid): array
    {
        $st = DB::pdo()->prepare("SELECT pkid, cname, levels FROM code_mudi WHERE parentid = ? AND (ishot IS NULL OR ishot = '0') ORDER BY sortid ASC, id ASC");
        $st->execute([$parentPkid]);
        return $st->fetchAll();
    }

    // 按 pkid 取节点名（不限层级/启用状态），供列表页标题在城市/大区/洲层级也能正确显示
    public static function nodeName(string $pkid): string
    {
        $st = DB::pdo()->prepare("SELECT cname FROM code_mudi WHERE pkid = ? LIMIT 1");
        $st->execute([$pkid]);
        return (string)($st->fetchColumn() ?: '');
    }

    // 大区 -> 二级地名 分组树；$exclude 为需要剔除的大区/二级地名（如港澳）
    public static function destTree(string $pid, array $exclude = []): array
    {
        $pdo = DB::pdo();
        $rg = $pdo->prepare("SELECT pkid, cname FROM code_mudi WHERE pid = ? AND leaf = 0 AND (ishot IS NULL OR ishot = '0') ORDER BY sortid ASC, id ASC");
        $rg->execute([$pid]);
        $tree = [];
        foreach ($rg->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (in_array($r['cname'], $exclude, true)) continue;
            $st = $pdo->prepare("SELECT cname FROM code_mudi WHERE pid = ? AND leaf = 1 AND parentid = ? AND (ishot IS NULL OR ishot = '0') ORDER BY sortid ASC, id ASC");
            $st->execute([$pid, $r['pkid']]);
            $kids = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $k) {
                $name = trim((string)$k['cname']);
                if ($name === '' || in_array($name, $exclude, true) || in_array($name, $kids, true)) continue;
                $kids[] = $name;
            }
            if ($kids !== []) $tree[] = ['region' => $r['cname'], 'pkid' => $r['pkid'], 'items' => $kids];
        }
        return $tree;
    }

    // 导航地名墙：栏目下二级目的地（leaf=1）名称平铺，去重保序
    public static function destNames(string $pid): array
    {
        $st = DB::pdo()->prepare("SELECT cname FROM code_mudi WHERE pid = ? AND leaf = 1 AND (ishot IS NULL OR ishot = '0') ORDER BY sortid ASC, id ASC");
        $st->execute([$pid]);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $name = trim((string)$r['cname']);
            if ($name !== '' && !in_array($name, $out, true)) $out[] = $name;
        }
        return $out;
    }

    // 签证国家：从签证线路目的地名称去重提取（签证字典无二级分类）
    public static function visaCountryNames(string $pid): array
    {
        $st = DB::pdo()->prepare("SELECT DISTINCT addressg AS cname FROM pro_data WHERE parentid = ? AND addressg <> '' ORDER BY addressg ASC");
        $st->execute([$pid]);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $name = trim((string)$r['cname']);
            if ($name !== '') $out[] = $name;
        }
        return $out;
    }

    // 地名按线路数降序排序：返回 [['name'=>,'count'=>]]；线路多的在前，0 线路排最后
    // $isVisa=true 时全集取线路目的地去重（签证字典无二级分类）
    public static function destRanked(string $pid, bool $isVisa = false): array
    {
        $pdo = DB::pdo();
        $cnt = [];
        $st = $pdo->prepare("SELECT addressg, COUNT(*) n FROM pro_data WHERE parentid = ? AND addressg <> '' GROUP BY addressg");
        $st->execute([$pid]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $cnt[trim((string)$r['addressg'])] = (int)$r['n'];
        }
        if ($isVisa) {
            $names = array_keys($cnt);
        } else {
            $names = self::destNames($pid);
            foreach (array_keys($cnt) as $n) {
                if (!in_array($n, $names, true)) $names[] = $n;
            }
        }
        $out = [];
        foreach ($names as $n) {
            $n = trim((string)$n);
            if ($n === '') continue;
            $out[] = ['name' => $n, 'count' => $cnt[$n] ?? 0];
        }
        usort($out, function ($a, $b) {
            if ($a['count'] !== $b['count']) return $b['count'] <=> $a['count'];
            return strcmp($a['name'], $b['name']);
        });
        return $out;
    }

    // 首页左侧导航：对齐现行三栏目（CK01国际 / CK02国内 / CK03周边）与 code_mudi 板块树。
    // 结构：顶部「热门推荐」(三栏目各取线路数 top3) + 保留板块分组(前排 hotLimit 个地名，悬停弹出全部)。
    // CK03 周边与 CK02 的 M218/M261/M369 合并为纯文本标题组「国内其他热门城市」(标题不可点)，前排 5 个、弹层全量。
    // 板块组带 board(M码)，组标题可点进板块精确列表；地名链接沿用 /list?pkid=&mudidi= 文本筛选。
    public static function navGroups(string $domPid, string $intlPid, string $groundPid, int $hotLimit = 5): array
    {
        $pdo = DB::pdo();
        // 栏目固定顺序：国际 → 国内 → 周边
        $sections = [
            ['pid' => $intlPid,   'name' => '国际旅游'],
            ['pid' => $domPid,    'name' => '国内旅游'],
            ['pid' => $groundPid, 'name' => '周边旅游'],
        ];

        // 线路数：栏目(parentid) + 板块(addressz) + 地名(addressg)
        $cnt = [];
        $st = $pdo->query("SELECT parentid, addressz, addressg, COUNT(*) AS n
                           FROM pro_data WHERE addressg <> ''
                           GROUP BY parentid, addressz, addressg");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $cnt[$r['parentid'] . '|' . $r['addressz'] . '|' . $r['addressg']] = (int)$r['n'];
        }

        $groups = [];
        $sectionHot = [];
        $mergedPool = []; // 「国内其他热门城市」合并池：CK03 周边 + CK02 的 M218/M261/M369
        $mergeBoardPkids = ['M218', 'M261', 'M369'];
        foreach ($sections as $sec) {
            $pid = $sec['pid'];
            $isGround = ($pid === $groundPid);
            $boards = $pdo->prepare(
                "SELECT pkid, cname FROM code_mudi WHERE pid = ? AND parentid = '0' AND leaf = 0 AND (ishot IS NULL OR ishot = '0') ORDER BY sortid ASC, id ASC");
            $boards->execute([$pid]);
            $secScored = [];
            foreach ($boards->fetchAll(PDO::FETCH_ASSOC) as $b) {
                $kids = $pdo->prepare(
                    "SELECT cname FROM code_mudi WHERE pid = ? AND leaf = 1 AND parentid = ? AND (ishot IS NULL OR ishot = '0') ORDER BY sortid ASC, id ASC");
                $kids->execute([$pid, $b['pkid']]);
                $names = [];
                foreach ($kids->fetchAll(PDO::FETCH_ASSOC) as $k) {
                    $nm = trim((string)$k['cname']);
                    if ($nm !== '' && !in_array($nm, $names, true)) $names[] = $nm;
                }
                if (!$names) continue;

                $scored = [];
                foreach ($names as $nm) {
                    $scored[] = ['name' => $nm, 'count' => $cnt[$pid . '|' . $b['pkid'] . '|' . $nm] ?? 0];
                }
                usort($scored, function ($a, $z) {
                    if ($a['count'] !== $z['count']) return $z['count'] <=> $a['count'];
                    return strcmp($a['name'], $z['name']);
                });
                $ordered = array_column($scored, 'name');
                foreach ($scored as $s) $secScored[] = $s;

                $intoMerged = $isGround || in_array($b['pkid'], $mergeBoardPkids, true);
                if ($intoMerged) {
                    // 并入「国内其他热门城市」：CK03 周边(北京/天津/河北) 与 CK02 的 M218/M261/M369
                    foreach ($scored as $s) {
                        $mergedPool[] = ['name' => $s['name'], 'pid' => $pid, 'board' => $b['pkid'], 'count' => $s['count']];
                    }
                } else {
                    $groups[] = [
                        'title' => $b['cname'],
                        'pid' => $pid,
                        'board' => $b['pkid'],
                        'hot' => array_slice($ordered, 0, $hotLimit),
                        'items' => $ordered,
                    ];
                }
            }
            // 该栏目热门 top3（按线路数，同数按名称）
            usort($secScored, function ($a, $z) {
                if ($a['count'] !== $z['count']) return $z['count'] <=> $a['count'];
                return strcmp($a['name'], $z['name']);
            });
            $sectionHot[$pid] = array_slice($secScored, 0, 3);
        }

        // 「国内其他热门城市」：CK03 周边 + M218/M261/M369 合并为一个纯文本标题组（标题不可点击）
        if ($mergedPool) {
            usort($mergedPool, function ($a, $z) {
                if ($a['count'] !== $z['count']) return $z['count'] <=> $a['count'];
                return strcmp($a['name'], $z['name']);
            });
            $groups[] = [
                'title' => '国内其他热门城市',
                'pid' => '',
                'board' => '',
                'hotItems' => array_slice($mergedPool, 0, $hotLimit),
                'flyoutItems' => $mergedPool,
                'items' => array_column($mergedPool, 'name'),
            ];
        }

        // 顶部热门推荐：按栏目顺序合并各栏目 top3
        $hotItems = [];
        foreach ($sections as $sec) {
            foreach ($sectionHot[$sec['pid']] as $h) {
                $hotItems[] = ['name' => $h['name'], 'pid' => $sec['pid']];
            }
        }
        array_unshift($groups, [
            'title' => '热门推荐',
            'pid' => '',
            'board' => '',
            'hotItems' => $hotItems,
            'items' => array_column($hotItems, 'name'),
        ]);

        return $groups;
    }

    // 首页导航树（ishot='nav'）：二级区域 -> 三级城市；供首页弹层动态读取（#337 并入）
    public static function navTree(): array
    {
        $pdo = DB::pdo();
        $regions = $pdo->query("SELECT pkid, pid, cname, sortid FROM code_mudi WHERE ishot = 'nav' AND levels = 1 AND leaf = 0 ORDER BY pid ASC, sortid ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
        $leaves = $pdo->query("SELECT parentid, cname, sortid FROM code_mudi WHERE ishot = 'nav' AND levels = 2 AND leaf = 1 ORDER BY parentid ASC, sortid ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
        $map = [];
        foreach ($leaves as $l) {
            $map[$l['parentid']][] = $l['cname'];
        }
        $out = [];
        foreach ($regions as $r) {
            $out[] = ['pkid' => $r['pkid'], 'pid' => $r['pid'], 'name' => $r['cname'], 'cities' => $map[$r['pkid']] ?? []];
        }
        return $out;
    }

    // 八组弹层 -> 组级图片前缀（与 navflyout_fetch.php 命名一致：remen/aoxin/ouzhou/dongnanya/dongbei/yunnan/hainan/guangdong）；
    // 匹配不到返回空串，视图回退地名映射，避免后台改组标题后错位。
    public static function navGroupPrefix(array $g): string
    {
        $t = ($g['title'] ?? '') . ' ' . ($g['panel'] ?? '');
        if (mb_strpos($t, '热门') !== false) return 'remen';
        if (mb_strpos($t, '澳新') !== false || mb_strpos($t, '澳大利亚') !== false || mb_strpos($t, '新西兰') !== false) return 'aoxin';
        if (mb_strpos($t, '欧洲') !== false || mb_strpos($t, '美洲') !== false) return 'ouzhou';
        if (mb_strpos($t, '东南亚') !== false || mb_strpos($t, '日韩') !== false) return 'dongnanya';
        if (mb_strpos($t, '黑龙江') !== false || mb_strpos($t, '吉林') !== false || mb_strpos($t, '辽宁') !== false || mb_strpos($t, '东北') !== false) return 'dongbei';
        if (mb_strpos($t, '云南') !== false || mb_strpos($t, '四川') !== false) return 'yunnan';
        if (mb_strpos($t, '海南') !== false || mb_strpos($t, '海岛') !== false) return 'hainan';
        if (mb_strpos($t, '广东') !== false || mb_strpos($t, '广西') !== false) return 'guangdong';
        return '';
    }

    // 首页左侧导航：目的地八组弹层配置（已人工验收）。
    // 每组：title 左导航标题 / hot 左侧快捷词 / panel 弹层主标题 / photos 主图片网格 / subs 文字子分组 / pid 主归属栏目 / global 跨栏目全局搜索。
    // 图片优先取组级编号图 public/uploads/navflyout/navimg/{prefix}{NN}.jpg（按组内 photos 顺序）；未命中回退后台自定义 imgMap 与 navflyout 旧池循环。
    public static function navConfig(): array
    {
        $groups = [
            [
                'title' => '热门推荐', 'pid' => '', 'global' => true,
                'hot' => ['三亚', '西双版纳', '重庆', '哈尔滨', '丽江', '新加坡'],
                'panel' => '热门目的地',
                'photos' => ['三亚', '西双版纳', '重庆', '哈尔滨', '丽江', '新加坡', '日本', '北京', '昆明', '香港', '泰国', '潮汕地区', '成都', '桂林', '土耳其', '五台山', '巴厘岛', '韩国', '厦门', '大理市', '马来西亚', '广州', '北海', '九寨沟'],
                'subs' => [
                    ['t' => '出境畅游', 'l' => ['新加坡', '日本', '香港', '泰国', '土耳其', '巴厘岛', '韩国', '马来西亚', '新西兰', '越南', '斯里兰卡', '澳大利亚', '格鲁吉亚', '意大利', '埃及', '首尔', '冰岛', '英国', '瑞士', '马尔代夫']],
                    ['t' => '周边目的地', 'l' => ['北京', '秦皇岛', '济南', '承德', '唐山', '保定', '石家庄', '张家口', '正定', '盘山', '淄博', '昌黎', '北戴河', '沧州', '遵化', '野三坡', '青州', '隆化']],
                ],
            ],
            [
                'title' => '澳新/中东非', 'pid' => 'CK01',
                'hot' => ['新西兰', '澳大利亚', '悉尼', '墨尔本', '皇后镇'],
                'panel' => '澳大利亚/新西兰',
                'photos' => ['新西兰', '澳大利亚', '悉尼', '墨尔本', '皇后镇', '凯恩斯', '奥克兰', '罗托鲁瓦', '阿德莱德', '瓦纳卡', '珀斯', '基督城', '达尼丁', '奥玛鲁', '堪培拉', '马塔马塔', '北岛', '惠灵顿'],
                'subs' => [
                    ['t' => '中东', 'l' => ['土耳其', '埃及', '迪拜', '开罗', '阿联酋', '阿塞拜疆', '卡塔尔', '伊斯坦布尔', '约旦', '沙特阿拉伯', '阿曼']],
                    ['t' => '非洲', 'l' => ['埃及', '摩洛哥', '肯尼亚', '毛里求斯', '马达加斯加', '开罗', '坦桑尼亚', '南非', '纳米比亚', '突尼斯', '塞舌尔', '津巴布韦', '内罗毕', '赞比亚', '博茨瓦纳', '阿尔及利亚', '卢克索', '乌干达']],
                ],
            ],
            [
                'title' => '欧洲/美洲', 'pid' => 'CK01',
                'hot' => ['土耳其', '格鲁吉亚', '意大利', '冰岛', '英国', '瑞士'],
                'panel' => '欧洲',
                'photos' => ['土耳其', '格鲁吉亚', '意大利', '冰岛', '英国', '瑞士', '俄罗斯', '西班牙', '法国', '希腊', '塞尔维亚', '挪威', '伦敦', '德国', '摩尔曼斯克', '捷克', '海参崴', '克罗地亚'],
                'subs' => [
                    ['t' => '美洲', 'l' => ['美国', '加拿大', '巴西', '秘鲁', '阿根廷', '洛杉矶', '奥兰多', '旧金山', '纽约', '墨西哥', '夏威夷岛', '迈阿密']],
                ],
            ],
            [
                'title' => '东南亚/日韩', 'pid' => 'CK01',
                'hot' => ['新加坡', '泰国', '巴厘岛', '马来西亚', '越南', '曼谷'],
                'panel' => '东南亚',
                'photos' => ['新加坡', '泰国', '巴厘岛', '马来西亚', '越南', '曼谷', '普吉岛', '仙本那', '老挝', '清迈', '芽庄', '柬埔寨', '菲律宾', '富国岛', '印度尼西亚', '苏梅岛', '亚庇', '吉隆坡'],
                'subs' => [
                    ['t' => '日本', 'l' => ['日本', '东京', '大阪', '富士山', '名古屋', '札幌', '福冈', '京都', '函馆', '神户', '小樽', '奈良市', '伊豆半岛', '镰仓市', '美瑛町', '金泽', '登别', '仙台']],
                    ['t' => '韩国', 'l' => ['韩国', '首尔', '济州岛', '釜山', '仁川', '江陵市', '大邱', '庆州', '坡州市', '龙仁市', '春川市', '加平郡', '水原', '果川市', '洪川郡']],
                ],
            ],
            [
                'title' => '黑龙江/吉林/辽宁', 'pid' => 'CK02',
                'hot' => ['哈尔滨', '雪乡', '漠河', '伊春', '黑河', '牡丹江'],
                'panel' => '黑龙江',
                'photos' => ['哈尔滨', '雪乡', '漠河', '伊春', '黑河', '牡丹江', '佳木斯', '大兴安岭', '抚远', '绥芬河', '嘉荫', '同江', '齐齐哈尔', '五大连池风景区', '亚布力滑雪旅游度假区', '汤旺', '依兰', '尚志'],
                'subs' => [
                    ['t' => '吉林', 'l' => ['长白山', '延吉', '长春', '延边', '珲春', '长白山景区', '图们', '白山', '通化', '松原', '和龙', '长白山西景区', '临江', '靖宇', '辉南', '集安', '长白山万达国际度假区']],
                    ['t' => '辽宁', 'l' => ['沈阳', '大连', '丹东', '锦州', '本溪', '盘锦', '葫芦岛', '宽甸', '兴城', '铁岭', '绥中', '东港', '凤城']],
                ],
            ],
            [
                'title' => '云南/四川', 'pid' => 'CK02',
                'hot' => ['西双版纳', '丽江', '昆明', '大理市', '腾冲', '芒市'],
                'panel' => '云南',
                'photos' => ['西双版纳', '丽江', '昆明', '大理市', '腾冲', '芒市', '香格里拉', '普洱', '抚仙湖', '弥勒', '建水', '瑞丽', '元阳', '梅里雪山国家公园', '玉溪', '普者黑景区', '景洪', '保山'],
                'subs' => [
                    ['t' => '四川', 'l' => ['成都', '九寨沟', '川西', '四姑娘山景区', '甘孜藏族自治州', '都江堰', '攀枝花', '黄龙风景名胜区', '青城山', '阿坝藏族羌族自治州', '宜宾', '峨眉山', '稻城亚丁', '乐山', '剑门关', '马尔康', '达古冰川风景名胜区', '广元']],
                ],
            ],
            [
                'title' => '海南/北京', 'pid' => 'CK02',
                'hot' => ['三亚', '万宁', '海口', '西沙群岛', '陵水', '三沙'],
                'panel' => '海南',
                'photos' => ['三亚', '万宁', '海口', '西沙群岛', '陵水', '三沙', '文昌', '海南热带雨林国家公园五指山景区', '乐东', '琼中', '三亚南山文化旅游区', '昌江', '海花岛旅游度假区', '琼海', '东方', '保亭', '临高', '定安'],
                'subs' => [
                    ['t' => '北京', 'l' => ['北京', '古北水镇']],
                ],
            ],
            [
                'title' => '广东/广西', 'pid' => 'CK02',
                'hot' => ['潮汕地区', '广州', '汕头', '深圳', '珠海', '潮州'],
                'panel' => '广东',
                'photos' => ['潮汕地区', '广州', '汕头', '深圳', '珠海', '潮州', '湛江', '揭阳', '佛山', '清远', '惠州', '梅州', '南澳岛', '肇庆', '江门', '徐闻', '东莞', '中山'],
                'subs' => [
                    ['t' => '广西', 'l' => ['桂林', '北海', '崇左', '南宁', '涠洲岛', '百色', '阳朔', '巴马', '河池', '防城港', '东兴', '大新', '柳州', '龙脊梯田', '靖西', '钦州', '凤山', '梧州']],
                ],
            ],
        ];

        // 地名 -> 目的地弹层图：默认空，仅由后台「首页导航弹层」自定义 imgMap 注入（见下方 NavFlyout::raw）。
        // 组级编号图 public/uploads/navflyout/navimg/{prefix}{NN}.jpg 是主力取图来源（见下方 $groupImgs）。
        $imgMap = [];

        // 兜底图片池：内置素材（组级图/自定义映射均未命中时循环使用，保证格子不裂图）
        $imgDir = dirname(__DIR__, 2) . '/public/uploads/navflyout';
        $imgs = [];
        foreach (glob($imgDir . '/*.jpg') ?: [] as $f) {
            $imgs[] = basename($f);
        }

        // 组级编号图：public/uploads/navflyout/navimg/{prefix}{NN}.jpg（Pixabay 换图，按组内 photos 顺序）
        $groupImgs = [];
        $navImgDir = $imgDir . '/navimg';
        foreach (glob($navImgDir . '/*.jpg') ?: [] as $f) {
            $b = basename($f);
            if (preg_match('/^([a-z]+)(\d{2})\.jpg$/i', $b, $m)) {
                $groupImgs[strtolower($m[1])][(int)$m[2]] = $b;
            }
        }

        // 后台「系统设置-首页导航弹层」自定义配置（仅超管可改）：覆盖内置八组 / 图片映射 / 自定义链接；无配置时保持内置默认
        $links = [];
        $customImgMap = [];
        $custom = NavFlyout::raw();
        if (is_array($custom)) {
            if (!empty($custom['groups']) && is_array($custom['groups'])) {
                $groups = $custom['groups'];
            }
            if (!empty($custom['imgMap']) && is_array($custom['imgMap'])) {
                $customImgMap = $custom['imgMap'];
                $imgMap = array_merge($imgMap, $custom['imgMap']);
            }
            if (!empty($custom['links']) && is_array($custom['links'])) {
                $links = $custom['links'];
            }
        }

        // 每组对应的组级图片前缀（remen/aoxin/ouzhou/dongnanya/dongbei/yunnan/hainan/guangdong）
        $groupPrefixes = [];
        foreach ($groups as $gi => $g) {
            $groupPrefixes[$gi] = self::navGroupPrefix(is_array($g) ? $g : []);
        }

        return [
            'groups' => $groups,
            'imgs' => $imgs,
            'imgMap' => $imgMap,
            'customImgMap' => $customImgMap,
            'groupImgs' => $groupImgs,
            'groupPrefixes' => $groupPrefixes,
            'links' => $links,
        ];
    }

    // 导航地名 -> 所属栏目 pid 映射（code_mudi 全量，含新旧两套树；同名取首个归属），供首页弹层链接精确归栏
    public static function navNamePidMap(): array
    {
        $map = [];
        $rows = DB::pdo()->query("SELECT cname, pid FROM code_mudi WHERE cname <> ''")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $name = trim((string)$r['cname']);
            if ($name !== '' && !isset($map[$name])) {
                $map[$name] = (string)$r['pid'];
            }
        }
        return $map;
    }

    // 导航地名 -> 启用中的分类节点（pkid/pid/levels），供首页弹层链接走精确目的地筛选；同名优先叶子目的地、层级深者
    public static function navNameNodeMap(): array
    {
        $pdo = DB::pdo();
        $rows = $pdo->query("SELECT pkid, pid, cname, levels, leaf FROM code_mudi WHERE cname <> '' AND (ishot IS NULL OR ishot = '0')")->fetchAll(PDO::FETCH_ASSOC);
        $map = [];
        $score = function (array $x): int {
            return ((int)$x['leaf'] === 1 ? 2 : 0) + (int)$x['levels'];
        };
        foreach ($rows as $r) {
            $name = trim((string)$r['cname']);
            if ($name === '') {
                continue;
            }
            $cand = ['pkid' => (string)$r['pkid'], 'pid' => (string)$r['pid'], 'levels' => (int)$r['levels']];
            if (!isset($map[$name]) || $score($r) > $score(['leaf' => $r['leaf'], 'levels' => $r['levels']])) {
                $map[$name] = $cand;
            }
        }
        return $map;
    }

    // 公司介绍单页：更新标题与正文（menu_function）
    public static function updatePage(string $pkid, string $cname, string $body): void
    {
        DB::pdo()->prepare("UPDATE menu_function SET cname = ?, newcontent = ? WHERE pkid = ?")
            ->execute([$cname, $body, $pkid]);
    }
}

// 轮播图（FLASH_IMG）：老站 types=top 为首页轮播
class Banner
{
    public static function active(): array
    {
        $st = DB::pdo()->query("SELECT id, title, imgpath, href, types, sortid
            FROM flash_img WHERE types = 'top' ORDER BY sortid DESC, id DESC");
        return $st->fetchAll();
    }

    // 975×90 横幅广告（types='home'，旧版底部长条/排版块兼容）
    public static function home(): array
    {
        $st = DB::pdo()->query("SELECT id, title, imgpath, href, types, sortid
            FROM flash_img WHERE types = 'home' ORDER BY sortid DESC, id DESC");
        return $st->fetchAll();
    }

    // 首页轮播下方五宫格小图（types='hero'）
    public static function hero(): array
    {
        $st = DB::pdo()->query("SELECT id, title, imgpath, href, types, sortid
            FROM flash_img WHERE types = 'hero' ORDER BY sortid DESC, id DESC");
        return $st->fetchAll();
    }

    // ---- 后台写操作（数据下沉；上传、鉴权与跳转仍在后台入口）----

    // 保存轮播：$id>0 更新，否则新增；返回轮播 id
    public static function save(array $fields, int $id = 0): int
    {
        $pdo = DB::pdo();
        if ($id > 0) {
            $set = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($fields)));
            $st = $pdo->prepare("UPDATE flash_img SET $set WHERE id = :id");
            $fields['id'] = $id;
            $st->execute($fields);
            return $id;
        }
        $newId = (int)$pdo->query("SELECT COALESCE(MAX(id),0)+1 FROM flash_img")->fetchColumn();
        $fields['id'] = $newId;
        $cols = implode(', ', array_keys($fields));
        $ph = implode(', ', array_map(fn($k) => ":$k", array_keys($fields)));
        $pdo->prepare("INSERT INTO flash_img ($cols) VALUES ($ph)")->execute($fields);
        return $newId;
    }

    // 删除轮播
    public static function delete(int $id): void
    {
        DB::pdo()->prepare("DELETE FROM flash_img WHERE id = ?")->execute([$id]);
    }
}
