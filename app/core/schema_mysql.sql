-- =====================================================================
-- 云途智航旅行社管理系统 · MySQL 5.7 建表脚本
-- 与 app/core/schema.php（SQLite 运行时建表）结构对齐，共 35 张表。
-- 字符集 utf8mb4 / 引擎 InnoDB / 排序 utf8mb4_general_ci。
--
-- 手动导入（命令行，将 <用户名> 替换为实际 MySQL 账号，回车后按提示输入密码）：
--   mysql -u<用户名> -p < schema_mysql.sql
-- 虚拟主机：先在主机面板建好数据库（通常库名非 vgrxgj4me9），再把本文件
--   顶部的 CREATE DATABASE / USE 改为实际库名，或用安装脚本自动选择。
--
-- 约定（降低与 SQLite 写法差异带来的兼容风险）：
--   1) 整数代理主键 id 一律 INT AUTO_INCREMENT；字符串主键用 VARCHAR。
--   2) 短文本/枚举/编码用 VARCHAR(n)；长正文、JSON、快照用 MEDIUMTEXT。
--   3) 标志位/计数/外键用 INT；金额以 VARCHAR(20) 字符串存储（与应用层格式化一致）。
--   4) 日期时间统一 VARCHAR(30) 存 'Y-m-d H:i:s' 文本，兼容 SQLite 写入格式；
--      纯日期用 VARCHAR(20)。时间戳整数（如锁定截止）仍用 INT。
--   5) 索引全部内联在 CREATE TABLE 中（MySQL 5.7 不支持 CREATE INDEX IF NOT EXISTS）。
--   6) 本脚本可重复执行（CREATE TABLE IF NOT EXISTS）；已存在的表不会被重建或补列，
--      旧库升级的补列/迁移由安装或迁移脚本处理。
-- =====================================================================

CREATE DATABASE IF NOT EXISTS vgrxgj4me9 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE vgrxgj4me9;

