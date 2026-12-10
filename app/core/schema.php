<?php
// 建表脚本：依据老站 Access 库结构映射。SQLite 本地执行；上线 MySQL 时见 schema_mysql.sql。
// 字段命名沿用老站拼音/英文，便于数据迁移对照。
$pdo = DB::pdo();

$driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

// 栏目导航（对应 MENU_FUNCTION）
$pdo->exec("CREATE TABLE IF NOT EXISTS menu_function (
    pkid TEXT PRIMARY KEY,
    cname TEXT,
    filen TEXT,
    parentid TEXT,
    sortid INTEGER,
    levels INTEGER,
    leaf INTEGER,
    newcontent TEXT
)");

// 线路（对应 PRO_DATA）
$pdo->exec("CREATE TABLE IF NOT EXISTS pro_data (
    id INTEGER PRIMARY KEY,
    parentid TEXT,
    sortid INTEGER,
    title TEXT,
    twotitle TEXT,
    newsdate TEXT,
    addressz TEXT,
    addressg TEXT,
    content TEXT,
    twocontent TEXT,
    fengge TEXT,
    imgpath TEXT,
    bigimgpath TEXT,
    jijie TEXT,
    leixing TEXT,
    lvban TEXT,
    renqun TEXT,
    qianzhi TEXT,
    tianshu TEXT,
    shixian TEXT,
    jibie TEXT,
    qujian TEXT,
    liangdian TEXT,
    guanjia TEXT,
    sixiang TEXT,
    cehuashi TEXT,
    anpai TEXT,
    hotels TEXT,
    doings TEXT,
    qianzheng TEXT,
    qianzhengprice TEXT,
    daoda TEXT,
    jiudian TEXT,
    tansuo TEXT,
    jingcai TEXT,
    tags TEXT,
    chufa TEXT,
    fanhui TEXT,
    chufadate TEXT,
    chutuandate TEXT,
    ertong TEXT,
    userid TEXT,
    status INTEGER DEFAULT 1
)");

// 线路图片（对应 PRO_DATA_IMG）
$pdo->exec("CREATE TABLE IF NOT EXISTS pro_data_img (
    id INTEGER PRIMARY KEY,
    parentid TEXT,
    imgpath TEXT,
    cname TEXT,
    sortid INTEGER
)");

// 资讯（对应 NEWS_DATA）
$pdo->exec("CREATE TABLE IF NOT EXISTS news_data (
    id INTEGER PRIMARY KEY,
    parentid TEXT,
    sortid INTEGER,
    title TEXT,
    author TEXT,
    newsdate TEXT,
    status TEXT,
    label TEXT,
    keyword TEXT,
    source TEXT,
    ip TEXT,
    mail TEXT,
    outlink TEXT,
    ckind TEXT,
    style TEXT,
    publisher TEXT,
    teakinds TEXT
)");

// 资讯分页正文（对应 NEWS_DATA_PAGE）
$pdo->exec("CREATE TABLE IF NOT EXISTS news_data_page (
    id INTEGER PRIMARY KEY,
    pid INTEGER,
    sortid INTEGER,
    pages INTEGER,
    newcontent TEXT
)");

// 轮播图（对应 FLASH_IMG）
$pdo->exec("CREATE TABLE IF NOT EXISTS flash_img (
    id INTEGER PRIMARY KEY,
    title TEXT,
    imgpath TEXT,
    href TEXT,
    types TEXT,
    window TEXT,
    sortid INTEGER,
    issign INTEGER,
    content TEXT
)");

// 字典：目的地（CODE_MUDI）
$pdo->exec("CREATE TABLE IF NOT EXISTS code_mudi (
    id INTEGER PRIMARY KEY,
    pkid TEXT,
    cname TEXT,
    levels INTEGER,
    leaf INTEGER,
    parentid TEXT,
    sortid INTEGER,
    pid TEXT,
    ishot TEXT
)");

// 主题字典（CODE_FENGGE）：按栏目 parentid 分组，首页主题块/查询下拉
$pdo->exec("CREATE TABLE IF NOT EXISTS code_fengge (
    id INTEGER PRIMARY KEY,
    code TEXT,
    cname TEXT,
    sortid INTEGER,
    parentid TEXT
)");

// 线路附属推荐位（对应 PRO_DATA_OTHER，othertype=tuijian 为首页推荐线路）
$pdo->exec("CREATE TABLE IF NOT EXISTS pro_data_other (
    id INTEGER PRIMARY KEY,
    pid INTEGER,
    othertype TEXT,
    sortid INTEGER,
    imgpath TEXT,
    addtime TEXT
)");

