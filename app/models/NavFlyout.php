<?php
// 首页左侧导航弹层（八组）后台可视化配置：仅超级管理员可改。
// 存储：sys_setting.k = navflyout_config，值为 JSON：
//   groups : 八组文字结构（title/pid/global/panel/hot[]/photos[]/subs[['t','l[]']]）
//   imgMap : 地名 => 相对 public 的图片路径（后台上传，uploads/navflyout/...）
//   links  : 地名 => 自定义跳转 URL（留空则前台按地名自动匹配栏目）
// 前台 Menu::navConfig() 读取本配置覆盖内置默认；无配置时完全回退代码内置八组。
class NavFlyout
{
    const KEY = 'navflyout_config';
    const MAX_GROUPS = 12;
    const MAX_HOT = 24;
    const MAX_PHOTOS = 60;
    const MAX_SUBS = 12;
    const MAX_SUB_ITEMS = 40;
    const MAX_LINKS = 200;
    const MAX_NAME_LEN = 30;
    const MAX_URL_LEN = 300;
    const PID_WHITELIST = ['', 'CK01', 'CK02', 'CK03'];

    // 读取原始配置数组；未保存或 JSON 损坏返回 null
    public static function raw(): ?array
    {
        $v = Setting::get(self::KEY, null);
        if ($v === null || $v === '') return null;
        $d = json_decode((string)$v, true);
        return is_array($d) ? $d : null;
    }

    public static function groups(): ?array
    {
        $r = self::raw();
        $g = $r['groups'] ?? null;
        return (is_array($g) && $g) ? $g : null;
    }

    public static function imgMap(): array
    {
        $r = self::raw();
        return isset($r['imgMap']) && is_array($r['imgMap']) ? $r['imgMap'] : [];
    }

    public static function links(): array
    {
        $r = self::raw();
        return isset($r['links']) && is_array($r['links']) ? $r['links'] : [];
    }

