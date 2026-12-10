<?php
// 后台固定功能菜单排序：mkey 对应后台 action，sortid 控制左侧菜单顺序
class AdminMenu
{
    const DEFAULTS = [
        'orders'     => '订单管理',
        'banners'    => '图片/轮播',
        'recommend'  => '推荐线路',
        'members'    => '会员管理',
        'about'      => '公司介绍',
        'blockwords' => '屏蔽词管理',
    ];

    public static function all(): array
    {
        self::ensureSeed();
        return DB::pdo()->query("SELECT * FROM admin_menu ORDER BY sortid ASC, mkey ASC")->fetchAll();
    }

    // 表为空时按默认顺序预置 6 个固定功能项
    public static function ensureSeed(): void
    {
        $pdo = DB::pdo();
        $cnt = (int)$pdo->query("SELECT COUNT(*) FROM admin_menu")->fetchColumn();
        if ($cnt > 0) return;
        $i = 10;
        $st = $pdo->prepare("INSERT INTO admin_menu (mkey, cname, sortid, enabled) VALUES (?, ?, ?, 1)");
        foreach (self::DEFAULTS as $key => $name) {
            $st->execute([$key, $name, $i]);
            $i += 10;
        }
    }

    // 与上/下相邻项交换排序值；dir: up | down
    public static function move(string $key, string $dir): bool
    {
        $pdo = DB::pdo();
        $rows = self::all();
        $keys = array_column($rows, 'mkey');
        $idx = array_search($key, $keys, true);
        if ($idx === false) return false;
        $swap = $dir === 'up' ? $idx - 1 : $idx + 1;
        if ($swap < 0 || $swap >= count($rows)) return false;
        $a = $rows[$idx];
        $b = $rows[$swap];
        $pdo->prepare("UPDATE admin_menu SET sortid = ? WHERE mkey = ?")->execute([$b['sortid'], $a['mkey']]);
        $pdo->prepare("UPDATE admin_menu SET sortid = ? WHERE mkey = ?")->execute([$a['sortid'], $b['mkey']]);
        return true;
    }
}
