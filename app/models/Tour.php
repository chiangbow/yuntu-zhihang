<?php
// 线路模型（PRO_DATA）
class Tour
{
    // 按栏目取线路列表，parentid=栏目码（CK01 国际 / CK02 国内 / CK03 地接 / CK06 签证）
    public static function bySection(string $pkid, int $limit = 0, int $offset = 0): array
    {
        $vis = TourSchedule::frontVisibleWhere('pro_data.id');
        $sql = "SELECT id, parentid, title, twotitle, newsdate, imgpath, addressz, addressg, tianshu, qujian, fengge, jibie
                FROM pro_data WHERE parentid = ? AND {$vis} ORDER BY sortid ASC, id DESC";
        if ($limit > 0) {
            $sql .= " LIMIT $limit";
            if ($offset > 0) $sql .= " OFFSET $offset";
        }
        $st = DB::pdo()->prepare($sql);
        $st->execute([$pkid]);
        return $st->fetchAll();
    }

    public static function countBySection(string $pkid): int
    {
        $vis = TourSchedule::frontVisibleWhere('pro_data.id');
        $st = DB::pdo()->prepare("SELECT COUNT(*) FROM pro_data WHERE parentid = ? AND {$vis}");
        $st->execute([$pkid]);
        return (int)$st->fetchColumn();
    }

    // 首页签证等栏目：按发布日期倒序（新的在前），对应老站 order by newsdate desc
    public static function bySectionDate(string $pkid, int $limit = 0): array
    {
        $vis = TourSchedule::frontVisibleWhere('pro_data.id');
        $sql = "SELECT id, parentid, title, twotitle, newsdate, imgpath, addressz, addressg, tianshu, qujian, fengge, jibie
                FROM pro_data WHERE parentid = ? AND {$vis} ORDER BY newsdate DESC, id DESC";
        if ($limit > 0) $sql .= " LIMIT $limit";
        $st = DB::pdo()->prepare($sql);
        $st->execute([$pkid]);
        return $st->fetchAll();
    }

