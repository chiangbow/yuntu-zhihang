<?php
// 后台鉴权
class Auth
{
    // 仅超级管理员可拥有的板块（系统设置类 + 线路分类管理）：普通管理员即使被勾选、历史残留或持有 * 通配，也一律拒绝
    const SUPER_ONLY_SECTIONS = ['blockwords', 'sections', 'admins', 'settings', 'layout', 'other', 'navflyout', 'categories', 'pixabay_log', 'admin_log'];

    public static function check(): bool
    {
        return !empty($_SESSION['admin_id']);
    }

    public static function attempt(string $code, string $pass): bool
    {
        // 账号名大小写不敏感匹配（兼容大小写输入）；密码仍严格校验
        // 用 LOWER() 双库通用（SQLite/MySQL 均支持；MySQL 列 utf8mb4_general_ci 本身也不区分大小写），勿用 SQLite 专有的 COLLATE NOCASE
        $st = DB::pdo()->prepare("SELECT * FROM sys_admin WHERE LOWER(adminc) = LOWER(?)");
        $st->execute([$code]);
        $row = $st->fetch();
        if (!$row) return false;
        // 应急超管：钥匙文件未就位时直接拒绝，不进入密码校验，避免账号名被探测
        if ((int)($row['emergency'] ?? 0) === 1 && !EmergencyKey::active()) {
            return false;
        }
        // 仅支持哈希校验；不再兼容老站明文/弱密码直接比对
        $ok = !empty($row['password_hash']) && password_verify($pass, $row['password_hash']);
        if ($ok) {
            session_regenerate_id(true); // 登录成功更换会话 ID，防会话固定
            $_SESSION['admin_id'] = $row['id'];
            $_SESSION['admin_code'] = $row['adminc'];
            $_SESSION['admin_name'] = $row['ushowname'];
            $_SESSION['admin_role'] = $row['role'] ?? 'admin';
            $_SESSION['admin_sections'] = (string)($row['sections'] ?? '');
            $_SESSION['admin_emergency'] = (int)($row['emergency'] ?? 0);
        }
        return $ok;
    }

    public static function logout(): void
    {
        unset($_SESSION['admin_id'], $_SESSION['admin_code'], $_SESSION['admin_name'], $_SESSION['admin_role'], $_SESSION['admin_emergency']);
    }

    // 应急超管：super 且应急标记为 1（即隐藏的 administrator 账号）
    public static function isEmergencyAdmin(): bool
    {
        return self::isSuper() && (int)($_SESSION['admin_emergency'] ?? 0) === 1;
    }

    public static function user(): ?array
    {
        if (!self::check()) return null;
        return ['code' => $_SESSION['admin_code'], 'name' => $_SESSION['admin_name'], 'role' => $_SESSION['admin_role'] ?? 'admin'];
    }

    public static function role(): string
    {
        return $_SESSION['admin_role'] ?? 'admin';
    }

    public static function isSuper(): bool
    {
        return ($_SESSION['admin_role'] ?? 'admin') === 'super';
    }

    // 当前账号被授权的板块码列表；超管返回 ['*'] 表示全部
    public static function sections(): array
    {
        if (self::isSuper()) return ['*'];
        $raw = (string)($_SESSION['admin_sections'] ?? '');
        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    // 是否拥有某板块权限
    public static function can(string $section): bool
    {
        if (self::isSuper()) return true;
        // 系统设置类功能不对普通管理员开放（即使 sections 含该 key 或 * 通配也强制拒绝）
        if (in_array($section, self::SUPER_ONLY_SECTIONS, true)) return false;
        $secs = self::sections();
        return in_array('*', $secs, true) || in_array($section, $secs, true);
    }
}
