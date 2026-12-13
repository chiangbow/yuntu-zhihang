# 云途智航旅行社管理系统（开源版）

> [English](README.md) · **简体中文**

> 一套面向中小旅行社的**原生 PHP 旅行社业务管理系统**：前台线路/资讯/定制咨询/会员中心，后台线路、订单、会员、栏目、Banner、导航悬浮图、Pixabay 选图、备份恢复、应急管理员与授权验签等完整能力。
>
> 代码采用 **MIT License** 开源，文档采用 **CC BY 4.0**；可免费用于个人与商业用途（详见文末许可）。

- 作者：**ChiangBow**
- 联系邮箱：**caochiangbow@gmail.com**（技术交流 / 问题反馈）
- 当前后台版本：**V1.0.0**

---

## 界面预览

> 以下截图取自随包演示数据，本地按第三节 3 步启动即可复现；点击图片可查看完整长图（`docs/screenshots/`）。

| 前台首页 | 国内线路列表（筛选 + 分页） |
| :---: | :---: |
| [<img src="docs/screenshots/01-home.jpg" width="400" alt="前台首页">](docs/screenshots/01-home.jpg) | [<img src="docs/screenshots/02-tour-list.jpg" width="400" alt="线路列表">](docs/screenshots/02-tour-list.jpg) |

| 线路详情（日历价 + 一键预订） | 定制旅游咨询（前台表单） |
| :---: | :---: |
| [<img src="docs/screenshots/03-tour-detail.jpg" width="400" alt="线路详情">](docs/screenshots/03-tour-detail.jpg) | [<img src="docs/screenshots/04-custom-inquiry.jpg" width="400" alt="定制咨询">](docs/screenshots/04-custom-inquiry.jpg) |

| 后台 · 线路管理（栏目筛选、置顶推荐、批量移动） | 后台 · 图片 / 轮播管理（含 Pixabay 选图） |
| :---: | :---: |
| [<img src="docs/screenshots/05-admin-tours.jpg" width="400" alt="后台线路管理">](docs/screenshots/05-admin-tours.jpg) | [<img src="docs/screenshots/06-admin-banners.jpg" width="400" alt="后台轮播管理">](docs/screenshots/06-admin-banners.jpg) |

| 后台 · 站点设置（品牌、主题色、联系方式、Logo 与二维码） |  |
| :---: | :---: |
| [<img src="docs/screenshots/07-admin-settings.jpg" width="400" alt="后台站点设置">](docs/screenshots/07-admin-settings.jpg) | 前台主题色支持商务蓝 / 清新绿 / 金黄 / 中国红 / 沉稳黑 / 典雅紫与整站黑白模式，保存后立即生效 |

---

## 一、功能概览

**前台（游客 / 会员）**

- 首页：品牌导航、搜索、目的地快捷筛选、Banner、国内/国际/周边/签证线路、会议与攻略资讯、定制旅游入口。
- 线路列表与详情：按栏目（国内/国际/周边/签证）、目的地、关键词筛选；线路封面、图集、行程、预订。
- 资讯 / 公司介绍 / 单页栏目；定制旅游留言（人工跟进闭环）。
- 会员中心：注册 / 登录 / 找回密码、我的订单、复购、积分与等级、消息、资料维护。
- 图形验证码、表单查重、XSS 过滤、上传安全校验。

**后台（管理员）**

- 仪表盘、订单管理（含费用、凭证、消息、支付状态）、线路 / 资讯 / 栏目 / 分类 / 目的地管理。
- 会员管理、定制咨询跟进、Banner 与首页板块、导航悬浮图（Pixabay 选图 + 来源流水）。
- 站点设置（SMTP、Pixabay Key、备案/版权/主题色等）、管理员与角色、后台操作日志、图片使用记录。
- 数据备份 / 恢复 / 一键重置（CLI，含 zip-slip 防护与重置前自动备份）。
- 应急超管机制（钥匙双因子、fail-closed、操作不入日志）、授权验签页（公钥验签）。

**技术特性**

- 原生 PHP 8.0+，**无 Composer 依赖**，上传即可运行。
- **SQLite / MySQL 双数据库适配**：默认 SQLite 开箱即用，也可切换 MySQL 5.7+。
- 前后台分离的轻量 MVC 结构（`app/core`、`app/models`、`app/views`）。
- 内置 PHP 内置服务器路由脚本 `scripts/router.php`，也可部署到 Nginx / Apache / 虚拟主机。

---

## 二、环境要求