// 线路/签证附件（申请表、资料表等 Word/PDF 文档）
$pdo->exec("CREATE TABLE IF NOT EXISTS pro_data_file (
    id INTEGER PRIMARY KEY,
    parentid INTEGER,
    fname TEXT,
    fpath TEXT,
    sortid INTEGER
)");

// 订单（对应 WEB_ORDER）
$pdo->exec("CREATE TABLE IF NOT EXISTS web_order (
    id INTEGER PRIMARY KEY,
    webuserid TEXT,
    proid INTEGER,
    ordertype TEXT,
    orderdate TEXT,
    orderstatus TEXT,
    ordermoney TEXT,
    ordername TEXT,
    renshu TEXT,
    ordernum TEXT,
    xingming TEXT,
    dianhua TEXT,
    shouji TEXT,
    zhengjian TEXT,
    zhengjianhao TEXT,
    youxiang TEXT,
    dizhi TEXT,
    youbian TEXT,
    addtime TEXT,
    remark TEXT,
    schedule_id INTEGER DEFAULT 0,
    depart_date TEXT DEFAULT '',
    adult_count INTEGER DEFAULT 0,
    child_count INTEGER DEFAULT 0,
    adult_price TEXT DEFAULT '',
    child_price TEXT DEFAULT '',
    room_count INTEGER DEFAULT 0,
    single_room_diff TEXT DEFAULT '',
    insurance_count INTEGER DEFAULT 0,
    insurance_price TEXT DEFAULT '',
    insurance_enabled INTEGER DEFAULT 0,
    total_amount TEXT DEFAULT '0',
    paid_amount TEXT DEFAULT '0',
    pay_status TEXT DEFAULT 'unpaid',
    stock_released INTEGER DEFAULT 0,
    deleted_at TEXT,
    deleted_by TEXT DEFAULT ''
)");
// 兼容已建旧表：补齐下单链路新列（SQLite 不支持 ADD COLUMN IF NOT EXISTS）
$orderCols = $pdo->query("PRAGMA table_info(web_order)")->fetchAll(PDO::FETCH_COLUMN, 1);
$orderAdd = [
    'member_id'         => "INTEGER DEFAULT 0",
    'schedule_id'       => "INTEGER DEFAULT 0",
    'depart_date'       => "TEXT DEFAULT ''",
    'adult_count'       => "INTEGER DEFAULT 0",
    'child_count'       => "INTEGER DEFAULT 0",
    'adult_price'       => "TEXT DEFAULT ''",
    'child_price'       => "TEXT DEFAULT ''",
    'room_count'        => "INTEGER DEFAULT 0",
    'single_room_diff'  => "TEXT DEFAULT ''",
    'insurance_count'   => "INTEGER DEFAULT 0",
    'insurance_price'   => "TEXT DEFAULT ''",
    'insurance_enabled' => "INTEGER DEFAULT 0",
    'total_amount'      => "TEXT DEFAULT '0'",
    'paid_amount'       => "TEXT DEFAULT '0'",
    'pay_status'        => "TEXT DEFAULT 'unpaid'",
    'stock_released'    => "INTEGER DEFAULT 0",
    // #291 硬门禁流程：后台确认时限 / 确认后签约付款时限 / 确认时间 / 确认单发出时间 / 退款金额与时间
    'confirm_deadline'  => "TEXT DEFAULT ''",
    'pay_deadline'      => "TEXT DEFAULT ''",
    'confirmed_at'      => "TEXT DEFAULT ''",
    'voucher_sent_at'   => "TEXT DEFAULT ''",
    'refund_amount'     => "TEXT DEFAULT '0'",
    'refund_at'         => "TEXT DEFAULT ''",
    // #292 后台人工金额调整：附加/约定费用累计金额与调整明细（追加/设定总额）
    'extra_fee'         => "TEXT DEFAULT '0.00'",
    'extra_fee_note'   => "TEXT DEFAULT ''",
    // #300 订单回收站：软删标记与操作人（彻底删除走 deleteWithRelease 物理清理）
    'deleted_at'        => "TEXT",
    'deleted_by'        => "TEXT DEFAULT ''",
];
foreach ($orderAdd as $col => $ddl) {
    if (!in_array($col, $orderCols, true)) {
        $pdo->exec("ALTER TABLE web_order ADD COLUMN $col $ddl");
    }
}

