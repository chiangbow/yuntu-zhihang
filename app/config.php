<?php
// 站点配置：本地联调使用 SQLite，上线部署到 Linux+MySQL 时把 DB_DRIVER 改为 mysql
// 安装向导/部署可在 app/config.local.php 提供覆盖配置（含数据库口令，不入库公开仓库）；该文件存在时深度合并覆盖默认值。
$cfg = [
    'db_driver' => getenv('DB_DRIVER') ?: 'sqlite', // sqlite | mysql

    // SQLite（本地默认）
    'sqlite' => [
        'path' => __DIR__ . '/../data/vgrxgj4me9.db',
    ],

    // MySQL（上线使用，西部数码主机 MySQL 5.7；主机面板分配后填写）
    'mysql' => [
        'host'    => getenv('DB_HOST') ?: '127.0.0.1',
        'port'    => getenv('DB_PORT') ?: 3306,
        'dbname'  => getenv('DB_NAME') ?: 'vgrxgj4me9',
        'user'    => getenv('DB_USER') ?: 'root',
        'pass'    => getenv('DB_PASS') ?: '',
        'charset' => 'utf8mb4',
    ],

    // 应急超管钥匙：目录位于 Web 根(public)下的隐藏目录；fingerprint 为钥匙内容的 sha256 指纹。
    // 开源/交付基线默认留空 = 未配置，应急账号一律锁定（fail-closed）。
    // 部署方启用方式（三选一，详见部署文档《应急超管与钥匙使用指南》）：
    //   1) 有 CLI：php scripts/emergency.php genkey --write（自动写 app/config.local.php 并落钥匙文件）；
    //   2) 无 CLI：在 app/config.local.php 写 'emergency'=>['fingerprint'=>'<sha256>']，或设环境变量 EMERGENCY_KEY_HASH；
    //   3) 钥匙明文用 FTP 投放到 public/.emergency/ 目录（文件名任意，内容仅钥匙明文），应急登录后立即删除。
    'emergency' => [
        'key_dir'     => '.emergency',          // 相对 Web 根的隐藏目录名
        'fingerprint' => getenv('EMERGENCY_KEY_HASH') ?: '',
    ],

    // 授权验签（开源工具链，自建密钥对）：
    //   开源基线不内置任何公钥（public_key 为空 = 未启用签名校验；无凭证时站点长期有效）。
    //   签发方用 scripts/license_genkey.php 生成自己的私钥/公钥：私钥离线保密（不随包、勿放 Web 根），
    //   公钥填入 app/config.local.php 的 license.public_key（深度覆盖本默认值）；再用 scripts/license_sign.php 签发。
    //   客户站点后台「授权期限管理」导入凭证，经公钥验签 + 站点标识比对 + 到期判断。
    'license' => [
        // 站点标识：与授权凭证中的 site 比对，防止一份授权拿到别处复用。
        // 开源/交付脱敏默认占位 www.example.com；正式部署时改为本站真实域名，且须与授权凭证 site 完全一致。
        // 未配置授权凭证（后台「授权期限管理」为空）时不参与校验，不影响站点运行。
        'site_code' => 'www.example.com',
        // 公钥默认空：部署者生成密钥对后，在 app/config.local.php 覆盖为本站点公钥 PEM。
        'public_key' => '',
    ],

    // 老站 .aspx 链接归一化域名白名单（link_url 使用）：仅这些域名下的老站链接会转换为本地路由。
    // 脱敏/开源默认留空 = 不做老域名归一化，外部 http 链接原样返回；迁移老站数据时按需填入根域名，如 ['example-old.com']。
    'legacy_link_domains' => [],

    // 后台访问路径（URL 短码，不使用默认 admin；目录名与该值保持一致）
    'admin_path' => '/admin',

    // 支付开关：mock 仅用于本地演示。判定优先级：环境变量 PAY_ALLOW_MOCK(1/0) > APP_DEBUG=1 > 本配置 allow_mock。
    // 开源/交付基线已关闭 mock（2026-12-09）；本地开发如需演示支付闭环，可设环境变量 PAY_ALLOW_MOCK=1 临时开启，勿改本文件提交。
    'payment' => [
        'allow_mock' => false, // 生产/交付默认关闭；需要本地演示时用 PAY_ALLOW_MOCK=1 环境变量临时打开
    ],

    // 站点展示信息内置缺省值（Setting::siteAll() 在库内无 site_* 记录时回退本段）。
    // 2026-12-09 按后台「站点设置」当前值固化：后台点「回退默认」(Setting::resetSite) 删除库内 site_* 后，前台回到本段。
    // 图片类键为 public/ 下相对路径（模板经 asset_url() 解析）；本段随代码交付，正式上线前请把演示占位（假电话/邮箱/备案/地址/版权年份与集团介绍）替换为真实信息。
    'site' => [
        'name'          => '云途智航',
        'slogan'        => '专注全球旅游 · 用心定制每一段旅程',
        'title_suffix'  => '一站式旅游服务平台，定制游、跟团游、研学商务接待',
        'logo'          => 'uploads/logo/20261208_cffe08694571.png',
        'favicon'       => 'uploads/favicon/20261208_9af3cd3c85de.png',
        'keywords'      => '出境旅游,国内旅游,周边旅游,签证办理',
        'description'   => '出境旅游,国内旅游,周边旅游,签证办理等信息咨询预订。',
        'phone1'        => '400-000-0000',
        'phone2'        => '400-000-1111',
        'address'       => '北京市朝阳区云途路 198 号智航大厦',
        'email'         => 'xxxxxxx@mail.com',
        'wechat'        => '',
        'worktime'      => '周一至周日 0:00-24:00',
        'fax'           => '010-00000000',
        'permit_no'     => '经营许可证号：L-BJ-CJ00000',
        'icp'           => '京ICP备0000000号',
        'copyright'     => 'Copyright © 1999-2028 云途智航. All Rights Reserved. 云途智航 版权所有',
        'front_theme'   => 'blue',
        'footer_intro'  => '云途智航总部坐落于北京，是国内文旅头部上市集团，业务多元布局，涵盖自有景区集群、高端度假酒店、标准化旅游车队及综合旅行服务，旅行社仅为集团业务板块之一。集团拥有成熟的全产业链运营体系，依托自研数字化平台，业务辐射全国并延伸至全球主要目的地，可承接各类大型文旅、商旅及定制接待项目，综合实力稳居行业第一梯队。',
        'qrcode_wechat'  => 'uploads/qrcode/20261208_5217cf8463a7.png',
        'qrcode_douyin'  => 'uploads/qrcode/20261208_4400089131fe.png',
        'qrcode_xhs'     => 'uploads/qrcode/20261208_1674374b07c5.png',
        'qrcode_service' => 'uploads/qrcode/20261208_e6317fdf746f.png',
    ],
];

// 安装向导 / 部署本地覆盖配置（含数据库口令，建议加入 .gitignore，不随公开仓库分发）
$localConfigFile = __DIR__ . '/config.local.php';
if (is_file($localConfigFile)) {
    $localConfig = require $localConfigFile;
    if (is_array($localConfig)) {
        $cfg = array_replace_recursive($cfg, $localConfig);
    }
}

return $cfg;