| 组件 | 要求 |
| --- | --- |
| PHP | **8.0 或更高**（代码使用 `str_starts_with`、`match` 等 PHP 8 语法） |
| PHP 扩展 | `pdo_sqlite`（默认）或 `pdo_mysql`（用 MySQL 时）、`mbstring`、`json`、`gd`、`fileinfo` |
| 数据库 | SQLite 3（默认，无需额外服务）；或 MySQL 5.7+ / MariaDB 10.3+ |
| Web 服务器 | PHP 内置服务器（本地体验）、Nginx、Apache 或支持 PHP 的虚拟主机 |
| 目录权限 | `data/`、`public/uploads/`、`public/` 需可写；`app/` 仅 MySQL 安装器写 `config.local.php` 时需可写 |

**不会装 PHP / 不确定扩展是否齐全？**

- 本地 Windows 试用：可安装 phpStudy（小皮面板）或 PHP for Windows，并把 `php.exe` 所在目录加入系统 PATH，命令行执行 `php -v` 能看到版本即可。
- 虚拟主机 / 宝塔面板：在面板「PHP 版本」选择 **8.0 或更高**，在「PHP 扩展」中确认启用 `pdo_sqlite`（SQLite）或 `pdo_mysql`（MySQL）、`mbstring`、`gd`、`fileinfo`、`zip`、`openssl`。
- 命令行自检：Windows PowerShell 执行 `php -m | Select-String "pdo_sqlite|pdo_mysql|gd|fileinfo|mbstring|zip|openssl"`；Linux/macOS 执行 `php -m | grep -iE "pdo_sqlite|pdo_mysql|gd|fileinfo|mbstring|zip|openssl"`。
- MySQL 的 Web 安装向导（`/install/`）会自动检测 PHP 版本与扩展；SQLite 开箱体验无需安装向导，CLI 安装器见下文。

---

## 三、快速开始（SQLite，最快 3 步）

> 开源包**已附带 SQLite 演示库** `data/vgrxgj4me9.db` 与 `public/uploads/` 演示图片，解压后可直接体验，**本地试用停在本节即可，无需跑第四节安装**；只有要做干净正式站 / 切换 MySQL 时才看第四节。

```bash
# 1. 进入站点根目录（含 public/、app/、scripts/ 的目录）
#    Windows 示例：cd D:\web ；macOS/Linux 示例：cd /path/to/web（替换为实际解压目录）
cd /path/to/web

# 2. 启动 PHP 内置服务器（Windows / macOS / Linux 均可）
#    注意：php -S 仅用于本地试用/开发（单线程开发服务器），不能用于正式对外网站；
#    生产环境请用 Nginx/Apache（见本节末尾与第九节）。
php -S 127.0.0.1:8000 -t public scripts/router.php

# 3. 浏览器访问（后台登录账号：admin / admin888，见下方演示账号表）
#    前台：http://127.0.0.1:8000/
#    后台：http://127.0.0.1:8000/admin/
```

- 后台登录页：`http://127.0.0.1:8000/admin/?a=login`（日常用 `admin` / `admin888`；`administrator` 为锁定的应急账号，见第六节）。

**生产环境（Nginx / Apache / 虚拟主机）路由配置**：网站根目录必须指向 **`public/`**（不是包根目录），否则 `app/`、`data/`、`scripts/` 会被直接访问，且前台干净 URL（`/list`、`/tour`、`/custom`、`/member` 等）会 404。