    // 文本拆分为地名数组：换行/中英文逗号/顿号/分号/制表符分隔；去空、去重、限长
    public static function parseLines(string $raw, int $max = 60): array
    {
        $parts = preg_split('/[\r\n,，、;；\t]+/u', $raw) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $p = trim(strip_tags((string)$p));
            if ($p === '') continue;
            if (mb_strlen($p, 'UTF-8') > self::MAX_NAME_LEN) {
                $p = mb_substr($p, 0, self::MAX_NAME_LEN, 'UTF-8');
            }
            if (!isset($out[$p])) $out[$p] = true;
            if (count($out) >= $max) break;
        }
        return array_keys($out);
    }

    private static function cleanName(string $v): string
    {
        $v = trim(strip_tags($v));
        $v = preg_replace('/\s+/u', ' ', $v) ?? $v;
        if (mb_strlen($v, 'UTF-8') > self::MAX_NAME_LEN) {
            $v = mb_substr($v, 0, self::MAX_NAME_LEN, 'UTF-8');
        }
        return $v;
    }

    // 清洗后台提交的 groups（控制器已按组组装为关联数组列表）
    public static function sanitizeGroups($in): array
    {
        if (!is_array($in)) return [];
        $out = [];
        foreach ($in as $g) {
            if (!is_array($g)) continue;
            $title = self::cleanName((string)($g['title'] ?? ''));
            $panel = self::cleanName((string)($g['panel'] ?? ''));
            $pid = (string)($g['pid'] ?? '');
            if (!in_array($pid, self::PID_WHITELIST, true)) $pid = '';
            $global = !empty($g['global']);

            $hotRaw = $g['hot'] ?? '';
            $photosRaw = $g['photos'] ?? '';
            $hot = self::parseLines(is_array($hotRaw) ? implode("\n", $hotRaw) : (string)$hotRaw, self::MAX_HOT);
            $photos = self::parseLines(is_array($photosRaw) ? implode("\n", $photosRaw) : (string)$photosRaw, self::MAX_PHOTOS);

            $subs = [];
            $rawSubs = $g['subs'] ?? [];
            if (is_array($rawSubs)) {
                foreach ($rawSubs as $sub) {
                    if (!is_array($sub)) continue;
                    $t = self::cleanName((string)($sub['t'] ?? ''));
                    $lRaw = $sub['l'] ?? '';
                    $l = self::parseLines(is_array($lRaw) ? implode("\n", $lRaw) : (string)$lRaw, self::MAX_SUB_ITEMS);
                    if ($t === '' && !$l) continue;
                    $subs[] = ['t' => $t, 'l' => $l];
                    if (count($subs) >= self::MAX_SUBS) break;
                }
            }

            // 组标题与内容全空则丢弃
            if ($title === '' && $panel === '' && !$hot && !$photos && !$subs) continue;

            $out[] = [
                'title' => $title,
                'pid' => $pid,
                'global' => $global,
                'panel' => $panel,
                'hot' => $hot,
                'photos' => $photos,
                'subs' => $subs,
            ];
            if (count($out) >= self::MAX_GROUPS) break;
        }
        return $out;
    }

    // 仅更新 groups，保留已存 imgMap / links
    public static function saveGroups(array $groups): void
    {
        $cur = self::raw() ?: [];
        $cur['groups'] = self::sanitizeGroups($groups);
        if (!isset($cur['imgMap']) || !is_array($cur['imgMap'])) $cur['imgMap'] = [];
        if (!isset($cur['links']) || !is_array($cur['links'])) $cur['links'] = [];
        Setting::set(self::KEY, json_encode($cur, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    // 保存某地名的上传图片映射；$relPath 为 admin_upload_image 返回的 uploads/navflyout/... 相对路径
    public static function saveImg(string $name, string $relPath): void
    {
        $name = self::cleanName($name);
        $relPath = trim($relPath);
        if ($name === '' || $relPath === '') return;
        if (!preg_match('#^uploads/navflyout/[A-Za-z0-9_.\-]+\.(jpg|jpeg|png|gif|webp)$#i', $relPath)) return;
        $cur = self::raw() ?: [];
        $cur['imgMap'] = isset($cur['imgMap']) && is_array($cur['imgMap']) ? $cur['imgMap'] : [];
        $cur['imgMap'][$name] = $relPath;
        if (!isset($cur['groups']) || !is_array($cur['groups'])) $cur['groups'] = [];
        if (!isset($cur['links']) || !is_array($cur['links'])) $cur['links'] = [];
        Setting::set(self::KEY, json_encode($cur, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public static function removeImg(string $name): void
    {
        $name = self::cleanName($name);
        if ($name === '') return;
        $cur = self::raw();
        if (!$cur || !isset($cur['imgMap'][$name])) return;
        unset($cur['imgMap'][$name]);
        Setting::set(self::KEY, json_encode($cur, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    // 校验自定义链接：仅允许站内相对路径（/ 开头且非 //）或 http(s) 完整网址
    private static function sanitizeUrl(string $url): string
    {
        $url = trim(strip_tags($url));
        if ($url === '') return '';
        if (mb_strlen($url, 'UTF-8') > self::MAX_URL_LEN) $url = mb_substr($url, 0, self::MAX_URL_LEN, 'UTF-8');
        if (preg_match('#^https?://#i', $url)) return $url;
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) return $url;
        return '';
    }

    // $links 为 [地名 => url] 关联数组
    public static function saveLinks(array $links): void
    {
        $clean = [];
        foreach ($links as $name => $url) {
            $name = self::cleanName((string)$name);
            $url = self::sanitizeUrl((string)$url);
            if ($name === '' || $url === '') continue;
            $clean[$name] = $url;
            if (count($clean) >= self::MAX_LINKS) break;
        }
        $cur = self::raw() ?: [];
        $cur['links'] = $clean;
        if (!isset($cur['groups']) || !is_array($cur['groups'])) $cur['groups'] = [];
        if (!isset($cur['imgMap']) || !is_array($cur['imgMap'])) $cur['imgMap'] = [];
        Setting::set(self::KEY, json_encode($cur, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    // 恢复内置默认：删除后台配置键（已上传图片文件保留在服务器，不物理删除）
    public static function reset(): void
    {
        DB::pdo()->prepare("DELETE FROM sys_setting WHERE k = ?")->execute([self::KEY]);
    }

    // ---- 周边目的地一键同步（C2）：按后台「其他设置-周边辐射省份」生成弹层「周边目的地」地名 ----

    // 当前周边辐射范围的地名清单：辐射省（按配置顺序）+ 省下属城市节点（按 parentid/sortid），去重限量。
    // 口径与 CK03 周边聚合召回一致（Menu::groundNodeIds），保证同步后的词点进去有结果。
    public static function groundSyncNames(): array
    {
        $cfg = class_exists('Menu') ? Menu::groundConfig() : [];
        if (empty($cfg['enabled']) || empty($cfg['provinces']) || !is_array($cfg['provinces'])) return [];
        $provPks = [];
        foreach ($cfg['provinces'] as $p) {
            $p = trim((string)$p);
            if ($p !== '') $provPks[$p] = true;
        }
        if (!$provPks) return [];
        $ids = class_exists('Menu') ? Menu::groundNodeIds() : [];
        $allPks = array_keys($ids);
        if (!$allPks) return [];
        $pdo = DB::pdo();
        $ph = implode(',', array_fill(0, count($allPks), '?'));
        $st = $pdo->prepare("SELECT pkid,cname,levels,parentid,sortid FROM code_mudi WHERE pkid IN ($ph) AND (ishot IS NULL OR ishot = '0')");
        $st->execute($allPks);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        $provName = [];
        $cityRows = [];
        $seen = [];
        foreach ($rows as $r) {
            $nm = trim((string)($r['cname'] ?? ''));
            if ($nm === '' || isset($seen[$nm])) continue;
            if (isset($provPks[(string)$r['pkid']])) {
                $provName[(string)$r['pkid']] = $nm;
                $seen[$nm] = true;
            } else {
                $cityRows[] = $r;
            }
        }
        $out = [];
        foreach (array_keys($provPks) as $pk) {
            if (isset($provName[$pk])) $out[] = $provName[$pk];
        }
        usort($cityRows, function ($a, $b) {
            $c = strcmp((string)($a['parentid'] ?? ''), (string)($b['parentid'] ?? ''));
            if ($c !== 0) return $c;
            $c = ((int)($a['sortid'] ?? 0)) <=> ((int)($b['sortid'] ?? 0));
            if ($c !== 0) return $c;
            return ((int)($a['id'] ?? 0)) <=> ((int)($b['id'] ?? 0));
        });
        foreach ($cityRows as $r) {
            $nm = trim((string)($r['cname'] ?? ''));
            if ($nm !== '' && !isset($seen[$nm])) { $seen[$nm] = true; $out[] = $nm; }
        }
        return array_slice($out, 0, self::MAX_SUB_ITEMS);
    }

    // 在八组结构中定位标题含「周边」的二级文字分组（当前为组#0「周边目的地」）。
    // 唯一命中返回 found=true；零个或多个返回 found=false（多个时由后台提示人工处理，不自动写）。
    public static function findGroundSub(array $groups): array
    {
        $matches = [];
        foreach ($groups as $gi => $g) {
            if (!is_array($g) || empty($g['subs']) || !is_array($g['subs'])) continue;
            foreach ($g['subs'] as $si => $sub) {
                if (!is_array($sub)) continue;
                $t = (string)($sub['t'] ?? '');
                if ($t !== '' && mb_strpos($t, '周边') !== false) {
                    $matches[] = ['gi' => $gi, 'si' => $si, 'title' => $t, 'sub' => $sub];
                }
            }
        }
        if (count($matches) === 1) {
            return ['found' => true, 'multi' => false, 'gi' => $matches[0]['gi'], 'si' => $matches[0]['si'], 'title' => $matches[0]['title'], 'sub' => $matches[0]['sub']];
        }
        return ['found' => false, 'multi' => count($matches) > 1, 'matches' => $matches];
    }

    // 用当前周边辐射地名覆盖目标「周边」二级分组的 l；仅改这一个 sub，其余组/图片/链接原样保留。
    // 无自定义配置时以系统内置八组为基底（与前台 Menu::navConfig 回退一致），同步即固化为后台配置。
    public static function syncGroundSub(): array
    {
        $cur = self::raw();
        if (!is_array($cur) || empty($cur['groups']) || !is_array($cur['groups'])) {
            $baseGroups = class_exists('Menu') ? (Menu::navConfig()['groups'] ?? []) : [];
            $cur = ['groups' => $baseGroups, 'imgMap' => [], 'links' => []];
        }
        $target = self::findGroundSub($cur['groups']);
        if (!$target['found']) {
            return ['ok' => false, 'reason' => $target['multi'] ? 'multiple' : 'notfound'];
        }
        $names = self::groundSyncNames();
        if (!$names) return ['ok' => false, 'reason' => 'nonames'];
        $gi = (int)$target['gi'];
        $si = (int)$target['si'];
        $old = isset($cur['groups'][$gi]['subs'][$si]['l']) && is_array($cur['groups'][$gi]['subs'][$si]['l'])
            ? $cur['groups'][$gi]['subs'][$si]['l'] : [];
        $clean = self::parseLines(implode("\n", $names), self::MAX_SUB_ITEMS);
        $cur['groups'][$gi]['subs'][$si]['l'] = $clean;
        if (!isset($cur['imgMap']) || !is_array($cur['imgMap'])) $cur['imgMap'] = [];
        if (!isset($cur['links']) || !is_array($cur['links'])) $cur['links'] = [];
        Setting::set(self::KEY, json_encode($cur, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return ['ok' => true, 'gi' => $gi, 'si' => $si, 'old' => $old, 'new' => $clean];
    }
}
