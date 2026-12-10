<?php
// 线路/签证报名：旅游+启用班期走「选班期+游客明细+实时算价+事务扣库存」；签证/无班期旅游沿用旧报名表；成功页为 PRG 回显
$isVisa = $tour && Section::roleOf($tour['parentid']) === 'visa';
$memberName   = $member['ushowname'] ?? '';
$memberMobile = $member['shouji'] ?? '';
$memberPhone  = $member['dianhua'] ?? '';
$memberIdType = $member['zhengjian'] ?? '1';
$memberIdNo   = $member['zhengjianhao'] ?? '';
$memberEmail  = $member['youxiang'] ?? '';
$memberAddr   = $member['dizhi'] ?? '';
$memberZip    = $member['youbian'] ?? '';
$travelerRows = is_array($travelers ?? null) ? $travelers : [];
$idTypes = [['1', '身份证'], ['2', '港澳通行证'], ['3', '军官证'], ['4', '护照'], ['0', '其他']];
?>

<nav class="breadcrumb">
  <a href="/">首页</a><span class="sep">&gt;</span><span class="current">填写订单</span>
</nav>

<div class="steps" style="margin-top:18px;">
  <span class="step done">1. 选择线路</span><span class="step-arrow">›</span>
  <span class="step done">2. 查看详细</span><span class="step-arrow">›</span>
  <span class="step done">3. 填写订单</span><span class="step-arrow">›</span>
  <span class="step">4. 预订成功</span>
</div>

<?php if (!$tour): ?>
  <section class="card empty" style="margin-top:18px;">线路不存在或已下架。</section>
<?php elseif ($done): ?>
<section class="detail-section" style="text-align:center;padding:40px 22px;">
  <div style="font-size:26px;font-weight:700;color:var(--blue);margin-bottom:10px;">预订提交成功</div>
  <p>订单号：<b><?= e($doneOrder['ordernum'] ?? $orderNo) ?></b></p>
  <?php if ($doneOrder): ?>
    <p style="margin:6px 0;">
      出发日期：<b><?= e($doneOrder['depart_date'] !== '' ? $doneOrder['depart_date'] : '以客服确认为准') ?></b>
      ｜成人 <?= (int)$doneOrder['adult_count'] ?> 人 / 儿童 <?= (int)$doneOrder['child_count'] ?> 人
    </p>
    <p style="margin:6px 0;">订单总额（估算）：<b style="color:var(--price);font-size:20px;">￥<?= e($doneOrder['total_amount'] !== '' ? $doneOrder['total_amount'] : $doneOrder['ordermoney']) ?></b></p>
    <p class="hint" style="margin-top:8px;">我们将尽快与您联系确认；订单状态、合同与支付可在「我的订单」查看，最终金额以签署合同为准。</p>
  <?php endif; ?>
  <div class="form-actions" style="justify-content:center;margin-top:18px;">
    <a class="btn" href="/order">查看我的订单</a>
    <a class="btn btn-ghost" href="/">返回首页</a>
  </div>
</section>
<?php else: ?>

<section class="detail-hero">
  <h1><?= e($tour['title']) ?></h1>
  <div class="hero-meta">
    <?php if ($isVisa): ?>
      <span>目的地：<b><?= e($tour['addressg']) ?></b></span>
      <span>类型：<b><?= e($tour['fengge']) ?></b></span>
      <span>有效期：<b><?= e($tour['ertong']) ?></b></span>
      <span>停留期：<b><?= e($tour['tianshu']) ?></b></span>
      <span>费用：<b><?= e($tour['qujian']) ?></b></span>
    <?php else: ?>
      <span>发团日期：<b><?= !empty($schedules) ? '多日期可选（见下方班期）' : (!empty($bookClosed) ? '近期班期已截止' : e($tour['chutuandate'])) ?></b></span>
      <span>行程天数：<b><?= e($tour['tianshu']) ?></b></span>
      <span>成人价：<b><?= trim((string)$tour['qujian']) !== '' ? '￥' . e($tour['qujian']) : '咨询' ?></b></span>
      <span>儿童价：<b><?= trim((string)$tour['ertong']) !== '' ? '￥' . e($tour['ertong']) : '咨询' ?></b></span>
    <?php endif; ?>
  </div>
  <div class="hero-foot">
    <span class="hint" style="color:var(--muted);font-size:13px;">注：在线价格为班期实时估算，最终以报名签署合同时价格为准。</span>
  </div>
</section>

<?php if ($errors): ?>
  <div class="form-errors" style="margin-top:16px;">
    <?php foreach ($errors as $er): ?><div><?= e($er) ?></div><?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if ($useSchedule): ?>