    // 首页国内板块：按二级目的地(addressg)分组，每组取 newsdate 最新一条，按传入顺序返回；
    // 某目的地无线路则跳过，不占位空卡。
    public static function latestByDestinations(string $pkid, array $dests): array
    {
        $out = [];
        $vis = TourSchedule::frontVisibleWhere('pro_data.id');
        $st = DB::pdo()->prepare("SELECT id, parentid, title, twotitle, newsdate, imgpath, addressz, addressg, tianshu, qujian, fengge, jibie
            FROM pro_data WHERE parentid = ? AND addressg = ? AND {$vis} ORDER BY newsdate DESC, id DESC LIMIT 1");
        foreach ($dests as $d) {
            $d = trim($d);
            if ($d === '') continue;
            $st->execute([$pkid, $d]);
            $row = $st->fetch();
            if ($row) $out[] = $row;
        }
        return $out;
    }

    // 分页取栏目线路
    // 带筛选的分页：关键词(标题/目的地)、价格区间、出发地
    public static function search(array $q, int $page, int $size = 20): array
    {
        $where = [];
        $params = [];
        $where[] = TourSchedule::frontVisibleWhere('pro_data.id');
        if (!empty($q['pkid'])) { $where[] = 'parentid = ?'; $params[] = $q['pkid']; }
        if (!empty($q['mudidi'])) { $where[] = 'addressz = ?'; $params[] = $q['mudidi']; }
        if (!empty($q['dest'])) { $where[] = '(title LIKE ? OR addressz LIKE ?)'; $params[] = "%{$q['dest']}%"; $params[] = "%{$q['dest']}%"; }
        if (!empty($q['from']) && $q['from'] !== '没有限制') { $where[] = 'chufa = ?'; $params[] = $q['from']; }
        if (!empty($q['zhuti']) && $q['zhuti'] !== '没有限制') { $where[] = 'fengge = ?'; $params[] = $q['zhuti']; }
        if (!empty($q['price']) && $q['price'] !== '没有限制') {
            [$lo, $hi] = self::priceRange($q['price']);
            if ($lo !== null) { $where[] = 'CAST(qujian AS INTEGER) >= ?'; $params[] = $lo; }
            if ($hi !== null) { $where[] = 'CAST(qujian AS INTEGER) <= ?'; $params[] = $hi; }
        }
        $ws = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
        $offset = ($page - 1) * $size;
        $st = DB::pdo()->prepare("SELECT id,parentid,title,twotitle,newsdate,imgpath,addressz,addressg,tianshu,qujian,fengge,jibie,chufa
            FROM pro_data $ws ORDER BY sortid ASC, id DESC LIMIT $size OFFSET $offset");
        $st->execute($params);
        return $st->fetchAll();
    }

    public static function countSearch(array $q): int
    {
        $where = [];
        $params = [];
        $where[] = TourSchedule::frontVisibleWhere('pro_data.id');
        if (!empty($q['pkid'])) { $where[] = 'parentid = ?'; $params[] = $q['pkid']; }
        if (!empty($q['mudidi'])) { $where[] = 'addressz = ?'; $params[] = $q['mudidi']; }
        if (!empty($q['dest'])) { $where[] = '(title LIKE ? OR addressz LIKE ?)'; $params[] = "%{$q['dest']}%"; $params[] = "%{$q['dest']}%"; }
        if (!empty($q['from']) && $q['from'] !== '没有限制') { $where[] = 'chufa = ?'; $params[] = $q['from']; }
        if (!empty($q['zhuti']) && $q['zhuti'] !== '没有限制') { $where[] = 'fengge = ?'; $params[] = $q['zhuti']; }
        if (!empty($q['price']) && $q['price'] !== '没有限制') {
            [$lo, $hi] = self::priceRange($q['price']);
            if ($lo !== null) { $where[] = 'CAST(qujian AS INTEGER) >= ?'; $params[] = $lo; }
            if ($hi !== null) { $where[] = 'CAST(qujian AS INTEGER) <= ?'; $params[] = $hi; }
        }
        $ws = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
        $st = DB::pdo()->prepare("SELECT COUNT(*) FROM pro_data $ws");
        $st->execute($params);
        return (int)$st->fetchColumn();
    }

    private static function priceRange(string $label): array
    {
        return match ($label) {
            '2000元以下' => [0, 1999],
            '2000--3000元' => [2000, 3000],
            '3001--5000元' => [3001, 5000],
            '5001--8000元' => [5001, 8000],
            '8000--12000元' => [8001, 12000],
            '12000--50000元' => [12001, 50000],
            default => [null, null],
        };
    }

    public static function pageBySection(string $pkid, int $page, int $size = 20): array
    {
        $vis = TourSchedule::frontVisibleWhere('pro_data.id');
        $offset = ($page - 1) * $size;
        $st = DB::pdo()->prepare("SELECT id, parentid, title, twotitle, newsdate, imgpath, addressz, addressg, tianshu, qujian, fengge, jibie
            FROM pro_data WHERE parentid = ? AND {$vis} ORDER BY sortid ASC, id DESC LIMIT $size OFFSET $offset");
        $st->execute([$pkid]);
        return $st->fetchAll();
    }

    // 按栏目 + 目的地一级分类(pkid)分组取线路，每组 limit 条，供首页 Tab 使用
    public static function byRegions(string $pkid, array $regions, int $limit = 6): array
    {
        $out = [];
        $vis = TourSchedule::frontVisibleWhere('pro_data.id');
        $st = DB::pdo()->prepare("SELECT id,parentid,title,qujian,addressz FROM pro_data
            WHERE parentid = ? AND addressz = ? AND {$vis} ORDER BY newsdate DESC LIMIT $limit");
        foreach ($regions as $rg) {
            $st->execute([$pkid, $rg['pkid']]);
            $out[$rg['pkid']] = $st->fetchAll();
        }
        return $out;
    }

    // 按区域一级分类分组取线路（老站 Tourism.aspx：每组 top 5，按 newsdate desc）
    public static function groupByRegions(string $pkid, array $regions, int $limit = 5): array
    {
        $out = [];
        $vis = TourSchedule::frontVisibleWhere('pro_data.id');
        $st = DB::pdo()->prepare("SELECT id,parentid,title,addressz,addressg,qujian,imgpath
            FROM pro_data WHERE parentid = ? AND addressz = ? AND {$vis} ORDER BY newsdate DESC, id DESC LIMIT $limit");
        foreach ($regions as $rg) {
            $st->execute([$pkid, $rg['pkid']]);
            $out[$rg['pkid']] = ['region' => $rg, 'lines' => $st->fetchAll()];
        }
        return $out;
    }

    // 栏目分组列表：保留大区分组(addressz)，组内按目的地(addressg)去重，
    // 每个目的地只保留 newsdate 最新一条；其余线路进该组「更多」。
    public static function groupByRegionsDestLatest(string $pkid, array $regions): array
    {
        $out = [];
        $vis = TourSchedule::frontVisibleWhere('pro_data.id');
        $st = DB::pdo()->prepare("SELECT id,parentid,title,addressz,addressg,qujian,imgpath,newsdate
            FROM pro_data WHERE parentid = ? AND addressz = ? AND {$vis} ORDER BY newsdate DESC, id DESC");
        foreach ($regions as $rg) {
            $st->execute([$pkid, $rg['pkid']]);
            $seen = []; $lines = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $g = trim((string)$row['addressg']);
                if ($g === '' || isset($seen[$g])) continue;
                $seen[$g] = true;
                $lines[] = $row;
            }
            $out[$rg['pkid']] = ['region' => $rg, 'lines' => $lines];
        }
        return $out;
    }

    // 按 addressz 分组取线路（签证页 Visas.aspx：整组列出，按 newsdate desc）
    public static function groupByAddressz(string $pkid, array $groups): array
    {
        $out = [];
        $vis = TourSchedule::frontVisibleWhere('pro_data.id');
        $st = DB::pdo()->prepare("SELECT id,parentid,title,addressz,addressg,qujian,imgpath
            FROM pro_data WHERE parentid = ? AND addressz = ? AND {$vis} ORDER BY newsdate DESC, id DESC");
        foreach ($groups as $g) {
            $st->execute([$pkid, $g['pkid']]);
            $out[$g['pkid']] = ['region' => $g, 'lines' => $st->fetchAll()];
        }
        return $out;
    }

    // 国际/国内/周边栏目分组列表：按二级 addressz 分组，组内推荐位优先、不足用本二级最新线路补足到 $limit 条。
    // 仅查询层排序补足，不写推荐位；LEFT JOIN tuijian 后推荐在前、普通在后，GROUP BY 去重。
    public static function groupBySectionRecommend(string $pkid, array $regions, int $limit = 16): array
    {
        $out = [];
        $vis = TourSchedule::frontVisibleWhere('p.id');
        $st = DB::pdo()->prepare("SELECT p.id,p.parentid,p.title,p.twotitle,p.addressz,p.addressg,p.qujian,p.imgpath,p.newsdate,
                MAX(CASE WHEN o.othertype='tuijian' THEN 1 ELSE 0 END) AS is_rec,
                MIN(o.sortid) AS rec_sort
            FROM pro_data p
            LEFT JOIN pro_data_other o ON o.pid = p.id AND o.othertype='tuijian'
            WHERE p.parentid = ? AND p.addressz = ? AND {$vis}
            GROUP BY p.id
            ORDER BY is_rec DESC, rec_sort DESC, p.newsdate DESC, p.id DESC
            LIMIT " . (int)$limit);
        foreach ($regions as $rg) {
            $st->execute([$pkid, $rg['pkid']]);
            $lines = $st->fetchAll(PDO::FETCH_ASSOC);
            if (!$lines) continue; // 无线路的板块不渲染空组（迁移后 CK01 国家较多）
            $out[$rg['pkid']] = ['region' => $rg, 'lines' => $lines];
        }
        return $out;
    }

    // 复刻老站 TourismList.aspx：按区域/主题/关键词/价格筛选并分页（推荐优先、newsdate desc，每页 15）
    // listtype: mudidi=目的地(addressz/addressg 前缀) / zhuti=主题(fengge 前缀) / tourism=关键词+价格
    public static function filter(array $q, int $page, int $size = 15): array
    {
        [$where, $params] = self::filterWhere($q);
        $offset = ($page - 1) * $size;
        $ws = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
        $st = DB::pdo()->prepare("SELECT pro_data.id,pro_data.parentid,pro_data.title,pro_data.addressz,pro_data.addressg,pro_data.qujian,pro_data.fengge,pro_data.imgpath,pro_data.bigimgpath,pro_data.twotitle,pro_data.tags,pro_data.chufa,pro_data.tianshu,
                MAX(CASE WHEN o.othertype='tuijian' THEN 1 ELSE 0 END) AS is_rec,
                MIN(CASE WHEN o.othertype='tuijian' THEN o.sortid END) AS rec_sort,
                MAX(CASE WHEN o.othertype='zhiding' THEN 1 ELSE 0 END) AS is_top,
                MIN(CASE WHEN o.othertype='zhiding' THEN o.sortid END) AS top_sort
            FROM pro_data
            LEFT JOIN pro_data_other o ON o.pid = pro_data.id AND o.othertype IN ('tuijian','zhiding')
            $ws
            GROUP BY pro_data.id
            ORDER BY is_top DESC, top_sort DESC, pro_data.newsdate DESC, pro_data.id DESC
            LIMIT $size OFFSET $offset");
        $st->execute($params);
        return $st->fetchAll();
    }

    public static function countFilter(array $q): int
    {
        [$where, $params] = self::filterWhere($q);
        $ws = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
        $st = DB::pdo()->prepare("SELECT COUNT(*) FROM pro_data $ws");
        $st->execute($params);
        return (int)$st->fetchColumn();
    }

    // 关键词全局搜索：普通线路(线路模型排除签证) 标题+目的地 + 地接(ground 栏目) 标题 合并分页
    // 首页快捷搜索栏复用本方法：扩展词(后缀/别名) + 文本 LIKE + 一二三级栏目子孙关联召回 + 相关性排序
    public static function searchMerged(array $q, int $page, int $size = 15): array
    {
        $kw = trim($q['mudidi'] ?? '');
        $words = self::expandSearchKeywords($kw);
        if (!$words) $words = [''];
        [$extra, $exParams] = self::mergedExtra($q);
        [$destOr, $destParams] = self::keywordDestClause($kw);
        [$textClause, $textParams] = self::mergedTextClause($words);
        [$rankClause, $rankParams] = self::mergedRankClause($words, $destParams);
        [$domExSql, $domExParams] = self::domesticGroundExclude($q);
        $domExAnd = $domExSql !== '' ? ' AND ' . $domExSql : '';
        $offset = ($page - 1) * $size;
        $lineIds = Section::idsByModelExceptRole('line', 'visa');
        $lineIn = self::inPlaceholder($lineIds);
        $vis = TourSchedule::frontVisibleWhere('pro_data.id');
        $sql = "SELECT pro_data.id, pro_data.parentid, pro_data.title, pro_data.qujian, pro_data.newsdate, pro_data.imgpath, pro_data.bigimgpath, pro_data.twotitle, pro_data.tags, pro_data.chufa, pro_data.addressg, pro_data.tianshu,
                       (SELECT COUNT(*) FROM pro_data_other o WHERE o.pid = pro_data.id AND o.othertype = 'zhiding') AS is_top,
                       'tour' AS src
            FROM pro_data
            WHERE pro_data.parentid IN ($lineIn)
              AND ($textClause $destOr) $extra $domExAnd
              AND {$vis}
            ORDER BY $rankClause,
                     (SELECT COUNT(*) FROM pro_data_other o WHERE o.pid = pro_data.id AND o.othertype = 'zhiding') DESC,
                     pro_data.newsdate DESC, pro_data.id DESC
            LIMIT $size OFFSET $offset";
        $st = DB::pdo()->prepare($sql);
        // 占位符顺序：parentid IN → 文本 LIKE → 关联表 OR → extra → 国内排除周边 → ORDER BY 排序权重
        $params = array_merge($lineIds, $textParams, $destParams, $exParams, $domExParams, $rankParams);
        $st->execute($params);
        return $st->fetchAll();
    }

    public static function countMerged(array $q): int
    {
        $kw = trim($q['mudidi'] ?? '');
        $words = self::expandSearchKeywords($kw);
        if (!$words) $words = [''];
        [$extra, $exParams] = self::mergedExtra($q);
        [$destOr, $destParams] = self::keywordDestClause($kw);
        [$textClause, $textParams] = self::mergedTextClause($words);
        $lineIds = Section::idsByModelExceptRole('line', 'visa');
        $lineIn = self::inPlaceholder($lineIds);
        $vis = TourSchedule::frontVisibleWhere('pro_data.id');
        [$domExSql, $domExParams] = self::domesticGroundExclude($q);
        $domExAnd = $domExSql !== '' ? ' AND ' . $domExSql : '';
        $st = DB::pdo()->prepare("SELECT COUNT(*) FROM pro_data
            WHERE pro_data.parentid IN ($lineIn) AND ($textClause $destOr) $extra $domExAnd AND {$vis}");
        $st->execute(array_merge($lineIds, $textParams, $destParams, $exParams, $domExParams));
        return (int)$st->fetchColumn();
    }

    // 栏目码集合转 SQL IN 占位符；空集合回退不可匹配的 '0'
    private static function inPlaceholder(array $ids): string
    {
        if (!$ids) return "'0'";
        return implode(',', array_fill(0, count($ids), '?'));
    }

    // 联合搜索中线路侧附带的价格/天数/主题/出发地筛选（地接无这些字段，不参与）
    private static function mergedExtra(array $q): array
    {
        $where = [];
        $params = [];
        if (!empty($q['zhuti']) && $q['zhuti'] !== '') { $where[] = 'fengge = ?'; $params[] = $q['zhuti']; }
        if (!empty($q['from']) && $q['from'] !== '没有限制' && $q['from'] !== '') { $where[] = 'chufa = ?'; $params[] = $q['from']; }
        if (!empty($q['price']) && $q['price'] !== '0--0' && str_contains($q['price'], '--')) {
            [$lo, $hi] = explode('--', $q['price']);
            if ($lo !== '') { $where[] = 'CAST(qujian AS REAL) >= ?'; $params[] = (float)$lo; }
            if ($hi !== '') { $where[] = 'CAST(qujian AS REAL) <= ?'; $params[] = (float)$hi; }
        }
        if (!empty($q['days']) && $q['days'] !== '0--0' && str_contains($q['days'], '--')) {
            [$dlo, $dhi] = explode('--', $q['days']);
            if ($dlo !== '') { $where[] = 'CAST(tianshu AS REAL) >= ?'; $params[] = (float)$dlo; }
            if ($dhi !== '') { $where[] = 'CAST(tianshu AS REAL) <= ?'; $params[] = (float)$dhi; }
        }
        return [$where ? (' AND ' . implode(' AND ', $where)) : '', $params];
    }

    // 取目的地节点及其全部子孙 pkid（含自身），用于关联表筛选时“调上级展开子孙”
    private static function nodeDescendantIds(string $pkid): array
    {
        $pdo = DB::pdo();
        $ids = [$pkid];
        $stack = [$pkid];
        while ($stack) {
            $cur = array_pop($stack);
            $st = $pdo->prepare("SELECT pkid FROM code_mudi WHERE parentid = ?");
            $st->execute([$cur]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $child) {
                $ids[] = $child;
                $stack[] = $child;
            }
        }
        return array_values(array_unique($ids));
    }

    // 首页快捷搜索：关键词扩展（行政后缀归一 + 少量旅游别名），提升“带后缀/异写”地名的召回
    private static function expandSearchKeywords(string $kw): array
    {
        $kw = trim($kw);
        if ($kw === '') return [];
        $words = [$kw];
        // 行政后缀归一：输入带后缀而库内多为短名（大理市→大理、海南省→海南、香港特别行政区→香港）
        $suffixes = ['特别行政区', '自治区', '自治州', '地区', '省', '市', '盟'];
        foreach ($suffixes as $suf) {
            $len = mb_strlen($suf);
            if (mb_strlen($kw) > $len && mb_substr($kw, -$len) === $suf) {
                $short = mb_substr($kw, 0, -$len);
                if (mb_strlen($short) >= 2) $words[] = $short;
                break;
            }
        }
        // 少量高频旅游别名双向扩展（可按需扩充）
        $alias = [
            '首尔' => ['汉城'], '汉城' => ['首尔'],
            '普吉' => ['普吉岛'], '普吉岛' => ['普吉'],
            '巴厘岛' => ['峇里岛'], '峇里岛' => ['巴厘岛'],
        ];
        if (isset($alias[$kw])) {
            foreach ($alias[$kw] as $a) $words[] = $a;
        }
        $out = [];
        foreach ($words as $w) {
            $w = trim($w);
            if ($w !== '' && mb_strlen($w) <= 30 && !in_array($w, $out, true)) $out[] = $w;
        }
        return array_slice($out, 0, 5);
    }

    // 关键词文本匹配片段：标题/目的地地址(addressg/addressz) 对每个扩展词 OR LIKE
    private static function mergedTextClause(array $words): array
    {
        $parts = [];
        $params = [];
        foreach ($words as $w) {
            $like = '%' . $w . '%';
            $parts[] = '(pro_data.title LIKE ? OR pro_data.addressg LIKE ? OR pro_data.addressz LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        return [implode(' OR ', $parts), $params];
    }

    // 相关性排序权重：标题命中(0) > 目的地字段命中(1) > 关联栏目召回(2) > 其他(3)；同级由推荐位/时间兜底
    private static function mergedRankClause(array $words, array $destIds): array
    {
        $titleParts = [];
        $titleParams = [];
        $addrParts = [];
        $addrParams = [];
        foreach ($words as $w) {
            $like = '%' . $w . '%';
            $titleParts[] = 'pro_data.title LIKE ?';
            $titleParams[] = $like;
            $addrParts[] = '(pro_data.addressg LIKE ? OR pro_data.addressz LIKE ?)';
            $addrParams[] = $like;
            $addrParams[] = $like;
        }
        $rank = 'CASE WHEN (' . implode(' OR ', $titleParts) . ') THEN 0'
              . ' WHEN (' . implode(' OR ', $addrParts) . ') THEN 1';
        $params = array_merge($titleParams, $addrParams);
        if ($destIds) {
            $ph = implode(',', array_fill(0, count($destIds), '?'));
            $rank .= ' WHEN pro_data.id IN (SELECT tour_id FROM pro_data_destination WHERE node_pkid IN (' . $ph . ')) THEN 2';
            $params = array_merge($params, $destIds);
        }
        $rank .= ' ELSE 3 END';
        return [$rank, $params];
    }

    // 关键词命中目的地节点名时，经多对多关联表召回其子孙节点下的线路（与导航点击口径一致）；支持扩展词
    private static function keywordDestClause(string $kw): array
    {
        $words = self::expandSearchKeywords($kw);
        if (!$words) return ['', []];
        $pdo = DB::pdo();
        $hit = [];
        foreach ($words as $w) {
            $st = $pdo->prepare("SELECT pkid FROM code_mudi WHERE pid IN ('CK01','CK02') AND cname LIKE ?");
            $st->execute(['%' . $w . '%']);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $pk) $hit[$pk] = true;
        }
        if (!$hit) return ['', []];
        $ids = [];
        foreach (array_keys($hit) as $pk) {
            foreach (self::nodeDescendantIds($pk) as $d) { $ids[$d] = true; }
        }
        $ids = array_keys($ids);
        if (!$ids) return ['', []];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $frag = " OR pro_data.id IN (SELECT tour_id FROM pro_data_destination WHERE node_pkid IN ($ph))";
        return [$frag, $ids];
    }

    // 保存线路时自动维护目的地关联（CK01/CK02）：addressz 主归属必挂 + addressg/title 包含匹配启用节点；
    // 与阶段3 历史回填同口径。保存即按最新字段重建（source=auto），无需后台人工勾选。
    public static function autoLinkDestinations(int $tourId, string $pid, string $addressz, string $addressg, string $title): int
    {
        if ($tourId <= 0 || !in_array($pid, ['CK01', 'CK02'], true)) return 0;
        $pdo = DB::pdo();
        $linked = [];

        // 1) 主归属 addressz（节点存在且同栏目，含停用节点校验）
        $az = trim($addressz);
        if ($az !== '') {
            $azSt = $pdo->prepare("SELECT pid FROM code_mudi WHERE pkid = ? LIMIT 1");
            $azSt->execute([$az]);
            $azPid = $azSt->fetchColumn();
            if ($azPid !== false && (string)$azPid === $pid) {
                $linked[$az] = true;
            }
        }

        // 2) 文本包含匹配同栏目启用节点（名称≥2字，多城可挂）
        $hay = trim($addressg . ' ' . $title);
        if ($hay !== '') {
            $nSt = $pdo->prepare("SELECT pkid, cname FROM code_mudi WHERE pid = ? AND (ishot IS NULL OR ishot = '0')");
            $nSt->execute([$pid]);
            foreach ($nSt->fetchAll(PDO::FETCH_ASSOC) as $n) {
                $nm = trim((string)$n['cname']);
                if ($nm !== '' && mb_strlen($nm) >= 2 && mb_strpos($hay, $nm) !== false) {
                    $linked[(string)$n['pkid']] = true;
                }
            }
        }

        // 重建该线路关联（自动口径）
        $pdo->prepare("DELETE FROM pro_data_destination WHERE tour_id = ?")->execute([$tourId]);
        if ($linked) {
            $ignoreKw = DB::isMysql() ? 'INSERT IGNORE INTO' : 'INSERT OR IGNORE INTO';
            $ins = $pdo->prepare("$ignoreKw pro_data_destination(tour_id, node_pkid, source) VALUES(?, ?, 'auto')");
            foreach (array_keys($linked) as $pk) {
                $ins->execute([$tourId, $pk]);
            }
        }
        return count($linked);
    }

    private static function filterWhere(array $q): array
    {
        $where = [];
        $params = [];
        // #307 前台列表统一排除“配过班期但全部过期”的线路（从未配班期的线路/签证不受影响）
        $where[] = TourSchedule::frontVisibleWhere('pro_data.id');
        $type = $q['listtype'] ?? 'tourism';
        $pid = trim($q['pkid'] ?? '');
        $parent = trim($q['parentid'] ?? '');
        // CK03 周边为前台聚合入口：线路已统一归属国内栏目 CK02，查询栏目上下文归一到 CK02，
        // 避免 tourism/zhuti/栏目兜底仍按 parentid='CK03' 过滤导致结果为空（目的地筛选走关联表，不受影响）。
        // $isGround 保留“原始栏目是周边聚合”的标记，供下方默认浏览叠加周边辐射省份过滤。
        $isGround = ($pid !== '' && class_exists('Section') && Section::roleOf($pid) === 'ground');
        if ($isGround) {
            $pid = Section::pkidByRole('domestic', 'CK02');
        }
        $lineIds = Section::idsByModelExceptRole('line', 'visa');
        $lineIn = self::inPlaceholder($lineIds);

        if ($type === 'mudidi' && $parent !== '') {
            // 目的地筛选：CK01/CK02 以 pro_data_destination 关联表为准（调上级展开子孙、调三级只显关联城市）；
            // CK03 周边 / CK06 签证等非关联栏目沿用 addressz 精确匹配，保持原行为。
            $node = DB::pdo()->prepare("SELECT pid, levels, parentid FROM code_mudi WHERE pkid = ? LIMIT 1");
            $node->execute([$parent]);
            $n = $node->fetch(PDO::FETCH_ASSOC);
            if ($n && in_array($n['pid'], ['CK01', 'CK02'], true)) {
                $ids = self::nodeDescendantIds($parent);
                if ($ids) {
                    $in = implode(',', array_fill(0, count($ids), '?'));
                    $where[] = "pro_data.id IN (SELECT tour_id FROM pro_data_destination WHERE node_pkid IN ($in))";
                    foreach ($ids as $did) { $params[] = $did; }
                } else {
                    $where[] = '1=0';
                }
            } elseif ($n) {
                // CK03 周边根 / CK06 签证大区等：addressz 直接存该 pkid
                $where[] = 'addressz = ?'; $params[] = $parent;
            } elseif (preg_match('/^M\d+$/', $parent)) {
                // 兜底：M+数字 pkid 精确匹配
                $where[] = 'addressz = ?'; $params[] = $parent;
            } elseif (strlen($parent) === 3) {
                // 老站：3 位编码走 addressz 前缀匹配
                $where[] = 'addressz LIKE ?'; $params[] = $parent . '%';
            } else {
                // 纯文本地名：addressg 前缀匹配
                $where[] = 'addressg LIKE ?'; $params[] = $parent . '%';
            }
        } elseif ($type === 'zhuti' && $parent !== '') {
            $where[] = 'fengge LIKE ?'; $params[] = $parent . '%';
        } else {
            // tourism：有关键词时跨普通线路全局匹配；无关键词的栏目/区域浏览保留栏目上下文
            if (!empty($q['mudidi'])) {
                $where[] = "parentid IN ($lineIn)";
                $params = array_merge($lineIds, $params);
            } elseif ($pid !== '' && (in_array($pid, $lineIds, true) || (class_exists('Section') && Section::roleOf($pid) === 'visa'))) {
                // CK06 签证为独立 visa 模型（不在 lineIds 内），默认浏览必须精确限定 parentid=CK06，避免兜底成 CK01/CK02 国内国际线路
                $where[] = 'parentid = ?'; $params[] = $pid;
            } else {
                $where[] = "parentid IN ($lineIn)";
                $params = array_merge($lineIds, $params);
            }
            if (!empty($q['mudidi'])) {
                $kw = '%' . $q['mudidi'] . '%';
                $sql = '(addressg LIKE ? OR addressz LIKE ? OR title LIKE ?)';
                $params[] = $kw; $params[] = $kw; $params[] = $kw;
                // 关键词命中 CK01/CK02 分类名时，展开该节点子孙并经关联表召回（与导航筛选同口径）
                $nodeIds = [];
                $ns = DB::pdo()->prepare("SELECT pkid FROM code_mudi WHERE pid IN ('CK01','CK02') AND cname LIKE ?");
                $ns->execute([$kw]);
                foreach ($ns->fetchAll(PDO::FETCH_COLUMN) as $npk) {
                    foreach (self::nodeDescendantIds($npk) as $did) { $nodeIds[$did] = true; }
                }
                if ($nodeIds) {
                    $in = implode(',', array_fill(0, count($nodeIds), '?'));
                    $sql .= " OR pro_data.id IN (SELECT tour_id FROM pro_data_destination WHERE node_pkid IN ($in))";
                    foreach (array_keys($nodeIds) as $nid) { $params[] = $nid; }
                }
                $where[] = $sql;
            }
        }
        // 栏目兜底（区域/主题筛选时限定当前栏目）
        if ($pid !== '' && $type !== 'tourism') {
            $where[] = 'parentid = ?'; $params[] = $pid;
        }
        // 价格区间 0--0 表示不限；形如 2000--3000
        if (!empty($q['price']) && $q['price'] !== '0--0' && str_contains($q['price'], '--')) {
            [$lo, $hi] = explode('--', $q['price']);
            if ($lo !== '') { $where[] = 'CAST(qujian AS REAL) >= ?'; $params[] = (float)$lo; }
            if ($hi !== '') { $where[] = 'CAST(qujian AS REAL) <= ?'; $params[] = (float)$hi; }
        }
        // 行程天数区间 0--0 表示不限；从 "5/90天/12" 中提取数字比较
        if (!empty($q['days']) && $q['days'] !== '0--0' && str_contains($q['days'], '--')) {
            [$dlo, $dhi] = explode('--', $q['days']);
            if ($dlo !== '') { $where[] = "CAST(tianshu AS REAL) >= ?"; $params[] = (float)$dlo; }
            if ($dhi !== '') { $where[] = "CAST(tianshu AS REAL) <= ?"; $params[] = (float)$dhi; }
        }
        // 度假主题（fengge 编码精确匹配）
        if (!empty($q['zhuti']) && $q['zhuti'] !== '') {
            $where[] = 'fengge = ?';
            $params[] = $q['zhuti'];
        }
        // 出发地精确匹配
        if (!empty($q['from']) && $q['from'] !== '没有限制' && $q['from'] !== '') {
            $where[] = 'chufa = ?'; $params[] = $q['from'];
        }
        // CK03 周边聚合栏目：默认浏览（无目的地 chips、无关键词）只显示后台「其他设置-周边辐射省份」
        // 勾选省份（如北京/天津/河北）的线路；点具体省份 chips 走上方 mudidi 关联表筛选，关键词搜索走 searchMerged，均不在此叠加。
        if ($isGround && $type === 'tourism' && $parent === '' && empty($q['mudidi'])) {
            $groundCfg = class_exists('Menu') ? Menu::groundConfig() : [];
            $groundProvs = [];
            if (is_array($groundCfg) && !empty($groundCfg['enabled']) && !empty($groundCfg['provinces']) && is_array($groundCfg['provinces'])) {
                foreach ($groundCfg['provinces'] as $gp) {
                    $gp = trim((string)$gp);
                    if ($gp !== '') { $groundProvs[$gp] = true; }
                }
            }
            if ($groundProvs) {
                $provList = array_keys($groundProvs);
                // 省份自身（addressz 存省 pkid）+ 子孙节点（关联表召回城市级关联），两口径 OR 合并防漏
                $nodeIds = [];
                foreach ($provList as $gp) {
                    foreach (self::nodeDescendantIds($gp) as $nid) { $nodeIds[$nid] = true; }
                }
                $nodeList = array_keys($nodeIds);
                $phProv = implode(',', array_fill(0, count($provList), '?'));
                $phNode = implode(',', array_fill(0, count($nodeList), '?'));
                $where[] = "(pro_data.addressz IN ($phProv) OR pro_data.id IN (SELECT tour_id FROM pro_data_destination WHERE node_pkid IN ($phNode)))";
                foreach ($provList as $gp) { $params[] = $gp; }
                foreach ($nodeList as $nid) { $params[] = $nid; }
            }
        }
        // 国内 CK02 列表数据层排除周边 CK03 辐射省份（与筛选 chips 隐藏口径一致）
        [$domExSql, $domExParams] = self::domesticGroundExclude($q);
        if ($domExSql !== '') {
            $where[] = $domExSql;
            $params = array_merge($params, $domExParams);
        }
        return [$where, $params];
    }

    // 周边辐射省份排除片段（国内栏目 / 首页国内板块共用同一口径）：
    // 仅当 ground_province_config.enabled=1 且 hide_domestic=1 且配置了省份时生效；
    // 线路 addressz 命中勾选省份(省码)，或目的地关联表命中省份及其子孙城市节点，任一即视为周边线路并排除；
    // addressz 为 NULL 不误排。$alias 为线路主表别名（列表查询用 pro_data，首页推荐用 p）。
    public static function groundExcludeClause(string $alias = 'pro_data'): array
    {
        $cfg = class_exists('Menu') ? Menu::groundConfig() : [];
        if (!is_array($cfg) || empty($cfg['enabled']) || empty($cfg['hide_domestic'])
            || empty($cfg['provinces']) || !is_array($cfg['provinces'])) {
            return ['', []];
        }
        $provs = [];
        foreach ($cfg['provinces'] as $p) {
            $p = trim((string)$p);
            if ($p !== '') { $provs[$p] = true; }
        }
        if (!$provs) {
            return ['', []];
        }
        $nodeIds = [];
        foreach (array_keys($provs) as $gp) {
            foreach (self::nodeDescendantIds($gp) as $nid) { $nodeIds[$nid] = true; }
        }
        $provList = array_keys($provs);
        $nodeList = array_keys($nodeIds);
        $phProv = implode(',', array_fill(0, count($provList), '?'));
        $phNode = implode(',', array_fill(0, count($nodeList), '?'));
        $a = $alias !== '' ? $alias . '.' : '';
        // addressz 命中省/子孙，或目的地关联表命中，任一即视为周边线路；addressz 为 NULL 不误排
        $sql = "({$a}addressz IS NULL OR {$a}addressz NOT IN ($phProv))"
             . " AND {$a}id NOT IN (SELECT tour_id FROM pro_data_destination WHERE node_pkid IN ($phNode))";
        return [$sql, array_merge($provList, $nodeList)];
    }

    // 国内栏目(CK02)数据层排除周边聚合(CK03)辐射省份线路：与 Menu::regions 筛选 chips 隐藏、
    // ground_province_config.hide_domestic 口径一致；关键词全局搜索(无 raw_pkid)不排除，仅栏目内国内搜索排除。
    private static function domesticGroundExclude(array $q): array
    {
        $kw = trim($q['mudidi'] ?? '');
        // 有关键词走搜索合并：仅栏目内显式 CK02(raw_pkid) 排除，首页全局搜索(无 pkid)不排除；
        // 无关键词的列表浏览按当前栏目上下文（/list 默认 CK02 也算国内）排除。
        $ctxPid = $kw !== '' ? trim($q['raw_pkid'] ?? '') : trim($q['pkid'] ?? '');
        if ($ctxPid === '' || !class_exists('Section') || Section::roleOf($ctxPid) !== 'domestic') {
            return ['', []];
        }
        return self::groundExcludeClause('pro_data');
    }

    // 判断一条线路是否属于周边聚合(CK03)辐射集合：与 CK03 列表召回(filterWhere ground 块)同口径——
    // 线路 addressz 命中后台勾选省份(省码)，或目的地关联表命中省份及其子孙城市节点。
    // 用于详情页「任何入口都统一走周边模板」；只看 enabled+provinces，不依赖 hide_domestic（国内列表隐藏与详情归属是两件事）。
    public static function isGroundTour(int $id, ?array $row = null): bool
    {
        if ($id <= 0) {
            return false;
        }
        $cfg = class_exists('Menu') ? Menu::groundConfig() : [];
        if (!is_array($cfg) || empty($cfg['enabled']) || empty($cfg['provinces']) || !is_array($cfg['provinces'])) {
            return false;
        }
        $provList = [];
        foreach ($cfg['provinces'] as $p) {
            $p = trim((string)$p);
            if ($p !== '') { $provList[$p] = true; }
        }
        if (!$provList) {
            return false;
        }
        $provList = array_keys($provList);

        // 1) 线路自身 addressz 命中辐射省份（省码）；控制器已传 $row 时直接用，避免重复查库
        if ($row !== null) {
            if (!empty($row['addressz']) && in_array((string)$row['addressz'], $provList, true)) {
                return true;
            }
        } else {
            $st = DB::pdo()->prepare("SELECT addressz FROM pro_data WHERE id = ? LIMIT 1");
            $st->execute([$id]);
            $az = (string)$st->fetchColumn();
            if ($az !== '' && in_array($az, $provList, true)) {
                return true;
            }
        }

        // 2) 目的地关联表命中省份或其子孙城市节点（双口径 OR，防 addressz 存城市码/仅关联召回漏判）
        $nodeIds = [];
        foreach ($provList as $gp) {
            foreach (self::nodeDescendantIds($gp) as $nid) {
                $nodeIds[$nid] = true;
            }
        }
        $nodeList = array_keys($nodeIds);
        if (!$nodeList) {
            return false;
        }
        $ph = implode(',', array_fill(0, count($nodeList), '?'));
        $st = DB::pdo()->prepare("SELECT 1 FROM pro_data_destination WHERE tour_id = ? AND node_pkid IN ($ph) LIMIT 1");
        $st->execute(array_merge([$id], $nodeList));
        return (bool)$st->fetchColumn();
    }

    public static function find(int $id): ?array
    {
        $st = DB::pdo()->prepare("SELECT * FROM pro_data WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    // 线路附表多图（PRO_DATA_IMG），仅返回文件存在的图
    public static function images(int $tourId): array
    {
        $st = DB::pdo()->prepare("SELECT imgpath, cname FROM pro_data_img WHERE parentid = ? ORDER BY sortid ASC, id ASC");
        $st->execute([$tourId]);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $path = (string)$r['imgpath'];
            if ($path === '') continue;
            if (!preg_match('/\.(png|jpe?g|gif|webp)$/i', $path)) continue;
            if (is_file(__DIR__ . '/../../public/' . ltrim($path, '/'))) {
                $out[] = $r;
            }
        }
        return $out;
    }

    // 签证/线路附件（申请表、资料表 Word/PDF 等）
    public static function files(int $tourId): array
    {
        $st = DB::pdo()->prepare("SELECT id, fname, fpath FROM pro_data_file WHERE parentid = ? ORDER BY sortid ASC, id ASC");
        $st->execute([$tourId]);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $path = (string)$r['fpath'];
            if ($path === '') continue;
            $out[] = $r;
        }
        return $out;
    }

    // 首页推荐线路（老站“推荐线路”，取最新若干条）
    // 附表历史存在重复 pid 与已删除线路悬挂记录，此处按 pid 去重并内连接过滤悬挂
    public static function recommend(int $limit = 13): array
    {
        $visP = TourSchedule::frontVisibleWhere('p.id');
        $st = DB::pdo()->prepare("SELECT p.id, p.parentid, p.title, p.twotitle, p.newsdate, p.imgpath, p.addressz, MIN(o.sortid) AS sortid
            FROM pro_data_other o INNER JOIN pro_data p ON p.id = o.pid
            WHERE o.othertype = 'tuijian' AND {$visP}
            GROUP BY p.id
            ORDER BY sortid DESC, p.id ASC LIMIT $limit");
        $st->execute();
        $rows = $st->fetchAll();
        if (!$rows) {
            // 兜底：附表缺失时取最新线路
            $vis = TourSchedule::frontVisibleWhere('pro_data.id');
            $st2 = DB::pdo()->prepare("SELECT id, parentid, title, twotitle, newsdate, imgpath, addressz
                FROM pro_data WHERE {$vis} ORDER BY sortid ASC, id DESC LIMIT $limit");
            $st2->execute();
            $rows = $st2->fetchAll();
        }
        return $rows;
    }

    // 首页板块推荐线路：按栏目 parentid 取 tuijian 推荐位（严格推荐，不做“无推荐取最新”兜底），每板块 $limit 条。
    // $excludeGround=true 时（首页「国内旅游」板块）按 hide_domestic 口径排除自定义周边辐射省份线路，
    // 避免周边线路（物理挂在 CK02、经 pro_data_destination 关联周边节点）混入国内板块。
    public static function recommendBySection(string $pid, int $limit = 8, bool $excludeGround = false): array
    {
        $visP = TourSchedule::frontVisibleWhere('p.id');
        $groundSql = '';
        $groundParams = [];
        if ($excludeGround) {
            [$groundSql, $groundParams] = self::groundExcludeClause('p');
            if ($groundSql !== '') {
                $groundSql = ' AND ' . $groundSql;
            }
        }
        $st = DB::pdo()->prepare("SELECT p.id, p.parentid, p.title, p.twotitle, p.newsdate, p.imgpath, p.addressz, p.qujian, MIN(o.sortid) AS sortid
            FROM pro_data_other o INNER JOIN pro_data p ON p.id = o.pid
            WHERE o.othertype = 'tuijian' AND p.parentid = ? AND {$visP}{$groundSql}
            GROUP BY p.id
            ORDER BY sortid DESC, p.id ASC LIMIT " . (int)$limit);
        // 占位符顺序：p.parentid=? 在前，groundExcludeClause 的 ? 在后（visP 为纯 SQL 片段无参数）
        $st->execute(array_merge([$pid], $groundParams));
        return $st->fetchAll();
    }

    // 首页「周边旅游」板块：按后台勾选的周边辐射省份（CK02 省节点）及其子孙城市，经目的地关联表取推荐线路；
    // 未配置省份时回退 CK03 栏目推荐位（兼容迁移前/旧环境）。
    public static function recommendByGround(int $limit = 8): array
    {
        $cfg = [];
        try {
            $raw = class_exists('Setting') ? (string)Setting::get('ground_province_config', '') : '';
            $cfg = $raw !== '' ? json_decode($raw, true) : [];
        } catch (\Throwable $e) {
            $cfg = [];
        }
        $provs = [];
        if (is_array($cfg) && !empty($cfg['enabled']) && !empty($cfg['provinces']) && is_array($cfg['provinces'])) {
            foreach ($cfg['provinces'] as $p) { $p = trim((string)$p); if ($p !== '') $provs[$p] = true; }
        }
        if (!$provs) {
            return self::recommendBySection('CK03', $limit);
        }
        $nodeIds = [];
        foreach (array_keys($provs) as $p) {
            foreach (self::nodeDescendantIds($p) as $d) { $nodeIds[$d] = true; }
        }
        if (!$nodeIds) return [];
        $in = implode(',', array_fill(0, count($nodeIds), '?'));
        $visP = TourSchedule::frontVisibleWhere('p.id');
        $sql = "SELECT p.id, p.parentid, p.title, p.twotitle, p.newsdate, p.imgpath, p.addressz, p.qujian, MIN(o.sortid) AS sortid
            FROM pro_data_other o INNER JOIN pro_data p ON p.id = o.pid
            WHERE o.othertype = 'tuijian' AND p.parentid = 'CK02' AND {$visP}
              AND p.id IN (SELECT tour_id FROM pro_data_destination WHERE node_pkid IN ($in))
            GROUP BY p.id
            ORDER BY sortid DESC, p.id ASC LIMIT " . (int)$limit;
        $st = DB::pdo()->prepare($sql);
        $st->execute(array_keys($nodeIds));
        return $st->fetchAll();
    }

    // 提取价格：老站价格散落在 qujian / qianzhengprice 等字段，列表红字展示用
    public static function priceOf(array $row): string
    {
        foreach (['qujian', 'qianzhengprice'] as $f) {
            if (!empty($row[$f]) && preg_match('/\d+/', $row[$f], $m)) {
                return '￥' . $m[0];
            }
        }
        return '';
    }

    // ---- 后台写操作（数据下沉；上传、表单校验与鉴权仍在后台入口）----

    // 保存线路：$id>0 更新，否则新增；返回线路 id
    public static function save(array $fields, int $id = 0): int
    {
        $pdo = DB::pdo();
        if ($id > 0) {
            $set = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($fields)));
            $st = $pdo->prepare("UPDATE pro_data SET $set WHERE id = :id");
            $fields['id'] = $id;
            $st->execute($fields);
            return $id;
        }
        $newId = (int)$pdo->query("SELECT COALESCE(MAX(id),0)+1 FROM pro_data")->fetchColumn();
        $fields['id'] = $newId;
        $fields['newsdate'] = date('Y-m-d H:i:s');
        $cols = implode(', ', array_keys($fields));
        $ph = implode(', ', array_map(fn($k) => ":$k", array_keys($fields)));
        $pdo->prepare("INSERT INTO pro_data ($cols) VALUES ($ph)")->execute($fields);
        return $newId;
    }

    // 追加线路多图
    public static function addImage(int $tourId, string $cname, string $path): void
    {
        $maxSort = (int)DB::pdo()->query("SELECT COALESCE(MAX(sortid),0) FROM pro_data_img WHERE parentid=" . $tourId)->fetchColumn();
        DB::pdo()->prepare("INSERT INTO pro_data_img(parentid,cname,imgpath,sortid) VALUES (?,?,?,?)")
            ->execute([$tourId, $cname, $path, $maxSort + 1]);
    }

    // 追加线路附件（Word/PDF）
    public static function addFile(int $tourId, string $fname, string $path): void
    {
        $maxSort = (int)DB::pdo()->query("SELECT COALESCE(MAX(sortid),0) FROM pro_data_file WHERE parentid=" . $tourId)->fetchColumn();
        DB::pdo()->prepare("INSERT INTO pro_data_file(parentid,fname,fpath,sortid) VALUES (?,?,?,?)")
            ->execute([$tourId, $fname, $path, $maxSort + 1]);
    }

    public static function deleteImage(int $imgId): void
    {
        DB::pdo()->prepare("DELETE FROM pro_data_img WHERE id = ?")->execute([$imgId]);
    }

    public static function deleteFile(int $fileId): void
    {
        DB::pdo()->prepare("DELETE FROM pro_data_file WHERE id = ?")->execute([$fileId]);
    }

    // 删除线路并联动清理多图、附件、推荐位
    public static function delete(int $id): void
    {
        $pdo = DB::pdo();
        $pdo->prepare("DELETE FROM pro_data WHERE id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM pro_data_img WHERE parentid = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM pro_data_file WHERE parentid = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM pro_data_other WHERE pid = ?")->execute([$id]);
    }

    public static function deleteBatch(array $ids): void
    {
        foreach ($ids as $tid) {
            self::delete((int)$tid);
        }
    }

    // 批量改归属栏目：跨栏目搬迁。$regionPkid 非空则归到目标栏目下该大区、三级目的地记 $subName；
    // 大区留空则清空原栏目分类（字典按栏目隔离，避免旧栏目编码悬空）。返回实际移动条数
    public static function moveBatch(array $ids, string $targetPkid, string $regionPkid = '', string $subName = ''): int
    {
        $pdo = DB::pdo();
        $ids = array_filter(array_map('intval', $ids), fn($x) => $x > 0);
        if (!$ids || $targetPkid === '') return 0;
        $in = implode(',', $ids);
        if ($regionPkid !== '') {
            $st = $pdo->prepare("UPDATE pro_data SET parentid = ?, addressz = ?, addressg = ? WHERE id IN ($in)");
            $st->execute([$targetPkid, $regionPkid, $subName]);
        } else {
            $st = $pdo->prepare("UPDATE pro_data SET parentid = ?, addressz = '', addressg = '' WHERE id IN ($in)");
            $st->execute([$targetPkid]);
        }
        return (int)$pdo->query('SELECT changes()')->fetchColumn();
    }

    // 设置/取消首页推荐位
    public static function setRecommend(int $id, bool $on): void
    {
        $pdo = DB::pdo();
        $pdo->prepare("DELETE FROM pro_data_other WHERE pid = ? AND othertype='tuijian'")->execute([$id]);
        if ($on) {
            $maxSort = (int)$pdo->query("SELECT COALESCE(MAX(sortid),0) FROM pro_data_other")->fetchColumn();
            $pdo->prepare("INSERT INTO pro_data_other(pid,othertype,sortid,addtime) VALUES (?,?,?,?)")
                ->execute([$id, 'tuijian', $maxSort + 1, date('Y-m-d H:i:s')]);
        }
    }

    // 设置/取消线路置顶（pro_data_other othertype=zhiding；列表排序置顶优先于推荐）
    public static function setTop(int $id, bool $on): void
    {
        $pdo = DB::pdo();
        $pdo->prepare("DELETE FROM pro_data_other WHERE pid = ? AND othertype='zhiding'")->execute([$id]);
        if ($on) {
            $maxSort = (int)$pdo->query("SELECT COALESCE(MAX(sortid),0) FROM pro_data_other WHERE othertype='zhiding'")->fetchColumn();
            $pdo->prepare("INSERT INTO pro_data_other(pid,othertype,sortid,addtime) VALUES (?,?,?,?)")
                ->execute([$id, 'zhiding', $maxSort + 1, date('Y-m-d H:i:s')]);
        }
    }
}
