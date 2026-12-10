<?php
// 通用内容门面（方案A）：在不动数据表的前提下，对线路(pro_data)/资讯(news_data)提供统一读取入口。
// 内部按 section.model 分派到 Tour / News；线路专用筛选、分组、推荐位、多图附件仍走各模型专用方法。
// 列表 DTO 只统一卡片所需通用字段；原始行挂在 raw 上，详情模板继续取专用字段。
class Content
{
    // 栏目模型：line / news；无法判定返回空串
    public static function modelOf(string $pkid): string
    {
        $m = Section::modelOf($pkid);
        return ($m === 'line' || $m === 'news') ? $m : '';
    }

    // 栏目列表（不分页）
    public static function list(string $pkid, int $limit = 0, int $offset = 0): array
    {
        $model = self::modelOf($pkid);
        if ($model === 'line') {
            $rows = Tour::bySection($pkid, $limit, $offset);
        } elseif ($model === 'news') {
            $rows = News::bySection($pkid, $limit);
        } else {
            return [];
        }
        return array_map(fn($r) => self::dto($r, $model), $rows);
    }

    // 分页列表
    public static function page(string $pkid, int $page, int $size = 15): array
    {
        $model = self::modelOf($pkid);
        if ($model === 'line') {
            $rows = Tour::pageBySection($pkid, $page, $size);
        } elseif ($model === 'news') {
            $rows = News::pageBySection($pkid, $page, $size);
        } else {
            return [];
        }
        return array_map(fn($r) => self::dto($r, $model), $rows);
    }

    // 栏目内容条数
    public static function count(string $pkid): int
    {
        $model = self::modelOf($pkid);
        if ($model === 'line') return Tour::countBySection($pkid);
        if ($model === 'news') return News::countBySection($pkid);
        return 0;
    }

    // 详情：优先按栏目模型分派；未给栏目时先线路后资讯兜底。
    // 注意两类表 id 各自自增，无栏目兜底时不保证唯一，正式读取应尽量带上 pkid。
    public static function find(int $id, string $pkid = ''): ?array
    {
        if ($pkid !== '') {
            $model = self::modelOf($pkid);
            if ($model === 'line') {
                $row = Tour::find($id);
            } elseif ($model === 'news') {
                $row = News::find($id);
            } else {
                return null;
            }
        } else {
            $row = Tour::find($id);
            if (!$row) $row = News::find($id);
        }
        if (!$row) return null;
        $row['_model'] = self::modelOf($pkid) ?: self::guessModel($row);
        return $row;
    }

    // 统一列表卡片 DTO
    private static function dto(array $row, string $model): array
    {
        return [
            'id'      => (int)($row['id'] ?? 0),
            'model'   => $model,
            'section' => (string)($row['parentid'] ?? ''),
            'title'   => (string)($row['title'] ?? ''),
            'date'    => (string)($row['newsdate'] ?? ''),
            'image'   => (string)($row['imgpath'] ?? ''),
            'summary' => (string)($row['twotitle'] ?? ($row['label'] ?? '')),
            'url'     => self::detailUrl($row),
            'raw'     => $row,
        ];
    }

    // 详情链接：线路/签证走 /tour，资讯走 /news
    public static function detailUrl(array $row): string
    {
        $id = (int)($row['id'] ?? 0);
        $pkid = (string)($row['parentid'] ?? '');
        if ($id <= 0) return '#';
        $model = $row['_model'] ?? self::modelOf($pkid);
        if ($model === 'news') {
            return '/news?pkid=' . urlencode($pkid) . '&id=' . $id;
        }
        return '/tour?pkid=' . urlencode($pkid) . '&id=' . $id;
    }

    // 无栏目时按字段特征粗判模型（兜底用）
    private static function guessModel(array $row): string
    {
        if (array_key_exists('tianshu', $row) || array_key_exists('anpai', $row) || array_key_exists('qujian', $row)) {
            return 'line';
        }
        return 'news';
    }
}