<form method="post" action="/book?id=<?= (int)$tour['id'] ?>" id="bookForm" novalidate>
  <?= csrf_field() ?>

  <section class="form-card book-card">
    <h3>1. 选择出发班期</h3>
    <div class="sched-pick-list" id="schedPickList">
      <?php
        // 支持详情页日期格子 GET 预选（/book?id=xx&schedule_id=yy）；表单 POST 回显时优先用 POST
        $preSchedId = (int)($_GET['schedule_id'] ?? $_POST['schedule_id'] ?? 0);
      ?>
      <?php foreach ($schedules as $s):
        $stock = (int)$s['stock'];
        $full = $stock !== -1 && $stock <= 0;
        $checked = $preSchedId === (int)$s['id'];
      ?>
      <label class="sched-pick-item<?= $full ? ' is-disabled' : '' ?>">
        <input type="radio" name="schedule_id" value="<?= (int)$s['id'] ?>" <?= $full ? 'disabled' : '' ?> <?= $checked ? 'checked' : '' ?>
          data-id="<?= (int)$s['id'] ?>" data-date="<?= e($s['depart_date']) ?>"
          data-adult="<?= e($s['adult_price']) ?>" data-child="<?= e($s['child_price']) ?>"
          data-stock="<?= $stock ?>" data-single="<?= e($s['single_room_diff']) ?>" data-ins="<?= e($s['insurance_price']) ?>">
        <span class="sp-date"><?= e($s['depart_date']) ?></span>
        <span class="sp-price">成人 ￥<?= e($s['adult_price'] !== '' ? $s['adult_price'] : '咨询') ?></span>
        <span class="sp-price child">儿童 ￥<?= e($s['child_price'] !== '' ? $s['child_price'] : '咨询') ?></span>
        <span class="sp-stock<?= $full ? ' is-full' : '' ?>"><?= $stock === -1 ? '余位充足' : ($full ? '已满' : '余 ' . $stock . ' 位') ?></span>
        <?php if (trim((string)$s['single_room_diff']) !== ''): ?><span class="sp-extra">单房差 ￥<?= e($s['single_room_diff']) ?>/人</span><?php endif; ?>
        <?php if (trim((string)$s['insurance_price']) !== ''): ?><span class="sp-extra">意外险 ￥<?= e($s['insurance_price']) ?>/人</span><?php endif; ?>
        <?php if (trim((string)$s['remark']) !== ''): ?><span class="sp-remark"><?= e($s['remark']) ?></span><?php endif; ?>
      </label>
      <?php endforeach; ?>
    </div>
    <p class="hint" id="stockTip" style="margin-top:10px;">请选择一个出发日期；价格与余位以所选班期为准。</p>
  </section>

  <section class="form-card book-card">
    <h3>2. 出行人数与附加服务</h3>
    <div class="form-grid">
      <div class="form-item">
        <label><span class="req">*</span>成人数量</label>
        <input type="number" id="adultCount" name="adult_count" min="1" max="99" value="<?= e($_POST['adult_count'] ?? '1') ?>">
      </div>
      <div class="form-item">
        <label>儿童数量</label>
        <input type="number" id="childCount" name="child_count" min="0" max="99" value="<?= e($_POST['child_count'] ?? '0') ?>">
      </div>
      <div class="form-item">
        <label>需要单房的成人数</label>
        <input type="number" id="roomCount" name="room_count" min="0" max="99" value="<?= e($_POST['room_count'] ?? '0') ?>">
        <span class="hint">默认 0（拼房）；单房差＝班期单价 × 此人数</span>
      </div>
      <div class="form-item">
        <label>旅游意外险</label>
        <label class="check-line"><input type="checkbox" id="insEnabled" name="insurance_enabled" value="1" <?= !empty($_POST['insurance_enabled']) ? 'checked' : '' ?>> 购买意外险（按成人+儿童总人数计）</label>
        <span class="hint">单价以所选班期为准，可取消勾选</span>
      </div>
    </div>
  </section>

  <section class="form-card book-card">
    <h3>3. 游客明细 <span class="hint" style="font-weight:normal;">（每位游客均需填写姓名与证件，含儿童）</span></h3>
    <div id="travelerBox" class="traveler-box"></div>
    <p class="hint" id="travelerHint">请先填写成人/儿童数量，系统将按人数生成游客填写行。</p>
  </section>

  <section class="form-card book-card fee-card">
    <h3>4. 费用明细（在线估算）</h3>
    <div class="fee-lines">
      <div class="fee-row"><span>成人团费</span><b id="feeAdult">￥0.00</b></div>
      <div class="fee-row"><span>儿童团费</span><b id="feeChild">￥0.00</b></div>
      <div class="fee-row"><span>单房差</span><b id="feeRoom">￥0.00</b></div>
      <div class="fee-row"><span>旅游意外险</span><b id="feeIns">￥0.00</b></div>
      <div class="fee-row total"><span>合计</span><b id="feeTotal">￥0.00</b></div>
    </div>
    <p class="hint" style="margin-top:10px;">以上为提交前估算，提交后由后台确认，最终金额以签署合同为准。</p>
  </section>

  <section class="form-card">
    <h3>5. 联系人信息</h3>
    <div class="form-grid">
      <div class="form-item">
        <label><span class="req">*</span>联系人姓名</label>
        <input name="xingming" maxlength="30" value="<?= e($in['xingming'] ?? $memberName) ?>">
      </div>
      <div class="form-item">
        <label><span class="req">*</span>联系电话</label>
        <input name="dianhua" maxlength="30" value="<?= e($in['dianhua'] ?? $memberPhone) ?>">
        <span class="hint">联系电话和手机至少填写一项</span>
      </div>
      <div class="form-item">
        <label>手机</label>
        <input name="shouji" maxlength="30" value="<?= e($in['shouji'] ?? $memberMobile) ?>">
      </div>
      <div class="form-item">
        <label>联系人证件类型</label>
        <select name="zhengjian">
          <?php $zj = $in['zhengjian'] ?? $memberIdType; foreach ($idTypes as [$v, $t]): ?>
          <option value="<?= $v ?>" <?= $zj === $v ? 'selected' : '' ?>><?= $t ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-item">
        <label>联系人证件号码</label>
        <input name="zhengjianhao" maxlength="50" value="<?= e($in['zhengjianhao'] ?? $memberIdNo) ?>">
      </div>
      <div class="form-item">
        <label>电子邮件</label>
        <input name="youxiang" maxlength="50" value="<?= e($in['youxiang'] ?? $memberEmail) ?>">
      </div>
      <div class="form-item">
        <label>通讯地址</label>
        <input name="dizhi" maxlength="150" value="<?= e($in['dizhi'] ?? $memberAddr) ?>">
      </div>
      <div class="form-item">
        <label>邮编</label>
        <input name="youbian" maxlength="6" value="<?= e($in['youbian'] ?? $memberZip) ?>">
      </div>
      <div class="form-item full">
        <label>备注留言</label>
        <textarea name="remark" rows="3"><?= e($in['remark'] ?? '') ?></textarea>
      </div>
    </div>
    <div class="form-actions">
      <button type="submit" class="btn" id="bookSubmit">提交订单</button>
      <a class="btn btn-ghost" href="/tour?pkid=<?= e($tour['parentid']) ?>&id=<?= (int)$tour['id'] ?>">返回详情</a>
    </div>
  </section>
