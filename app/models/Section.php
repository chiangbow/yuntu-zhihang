<?php
// 栏目元数据模型（section 表）：CMS 栏目配置中枢
// model: line=线路(pro_data) / news=资讯(news_data) / page=单页(menu_function)
class Section
{
    public static function all(): array
    {
        return DB::pdo()->query("SELECT * FROM section ORDER BY sortid ASC, pkid ASC")->fetchAll();
    }

    // 前台导航可见栏目（仅顶层）
    public static function navList(): array
    {
        return DB::pdo()->query("SELECT * FROM section WHERE in_nav = 1 AND visible = 1
            AND (parentid = '0' OR parentid = '' OR parentid IS NULL)
            ORDER BY sortid ASC, pkid ASC")->fetchAll();
    }

    public static function find(string $pkid): ?array
    {
        $st = DB::pdo()->prepare("SELECT * FROM section WHERE pkid = ?");
        $st->execute([$pkid]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function name(string $pkid, string $default = '栏目'): string
    {
        $row = self::find($pkid);
        return $row ? (string)$row['cname'] : $default;
    }

    public static function byModel(string $model, bool $onlyVisible = true): array
    {
        $sql = "SELECT * FROM section WHERE model = ?";
        if ($onlyVisible) $sql .= " AND visible = 1";
        $sql .= " ORDER BY sortid ASC, pkid ASC";
        $st = DB::pdo()->prepare($sql);
        $st->execute([$model]);
        return $st->fetchAll();
    }

    public static function idsByModel(string $model, bool $onlyVisible = true): array
    {
        return array_column(self::byModel($model, $onlyVisible), 'pkid');
    }

    // 某模型下排除指定 role 的栏目码（如线路搜索排除签证栏目）
    public static function idsByModelExceptRole(string $model, string $exceptRole, bool $onlyVisible = true): array
    {
        $out = [];
        foreach (self::byModel($model, $onlyVisible) as $s) {
            if (($s['role'] ?? '') !== $exceptRole) $out[] = $s['pkid'];
        }
        return $out;
    }

    public static function exists(string $pkid): bool
    {
        return self::find($pkid) !== null;
    }

    // 栏目所属业务模型；未知栏目回退 null
    public static function modelOf(string $pkid): ?string
    {
        $row = self::find($pkid);
        return $row ? $row['model'] : null;
    }

    // 特殊用途标识（visa/domestic/ground/live 等）；空字符串为普通栏目
    public static function roleOf(string $pkid): string
    {
        $row = self::find($pkid);
        return $row ? (string)($row['role'] ?? '') : '';
    }

    // 按 role 取栏目（如实时资讯 live、地接 ground）；无则 null
    public static function findByRole(string $role): ?array
    {
        $st = DB::pdo()->prepare("SELECT * FROM section WHERE role = ? AND visible = 1 ORDER BY sortid ASC LIMIT 1");
        $st->execute([$role]);
        $row = $st->fetch();
        return $row ?: null;
    }

    // 按 role 取栏目码；无则回退给定默认码
    public static function pkidByRole(string $role, string $default = ''): string
    {
        $row = self::findByRole($role);
        return $row ? $row['pkid'] : $default;
    }

    // 后台可授权栏目：line + news 模型，返回 [pkid => cname]
    public static function adminSectionNames(): array
    {
        $out = [];
        foreach (self::byModel('line') as $s) { $out[$s['pkid']] = $s['cname']; }
        foreach (self::byModel('news') as $s) { $out[$s['pkid']] = $s['cname']; }
        return $out;
    }

    // ---- 后台写操作（数据下沉；鉴权与跳转仍在后台入口）----

    // 栏目改名 / 排序 / 导航显隐 / 启停 / 首页资讯区显隐；同步前台导航菜单名称
    public static function saveMeta(string $pkid, string $cname, int $sortid, int $inNav, int $visible, int $homeShow = 0): void
    {
        $pdo = DB::pdo();
        $pdo->prepare("UPDATE section SET cname = ?, sortid = ?, in_nav = ?, visible = ?, home_show = ? WHERE pkid = ?")
            ->execute([$cname, $sortid, $inNav, $visible, $homeShow, $pkid]);
        $pdo->prepare("UPDATE menu_function SET cname = ? WHERE pkid = ?")->execute([$cname, $pkid]);
    }

    // 新增栏目：生成未占用栏目码，联动写入导航菜单；返回栏目码 pkid
    public static function add(array $fields): string
    {
        $pdo = DB::pdo();
        $pkid = '';
        for ($n = 1; $n <= 99; $n++) {
            $cand = 'CK' . str_pad((string)$n, 2, '0', STR_PAD_LEFT);
            if (!self::exists($cand)) { $pkid = $cand; break; }
        }
        if ($pkid === '') {
            $n = 100;
            while (self::exists('CK' . $n)) $n++;
            $pkid = 'CK' . $n;
        }
        $model = $fields['model'] === 'news' ? 'news' : 'line';
        $route = $model === 'news' ? 'news' : 'tour';
        $filen = $model === 'news' ? 'Newslist.aspx' : 'Tourism.aspx';
        $pdo->prepare("INSERT INTO section (pkid, cname, model, route, filen, role, sortid, in_nav, visible, parentid)
            VALUES (?, ?, ?, ?, ?, '', ?, ?, 1, '0')")
            ->execute([$pkid, $fields['cname'], $model, $route, $filen, $fields['sortid'], $fields['inNav']]);
        $pdo->prepare("INSERT INTO menu_function (pkid, cname, filen, parentid, sortid, levels, leaf)
            VALUES (?, ?, ?, '0', ?, 1, 1)")
            ->execute([$pkid, $fields['cname'], $filen, $fields['sortid']]);
        return $pkid;
    }

    // 栏目下仍有的内容条数（line→pro_data，news→news_data）
    public static function contentCount(string $pkid, string $model): int
    {
        $pdo = DB::pdo();
        if ($model === 'line') {
            $st = $pdo->prepare("SELECT COUNT(*) FROM pro_data WHERE parentid = ?");
        } elseif ($model === 'news') {
            $st = $pdo->prepare("SELECT COUNT(*) FROM news_data WHERE parentid = ?");
        } else {
            return 0;
        }
        $st->execute([$pkid]);
        return (int)$st->fetchColumn();
    }

    // 删除栏目并联动清理导航菜单
    public static function delete(string $pkid): void
    {
        $pdo = DB::pdo();
        $pdo->prepare("DELETE FROM section WHERE pkid = ?")->execute([$pkid]);
        $pdo->prepare("DELETE FROM menu_function WHERE pkid = ?")->execute([$pkid]);
    }

    // 同模型内上移/下移：与相邻项交换排序值
    public static function move(string $pkid, string $dir): void
    {
        $row = self::find($pkid);
        if (!$row) return;
        // 内置功能栏目（如定制旅游 custom）独立成组，需在全局顶层导航序列中上下移动
        if (($row['role'] ?? '') === 'custom' || ($row['model'] ?? '') === 'custom') {
            self::moveTopLevel($pkid, $dir);
            return;
        }
        $siblings = self::byModel($row['model']);
        $keys = array_column($siblings, 'pkid');
        $idx = array_search($pkid, $keys, true);
        if ($idx === false) return;
        $swap = $dir === 'up' ? $idx - 1 : $idx + 1;
        if ($swap < 0 || $swap >= count($siblings)) return;
        $a = $siblings[$idx];
        $b = $siblings[$swap];
        $pdo = DB::pdo();
        $pdo->prepare("UPDATE section SET sortid = ? WHERE pkid = ?")->execute([$b['sortid'], $a['pkid']]);
        $pdo->prepare("UPDATE section SET sortid = ? WHERE pkid = ?")->execute([$a['sortid'], $b['pkid']]);
    }

    // 顶层栏目（parentid 为 0/空）在全局导航序列中上下移动：与相邻顶层栏目交换 sortid
    private static function moveTopLevel(string $pkid, string $dir): void
    {
        $all = DB::pdo()->query("SELECT * FROM section WHERE parentid = '0' OR parentid = '' OR parentid IS NULL ORDER BY sortid ASC, pkid ASC")->fetchAll();
        $keys = array_column($all, 'pkid');
        $idx = array_search($pkid, $keys, true);
        if ($idx === false) return;
        $swap = $dir === 'up' ? $idx - 1 : $idx + 1;
        if ($swap < 0 || $swap >= count($all)) return;
        $a = $all[$idx];
        $b = $all[$swap];
        $pdo = DB::pdo();
        $pdo->prepare("UPDATE section SET sortid = ? WHERE pkid = ?")->execute([$b['sortid'], $a['pkid']]);
        $pdo->prepare("UPDATE section SET sortid = ? WHERE pkid = ?")->execute([$a['sortid'], $b['pkid']]);
    }
}
