<?php
require __DIR__ . '/../app/bootstrap.php';

// 站点运行期限：到期后前台不再展示业务页面（后台登录与延期管理不受此拦截）
if (License::expired()) {
    http_response_code(403);
    require __DIR__ . '/../app/views/license/expired.php';
    exit;
}

// 简单前端路由：/ 首页；/tour?pkid=CK02&id=xx 等
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path = trim($path, '/');
$path = $path === '' ? 'home' : $path;

$cfg = require __DIR__ . '/../app/config.php';

// 业务角色对应栏目码：优先读 section 配置，缺失时兜底老站默认栏目码
$ROLE = [
    'international' => Section::pkidByRole('international', 'CK01'),
    'domestic'      => Section::pkidByRole('domestic', 'CK02'),
    'ground'        => Section::pkidByRole('ground', 'CK03'),
    'visa'          => Section::pkidByRole('visa', 'CK06'),
    'live'          => Section::pkidByRole('live', 'CK08'),
    'news'          => Section::pkidByRole('news', 'CK04'),
];

// 块引擎条件渲染：该页面存在已发布块时按块渲染；否则回退旧视图，保证未配置页面行为不变。
function cms_engine_or(string $route, string $pkid, array $ctx, callable $fallback): void
{
    if (Cms::blocks($route, $pkid, 'published')) {
        echo BlockRenderer::render($route, $pkid, $ctx);
    } else {
        $fallback();
    }
}

