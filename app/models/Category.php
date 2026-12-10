<?php
// 目的地分类字典模型（CODE_MUDI）：线路二级/三级分类
class Category
{
    public static function find(int $id): ?array
    {
        $st = DB::pdo()->prepare("SELECT * FROM code_mudi WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function findByPkid(string $pkid): ?array
    {
        $st = DB::pdo()->prepare("SELECT * FROM code_mudi WHERE pkid = ?");
        $st->execute([$pkid]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    // 父分类层级；无父（parentid=0）返回 1
    public static function levelOfParent(string $parentPkid): int
    {
        if ($parentPkid === '0' || $parentPkid === '') return 1;
        $row = self::findByPkid($parentPkid);
        return $row ? (int)$row['levels'] + 1 : 1;
    }

    // 保存分类：$id>0 更新，否则新增；返回分类 id
    // $fields: pid(所属栏目), parentid(父分类pkid), cname(名称), levels(层级)
    public static function save(array $fields, int $id = 0): int
    {
        $pdo = DB::pdo();
        if ($id > 0) {
            $st = $pdo->prepare("UPDATE code_mudi SET cname = ?, parentid = ?, levels = ?, pid = ? WHERE id = ?");
            $st->execute([$fields['cname'], $fields['parentid'], $fields['levels'], $fields['pid'], $id]);
            return $id;
        }
        $maxId = (int)$pdo->query("SELECT COALESCE(MAX(id),0) FROM code_mudi")->fetchColumn();
        $newPk = 'M' . ($maxId + 1) . substr((string)time(), -3);
        $maxSort = (int)$pdo->query("SELECT COALESCE(MAX(sortid),0) FROM code_mudi WHERE pid = " . $pdo->quote($fields['pid']))->fetchColumn();
        $pdo->prepare("INSERT INTO code_mudi(pkid,cname,levels,leaf,parentid,sortid,pid,ishot) VALUES (?,?,?,?,?,?,?,?)")
            ->execute([$newPk, $fields['cname'], $fields['levels'], 1, $fields['parentid'], $maxSort + 1, $fields['pid'], '0']);
        return (int)$pdo->lastInsertId() ?: $maxId + 1;
    }

    // 删除前引用数：子分类数 + 线路引用（二级编码 addressz；三级名称 addressg 同栏目）
    public static function usageCount(array $row): int
    {
        $pdo = DB::pdo();
        $childCnt = (int)$pdo->query("SELECT COUNT(*) FROM code_mudi WHERE parentid = " . $pdo->quote($row['pkid']))->fetchColumn();
        $used1 = (int)$pdo->query("SELECT COUNT(*) FROM pro_data WHERE addressz = " . $pdo->quote($row['pkid']))->fetchColumn();
        $used2 = (int)$pdo->query("SELECT COUNT(*) FROM pro_data WHERE addressg = " . $pdo->quote($row['cname']) . " AND parentid = " . $pdo->quote($row['pid']))->fetchColumn();
        return $childCnt + $used1 + $used2;
    }

    // 子分类数量（用于报错提示区分）
    public static function childCount(string $pkid): int
    {
        return (int)DB::pdo()->query("SELECT COUNT(*) FROM code_mudi WHERE parentid = " . DB::pdo()->quote($pkid))->fetchColumn();
    }

    public static function delete(int $id): void
    {
        DB::pdo()->prepare("DELETE FROM code_mudi WHERE id = ?")->execute([$id]);
    }
}
