<?php
// 首页搜索框块：国内 / 国际 / 地接 三 Tab 筛选表单
$domPkid   = Section::pkidByRole('domestic', 'CK02');
$intlPkid  = Section::pkidByRole('international', 'CK01');
$groundPkid= Section::pkidByRole('ground', 'CK03');
$priceOpts = ['0--0'=>'没有限制','12000--50000'=>'12000--50000元','8000--12000'=>'8000--12000元','5001--8000'=>'5001--8000元','3001--5000'=>'3001--5000元','2001--3000'=>'2001--3000元','0--2000'=>'2000元以下'];
$daysOpts  = ['0--0'=>'没有限制','11--15'=>'11--15天','8--10'=>'8--10天','4--7'=>'4--7天','1--3'=>'1--3天'];
?>
<div class="home-panel search-bar">
  <div class="panel-body">
    <div class="search-tabs">
      <button type="button" class="active" data-stab="1" onclick="blockSearchTab(1)">国内</button>
      <button type="button" data-stab="2" onclick="blockSearchTab(2)">国际</button>
      <button type="button" data-stab="3" onclick="blockSearchTab(3)">天津</button>
    </div>

    <div id="divTools1" style="display:block;">
      <form class="search-form horizontal" method="get" action="/list">
        <input type="hidden" name="pkid" value="<?= e($domPkid) ?>">
        <input type="hidden" name="listtype" value="tourism">
        <div class="form-item field-main"><label>目的地</label><input type="text" name="mudidi"></div>
        <div class="form-item field-side"><label>价格</label><select name="price"><?php foreach ($priceOpts as $v=>$t): ?><option value="<?= $v ?>"><?= $t ?></option><?php endforeach; ?></select></div>
        <div class="form-item field-side"><label>行程天数</label><select name="days"><?php foreach ($daysOpts as $v=>$t): ?><option value="<?= $v ?>"><?= $t ?></option><?php endforeach; ?></select></div>
        <div class="form-actions"><button type="submit" class="btn">查询线路</button></div>
      </form>
    </div>

    <div id="divTools2" style="display:none;">
      <form class="search-form horizontal" method="get" action="/list">
        <input type="hidden" name="pkid" value="<?= e($intlPkid) ?>">
        <input type="hidden" name="listtype" value="tourism">
        <div class="form-item field-main"><label>目的地</label><input type="text" name="mudidi"></div>
        <div class="form-item field-side"><label>价格</label><select name="price"><?php foreach ($priceOpts as $v=>$t): ?><option value="<?= $v ?>"><?= $t ?></option><?php endforeach; ?></select></div>
        <div class="form-item field-side"><label>行程天数</label><select name="days"><?php foreach ($daysOpts as $v=>$t): ?><option value="<?= $v ?>"><?= $t ?></option><?php endforeach; ?></select></div>
        <div class="form-actions"><button type="submit" class="btn">查询线路</button></div>
      </form>
    </div>

    <div id="divTools3" style="display:none;">
      <form class="search-form horizontal" method="get" action="/list">
        <input type="hidden" name="pkid" value="<?= e($groundPkid) ?>">
        <div class="form-item field-main"><label>关键字</label><input type="text" name="mudidi"></div>
        <div class="form-actions"><button type="submit" class="btn">查询线路</button></div>
      </form>
    </div>
  </div>
</div>
<script>
function blockSearchTab(n){
  for (var i=1;i<=3;i++){ var el=document.getElementById('divTools'+i); if(el) el.style.display = i===n?'block':'none'; }
  var btns=document.querySelectorAll('[data-stab]');
  btns.forEach(function(b){ b.classList.toggle('active', parseInt(b.dataset.stab,10)===n); });
}
</script>