- **Apache**：包内 `public/.htaccess` 已自带前端控制器 rewrite（把不存在的路径转发到 `index.php`）与敏感路径防护；需确认主机开启 `mod_rewrite` 且站点目录允许 `.htaccess`（`AllowOverride All`）。
  - **phpStudy（小皮面板）建站注意（2026-12-10 真机 Apache 2.4.39 + PHP 8.2.9 NTS/mod_fcgid 验证）**：
    ① 网站根目录必须选到 `public` 这一层（不是包根目录）；② PHP 版本选 NTS 即可（面板用 mod_fcgid/FastCGI，`public/uploads/.htaccess` 已用 `<IfModule mod_php.c>` 兼容，无需改）；
    ③ **会话目录可写性（代码已内置自愈，推荐仍显式配置）**：phpStudy 精简 `php.ini` 常未设 `session.save_path`，Windows 下空值会回退到 `C:\WINDOWS`，而 Apache/FastCGI 身份无写权限，曾导致 `session_start()` 报 `Permission denied`、验证码裂图、后台登录页顶部 Warning 甚至白屏。**本系统 `app/bootstrap.php` 已在 `session_start()` 前自动检测**：php.ini 已配可写目录则尊重配置；未配置且系统临时目录可写（Linux/宝塔默认 `/tmp`）则保持默认；当前目录不可写时依次兜底到 `系统临时目录/yuntu_sessions`、项目内 `data/sessions`（`data/` 在 `public/` 之外，URL 不可达），因此买家即使不改 php.ini 也能正常跑。若希望会话文件集中在 phpStudy 目录、便于清理，可在该 PHP 版本 `php.ini`（phpStudy「软件管理 → PHP → 设置 → 配置文件」）`[PHP]` 段显式配置（目录不存在就手动新建，保存后重启 Apache，路径按安装盘调整）：
    ```ini
    session.save_handler=files
    session.save_path="D:/phpstudy_pro/Extensions/tmp/session"
    sys_temp_dir="D:/phpstudy_pro/Extensions/tmp"
    upload_tmp_dir="D:/phpstudy_pro/Extensions/tmp/upload"
    ```
    注意：若 `data/` 与系统临时目录都不可写（极端权限锁定），自愈也无法建立会话，此时需手动给 `data/` 写权限或按上面显式指定可写目录。
    ④ **ErrorDocument 会把 403 掩盖成 404，且要注意主配置全局生效**：phpStudy 不仅在站点 vhost 里生成 `ErrorDocument 403 /error/403.html`，其主 `conf/httpd.conf`（约 568–579 行）也有一组全局 `ErrorDocument ... /error/xxx.html`，而包内**没有 `public/error/` 目录**；错误页内部子请求被 rewrite 兜底到 `index.php`，使 Apache 原本的 403 最终显示成 PHP 的 404 页面（文件内容不会泄露，仅状态码被掩盖）。仅注释 vhost 里的行可能仍被主配置覆盖，**最稳妥是在站点 vhost 的 `<VirtualHost>` 内显式覆盖为内置默认页**：
    ```apache
    ErrorDocument 400 default
    ErrorDocument 403 default
    ErrorDocument 404 default
    ErrorDocument 500 default
    ```
    保存后重启 Apache，`/.htaccess`、`/data/xxx.db`、`/app/config.php`、`/uploads/x.php` 即恢复纯正 403（Apache 默认页，无 `X-Powered-By`）。
    ⑤ 建站后用 `/list`、`/custom`、`/member` 验证内页不 404，用 `/.htaccess`、`/data/xxx.db` 验证返回 403，用 `/captcha`（前台）和 `/admin/?a=captcha`（后台）确认返回 `image/png` 且能正常显示。
- **Nginx**：不读取 `.htaccess`，需在站点 `server` 配置中加入 `try_files` 路由（把下面 `root` 改成你的 `public` 绝对路径，`fastcgi_pass` 按面板 PHP 版本调整）：

```nginx
server {
    listen 80;
    server_name your-domain.com;
    root /www/wwwroot/web/public;          # 必须指向 public 目录
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;   # 前台干净 URL 路由
    }
    location ~ \.php$ {
        fastcgi_pass 127.0.0.1:9000;        # 宝塔/phpStudy 常见为 unix socket 或 9000 端口
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }
    location ^~ /.emergency/ { deny all; }                 # 应急钥匙目录禁止直访
    location ~* \.(db|sqlite|sqlite3|sql|md|log|ini|env|bak|zip|pem|key)$ { deny all; }
    location ^~ /uploads/ { location ~ \.php$ { deny all; } }  # 上传目录禁止执行 PHP
}
```

- **IIS**：可用 URL Rewrite 把不存在的路径转发到 `index.php`，并在请求筛选中拒绝 `.db/.sql/.pem/.key` 与 `/.emergency/`；完整说明见《双数据库部署与联调说明.md》第 3.3 节。
- 虚拟主机/宝塔面板通常在「网站设置 → 运行目录/网站目录」把运行目录设为 `public`，并在「伪静态」里粘贴上述 `try_files` 规则。

> 随包演示库仅供开箱体验（无 `data/install.lock` 属正常）；演示图片可直接保留，正式商用前按 [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md) 评估替换。**正式部署请走第四节全新安装**，安装完成后生成 `data/install.lock`，并删除 `public/install/` 安装向导目录与演示数据、演示账号（见第四节、第九节）。

### 演示账号（仅用于开箱体验，正式部署请立即改密）

| 角色 | 账号 | 密码 | 说明 |
| --- | --- | --- | --- |
| 后台超级管理员 | `administrator` | `admin888` | 应急超管（默认锁定，需应急钥匙激活，见第六节）；日常体验请用 `admin` 或 `test` |
| 后台超级管理员 | `admin` | `admin888` | 日常超管 |
| 后台管理员 | `test` | `admin888` | **开源 demo 保留的演示管理员**（开箱体验用）；正式上线请改强密码，或在后台停用 / 删除 |
| 前台会员 | `testmember` | `admin888` | 演示会员（手机号 13900000000） |