// 订单游客明细：逐人录入，成人/儿童均需证件类型与号码
$pdo->exec("CREATE TABLE IF NOT EXISTS order_traveler (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    name TEXT DEFAULT '',
    id_type TEXT DEFAULT '',
    id_no TEXT DEFAULT '',
    traveler_type TEXT DEFAULT 'adult',
    phone TEXT DEFAULT '',
    sortid INTEGER DEFAULT 0,
    created_at TEXT
)");
$pdo->exec("CREATE INDEX IF NOT EXISTS idx_order_traveler_order ON order_traveler(order_id)");

// 订单操作日志：下单/库存预占/状态流转/库存释放
$pdo->exec("CREATE TABLE IF NOT EXISTS order_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    action TEXT DEFAULT '',
    from_status TEXT DEFAULT '',
    to_status TEXT DEFAULT '',
    note TEXT DEFAULT '',
    operator TEXT DEFAULT '',
    created_at TEXT
)");
$pdo->exec("CREATE INDEX IF NOT EXISTS idx_order_log_order ON order_log(order_id)");

// 订单支付流水（#270 地基）：一笔订单可有多条支付/退款流水，地基阶段仅 Mock 网关写入
$pdo->exec("CREATE TABLE IF NOT EXISTS order_payment (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    payment_no TEXT DEFAULT '',
    gateway TEXT DEFAULT 'mock',
    kind TEXT DEFAULT 'pay',
    amount TEXT DEFAULT '0.00',
    currency TEXT DEFAULT 'CNY',
    status TEXT DEFAULT 'pending',
    trade_no TEXT DEFAULT '',
    pay_method TEXT DEFAULT '',
    paid_at TEXT,
    raw_response TEXT DEFAULT '',
    operator TEXT DEFAULT '',
    created_at TEXT,
    updated_at TEXT
)");
$pdo->exec("CREATE INDEX IF NOT EXISTS idx_order_payment_order ON order_payment(order_id)");
$pdo->exec("CREATE INDEX IF NOT EXISTS idx_order_payment_no ON order_payment(payment_no)");

// 订单站内消息（#270 地基）：状态变更/支付/合同等通知留痕，会员中心可查
$pdo->exec("CREATE TABLE IF NOT EXISTS order_message (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    member_id INTEGER DEFAULT 0,
    type TEXT DEFAULT 'system',
    title TEXT DEFAULT '',
    content TEXT DEFAULT '',
    is_read INTEGER DEFAULT 0,
    created_at TEXT
)");
$pdo->exec("CREATE INDEX IF NOT EXISTS idx_order_message_order ON order_message(order_id)");
$pdo->exec("CREATE INDEX IF NOT EXISTS idx_order_message_member ON order_message(member_id, is_read)");

// 电子合同（#270 地基）：模板渲染快照 + 签署状态；地基仅模型与模板抽象，不做前台签署页
$pdo->exec("CREATE TABLE IF NOT EXISTS contract (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    order_no TEXT DEFAULT '',
    contract_no TEXT DEFAULT '',
    template_code TEXT DEFAULT 'default',
    title TEXT DEFAULT '',
    content TEXT DEFAULT '',
    status TEXT DEFAULT 'draft',
    member_id INTEGER DEFAULT 0,
    signed_at TEXT,
    sign_ip TEXT DEFAULT '',
    signed_name TEXT DEFAULT '',
    source TEXT DEFAULT 'auto',
    file_path TEXT DEFAULT '',
    file_name TEXT DEFAULT '',
    file_size INTEGER DEFAULT 0,
    external_no TEXT DEFAULT '',
    source_note TEXT DEFAULT '',
    uploaded_by TEXT DEFAULT '',
    uploaded_at TEXT,
    created_at TEXT,
    updated_at TEXT
)");
$pdo->exec("CREATE INDEX IF NOT EXISTS idx_contract_order ON contract(order_id)");
$pdo->exec("CREATE INDEX IF NOT EXISTS idx_contract_no ON contract(contract_no)");

