<?php
// 站点设置页：仅品牌 / 联系 / 页脚 / Logo / 二维码等站点基础信息；
// 会员体系与邮件发送（SMTP）已迁移至「系统设置 → 其他设置」（?a=other）。
$site = $site ?? [];
$sv = fn(string $k): string => (string)($site[$k] ?? '');
?>
<style>
/* 站点设置·联系信息：两列 / 三列网格合并同行，控件撑满列宽 */
.set-grid { display: grid; gap: 0 18px; }
.set-grid-2 { grid-template-columns: 1fr 1fr; }
.set-grid-3 { grid-template-columns: 1fr 1fr 1fr; }
.set-grid .form-row { margin-bottom: 14px; min-width: 0; }
.set-grid .form-row > input { width: 100%; max-width: 100%; }
@media (max-width: 640px) { .set-grid-2, .set-grid-3 { grid-template-columns: 1fr; } }
</style>
<div class="card" style="max-width:760px;">
  <h3 style="color:#3d5a80;margin-bottom:14px;">站点设置</h3>
  <?php if (!empty($setOk)): ?><div style="color:#1a7f37;margin-bottom:12px;">设置已保存。</div><?php endif; ?>

  <form method="post" action="/admin/" enctype="multipart/form-data">
    <input type="hidden" name="do" value="setting_save">
    <?= csrf_field() ?>

    <h4 style="margin:6px 0 12px;color:#333;">品牌与展示</h4>
    <div class="form-row"><label>网站名称</label>
      <input type="text" name="name" value="<?= e($sv('name')) ?>" placeholder="站点品牌名称">
    </div>
    <div class="form-row"><label>副标题 / slogan</label>
      <input type="text" name="slogan" value="<?= e($sv('slogan')) ?>" placeholder="头部品牌下方一句话标语">
    </div>
    <div class="form-row"><label>浏览器标题后缀</label>
      <input type="text" name="title_suffix" value="<?= e($sv('title_suffix')) ?>" placeholder="标签页站名后方的标题文案">
    </div>
    <div class="form-row"><label>SEO 关键词</label>
      <input type="text" name="keywords" value="<?= e($sv('keywords')) ?>" placeholder="多个关键词用逗号分隔">
    </div>
    <div class="form-row"><label>页面描述</label>
      <textarea name="description" rows="2" style="width:100%;"><?= e($sv('description')) ?></textarea>
    </div>

    <h4 style="margin:18px 0 12px;color:#333;">前台主题色</h4>
    <div class="form-row">
      <label>前台主色调（仅作用于前台网站，不影响后台管理界面）</label>
      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <?php $curTheme = $sv('front_theme') !== '' ? $sv('front_theme') : 'blue'; ?>
        <?php foreach (Setting::FRONT_THEMES as $tk => $tv): $checked = $curTheme === $tk; ?>
        <label style="display:inline-flex;align-items:center;gap:7px;border:1.5px solid <?= $checked ? e($tv['primary']) : '#e3e8ee' ?>;border-radius:8px;padding:8px 12px;cursor:pointer;background:<?= $checked ? e($tv['soft']) : '#fff' ?>;font-size:13px;margin:0;">
          <input type="radio" name="front_theme" value="<?= e($tk) ?>" <?= $checked ? 'checked' : '' ?> style="margin:0;">
          <span style="display:inline-block;width:16px;height:16px;border-radius:50%;background:<?= !empty($tv['gray']) ? 'linear-gradient(90deg,#111 50%,#f5f5f5 50%)' : e($tv['primary']) ?>;border:1px solid rgba(0,0,0,.18);"></span>
          <?= e($tv['name']) ?>
        </label>
        <?php endforeach; ?>
      </div>
      <div style="margin-top:6px;color:#999;font-size:12px;line-height:1.7;">选择后点底部「保存设置」即生效；默认「商务蓝」与当前外观一致。普通主题仅覆盖前台配色变量，价格橙等促销色保持不变；「黑白模式」为整站灰度去色（含照片与图标，类似黑白电视），切回彩色主题即恢复。</div>
    </div>

    <h4 style="margin:18px 0 12px;color:#333;">联系信息</h4>
    <div class="set-grid set-grid-2">
      <div class="form-row"><label>服务热线 1</label>
        <input type="text" name="phone1" value="<?= e($sv('phone1')) ?>" placeholder="主热线">
      </div>
      <div class="form-row"><label>服务热线 2</label>
        <input type="text" name="phone2" value="<?= e($sv('phone2')) ?>" placeholder="选填">
      </div>
    </div>
    <div class="form-row"><label>公司地址</label>
      <input type="text" name="address" value="<?= e($sv('address')) ?>">
    </div>
    <div class="set-grid set-grid-2">
      <div class="form-row"><label>客服邮箱</label>
        <input type="text" name="email" value="<?= e($sv('email')) ?>" placeholder="选填">
      </div>
      <div class="form-row"><label>客服微信</label>
        <input type="text" name="wechat" value="<?= e($sv('wechat')) ?>" placeholder="选填">
      </div>
    </div>
    <div class="set-grid set-grid-3">
      <div class="form-row"><label>工作时间</label>
        <input type="text" name="worktime" value="<?= e($sv('worktime')) ?>" placeholder="选填，如 周一至周日 9:00-18:00">
      </div>
      <div class="form-row"><label>传真</label>
        <input type="text" name="fax" value="<?= e($sv('fax')) ?>" placeholder="选填">
      </div>
      <div class="form-row"><label>经营许可证号</label>
        <input type="text" name="permit_no" value="<?= e($sv('permit_no')) ?>">
      </div>
    </div>

    <h4 style="margin:18px 0 12px;color:#333;">页脚信息</h4>
    <div class="form-row"><label>页脚公司简介</label>
      <textarea name="footer_intro" rows="4" style="width:100%;" placeholder="显示在页脚左侧的公司介绍；留空则前台回退为 SEO 页面描述"><?= e($sv('footer_intro')) ?></textarea>
    </div>
    <div class="form-row"><label>备案号（ICP）</label>
      <input type="text" name="icp" value="<?= e($sv('icp')) ?>">
    </div>
    <div class="form-row"><label>版权署名</label>
      <textarea name="copyright" rows="2" style="width:100%;"><?= e($sv('copyright')) ?></textarea>
    </div>

    <h4 style="margin:18px 0 12px;color:#333;">Logo 与小图标</h4>
    <div class="form-row"><label>头部 Logo</label>
      <?php if (trim($sv('logo')) !== ''): ?>
        <img src="<?= e(asset_url($sv('logo'))) ?>" alt="当前 Logo" style="height:36px;vertical-align:middle;margin-right:10px;">
      <?php endif; ?>
      <input type="file" name="logo_file" accept="image/*">
    </div>
    <div class="form-row"><label>浏览器 favicon</label>
      <?php if (trim($sv('favicon')) !== ''): ?>
        <img src="<?= e(asset_url($sv('favicon'))) ?>" alt="当前 favicon" style="height:20px;width:20px;vertical-align:middle;margin-right:10px;">
      <?php endif; ?>
      <input type="file" name="favicon_file" accept="image/*">
    </div>
    <div class="form-row"><label>页脚客服微信二维码</label>
      <?php if (trim($sv('qrcode_service')) !== ''): ?>
        <img src="<?= e(asset_url($sv('qrcode_service'))) ?>" alt="页脚客服二维码" style="height:96px;width:96px;object-fit:cover;vertical-align:middle;margin-right:10px;border:1px solid #eee;">
      <?php endif; ?>
      <input type="file" name="qrcode_service_file" accept="image/*">
      <div style="margin-top:6px;color:#999;font-size:12px;line-height:1.7;">显示在前台页脚右侧，建议正方形二维码图片；留空则页脚不显示该栏。</div>
    </div>

    <h4 style="margin:18px 0 12px;color:#333;">社交二维码（右侧悬浮条气泡展示）</h4>
    <div class="form-row"><label>微信公众号二维码</label>
      <?php if (trim($sv('qrcode_wechat')) !== ''): ?>
        <img src="<?= e(asset_url($sv('qrcode_wechat'))) ?>" alt="公众号二维码" style="height:80px;width:80px;object-fit:cover;vertical-align:middle;margin-right:10px;border:1px solid #eee;">
      <?php endif; ?>
      <input type="file" name="qrcode_wechat_file" accept="image/*">
    </div>
    <div class="form-row"><label>抖音号二维码</label>
      <?php if (trim($sv('qrcode_douyin')) !== ''): ?>
        <img src="<?= e(asset_url($sv('qrcode_douyin'))) ?>" alt="抖音二维码" style="height:80px;width:80px;object-fit:cover;vertical-align:middle;margin-right:10px;border:1px solid #eee;">
      <?php endif; ?>
      <input type="file" name="qrcode_douyin_file" accept="image/*">
    </div>
    <div class="form-row"><label>小红书号二维码</label>
      <?php if (trim($sv('qrcode_xhs')) !== ''): ?>
        <img src="<?= e(asset_url($sv('qrcode_xhs'))) ?>" alt="小红书二维码" style="height:80px;width:80px;object-fit:cover;vertical-align:middle;margin-right:10px;border:1px solid #eee;">
      <?php endif; ?>
      <input type="file" name="qrcode_xhs_file" accept="image/*">
    </div>

    <div style="margin-top:18px;">
      <button class="btn" type="submit">保存设置</button>
    </div>
  </form>

  <hr style="margin:22px 0;border:none;border-top:1px solid #eee;">
  <div class="muted" style="margin-bottom:12px;line-height:1.8;">
    「回退默认」清空库内站点信息，前台回到系统内置缺省值（不改动任何文件；不影响会员体系与 SMTP 配置）。
  </div>
  <div style="display:flex;gap:12px;flex-wrap:wrap;">
    <form method="post" action="/admin/">
      <input type="hidden" name="do" value="reset_site">
      <?= csrf_field() ?>
      <button class="btn btn-ghost" type="submit">回退默认</button>
    </form>
  </div>
</div>
