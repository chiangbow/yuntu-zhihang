<?php
// 资讯模型（NEWS_DATA + NEWS_DATA_PAGE）
class News
{
    public static function countBySection(string $pkid): int
    {
        $st = DB::pdo()->prepare("SELECT COUNT(*) FROM news_data WHERE parentid = ?");
        $st->execute([$pkid]);
        return (int)$st->fetchColumn();
    }

    public static function pageBySection(string $pkid, int $page, int $size = 15): array
    {
        $offset = ($page - 1) * $size;
        $st = DB::pdo()->prepare("SELECT id, parentid, title, author, newsdate, source, label
                FROM news_data WHERE parentid = ? ORDER BY sortid ASC, id DESC LIMIT $size OFFSET $offset");
        $st->execute([$pkid]);
        return $st->fetchAll();
    }

    // 栏目中文名：从 section 配置读取，未知栏目回退“资讯”
    public static function sectionName(string $pkid): string
    {
        return Section::name($pkid, '资讯');
    }

    public static function find(int $id): ?array
    {
        $st = DB::pdo()->prepare("SELECT * FROM news_data WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) return null;
        $ps = DB::pdo()->prepare("SELECT newcontent FROM news_data_page WHERE pid = ? ORDER BY pages ASC");
        $ps->execute([$id]);
        $row['pages'] = $ps->fetchAll(PDO::FETCH_COLUMN);
        return $row;
    }

    // 首页实时动态（role=live 栏目）：首条置顶
    public static function liveTop(): ?array
    {
        $pkid = Section::pkidByRole('live', 'CK08');
        $st = DB::pdo()->prepare("SELECT id, parentid, title, newsdate FROM news_data
            WHERE parentid = ? ORDER BY newsdate DESC, id DESC LIMIT 1");
        $st->execute([$pkid]);
        return $st->fetch() ?: null;
    }

    // 首页实时动态：排除首条后取 top N（对应老站 RepeaterShishi）
    public static function liveRest(int $limit = 8): array
    {
        $pkid = Section::pkidByRole('live', 'CK08');
        $top = self::liveTop();
        $sql = "SELECT id, parentid, title, newsdate FROM news_data WHERE parentid = ?";
        $params = [$pkid];
        if ($top) { $sql .= " AND id <> ?"; $params[] = $top['id']; }
        $sql .= " ORDER BY newsdate DESC, id DESC LIMIT $limit";
        $st = DB::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public static function bySection(string $pkid, int $limit = 10): array
    {
        $st = DB::pdo()->prepare("SELECT id, parentid, title, newsdate FROM news_data
            WHERE parentid = ? ORDER BY newsdate DESC, id DESC LIMIT $limit");
        $st->execute([$pkid]);
        return $st->fetchAll();
    }

    // ---- 后台写操作（数据下沉；上传、表单校验与鉴权仍在后台入口）----

    // 保存资讯：$id>0 更新，否则新增；同步重写分页正文；返回资讯 id
    public static function save(array $fields, string $body, int $id = 0): int
    {
        $pdo = DB::pdo();
        if ($id > 0) {
            $set = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($fields)));
            $st = $pdo->prepare("UPDATE news_data SET $set WHERE id = :id");
            $fields['id'] = $id;
            $st->execute($fields);
            $pdo->prepare("DELETE FROM news_data_page WHERE pid = ?")->execute([$id]);
            $pdo->prepare("INSERT INTO news_data_page (pid,sortid,pages,newcontent) VALUES (?,1,1,?)")->execute([$id, $body]);
            return $id;
        }
        $newId = (int)$pdo->query("SELECT COALESCE(MAX(id),0)+1 FROM news_data")->fetchColumn();
        $fields['id'] = $newId;
        $fields['newsdate'] = date('Y-m-d H:i:s');
        $cols = implode(', ', array_keys($fields));
        $ph = implode(', ', array_map(fn($k) => ":$k", array_keys($fields)));
        $pdo->prepare("INSERT INTO news_data ($cols) VALUES ($ph)")->execute($fields);
        $pdo->prepare("INSERT INTO news_data_page (pid,sortid,pages,newcontent) VALUES (?,1,1,?)")->execute([$newId, $body]);
        return $newId;
    }

    // 删除资讯并联动清理分页正文
    public static function delete(int $id): void
    {
        $pdo = DB::pdo();
        $pdo->prepare("DELETE FROM news_data WHERE id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM news_data_page WHERE pid = ?")->execute([$id]);
    }

    public static function deleteBatch(array $ids): void
    {
        foreach ($ids as $id) {
            self::delete((int)$id);
        }
    }

    // 批量改归属栏目：仅更新 parentid，返回实际移动条数
    public static function moveBatch(array $ids, string $targetPkid): int
    {
        $pdo = DB::pdo();
        $ids = array_filter(array_map('intval', $ids), fn($x) => $x > 0);
        if (!$ids || $targetPkid === '') return 0;
        $in = implode(',', $ids);
        $st = $pdo->prepare("UPDATE news_data SET parentid = ? WHERE id IN ($in)");
        $st->execute([$targetPkid]);
        return (int)$pdo->query('SELECT changes()')->fetchColumn();
    }
}