// 定制旅游咨询（#304）：独立留言板，与常规线路订单 web_order 分离；后台人工跟进，确认报名后人工录入线路再走常规流程
$pdo->exec("CREATE TABLE IF NOT EXISTS custom_inquiry (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    inquiry_no TEXT DEFAULT '',
    member_id INTEGER DEFAULT 0,
    member_user TEXT DEFAULT '',
    name TEXT DEFAULT '',
    phone TEXT DEFAULT '',
    people_count TEXT DEFAULT '',
    destination TEXT DEFAULT '',
    remark TEXT DEFAULT '',
    status TEXT DEFAULT 'new',
    admin_note TEXT DEFAULT '',
    converted_tour_id INTEGER DEFAULT 0,
    converted_at TEXT,
    handled_by TEXT DEFAULT '',
    created_at TEXT,
    updated_at TEXT,
    deleted_at TEXT
)");
$pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_custom_inquiry_no ON custom_inquiry(inquiry_no)");
$pdo->exec("CREATE INDEX IF NOT EXISTS idx_custom_inquiry_status ON custom_inquiry(status)");
$pdo->exec("CREATE INDEX IF NOT EXISTS idx_custom_inquiry_deleted ON custom_inquiry(deleted_at)");

// 后台正式确认单（#291）：文字正文 + 可选 Word 附件，一单一条，后台可修改重发
$pdo->exec("CREATE TABLE IF NOT EXISTS order_voucher (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    content TEXT DEFAULT '',
    file_path TEXT DEFAULT '',
    file_name TEXT DEFAULT '',
    sent_by TEXT DEFAULT '',
    sent_at TEXT,
    updated_at TEXT
)");
$pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_order_voucher_order ON order_voucher(order_id)");

// 线路出发班期：一条线路多个出发日期，各带成人/儿童价与余位；stock=-1 表示不限余位
$pdo->exec("CREATE TABLE IF NOT EXISTS tour_schedule (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tour_id INTEGER NOT NULL,
    depart_date TEXT NOT NULL,
    adult_price TEXT DEFAULT '',
    child_price TEXT DEFAULT '',
    stock INTEGER NOT NULL DEFAULT -1,
    status INTEGER NOT NULL DEFAULT 1,
    single_room_diff TEXT DEFAULT '',
    insurance_price TEXT DEFAULT '',
    remark TEXT DEFAULT '',
    created_at TEXT
)");
$pdo->exec("CREATE INDEX IF NOT EXISTS idx_tour_schedule_tour_date ON tour_schedule(tour_id, depart_date)");
// 兼容旧班期表：补齐单房差/意外险单价（元/人，留空表示不收取）
$schCols = $pdo->query("PRAGMA table_info(tour_schedule)")->fetchAll(PDO::FETCH_COLUMN, 1);
foreach (['single_room_diff' => "TEXT DEFAULT ''", 'insurance_price' => "TEXT DEFAULT ''"] as $col => $ddl) {
    if (!in_array($col, $schCols, true)) {
        $pdo->exec("ALTER TABLE tour_schedule ADD COLUMN $col $ddl");
    }
}

// 前台会员（对应 WEB_DATAUSER）
$pdo->exec("CREATE TABLE IF NOT EXISTS web_datauser (
    id INTEGER PRIMARY KEY,
    webuserid TEXT,
    uinputname TEXT,
    ushowname TEXT,
    webpassword TEXT,
    ukind TEXT,
    sortid TEXT,
    utype TEXT,
    jifen TEXT,
    daima TEXT,
    ustatus TEXT,
    addtime TEXT,
    dianhua TEXT,
    shouji TEXT,
    youxiang TEXT,
    zhengjian TEXT,
    zhengjianhao TEXT,
    xingbie TEXT,
    chusheng TEXT,
    chuanzhen TEXT,
    qqhao TEXT,
    msnhao TEXT,
    dizhi TEXT,
    youbian TEXT,
    imgpath TEXT,
    jieshao TEXT,
    zhiye TEXT,
    xueli TEXT,
    hunyin TEXT,
    deleted_at TEXT,
    deleted_by TEXT DEFAULT ''
)");

// 兼容已建旧表：补齐会员回收站软删列（#299）
$userCols = $pdo->query("PRAGMA table_info(web_datauser)")->fetchAll(PDO::FETCH_COLUMN, 1);
if (!in_array('deleted_at', $userCols, true)) {
    $pdo->exec("ALTER TABLE web_datauser ADD COLUMN deleted_at TEXT");
}
if (!in_array('deleted_by', $userCols, true)) {
    $pdo->exec("ALTER TABLE web_datauser ADD COLUMN deleted_by TEXT DEFAULT ''");
}

