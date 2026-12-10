<?php
/**
 * 云途智航旅行社管理系统 · Web 安装向导（MySQL）
 * 独立运行，不依赖 bootstrap/DB（安装前数据库尚未配置）；仅 require Installer 核心类。
 * 安装完成后请删除整个 public/install 目录；Installer 会写 data/install.lock 作为重复安装锁。
 */
session_start();
require __DIR__ . '/../../app/core/Installer.php';

$installed = Installer::isInstalled();
$step = $_GET['step'] ?? 'welcome';
$error = '';
$db = $_SESSION['install_db'] ?? [];
$result = null;

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}
function csrf_token(): string
{
    if (empty($_SESSION['install_csrf'])) {
        $_SESSION['install_csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['install_csrf'];
}
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}
function csrf_check(): void
{
    $sent = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals((string)($_SESSION['install_csrf'] ?? ''), $sent)) {
        http_response_code(403);
        exit('会话已过期或请求来源无效，请刷新页面重试。');
    }
}

// ---------- POST 处理 ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if ($installed) {
        http_response_code(403);
        exit('系统已安装。如需重新安装，请先删除 data/install.lock 与 app/config.local.php。');
    }
    $action = $_POST['action'] ?? '';

    if ($action === 'test_db') {
        $db = [
            'host'      => trim((string)($_POST['host'] ?? '127.0.0.1')),
            'port'      => (int)($_POST['port'] ?? 3306),
            'dbname'    => trim((string)($_POST['dbname'] ?? '')),
            'user'      => trim((string)($_POST['user'] ?? '')),
            'pass'      => (string)($_POST['pass'] ?? ''),
            'create_db' => !empty($_POST['create_db']),
        ];
        try {
            Installer::connect($db, $db['create_db']);
            $_SESSION['install_db'] = $db;
            header('Location: ?step=admin');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
            $step = 'db';
        }
    } elseif ($action === 'install') {
        $db = $_SESSION['install_db'] ?? [];
        if (!$db) {
            $error = '数据库连接信息已过期，请返回上一步重新填写。';
            $step = 'db';
        } else {
            $code  = trim((string)($_POST['admin_code'] ?? ''));
            $pass  = (string)($_POST['admin_pass'] ?? '');
            $pass2 = (string)($_POST['admin_pass2'] ?? '');
            $name  = trim((string)($_POST['admin_name'] ?? ''));
            // 应急超管（可选）：勾选并填写账号/密码后创建 emergency=1 隐藏账号
            $emEnabled = !empty($_POST['emergency_enable']);
            $emCode  = trim((string)($_POST['emergency_code'] ?? 'administrator'));
            $emPass  = (string)($_POST['emergency_pass'] ?? '');
            $emPass2 = (string)($_POST['emergency_pass2'] ?? '');
            $emName  = trim((string)($_POST['emergency_name'] ?? ''));
            if ($pass !== $pass2) {
                $error = '两次输入的管理员密码不一致。';
                $step = 'admin';
            } elseif (strlen($pass) < 6) {
                $error = '管理员密码至少 6 位。';
                $step = 'admin';
            } elseif ($emEnabled && ($emPass !== $emPass2 || strlen($emPass) < 6)) {
                $error = '应急管理员两次密码不一致或少于 6 位；如不需要请取消勾选。';
                $step = 'admin';
            } else {
                try {
                    $installOpts = [
                        'db'           => $db,
                        'admin'        => ['code' => $code, 'pass' => $pass, 'name' => $name],
                        'write_config' => !empty($_POST['write_config']),
                        'seed_nav'     => !empty($_POST['seed_nav']),
                    ];
                    if ($emEnabled && $emCode !== '' && $emPass !== '') {
                        $installOpts['emergency'] = ['code' => $emCode, 'pass' => $emPass, 'name' => $emName];
                    }
                    $result = Installer::install($installOpts);
                    unset($_SESSION['install_db']);
                    $step = 'done';
                } catch (Throwable $e) {
                    $error = $e->getMessage();
                    $step = 'admin';
                }
            }
        }
    }
}

// 已安装即锁定：POST 安装成功当次顶部 $installed 仍是安装前的 false，done 页正常渲染；
// 安装后再刷新（GET）则 $installed=true，进入锁定页，防止重复安装。
if ($installed) {
    $step = 'installed';
}