> 以上密码均为演示种子密码，**上线前必须全部修改**；后台登录已开启图形验证码。

> **第一次拿到本包？** 建议先按第三节「3 步快速开始」在本地把站点跑起来（SQLite 开箱即用），再读 [LICENSE](LICENSE)（代码 MIT）、[docs/LICENSE-DOCS](docs/LICENSE-DOCS)（文档 CC BY 4.0）与 [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md)（素材声明）；随后按需读 [docs/使用说明书.md](docs/使用说明书.md)（完整操作手册），用 MySQL 或部署到服务器时再读 [docs/双数据库部署与联调说明.md](docs/双数据库部署与联调说明.md)。完整清单见第十节「文档阅读指引」。

---

## 四、全新安装（不带演示数据 / 切换数据库）

### 方式 A：SQLite 一键命令行安装（推荐用于全新空库）

```bash
php scripts/install_sqlite.php \
  --admin=admin --admin-pass=你的强密码 \
  --emergency=administrator --emergency-pass=应急强密码
```

常用参数：

- `--admin=CODE` / `--admin-pass=PASS`：首个日常超级管理员（密码至少 6 位）。
- `--admin-name=名称`：管理员显示名。
- `--emergency=CODE` / `--emergency-pass=PASS`：同时创建应急超管（默认锁定，需钥匙激活）。
- `--no-seed-nav`：不写入最小导航与后台菜单。
- `--force`：库内已有管理员时仍幂等补建表/补播数据（不删除现有数据）。
- `--help`：查看完整帮助。

说明：SQLite 库文件路径由 `app/config.php` 的 `sqlite.path` 决定（默认 `data/vgrxgj4me9.db`），安装脚本**不提供 `--db` 参数**；如需全新空库，请先移走或删除现有 `data/vgrxgj4me9.db` 再执行。安装完成会写入 `data/install.lock`。

> **方式 A 是全新空库**：只建表、写入最小导航与命令行指定的管理员（及可选应急账号），**不含**演示线路、资讯、会员与 `test`/`testmember` 账号；想要开箱演示数据请保留随包 `data/vgrxgj4me9.db`（第三节）。

### 方式 B：MySQL 安装

1. 先在 MySQL 中创建数据库（或让安装器自动建库），字符集 `utf8mb4`。
2. 执行：

```bash
php scripts/install_mysql.php \
  --host=127.0.0.1 --port=3306 \
  --dbname=你的库名 --user=用户名 --pass=密码 \
  --create-db \
  --admin=admin --admin-pass=你的强密码 \
  --emergency=administrator --emergency-pass=应急强密码
```

常用参数：`--host/--port/--dbname/--user/--pass`、`--create-db`（自动建库）、`--no-write-config`（仅导表不写 `app/config.local.php`、不写安装锁）、`--no-seed-nav`、`--no-check`、`--help`。

3. 安装后在 `app/config.local.php`（或环境变量）中配置 MySQL 连接，将 `db_driver` 设为 `mysql`；也可通过 Web 安装向导 `/install/` 完成。手工创建 `config.local.php` 的完整 MySQL 模板见《双数据库部署与联调说明.md》6.2 节。

> 双库结构对齐：SQLite 由 `app/core/schema.php` 运行时建表，MySQL 建表脚本为 `app/core/schema_mysql.sql`；两者表结构保持一致。

### 方式 C：Web 安装向导（仅支持 MySQL）

浏览器访问 `/install/`，按向导检测环境、填写数据库与管理员信息即可。**Web 向导仅服务 MySQL 安装；SQLite 没有 Web 向导，请使用方式 A（CLI）或直接用随包 demo 库开箱体验。** 安装完成后请删除 `public/install/` 目录。

### 方式 D：虚拟主机 / 宝塔面板首次部署（小白串联）