switch ($path) {
    case 'captcha':
        // 前台定制表单图形验证码（独立会话 key，与后台登录验证码隔离）
        Captcha::generate('front_captcha');
        break;
    case 'home':
    case 'index.php':
        $menus  = Section::navList();
        $banners= Banner::active();
        $homeBanners = Banner::home();
        // 首页资讯区：会议服务(role=news,CK04) / 旅游攻略(role=live,CK08)，由后台「栏目管理-首页」开关控制
        $meetingSec = Section::findByRole('news');
        $guideSec   = Section::findByRole('live');
        $meetingHome = $meetingSec && (int)($meetingSec['home_show'] ?? 0) === 1;
        $guideHome   = $guideSec && (int)($guideSec['home_show'] ?? 0) === 1;
        $liveTop  = $guideHome ? News::liveTop() : null;          // 旅游攻略首条（role=live）
        $liveRest = $guideHome ? News::liveRest(8) : [];          // 攻略其余（role=live）
        $zixun  = $meetingHome ? Content::list($meetingSec['pkid'], 8) : []; // 会议服务资讯
        $dijie  = Content::list($ROLE['ground'], 10); // 地接线路
        $reco   = Tour::recommend(13);       // 推荐线路
        $visa   = Tour::bySectionDate($ROLE['visa'], 18); // 签证（新的在前，两列交错，填满 220px）
        // 目的地一级分类 + 各分类线路（国际 / 国内）
        $intlRegions  = Menu::regions($ROLE['international']);
        $domRegions   = Menu::regions($ROLE['domestic']);
        $intlGroups   = Tour::byRegions($ROLE['international'], $intlRegions, 6);
        $domGroups    = Tour::byRegions($ROLE['domestic'], $domRegions, 6);
        $intlThemes   = Menu::themes($ROLE['international']);
        $domThemes    = Menu::themes($ROLE['domestic']);
        view('layouts/header', ['menus' => $menus, 'cfg' => $cfg, 'active' => 'home']);
        cms_engine_or('home', '', ['pkid' => '', 'title' => '首页'], function () use ($banners, $homeBanners, $liveTop, $liveRest, $zixun, $dijie, $reco, $visa, $intlRegions, $domRegions, $intlGroups, $domGroups, $intlThemes, $domThemes, $meetingSec, $guideSec, $meetingHome, $guideHome) {
            view('home/index', compact('banners', 'homeBanners', 'liveTop', 'liveRest', 'zixun', 'dijie', 'reco', 'visa', 'intlRegions', 'domRegions', 'intlGroups', 'domGroups', 'intlThemes', 'domThemes', 'meetingSec', 'guideSec', 'meetingHome', 'guideHome'));
        });
        view('layouts/footer', ['cfg' => $cfg]);
        break;

    case 'tour':
        // 列表：?pkid=CK02 ; 详情：?id=123&pkid=CK02
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $pkid = $_GET['pkid'] ?? $ROLE['domestic'];
        $menus = Section::navList();
        if ($id > 0) {
            $row = Content::find($id, $pkid);
            // 线路不存在 / 已删除 / 跨栏目不可见：返回 404 友好空态，避免详情模板访问 null 偏移产生 Warning 与残缺页
            if (!$row) {
                http_response_code(404);
                view('layouts/header', ['menus' => $menus, 'cfg' => $cfg, 'active' => $pkid]);
                echo '<section class="card empty" style="margin-top:18px;padding:48px 22px;text-align:center;">'
                   . '<div style="font-size:18px;font-weight:700;color:#3d5a80;margin-bottom:10px;">线路不存在或已下架</div>'
                   . '<p class="hint">您访问的线路可能已被删除、下架，或链接有误。</p>'
                   . '<div class="form-actions" style="justify-content:center;margin-top:18px;">'
                   . '<a class="btn" href="/tour?pkid=' . urlencode($pkid) . '">返回线路列表</a> '
                   . '<a class="btn gray" href="/">返回首页</a></div></section>';
                view('layouts/footer', ['cfg' => $cfg]);
                break;
            }
            // 周边线路：无论从 CK03 栏目、CK02 国内、全局搜索还是无 pkid 直链进入，只要线路本身属周边集合，
            // 详情统一走 detail_ground，并把展示上下文归一到 CK03（导航高亮/面包屑/模板内链接）；cms 钩子 key 仍用入口 $pkid。
            $viewPkid = $pkid;
            if ($row && Section::roleOf($pkid) !== 'ground' && Tour::isGroundTour($id, $row)) {
                $viewPkid = Section::pkidByRole('ground', 'CK03');
            }
            view('layouts/header', ['menus' => $menus, 'cfg' => $cfg, 'active' => $viewPkid]);
            cms_engine_or('tour_detail', $pkid, ['row' => $row, 'pkid' => $viewPkid], function () use ($row, $viewPkid) {
                // CK03 周边走专属 detail_ground；CK01/02 走 detail_standard；CK06 签证及其它栏目走 detail
                $detailRole = Section::roleOf($viewPkid);
                if ($detailRole === 'ground') {
                    $detailView = 'tour/detail_ground';
                } elseif (in_array($detailRole, ['international', 'domestic'], true)) {
                    $detailView = 'tour/detail_standard';
                } else {
                    $detailView = 'tour/detail';
                }
                view($detailView, ['row' => $row, 'pkid' => $viewPkid]);
            });
            view('layouts/footer', ['cfg' => $cfg]);
        } else {
            // 区域分类（目的地 leaf=0）+ 主题分类（code_fengge）
            $regions = Menu::regions($pkid);
            $themes  = Menu::themes($pkid);
            if (Section::roleOf($pkid) === 'visa') {
                // 签证页固定分组：亚洲/欧洲/非洲/美洲/大洋洲
                $visaGroups = [
                    ['pkid' => 'Z02', 'cname' => '亚洲'],
                    ['pkid' => 'Z03', 'cname' => '欧洲'],
                    ['pkid' => 'Z04', 'cname' => '非洲'],
                    ['pkid' => 'Z05', 'cname' => '美洲'],
                    ['pkid' => 'Z06', 'cname' => '大洋洲'],
                ];
                $groups = Tour::groupByAddressz($pkid, $visaGroups);
                $title = '签证';
            } elseif (Section::roleOf($pkid) === 'ground') {
                // 周边旅游：CK03 仅作聚合入口，线路归属国内栏目 CK02；按后台勾选省份($regions)在 CK02 下分组
                $title = Section::name($pkid, '周边旅游');
                $groups = Tour::groupBySectionRecommend($ROLE['domestic'], $regions, 16);
            } else {
                $title = Section::name($pkid, '线路');
                if (!$regions) {
                    // 无区域分类的栏目（如地接）：整组平铺全部线路
                    $flat = Tour::bySectionDate($pkid, 0);
                    $groups = [['region' => ['pkid' => $pkid, 'cname' => $title], 'lines' => $flat]];
                } else {
                    // 国际/国内：按二级区域分组，组内推荐优先、不足补足 16 条
                    $groups = Tour::groupBySectionRecommend($pkid, $regions, 16);
                }
            }
            $listView = Section::roleOf($pkid) === 'visa' ? 'tour/visa' : 'tour/list';
            view('layouts/header', ['menus' => $menus, 'cfg' => $cfg, 'active' => $pkid]);
            cms_engine_or('tour_list', $pkid, ['pkid' => $pkid, 'title' => $title], function () use ($groups, $regions, $themes, $pkid, $title, $listView) {
                view($listView, ['groups' => $groups, 'regions' => $regions, 'themes' => $themes, 'pkid' => $pkid, 'title' => $title]);
            });
            view('layouts/footer', ['cfg' => $cfg]);
        }
        break;

    case 'list':
        // 复刻老站 TourismList.aspx：区域/主题/关键词/价格筛选 + 分页
        $menus = Section::navList();
        $pkid = $_GET['pkid'] ?? $ROLE['domestic'];
        $hasKeyword = trim($_GET['mudidi'] ?? '') !== '';
        // 顶部搜索为跨栏目全局检索（不带栏目参数）；栏目内筛选只取本栏目
        $isGlobalSearch = $hasKeyword && !isset($_GET['pkid']);
        $q = [
            'listtype' => $_GET['listtype'] ?? 'tourism',
            'pkid' => $pkid,
            'raw_pkid' => isset($_GET['pkid']) ? trim((string)$_GET['pkid']) : '',
            'parentid' => $_GET['parentid'] ?? '',
            'mudidi' => trim($_GET['mudidi'] ?? ''),
            'price' => $_GET['price'] ?? '0--0',
            'days' => $_GET['days'] ?? '0--0',
            'from' => trim($_GET['from'] ?? ''),
            'zhuti' => trim($_GET['zhuti'] ?? ''),
        ];
        $page = max(1, (int)($_GET['page'] ?? 1));
        $size = 10; // 携程式横向大卡：每页 10 条
        // 签证 CK06 列表单页显示全部（不分页）：强制第 1 页 + 大 limit；其余栏目仍每页 10 条
        $isVisaList = Section::roleOf((string)$pkid) === 'visa';
        if ($isVisaList) {
            $page = 1;
            $size = 100000;
        }
        if ($hasKeyword) {
            $total = Tour::countMerged($q);
            $list = Tour::searchMerged($q, $page, $size);
        } else {
            $total = Tour::countFilter($q);
            $list = Tour::filter($q, $page, $size);
        }
        // 侧栏导航归属栏目：栏目内筛选用当前栏目；全局搜索按当前页结果占多数的 parentid 归属（国内结果显国内导航，国际结果显国际导航）
        $navPkid = $pkid;
        if ($isGlobalSearch && $list) {
            $counts = [];
            foreach ($list as $r) {
                $pid = (string)($r['parentid'] ?? '');
                if ($pid !== '') $counts[$pid] = ($counts[$pid] ?? 0) + 1;
            }
            if ($counts) { arsort($counts); $navPkid = (string)array_key_first($counts); }
        }
        $regions = Menu::regions($navPkid);
        $themes  = Menu::themes($navPkid);
        // 三级城市子 chips：CK01 国家 / CK02 省 选中后展开其下城市；选中城市时高亮其兄弟城市
        $cityChips = [];
        $cityParentPkid = '';
        if (($q['listtype'] ?? '') === 'mudidi' && !empty($q['parentid']) && in_array($navPkid, ['CK01', 'CK02', 'CK03'], true)) {
            $cnStmt = DB::pdo()->prepare("SELECT pkid, levels, parentid FROM code_mudi WHERE pkid = ? LIMIT 1");
            $cnStmt->execute([(string)$q['parentid']]);
            $cn = $cnStmt->fetch(PDO::FETCH_ASSOC);
            if ($cn) {
                if ((int)$cn['levels'] === 2) {
                    $cityParentPkid = (string)$cn['pkid'];
                    $cityChips = Menu::children($cityParentPkid);
                } elseif ((int)$cn['levels'] === 3) {
                    $cityParentPkid = (string)$cn['parentid'];
                    $cityChips = Menu::children($cityParentPkid);
                }
            }
        }
        $parent = (string)$q['parentid'];
        $title = Section::name($navPkid, '线路');
        if ($hasKeyword) {
            $title = $q['mudidi'] !== '' ? $q['mudidi'] : '线路搜索结果';
        } elseif ($parent !== '') {
            if ($q['listtype'] === 'mudidi') {
                // 标题优先取当前节点名（含大区/洲/城市等不在二级 regions 列表内的层级）
                $nodeName = Menu::nodeName($parent);
                if ($nodeName !== '') {
                    $title = $nodeName;
                } else {
                    foreach ($regions as $rg) { if ($rg['pkid'] === $parent) { $title = $rg['cname']; break; } }
                }
            }
        }
        $filterRole = Section::roleOf($navPkid);
        $filterView = $filterRole === 'visa' ? 'tour/visa_filter'
            : ($filterRole === 'ground' ? 'tour/ground_filter' : 'tour/list_filter');
        view('layouts/header', ['menus' => $menus, 'cfg' => $cfg, 'active' => $navPkid]);
        view($filterView, ['list' => $list, 'regions' => $regions, 'themes' => $themes, 'q' => $q, 'pkid' => $navPkid, 'title' => $title, 'page' => $page, 'total' => $total, 'size' => $size, 'cityChips' => $cityChips, 'cityParentPkid' => $cityParentPkid]);
        view('layouts/footer', ['cfg' => $cfg]);
        break;

    case 'news':
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $pkid = $_GET['pkid'] ?? $ROLE['news'];
        $menus = Section::navList();
        if ($id > 0) {
            $row = Content::find($id, $pkid);
            view('layouts/header', ['menus' => $menus, 'cfg' => $cfg, 'active' => $pkid]);
            cms_engine_or('news_detail', $pkid, ['row' => $row, 'pkid' => $pkid], function () use ($row, $pkid) {
                view('news/detail', ['row' => $row, 'pkid' => $pkid]);
            });
            view('layouts/footer', ['cfg' => $cfg]);
        } else {
            $page = max(1, (int)($_GET['page'] ?? 1));
            $size = 15;
            $total = Content::count($pkid);
            $list = Content::page($pkid, $page, $size);
            $title = News::sectionName($pkid);
            view('layouts/header', ['menus' => $menus, 'cfg' => $cfg, 'active' => $pkid]);
            cms_engine_or('news_list', $pkid, ['pkid' => $pkid, 'title' => $title, 'page' => $page], function () use ($list, $pkid, $title, $page, $total, $size) {
                view('news/list', ['list' => $list, 'pkid' => $pkid, 'title' => $title, 'page' => $page, 'total' => $total, 'size' => $size]);
            });
            view('layouts/footer', ['cfg' => $cfg]);
        }
        break;

    case 'page':
        $pkid = $_GET['pkid'] ?? 'CK05';
        if ($pkid === 'CK05') $pkid = 'CK0501'; // 老站默认展开公司介绍
        $menus = Section::navList();
        $intro = Menu::find($pkid);
        $introMenu = Menu::all();
        view('layouts/header', ['menus' => $menus, 'cfg' => $cfg, 'active' => 'CK05']);
        cms_engine_or('intro_page', $pkid, ['pkid' => $pkid, 'row' => $intro, 'title' => $intro['cname'] ?? '公司介绍'], function () use ($pkid, $intro, $introMenu) {
            view('page/introduc', ['pkid' => $pkid, 'intro' => $intro, 'introMenu' => $introMenu]);
        });
        view('layouts/footer', ['cfg' => $cfg]);
        break;

    case 'member':
        $menus = Section::navList();
        $memberOpen = Setting::enabled('member_open');
        $mAction = $_GET['act'] ?? 'home';
        $mErrors = [];
        $mLoginErrors = [];
        $mRegisterErrors = [];
        $mDone = '';
        $mDevUrl = '';

        // 前台会员登录/注册验证码图片（GET 输出 PNG；登录、注册分场景存会话，避免同页两张图同时加载互相覆盖）
        if ($mAction === 'captcha' && $_SERVER['REQUEST_METHOD'] === 'GET') {
            $scene = (string)($_GET['scene'] ?? 'member_login');
            // 前台登录 / 注册 / 找回密码三场景分别存会话，避免同页多图互相覆盖
            $capKey = in_array($scene, ['member_login', 'member_register', 'member_forgot'], true) ? $scene : 'member_login';
            Captcha::generate($capKey);
        }

        // 退出登录（GET 链接兼容；account 页与侧栏另提供 POST 表单）
        if ($mAction === 'logout' && $_SERVER['REQUEST_METHOD'] === 'GET') {
            Member::logout();
            header('Location: /member');
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $mDo = $_POST['do'] ?? '';
            if ($mDo === 'logout') {
                Member::logout(); header('Location: /member'); exit;
            }
            if (!$memberOpen) {
                // 会员体系未开放：拒绝登录/注册/资料/改密提交
                $mErrors[] = '会员中心暂未开放';
            } elseif ($mDo === 'login') {
                if (Setting::enabled('member_captcha_enabled') && !Captcha::check((string)($_POST['captcha'] ?? ''), 'member_login')) {
                    $mLoginErrors[] = '验证码错误或已失效，请重新输入';
                } else {
                    $row = Member::attempt(trim($_POST['uinputname'] ?? ''), (string)($_POST['webpassword'] ?? ''));
                    if ($row) {
                        Member::login($row);
                        $redir = safe_internal_path((string)($_POST['redirect'] ?? ''));
                        header('Location: ' . ($redir !== '' ? $redir : '/member?act=account'));
                        exit;
                    }
                    $mLoginErrors[] = '账号或密码错误';
                }
            } elseif ($mDo === 'register') {
                if (Setting::enabled('member_captcha_enabled') && !Captcha::check((string)($_POST['captcha'] ?? ''), 'member_register')) {
                    $mRegisterErrors[] = '验证码错误或已失效，请重新输入';
                } else {
                    $mRegisterErrors = Member::register($_POST);
                    if (!$mRegisterErrors) { $mDone = '注册成功，请登录'; }
                }
            } elseif ($mDo === 'forgot') {
                // 未登录找回密码：图形验证码 + IP/账号限流 + 账号/注册邮箱联合核对 + 一次性令牌邮件
                if (Setting::enabled('member_captcha_enabled') && !Captcha::check((string)($_POST['captcha'] ?? ''), 'member_forgot')) {
                    $mErrors[] = '验证码错误或已失效，请重新输入';
                } else {
                    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
                    if (Member::ipResetCount($ip, 3600) >= 5) {
                        $mErrors[] = '请求过于频繁，请 1 小时后再试';
                    } else {
                        $u = trim((string)($_POST['uinputname'] ?? ''));
                        $email = trim((string)($_POST['email'] ?? ''));
                        // 1) 纯输入校验（不查库，不泄露账号是否存在）
                        if ($u === '') {
                            $mErrors[] = '请输入会员登录账号';
                        } elseif ($email === '') {
                            $mErrors[] = '请输入注册邮箱';
                        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                            $mErrors[] = '邮箱格式不正确，请检查后重试（例如 name@example.com）';
                        } else {
                            $member = Member::find($u);
                            $matched = $member !== null && strcasecmp((string)($member['youxiang'] ?? ''), $email) === 0;
                            // 防枚举开关：开启后账号不存在/未绑邮箱/邮箱不匹配统一模糊提示；关闭（默认）分层明确报错
                            $antiEnum = Setting::enabled('member_forgot_anti_enum');
                            if ($matched) {
                                // 3) 账号与邮箱均匹配：账号级限流后签发一次性重置令牌并发送
                                if (Member::recentResetCount((int)$member['id'], 60) >= 1) {
                                    $mErrors[] = '重置邮件已发送，请 1 分钟后再试';
                                } elseif (Member::recentResetCount((int)$member['id'], 600) >= 3) {
                                    $mErrors[] = '该账号重置请求过多，请 10 分钟后再试';
                                } else {
                                    $tok = Member::createResetToken((int)$member['id'], $ip);
                                    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                                    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
                                    $link = $scheme . '://' . $host . '/member?act=reset&token=' . urlencode($tok['token']);
                                    $siteName = Setting::get('site_name') ?: '本站';
                                    $subject = '【' . $siteName . '】会员密码重置';
                                    $body = "您好，" . ($member['ushowname'] ?: $member['uinputname']) . "：\n\n"
                                        . "您正在重置会员密码，请在 30 分钟内点击以下链接设置新密码：\n" . $link . "\n\n"
                                        . "若非本人操作，请忽略本邮件，您的密码不会被修改。\n";
                                    $mailer = new Mailer();
                                    $sent = $mailer->send((string)$member['youxiang'], $subject, $body);
                                    $isLocal = in_array($ip, ['127.0.0.1', '::1'], true);
                                    if ($sent) {
                                        $mDone = '重置链接已发送至注册邮箱，30 分钟内有效；若未收到请检查垃圾邮件或联系客服。';
                                    } elseif ($isLocal && !$mailer->configured()) {
                                        // 本机调试：未配置 SMTP 时直接回显链接，便于端到端测试（线上非本机不显示）
                                        $mDevUrl = $link;
                                        $mDone = '当前为本地调试环境（未配置 SMTP），重置链接已直接显示在下方，30 分钟内有效。';
                                    } else {
                                        $mErrors[] = '重置邮件发送失败，请稍后重试；若持续失败请联系客服由管理员在后台重置密码。';
                                    }
                                }
                            } elseif ($antiEnum) {
                                // 防枚举模式：无论账号不存在 / 未绑邮箱 / 邮箱不匹配，均返回统一模糊文案，不暴露账号与邮箱是否存在
                                $mDone = '若该账号存在且邮箱匹配，重置链接已发送至注册邮箱，30 分钟内有效；若未收到请检查垃圾邮件或联系客服。';
                            } else {
                                // 明确反馈模式（默认）：分层提示，便于会员自助纠正
                                if (!$member) {
                                    $mErrors[] = '未找到该会员账号，请核对用户名后重试';
                                } elseif (trim((string)($member['youxiang'] ?? '')) === '') {
                                    $mErrors[] = '该账号未绑定邮箱，无法自助重置，请联系客服核实身份后由管理员在后台重置';
                                } else {
                                    $mErrors[] = '注册邮箱与该账号不匹配，请核对注册时填写的邮箱（邮箱地址不区分大小写，但须与注册时一致）';
                                }
                            }
                        }
                    }
                }
            } elseif ($mDo === 'reset') {
                // 令牌校验通过后设置新密码
                $resetToken = (string)($_POST['token'] ?? '');
                $newPwd = (string)($_POST['webpassword'] ?? '');
                $confirm = (string)($_POST['upassword'] ?? '');
                $resetErrs = Member::resetPasswordByToken($resetToken, $newPwd, $confirm);
                if (!$resetErrs) {
                    Member::logout();
                    header('Location: /member?reset=ok');
                    exit;
                }
                $mErrors = $resetErrs;
            } elseif ($mDo === 'profile' && Member::check()) {
                csrf_check();
                $in = $_POST;
                $cur = Member::findById((int)$_SESSION['member_id']);
                $oldAvatar = (string)($cur['imgpath'] ?? '');
                $avatar = admin_upload_image('avatar', 'member');
                if ($avatar) {
                    $in['imgpath'] = $avatar;
                } else {
                    // 未上传新头像或上传失败：保留原头像，避免被空值覆盖清空
                    $in['imgpath'] = (string)($cur['imgpath'] ?? '');
                    if (!empty($_FILES['avatar']['name'])
                        && (int)($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                        $mErrors[] = '头像上传失败：仅支持 JPG/PNG/GIF/WEBP 且大小不超过 5MB';
                    }
                }
                Member::profile((int)$_SESSION['member_id'], $in);
                if ($avatar) { upload_safe_delete_old($oldAvatar, $avatar); }
                $mDone = '资料已保存';
            } elseif ($mDo === 'password' && Member::check()) {
                csrf_check();
                $mErrors = Member::changePassword(
                    (int)$_SESSION['member_id'],
                    (string)($_POST['oldpassword'] ?? ''),
                    (string)($_POST['webpassword'] ?? ''),
                    (string)($_POST['upassword'] ?? '')
                );
                if (!$mErrors) $mDone = '密码修改成功';
            }
        }

        $me = Member::check() ? Member::findById((int)$_SESSION['member_id']) : null;
        $mRedirect = safe_internal_path((string)($_GET['redirect'] ?? ($_POST['redirect'] ?? '')));
        view('layouts/header', ['menus' => $menus, 'cfg' => $cfg, 'active' => 'CK07']);
        if (!$memberOpen) {
            view('member/closed', ['errors' => $mErrors]);
        } elseif (!$me) {
            if ($mAction === 'forgot') {
                view('member/forgot', ['errors' => $mErrors, 'done' => $mDone, 'devUrl' => $mDevUrl, 'site' => Setting::siteAll(), 'old' => ['uinputname' => (string)($_POST['uinputname'] ?? ''), 'email' => (string)($_POST['email'] ?? '')]]);
            } elseif ($mAction === 'reset') {
                $resetToken = trim((string)($_GET['token'] ?? ($_POST['token'] ?? '')));
                $resetValid = $resetToken !== '' && Member::findValidResetToken($resetToken) !== null;
                view('member/reset', ['errors' => $mErrors, 'token' => $resetToken, 'valid' => $resetValid]);
            } else {
                view('member/home', ['errors' => $mErrors, 'loginErrors' => $mLoginErrors, 'registerErrors' => $mRegisterErrors, 'done' => $mDone, 'member' => null, 'redirect' => $mRedirect, 'resetOk' => ($_GET['reset'] ?? '') === 'ok']);
            }
        } else {
            // 会员消息中心：单条点击已读（GET，幂等，findOwned 限定本人归属）后跳回关联订单详情；无关联订单则回消息列表
            if ($mAction === 'read' && $_SERVER['REQUEST_METHOD'] === 'GET') {
                $mid = (int)$_SESSION['member_id'];
                $msgId = (int)($_GET['id'] ?? 0);
                $owned = $msgId > 0 ? OrderMessage::findOwned($msgId, $mid) : null;
                if ($owned) {
                    OrderMessage::markRead($msgId, $mid);
                    $refType = (string)($owned['ref_type'] ?? '');
                    $refId = (int)($owned['ref_id'] ?? 0);
                    if ($refType === 'custom' && $refId > 0) {
                        $to = '/member?act=custom_view&id=' . $refId;
                    } elseif ((int)($owned['order_id'] ?? 0) > 0) {
                        $to = '/order?act=detail&id=' . (int)$owned['order_id'];
                    } else {
                        $to = '/member?act=messages';
                    }
                } else {
                    $to = '/member?act=messages';
                }
                header('Location: ' . $to);
                exit;
            }
            // 一键全部已读（POST + CSRF，仅作用于本人消息）
            if ($mAction === 'read_all' && $_SERVER['REQUEST_METHOD'] === 'POST') {
                csrf_check();
                OrderMessage::markAllRead((int)$_SESSION['member_id']);
                header('Location: /member?act=messages');
                exit;
            }

            $act = in_array($mAction, ['account', 'myinfo', 'password', 'messages', 'custom', 'custom_view'], true) ? $mAction : 'account';
            $viewData = ['errors' => $mErrors, 'done' => $mDone, 'me' => $me, 'active' => $act];
            if ($act === 'messages') {
                $mid = (int)$_SESSION['member_id'];
                $viewData['messages'] = OrderMessage::forMember($mid, 100);
                $viewData['unread'] = OrderMessage::unreadCount($mid);
            }
            // #406 F 会员前台定制咨询进度：列表 / 只读详情（服务端按本人 member_id+member_user 过滤，越权直链重定向）
            if ($act === 'custom') {
                $viewData['inquiries'] = CustomInquiry::memberList((int)$_SESSION['member_id'], (string)($_SESSION['member_user'] ?? ''));
                $viewData['listErr'] = (string)($_GET['err'] ?? '');
            } elseif ($act === 'custom_view') {
                $ciId = (int)($_GET['id'] ?? 0);
                $ciInq = CustomInquiry::memberFind($ciId, (int)$_SESSION['member_id'], (string)($_SESSION['member_user'] ?? ''));
                if (!$ciInq) {
                    header('Location: /member?act=custom&err=notfound');
                    exit;
                }
                $viewData['inquiry'] = $ciInq;
                $viewData['timeline'] = CustomInquiry::memberFollowups($ciId);
            }
            // 老客复购：会员中心「我的权益」只读统计（等级/积分/累计消费）+ 最近已支付线路快捷再订
            if ($act === 'account') {
                $loyaltyMid = (int)$_SESSION['member_id'];
                $loyaltyUser = (string)($_SESSION['member_user'] ?? '');
                $viewData['loyalty'] = MemberLoyalty::summary($loyaltyMid, $loyaltyUser);
                $viewData['rebookTours'] = MemberLoyalty::recentTours($loyaltyMid, $loyaltyUser, 6);
            }
            view('member/' . $act, $viewData);
        }
        view('layouts/footer', ['cfg' => $cfg]);
        break;

    case 'order': {
        // 会员订单：列表（默认）/ 订单详情 act=detail / 合同签署 act=sign_contract / 确认单打印 act=voucher（#273）
        $menus = Section::navList();
        if (!Setting::enabled('member_open') || !Member::check()) {
            header('Location: /member?redirect=' . urlencode('/order?' . ($_SERVER['QUERY_STRING'] ?? '')));
            exit;
        }
        $me = Member::findById((int)$_SESSION['member_id']);
        $memberId = (int)$_SESSION['member_id'];
        $memberUser = (string)($_SESSION['member_user'] ?? '');
        $isOwner = function (?array $o) use ($memberId, $memberUser): bool {
            return $o !== null
                && (((int)($o['member_id'] ?? 0) === $memberId)
                    || (($o['webuserid'] ?? '') !== '' && (string)$o['webuserid'] === $memberUser));
        };
        // 会员访问订单时惰性扫描本人超时单（后台订单页另有全局扫描）
        Order::scanTimeouts($memberId);
        $act = (string)($_GET['act'] ?? 'list');
        $orderId = (int)($_GET['id'] ?? ($_POST['order_id'] ?? 0));

        // #300 已进回收站的订单对会员前台不可见、不可操作（列表已在模型层过滤，这里拦截直链/POST）
        if ($orderId > 0) {
            $trashOrder = Order::find($orderId);
            if ($trashOrder && !empty($trashOrder['deleted_at'])) {
                header('Location: /order');
                exit;
            }
        }

        // 电子合同签署（POST + CSRF，幂等：已签署不重复写）
        if ($act === 'sign_contract' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            csrf_check();
            $order = Order::find($orderId);
            if (!$isOwner($order)) { header('Location: /order'); exit; }
            if (in_array((string)$order['orderstatus'], ['已取消', '已完成', '完成'], true)) {
                header('Location: /order?act=detail&id=' . $orderId . '&err=' . urlencode('当前订单状态不可签署合同'));
                exit;
            }
            // #291 硬门禁：严格流程单（旅游班期 / 签证）须后台已确认（已确认）才能签约；已签则幂等跳回
            if (Order::strictFlow($order)) {
                if ((string)$order['orderstatus'] !== '已确认') {
                    header('Location: /order?act=detail&id=' . $orderId . '&err=' . urlencode('订单尚未经后台确认，暂不能签署合同'));
                    exit;
                }
                // #302 仅本单归属匹配的已签合同才视为已签，防止残留串单
                if (Contract::signedForOrder($order)) {
                    header('Location: /order?act=detail&id=' . $orderId . '&signed=1');
                    exit;
                }
            }
            try {
                // #298 一期：会员仅对后台上传的「待签 PDF」确认签署；不再自动生成文本合同
                if (($_POST['agree'] ?? '') !== '1') {
                    throw new RuntimeException('请先勾选并确认已阅读合同全部条款');
                }
                $cid = (int)($_POST['cid'] ?? 0);
                $pending = null;
                foreach (Contract::forOrder($orderId, (string)($order['ordernum'] ?? '')) as $ec) {
                    if (($ec['status'] ?? '') === 'signed') { continue; }
                    if (!empty($ec['file_path'])) { $pending = $ec; break; }
                }
                if ($cid > 0) {
                    $specified = Contract::find($cid);
                    if ($specified && (int)$specified['order_id'] === $orderId
                        && ($specified['status'] ?? '') !== 'signed' && !empty($specified['file_path'])) {
                        $pending = $specified;
                    }
                }
                if (!$pending) {
                    throw new RuntimeException('当前没有待您确认的合同 PDF；如需签署合同，请联系工作人员上传待签 PDF，会员在本站确认签署后即作为最终合同生效');
                }
                $signName = trim((string)($_POST['sign_name'] ?? ''));
                if ($signName === '') {
                    $signName = (string)($order['xingming'] ?? '') !== '' ? (string)$order['xingming'] : ((string)($me['ushowname'] ?? $memberUser));
                }
                Contract::markSigned((int)$pending['id'], $signName, (string)($_SERVER['REMOTE_ADDR'] ?? ''));
                Order::afterContractSigned($orderId);
                OrderLog::add($orderId, 'contract', '', 'signed',
                    '会员确认签署后台上传合同（合同记录 #' . $pending['id'] . '，文件：' . (string)($pending['file_name'] ?? '') . '），签署人：' . $signName, $memberUser);
                OrderMessage::add($orderId, $memberId, 'contract', '合同已签署',
                    '订单 ' . $order['ordernum'] . ' 的合同已确认签署完成，作为本订单履约依据。');
                header('Location: /order?act=detail&id=' . $orderId . '&signed=1');
                exit;
            } catch (\Throwable $e) {
                header('Location: /order?act=detail&id=' . $orderId . '&err=' . urlencode($e->getMessage()));
                exit;
            }
        }

        // 合同 PDF 下载（会员本人；已签合同或待签署预览均可生成）
        if ($act === 'contract_pdf') {
            $order = Order::adminDetail($orderId);
            if (!$isOwner($order)) { header('Location: /order'); exit; }
            $contracts = Contract::forOrder($orderId, (string)($order['ordernum'] ?? ''));
            $contract = $contracts ? $contracts[0] : null;
            PdfContract::download($order, $contract, Setting::siteAll());
            exit;
        }

        // #298 会员下载后台上传的合同 PDF（本人订单；文件在 web 根外 data/contracts，受控输出）
        if ($act === 'contract_file') {
            $order = Order::adminDetail($orderId);
            if (!$isOwner($order)) { header('Location: /order'); exit; }
            $cfCid = (int)($_GET['cid'] ?? 0);
            $cf = Contract::find($cfCid);
            if (!$cf || (int)($cf['order_id'] ?? 0) !== $orderId) { http_response_code(404); echo '合同不存在'; exit; }
            $cfPath = Contract::fileAbsolutePath($cf);
            if (!$cfPath) { http_response_code(404); echo '合同文件缺失'; exit; }
            $cfName = (string)($cf['file_name'] ?? ('contract_' . $cfCid . '.pdf'));
            header('Content-Type: application/pdf; charset=utf-8');
            header("Content-Disposition: inline; filename=\"contract_{$cfCid}.pdf\"; filename*=UTF-8''" . rawurlencode($cfName));
            header('Content-Length: ' . filesize($cfPath));
            header('X-Content-Type-Options: nosniff');
            readfile($cfPath);
            exit;
        }

        // 确认单打印页（独立 HTML，不套前台布局，便于 @media print）
        if ($act === 'voucher') {
            $order = Order::adminDetail($orderId);
            if (!$isOwner($order)) { header('Location: /order'); exit; }
            $travelers = OrderTraveler::byOrder($orderId);
            $payments = OrderPayment::forOrder($orderId);
            $contracts = Contract::forOrder($orderId, (string)($order['ordernum'] ?? ''));
            $voucher = OrderVoucher::findByOrder($orderId);
            $schedule = ((int)($order['schedule_id'] ?? 0) > 0) ? TourSchedule::find((int)$order['schedule_id']) : null;
            view('member/order_voucher', [
                'order' => $order, 'travelers' => $travelers, 'payments' => $payments,
                'contracts' => $contracts, 'voucher' => $voucher, 'schedule' => $schedule, 'me' => $me,
            ]);
            exit;
        }

        // 订单详情：步骤条 + 订单/费用/游客 + 合同签署 + 支付 + 确认单入口 + 进度时间线
        if ($act === 'detail') {
            $order = Order::adminDetail($orderId);
            if (!$isOwner($order)) { header('Location: /order'); exit; }
            $travelers = OrderTraveler::byOrder($orderId);
            $payments = OrderPayment::forOrder($orderId);
            $logs = OrderLog::forOrder($orderId);
            $contracts = Contract::forOrder($orderId, (string)($order['ordernum'] ?? ''));
            $voucher = OrderVoucher::findByOrder($orderId);
            $schedule = ((int)($order['schedule_id'] ?? 0) > 0) ? TourSchedule::find((int)$order['schedule_id']) : null;
            // #298 自动生成预览已隐藏（二期预留）；一期合同以上传 PDF 为准，不再渲染演示模板预览
            $contractPreview = '';
            view('layouts/header', ['menus' => $menus, 'cfg' => $cfg, 'active' => 'CK07']);
            view('member/order_detail', [
                'order' => $order, 'me' => $me, 'travelers' => $travelers, 'payments' => $payments,
                'logs' => $logs, 'contracts' => $contracts, 'voucher' => $voucher, 'schedule' => $schedule,
                'contractPreview' => $contractPreview, 'active' => 'order',
                'confirmHours' => Order::flowHours('order_confirm_hours'),
                'payHours' => Order::flowHours('order_pay_hours'),
                'err' => trim((string)($_GET['err'] ?? '')), 'signed' => !empty($_GET['signed']),
            ]);
            view('layouts/footer', ['cfg' => $cfg]);
            break;
        }

        // 默认：订单列表
        $type = $_GET['type'] ?? 'all';
        $orders = Order::memberOrders($memberUser, $type);
        view('layouts/header', ['menus' => $menus, 'cfg' => $cfg, 'active' => 'CK07']);
        view('member/orders', ['orders' => $orders, 'me' => $me, 'type' => $type, 'active' => 'order']);
        view('layouts/footer', ['cfg' => $cfg]);
        break;
    }

    case 'pay': {
        // 会员收银台 + Mock 支付闭环（#270）：cashier 收银台 / mock_pay 模拟网关回调 / success 成功页
        $menus = Section::navList();
        if (!Setting::enabled('member_open') || !Member::check()) {
            header('Location: /member?redirect=' . urlencode('/pay?' . ($_SERVER['QUERY_STRING'] ?? '')));
            exit;
        }
        $me = Member::findById((int)$_SESSION['member_id']);
        $memberId = (int)$_SESSION['member_id'];
        $memberUser = (string)($_SESSION['member_user'] ?? '');
        $isOwner = function (?array $o) use ($memberId, $memberUser): bool {
            return $o !== null
                && (((int)($o['member_id'] ?? 0) === $memberId)
                    || (($o['webuserid'] ?? '') !== '' && (string)$o['webuserid'] === $memberUser));
        };
        $orderAmount = function (array $o): float {
            $a = (float)($o['total_amount'] ?? 0);
            if ($a <= 0) {
                $a = (float)($o['ordermoney'] ?? 0);
            }
            return $a;
        };
        // Mock 支付总开关（配置 + 环境变量 PAY_ALLOW_MOCK，fail-closed）
        $mockEnabled = PaymentManager::mockAllowed();
        $act = (string)($_GET['act'] ?? 'cashier');
        $orderId = (int)($_GET['order_id'] ?? ($_POST['order_id'] ?? 0));

        // #300 回收站订单禁止进入收银台/支付
        if ($orderId > 0) {
            $trashPayOrder = Order::find($orderId);
            if ($trashPayOrder && !empty($trashPayOrder['deleted_at'])) {
                header('Location: /order');
                exit;
            }
        }

        // 模拟支付网关回调：本地演示用浏览器表单模拟网关异步通知（真实网关此端点为无会话服务器回调，需验签）
        if ($act === 'mock_pay' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!PaymentManager::mockAllowed()) {
                http_response_code(403);
                echo '模拟支付未在当前环境启用';
                exit;
            }
            csrf_check();
            $paymentNo = trim((string)($_POST['payment_no'] ?? ''));
            $pay = $paymentNo !== '' ? OrderPayment::findByNo($paymentNo) : null;
            $order = $pay ? Order::find((int)$pay['order_id']) : null;
            if (!$pay || !$isOwner($order)) {
                http_response_code(403);
                echo '支付单无效或无权操作';
                exit;
            }
            if (($pay['status'] ?? '') === 'success' || ($order['pay_status'] ?? 'unpaid') === 'paid') {
                header('Location: /pay?act=success&order_id=' . (int)$order['id']);
                exit;
            }
            // #291 服务端强校验：严格流程单（旅游班期 / 签证）必须先签合同、处于待付款，且未超付款时限
            if (Order::strictFlow($order)) {
                // #302 统一归属判定，防止残留合同绕过先签后付
                if (!Contract::signedForOrder($order)) {
                    header('Location: /order?act=detail&id=' . (int)$order['id'] . '&err=' . urlencode('请先签署电子合同，再进行付款'));
                    exit;
                }
                if ((string)($order['orderstatus'] ?? '') !== '已签约') {
                    header('Location: /order?act=detail&id=' . (int)$order['id'] . '&err=' . urlencode('当前订单状态不能发起付款'));
                    exit;
                }
                if (!empty($order['pay_deadline']) && $order['pay_deadline'] < date('Y-m-d H:i:s')) {
                    Order::scanTimeouts($memberId);
                    header('Location: /order?act=detail&id=' . (int)$order['id'] . '&err=' . urlencode('已超过付款时限，订单已被系统取消'));
                    exit;
                }
            }
            try {
                $amount = $orderAmount($order);
                $gw = PaymentManager::gateway('mock');
                $notify = $gw->handleNotify([
                    'payment_no' => $paymentNo,
                    'trade_no'   => trim((string)($_POST['trade_no'] ?? '')),
                    'amount'     => $amount,
                ]);
                if (empty($notify['success'])) {
                    throw new RuntimeException((string)($notify['raw'] ?? '模拟支付回调失败'));
                }
                OrderPayment::markSuccess((int)$pay['id'], (string)($notify['trade_no'] ?? ''), (string)($notify['raw'] ?? ''), $memberUser);
                Order::markPaid((int)$order['id'], (string)$amount, (string)($notify['trade_no'] ?? ''), $memberUser);
                header('Location: /pay?act=success&order_id=' . (int)$order['id']);
                exit;
            } catch (\Throwable $e) {
                header('Location: /pay?order_id=' . (int)$order['id'] . '&err=' . urlencode($e->getMessage()));
                exit;
            }
        }

        // 支付成功页
        if ($act === 'success') {
            $order = Order::find($orderId);
            if (!$isOwner($order)) {
                header('Location: /order');
                exit;
            }
            $lastPay = null;
            foreach (OrderPayment::forOrder($orderId) as $p) {
                if ($p['status'] === 'success') {
                    $lastPay = $p;
                    break;
                }
            }
            view('layouts/header', ['menus' => $menus, 'cfg' => $cfg, 'active' => 'CK07']);
            view('member/pay', ['mode' => 'success', 'order' => $order, 'me' => $me, 'lastPay' => $lastPay, 'mockEnabled' => $mockEnabled]);
            view('layouts/footer', ['cfg' => $cfg]);
            break;
        }

        // 默认：收银台
        $order = Order::find($orderId);
        if (!$isOwner($order)) {
            header('Location: /order');
            exit;
        }
        if (($order['pay_status'] ?? 'unpaid') === 'paid') {
            header('Location: /pay?act=success&order_id=' . $orderId);
            exit;
        }
        $terminal = in_array((string)($order['orderstatus'] ?? ''), ['已取消', '已完成', '完成'], true);
        if ($terminal) {
            header('Location: /order');
            exit;
        }
        // #291 硬门禁：严格流程单（旅游班期 / 签证）须先签合同、处于「已签约·待付款」，且在付款时限内
        if (Order::strictFlow($order)) {
            // #302 统一归属判定，防止残留合同绕过先签后付
            if (!Contract::signedForOrder($order)) {
                header('Location: /order?act=detail&id=' . $orderId . '&err=' . urlencode('请先完成电子合同签署，再进行付款'));
                exit;
            }
            if ((string)($order['orderstatus'] ?? '') !== '已签约') {
                header('Location: /order?act=detail&id=' . $orderId . '&err=' . urlencode('当前订单状态不能发起支付'));
                exit;
            }
            if (!empty($order['pay_deadline']) && $order['pay_deadline'] < date('Y-m-d H:i:s')) {
                Order::scanTimeouts($memberId);
                header('Location: /order?act=detail&id=' . $orderId . '&err=' . urlencode('已超过付款时限，订单已被系统取消'));
                exit;
            }
        }
        $amount = $orderAmount($order);
        if ($amount <= 0) {
            header('Location: /order?err=' . urlencode('订单金额异常，无法发起支付'));
            exit;
        }
        // 复用未完成流水，避免重复建单
        $pending = null;
        foreach (OrderPayment::forOrder($orderId) as $p) {
            if ($p['status'] === 'pending') {
                $pending = $p;
                break;
            }
        }
        if (!$pending && $mockEnabled) {
            $gw = PaymentManager::gateway('mock');
            $params = $gw->createPayment(['order_no' => $order['ordernum'], 'amount' => $amount]);
            $pid = OrderPayment::create([
                'order_id'   => $orderId,
                'payment_no' => $params['payment_no'],
                'gateway'    => 'mock',
                'amount'     => $amount,
                'status'     => 'pending',
                'operator'   => $memberUser,
            ]);
            $pending = OrderPayment::find($pid);
        }
        view('layouts/header', ['menus' => $menus, 'cfg' => $cfg, 'active' => 'CK07']);
        view('member/pay', ['mode' => 'cashier', 'order' => $order, 'me' => $me, 'payment' => $pending, 'amount' => $amount, 'err' => trim((string)($_GET['err'] ?? '')), 'mockEnabled' => $mockEnabled]);
        view('layouts/footer', ['cfg' => $cfg]);
        break;
    }

    case 'custom':
        // 定制旅游：不绑定具体线路的专属定制预约（复刻国青在线预约页）
        $menus = Section::navList();
        // 内置栏目「定制旅游」被停用（visible=0）或缺失时，关闭前台定制预约入口
        if (!Section::findByRole('custom')) {
            view('layouts/header', ['menus' => $menus, 'cfg' => $cfg, 'active' => 'CUSTOM']);
            echo '<section class="card" style="margin-top:18px;padding:48px 22px;text-align:center;"><div style="font-size:18px;font-weight:700;color:#3d5a80;margin-bottom:10px;">定制旅游服务暂未开放</div><p class="hint">如需定制行程，请稍后再来或联系客服。</p><div class="form-actions" style="justify-content:center;margin-top:18px;"><a class="btn" href="/">返回首页</a></div></section>';
            view('layouts/footer', ['cfg' => $cfg]);
            break;
        }
        $errors = [];
        $done = false;
        $orderNo = 0;
        $in = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            csrf_check();
            $in = [
                'xingming' => trim($_POST['xingming'] ?? ''),
                'dianhua' => trim($_POST['dianhua'] ?? ''),
                'renshu'  => trim($_POST['renshu'] ?? ''),
                'mudidi'  => trim($_POST['mudidi'] ?? ''),
                'remark'  => trim($_POST['remark'] ?? ''),
                'captcha' => trim($_POST['captcha'] ?? ''),
            ];
            if ($in['xingming'] === '') $errors[] = '请填写联系人姓名';
            if ($in['dianhua'] === '')  $errors[] = '请填写联系方式';
            if ($in['renshu'] === '')   $errors[] = '请填写出行人数';
            // 图形验证码前置（独立会话 key、一次性），防机器人批量提交
            if (!Captcha::check($in['captcha'], 'front_captcha')) {
                $errors[] = '图形验证码错误或已失效，请重新输入';
            }
            // 同手机号未关闭线索查重，软拦截重复提交（不写库）
            if (!$errors) {
                $dup = CustomInquiry::findDuplicate($in['dianhua'], $in['mudidi']);
                if ($dup) {
                    $dupStatus = CustomInquiry::statusMap()[$dup['status']] ?? $dup['status'];
                    $errors[] = '检测到您已提交过相似咨询（编号 ' . $dup['inquiry_no'] . '，当前状态：' . $dupStatus . '），顾问会尽快与您联系，请勿重复提交；如需补充需求请联系客服。';
                }
            }
            if (!$errors) {
                // #304 定制旅游独立为留言板：写入 custom_inquiry，不再混入 web_order 常规订单
                $inquiryNo = CustomInquiry::makeNo();
                CustomInquiry::create([
                    'inquiry_no'   => $inquiryNo,
                    'member_id'    => Member::check() ? (int)$_SESSION['member_id'] : 0,
                    'member_user'  => Member::check() ? (string)($_SESSION['member_user'] ?? '') : '',
                    'name'         => $in['xingming'],
                    'phone'        => $in['dianhua'],
                    'people_count' => $in['renshu'],
                    'destination'  => $in['mudidi'],
                    'remark'       => $in['remark'],
                ]);
                $orderNo = $inquiryNo;
                $done = true;
            }
        }
        view('layouts/header', ['menus' => $menus, 'cfg' => $cfg, 'active' => 'CUSTOM']);
        view('tour/custom', ['errors' => $errors, 'done' => $done, 'orderNo' => $orderNo, 'in' => $in]);
        view('layouts/footer', ['cfg' => $cfg]);
        break;

    case 'book': {
        $proid = (int)($_GET['id'] ?? $_POST['proid'] ?? 0);
        // 必须登录会员才能下单（登录后回跳 /book）
        if (!Member::check()) {
            header('Location: /member?redirect=' . urlencode('/book?id=' . $proid));
            exit;
        }
        $tour = $proid ? Content::find($proid) : null;
        $menus = Section::navList();
        $errors = [];
        $done = false;
        $orderNo = 0;
        $doneOrder = null;
        $member = Member::findById((int)$_SESSION['member_id']);
        $isVisaBook = $tour && Section::roleOf($tour['parentid']) === 'visa';
        $schedules = (!$isVisaBook && $tour) ? TourSchedule::activeByTour($proid) : [];
        $useSchedule = !$isVisaBook && !empty($schedules); // 旅游且有启用班期 → 班期下单新流程
        // #307 过期下架：配过班期体系但已无未来启用班期的旅游线路，关闭在线报名（防降级旧表单绕过）
        $bookClosed = !$isVisaBook && $tour && TourSchedule::hasSchedule($proid) && !TourSchedule::hasActiveFuture($proid);
        $travelers = [];
        $fee = null;

        if (!$tour) {
            view('layouts/header', ['menus' => $menus, 'cfg' => $cfg, 'active' => '']);
            view('tour/order', ['tour' => null, 'errors' => [], 'done' => false, 'orderNo' => 0, 'in' => [],
                'schedules' => [], 'useSchedule' => false, 'member' => $member, 'travelers' => [], 'fee' => null, 'doneOrder' => null]);
            view('layouts/footer', ['cfg' => $cfg]);
            break;
        }

        // PRG 成功页：GET /book?id=xx&done=订单id（校验归属，防越权查看他人订单）
        if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET['done'])) {
            $orderNo = (int)$_GET['done'];
            $doneOrder = Order::find($orderNo);
            if (!$doneOrder || ($doneOrder['webuserid'] ?? '') !== ($_SESSION['member_user'] ?? '')) {
                $orderNo = 0;
                $doneOrder = null;
            } else {
                $done = true;
            }
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            csrf_check();
            if ($useSchedule) {
                // ===== 班期下单：选班期 + 游客明细 + 实时算价 + 事务扣库存 =====
                $scheduleId = (int)($_POST['schedule_id'] ?? 0);
                $schedule = $scheduleId ? TourSchedule::find($scheduleId) : null;
                if (!$schedule || (int)$schedule['tour_id'] !== $proid || !TourSchedule::isBookable((int)$scheduleId)) {
                    $errors[] = '请选择有效的出发班期（过期或停用班期不可预订）';
                }
                $adultCount = max(0, (int)($_POST['adult_count'] ?? 0));
                $childCount = max(0, (int)($_POST['child_count'] ?? 0));
                $people = $adultCount + $childCount;
                if ($adultCount < 1) {
                    $errors[] = '至少填写 1 名成人';
                }
                if ($people < 1) {
                    $errors[] = '出行人数不能为 0';
                }
                $roomCount = max(0, (int)($_POST['room_count'] ?? 0));
                if ($roomCount > $adultCount) {
                    $errors[] = '单间成人数不能超过成人数量';
                }

                // 游客明细：逐人、全部证件必填（含儿童）
                $rawTravelers = isset($_POST['traveler']) && is_array($_POST['traveler']) ? $_POST['traveler'] : [];
                $travelers = [];
                foreach ($rawTravelers as $t) {
                    $t = is_array($t) ? $t : [];
                    $travelers[] = [
                        'name' => trim((string)($t['name'] ?? '')),
                        'id_type' => trim((string)($t['id_type'] ?? '')),
                        'id_no' => trim((string)($t['id_no'] ?? '')),
                        'traveler_type' => (($t['traveler_type'] ?? 'adult') === 'child') ? 'child' : 'adult',
                        'phone' => trim((string)($t['phone'] ?? '')),
                    ];
                }
                if (count($travelers) !== $people) {
                    $errors[] = '游客明细人数与成人/儿童总数不一致，请按人数逐人填写';
                } else {
                    $adultRows = 0;
                    $childRows = 0;
                    foreach ($travelers as $tv) {
                        if ($tv['traveler_type'] === 'child') {
                            $childRows++;
                        } else {
                            $adultRows++;
                        }
                        if ($tv['name'] === '') {
                            $errors[] = '请填写每位游客的姓名';
                        }
                        if ($tv['id_type'] === '') {
                            $errors[] = '请选择每位游客的证件类型';
                        }
                        if ($tv['id_no'] === '') {
                            $errors[] = '请填写每位游客的证件号码（含儿童）';
                        }
                    }
                    if ($adultRows !== $adultCount || $childRows !== $childCount) {
                        $errors[] = '游客的成人/儿童类型与所填人数不一致';
                    }
                }

                // 联系人校验
                $contactName = trim($_POST['xingming'] ?? '');
                $contactPhone = trim($_POST['dianhua'] ?? '');
                $contactMobile = trim($_POST['shouji'] ?? '');
                $contactEmail = trim($_POST['youxiang'] ?? '');
                if ($contactName === '') {
                    $errors[] = '请填写联系人姓名';
                }
                if ($contactPhone === '' && $contactMobile === '') {
                    $errors[] = '联系电话和手机至少填写一项';
                }
                if ($contactEmail !== '' && !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = '邮箱格式不正确';
                }

                // 服务端按班期价格重算金额（不信前端提交金额）
                $adultPrice = $schedule ? (float)$schedule['adult_price'] : 0.0;
                $childPrice = $schedule ? (float)$schedule['child_price'] : 0.0;
                $singleDiff = $schedule ? (float)$schedule['single_room_diff'] : 0.0;
                $insPrice = $schedule ? (float)$schedule['insurance_price'] : 0.0;
                if ($schedule && $adultPrice <= 0 && $adultCount > 0) {
                    $errors[] = '该班期成人价未配置，请联系客服或更换班期';
                }
                $insuranceEnabled = ($insPrice > 0 && !empty($_POST['insurance_enabled'])) ? 1 : 0;
                $insuranceCount = $insuranceEnabled ? $people : 0;
                $baseAmount = $adultPrice * $adultCount + $childPrice * $childCount;
                $roomFee = $singleDiff * $roomCount;
                $insFee = $insPrice * $insuranceCount;
                $totalAmount = $baseAmount + $roomFee + $insFee;
                $fee = [
                    'base' => $baseAmount, 'room' => $roomFee, 'insurance' => $insFee,
                    'total' => $totalAmount, 'adult_price' => $adultPrice, 'child_price' => $childPrice,
                    'single_diff' => $singleDiff, 'insurance_price' => $insPrice,
                ];

                if (!$errors) {
                    try {
                        $in = [
                            'webuserid' => $_SESSION['member_user'] ?? '',
                            'member_id' => (int)($_SESSION['member_id'] ?? 0),
                            'proid' => $proid,
                            'ordertype' => 'line',
                            'ordername' => $tour['title'] ?? '',
                            'schedule_id' => $scheduleId,
                            'depart_date' => $schedule['depart_date'] ?? '',
                            'adult_count' => $adultCount,
                            'child_count' => $childCount,
                            'adult_price' => number_format($adultPrice, 2, '.', ''),
                            'child_price' => number_format($childPrice, 2, '.', ''),
                            'room_count' => $roomCount,
                            'single_room_diff' => number_format($singleDiff, 2, '.', ''),
                            'insurance_count' => $insuranceCount,
                            'insurance_price' => number_format($insPrice, 2, '.', ''),
                            'insurance_enabled' => $insuranceEnabled,
                            'total_amount' => number_format($totalAmount, 2, '.', ''),
                            'xingming' => $contactName,
                            'dianhua' => $contactPhone,
                            'shouji' => $contactMobile,
                            'zhengjian' => trim($_POST['zhengjian'] ?? ''),
                            'zhengjianhao' => trim($_POST['zhengjianhao'] ?? ''),
                            'youxiang' => $contactEmail,
                            'dizhi' => trim($_POST['dizhi'] ?? ''),
                            'youbian' => trim($_POST['youbian'] ?? ''),
                            'remark' => trim($_POST['remark'] ?? ''),
                        ];
                        $orderNo = Order::createBooking($in, $travelers, $schedule);
                        header('Location: /book?id=' . $proid . '&done=' . $orderNo);
                        exit;
                    } catch (\RuntimeException $e) {
                        $errors[] = $e->getMessage();
                    } catch (\Throwable $e) {
                        error_log('[book] createBooking failed: ' . $e->getMessage());
                        $errors[] = '下单失败，请稍后重试或联系客服';
                    }
                }
            } else {
                // ===== 降级流程：签证 / 无启用班期的旅游线路，沿用旧报名表（不扣库存、不在线算价） =====
                // #307 配过班期但全部过期的旅游线路，禁止借旧报名表绕过日期门禁
                if (!$isVisaBook && TourSchedule::hasSchedule($proid) && !TourSchedule::hasActiveFuture($proid)) {
                    $errors[] = '该线路近期出发班期已截止，暂无法在线预订，请联系客服或选择其他线路。';
                }
                $in = [
                    'proid' => $proid,
                    'ordername' => $tour['title'] ?? '',
                    'ordermoney' => $tour['qujian'] ?? '',
                    'ordertype' => $isVisaBook ? 'visa' : 'line',
                    'renshu' => trim($_POST['renshu'] ?? '1'),
                    'xingming' => trim($_POST['xingming'] ?? ''),
                    'dianhua' => trim($_POST['dianhua'] ?? ''),
                    'shouji' => trim($_POST['shouji'] ?? ''),
                    'zhengjian' => trim($_POST['zhengjian'] ?? ''),
                    'zhengjianhao' => trim($_POST['zhengjianhao'] ?? ''),
                    'youxiang' => trim($_POST['youxiang'] ?? ''),
                    'dizhi' => trim($_POST['dizhi'] ?? ''),
                    'youbian' => trim($_POST['youbian'] ?? ''),
                    'remark' => trim($_POST['remark'] ?? ''),
                ];
                $errors = array_merge($errors, Order::validate($in));
                if (!$errors) {
                    $orderNo = Order::create($in);
                    header('Location: /book?id=' . $proid . '&done=' . $orderNo);
                    exit;
                }
            }
        }

        view('layouts/header', ['menus' => $menus, 'cfg' => $cfg, 'active' => '']);
        view('tour/order', [
            'tour' => $tour, 'errors' => $errors, 'done' => $done, 'orderNo' => $orderNo,
            'in' => $_POST, 'schedules' => $schedules, 'useSchedule' => $useSchedule,
            'bookClosed' => $bookClosed,
            'member' => $member, 'travelers' => $travelers, 'fee' => $fee, 'doneOrder' => $doneOrder,
        ]);
        view('layouts/footer', ['cfg' => $cfg]);
        break;
    }

    default:
        http_response_code(404);
        view('layouts/header', ['menus' => Section::navList(), 'cfg' => $cfg, 'active' => '']);
        echo '<div class="wrap" style="padding:60px 0;text-align:center;">页面不存在</div>';
        view('layouts/footer', ['cfg' => $cfg]);
}
