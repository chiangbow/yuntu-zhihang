-- =====================================================================
-- 定制旅游咨询独立表（#304）
-- 数据库：SQLite（data/vgrxgj4me9.db，相对站点根目录；MySQL 建表见 app/core/schema_mysql.sql）
-- 说明：定制旅游定位为「留言板 + 人工跟进」，与常规线路订单 web_order 分离，
--       不再把定制咨询写入 web_order（避免与线路预订 / 签约 / 付款流程混用）。
--       后台确认报名后，由计调人工录入新旅游线路，再走常规预订、签约、付款流程；
--       converted_tour_id 用于回填人工录入的线路 id（预留关联，不自动建单）。
-- 运行时由 app/models/CustomInquiry.php::ensureTable() 幂等创建；本文件仅作建表留档与手工初始化。
-- =====================================================================

CREATE TABLE IF NOT EXISTS custom_inquiry (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    inquiry_no        TEXT    NOT NULL DEFAULT '',          -- 咨询编号（DZ + 年月日时分秒 + 4位随机）
    member_id         INTEGER NOT NULL DEFAULT 0,           -- 提交会员 id；游客为 0
    member_user       TEXT    NOT NULL DEFAULT '',          -- 提交会员账号快照；游客为空
    name              TEXT    NOT NULL DEFAULT '',          -- 联系人姓名
    phone             TEXT    NOT NULL DEFAULT '',          -- 联系方式（手机/固话）
    people_count      TEXT    NOT NULL DEFAULT '',          -- 出行人数（自由文本，如 2大1小）
    destination       TEXT    NOT NULL DEFAULT '',          -- 旅游地点 / 目的地
    remark            TEXT    NOT NULL DEFAULT '',          -- 留言备注（出行时间、预算、偏好等）
    status            TEXT    NOT NULL DEFAULT 'new',       -- new/contacted/confirmed/converted/closed
    admin_note        TEXT    NOT NULL DEFAULT '',          -- 后台跟进备注（覆盖式最新一条）
    converted_tour_id INTEGER NOT NULL DEFAULT 0,           -- 人工录入线路后回填的 pro_data.id
    converted_at      TEXT,                                 -- 转线路时间
    handled_by        TEXT    NOT NULL DEFAULT '',          -- 最近处理管理员账号
    created_at        TEXT,                                 -- 提交时间
    updated_at        TEXT,                                 -- 最近更新时间
    deleted_at        TEXT                                  -- 软删时间（回收站）；NULL 为有效
);

CREATE UNIQUE INDEX IF NOT EXISTS idx_custom_inquiry_no     ON custom_inquiry(inquiry_no);
CREATE INDEX        IF NOT EXISTS idx_custom_inquiry_status ON custom_inquiry(status);
CREATE INDEX        IF NOT EXISTS idx_custom_inquiry_deleted ON custom_inquiry(deleted_at);