1. 上传整个开源包到主机（或把 `public/` 目录内的文件上传到网站根 `wwwroot`）；
2. 面板「网站设置 → 运行目录 / 网站目录」设为 **`public`**（关键，否则 `app/data` 暴露、前台内页 404）；
3. PHP 选 **8.0+** 并开启 `pdo_sqlite`/`pdo_mysql`、`mbstring`、`gd`、`fileinfo`、`zip`、`openssl`（见第二节）；
4. 配置伪静态/路由：Apache 用包内 `.htaccess`（开启 `mod_rewrite`、`AllowOverride All`）；Nginx 用第三节的 `try_files` 样例；
5. 选数据库：**SQLite 无需建库**，直接访问域名即可（随包 demo 库）；**MySQL** 先在面板建 `utf8mb4` 库与账号，再访问 `/install/` 跑方式 C 向导；
6. 后台 `/admin/` 用 `admin` / `admin888` 登录，**立即改密**；
7. 删除 `public/install/` 目录；
8. 确认全新安装已生成 `data/install.lock`，且 `data/`、`public/uploads/` 对 PHP 运行用户可写；
9. 生产关闭 Mock 支付（`payment.allow_mock=false` 或 `PAY_ALLOW_MOCK=0`）、不设置 `APP_DEBUG`、保持后台与会员验证码开启；
10. 配置 CLI 或面板定时备份并定期下载到本地离线保存（见第九节与《使用说明书.md》第 8 章）。

> 更细的面板操作、MySQL 建库、无 SSH 应急恢复与上线检查清单，见《双数据库部署与联调说明.md》第 3、5、8.4、10 节。

---

## 五、配置说明

主配置文件为 `app/config.php`（随包提供安全默认值）；**本机/部署环境的敏感覆盖项放在 `app/config.local.php`（不随开源包分发，缺失时自动使用 `config.php` 默认值）**。SQLite 默认无需该文件；MySQL 手工创建时的完整模板见《双数据库部署与联调说明.md》6.2 节。

关键配置项：

- `db_driver`：`sqlite`（默认）或 `mysql`。
- `sqlite.path`：SQLite 数据库路径（默认 `__DIR__.'/../data/vgrxgj4me9.db'`）。
- `mysql`：`host/port/dbname/user/pass/charset`。
- `emergency.fingerprint`：应急钥匙内容的 SHA-256 指纹；**默认空 = 应急机制 fail-closed（应急账号锁定）**。
- `license.site_code` / `license.public_key`：授权站点标识与验签公钥；开源基线公钥为空，部署者用 `scripts/license_genkey.php` 生成自有密钥对后在 `config.local.php` 配置（见第七节）。
- `payment.allow_mock`：模拟支付开关，开源基线为 `false`（关闭）。
- `site.*`：站点名称、Logo、备案号、版权、联系方式、主题色等演示默认值，正式部署请在后台「站点设置」或 `config.local.php` 中替换。

敏感凭据（SMTP 密码、Pixabay API Key、短信密钥等）**默认全部为空**，请在后台「站点设置」中填写，或写入 `config.local.php` / 环境变量；不要把真实密钥提交到公开仓库。

---

## 六、应急管理员与钥匙（无 SSH 也可恢复）

> **本地试用可跳过本节**：开箱 demo 日常用 `admin` / `test` 登录即可；应急钥匙是生产环境忘记管理员密码、后台被锁时的兜底恢复机制，建议正式部署到服务器后再按本节配置。

系统内置**应急超管**机制，用于忘记管理员密码、后台被锁等紧急场景。应急账号默认 `emergency=1` 且**锁定**，必须持有与指纹匹配的应急钥匙才能进入密码校验，属于“钥匙 + 密码”双因子，且应急操作不写入普通后台操作日志。

**生成自己的应急钥匙（部署后执行一次）：**

```bash
# 仅打印钥匙明文与 SHA-256 指纹（不写文件）
php scripts/emergency.php genkey

# 一键生成并把指纹写入 app/config.local.php（推荐）
php scripts/emergency.php genkey --write
```

其他 CLI 动作：

```bash
php scripts/emergency.php list                 # 列出全部账号（含应急标记）
php scripts/emergency.php unlock <账号>        # 临时解除应急锁定
php scripts/emergency.php relock <账号>         # 重新标记为应急账号
php scripts/emergency.php resetpass <账号> <新密码>  # 重置任意账号密码（至少 6 位）
```

**没有命令行（虚拟主机 / 只有 FTP）时：**

1. 在本地用任意方式生成一段随机钥匙串，计算其 SHA-256；
2. 将指纹写入 `app/config.local.php` 的 `emergency.fingerprint`（或设置环境变量 `EMERGENCY_KEY_HASH`）；
3. 将钥匙明文放到 Web 根下的隐藏目录 `public/.emergency/`（文件名如 `k_local.txt`），或按部署文档通过 FTP 临时投放；
4. 用应急账号 + 钥匙登录后台处理问题，**用完立即删除钥匙文件并重新锁定**。

> 完整的无 SSH 应急恢复 SOP（SQLite / MySQL 两种库的恢复方法、FTP 投放、用完即删、目录防护）见 `docs/` 下的部署与运维文档。
>
> 安全提示：`public/.emergency/` 应在 Web 服务器配置中禁止外部直接访问（Nginx 示例：`location ^~ /.emergency/ { deny all; }`）；钥匙等同于管理员凭证，请离线妥善保管，不要提交到 Git 或公开分发。