$stepIndex = ['welcome' => 1, 'db' => 2, 'admin' => 3, 'done' => 4, 'installed' => 0];
$cur = $stepIndex[$step] ?? 1;
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>云途智航旅行社管理系统 · 安装向导</title>
<style>
  * { box-sizing: border-box; }
  body { margin:0; font-family:"Microsoft YaHei","PingFang SC",system-ui,sans-serif; background:#f1f5f9; color:#1e293b; line-height:1.6; }
  .wrap { max-width:760px; margin:32px auto; padding:0 16px; }
  .card { background:#fff; border-radius:12px; box-shadow:0 8px 30px rgba(15,23,42,.08); padding:32px 36px; }
  .brand { text-align:center; margin-bottom:8px; }
  .brand h1 { font-size:22px; margin:0 0 4px; color:#0f172a; }
  .brand p { margin:0; color:#64748b; font-size:13px; }
  .steps { display:flex; justify-content:center; gap:8px; margin:22px 0 28px; flex-wrap:wrap; }
  .step { font-size:13px; color:#94a3b8; padding:5px 12px; border-radius:999px; background:#f1f5f9; }
  .step.on { background:#2563eb; color:#fff; font-weight:600; }
  .step.done { background:#dcfce7; color:#166534; }
  h2 { font-size:18px; margin:0 0 16px; }
  table.env { width:100%; border-collapse:collapse; font-size:14px; margin-bottom:18px; }
  table.env td { padding:9px 10px; border-bottom:1px solid #eef2f7; }
  table.env td.ok { color:#16a34a; font-weight:700; width:64px; white-space:nowrap; }
  table.env td.warn { color:#d97706; font-weight:700; width:64px; white-space:nowrap; }
  table.env td.detail { color:#64748b; font-size:12.5px; text-align:right; }
  .form-row { margin-bottom:16px; }
  .form-row label { display:block; font-size:13.5px; font-weight:600; margin-bottom:6px; }
  .form-row input[type=text], .form-row input[type=password], .form-row input[type=number] {
    width:100%; padding:10px 12px; border:1px solid #cbd5e1; border-radius:8px; font-size:14px; outline:none;
  }
  .form-row input:focus { border-color:#2563eb; box-shadow:0 0 0 3px rgba(37,99,235,.12); }
  .grid2 { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
  .hint { font-size:12.5px; color:#64748b; margin-top:5px; }
  .check { display:flex; align-items:flex-start; gap:8px; font-size:13.5px; margin:12px 0; }
  .check input { margin-top:3px; }
  .btn { display:inline-block; background:#2563eb; color:#fff; border:0; border-radius:8px; padding:11px 26px; font-size:15px; font-weight:600; cursor:pointer; text-decoration:none; }
  .btn:hover { background:#1d4ed8; }
  .btn.secondary { background:#e2e8f0; color:#334155; }
  .actions { margin-top:24px; display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; }
  .alert { border-radius:8px; padding:12px 16px; font-size:13.5px; margin-bottom:18px; }
  .alert.err { background:#fef2f2; border:1px solid #fecaca; color:#991b1b; }
  .alert.ok { background:#f0fdf4; border:1px solid #bbf7d0; color:#166534; }
  .alert.info { background:#eff6ff; border:1px solid #bfdbfe; color:#1e40af; }
  .summary { background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:14px 18px; font-size:14px; margin:14px 0; }
  .summary div { margin:4px 0; }
  .summary b { color:#0f172a; }
  code { background:#f1f5f9; padding:1px 6px; border-radius:5px; font-size:12.5px; }
  .foot { text-align:center; color:#94a3b8; font-size:12px; margin-top:22px; }
  ul.tight { margin:8px 0; padding-left:22px; }
  ul.tight li { margin:6px 0; font-size:14px; }
</style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <div class="brand">
      <h1>云途智航旅行社管理系统</h1>
      <p>MySQL 安装向导 · 适用于虚拟主机 / 云服务器（MySQL 5.7+）</p>
    </div>

    <div class="steps">
      <span class="step <?= $cur>=1?'on':'' ?>">1. 环境检测</span>
      <span class="step <?= $cur>=2?'on':'' ?>">2. 数据库</span>
      <span class="step <?= $cur>=3?'on':'' ?>">3. 管理员</span>
      <span class="step <?= $cur>=4?'done':'' ?>">4. 完成</span>
    </div>

<?php if ($step === 'welcome'): ?>
  <h2>第一步：运行环境检测</h2>
  <table class="env">
    <?php foreach (Installer::checkEnvironment() as $c): ?>
      <tr>
        <td class="<?= $c['ok'] ? 'ok' : 'warn' ?>"><?= $c['ok'] ? '通过' : '警告' ?></td>
        <td><?= h($c['name']) ?></td>
        <td class="detail"><?= h($c['detail']) ?></td>
      </tr>
    <?php endforeach; ?>
  </table>
  <div class="alert info">本系统默认也支持 SQLite（免安装、零配置）；本向导仅用于配置 MySQL。若使用虚拟主机，请先在主机面板创建数据库并记下库名、用户名与密码。</div>
  <div class="actions">
    <span></span>
    <a class="btn" href="?step=db">下一步：配置数据库 →</a>
  </div>

<?php elseif ($step === 'db'): ?>
  <h2>第二步：填写数据库信息</h2>
  <?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>
  <form method="post" action="?step=db">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="test_db">
    <div class="grid2">
      <div class="form-row">
        <label>数据库主机</label>
        <input type="text" name="host" value="<?= h($db['host'] ?? '127.0.0.1') ?>" required>
        <div class="hint">虚拟主机通常为 localhost 或面板提供的主机地址</div>
      </div>
      <div class="form-row">
        <label>端口</label>
        <input type="number" name="port" value="<?= h($db['port'] ?? 3306) ?>" required>
      </div>
    </div>
    <div class="grid2">
      <div class="form-row">
        <label>数据库名</label>
        <input type="text" name="dbname" value="<?= h($db['dbname'] ?? '') ?>" placeholder="例如 vgrxgj4me9（主机面板分配）" required>
      </div>
      <div class="form-row">
        <label>数据库用户名</label>
        <input type="text" name="user" value="<?= h($db['user'] ?? '') ?>" required>
      </div>
    </div>
    <div class="form-row">
      <label>数据库密码</label>
      <input type="password" name="pass" value="" autocomplete="new-password" placeholder="填写数据库密码（失败后需重新输入）">
    </div>
    <div class="check">
      <input type="checkbox" name="create_db" value="1" id="create_db" <?= !empty($db['create_db']) ? 'checked' : '' ?>>
      <label for="create_db" style="margin:0;font-weight:400;">数据库不存在时自动创建（需该账号有建库权限；虚拟主机通常已在面板建好库，可不勾）</label>
    </div>
    <div class="actions">
      <a class="btn secondary" href="?step=welcome">← 上一步</a>
      <button class="btn" type="submit">测试连接并下一步 →</button>
    </div>
  </form>

<?php elseif ($step === 'admin'): ?>
  <h2>第三步：创建超级管理员</h2>
  <?php if ($error): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>
  <div class="summary">
    已连接数据库：<b><?= h($db['host'] ?? '') ?>:<?= h($db['port'] ?? 3306) ?> / <?= h($db['dbname'] ?? '') ?></b>（用户 <?= h($db['user'] ?? '') ?>）
  </div>
  <form method="post" action="?step=admin">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="install">
    <div class="grid2">
      <div class="form-row">
        <label>管理员登录名</label>
        <input type="text" name="admin_code" value="admin" required>
      </div>
      <div class="form-row">
        <label>显示名称</label>
        <input type="text" name="admin_name" value="超级管理员">
      </div>
    </div>
    <div class="grid2">
      <div class="form-row">
        <label>登录密码（至少 6 位）</label>
        <input type="password" name="admin_pass" autocomplete="new-password" required>
      </div>
      <div class="form-row">
        <label>确认密码</label>
        <input type="password" name="admin_pass2" autocomplete="new-password" required>
      </div>
    </div>
    <div class="check">
      <input type="checkbox" name="write_config" value="1" id="write_config" checked>
      <label for="write_config" style="margin:0;font-weight:400;">生成 <code>app/config.local.php</code> 保存数据库连接（虚拟主机无环境变量时必须勾选；本机已用环境变量联调可取消）</label>
    </div>
    <div class="check">
      <input type="checkbox" name="seed_nav" value="1" id="seed_nav" checked>
      <label for="seed_nav" style="margin:0;font-weight:400;">写入基础导航栏目（首页/国内/周边/签证/会议/攻略/公司/会员，共 8 条；不含演示线路与资讯）</label>
    </div>

    <div style="border:1px dashed #cbd5e1;border-radius:10px;padding:14px 16px;margin:18px 0;background:#f8fafc;">
      <div class="check" style="margin-top:0;">
        <input type="checkbox" name="emergency_enable" value="1" id="emergency_enable">
        <label for="emergency_enable" style="margin:0;font-weight:600;">同时创建应急超管（可选，推荐）</label>
      </div>
      <div class="hint" style="margin:4px 0 12px;">应急超管为隐藏账号（默认 <code>administrator</code>），<b>默认锁定</b>：仅当服务器 <code>public/.emergency/</code> 内钥匙文件内容与 <code>app/config.php</code> 的 <code>emergency.fingerprint</code> 匹配时才能登录，用于日常超管遗忘密码或被锁在门外时兜底。安装后需按部署文档《应急超管与钥匙使用指南》生成并配置钥匙；不勾选则只建上面的日常超管。</div>
      <div class="grid2">
        <div class="form-row" style="margin-bottom:10px;">
          <label>应急账号登录名</label>
          <input type="text" name="emergency_code" value="administrator" autocomplete="off">
        </div>
        <div class="form-row" style="margin-bottom:10px;">
          <label>显示名称（可留空）</label>
          <input type="text" name="emergency_name" value="应急管理员" autocomplete="off">
        </div>
      </div>
      <div class="grid2">
        <div class="form-row" style="margin-bottom:0;">
          <label>应急账号密码（至少 6 位）</label>
          <input type="password" name="emergency_pass" autocomplete="new-password" placeholder="勾选后必填">
        </div>
        <div class="form-row" style="margin-bottom:0;">
          <label>确认密码</label>
          <input type="password" name="emergency_pass2" autocomplete="new-password" placeholder="再次输入">
        </div>
      </div>
    </div>

    <div class="actions">
      <a class="btn secondary" href="?step=db">← 上一步</a>
      <button class="btn" type="submit">开始安装</button>
    </div>
  </form>

<?php elseif ($step === 'done'): ?>
  <h2>安装完成</h2>
  <div class="alert ok">数据库表与管理员已创建成功，请按下面清单完成收尾。</div>
  <div class="summary">
    <div>数据表：<b><?= (int)($result['tables'] ?? 0) ?></b> 张（执行建表语句 <?= (int)($result['schema_statements'] ?? 0) ?> 条）</div>
    <div>基础导航：<b><?= (int)($result['nav_sections'] ?? 0) ?></b> 条</div>
    <div>超级管理员：<b>id=<?= (int)($result['admin']['id'] ?? 0) ?></b>（<?= !empty($result['admin']['created']) ? '新建' : '已存在并更新' ?>；登录名即上一步填写的管理员账号）</div>
    <?php if (!empty($result['emergency_admin'])): ?>
      <div>应急超管：<b>id=<?= (int)($result['emergency_admin']['id']) ?></b>（<?= !empty($result['emergency_admin']['created']) ? '新建' : '已存在并更新' ?>；账号 <code><?= h($emCode) ?></code>，默认锁定，需钥匙激活）</div>
    <?php endif; ?>
    <?php if (!empty($result['config_file'])): ?>
      <div>配置文件：<code><?= h($result['config_file']) ?></code></div>
    <?php endif; ?>
    <div>安装锁：<code><?= h($result['lock_file']) ?></code></div>
  </div>
  <?php if (!empty($result['emergency_admin'])): ?>
  <div class="alert info">
    应急超管已创建但<b>当前处于锁定状态</b>。请在服务器命令行执行 <code>php scripts/emergency.php genkey --write</code> 一键生成钥匙并写入配置（无 CLI 的虚拟主机按部署文档《应急超管与钥匙使用指南》手动生成指纹并 FTP 投放钥匙文件）；钥匙明文请离线妥善保管，应急登录后及时删除 <code>public/.emergency/</code> 内钥匙文件。
  </div>
  <?php endif; ?>
  <ul class="tight">
    <li><b>立即删除安装目录</b> <code>public/install/</code>（或至少删除本文件），避免被重复访问。</li>
    <li>访问后台 <code>/admin/</code>，使用刚设置的管理员账号登录，并<b>立即修改为强密码</b>。</li>
    <li>虚拟主机请确认 <code>app/config.local.php</code> 权限为 640/644 且不可被 Web 直接下载（.htaccess 已禁止访问 app 目录）。</li>
    <li>上线前关闭演示支付开关（<code>payment.allow_mock=false</code> 或环境变量 <code>PAY_ALLOW_MOCK=0</code>），并替换站点名称、资质、ICP 等演示信息。</li>
    <li>建议在主机面板定期备份数据库与 <code>public/uploads/</code> 目录。</li>
  </ul>
  <div class="actions">
    <span></span>
    <a class="btn" href="/admin/">前往后台登录 →</a>
  </div>

<?php elseif ($step === 'installed'): ?>
  <h2>系统已安装</h2>
  <div class="alert info">检测到安装锁 <code>data/install.lock</code> 或配置文件 <code>app/config.local.php</code>，安装向导已锁定，防止重复安装覆盖数据。</div>
  <ul class="tight">
    <li>若要重新安装，请先删除 <code>data/install.lock</code> 与 <code>app/config.local.php</code>（注意：重新导入表结构不会清空已有数据，但请先备份数据库）。</li>
    <li>后台地址：<a href="/admin/">/admin/</a>；前台首页：<a href="/">/</a>。</li>
  </ul>
  <div class="actions">
    <span></span>
    <a class="btn" href="/admin/">前往后台 →</a>
  </div>
<?php endif; ?>

    <div class="foot">云途智航旅行社管理系统 · 安装向导（MySQL 5.7+）</div>
  </div>
</div>
</body>
</html>