// 后台管理员（对应 SYS_SECT_ADMIN；密码用 password_hash 存储）
// emergency=1 为应急超管：默认锁定，仅当服务器钥匙文件就位时才允许登录，且不在账号列表显示
$pdo->exec("CREATE TABLE IF NOT EXISTS sys_admin (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT UNIQUE,
    sections TEXT,
    sortid INTEGER,
    adminc TEXT,
    adminm TEXT,
    ushowname TEXT,
    password_hash TEXT,
    role TEXT NOT NULL DEFAULT 'admin',
    emergency INTEGER NOT NULL DEFAULT 0
)");

// 兼容已建旧表：补齐 role / emergency 列（SQLite 不支持 IF NOT EXISTS 列）
$adminCols = $pdo->query("PRAGMA table_info(sys_admin)")->fetchAll(PDO::FETCH_COLUMN, 1);
if (!in_array('role', $adminCols, true)) {
    // 旧库补 role：默认 admin；历史超管账号需由安装器/后台按实际角色更新（全新安装直接写入 super）
    $pdo->exec("ALTER TABLE sys_admin ADD COLUMN role TEXT NOT NULL DEFAULT 'admin'");
}
if (!in_array('emergency', $adminCols, true)) {
    $pdo->exec("ALTER TABLE sys_admin ADD COLUMN emergency INTEGER NOT NULL DEFAULT 0");
}

// 自定义屏蔽词库：词由管理员自行录入；前台输出时命中词直接从正文删除（不留标记）
$pdo->exec("CREATE TABLE IF NOT EXISTS sys_blockword (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    word TEXT UNIQUE,
    sortid INTEGER,
    created_at TEXT
)");

// 栏目元数据（CMS 配置中枢）：栏目码 → 名称/业务模型/路由/显隐/排序
// model: line=线路(pro_data) / news=资讯(news_data) / page=单页(menu_function)
// route: tour / news / page；filen 沿用老站文件名做导航链接匹配
// role: 特殊用途标识（visa/domestic/ground/live 等），空为普通栏目
$pdo->exec("CREATE TABLE IF NOT EXISTS section (
    pkid TEXT PRIMARY KEY,
    cname TEXT,
    model TEXT,
    route TEXT,
    filen TEXT,
    role TEXT DEFAULT '',
    sortid INTEGER DEFAULT 0,
    in_nav INTEGER DEFAULT 1,
    visible INTEGER DEFAULT 1,
    home_show INTEGER NOT NULL DEFAULT 0,
    parentid TEXT DEFAULT '0',
    remark TEXT
)");
// 兼容已建旧表：补齐 role 列（SQLite 不支持 IF NOT EXISTS 列）
$cols = $pdo->query("PRAGMA table_info(section)")->fetchAll(PDO::FETCH_COLUMN, 1);
if (!in_array('role', $cols, true)) {
    $pdo->exec("ALTER TABLE section ADD COLUMN role TEXT DEFAULT ''");
}
// 兼容已建旧表：补齐 home_show 列（首页资讯区块显示开关，仅 news 栏目在首页资讯区使用）
if (!in_array('home_show', $cols, true)) {
    $pdo->exec("ALTER TABLE section ADD COLUMN home_show INTEGER NOT NULL DEFAULT 0");
}

// 后台固定功能菜单排序：mkey 对应后台 action，sortid 控制左侧菜单顺序
$pdo->exec("CREATE TABLE IF NOT EXISTS admin_menu (
    mkey TEXT PRIMARY KEY,
    cname TEXT,
    sortid INTEGER DEFAULT 0,
    enabled INTEGER DEFAULT 1
)");

// 站点通用开关配置（key-value）：member_open 控制前台会员注册/登录是否开放
$pdo->exec("CREATE TABLE IF NOT EXISTS sys_setting (
    k TEXT PRIMARY KEY,
    v TEXT
)");
$setSeed = $pdo->prepare("INSERT OR IGNORE INTO sys_setting (k, v) VALUES ('member_open', '0')");
$setSeed->execute();

// 后台登录防爆破：账号+IP 失败计数与锁定时间戳
$pdo->exec("CREATE TABLE IF NOT EXISTS sys_login_attempt (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    account TEXT,
    ip TEXT,
    fail_count INTEGER DEFAULT 0,
    locked_until INTEGER DEFAULT 0,
    updated_at INTEGER DEFAULT 0
)");
$pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_attempt_account_ip ON sys_login_attempt(account, ip)");

echo "schema created for driver: $driver\n";