---

## 七、授权工具链（开源，可自建签发 / 验签体系）

> **可选高级功能，普通免费部署可跳过**：开源基线 `license.public_key` 为空，不配置公钥即不启用签名校验、站点长期有效；只有当你要自建授权签发/验签体系（为客户站点签发期限凭证）时才需要阅读本节。

本系统内置一套**开源的授权签发与验签工具链**，采用 RSA-SHA256 非对称签名。拿到源码的部署者（集成商 / 站长）可以生成**自己的密钥对**，为自己的客户站点签发授权凭证，客户站点后台导入后由公钥验签。作者 ChiangBow 不随包分发任何私钥，密钥对由各部署者自行生成与保管。

**角色与密钥：**

- **私钥 `license_private.pem`（印章，务必保密）**：在签发方电脑用 `scripts/license_genkey.php` 生成，用于签发凭证；**切勿放入 Web 根目录、切勿提交 Git、切勿随客户站点分发**。
- **公钥 `license_public.pem`（验章，可公开）**：填入客户站点 `app/config.local.php` 的 `license.public_key`，用于验签。
- **凭证 JSON**：由 `scripts/license_sign.php` 用私钥签发，粘贴到客户站点后台「授权期限管理」。

**签发方操作（命令行）：**

```bash
# 1) 生成自己的密钥对（私钥/公钥输出到指定目录；Windows 会自动探测 openssl.cnf）
php scripts/license_genkey.php --out=./license-keys

# 2) 用私钥为客户站点签发授权（到期日 + 客户域名 site_code，须与客户站点配置完全一致）
php scripts/license_sign.php 2027-12-31 www.customer.com \
  --key=./license-keys/license_private.pem --out=license_customer.json
# Windows 也可运行 scripts\make_license.bat 2027-12-31 www.customer.com
```

**客户站点操作（验签方）：**

1. 把签发方提供的公钥 PEM 写入客户站点 `app/config.local.php`（深度覆盖默认空公钥）：

```php
<?php
return [
    'license' => [
        'site_code'  => 'www.customer.com', // 与签发时的 site 完全一致
        'public_key' => <<<'PEM'
-----BEGIN PUBLIC KEY-----
（此处粘贴公钥 PEM 内容）
-----END PUBLIC KEY-----
PEM,
    ],
];
```

2. 用应急超管登录后台 →「系统 → 授权期限管理」（**仅应急超管可见**），粘贴凭证 JSON 并保存。
3. 系统依次校验：站点标识匹配 → 公钥验签 → 到期日期；任一不过则授权无效、前台按到期处理。凭证留空保存即清除授权、恢复长期有效。

**安全说明：**

- 开源基线 `app/config.php` 的 `license.public_key` 默认为**空**：未配置公钥时不启用签名校验，无凭证则站点长期有效；**一旦要导入授权凭证，必须先配置公钥**，否则后台会拒绝导入（防止伪造凭证）。
- 私钥等同于签发权限，请离线备份并限制文件权限；私钥泄露后应更换密钥对并重新签发。
- 授权模块与「应急管理员」是两套独立机制：应急钥匙用于后台登录恢复（见第六节），授权密钥用于期限 / 站点授权验签，二者互不影响。
- 本项目已全面免费开源（MIT + CC BY 4.0），授权工具仅作为可复用的技术能力提供，供部署者自建签发 / 验签体系。

---

## 八、目录结构

```
web/
├── public/                 # Web 根目录（Nginx/Apache 根指向这里）
│   ├── index.php           # 前台入口
│   ├── admin/index.php     # 后台入口（登录 + 各管理页）
│   ├── install/            # Web 安装向导（装完建议删除）
│   ├── css/ js/ assets/    # 前台样式与脚本
│   ├── images/             # 内置占位/框架图
│   ├── uploads/            # 演示图片与运行期上传（开箱有图）
│   └── .htaccess           # Apache 路由与敏感路径防护
├── app/
│   ├── core/               # 核心类：DB、Config、Auth、Installer、Schema、Backup、EmergencyKey、License 等
│   ├── models/             # 数据模型（Member、Order、Tour、License、Section…）
│   └── views/              # 前台/后台视图模板
├── scripts/
│   ├── router.php          # PHP 内置服务器路由
│   ├── install_sqlite.php  # SQLite 一键安装/播种
│   ├── install_mysql.php   # MySQL 安装/播种
│   ├── emergency.php       # 应急管理员 CLI
│   ├── backup.php          # 备份/恢复/重置 CLI
│   ├── license_genkey.php  # 授权密钥对生成（签发方，CLI）
│   ├── license_sign.php    # 授权凭证签发（签发方，CLI）
│   └── make_license.bat    # Windows 签发包装脚本
├── database/               # 手工建表 SQL（如定制咨询表）
├── data/                   # SQLite 数据库、安装锁、备份与合同（运行期数据；data/sessions/ 为会话自愈兜底目录，运行时自动生成）
├── docs/                   # 部署、运维、说明书与文档许可
├── LICENSE                 # 代码 MIT 许可证
├── THIRD_PARTY_NOTICES.md  # 第三方组件与素材许可声明
└── README.zh-CN.md         # 本文件（中文版）；README.md 为英文版
```

