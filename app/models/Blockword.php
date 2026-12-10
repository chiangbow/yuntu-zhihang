<?php
// 自定义屏蔽词库：词由管理员自行录入，前台输出时命中词直接从正文删除
class Blockword
{
    private static ?array $cache = null;

    public static function all(): array
    {
        $st = DB::pdo()->query("SELECT id, word, sortid, created_at FROM sys_blockword ORDER BY sortid ASC, id ASC");
        return $st->fetchAll();
    }

    // 纯词数组（供前台过滤），进程内缓存
    public static function words(): array
    {
        if (self::$cache !== null) return self::$cache;
        $st = DB::pdo()->query("SELECT word FROM sys_blockword");
        self::$cache = array_values(array_filter(array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN))));
        return self::$cache;
    }

    public static function add(string $word): array
    {
        $word = trim($word);
        if ($word === '') return [false, '请填写要屏蔽的词'];
        if (mb_strlen($word) > 50) return [false, '词语过长（不超过 50 字）'];
        $dup = DB::pdo()->prepare("SELECT COUNT(*) FROM sys_blockword WHERE word = ?");
        $dup->execute([$word]);
        if ($dup->fetchColumn() > 0) return [false, '该词已存在'];
        $max = (int)DB::pdo()->query("SELECT COALESCE(MAX(sortid),0) FROM sys_blockword")->fetchColumn();
        DB::pdo()->prepare("INSERT INTO sys_blockword (word, sortid, created_at) VALUES (?,?,?)")
            ->execute([$word, $max + 1, date('Y-m-d H:i:s')]);
        self::$cache = null;
        return [true, ''];
    }

    public static function remove(int $id): void
    {
        DB::pdo()->prepare("DELETE FROM sys_blockword WHERE id = ?")->execute([$id]);
        self::$cache = null;
    }

    // 批量删除：仅按合法 id 删除，返回删除条数
    public static function bulkRemove(array $ids): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($v) => $v > 0)));
        if (!$ids) return 0;
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = DB::pdo()->prepare("DELETE FROM sys_blockword WHERE id IN ($in)");
        $st->execute($ids);
        self::$cache = null;
        return $st->rowCount();
    }

    // 批量入库：库内已有与本次重复的跳过，返回 [added, dup]
    public static function bulkAdd(array $words): array
    {
        $exist = array_map('strval', DB::pdo()->query("SELECT word FROM sys_blockword")->fetchAll(PDO::FETCH_COLUMN));
        $seen = [];
        $added = 0;
        $dup = 0;
        $max = (int)DB::pdo()->query("SELECT COALESCE(MAX(sortid),0) FROM sys_blockword")->fetchColumn();
        $now = date('Y-m-d H:i:s');
        $ins = DB::pdo()->prepare("INSERT INTO sys_blockword (word, sortid, created_at) VALUES (?,?,?)");
        foreach ($words as $w) {
            $w = trim((string)$w);
            if ($w === '' || mb_strlen($w) > 50) continue;
            if (in_array($w, $exist, true) || isset($seen[$w])) { $dup++; continue; }
            $seen[$w] = true;
            $max++;
            $ins->execute([$w, $max, $now]);
            $added++;
        }
        self::$cache = null;
        return ['added' => $added, 'dup' => $dup];
    }
}