-- 1. 栏目导航（对应 MENU_FUNCTION）
CREATE TABLE IF NOT EXISTS menu_function (
  pkid VARCHAR(20) PRIMARY KEY,
  cname VARCHAR(100) DEFAULT '',
  filen VARCHAR(100) DEFAULT '',
  parentid VARCHAR(20) DEFAULT '',
  sortid INT DEFAULT 0,
  levels INT DEFAULT 0,
  leaf INT DEFAULT 0,
  newcontent MEDIUMTEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 2. 线路（对应 PRO_DATA）
CREATE TABLE IF NOT EXISTS pro_data (
  id INT PRIMARY KEY AUTO_INCREMENT,
  parentid VARCHAR(20) DEFAULT '',
  sortid INT DEFAULT 0,
  title VARCHAR(255) DEFAULT '',
  twotitle VARCHAR(255) DEFAULT '',
  newsdate VARCHAR(30) NULL,
  addressz VARCHAR(50) DEFAULT '',
  addressg VARCHAR(50) DEFAULT '',
  content MEDIUMTEXT,
  twocontent MEDIUMTEXT,
  fengge VARCHAR(50) DEFAULT '',
  imgpath VARCHAR(255) DEFAULT '',
  bigimgpath VARCHAR(255) DEFAULT '',
  jijie VARCHAR(50) DEFAULT '',
  leixing VARCHAR(50) DEFAULT '',
  lvban VARCHAR(50) DEFAULT '',
  renqun VARCHAR(50) DEFAULT '',
  qianzhi VARCHAR(50) DEFAULT '',
  tianshu VARCHAR(20) DEFAULT '',
  shixian VARCHAR(50) DEFAULT '',
  jibie VARCHAR(50) DEFAULT '',
  qujian VARCHAR(50) DEFAULT '',
  liangdian MEDIUMTEXT,
  guanjia MEDIUMTEXT,
  sixiang MEDIUMTEXT,
  cehuashi VARCHAR(50) DEFAULT '',
  anpai MEDIUMTEXT,
  hotels MEDIUMTEXT,
  doings MEDIUMTEXT,
  qianzheng MEDIUMTEXT,
  qianzhengprice VARCHAR(50) DEFAULT '',
  daoda MEDIUMTEXT,
  jiudian MEDIUMTEXT,
  tansuo MEDIUMTEXT,
  jingcai MEDIUMTEXT,
  tags VARCHAR(500) DEFAULT '',
  chufa VARCHAR(100) DEFAULT '',
  fanhui VARCHAR(100) DEFAULT '',
  chufadate VARCHAR(100) DEFAULT '',
  chutuandate VARCHAR(100) DEFAULT '',
  ertong VARCHAR(50) DEFAULT '',
  userid VARCHAR(50) DEFAULT '',
  status INT DEFAULT 1,
  INDEX idx_parent (parentid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 3. 线路图片（对应 PRO_DATA_IMG）
CREATE TABLE IF NOT EXISTS pro_data_img (
  id INT PRIMARY KEY AUTO_INCREMENT,
  parentid VARCHAR(20) DEFAULT '',
  imgpath VARCHAR(255) DEFAULT '',
  cname VARCHAR(100) DEFAULT '',
  sortid INT DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 4. 资讯（对应 NEWS_DATA）
CREATE TABLE IF NOT EXISTS news_data (
  id INT PRIMARY KEY AUTO_INCREMENT,
  parentid VARCHAR(20) DEFAULT '',
  sortid INT DEFAULT 0,
  title VARCHAR(255) DEFAULT '',
  author VARCHAR(50) DEFAULT '',
  newsdate VARCHAR(30) NULL,
  status VARCHAR(10) DEFAULT '',
  label VARCHAR(50) DEFAULT '',
  keyword VARCHAR(100) DEFAULT '',
  source VARCHAR(100) DEFAULT '',
  ip VARCHAR(50) DEFAULT '',
  mail VARCHAR(100) DEFAULT '',
  outlink VARCHAR(255) DEFAULT '',
  ckind VARCHAR(20) DEFAULT '',
  style VARCHAR(20) DEFAULT '',
  publisher VARCHAR(50) DEFAULT '',
  teakinds VARCHAR(50) DEFAULT '',
  INDEX idx_parent (parentid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 5. 资讯分页正文（对应 NEWS_DATA_PAGE）
CREATE TABLE IF NOT EXISTS news_data_page (
  id INT PRIMARY KEY AUTO_INCREMENT,
  pid INT DEFAULT 0,
  sortid INT DEFAULT 0,
  pages INT DEFAULT 0,
  newcontent MEDIUMTEXT,
  INDEX idx_pid (pid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 6. 轮播图（对应 FLASH_IMG）
CREATE TABLE IF NOT EXISTS flash_img (
  id INT PRIMARY KEY AUTO_INCREMENT,
  title VARCHAR(255) DEFAULT '',
  imgpath VARCHAR(255) DEFAULT '',
  href VARCHAR(255) DEFAULT '',
  types VARCHAR(20) DEFAULT '',
  window VARCHAR(20) DEFAULT '',
  sortid INT DEFAULT 0,
  issign INT DEFAULT 0,
  content MEDIUMTEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 7. 字典：目的地（CODE_MUDI）
CREATE TABLE IF NOT EXISTS code_mudi (
  id INT PRIMARY KEY AUTO_INCREMENT,
  pkid VARCHAR(20) DEFAULT '',
  cname VARCHAR(100) DEFAULT '',
  levels INT DEFAULT 0,
  leaf INT DEFAULT 0,
  parentid VARCHAR(20) DEFAULT '',
  sortid INT DEFAULT 0,
  pid VARCHAR(20) DEFAULT '',
  ishot VARCHAR(10) DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 8. 主题字典（CODE_FENGGE）
CREATE TABLE IF NOT EXISTS code_fengge (
  id INT PRIMARY KEY AUTO_INCREMENT,
  code VARCHAR(20) DEFAULT '',
  cname VARCHAR(100) DEFAULT '',
  sortid INT DEFAULT 0,
  parentid VARCHAR(20) DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 9. 线路附属推荐位（PRO_DATA_OTHER）
CREATE TABLE IF NOT EXISTS pro_data_other (
  id INT PRIMARY KEY AUTO_INCREMENT,
  pid INT DEFAULT 0,
  othertype VARCHAR(20) DEFAULT '',
  sortid INT DEFAULT 0,
  imgpath VARCHAR(255) DEFAULT '',
  addtime VARCHAR(50) DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 10. 线路/签证附件（PRO_DATA_FILE）
CREATE TABLE IF NOT EXISTS pro_data_file (
  id INT PRIMARY KEY AUTO_INCREMENT,
  parentid INT DEFAULT 0,
  fname VARCHAR(255) DEFAULT '',
  fpath VARCHAR(500) DEFAULT '',
  sortid INT DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 10b. 线路目的地自动关联（PRO_DATA_DESTINATION；Tour 目的地筛选/保存时重建，UNIQUE 去重）
CREATE TABLE IF NOT EXISTS pro_data_destination (
  id INT PRIMARY KEY AUTO_INCREMENT,
  tour_id INT NOT NULL,
  node_pkid VARCHAR(50) NOT NULL,
  source VARCHAR(20) NOT NULL DEFAULT 'auto',
  created_at VARCHAR(30) NOT NULL DEFAULT '',
  UNIQUE KEY uk_pdd_tour_node (tour_id, node_pkid),
  KEY idx_pdd_tour (tour_id),
  KEY idx_pdd_node (node_pkid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 11. 订单（对应 WEB_ORDER，含下单链路/支付/退款/附加费/软删全部后加列）
CREATE TABLE IF NOT EXISTS web_order (
  id INT PRIMARY KEY AUTO_INCREMENT,
  webuserid VARCHAR(50) DEFAULT '',
  proid INT DEFAULT 0,
  ordertype VARCHAR(20) DEFAULT '',
  orderdate VARCHAR(50) DEFAULT '',
  orderstatus VARCHAR(20) DEFAULT '',
  ordermoney VARCHAR(50) DEFAULT '',
  ordername VARCHAR(255) DEFAULT '',
  renshu VARCHAR(10) DEFAULT '',
  ordernum VARCHAR(20) DEFAULT '',
  xingming VARCHAR(50) DEFAULT '',
  dianhua VARCHAR(50) DEFAULT '',
  shouji VARCHAR(50) DEFAULT '',
  zhengjian VARCHAR(30) DEFAULT '',
  zhengjianhao VARCHAR(50) DEFAULT '',
  youxiang VARCHAR(100) DEFAULT '',
  dizhi VARCHAR(255) DEFAULT '',
  youbian VARCHAR(10) DEFAULT '',
  addtime VARCHAR(50) DEFAULT '',
  remark MEDIUMTEXT,
  member_id INT DEFAULT 0,
  schedule_id INT DEFAULT 0,
  depart_date VARCHAR(20) DEFAULT '',
  adult_count INT DEFAULT 0,
  child_count INT DEFAULT 0,
  adult_price VARCHAR(20) DEFAULT '',
  child_price VARCHAR(20) DEFAULT '',
  room_count INT DEFAULT 0,
  single_room_diff VARCHAR(20) DEFAULT '',
  insurance_count INT DEFAULT 0,
  insurance_price VARCHAR(20) DEFAULT '',
  insurance_enabled INT DEFAULT 0,
  total_amount VARCHAR(20) DEFAULT '0',
  paid_amount VARCHAR(20) DEFAULT '0',
  pay_status VARCHAR(20) DEFAULT 'unpaid',
  stock_released INT DEFAULT 0,
  confirm_deadline VARCHAR(30) DEFAULT '',
  pay_deadline VARCHAR(30) DEFAULT '',
  confirmed_at VARCHAR(30) DEFAULT '',
  voucher_sent_at VARCHAR(30) DEFAULT '',
  refund_amount VARCHAR(20) DEFAULT '0',
  refund_at VARCHAR(30) DEFAULT '',
  extra_fee VARCHAR(20) DEFAULT '0.00',
  extra_fee_note MEDIUMTEXT,
  deleted_at VARCHAR(30) NULL,
  deleted_by VARCHAR(50) DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 12. 订单游客明细
CREATE TABLE IF NOT EXISTS order_traveler (
  id INT PRIMARY KEY AUTO_INCREMENT,
  order_id INT NOT NULL,
  name VARCHAR(100) DEFAULT '',
  id_type VARCHAR(20) DEFAULT '',
  id_no VARCHAR(50) DEFAULT '',
  traveler_type VARCHAR(20) DEFAULT 'adult',
  phone VARCHAR(30) DEFAULT '',
  sortid INT DEFAULT 0,
  created_at VARCHAR(30) NULL,
  INDEX idx_order_traveler_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 13. 订单操作日志
CREATE TABLE IF NOT EXISTS order_log (
  id INT PRIMARY KEY AUTO_INCREMENT,
  order_id INT NOT NULL,
  action VARCHAR(50) DEFAULT '',
  from_status VARCHAR(20) DEFAULT '',
  to_status VARCHAR(20) DEFAULT '',
  note MEDIUMTEXT,
  operator VARCHAR(50) DEFAULT '',
  created_at VARCHAR(30) NULL,
  INDEX idx_order_log_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 14. 订单支付流水
CREATE TABLE IF NOT EXISTS order_payment (
  id INT PRIMARY KEY AUTO_INCREMENT,
  order_id INT NOT NULL,
  payment_no VARCHAR(50) DEFAULT '',
  gateway VARCHAR(20) DEFAULT 'mock',
  kind VARCHAR(20) DEFAULT 'pay',
  amount VARCHAR(20) DEFAULT '0.00',
  currency VARCHAR(10) DEFAULT 'CNY',
  status VARCHAR(20) DEFAULT 'pending',
  trade_no VARCHAR(100) DEFAULT '',
  pay_method VARCHAR(30) DEFAULT '',
  paid_at VARCHAR(30) NULL,
  raw_response MEDIUMTEXT,
  operator VARCHAR(50) DEFAULT '',
  created_at VARCHAR(30) NULL,
  updated_at VARCHAR(30) NULL,
  INDEX idx_order_payment_order (order_id),
  INDEX idx_order_payment_no (payment_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 15. 订单站内消息（含模型补充的 ref_type/ref_id）
CREATE TABLE IF NOT EXISTS order_message (
  id INT PRIMARY KEY AUTO_INCREMENT,
  order_id INT NOT NULL,
  member_id INT DEFAULT 0,
  type VARCHAR(30) DEFAULT 'system',
  title VARCHAR(255) DEFAULT '',
  content MEDIUMTEXT,
  is_read INT DEFAULT 0,
  created_at VARCHAR(30) NULL,
  ref_type VARCHAR(30) DEFAULT '',
  ref_id INT DEFAULT 0,
  INDEX idx_order_message_order (order_id),
  INDEX idx_order_message_member (member_id, is_read),
  INDEX idx_order_message_ref (ref_type, ref_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 16. 电子合同
CREATE TABLE IF NOT EXISTS contract (
  id INT PRIMARY KEY AUTO_INCREMENT,
  order_id INT NOT NULL,
  order_no VARCHAR(50) DEFAULT '',
  contract_no VARCHAR(50) DEFAULT '',
  template_code VARCHAR(50) DEFAULT 'default',
  title VARCHAR(255) DEFAULT '',
  content MEDIUMTEXT,
  status VARCHAR(20) DEFAULT 'draft',
  member_id INT DEFAULT 0,
  signed_at VARCHAR(30) NULL,
  sign_ip VARCHAR(45) DEFAULT '',
  signed_name VARCHAR(50) DEFAULT '',
  source VARCHAR(20) DEFAULT 'auto',
  file_path VARCHAR(500) DEFAULT '',
  file_name VARCHAR(255) DEFAULT '',
  file_size INT DEFAULT 0,
  external_no VARCHAR(100) DEFAULT '',
  source_note MEDIUMTEXT,
  uploaded_by VARCHAR(50) DEFAULT '',
  uploaded_at VARCHAR(30) NULL,
  created_at VARCHAR(30) NULL,
  updated_at VARCHAR(30) NULL,
  INDEX idx_contract_order (order_id),
  INDEX idx_contract_no (contract_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 17. 定制旅游咨询
CREATE TABLE IF NOT EXISTS custom_inquiry (
  id INT PRIMARY KEY AUTO_INCREMENT,
  inquiry_no VARCHAR(50) NULL,
  member_id INT DEFAULT 0,
  member_user VARCHAR(50) DEFAULT '',
  name VARCHAR(100) DEFAULT '',
  phone VARCHAR(30) DEFAULT '',
  people_count VARCHAR(20) DEFAULT '',
  destination VARCHAR(255) DEFAULT '',
  remark MEDIUMTEXT,
  status VARCHAR(20) DEFAULT 'new',
  admin_note MEDIUMTEXT,
  converted_tour_id INT DEFAULT 0,
  converted_at VARCHAR(30) NULL,
  handled_by VARCHAR(50) DEFAULT '',
  created_at VARCHAR(30) NULL,
  updated_at VARCHAR(30) NULL,
  deleted_at VARCHAR(30) NULL,
  next_follow_at VARCHAR(30) DEFAULT '',
  owner_admin_id INT DEFAULT 0,
  owner_name VARCHAR(50) DEFAULT '',
  dup_flag INT DEFAULT 0,
  UNIQUE KEY idx_custom_inquiry_no (inquiry_no),
  INDEX idx_custom_inquiry_status (status),
  INDEX idx_custom_inquiry_deleted (deleted_at),
  INDEX idx_ci_next (next_follow_at),
  INDEX idx_ci_owner (owner_admin_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 18. 后台正式确认单（一单一条）
CREATE TABLE IF NOT EXISTS order_voucher (
  id INT PRIMARY KEY AUTO_INCREMENT,
  order_id INT NOT NULL,
  content MEDIUMTEXT,
  file_path VARCHAR(500) DEFAULT '',
  file_name VARCHAR(255) DEFAULT '',
  sent_by VARCHAR(50) DEFAULT '',
  sent_at VARCHAR(30) NULL,
  updated_at VARCHAR(30) NULL,
  UNIQUE KEY idx_order_voucher_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 19. 线路出发班期（含单房差/意外险单价）
CREATE TABLE IF NOT EXISTS tour_schedule (
  id INT PRIMARY KEY AUTO_INCREMENT,
  tour_id INT NOT NULL,
  depart_date VARCHAR(20) NOT NULL,
  adult_price VARCHAR(20) DEFAULT '',
  child_price VARCHAR(20) DEFAULT '',
  stock INT NOT NULL DEFAULT -1,
  status INT NOT NULL DEFAULT 1,
  single_room_diff VARCHAR(20) DEFAULT '',
  insurance_price VARCHAR(20) DEFAULT '',
  remark VARCHAR(255) DEFAULT '',
  created_at VARCHAR(30) NULL,
  INDEX idx_tour_schedule_tour_date (tour_id, depart_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 20. 前台会员（对应 WEB_DATAUSER，含软删列）
CREATE TABLE IF NOT EXISTS web_datauser (
  id INT PRIMARY KEY AUTO_INCREMENT,
  webuserid VARCHAR(50) DEFAULT '',
  uinputname VARCHAR(50) DEFAULT '',
  ushowname VARCHAR(50) DEFAULT '',
  webpassword VARCHAR(100) DEFAULT '',
  ukind VARCHAR(10) DEFAULT '',
  sortid VARCHAR(10) DEFAULT '',
  utype VARCHAR(10) DEFAULT '',
  jifen VARCHAR(10) DEFAULT '',
  daima VARCHAR(20) DEFAULT '',
  ustatus VARCHAR(10) DEFAULT '',
  addtime VARCHAR(50) DEFAULT '',
  dianhua VARCHAR(50) DEFAULT '',
  shouji VARCHAR(50) DEFAULT '',
  youxiang VARCHAR(100) DEFAULT '',
  zhengjian VARCHAR(30) DEFAULT '',
  zhengjianhao VARCHAR(50) DEFAULT '',
  xingbie VARCHAR(10) DEFAULT '',
  chusheng VARCHAR(20) DEFAULT '',
  chuanzhen VARCHAR(50) DEFAULT '',
  qqhao VARCHAR(20) DEFAULT '',
  msnhao VARCHAR(50) DEFAULT '',
  dizhi VARCHAR(255) DEFAULT '',
  youbian VARCHAR(10) DEFAULT '',
  imgpath VARCHAR(255) DEFAULT '',
  jieshao MEDIUMTEXT,
  zhiye VARCHAR(50) DEFAULT '',
  xueli VARCHAR(20) DEFAULT '',
  hunyin VARCHAR(10) DEFAULT '',
  deleted_at VARCHAR(30) NULL,
  deleted_by VARCHAR(50) DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 21. 后台管理员（emergency=1 为应急超管，默认锁定）
CREATE TABLE IF NOT EXISTS sys_admin (
  id INT PRIMARY KEY AUTO_INCREMENT,
  code VARCHAR(50) NULL UNIQUE,
  sections VARCHAR(255) DEFAULT '',
  sortid INT DEFAULT 0,
  adminc VARCHAR(50) DEFAULT '',
  adminm VARCHAR(100) DEFAULT '',
  ushowname VARCHAR(50) DEFAULT '',
  password_hash VARCHAR(255) DEFAULT '',
  role VARCHAR(20) NOT NULL DEFAULT 'admin',
  emergency INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 22. 自定义屏蔽词库
CREATE TABLE IF NOT EXISTS sys_blockword (
  id INT PRIMARY KEY AUTO_INCREMENT,
  word VARCHAR(100) UNIQUE,
  sortid INT DEFAULT 0,
  created_at VARCHAR(30) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 23. 栏目元数据（CMS 配置中枢）
CREATE TABLE IF NOT EXISTS section (
  pkid VARCHAR(50) PRIMARY KEY,
  cname VARCHAR(100) DEFAULT '',
  model VARCHAR(30) DEFAULT '',
  route VARCHAR(30) DEFAULT '',
  filen VARCHAR(100) DEFAULT '',
  role VARCHAR(30) DEFAULT '',
  sortid INT DEFAULT 0,
  in_nav INT DEFAULT 1,
  visible INT DEFAULT 1,
  home_show INT NOT NULL DEFAULT 0,
  parentid VARCHAR(20) DEFAULT '0',
  remark VARCHAR(255) DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 24. 后台固定功能菜单排序
CREATE TABLE IF NOT EXISTS admin_menu (
  mkey VARCHAR(30) PRIMARY KEY,
  cname VARCHAR(50) DEFAULT '',
  sortid INT DEFAULT 0,
  enabled INT DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 25. 站点通用开关配置（key-value，v 用 MEDIUMTEXT 以容纳较长配置）
CREATE TABLE IF NOT EXISTS sys_setting (
  k VARCHAR(50) PRIMARY KEY,
  v MEDIUMTEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO sys_setting (k, v) VALUES ('member_open', '0');

-- 26. 后台登录防爆破
CREATE TABLE IF NOT EXISTS sys_login_attempt (
  id INT PRIMARY KEY AUTO_INCREMENT,
  account VARCHAR(50) DEFAULT '',
  ip VARCHAR(45) DEFAULT '',
  fail_count INT DEFAULT 0,
  locked_until INT DEFAULT 0,
  updated_at INT DEFAULT 0,
  UNIQUE KEY idx_attempt_account_ip (account, ip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 27. 后台操作日志（模型 AdminActionLog）
CREATE TABLE IF NOT EXISTS admin_action_log (
  id INT PRIMARY KEY AUTO_INCREMENT,
  created_at VARCHAR(30) NULL,
  admin_id INT DEFAULT 0,
  admin_code VARCHAR(50) DEFAULT '',
  admin_name VARCHAR(50) DEFAULT '',
  admin_role VARCHAR(50) DEFAULT '',
  is_emergency INT DEFAULT 0,
  method VARCHAR(10) DEFAULT 'POST',
  action VARCHAR(100) DEFAULT '',
  module VARCHAR(50) DEFAULT '',
  target_type VARCHAR(50) DEFAULT '',
  target_id VARCHAR(50) DEFAULT '',
  summary VARCHAR(255) DEFAULT '',
  params_json MEDIUMTEXT,
  ip VARCHAR(45) DEFAULT '',
  user_agent VARCHAR(255) DEFAULT '',
  result VARCHAR(30) DEFAULT 'submitted',
  INDEX idx_admin_action_log_created (created_at),
  INDEX idx_admin_action_log_admin (admin_code),
  INDEX idx_admin_action_log_action (action),
  INDEX idx_admin_action_log_module (module),
  INDEX idx_admin_action_log_ip (ip),
  INDEX idx_admin_action_log_target (target_type, target_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 28. 后台导出日志（模型 AdminExportLog）
CREATE TABLE IF NOT EXISTS admin_export_log (
  id INT PRIMARY KEY AUTO_INCREMENT,
  admin_code VARCHAR(50) DEFAULT '',
  admin_name VARCHAR(50) DEFAULT '',
  admin_role VARCHAR(50) DEFAULT '',
  export_type VARCHAR(50) DEFAULT '',
  filter_json MEDIUMTEXT,
  row_count INT DEFAULT 0,
  ip VARCHAR(45) DEFAULT '',
  user_agent VARCHAR(255) DEFAULT '',
  created_at VARCHAR(30) NULL,
  INDEX idx_admin_export_log_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 29. CMS 单页（模型 Cms）
CREATE TABLE IF NOT EXISTS cms_page (
  id INT PRIMARY KEY AUTO_INCREMENT,
  route VARCHAR(100) NOT NULL,
  pkid VARCHAR(50) NOT NULL DEFAULT '',
  title VARCHAR(255) DEFAULT '',
  created_at VARCHAR(30) NULL,
  updated_at VARCHAR(30) NULL,
  UNIQUE KEY idx_cms_page_route_pkid (route, pkid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 30. CMS 页面区块（模型 Cms）
CREATE TABLE IF NOT EXISTS cms_block (
  id INT PRIMARY KEY AUTO_INCREMENT,
  page_id INT NOT NULL,
  slot INT DEFAULT 0,
  type VARCHAR(50) NOT NULL,
  cols VARCHAR(10) DEFAULT '12',
  config MEDIUMTEXT,
  visible INT DEFAULT 1,
  version VARCHAR(20) DEFAULT 'published',
  sort INT DEFAULT 0,
  INDEX idx_cms_block_page (page_id, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 31. CMS 页面版本快照（模型 Cms）
CREATE TABLE IF NOT EXISTS cms_page_version (
  id INT PRIMARY KEY AUTO_INCREMENT,
  page_id INT NOT NULL,
  version_no INT NOT NULL,
  title VARCHAR(255) DEFAULT '',
  blocks MEDIUMTEXT,
  created_at VARCHAR(30) NULL,
  created_by VARCHAR(50) DEFAULT '',
  note MEDIUMTEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 32. 图片用量日志（模型 ImageUsageLog，Pixabay 版权记录）
CREATE TABLE IF NOT EXISTS image_usage_log (
  id INT PRIMARY KEY AUTO_INCREMENT,
  created_at VARCHAR(30) NULL,
  updated_at VARCHAR(30) NULL,
  source_type VARCHAR(30) DEFAULT 'other',
  pixabay_id VARCHAR(50) DEFAULT '',
  author VARCHAR(100) DEFAULT '',
  author_id VARCHAR(50) DEFAULT '',
  page_url VARCHAR(500) DEFAULT '',
  image_url VARCHAR(500) DEFAULT '',
  tags VARCHAR(500) DEFAULT '',
  license VARCHAR(100) DEFAULT '',
  local_path VARCHAR(500) DEFAULT '',
  file_name VARCHAR(255) DEFAULT '',
  file_dir VARCHAR(500) DEFAULT '',
  local_url VARCHAR(500) DEFAULT '',
  file_size INT DEFAULT 0,
  mime_type VARCHAR(100) DEFAULT '',
  file_hash VARCHAR(100) DEFAULT '',
  file_reused INT DEFAULT 0,
  source_usage_id INT DEFAULT 0,
  downloaded_at VARCHAR(30) DEFAULT '',
  download_ip VARCHAR(45) DEFAULT '',
  usage_type VARCHAR(50) DEFAULT '',
  position_desc VARCHAR(255) DEFAULT '',
  target_type VARCHAR(50) DEFAULT '',
  target_id VARCHAR(50) DEFAULT '',
  target_title VARCHAR(255) DEFAULT '',
  target_url VARCHAR(500) DEFAULT '',
  admin_edit_url VARCHAR(500) DEFAULT '',
  used_at VARCHAR(30) DEFAULT '',
  is_active INT DEFAULT 1,
  admin_code VARCHAR(50) DEFAULT '',
  admin_name VARCHAR(50) DEFAULT '',
  trigger_source VARCHAR(50) DEFAULT '',
  status VARCHAR(30) DEFAULT 'adopted',
  remark MEDIUMTEXT,
  INDEX idx_iul_pixabay_id (pixabay_id),
  INDEX idx_iul_page_url (page_url),
  INDEX idx_iul_author (author),
  INDEX idx_iul_file_hash (file_hash),
  INDEX idx_iul_local_path (local_path),
  INDEX idx_iul_target (target_type, target_id),
  INDEX idx_iul_usage (usage_type),
  INDEX idx_iul_used_at (used_at),
  INDEX idx_iul_active (is_active),
  INDEX idx_iul_download_ip (download_ip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 33. 会员找回密码令牌（模型 Member）
CREATE TABLE IF NOT EXISTS member_reset_token (
  id INT PRIMARY KEY AUTO_INCREMENT,
  member_id INT NOT NULL,
  token_hash VARCHAR(100) NOT NULL,
  expires_at VARCHAR(30) NOT NULL,
  used INT NOT NULL DEFAULT 0,
  created_at VARCHAR(30) NOT NULL,
  ip VARCHAR(45) NOT NULL DEFAULT '',
  INDEX idx_mrt_member (member_id),
  INDEX idx_mrt_token (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 34. 通知发送日志（模型 NotifyLog）
CREATE TABLE IF NOT EXISTS notify_log (
  id INT PRIMARY KEY AUTO_INCREMENT,
  member_id INT DEFAULT 0,
  order_id INT DEFAULT 0,
  channel VARCHAR(30) DEFAULT '',
  event_type VARCHAR(50) DEFAULT '',
  target VARCHAR(100) DEFAULT '',
  title VARCHAR(255) DEFAULT '',
  content MEDIUMTEXT,
  status VARCHAR(30) DEFAULT 'mock',
  driver VARCHAR(30) DEFAULT '',
  error MEDIUMTEXT,
  created_at VARCHAR(30) NULL,
  INDEX idx_notify_log_member (member_id),
  INDEX idx_notify_log_order (order_id),
  INDEX idx_notify_log_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 35. 定制咨询跟进记录（模型 CustomInquiry）
CREATE TABLE IF NOT EXISTS custom_inquiry_followup (
  id INT PRIMARY KEY AUTO_INCREMENT,
  inquiry_id INT NOT NULL,
  type VARCHAR(30) DEFAULT 'note',
  channel VARCHAR(30) DEFAULT '',
  content MEDIUMTEXT,
  from_status VARCHAR(20) DEFAULT '',
  to_status VARCHAR(20) DEFAULT '',
  operator VARCHAR(50) DEFAULT '',
  next_follow_at VARCHAR(30) DEFAULT '',
  created_at VARCHAR(30) NULL,
  visible_to_member INT DEFAULT 0,
  INDEX idx_cif_inquiry (inquiry_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
