<?php
$pdo = DB::pdo();
$sectionName = Section::adminSectionNames();

// 已推荐线路（pro_data_other othertype=tuijian）；去重并过滤已删除线路
$rec = $pdo->query("
    SELECT p.id, p.parentid, p.title, p.qujian, p.imgpath, MIN(o.sortid) AS sortid
    FROM pro_data_other o INNER JOIN pro_data p ON p.id = o.pid
    WHERE o.othertype='tuijian'
    GROUP BY p.id
    ORDER BY sortid ASC, p.id ASC
")->fetchAll();
$recIds = array_map(fn($r) => (int)$r['id'], $rec);

// 未推荐线路（最近 200 条）
$pend = $pdo->query("
    SELECT id, parentid, title, qujian FROM pro_data
    WHERE id NOT IN (" . ($recIds ? implode(',', $recIds) : '0') . ")
    ORDER BY id DESC LIMIT 200
")->fetchAll();
?>
<div class="card">
  <h3 style="color:#3d5a80;margin-bottom:14px;">推荐线路（<?= count($rec) ?> 条）</h3>
  <p class="muted" style="margin-bottom:12px;">此处维护首页“推荐线路”位，勾选后保存即加入/取消推荐。</p>

  <table>
    <tr><th>ID</th><th>栏目</th><th>标题</th><th>价格</th><th>排序</th><th>操作</th></tr>
    <?php foreach ($rec as $r): ?>
    <tr>
      <td><?= (int)$r['id'] ?></td>
      <td><?= e($sectionName[$r['parentid']] ?? $r['parentid']) ?></td>
      <td><?= e($r['title']) ?></td>
      <td style="color:#ff0000;"><?= e($r['qujian']) ?></td>
      <td><?= (int)$r['sortid'] ?></td>
      <td style="white-space:nowrap;">
        <form method="post" action="/admin/" style="display:inline;">
          <input type="hidden" name="do" value="tour_recommend"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="recommend" value="0">
          <?= csrf_field() ?>
          <button class="btn gray" type="submit" style="background:#c00;">取消推荐</button>
        </form>
        <a class="btn gray" href="/admin/?a=tours&sec=<?= e($r['parentid']) ?>&edit=<?= (int)$r['id'] ?>">编辑线路</a>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>

  <hr style="margin:18px 0;border:0;border-top:1px solid #eee;">
  <h3 style="color:#3d5a80;margin-bottom:12px;">可加入推荐（未推荐线路）</h3>
  <table>
    <tr><th>ID</th><th>栏目</th><th>标题</th><th>价格</th><th>操作</th></tr>
    <?php foreach ($pend as $r): ?>
    <tr>
      <td><?= (int)$r['id'] ?></td>
      <td><?= e($sectionName[$r['parentid']] ?? $r['parentid']) ?></td>
      <td><?= e($r['title']) ?></td>
      <td style="color:#ff0000;"><?= e($r['qujian']) ?></td>
      <td>
        <form method="post" action="/admin/" style="display:inline;">
          <input type="hidden" name="do" value="tour_recommend"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="recommend" value="1">
          <?= csrf_field() ?>
          <button class="btn" type="submit">加入推荐</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
</div>