---

## 九、部署与运维要点

- **Web 根指向 `public/`**：不要把站点根指向仓库根目录，避免 `app/`、`data/`、`scripts/` 被直接访问；`scripts/router.php` 与 `public/.htaccess` 已对 `.db/.sql/.pem/.env/config.local.php/.emergency/` 等敏感路径做 403 拦截。
- **安装完成后**：删除 `public/install/`（无论是否使用过 Web 向导，生产环境都应删除）；全新安装会生成 `data/install.lock`（随包 demo 体验库无此锁，属正常）；`test`、`testmember` 为开源 demo 保留的演示账号（密码 `admin888`），仅用于开箱体验，正式部署前请改强密码或停用 / 删除。
- **备份**：当前使用 CLI 备份 `php scripts/backup.php backup`（数据库 + `public/uploads/` + `data/contracts`）；Web 后台在线备份/下载为后续增强（见《双数据库部署与联调说明.md》9.1）。服务器不留长期备份包，建议定期下载到本地离线保存。
- **恢复**：可通过后台备份恢复或直接还原数据库与 `public/uploads/`；本系统仅负责代码与应用层数据（库、uploads、data、代码文件）的还原，服务器、PHP 环境、上传超时、网络硬件属部署运维范畴。
- **双库切换**：SQLite 与 MySQL 表结构对齐，切换时需迁移数据并修改 `db_driver` 与连接配置；MySQL 5.7 为基线版本。
- **部署后常见报错速查**（详细见《使用说明书.md》第 11 章与《双数据库部署与联调说明.md》第 11 节）：
  - 前台内页（`/list`、`/custom`、`/member` 等）404：未配伪静态/路由，Nginx 用第三节 `try_files`、Apache 确认 `.htaccess` 生效；
  - 页面 500 / 白屏：PHP 版本低于 8.0 或缺少 `pdo_*`、`gd`、`fileinfo`、`mbstring`、`zip`、`openssl` 扩展，或 `data/`、`public/uploads/` 不可写；
  - 后台/前台验证码裂图、登录页顶部出现 `Warning: session_start(): open(C:\WINDOWS\sess_... Permission denied`：多为 Windows + phpStudy 下 `session.save_path` 为空回退到不可写的 `C:\WINDOWS`。本系统 `app/bootstrap.php` 已内置会话目录自愈（自动兜底到系统临时目录或 `data/sessions`），正常情况下无需手动改 php.ini；若仍报错，说明 `data/` 与系统临时目录均不可写，请给 `data/` 写权限，或按第三节 phpStudy 注意③显式配置 `session.save_path` 并重启 Apache。若验证码图片能下载但不显示，也可能是 `gd` 扩展未启用（`php -m` 查 `gd`）；
  - 敏感路径（`/.htaccess`、`/data/xxx.db`）返回 404 而非 403：多为 phpStudy 主 `httpd.conf` 全局 `ErrorDocument 403 /error/403.html` 指向不存在文件，错误页被前端控制器兜底成 404；在站点 vhost 内加 `ErrorDocument 403 default` 等覆盖（见第三节 phpStudy 注意④），文件内容本就不会泄露，仅状态码被掩盖；
  - MySQL 连不上：核对主机/端口/库名/账号密码，虚拟主机数据库主机常为 `localhost` 或主机商专用地址（非 `127.0.0.1`），并确认 `pdo_mysql` 已启用；
  - 上传失败：检查 `public/uploads/` 写权限与 PHP `upload_max_filesize`、`post_max_size`；
  - 后台 `/admin/` 403：Web 根未指向 `public/` 或防护规则拦截，确认运行目录与 `.htaccess`/Nginx 配置；
  - 访问 `/.htaccess`、`/data/xxx.db` 等敏感路径返回 404 而非 403：多为 phpStudy 等面板自动生成的 `ErrorDocument 403 /error/403.html` 指向不存在文件，错误页被前端控制器兜底成 404；注释/删除该 `ErrorDocument` 行后即恢复 403（文件内容本就不会泄露，仅状态码被掩盖）。
