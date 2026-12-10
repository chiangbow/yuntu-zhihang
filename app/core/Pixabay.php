<?php
// 封面自动配图服务：后台「其他设置 - 封面图源 Pixabay」配置 API Key；
// 新建普通旅游线路保存时，按目的地/栏目自动检索横图并下载到 public/uploads/tour，写入 imgpath。
// 任何网络/检索/下载异常都由调用方 try-catch 静默处理，不阻断线路保存；失败时前台回退内置默认封面。
class Pixabay
{
    const SETTING_KEY = 'pixabay_api_key';
    const API_BASE = 'https://pixabay.com/api/';
    const TIMEOUT = 12;
    const MAX_BYTES = 5 * 1024 * 1024;

    // 常用国内/国际目的地 中文 -> 英文（命中则优先用英文检索，Pixabay 英文标签召回更准）；未命中回退中文原词
    private static $cnToEn = [
        '北京' => 'Beijing', '上海' => 'Shanghai', '天津' => 'Tianjin', '重庆' => 'Chongqing',
        '西安' => 'Xian', '成都' => 'Chengdu', '杭州' => 'Hangzhou', '苏州' => 'Suzhou', '南京' => 'Nanjing',
        '厦门' => 'Xiamen', '青岛' => 'Qingdao', '大连' => 'Dalian', '哈尔滨' => 'Harbin', '沈阳' => 'Shenyang',
        '长春' => 'Changchun', '济南' => 'Jinan', '郑州' => 'Zhengzhou', '武汉' => 'Wuhan', '长沙' => 'Changsha',
        '广州' => 'Guangzhou', '深圳' => 'Shenzhen', '珠海' => 'Zhuhai', '佛山' => 'Foshan', '昆明' => 'Kunming',
        '贵阳' => 'Guiyang', '南宁' => 'Nanning', '海口' => 'Haikou', '三亚' => 'Sanya', '兰州' => 'Lanzhou',
        '西宁' => 'Xining', '银川' => 'Yinchuan', '乌鲁木齐' => 'Urumqi', '拉萨' => 'Lhasa', '呼和浩特' => 'Hohhot',
        '石家庄' => 'Shijiazhuang', '太原' => 'Taiyuan', '合肥' => 'Hefei', '南昌' => 'Nanchang', '福州' => 'Fuzhou',
        '丽江' => 'Lijiang', '大理' => 'Dali', '桂林' => 'Guilin', '阳朔' => 'Yangshuo', '张家界' => 'Zhangjiajie',
        '九寨沟' => 'Jiuzhaigou', '黄山' => 'Huangshan', '泰山' => 'Taishan', '华山' => 'Huashan', '敦煌' => 'Dunhuang',
        '青海湖' => 'Qinghai Lake', '长白山' => 'Changbaishan', '北戴河' => 'Beidaihe', '秦皇岛' => 'Qinhuangdao',
        '承德' => 'Chengde', '保定' => 'Baoding', '唐山' => 'Tangshan', '张家口' => 'Zhangjiakou', '古北水镇' => 'Gubei Water Town',
        '新疆' => 'Xinjiang', '西藏' => 'Tibet', '内蒙古' => 'Inner Mongolia', '云南' => 'Yunnan', '海南' => 'Hainan',
        '四川' => 'Sichuan', '贵州' => 'Guizhou', '湖南' => 'Hunan', '湖北' => 'Hubei', '河南' => 'Henan', '河北' => 'Hebei',
        '山东' => 'Shandong', '山西' => 'Shanxi', '陕西' => 'Shaanxi', '甘肃' => 'Gansu', '青海' => 'Qinghai', '宁夏' => 'Ningxia',
        '广东' => 'Guangdong', '广西' => 'Guangxi', '福建' => 'Fujian', '浙江' => 'Zhejiang', '江苏' => 'Jiangsu',
        '安徽' => 'Anhui', '江西' => 'Jiangxi', '辽宁' => 'Liaoning', '吉林' => 'Jilin', '黑龙江' => 'Heilongjiang',
        '泰国' => 'Thailand', '曼谷' => 'Bangkok', '普吉岛' => 'Phuket', '清迈' => 'Chiang Mai', '芭提雅' => 'Pattaya',
        '日本' => 'Japan', '东京' => 'Tokyo', '大阪' => 'Osaka', '京都' => 'Kyoto', '北海道' => 'Hokkaido', '冲绳' => 'Okinawa',
        '韩国' => 'South Korea', '首尔' => 'Seoul', '济州岛' => 'Jeju', '新加坡' => 'Singapore', '马来西亚' => 'Malaysia',
        '吉隆坡' => 'Kuala Lumpur', '越南' => 'Vietnam', '河内' => 'Hanoi', '岘港' => 'Da Nang', '芽庄' => 'Nha Trang',
        '印尼' => 'Indonesia', '巴厘岛' => 'Bali', '菲律宾' => 'Philippines', '长滩岛' => 'Boracay', '柬埔寨' => 'Cambodia',
        '吴哥窟' => 'Angkor Wat', '老挝' => 'Laos', '斯里兰卡' => 'Sri Lanka', '尼泊尔' => 'Nepal', '印度' => 'India',
        '马尔代夫' => 'Maldives', '迪拜' => 'Dubai', '阿联酋' => 'UAE', '埃及' => 'Egypt', '土耳其' => 'Turkey', '伊斯坦布尔' => 'Istanbul',
        '法国' => 'France', '巴黎' => 'Paris', '意大利' => 'Italy', '罗马' => 'Rome', '威尼斯' => 'Venice', '瑞士' => 'Switzerland',
        '英国' => 'UK', '伦敦' => 'London', '德国' => 'Germany', '西班牙' => 'Spain', '巴塞罗那' => 'Barcelona',
        '希腊' => 'Greece', '圣托里尼' => 'Santorini', '捷克' => 'Czech', '布拉格' => 'Prague', '奥地利' => 'Austria', '维也纳' => 'Vienna',
        '荷兰' => 'Netherlands', '阿姆斯特丹' => 'Amsterdam', '比利时' => 'Belgium', '冰岛' => 'Iceland', '挪威' => 'Norway',
        '瑞典' => 'Sweden', '芬兰' => 'Finland', '丹麦' => 'Denmark', '俄罗斯' => 'Russia', '莫斯科' => 'Moscow',
        '美国' => 'USA', '纽约' => 'New York', '洛杉矶' => 'Los Angeles', '夏威夷' => 'Hawaii', '加拿大' => 'Canada',
        '澳大利亚' => 'Australia', '悉尼' => 'Sydney', '新西兰' => 'New Zealand', '奥克兰' => 'Auckland',
        '肯尼亚' => 'Kenya', '南非' => 'South Africa', '摩洛哥' => 'Morocco', '巴西' => 'Brazil', '墨西哥' => 'Mexico',
    ];