</form>

<script>
(function () {
  var form = document.getElementById('bookForm');
  if (!form) { return; }
  var adultInput = document.getElementById('adultCount');
  var childInput = document.getElementById('childCount');
  var roomInput = document.getElementById('roomCount');
  var insBox = document.getElementById('insEnabled');
  var travelerBox = document.getElementById('travelerBox');
  var travelerHint = document.getElementById('travelerHint');
  var stockTip = document.getElementById('stockTip');
  var feeAdult = document.getElementById('feeAdult');
  var feeChild = document.getElementById('feeChild');
  var feeRoom = document.getElementById('feeRoom');
  var feeIns = document.getElementById('feeIns');
  var feeTotal = document.getElementById('feeTotal');
  var submitBtn = document.getElementById('bookSubmit');
  var initialTravelers = <?= json_encode($travelerRows, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var ID_TYPES = [['1', '身份证'], ['2', '港澳通行证'], ['3', '军官证'], ['4', '护照'], ['0', '其他']];
  var cache = {};

  function esc(s) {
    return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }
  function num(v) { var n = parseFloat(v); return isNaN(n) ? 0 : n; }
  function fmt(n) { return '￥' + n.toFixed(2); }
  function selectedSched() { return form.querySelector('input[name="schedule_id"]:checked'); }
  function intVal(el) { return Math.max(0, parseInt(el.value || '0', 10) || 0); }

  function collectCache() {
    if (!travelerBox) { return; }
    travelerBox.querySelectorAll('.traveler-row').forEach(function (row) {
      var key = row.getAttribute('data-key');
      var vals = {};
      row.querySelectorAll('input,select').forEach(function (inp) {
        if (!inp.name || inp.name.indexOf('[') === -1) { return; }
        var field = inp.name.split('][')[1].replace(']', '');
        vals[field] = inp.value;
      });
      cache[key] = vals;
    });
  }

  function renderTravelers() {
    var a = intVal(adultInput), c = intVal(childInput);
    collectCache();
    travelerBox.innerHTML = '';
    var idx = 0;
    function addRow(type, label, seq) {
      var key = type + '-' + seq;
      var old = cache[key] || initialTravelers[idx] || {};
      var opts = ID_TYPES.map(function (o) {
        return '<option value="' + o[0] + '"' + (String(old.id_type) === o[0] ? ' selected' : '') + '>' + o[1] + '</option>';
      }).join('');
      var row = document.createElement('div');
      row.className = 'traveler-row';
      row.setAttribute('data-key', key);
      row.innerHTML =
        '<span class="tr-tag ' + type + '">' + label + '</span>'
        + '<input type="hidden" name="traveler[' + idx + '][traveler_type]" value="' + type + '">'
        + '<input type="text" name="traveler[' + idx + '][name]" placeholder="游客姓名" value="' + esc(old.name) + '" required>'
        + '<select name="traveler[' + idx + '][id_type]" required>' + opts + '</select>'
        + '<input type="text" name="traveler[' + idx + '][id_no]" placeholder="证件号码（含儿童）" value="' + esc(old.id_no) + '" required>'
        + '<input type="text" name="traveler[' + idx + '][phone]" placeholder="手机号（选填）" value="' + esc(old.phone) + '">';
      travelerBox.appendChild(row);
      idx++;
    }
    for (var i = 0; i < a; i++) { addRow('adult', '成人 ' + (i + 1), i); }
    for (var j = 0; j < c; j++) { addRow('child', '儿童 ' + (j + 1), j); }
    travelerHint.style.display = (a + c) > 0 ? 'none' : 'block';
  }

  function updateFee() {
    var s = selectedSched();
    var a = intVal(adultInput), c = intVal(childInput);
    var r = intVal(roomInput);
    if (r > a) { r = a; roomInput.value = r; }
    var base = 0, room = 0, ins = 0, total = 0, stockOk = true, insPrice = 0, stock = -1, ad = 0, ch = 0;
    if (s) {
      var ad = num(s.getAttribute('data-adult'));
      var ch = num(s.getAttribute('data-child'));
      var sd = num(s.getAttribute('data-single'));
      insPrice = num(s.getAttribute('data-ins'));
      stock = parseInt(s.getAttribute('data-stock'), 10);
      base = ad * a + ch * c;
      room = sd * r;
      var insOn = insBox.checked && insPrice > 0;
      ins = insOn ? insPrice * (a + c) : 0;
      total = base + room + ins;
      if (stock !== -1 && a + c > stock) { stockOk = false; }
      insBox.disabled = insPrice <= 0;
      if (insPrice <= 0) { insBox.checked = false; }
    }
    feeAdult.textContent = fmt(ad * a);
    feeChild.textContent = fmt(ch * c);
    feeRoom.textContent = fmt(room);
    feeIns.textContent = fmt(ins);
    feeTotal.textContent = fmt(total);
    if (submitBtn) {
      var canSubmit = !!s && stockOk;
      submitBtn.disabled = !canSubmit;
      submitBtn.textContent = !s ? '请先选择班期' : (stockOk ? '提交订单' : '余位不足');
    }
    if (stockTip) {
      if (!s) { stockTip.textContent = '请先选择出发班期。'; stockTip.style.color = 'var(--muted)'; }
      else if (!stockOk) { stockTip.textContent = '所选班期余位不足（余 ' + stock + ' 位），请调整人数或更换班期。'; stockTip.style.color = 'var(--red)'; }
      else { stockTip.textContent = '已选班期，价格与余位以提交后后台确认为准。'; stockTip.style.color = 'var(--muted)'; }
    }
  }

  [adultInput, childInput, roomInput].forEach(function (el) {
    el.addEventListener('input', function () { renderTravelers(); updateFee(); });
  });
  insBox.addEventListener('change', updateFee);
  form.querySelectorAll('input[name="schedule_id"]').forEach(function (radio) {
    radio.addEventListener('change', function () {
      var s = selectedSched();
      if (s && num(s.getAttribute('data-ins')) > 0) { insBox.checked = true; }
      updateFee();
    });
  });

  form.addEventListener('submit', function (e) {
    var s = selectedSched();
    if (!s) { e.preventDefault(); alert('请选择出发班期'); return; }
    var a = intVal(adultInput), c = intVal(childInput);
    if (a < 1) { e.preventDefault(); alert('至少填写 1 名成人'); return; }
    var rows = travelerBox.querySelectorAll('.traveler-row');
    if (rows.length !== a + c) { e.preventDefault(); alert('请按成人/儿童人数逐人填写游客明细'); return; }
    var bad = false;
    rows.forEach(function (row) {
      var name = row.querySelector('input[name$="[name]"]');
      var idType = row.querySelector('select[name$="[id_type]"]');
      var idNo = row.querySelector('input[name$="[id_no]"]');
      if (!name.value.trim() || !idType.value || !idNo.value.trim()) { bad = true; }
    });
    if (bad) { e.preventDefault(); alert('请完整填写每位游客的姓名、证件类型与证件号码（含儿童）'); return; }
    if (submitBtn.disabled) { e.preventDefault(); alert('所选班期余位不足，请调整人数或更换班期'); }
  });

  renderTravelers();
  updateFee();
})();
</script>

<?php elseif (!empty($bookClosed)): ?>
<section class="form-card" style="margin-top:18px;text-align:center;padding:36px 22px;">
  <div style="font-size:18px;font-weight:700;color:#c0392b;margin-bottom:10px;">该线路近期出发班期已截止</div>
  <p class="hint" style="line-height:1.8;">该线路已配置的出发班期均已过期或停用，暂不支持在线预订。<br>如需报名，请联系客服确认最新班期，或选择其他可预订线路。</p>
  <div class="form-actions" style="justify-content:center;margin-top:18px;">
    <a class="btn" href="/custom">咨询定制 / 联系客服</a>
    <a class="btn btn-ghost" href="/tour?pkid=<?= e($tour['parentid']) ?>&id=<?= (int)$tour['id'] ?>">返回详情</a>
  </div>
</section>
<?php else: ?>
<form method="post" action="/book?id=<?= (int)$tour['id'] ?>" style="margin-top:18px;">
  <?= csrf_field() ?>
  <section class="form-card">
    <h3 style="margin-bottom:16px;">联系人信息</h3>
    <div class="form-grid">
      <div class="form-item">
        <label><span class="req">*</span>联系人姓名</label>
        <input name="xingming" maxlength="30" value="<?= e($in['xingming'] ?? $memberName) ?>">
      </div>
      <div class="form-item">
        <label><span class="req">*</span>联系电话</label>
        <input name="dianhua" maxlength="30" value="<?= e($in['dianhua'] ?? $memberPhone) ?>">
        <span class="hint">联系电话和手机至少填写一项</span>
      </div>
      <div class="form-item">
        <label><span class="req">*</span>手机</label>
        <input name="shouji" maxlength="30" value="<?= e($in['shouji'] ?? $memberMobile) ?>">
      </div>
      <div class="form-item">
        <label>证件类型</label>
        <select name="zhengjian">
          <?php $zj = $in['zhengjian'] ?? $memberIdType; foreach ($idTypes as [$v, $t]): ?>
          <option value="<?= $v ?>" <?= $zj === $v ? 'selected' : '' ?>><?= $t ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-item">
        <label>证件号码</label>
        <input name="zhengjianhao" maxlength="50" value="<?= e($in['zhengjianhao'] ?? $memberIdNo) ?>">
      </div>
      <div class="form-item">
        <label>电子邮件</label>
        <input name="youxiang" maxlength="50" value="<?= e($in['youxiang'] ?? $memberEmail) ?>">
      </div>
      <div class="form-item">
        <label>通讯地址</label>
        <input name="dizhi" maxlength="150" value="<?= e($in['dizhi'] ?? $memberAddr) ?>">
      </div>
      <div class="form-item">
        <label>邮编</label>
        <input name="youbian" maxlength="6" value="<?= e($in['youbian'] ?? $memberZip) ?>">
      </div>
      <div class="form-item">
        <label><span class="req">*</span>出行人数</label>
        <input name="renshu" maxlength="6" value="<?= e($in['renshu'] ?? '1') ?>">
      </div>
      <div class="form-item full">
        <label>备注留言</label>
        <textarea name="remark" rows="4"><?= e($in['remark'] ?? '') ?></textarea>
      </div>
    </div>
    <div class="form-actions">
      <button type="submit" class="btn">提交报名</button>
      <a class="btn btn-ghost" href="/tour?pkid=<?= e($tour['parentid']) ?>&id=<?= (int)$tour['id'] ?>">返回详情</a>
    </div>
  </section>
</form>
<?php endif; ?>
<?php endif; ?>