- **升级**：零散小改不频繁升版本，累计一批更新后统一升 `ADMIN_APP_VERSION` 并补充发布说明。

---

## 十、文档阅读指引（先读什么）

> 本开源包共 **6 篇文档 + 1 个数据清单**。建议按下面顺序阅读；标「必读」的在部署 / 分发前至少通读一遍。

### 1. 必读（上手与合规）

| 文档 | 读什么 |
| --- | --- |
| [README.zh-CN.md](README.zh-CN.md)（本文件） | 项目功能、环境要求、3 步快速启动、演示账号、全新安装、配置、应急与授权工具链、目录结构、部署要点 |
| [LICENSE](LICENSE) | **源代码 MIT 许可证全文**（无扩展名是开源标准，GitHub / Gitee 会自动识别；Windows 用记事本或任意文本编辑器打开即可）。可自由使用、修改、分发与商用，唯一条件是保留版权与许可声明 |
| [docs/LICENSE-DOCS](docs/LICENSE-DOCS) | **文档与说明材料的 CC BY 4.0 许可证全文**（README、使用说明书等文字素材适用）；署名 ChiangBow 即可共享与改编（含商用） |
| [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md) | 第三方组件与图片素材声明：jQuery、KinSlideshow、Pixabay 图片（179 张）、AI 生成演示图（含 8 张国旗）、运行期上传内容的责任边界；**对外分发前必读** |

### 2. 部署与运营（按场景读）

| 文档 | 什么时候读 |
| --- | --- |
| [docs/使用说明书.md](docs/使用说明书.md) | **技术 + 操作合并版完整说明书**（版权 / 版本 / 免责 / 第三方许可、安装、前后台操作、备份恢复、应急管理员、授权工具链、安全清单、FAQ、附录）；部署完成后日常运营、后台操作、安全加固时通读 |
| [docs/双数据库部署与联调说明.md](docs/双数据库部署与联调说明.md) | 使用 **MySQL**、做 SQLite/MySQL 切换、服务器部署、**无 SSH 应急恢复 SOP**（SQLite / MySQL 两种库的恢复方法、FTP 投放钥匙、用完即删）、授权自签工具链专项时读 |

### 3. 按需附件（一般不用通读）

| 文件 | 用途 |
| --- | --- |
| [docs/Pixabay图片使用清单.csv](docs/Pixabay图片使用清单.csv) | 179 张 Pixabay 图片的机器可读溯源明细（Pixabay ID / 作者 / 原始页 URL / SHA256 / 本地路径 / 用途）；版权问询、批量核对或替换图片时用表格软件筛选，无需逐行阅读 |

### 4. 许可关系一句话说明

- **代码**（`app/`、`public/`、`scripts/`、`database/` 等）适用 [LICENSE](LICENSE)（MIT）。
- **文档与说明文字**（README、`docs/` 下的说明书与本声明）适用 [docs/LICENSE-DOCS](docs/LICENSE-DOCS)（CC BY 4.0）。
- **第三方组件与图片**归原权利人所有，详见 [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md)；其中 Pixabay 图片明细见 [docs/Pixabay图片使用清单.csv](docs/Pixabay图片使用清单.csv)。
- 本包**不再提供 LICENSE.txt 副本**，[LICENSE](LICENSE) 为唯一 MIT 许可文件；`docs/LICENSE-DOCS` 同为无扩展名文件，用文本编辑器打开。

---

## 十一、许可与免责声明

- **源代码**：Copyright (c) 2026 ChiangBow，基于 **MIT License** 发布，可自由使用、修改、分发与商用，唯一条件是保留版权与许可声明。
- **文档与说明材料**：Copyright (c) 2026 ChiangBow，基于 **CC BY 4.0** 发布，署名 ChiangBow 即可自由共享与改编（含商用）。
- **第三方组件与图片**：jQuery、KinSlideshow、Pixabay 图片等归原权利人所有，详见 [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md)。
- 本软件按“现状（AS IS）”提供，作者不对适用性、无缺陷或不侵权作任何明示或默示担保；在法律允许的最大范围内，作者不对因使用本软件造成的任何直接或间接损失承担责任。详见 MIT 许可证免责条款。

---

## 十二、致谢

感谢所有使用、反馈与贡献的朋友。若本系统对您有帮助，欢迎保留后台与文档中的作者署名；问题反馈请联系 **caochiangbow@gmail.com**。