    public static function apiKey(): string
    {
        return trim((string)Setting::get(self::SETTING_KEY, ''));
    }

    public static function configured(): bool
    {
        return self::apiKey() !== '';
    }

    // 后台「测试连接」：用最小请求验证 key 有效且可访问
    public static function ping(): array
    {
        $key = self::apiKey();
        if ($key === '') {
            return ['ok' => false, 'msg' => '尚未配置 API Key，请先保存。'];
        }
        $res = self::search('travel', 3, $key);
        if (!empty($res['ok'])) {
            return ['ok' => true, 'msg' => '连接正常，Pixabay 可用。'];
        }
        return ['ok' => false, 'msg' => $res['msg'] ?? '连接失败'];
    }

    // 检索：返回 ['ok'=>bool,'hits'=>array,'msg'=>string]
    public static function search(string $query, int $perPage = 8, ?string $key = null, int $page = 1): array
    {
        $key = $key ?? self::apiKey();
        if ($key === '') {
            return ['ok' => false, 'hits' => [], 'msg' => '未配置 Pixabay API Key'];
        }
        $query = trim($query);
        if ($query === '') {
            return ['ok' => false, 'hits' => [], 'msg' => '空关键词'];
        }
        $url = self::API_BASE . '?' . http_build_query([
            'key' => $key,
            'q' => $query,
            'image_type' => 'photo',
            'orientation' => 'horizontal',
            'safesearch' => 'true',
            // Pixabay 要求 per_page 范围 3-20，传 1/2 会返回 400
            'per_page' => max(3, min(20, $perPage)),
            'page' => max(1, min(100, $page)),
        ]);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) DoubaoSite/1.0',
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            return ['ok' => false, 'hits' => [], 'msg' => '网络请求失败：' . $err];
        }
        $data = json_decode((string)$body, true);
        if (!is_array($data)) {
            return ['ok' => false, 'hits' => [], 'msg' => 'Pixabay 返回异常（HTTP ' . $code . '）'];
        }
        if ($code === 400 || $code === 401 || $code === 403) {
            return ['ok' => false, 'hits' => [], 'msg' => 'API Key 无效或被拒绝（HTTP ' . $code . '），请检查密钥。'];
        }
        if ($code >= 400) {
            return ['ok' => false, 'hits' => [], 'msg' => 'Pixabay 接口错误（HTTP ' . $code . '）'];
        }
        return ['ok' => true, 'hits' => $data['hits'] ?? [], 'msg' => '', 'total' => (int)($data['totalHits'] ?? $data['total'] ?? 0)];
    }

    // 下载一张 Pixabay 图到 public/uploads/tour，返回站点相对路径；失败返回 null
    public static function downloadImage(string $imageUrl, ?string $dir = null): ?string
    {
        $imageUrl = trim($imageUrl);
        if ($imageUrl === '' || !preg_match('#^https?://#i', $imageUrl)) {
            return null;
        }
        $ch = curl_init($imageUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
        ]);
        $bin = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($bin === false || $code !== 200 || strlen($bin) < 1024 || strlen($bin) > self::MAX_BYTES) {
            return null;
        }
        $finfo = new Finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->buffer($bin);
        $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($extMap[$mime])) {
            $info = @getimagesizefromstring($bin);
            if ($info && in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
                $mime = $info[2] === IMAGETYPE_PNG ? 'image/png' : ($info[2] === IMAGETYPE_WEBP ? 'image/webp' : 'image/jpeg');
            } else {
                return null;
            }
        }
        $ext = $extMap[$mime];
        $customDir = $dir !== null;
        $dir = $dir ?? (__DIR__ . '/../../public/uploads/tour');
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (!is_dir($dir) || !is_writable($dir)) {
            return null;
        }
        $name = date('Ymd') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $dest = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $name;
        if (file_put_contents($dest, $bin) === false) {
            return null;
        }
        // 默认目录返回站点相对路径（与 admin_upload_image 一致）；显式传入测试目录时返回绝对路径
        return $customDir ? $dest : ('uploads/tour/' . $name);
    }

    // 中文目的地转英文检索词；无映射返回原词
    public static function toEnglish(string $cn): string
    {
        $cn = trim($cn);
        if ($cn === '') {
            return '';
        }
        if (isset(self::$cnToEn[$cn])) {
            return self::$cnToEn[$cn];
        }
        $stripped = preg_replace('/(市|省|自治区|特别行政区|游|旅游|跟团)$/u', '', $cn);
        if ($stripped !== $cn && isset(self::$cnToEn[$stripped])) {
            return self::$cnToEn[$stripped];
        }
        return $cn;
    }

    // 周边省份节点（ground_province_config.provinces，如 M9211 北京 / M9212 天津 / M9213 河北）
    private static function groundProvinceIds(): array
    {
        $raw = (string)Setting::get('ground_province_config', '');
        if ($raw === '') {
            return [];
        }
        $cfg = json_decode($raw, true);
        $ids = is_array($cfg) ? ($cfg['provinces'] ?? []) : [];
        return array_values(array_filter(array_map('strval', (array)$ids)));
    }

    // 栏目通用兜底词（用户拍板：按国内 / 国际 / 周边配通用风景）
    public static function fallbackQueries(string $sec, array $tour = []): array
    {
        $addressz = trim((string)($tour['addressz'] ?? ''));
        if ($sec === 'CK03' || in_array($addressz, self::groundProvinceIds(), true)) {
            return ['great wall china', 'beijing tianjin landscape', 'northern china scenery', 'china countryside travel'];
        }
        if ($sec === 'CK01') {
            return ['world travel landmark', 'international tourism scenery', 'famous world destination', 'vacation travel landscape'];
        }
        // CK02 国内（默认）
        return ['china landscape scenery', 'chinese mountains rivers', 'china travel destination', 'beautiful china nature'];
    }

    // 目的地节点 ID -> 中文名（code_mudi.cname）；本身是中文或查无节点时原样返回；带静态缓存
    private static $placeCache = [];
    public static function resolvePlaceName(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (array_key_exists($value, self::$placeCache)) {
            return self::$placeCache[$value];
        }
        $name = $value;
        try {
            $st = DB::pdo()->prepare("SELECT cname FROM code_mudi WHERE pkid = ? LIMIT 1");
            $st->execute([$value]);
            $cn = $st->fetchColumn();
            if ($cn !== false && trim((string)$cn) !== '') {
                $name = trim((string)$cn);
            }
        } catch (\Throwable $e) {
            // 表缺失/异常时回退原值
            $name = $value;
        }
        return self::$placeCache[$value] = $name;
    }

    // 组装候选检索词（目的地优先 -> 栏目通用兜底），去重保序
    public static function candidateQueries(string $sec, array $tour): array
    {
        $out = [];
        $push = function (string $q) use (&$out) {
            $q = trim($q);
            if ($q !== '' && !in_array($q, $out, true)) {
                $out[] = $q;
            }
        };
        // addressz/addressg 存的是 code_mudi.pkid 节点 ID（如 M9211），先解析为中文地名再检索
        foreach (['addressg', 'addressz'] as $field) {
            $raw = trim((string)($tour[$field] ?? ''));
            if ($raw === '') {
                continue;
            }
            $name = self::resolvePlaceName($raw);
            // 解析后仍是纯节点编码（查无此节点）则不作为检索词，避免 M9211 这类无效 query
            if ($name === '' || preg_match('/^[A-Za-z]\d{2,}$/', $name)) {
                continue;
            }
            $push($name);
            $en = self::toEnglish($name);
            if ($en !== $name) {
                $push($en);
            }
        }
        foreach (self::fallbackQueries($sec, $tour) as $q) {
            $push($q);
        }
        return $out;
    }

    // 新建线路自动配图主入口：成功返回相对路径（默认目录）或绝对路径（显式 $dir 测试），失败返回 null（调用方静默）
    public static function autoForTour(int $tourId, string $sec, array $tour = [], ?string $dir = null, array $context = []): ?string
    {
        if (!self::configured()) {
            return null;
        }
        $formal = ($dir === null); // 正式下载到 public/uploads/tour 才写使用流水；显式测试目录不写
        $queries = self::candidateQueries($sec, $tour);
        foreach ($queries as $q) {
            $res = self::search($q, 8);
            if (empty($res['ok']) || empty($res['hits'])) {
                continue;
            }
            foreach ($res['hits'] as $hit) {
                $pid = trim((string)($hit['id'] ?? ''));
                // 同一张 Pixabay 图此前已下载且本地文件仍在：直接复用文件、不重复下载；但本次使用仍新增一条流水
                if ($formal && $pid !== '') {
                    try {
                        $reused = ImageUsageLog::findReusableByPixabayId($pid);
                    } catch (\Throwable $e) {
                        $reused = null;
                    }
                    if ($reused) {
                        $reusePath = (string)($reused['local_path'] ?? '');
                        if ($reusePath !== '') {
                            self::logTourUsage($tourId, $sec, $tour, $hit, $reusePath, $reused, true, (string)($reused['image_url'] ?? ''), $context);
                            return $reusePath;
                        }
                    }
                }
                // 优先大图 largeImageURL，失败回退 webformatURL
                $imgUrl = (string)($hit['largeImageURL'] ?? '');
                $path = self::downloadImage($imgUrl, $dir);
                if ($path === null) {
                    $imgUrl = (string)($hit['webformatURL'] ?? '');
                    $path = self::downloadImage($imgUrl, $dir);
                }
                if ($path !== null) {
                    if ($formal) {
                        self::logTourUsage($tourId, $sec, $tour, $hit, $path, null, false, $imgUrl, $context);
                    }
                    return $path;
                }
            }
        }
        return null;
    }

    // 写入线路封面使用流水（新下载 adopted / 复用 reused）；任何异常静默，不阻断线路保存
    private static function logTourUsage(int $tourId, string $sec, array $tour, array $hit, string $localPath, ?array $reused, bool $isReuse, string $imageUrl = '', array $context = []): void
    {
        try {
            $title = trim((string)($tour['title'] ?? ''));
            $base = [
                'source_type'    => 'pixabay',
                'pixabay_id'     => (string)($hit['id'] ?? ''),
                'author'         => (string)($hit['user'] ?? ''),
                'author_id'      => (string)($hit['user_id'] ?? ''),
                'page_url'       => (string)($hit['pageURL'] ?? ''),
                'image_url'      => $imageUrl !== '' ? $imageUrl : (string)($hit['largeImageURL'] ?? ($hit['webformatURL'] ?? '')),
                'tags'           => (string)($hit['tags'] ?? ''),
                'license'        => 'Pixabay Content License',
                'local_path'     => $localPath,
                'usage_type'     => 'tour_cover',
                'position_desc'  => '线路封面主图（新建线路自动配图）',
                'target_type'    => 'pro_data',
                'target_id'      => (string)$tourId,
                'target_title'   => $title,
                'target_url'     => '/tour?id=' . $tourId . '&pkid=' . urlencode($sec),
                'admin_edit_url' => '/admin/?a=tours&sec=' . urlencode($sec) . '&edit=' . $tourId,
                'trigger_source' => 'auto_tour_save',
            ];
            if ($isReuse && $reused) {
                $base['file_reused'] = 1;
                $base['source_usage_id'] = (int)($reused['id'] ?? 0);
                $base['downloaded_at'] = (string)($reused['downloaded_at'] ?? '');
                $base['status'] = 'reused';
                $base['remark'] = '同图复用首条使用记录 #' . (int)($reused['id'] ?? 0) . ' 的已下载文件，未重复下载；本次用于线路 #' . $tourId;
            } else {
                $base['file_reused'] = 0;
                $base['status'] = 'adopted';
                $base['remark'] = '新建普通线路未手动上传封面，Pixabay 自动下载并采用';
            }
            if (trim((string)($context['trigger_source'] ?? '')) !== '') { $base['trigger_source'] = $context['trigger_source']; }
            if (trim((string)($context['position_desc'] ?? '')) !== '') { $base['position_desc'] = $context['position_desc']; }
            if (trim((string)($context['remark'] ?? '')) !== '') { $base['remark'] = $context['remark']; }
            ImageUsageLog::add($base);
        } catch (\Throwable $e) {
            error_log('[ImageUsageLog tour_cover] tour=' . $tourId . ' ' . $e->getMessage());
        }
    }

    // 后台人工从 Pixabay 选定封面：校验图片主机 -> 下载到 public/uploads/tour -> 更新 pro_data.imgpath -> 写使用流水。
    // 返回 ['ok'=>bool,'path'=>string,'msg'=>string]；异常捕获不抛出，由控制器回跳提示。
    public static function pickForTour(int $tourId, string $sec, array $hit): array
    {
        try {
            if ($tourId <= 0) { return ['ok' => false, 'path' => '', 'msg' => '缺少线路 ID']; }
            $st = DB::pdo()->prepare("SELECT id,parentid,title,addressz,addressg FROM pro_data WHERE id = ?");
            $st->execute([$tourId]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) { return ['ok' => false, 'path' => '', 'msg' => '线路不存在']; }
            if ($sec === '') { $sec = (string)($row['parentid'] ?? ''); }
            $imgUrl = trim((string)($hit['image_url'] ?? $hit['largeImageURL'] ?? ''));
            if ($imgUrl === '') { $imgUrl = trim((string)($hit['webformatURL'] ?? $hit['previewURL'] ?? '')); }
            $host = strtolower((string)parse_url($imgUrl, PHP_URL_HOST));
            if ($host === '' || !preg_match('/(^|\.)pixabay\.com$/', $host)) {
                return ['ok' => false, 'path' => '', 'msg' => '图片地址来源不合法（仅允许 pixabay.com）'];
            }
            $path = self::downloadImage($imgUrl);
            if ($path === null) {
                $fallback = trim((string)($hit['webformatURL'] ?? ''));
                if ($fallback !== '' && $fallback !== $imgUrl) { $path = self::downloadImage($fallback); }
            }
            if ($path === null) { return ['ok' => false, 'path' => '', 'msg' => '图片下载失败，请重试或换一张']; }
            DB::pdo()->prepare("UPDATE pro_data SET imgpath = ? WHERE id = ?")->execute([$path, $tourId]);
            $tourArr = [
                'title'    => (string)($row['title'] ?? ''),
                'addressz' => (string)($row['addressz'] ?? ''),
                'addressg' => (string)($row['addressg'] ?? ''),
            ];
            $logHit = [
                'id'            => (string)($hit['pixabay_id'] ?? $hit['id'] ?? ''),
                'user'          => (string)($hit['author'] ?? $hit['user'] ?? ''),
                'user_id'       => (string)($hit['author_id'] ?? $hit['user_id'] ?? ''),
                'pageURL'       => (string)($hit['page_url'] ?? $hit['pageURL'] ?? ''),
                'largeImageURL' => $imgUrl,
                'webformatURL'  => (string)($hit['webformatURL'] ?? ''),
                'tags'          => (string)($hit['tags'] ?? ''),
            ];
            self::logTourUsage($tourId, $sec, $tourArr, $logHit, $path, null, false, $imgUrl, [
                'trigger_source' => 'admin_pick',
                'position_desc'  => '线路封面主图（后台人工从 Pixabay 选择）',
                'remark'         => '后台编辑线路时人工从 Pixabay 搜索并选定封面，已下载到本站并记录版权',
            ]);
            return ['ok' => true, 'path' => $path, 'msg' => ''];
        } catch (\Throwable $e) {
            error_log('[Pixabay pickForTour] tour=' . $tourId . ' ' . $e->getMessage());
            return ['ok' => false, 'path' => '', 'msg' => '选图处理异常：' . $e->getMessage()];
        }
    }

    // 后台「图片/轮播管理」人工从 Pixabay 选定 Banner：校验主机 -> 下载到 public/uploads/banner
    // -> 更新 flash_img.imgpath -> 写图片使用流水（usage_type 按 types 映射 top/home/hero）。
    // 返回 ['ok'=>bool,'path'=>string,'msg'=>string]；异常捕获不抛出，由控制器回跳提示。
    public static function pickForBanner(int $bannerId, array $hit): array
    {
        try {
            if ($bannerId <= 0) { return ['ok' => false, 'path' => '', 'msg' => '缺少图片位 ID']; }
            $st = DB::pdo()->prepare("SELECT id,title,types FROM flash_img WHERE id = ?");
            $st->execute([$bannerId]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) { return ['ok' => false, 'path' => '', 'msg' => '图片位不存在']; }

            $imgUrl = trim((string)($hit['image_url'] ?? $hit['largeImageURL'] ?? ''));
            if ($imgUrl === '') { $imgUrl = trim((string)($hit['webformatURL'] ?? $hit['previewURL'] ?? '')); }
            $host = strtolower((string)parse_url($imgUrl, PHP_URL_HOST));
            if ($host === '' || !preg_match('/(^|\.)pixabay\.com$/', $host)) {
                return ['ok' => false, 'path' => '', 'msg' => '图片地址来源不合法（仅允许 pixabay.com）'];
            }

            // 显式下载到 uploads/banner；downloadImage 传显式目录时返回绝对路径，需转回站点相对路径
            $bannerDir = __DIR__ . '/../../public/uploads/banner';
            $absPath = self::downloadImage($imgUrl, $bannerDir);
            if ($absPath === null) {
                $fallback = trim((string)($hit['webformatURL'] ?? ''));
                if ($fallback !== '' && $fallback !== $imgUrl) { $absPath = self::downloadImage($fallback, $bannerDir); }
            }
            if ($absPath === null) { return ['ok' => false, 'path' => '', 'msg' => '图片下载失败，请重试或换一张']; }
            $relPath = 'uploads/banner/' . basename($absPath);

            DB::pdo()->prepare("UPDATE flash_img SET imgpath = ? WHERE id = ?")->execute([$relPath, $bannerId]);

            // types -> 流水用途/位置描述
            $types = (string)($row['types'] ?? 'top');
            $usageMap = [
                'top'       => ['banner_top',       '首页顶部轮播 Banner'],
                'home'      => ['banner_home',      '首页横幅广告(旧)'],
                'hero'      => ['banner_hero',      '首页五宫格小图'],
            ];
            [$usageType, $position] = $usageMap[$types] ?? ['banner_top', '首页轮播图片'];
            $title = trim((string)($row['title'] ?? ''));

            try {
                ImageUsageLog::add([
                    'source_type'    => 'pixabay',
                    'pixabay_id'     => (string)($hit['pixabay_id'] ?? $hit['id'] ?? ''),
                    'author'         => (string)($hit['author'] ?? $hit['user'] ?? ''),
                    'author_id'      => (string)($hit['author_id'] ?? $hit['user_id'] ?? ''),
                    'page_url'       => (string)($hit['page_url'] ?? $hit['pageURL'] ?? ''),
                    'image_url'      => $imgUrl,
                    'tags'           => (string)($hit['tags'] ?? ''),
                    'license'        => 'Pixabay Content License',
                    'local_path'     => $relPath,
                    'usage_type'     => $usageType,
                    'position_desc'  => $position . '（后台人工从 Pixabay 选择）',
                    'target_type'    => 'flash_img',
                    'target_id'      => (string)$bannerId,
                    'target_title'   => $title,
                    'target_url'     => '/',
                    'admin_edit_url' => '/admin/?a=banners&edit=' . $bannerId,
                    'trigger_source' => 'admin_pick',
                    'status'         => 'adopted',
                    'remark'         => '后台图片/轮播管理人工从 Pixabay 搜索并选定，已下载到本站 uploads/banner 并记录版权',
                ]);
            } catch (\Throwable $e) {
                error_log('[ImageUsageLog banner_pick] banner=' . $bannerId . ' ' . $e->getMessage());
            }

            return ['ok' => true, 'path' => $relPath, 'msg' => ''];
        } catch (\Throwable $e) {
            error_log('[Pixabay pickForBanner] banner=' . $bannerId . ' ' . $e->getMessage());
            return ['ok' => false, 'path' => '', 'msg' => '选图处理异常：' . $e->getMessage()];
        }
    }
}
