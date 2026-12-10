<?php
/**
 * مركز البوتات - لوحة إدارة بوتات الكاشيرة (Ichancy)
 * النسخة الكاملة الشاملة بجميع ميزات البوت واللوحة الخارجية + ربط /linnk + تقرير رصيد الكاشيرة عند كل رسالة في الكروب (مستخدم أو بوت تاني) + TiDB Cloud + جسر Python
 */

date_default_timezone_set('Asia/Damascus');
header('Content-Type: text/html; charset=utf-8');

// =========================================================================
// 1. الإعدادات الأساسية وبيانات قاعدة البيانات (TiDB Cloud)
// =========================================================================
define('ADMIN_EMAIL', getenv('ADMIN_EMAIL') ?: 'admin@example.com');
define('ADMIN_PASS',  getenv('ADMIN_PASS')  ?: '123456');
define('AUTH_SECRET', getenv('AUTH_SECRET') ?: 'center_secret_2026_key');

define('DB_HOST', getenv('DB_HOST') ?: 'gateway01.eu-central-1.prod.aws.tidbcloud.com');
define('DB_PORT', getenv('DB_PORT') ?: '4000');
define('DB_USER', getenv('DB_USER') ?: '2X5SDg78nn7MFHg.root');
define('DB_PASS', getenv('DB_PASS') ?: 'nydzYXONG5ohkttu');
define('DB_NAME', getenv('DB_NAME') ?: 'test');

define('APISYRIA_BASE_URL', getenv('APISYRIA_BASE_URL') ?: 'https://apisyria.com/api/v1');

$proto = (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) ? $_SERVER['HTTP_X_FORWARDED_PROTO'] : 'https';
$host  = $_SERVER['HTTP_HOST'] ?? 'localhost';
define('BASE_URL', $proto . "://" . $host . "/");

// =========================================================================
// 2. نظام التخزين الدائم (TiDB Cloud عبر PDO + SSL)
// =========================================================================
function getPDO() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
            $options = [
                PDO::ATTR_ERRMODE                      => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE           => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES             => false,
                PDO::MYSQL_ATTR_SSL_CA                 => '/etc/ssl/certs/ca-certificates.crt',
                PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => false,
            ];
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS bots_center_storage (
                    id INT PRIMARY KEY,
                    data LONGTEXT NOT NULL,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                )
            ");
        } catch (PDOException $e) {
            die("<div style='background:#7f1d1d;color:#fca5a5;padding:20px;font-family:sans-serif;direction:rtl;'>❌ فشل الاتصال بقاعدة البيانات: " . htmlspecialchars($e->getMessage()) . "</div>");
        }
    }
    return $pdo;
}

function parseUserAmount($raw) {
    $map = [
        '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
        '٬'=>'','،'=>'',','=>'',' '=>''
    ];
    $clean = strtr(trim((string)$raw), $map);
    if ($clean === '' || !is_numeric($clean)) return null;
    $val = (float)$clean;
    return ($val > 0) ? $val : null;
}

function getDefaultUserButtonsConfig() {
    return [
        ['key' => 'reg_site',      'label' => 'إنشاء حساب',             'cb' => 'u_reg_site',      'url_field' => '',          'row' => 1, 'line_pos' => 1,  'enabled' => 1],
        ['key' => 'site_menu',     'label' => 'حساب إيشانسي وشحنه',    'cb' => 'u_site_menu',     'url_field' => '',          'row' => 1, 'line_pos' => 2,  'enabled' => 1],
        ['key' => 'deposit',       'label' => 'شحن رصيد البوت',         'cb' => 'u_deposit',       'url_field' => '',          'row' => 2, 'line_pos' => 3,  'enabled' => 1],
        ['key' => 'withdraw',      'label' => 'سحب رصيد البوت',         'cb' => 'u_withdraw',      'url_field' => '',          'row' => 2, 'line_pos' => 4,  'enabled' => 1],
        ['key' => 'site_in',       'label' => 'شحن حساب الموقع',        'cb' => 'u_site_in',       'url_field' => '',          'row' => 2, 'line_pos' => 5,  'enabled' => 1],
        ['key' => 'site_out',      'label' => 'سحب من حساب الموقع',      'cb' => 'u_site_out',      'url_field' => '',          'row' => 2, 'line_pos' => 6,  'enabled' => 1],
        ['key' => 'undo_withdraw', 'label' => 'استرجاع آخر طلب سحب',   'cb' => 'u_undo_withdraw', 'url_field' => '',          'row' => 2, 'line_pos' => 7,  'enabled' => 1],
        ['key' => 'transfer',      'label' => 'إهداء لصديق',            'cb' => 'u_transfer',      'url_field' => '',          'row' => 2, 'line_pos' => 8,  'enabled' => 1],
        ['key' => 'gift',          'label' => 'كود هدية',               'cb' => 'u_gift',          'url_field' => '',          'row' => 2, 'line_pos' => 9,  'enabled' => 1],
        ['key' => 'referrals',     'label' => 'الإحالات',               'cb' => 'u_referrals',     'url_field' => '',          'row' => 2, 'line_pos' => 10, 'enabled' => 1],
        ['key' => 'offers',        'label' => 'العروض',                 'cb' => 'u_offers',        'url_field' => '',          'row' => 2, 'line_pos' => 11, 'enabled' => 1],
        ['key' => 'history',       'label' => 'سجل العمليات',           'cb' => 'u_history',       'url_field' => '',          'row' => 2, 'line_pos' => 12, 'enabled' => 1],
        ['key' => 'support',       'label' => 'راسل الدعم',             'cb' => 'u_support',       'url_field' => '',          'row' => 2, 'line_pos' => 13, 'enabled' => 1],
        ['key' => 'terms',         'label' => 'الشروط',                 'cb' => 'u_terms',         'url_field' => '',          'row' => 2, 'line_pos' => 14, 'enabled' => 1],
        ['key' => 'open_site',     'label' => 'افتح إيشانسي',           'cb' => '',                'url_field' => 'site_url',  'row' => 2, 'line_pos' => 15, 'enabled' => 1],
        ['key' => 'debt',          'label' => 'تعبئة بالدين',           'cb' => 'u_debt',          'url_field' => '',          'row' => 2, 'line_pos' => 16, 'enabled' => 1],
        ['key' => 'cashback',      'label' => 'كاش باك',                'cb' => 'u_cashback',      'url_field' => '',          'row' => 2, 'line_pos' => 17, 'enabled' => 1],
        ['key' => 'site_url_2',    'label' => 'الموقع 2',                'cb' => '',                'url_field' => 'site_url_2','row' => 2, 'line_pos' => 18, 'enabled' => 0],
        ['key' => 'wheel',         'label' => 'عجلة الحظ',              'cb' => 'u_wheel',         'url_field' => '',          'row' => 2, 'line_pos' => 19, 'enabled' => 1],
    ];
}

function getDefaultWheelSlots() {
    return [
        ['color' => '#22c55e', 'label' => 'حظ أوفر', 'amount' => 0,  'from_cashier' => 0],
        ['color' => '#ef4444', 'label' => 'حظ أوفر', 'amount' => 0,  'from_cashier' => 0],
        ['color' => '#a855f7', 'label' => 'حظ أوفر', 'amount' => 10, 'from_cashier' => 0],
        ['color' => '#3b82f6', 'label' => 'حظ أوفر', 'amount' => 0,  'from_cashier' => 0],
        ['color' => '#eab308', 'label' => 'حظ أوفر', 'amount' => 25, 'from_cashier' => 0],
        ['color' => '#06b6d4', 'label' => 'حظ أوفر', 'amount' => 0,  'from_cashier' => 0],
        ['color' => '#64748b', 'label' => 'حظ أوفر', 'amount' => 0,  'from_cashier' => 0],
    ];
}

function getDefaultBotConfig($id, $name, $token, $bUser = '') {
    return [
        'id' => $id,
        'name' => $name,
        'token' => $token,
        'username' => $bUser,
        'sub_panel_token' => bin2hex(random_bytes(12)),
        'is_active' => 1,
        'cashier_url' => 'https://agents.ichancy.com',
        'cashier_user' => '',
        'cashier_pass' => '',
        'parent_id' => '',
        'currency' => 'NPS',
        'user_suffix' => '',
        'proxy_url' => '',
        'api_syria_key' => '',
        'api_syria_url' => '',
        'syriatel_pin' => '',
        'shamcash_confirm_code' => '',
        'auto_approve_syria' => 1,
        'auto_payout_syria' => 0,
        'notify_user_decisions' => 1,
        'require_receipt_photo' => 0,
        'auto_ref_payout' => 1,
        'daily_report_enabled' => 1,
        'loss_calc_mode' => 'site_ops',
        'syp_cashback_enabled' => 0,
        'syp_cashback_pct' => 5,
        'syp_cashback_min_loss' => 3000,
        'daily_cashback_enabled' => 0,
        'daily_cashback_pct' => 5,
        'cashback_days' => 1,
        'dev_btn_enabled' => 1,
        'dev_btn_name' => 'مبرمج بوتات',
        'dev_contact' => '',
        'wheel_enabled' => 1,
        'wheel_min_deposit' => 1000,
        'wheel_daily_limit' => 1,
        'wheel_slots' => getDefaultWheelSlots(),
        'custom_buttons' => [],
        'force_channel' => '',
        'force_channel_url' => '',
        'force_channel_check' => 0,
        'site_url' => 'https://www.ichancy300.com',
        'site_url_2' => '',
        'support_username' => '',
        'player_email_domain' => 'player.local',
        'min_deposit' => 0,
        'min_withdraw' => 200,
        'min_site_deposit' => 200,
        'site_withdraw_wait_min' => 30,
        'site_withdraw_fee_pct' => 0,
        'bot_withdraw_interval_min' => 0,
        'site_transfer_rate' => 1,
        'ref_check_age_min' => 15,
        'withdraw_fee_pct' => 10,
        'transfer_fee_pct' => 0,
        'signup_bonus_amt' => 0,
        'first_deposit_bonus_pct' => 25,
        'deposit_bonus_pct' => 15,
        'usd_rate' => 150,
        'ref_pct' => 5,
        'min_active_refs' => 3,
        'ref_payout_days' => 10,
        'cashback_pct' => 5,
        'debt_weekly_loss_min' => 3000,
        'max_debt' => 10000,
        'welcome_msg' => "منور البوت ياملك 👋\nاضغط على الأزرار لتنفيذ طلبك",
        'offers_text' => '',
        'referrals_text' => '',
        'terms_text' => '',
        'maintenance_msg' => 'البوت متوقف حالياً للصيانة، حاول لاحقاً 🙏',
        'user_buttons' => getDefaultUserButtonsConfig(),
        'group_new_users' => '',
        'group_new_accounts' => '',
        'group_shamcash' => '',
        'group_usdt' => '',
        'group_deposits' => '',
        'group_withdraws' => '',
        'group_site_ops' => '',
        'group_alerts' => '',
        'group_support' => '',
        'last_cashier_group_bal' => null,
        'admins' => [],
        'payment_methods' => [
            [
                'name' => 'شام كاش سوري',
                'address' => '',
                'type' => 'deposit',
                'rate_pct' => null,
                'min_amt' => 0,
                'auto_verify' => 1,
                'verify_mode' => 'shamcash',
                'api_wallet' => '',
                'qr_image' => '',
                'instructions' => 'ادخل رقم العملية فقط.',
                'active' => 1
            ],
            [
                'name' => 'سيريتيل كاش',
                'address' => '',
                'type' => 'deposit',
                'rate_pct' => null,
                'min_amt' => 0,
                'auto_verify' => 1,
                'verify_mode' => 'syriatel',
                'api_wallet' => '',
                'qr_image' => '',
                'instructions' => 'ادخل رقم العملية فقط.',
                'active' => 1
            ]
        ]
    ];
}

function applyCopiedBotSettings($sourceBot, $newId, $newName, $newToken, $newUsername = '') {
    $cfg = getDefaultBotConfig($newId, $newName, $newToken, $newUsername);
    $skipKeys = [
        'id', 'name', 'token', 'username', 'sub_panel_token',
        'cashier_url', 'cashier_user', 'cashier_pass', 'parent_id', 'proxy_url',
        'api_syria_key', 'api_syria_url', 'syriatel_pin', 'shamcash_confirm_code',
        'payment_methods'
    ];
    foreach ($sourceBot as $k => $v) {
        if (!in_array($k, $skipKeys, true)) {
            $cfg[$k] = $v;
        }
    }
    return $cfg;
}

function normalizeBot(&$bot) {
    $defaults = getDefaultBotConfig($bot['id'] ?? 0, $bot['name'] ?? 'بوت', $bot['token'] ?? '', $bot['username'] ?? '');
    foreach ($defaults as $k => $v) {
        if (!array_key_exists($k, $bot)) {
            $bot[$k] = $v;
        }
    }
    if (empty($bot['sub_panel_token'])) {
        $bot['sub_panel_token'] = bin2hex(random_bytes(12));
    }
    if (!is_array($bot['user_buttons'] ?? null) || empty($bot['user_buttons'])) {
        $bot['user_buttons'] = getDefaultUserButtonsConfig();
    } else {
        $defMap = [];
        foreach (getDefaultUserButtonsConfig() as $dbtn) {
            $defMap[$dbtn['key']] = $dbtn;
        }
        foreach ($bot['user_buttons'] as $posIdx => &$ub) {
            $k = $ub['key'] ?? '';
            if (isset($defMap[$k])) {
                $ub['cb'] = $defMap[$k]['cb'];
                $ub['url_field'] = $defMap[$k]['url_field'];
            }
            if (!isset($ub['row']) || !in_array((int)$ub['row'], [1, 2, 3], true)) {
                $ub['row'] = 2;
            } else {
                $ub['row'] = (int)$ub['row'];
            }
            if (!isset($ub['line_pos']) || (int)$ub['line_pos'] <= 0) {
                $ub['line_pos'] = $posIdx + 1;
            } else {
                $ub['line_pos'] = (int)$ub['line_pos'];
            }
            $ub['enabled'] = !empty($ub['enabled']) ? 1 : 0;
        }
        unset($ub);
    }
    if (!is_array($bot['wheel_slots'] ?? null)) {
        $bot['wheel_slots'] = getDefaultWheelSlots();
    }
    if (!is_array($bot['custom_buttons'] ?? null)) {
        $bot['custom_buttons'] = [];
    }
    if (!is_array($bot['payment_methods'] ?? null)) {
        $bot['payment_methods'] = [];
    }
    foreach ($bot['payment_methods'] as &$pm) {
        if (!array_key_exists('type', $pm) || !in_array($pm['type'], ['both', 'deposit', 'withdraw'], true)) {
            $pm['type'] = 'both';
        }
        if (!array_key_exists('rate_pct', $pm)) {
            $pm['rate_pct'] = $pm['bonus_pct'] ?? ($pm['fee_pct'] ?? null);
        }
        if (!array_key_exists('min_amt', $pm)) {
            $pm['min_amt'] = 0;
        }
        if (!array_key_exists('auto_verify', $pm)) {
            $pm['auto_verify'] = (($pm['mode'] ?? '') === 'auto') ? 1 : 0;
        }
        if (!array_key_exists('verify_mode', $pm) || !in_array($pm['verify_mode'], ['manual', 'shamcash', 'syriatel', 'usdt'], true)) {
            $m = strtolower((string)($pm['mode'] ?? ''));
            $p = strtolower((string)($pm['provider'] ?? ''));
            $n = strtolower((string)($pm['name'] ?? ''));
            if ($m !== 'auto') {
                $pm['verify_mode'] = 'manual';
            } elseif ($p === 'syriatel' || strpos($n, 'syriatel') !== false || strpos($n, 'سيريتيل') !== false) {
                $pm['verify_mode'] = 'syriatel';
            } elseif ($p === 'usdt' || strpos($n, 'usdt') !== false) {
                $pm['verify_mode'] = 'usdt';
            } else {
                $pm['verify_mode'] = 'shamcash';
            }
        }
        if (!array_key_exists('api_wallet', $pm)) {
            $pm['api_wallet'] = $pm['address'] ?? '';
        }
        if (!array_key_exists('qr_image', $pm)) {
            $pm['qr_image'] = $pm['qr_url'] ?? '';
        }
        if (!array_key_exists('instructions', $pm)) {
            $pm['instructions'] = '';
        }
        if (!array_key_exists('active', $pm)) {
            $pm['active'] = 1;
        }
    }
    unset($pm);
}

function getDefaultDB() {
    return [
        'bots' => [],
        'users' => [],
        'transactions' => [],
        'deposit_refs' => [],
        'gift_codes' => [],
        'states' => [],
        'sub_panels' => [],
        'speed_logs' => [],
        'error_logs' => [],
        'next_bot_id' => 1,
        'next_tx_id' => 1,
        'next_gift_id' => 1
    ];
}

function loadDB() {
    $pdo = getPDO();
    $stmt = $pdo->query("SELECT data FROM bots_center_storage WHERE id = 1");
    $row = $stmt->fetch();
    if (!$row) {
        $init = getDefaultDB();
        saveDB($init);
        return $init;
    }
    $d = json_decode($row['data'], true);
    $db = is_array($d) ? array_merge(getDefaultDB(), $d) : getDefaultDB();
    foreach ($db['bots'] as &$b) {
        normalizeBot($b);
    }
    unset($b);
    return $db;
}

function saveDB($db) {
    $pdo = getPDO();
    $json = json_encode($db, JSON_UNESCAPED_UNICODE);
    $stmt = $pdo->prepare("
        INSERT INTO bots_center_storage (id, data) VALUES (1, ?)
        ON DUPLICATE KEY UPDATE data = VALUES(data)
    ");
    $stmt->execute([$json]);
}

$db = loadDB();

function &getBotById(&$db, $id) {
    foreach ($db['bots'] as $k => &$b) {
        if ((int)($b['id'] ?? 0) === (int)$id) {
            normalizeBot($b);
            return $db['bots'][$k];
        }
    }
    $null = null;
    return $null;
}

// =========================================================================
// 3. دوال تلغرام + تقرير رصيد الكاشيرة الفوري + الكاشيرة + API SYRIA
// =========================================================================
function tgReq($token, $method, $data = []) {
    $ch = curl_init("https://api.telegram.org/bot{$token}/{$method}");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_CONNECTTIMEOUT => 1.0,
        CURLOPT_TIMEOUT => 3.0
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    return json_decode($res, true);
}

function ackCb($token, $cbId, $text = '') {
    if (!$cbId) return;
    $payload = ['callback_query_id' => $cbId];
    if ($text !== '') $payload['text'] = $text;
    tgReq($token, 'answerCallbackQuery', $payload);
}

function sendMsg($token, $chat_id, $text, $kb = null) {
    $data = ['chat_id' => $chat_id, 'text' => $text, 'parse_mode' => 'HTML'];
    if ($kb) $data['reply_markup'] = $kb;
    return tgReq($token, 'sendMessage', $data);
}

function sendPhotoMsg($token, $chat_id, $photo, $caption = '', $kb = null) {
    $data = ['chat_id' => $chat_id, 'photo' => $photo];
    if ($caption !== '') {
        $data['caption'] = $caption;
        $data['parse_mode'] = 'HTML';
    }
    if ($kb) $data['reply_markup'] = $kb;
    return tgReq($token, 'sendPhoto', $data);
}

function sendVideoMsg($token, $chat_id, $video, $caption = '', $kb = null) {
    $data = ['chat_id' => $chat_id, 'video' => $video];
    if ($caption !== '') {
        $data['caption'] = $caption;
        $data['parse_mode'] = 'HTML';
    }
    if ($kb) $data['reply_markup'] = $kb;
    return tgReq($token, 'sendVideo', $data);
}

function sendMediaFileToChat($token, $chatId, $mediaType, $mediaPathOrUrl, $caption = '', $kb = null) {
    $val = trim((string)$mediaPathOrUrl);
    if ($mediaType === 'video') {
        if ($val !== '' && file_exists($val)) {
            $post = ['chat_id' => $chatId, 'video' => new CURLFile($val)];
            if ($caption !== '') { $post['caption'] = $caption; $post['parse_mode'] = 'HTML'; }
            if ($kb) $post['reply_markup'] = json_encode($kb);
            $ch = curl_init("https://api.telegram.org/bot{$token}/sendVideo");
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post, CURLOPT_CONNECTTIMEOUT => 1.5, CURLOPT_TIMEOUT => 10.0]);
            $res = curl_exec($ch); curl_close($ch);
            return json_decode($res, true);
        }
        return sendVideoMsg($token, $chatId, $val, $caption, $kb);
    }
    if ($mediaType === 'photo') {
        if (preg_match('/^data:image\/([a-zA-Z0-9+]+);base64,(.+)$/', $val, $b64m)) {
            $ext = preg_replace('/[^a-zA-Z0-9]/', '', $b64m[1]) ?: 'png';
            $tmpFile = sys_get_temp_dir() . "/bc_img_" . md5($val . microtime(true)) . ".{$ext}";
            file_put_contents($tmpFile, base64_decode($b64m[2]));
            $post = ['chat_id' => $chatId, 'photo' => new CURLFile($tmpFile)];
            if ($caption !== '') { $post['caption'] = $caption; $post['parse_mode'] = 'HTML'; }
            if ($kb) $post['reply_markup'] = json_encode($kb);
            $ch = curl_init("https://api.telegram.org/bot{$token}/sendPhoto");
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post, CURLOPT_CONNECTTIMEOUT => 1.2, CURLOPT_TIMEOUT => 6.0]);
            $res = curl_exec($ch); curl_close($ch);
            @unlink($tmpFile);
            return json_decode($res, true);
        }
        if ($val !== '' && file_exists($val)) {
            $post = ['chat_id' => $chatId, 'photo' => new CURLFile($val)];
            if ($caption !== '') { $post['caption'] = $caption; $post['parse_mode'] = 'HTML'; }
            if ($kb) $post['reply_markup'] = json_encode($kb);
            $ch = curl_init("https://api.telegram.org/bot{$token}/sendPhoto");
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post, CURLOPT_CONNECTTIMEOUT => 1.2, CURLOPT_TIMEOUT => 6.0]);
            $res = curl_exec($ch); curl_close($ch);
            return json_decode($res, true);
        }
        return sendPhotoMsg($token, $chatId, $val, $caption, $kb);
    }
    return sendMsg($token, $chatId, $caption, $kb);
}

function executeBroadcastJob(&$db, $bot, $bcDraft) {
    $botId = $bot['id'];
    $token = $bot['token'];
    $mType = $bcDraft['type'] ?? 'text';
    $mVal  = trim((string)($bcDraft['media'] ?? ''));
    $txt   = trim((string)($bcDraft['text'] ?? ''));
    $sent = 0;
    foreach ($db['users'] as $u) {
        if (($u['bot_id'] ?? 0) != $botId) continue;
        $uid = $u['tg_id'];
        if ($mType === 'photo' && $mVal !== '') sendMediaFileToChat($token, $uid, 'photo', $mVal, $txt);
        elseif ($mType === 'video' && $mVal !== '') sendMediaFileToChat($token, $uid, 'video', $mVal, $txt);
        elseif ($txt !== '') sendMsg($token, $uid, $txt);
        $sent++;
    }
    if (!empty($bcDraft['temp_file']) && file_exists($bcDraft['temp_file'])) @unlink($bcDraft['temp_file']);
    return $sent;
}

function sendMethodCardToUser($token, $chatId, $pm, $caption) {
    $img = trim((string)($pm['qr_image'] ?? ''));
    if ($img !== '') {
        if (preg_match('/^data:image\/([a-zA-Z0-9+]+);base64,(.+)$/', $img, $b64m)) {
            $ext = preg_replace('/[^a-zA-Z0-9]/', '', $b64m[1]) ?: 'png';
            $tmpFile = sys_get_temp_dir() . "/pm_img_" . md5($img . microtime(true)) . ".{$ext}";
            file_put_contents($tmpFile, base64_decode($b64m[2]));
            $chP = curl_init("https://api.telegram.org/bot{$token}/sendPhoto");
            curl_setopt_array($chP, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => ['chat_id' => $chatId, 'photo' => new CURLFile($tmpFile), 'caption' => $caption, 'parse_mode' => 'HTML'],
                CURLOPT_CONNECTTIMEOUT => 1.0,
                CURLOPT_TIMEOUT => 4.0
            ]);
            curl_exec($chP);
            curl_close($chP);
            @unlink($tmpFile);
            return;
        }
        sendPhotoMsg($token, $chatId, $img, $caption);
        return;
    }
    sendMsg($token, $chatId, $caption);
}

function editMsg($token, $chat_id, $msg_id, $text, $kb = null) {
    $data = ['chat_id' => $chat_id, 'message_id' => $msg_id, 'text' => $text, 'parse_mode' => 'HTML'];
    if ($kb) $data['reply_markup'] = $kb;
    return tgReq($token, 'editMessageText', $data);
}

function sendMainMenuAndCmd($token, $chatId, $bot, $user, $cmdText, $cmdKb = null) {
    $bal = number_format((float)($user['balance'] ?? 0));
    $wMsg = trim((string)($bot['welcome_msg'] ?? "منور البوت ياملك 👋\nاضغط على الأزرار لتنفيذ طلبك"));
    sendMsg($token, $chatId, "{$wMsg}\n\n💰 رصيدك: <b>{$bal}</b>\n🆔 ID: <code>{$user['tg_id']}</code>", getUserMainKeyboard($bot, $user));
    sendMsg($token, $chatId, $cmdText, $cmdKb);
}

function isUserSubscribedToChannel($token, $channelInput, $tgId) {
    $chVal = trim((string)$channelInput);
    if ($chVal === '') return true;
    $chatTarget = $chVal;
    if (preg_match('/t\.me\/([a-zA-Z0-9_]+)/', $chVal, $m)) $chatTarget = '@' . $m[1];
    elseif (strpos($chatTarget, '@') !== 0 && !preg_match('/^-?\d+$/', $chatTarget)) $chatTarget = '@' . $chatTarget;
    $res = tgReq($token, 'getChatMember', ['chat_id' => $chatTarget, 'user_id' => $tgId]);
    $st = $res['result']['status'] ?? '';
    return in_array($st, ['creator', 'administrator', 'member', 'restricted'], true);
}

function generateUuidV4() {
    $data = random_bytes(16);
    $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
    $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

function isDuplicateTxRef(&$db, $botId, $refText) {
    $normRef = strtolower(trim((string)$refText));
    if ($normRef === '') return false;
    if (in_array("{$botId}_{$normRef}", $db['deposit_refs'] ?? [], true)) return true;
    foreach ($db['transactions'] as $tx) {
        if (($tx['bot_id'] ?? 0) == $botId && strtolower(trim((string)($tx['ref_number'] ?? ''))) === $normRef) {
            if (($tx['status'] ?? '') !== 'rejected' && ($tx['status'] ?? '') !== 'cancelled') return true;
        }
    }
    return false;
}

function convertUsdToBotCurrency($bot, $amount, $currency = '') {
    $rate = (float)($bot['usd_rate'] ?? 150);
    if ($rate <= 0) $rate = 150;
    $currUpper = strtoupper(trim((string)$currency));
    if (in_array($currUpper, ['USD', 'USDT', 'USDC'], true)) return round((float)$amount * $rate, 2);
    return (float)$amount;
}

function convertBotCurrencyToUsd($bot, $amount) {
    $rate = (float)($bot['usd_rate'] ?? 150);
    if ($rate <= 0) $rate = 150;
    return round((float)$amount / $rate, 2);
}

function apiSyriaRequest($bot, $method, $queryParams = [], $postFields = [], $isJsonBody = false, $idempotencyKey = '') {
    $apiKey = trim((string)($bot['api_syria_key'] ?? ''));
    if ($apiKey === '') return ['ok' => false, 'http' => 0, 'error' => 'مفتاح API SYRIA غير مضبوط'];
    $baseUrl = rtrim(trim((string)($bot['api_syria_url'] ?? '')) ?: APISYRIA_BASE_URL, '/');
    $url = $baseUrl . (!empty($queryParams) ? ('?' . http_build_query($queryParams)) : '');
    $headers = ['X-Api-Key: ' . $apiKey, 'Accept: application/json'];
    if ($idempotencyKey !== '') $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
    $ch = curl_init($url);
    $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_SSL_VERIFYPEER => false];
    if (strtoupper($method) === 'POST') {
        $opts[CURLOPT_POST] = true;
        if ($isJsonBody) {
            $headers[] = 'Content-Type: application/json';
            $opts[CURLOPT_POSTFIELDS] = is_string($postFields) ? $postFields : json_encode($postFields, JSON_UNESCAPED_UNICODE);
        } else {
            $opts[CURLOPT_POSTFIELDS] = http_build_query($postFields);
        }
    }
    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);
    $res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch);
    curl_close($ch);
    $json = json_decode($res, true);
    if ($code >= 200 && $code < 300 && is_array($json) && !empty($json['success'])) return ['ok' => true, 'http' => $code, 'data' => $json['data'] ?? [], 'raw' => $json];
    return ['ok' => false, 'http' => $code, 'error' => (is_array($json) && !empty($json['error']) ? $json['error'] : ($err ?: "HTTP {$code}")), 'raw' => $json];
}

function getApiSyriaAccounts($bot) {
    $res = apiSyriaRequest($bot, 'GET', ['resource' => 'accounts', 'action' => 'list']);
    return (!empty($res['ok']) && is_array($res['data'] ?? null)) ? $res['data'] : [];
}

function buildQrImageUrl($textPayload) {
    $p = trim((string)$textPayload);
    return ($p === '') ? '' : ("https://api.qrserver.com/v1/create-qr-code/?size=240x240&data=" . urlencode($p));
}

function isTxWithinAgeLimit($bot, $dtStr) {
    $maxAgeMin = (float)($bot['ref_check_age_min'] ?? 0);
    if ($maxAgeMin <= 0 || empty($dtStr)) return true;
    $ts = strtotime((string)$dtStr);
    return ($ts === false) ? true : (((time() - $ts) / 60) <= $maxAgeMin);
}

function apiSyriaVerifyTransfer($bot, $refNumber, $verifyMode = 'shamcash', $apiWallet = '', $recipientAddr = '') {
    $refClean = trim((string)$refNumber);
    if ($refClean === '') return ['verified' => false, 'reason' => 'رقم العملية فارغ'];
    $accList = getApiSyriaAccounts($bot);
    $mode = strtolower(trim($verifyMode));
    $walletTarget = trim($apiWallet !== '' ? $apiWallet : $recipientAddr);
    if ($mode === 'usdt') {
        $net = (strpos($walletTarget, '0x') === 0) ? 'bep20' : 'trc20';
        $addr = $walletTarget ?: (($accList['usdt-' . $net][0]['address'] ?? '') ?: ($accList['usdt-bep20'][0]['address'] ?? ''));
        if ($addr === '') return ['verified' => false, 'reason' => 'عنوان محفظة USDT غير محدد'];
        $r = apiSyriaRequest($bot, 'GET', ['resource' => 'usdt', 'action' => 'find_tx', 'network' => $net, 'address' => $addr, 'tx' => $refClean]);
        if (!empty($r['ok']) && !empty($r['data']['transactions'][0])) {
            $txObj = $r['data']['transactions'][0];
            if (!isTxWithinAgeLimit($bot, $txObj['datetime'] ?? '')) return ['verified' => false, 'reason' => 'العملية أقدم من المدة المسموحة'];
            $rawAmt = (float)($txObj['amount'] ?? 0);
            return ['verified' => true, 'provider' => 'usdt', 'raw_amount' => $rawAmt, 'raw_currency' => 'USDT', 'amount' => convertUsdToBotCurrency($bot, $rawAmt, 'USDT')];
        }
        return ['verified' => false, 'reason' => 'العملية غير واصلة إلى عنوان المحفظة'];
    }
    if ($mode === 'syriatel') {
        $gsm = $walletTarget ?: (($accList['syriatel'][0]['cash_code'] ?? '') ?: ($accList['syriatel'][0]['gsm'] ?? ''));
        if ($gsm === '') return ['verified' => false, 'reason' => 'رقم أو كود سيريتيل كاش غير محدد'];
        $r = apiSyriaRequest($bot, 'GET', ['resource' => 'syriatel', 'action' => 'find_tx', 'gsm' => $gsm, 'tx' => $refClean]);
        if (!empty($r['ok']) && !empty($r['data']['found']) && !empty($r['data']['transaction'])) {
            $txObj = $r['data']['transaction'];
            if (!isTxWithinAgeLimit($bot, $txObj['date'] ?? '')) return ['verified' => false, 'reason' => 'الحوالة أقدم من العمر المسموح'];
            $rawAmt = (float)($txObj['amount'] ?? 0);
            return ['verified' => true, 'provider' => 'syriatel', 'raw_amount' => $rawAmt, 'raw_currency' => 'SYP', 'amount' => $rawAmt];
        }
        return ['verified' => false, 'reason' => 'الحوالة غير واصلة إلى حساب سيريتيل كاش'];
    }
    $addr = $walletTarget ?: ($accList['shamcash'][0]['account_address'] ?? '');
    if ($addr === '') return ['verified' => false, 'reason' => 'عنوان محفظة شام كاش غير محدد'];
    $r = apiSyriaRequest($bot, 'GET', ['resource' => 'shamcash', 'action' => 'find_tx', 'account_address' => $addr, 'tx' => $refClean]);
    if (!empty($r['ok']) && !empty($r['data']['found']) && !empty($r['data']['transaction'])) {
        $txObj = $r['data']['transaction'];
        if (!isTxWithinAgeLimit($bot, $txObj['datetime'] ?? '')) return ['verified' => false, 'reason' => 'الحوالة أقدم من العمر المسموح'];
        $rawAmt = (float)($txObj['amount'] ?? 0);
        $curr = strtoupper((string)($txObj['currency'] ?? 'SYP'));
        return ['verified' => true, 'provider' => 'shamcash', 'raw_amount' => $rawAmt, 'raw_currency' => $curr, 'amount' => convertUsdToBotCurrency($bot, $rawAmt, $curr)];
    }
    return ['verified' => false, 'reason' => 'الحوالة غير واصلة إلى عنوان شام كاش'];
}

function apiSyriaAutoPayout($bot, $walletAddress, $botNetAmount, $methodName = '', $providerHint = '', $existingIdempotencyKey = '') {
    $idemKey = $existingIdempotencyKey ?: generateUuidV4();
    $accList = getApiSyriaAccounts($bot);
    $prov = strtolower(trim($providerHint));
    if ($prov === '') {
        $comb = strtolower($methodName . ' ' . $walletAddress);
        $prov = (strpos($comb, 'syriatel') !== false || strpos($comb, 'سيريتيل') !== false) ? 'syriatel' : 'shamcash';
    }
    if ($prov === 'shamcash' && !empty($accList['shamcash'][0]['account_address'])) {
        $srcAddr = $accList['shamcash'][0]['account_address'];
        $useUsd = (strpos(strtolower($methodName), 'usd') !== false || strpos(strtolower($methodName), 'دولار') !== false);
        $sendAmt = $useUsd ? convertBotCurrencyToUsd($bot, $botNetAmount) : (float)$botNetAmount;
        $curr = $useUsd ? 'USD' : 'SYP';
        $postData = ['idempotency_key' => $idemKey, 'account_address' => $srcAddr, 'receive_key' => trim($walletAddress), 'amount' => (string)$sendAmt, 'currency' => $curr];
        if (!empty($bot['shamcash_confirm_code'])) $postData['confirm_code'] = (string)$bot['shamcash_confirm_code'];
        $res = apiSyriaRequest($bot, 'POST', ['resource' => 'shamcash', 'action' => 'transfer'], $postData, false, $idemKey);
        if (!empty($res['ok'])) return ['ok' => true, 'idempotency_key' => $idemKey, 'sent_amount' => $sendAmt, 'currency' => $curr];
        return ['ok' => false, 'uncertain' => true, 'idempotency_key' => $idemKey, 'error' => $res['error'] ?? 'تعذر تأكيد تحويل شام كاش'];
    }
    if ($prov === 'syriatel' && !empty($accList['syriatel'][0]['gsm']) && !empty($bot['syriatel_pin'])) {
        $srcGsm = !empty($accList['syriatel'][0]['cash_code']) ? $accList['syriatel'][0]['cash_code'] : $accList['syriatel'][0]['gsm'];
        $sendAmt = (float)$botNetAmount;
        $postData = ['idempotency_key' => $idemKey, 'gsm' => $srcGsm, 'to_gsm' => trim($walletAddress), 'amount' => (string)$sendAmt, 'pin_code' => (string)$bot['syriatel_pin']];
        $res = apiSyriaRequest($bot, 'POST', ['resource' => 'syriatel', 'action' => 'transfer_cash'], $postData, false, $idemKey);
        if (!empty($res['ok'])) return ['ok' => true, 'idempotency_key' => $idemKey, 'sent_amount' => $sendAmt, 'currency' => 'SYP'];
        return ['ok' => false, 'uncertain' => true, 'idempotency_key' => $idemKey, 'error' => $res['error'] ?? 'تعذر تأكيد تحويل سيريتيل كاش'];
    }
    return ['ok' => false, 'uncertain' => false, 'idempotency_key' => $idemKey, 'error' => 'تحقق من ربط الحساب أو PIN في API SYRIA'];
}

function fmtSettingVal($val) {
    $num = (float)$val;
    if (floor($num) == $num) return number_format((int)$num);
    return rtrim(rtrim(number_format($num, 2, '.', ','), '0'), '.');
}

function setState(&$db, $botId, $tgId, $step, $temp = [], $persist = true) {
    $db['states']["{$botId}_{$tgId}"] = ['step' => $step, 'temp' => $temp];
    if ($persist) saveDB($db);
}

function getState($db, $botId, $tgId) {
    return $db['states']["{$botId}_{$tgId}"] ?? ['step' => '', 'temp' => []];
}

function recordSpeedLog(&$db, $botId, $opLabel, $elapsedMs, $statusLabel) {
    if (!is_array($db['speed_logs'] ?? null)) $db['speed_logs'] = [];
    $db['speed_logs'][] = ['bot_id' => $botId, 'op' => $opLabel, 'ms' => (int)$elapsedMs, 'status' => $statusLabel, 'time' => date('H:i:s')];
    if (count($db['speed_logs']) > 40) $db['speed_logs'] = array_slice($db['speed_logs'], -40);
}

function recordErrorLog(&$db, $botId, $endpoint, $playerId, $errMsg) {
    if (!is_array($db['error_logs'] ?? null)) $db['error_logs'] = [];
    $db['error_logs'][] = ['bot_id' => (int)$botId, 'endpoint' => (string)$endpoint, 'player' => (string)$playerId, 'error' => mb_substr((string)$errMsg, 0, 180), 'time' => date('H:i:s')];
    if (count($db['error_logs']) > 40) $db['error_logs'] = array_slice($db['error_logs'], -40);
}

function resolveAlertTargetChat($bot) {
    $t = trim((string)($bot['group_alerts'] ?? ''));
    if ($t !== '') return $t;
    $admins = $bot['admins'] ?? [];
    return !empty($admins) ? (string)$admins[0] : '';
}

function siteBridgeAction(&$bot, $action, $payload = [], &$dbRef = null, $opLabel = '', $timeoutSec = 30) {
    if (empty($bot['cashier_user']) || empty($bot['cashier_pass'])) {
        return ['ok' => false, 'error_type' => 'error', 'error' => 'بيانات الكاشيرة غير مكتملة'];
    }
    $bridgeUrl = rtrim(BASE_URL, '/') . '/api/cashier';
    $reqBody = [
        'cashier_url'   => $bot['cashier_url'] ?: 'https://agents.ichancy.com',
        'cashier_user'  => $bot['cashier_user'],
        'cashier_pass'  => $bot['cashier_pass'],
        'parent_id'     => $bot['parent_id'] ?? '',
        'currency'      => $bot['currency'] ?: 'NPS',
        'proxy_url'     => $bot['proxy_url'] ?? '',
        'bot_token'     => $bot['token'] ?? '',
        'alert_chat_id' => resolveAlertTargetChat($bot),
        'action'        => $action,
        'payload'       => $payload
    ];

    $t0 = microtime(true);
    $ch = curl_init($bridgeUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($reqBody),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_CONNECTTIMEOUT => 1.0,
        CURLOPT_TIMEOUT => $timeoutSec,
        CURLOPT_SSL_VERIFYPEER => false
    ]);
    $raw = curl_exec($ch);
    $curlErr = curl_error($ch);
    curl_close($ch);

    $parsed = json_decode($raw, true);
    $ms = isset($parsed['elapsed_ms']) && is_numeric($parsed['elapsed_ms']) ? (int)$parsed['elapsed_ms'] : (int)((microtime(true) - $t0) * 1000);

    if (is_array($parsed)) {
        $isOk = !empty($parsed['ok']);
        if ($dbRef !== null && $opLabel !== '') {
            $stLbl = $isOk ? 'ناجح' : (($parsed['error_type'] ?? '') === 'uncertain' ? 'انقطاع' : 'مرفوض');
            recordSpeedLog($dbRef, $bot['id'], $opLabel, $ms, $stLbl);
        }
        if (!$isOk && $dbRef !== null) {
            recordErrorLog($dbRef, $bot['id'], $action, (string)($payload['player_id'] ?? ($payload['login'] ?? '')), (string)($parsed['error'] ?? 'خطأ'));
        }
        $parsed['elapsed_ms'] = $ms;
        return $parsed;
    }

    $errStr = $curlErr ?: 'انقطع الاتصال بجسر الكاشيرة';
    if ($dbRef !== null && $opLabel !== '') {
        recordSpeedLog($dbRef, $bot['id'], $opLabel, $ms, 'انقطاع');
        recordErrorLog($dbRef, $bot['id'], $action, (string)($payload['player_id'] ?? ''), $errStr);
    }
    return ['ok' => false, 'error_type' => 'uncertain', 'elapsed_ms' => $ms, 'error' => $errStr];
}

function siteReadAgentWallet(&$bot, &$dbRef = null, $timeoutSec = 3) {
    $r = siteBridgeAction($bot, 'agent_balance', [], $dbRef, 'رصيد الكاشيرة', $timeoutSec);
    return (!empty($r['ok']) && isset($r['balance']) && is_numeric($r['balance'])) ? (float)$r['balance'] : null;
}

function siteReadPlayerInfo(&$bot, $u, &$dbRef = null) {
    $pid = (string)($u['site_player_id'] ?: ($u['site_username'] ?? ''));
    if ($pid === '') return ['ok' => false, 'balance' => null, 'currency' => ($bot['currency'] ?: 'NPS'), 'error' => 'معرف اللاعب غير متوفر'];
    $r = siteBridgeAction($bot, 'player_wallet', ['player_id' => $pid], $dbRef, 'رصيد اللاعب', 12);
    if (!empty($r['ok'])) {
        $bal = (isset($r['balance']) && is_numeric($r['balance'])) ? (float)$r['balance'] : null;
        $cur = !empty($r['currency']) ? (string)$r['currency'] : ($bot['currency'] ?: 'NPS');
        return ['ok' => ($bal !== null), 'balance' => $bal, 'currency' => $cur, 'error' => ($bal === null ? 'رصيد غير متاح' : '')];
    }
    return ['ok' => false, 'balance' => null, 'currency' => ($bot['currency'] ?: 'NPS'), 'error' => (string)($r['error'] ?? 'تعذر قراءة الرصيد')];
}

function getPlayerSiteLiveBalance(&$bot, $u) {
    if (empty($u['site_username']) && empty($u['site_player_id'])) return null;
    $info = siteReadPlayerInfo($bot, $u);
    return (!empty($info['ok']) && $info['balance'] !== null) ? fmtSettingVal($info['balance']) : '—';
}

function testCashierConnectionDetailed(&$bot, &$dbRef = null) {
    if (empty($bot['cashier_user']) || empty($bot['cashier_pass'])) {
        return ['ok' => false, 'status_label' => 'فاشل ❌', 'reason' => 'بيانات الكاشيرة غير مكتملة'];
    }
    $r = siteBridgeAction($bot, 'agent_balance', [], $dbRef, 'فحص الكاشيرة', 12);
    if (!empty($r['ok'])) {
        $balStr = (isset($r['balance']) && is_numeric($r['balance'])) ? fmtSettingVal((float)$r['balance']) : 'متصل';
        return ['ok' => true, 'status_label' => 'ناجح ✅', 'balance' => $balStr, 'ms' => $r['elapsed_ms'] ?? 0, 'reason' => ''];
    }
    return ['ok' => false, 'status_label' => 'فاشل ❌', 'ms' => $r['elapsed_ms'] ?? 0, 'reason' => (string)($r['error'] ?? 'فشل الاتصال')];
}

function getSiteOpsGroupId($bot) {
    $g = trim((string)($bot['group_site_ops'] ?? ''));
    if ($g === '') $g = trim((string)($bot['group_deposits'] ?? ''));
    return $g;
}

function sendCashierBalanceReportToGroup(&$db, &$bot, $chatId, &$dbRef = null, $senderLabel = '') {
    $targetChat = trim((string)$chatId);
    if ($targetChat === '') return;
    $nowBal  = siteReadAgentWallet($bot, $dbRef, 3);
    $prevBal = (isset($bot['last_cashier_group_bal']) && is_numeric($bot['last_cashier_group_bal'])) ? (float)$bot['last_cashier_group_bal'] : null;
    $nowTxt  = ($nowBal !== null) ? fmtSettingVal($nowBal) : 'غير متوفر';
    $prevTxt = ($prevBal !== null) ? fmtSettingVal($prevBal) : 'غير مسجل سابقاً';
    $diffLine = '';
    if ($prevBal !== null && $nowBal !== null) {
        $diffVal = round($nowBal - $prevBal, 2);
        $sign = ($diffVal > 0) ? '+' : '';
        $diffLine = "\n📉 الفرق: <b>{$sign}" . fmtSettingVal($diffVal) . "</b>";
    }
    $fromLine = ($senderLabel !== '') ? ("\n👤 المرسل: <b>" . htmlspecialchars($senderLabel) . "</b>") : '';
    sendMsg($bot['token'], $targetChat, "🏦 <b>تقرير رصيد الكاشيرة</b>\n• الرصيد هلق: <code>{$nowTxt}</code>\n• وشقد كان: <code>{$prevTxt}</code>{$diffLine}{$fromLine}");
    if ($nowBal !== null) {
        $bot['last_cashier_group_bal'] = $nowBal;
        saveDB($db);
    }
}

function getGroupSlots() {
    return [
        'group_new_users'     => ['label' => 'مستخدمين جدد', 'field' => 'group_new_users'],
        'group_new_accounts'  => ['label' => 'حسابات إيشانسي الجديدة', 'field' => 'group_new_accounts'],
        'group_shamcash'      => ['label' => 'إيداعات شام كاش', 'field' => 'group_shamcash'],
        'group_usdt'          => ['label' => 'إيداعات USDT', 'field' => 'group_usdt'],
        'group_withdraws'     => ['label' => 'طلبات السحب', 'field' => 'group_withdraws'],
        'group_site_ops'      => ['label' => 'تعبئة وسحب الموقع', 'field' => 'group_site_ops'],
        'group_alerts'        => ['label' => 'الإيداعات المرفوضة والأعطال', 'field' => 'group_alerts'],
        'group_support'       => ['label' => 'رسائل الدعم', 'field' => 'group_support'],
    ];
}

function formatGroupStatusText($bot, $targetChatId = '') {
    $slots = getGroupSlots();
    $botTitle = htmlspecialchars($bot['name'] ?: 'بوت');
    $txt = "🔗 <b>ربط الكروبات — {$botTitle}</b>\n";
    if ($targetChatId !== '') $txt .= "🆔 آيدي الكروب الحالي: <code>{$targetChatId}</code>\n";
    $txt .= "\n";

    foreach ($slots as $key => $info) {
        $val = trim((string)($bot[$info['field']] ?? ''));
        if ($val === '' && $key === 'group_shamcash') $val = trim((string)($bot['group_deposits'] ?? ''));
        $txt .= "📌 <b>{$info['label']}</b>\n";
        $txt .= ($val !== '' ? "✅ <code>{$val}</code>" : "❌ غير مربوط") . "\n\n";
    }

    $txt .= "ℹ️ للربط: اكتب <code>/linnk</code> في الكروب واختر دوره (ولا يشترط أن يكون البوت مشرفاً).";
    return $txt;
}

function getLinkKeyboard($targetChatId) {
    $cid = (string)$targetChatId;
    return ['inline_keyboard' => [
        [['text' => '👤 مستخدمين جدد', 'callback_data' => "lnk_group_new_users_{$cid}"], ['text' => '🎮 حسابات جديدة', 'callback_data' => "lnk_group_new_accounts_{$cid}"]],
        [['text' => '🏦 إيداعات شام كاش', 'callback_data' => "lnk_group_shamcash_{$cid}"], ['text' => '💎 إيداعات USDT', 'callback_data' => "lnk_group_usdt_{$cid}"]],
        [['text' => '📤 طلبات السحب', 'callback_data' => "lnk_group_withdraws_{$cid}"], ['text' => '🔄 تعبئة وسحب الموقع', 'callback_data' => "lnk_group_site_ops_{$cid}"]],
        [['text' => '🚫 المرفوضة والأعطال', 'callback_data' => "lnk_group_alerts_{$cid}"], ['text' => '💬 رسائل الدعم', 'callback_data' => "lnk_group_support_{$cid}"]],
        [['text' => '🗑️ إلغاء ربط هذا الكروب', 'callback_data' => "lnk_unlink_{$cid}"]]
    ]];
}

function sendGroupAlert(&$db, &$bot, $slotKey, $text, $kb = null) {
    $slots = getGroupSlots();
    $field = $slots[$slotKey]['field'] ?? $slotKey;
    $target = trim((string)($bot[$field] ?? ''));
    if ($target === '' && $slotKey === 'group_shamcash') $target = trim((string)($bot['group_deposits'] ?? ''));
    if ($target === '' && in_array($slotKey, ['group_shamcash', 'group_usdt'])) $target = trim((string)($bot['group_deposits'] ?? ''));
    if ($target !== '') {
        $res = sendMsg($bot['token'], $target, $text, $kb);
        if ($slotKey === 'group_site_ops') {
            sendCashierBalanceReportToGroup($db, $bot, $target, $db);
        }
        return $res;
    }
    $admins = $bot['admins'] ?? [];
    if (!empty($admins)) return sendMsg($bot['token'], $admins[0], "⚠️ <i>(كروب غير مربوط — وصلت لخاص الأدمن)</i>\n\n" . $text, $kb);
    return null;
}

function siteDepositFromBot(&$db, &$bot, &$user, $botId, $chatId, $tgId, $fullName, $botAmt) {
    $token = $bot['token'];
    $curBal = (float)($user['balance'] ?? 0);
    if ($botAmt <= 0 || $curBal < $botAmt) {
        sendMsg($token, $chatId, "⚠️ رصيدك في البوت غير كافٍ.");
        return;
    }

    $user['balance'] = round($curBal - $botAmt, 2);
    saveDB($db);

    sendMsg($token, $chatId, "⏳ جاري شحن حسابك...");

    $rate = (float)($bot['site_transfer_rate'] ?? 1);
    if ($rate <= 0) $rate = 1;
    $siteAmt = round($botAmt * $rate, 2);
    $pid = (string)($user['site_player_id'] ?: $user['site_username']);

    $moveRes = siteBridgeAction($bot, 'move_verified', ['player_id' => $pid, 'amount' => $siteAmt], $db, 'شحن موقع', 30);
    if (!empty($moveRes['ok'])) {
        $db['transactions'][] = [
            'id' => $db['next_tx_id']++, 'bot_id' => $botId, 'tg_id' => $tgId, 'user_name' => $fullName,
            'type' => 'site_in', 'amount' => $siteAmt, 'net_amount' => $siteAmt, 'status' => 'approved', 'date' => date('Y-m-d H:i')
        ];
        saveDB($db);
        sendMsg($token, $chatId, "✅ تم شحن حسابك على الموقع بمبلغ " . fmtSettingVal($siteAmt), getUserMainKeyboard($bot, $user));
        sendGroupAlert($db, $bot, 'group_site_ops', "⬆️ تعبئة حساب موقع (تلقائي)\n👤 {$fullName} — <code>{$tgId}</code>\n🆔 <code>{$user['site_username']}</code>\n💵 " . fmtSettingVal($siteAmt));
        return;
    }

    $user['balance'] = round((float)($user['balance'] ?? 0) + $botAmt, 2);
    saveDB($db);

    if (($moveRes['error_type'] ?? '') === 'uncertain') {
        sendGroupAlert($db, $bot, 'group_alerts', "⚠️ انقطع الاتصال، افحص حساب الزبون على الموقع\n👤 {$fullName} — <code>{$tgId}</code>\n🆔 <code>{$user['site_username']}</code>\n💵 " . fmtSettingVal($siteAmt));
        sendMsg($token, $chatId, "⚠️ انقطع الاتصال، ورجعنالك المبلغ لرصيدك بالبوت.", getUserMainKeyboard($bot, $user));
        return;
    }

    $errTxt = htmlspecialchars((string)($moveRes['error'] ?? ''));
    sendGroupAlert($db, $bot, 'group_alerts', "⚠️ فشل الشحن\n{$errTxt}");
    sendMsg($token, $chatId, "⚠️ تعذر الشحن حالياً وتمت إعادة المبلغ لرصيدك." . ($errTxt !== '' ? "\nالسبب: {$errTxt}" : ""), getUserMainKeyboard($bot, $user));
}

function siteWithdrawToBot(&$db, &$bot, &$user, $botId, $chatId, $tgId, $fullName, $siteAmt) {
    $token = $bot['token'];
    $waitMin = (int)($bot['site_withdraw_wait_min'] ?? 0);
    $lastSiteOut = (int)($user['last_site_out_ts'] ?? 0);
    if ($waitMin > 0 && $lastSiteOut > 0 && (time() - $lastSiteOut) < ($waitMin * 60)) {
        $remMin = ceil((($waitMin * 60) - (time() - $lastSiteOut)) / 60);
        sendMsg($token, $chatId, "⏳ يرجى الانتظار <b>{$remMin}</b> دقيقة قبل تنفيذ سحب جديد من الموقع.");
        return;
    }

    if ($siteAmt <= 0) {
        sendMsg($token, $chatId, "⚠️ أرسل مبلغاً صحيحاً.");
        return;
    }

    $rate = (float)($bot['site_transfer_rate'] ?? 1);
    if ($rate <= 0) $rate = 1;
    $gross = round($siteAmt / $rate, 2);
    $feePct = (float)($bot['site_withdraw_fee_pct'] ?? 0);
    $siteFee = round($gross * ($feePct / 100), 2);
    $netToBot = round($gross - $siteFee, 2);

    sendMsg($token, $chatId, "⏳ جاري السحب من حسابك...");

    $pid = (string)($user['site_player_id'] ?: $user['site_username']);
    $moveRes = siteBridgeAction($bot, 'move_verified', ['player_id' => $pid, 'amount' => -abs((float)$siteAmt)], $db, 'سحب موقع', 30);

    if (!empty($moveRes['ok'])) {
        $user['balance'] = round((float)($user['balance'] ?? 0) + $netToBot, 2);
        $user['last_site_out_ts'] = time();
        $db['transactions'][] = [
            'id' => $db['next_tx_id']++, 'bot_id' => $botId, 'tg_id' => $tgId, 'user_name' => $fullName,
            'type' => 'site_out', 'amount' => $siteAmt, 'net_amount' => $netToBot, 'status' => 'approved', 'date' => date('Y-m-d H:i')
        ];
        saveDB($db);
        sendMsg($token, $chatId, "✅ تم سحب " . fmtSettingVal($siteAmt) . " من الموقع وإضافة " . fmtSettingVal($netToBot) . " لرصيدك في البوت", getUserMainKeyboard($bot, $user));
        sendGroupAlert($db, $bot, 'group_site_ops', "⬇️ سحب من حساب موقع (تلقائي)\n👤 {$fullName} — <code>{$tgId}</code>\n🆔 <code>{$user['site_username']}</code>\n💵 " . fmtSettingVal($siteAmt));
        return;
    }

    $errType = $moveRes['error_type'] ?? 'error';
    if ($errType === 'low') {
        $lowBal = isset($moveRes['balance']) && is_numeric($moveRes['balance']) ? fmtSettingVal((float)$moveRes['balance']) : '؟';
        sendMsg($token, $chatId, "⚠️ رصيدك على الموقع {$lowBal} أقل من المطلوب.", getUserMainKeyboard($bot, $user));
        return;
    }

    if ($errType === 'uncertain') {
        $txId = $db['next_tx_id']++;
        $db['transactions'][] = [
            'id' => $txId, 'bot_id' => $botId, 'tg_id' => $tgId, 'user_name' => $fullName,
            'type' => 'site_out', 'amount' => $siteAmt, 'net_amount' => $netToBot,
            'status' => 'pending', 'needs_site_check' => 1, 'date' => date('Y-m-d H:i')
        ];
        saveDB($db);
        sendMsg($token, $chatId, "⏳ طلبك تحول للمراجعة.", getUserMainKeyboard($bot, $user));
        sendGroupAlert($db, $bot, 'group_alerts', "⚠️ انقطع الاتصال، تأكد من الموقع قبل القبول\nطلب سحب معلق <b>#{$txId}</b>\n👤 {$fullName} — <code>{$tgId}</code>\n🆔 <code>{$user['site_username']}</code>\n💵 " . fmtSettingVal($siteAmt));
        return;
    }

    sendMsg($token, $chatId, "⚠️ تعذر السحب: " . htmlspecialchars((string)($moveRes['error'] ?? '')), getUserMainKeyboard($bot, $user));
}

function buildSiteMenuPayload(&$bot, &$user, &$dbRef = null) {
    $hasAcc = !empty($user['site_username']);
    if ($hasAcc) {
        $pInfo = siteReadPlayerInfo($bot, $user, $dbRef);
        $siteBalDisplay = (!empty($pInfo['ok']) && $pInfo['balance'] !== null)
            ? ("<b>" . fmtSettingVal($pInfo['balance']) . "</b>")
            : ("<i>غير متوفر (" . htmlspecialchars((string)($pInfo['error'] ?? '')) . ")</i>");
        $kb = ['inline_keyboard' => [
            [['text' => '⚡ شحن حساب الموقع', 'callback_data' => 'u_site_in'], ['text' => '⚡ شحن كل الرصيد', 'callback_data' => 'u_site_in_all']],
            [['text' => '💸 سحب من الموقع', 'callback_data' => 'u_site_out'], ['text' => '💸 سحب كل الرصيد', 'callback_data' => 'u_site_out_all']],
            [['text' => '🔄 تحديث رصيد الموقع', 'callback_data' => 'u_site_menu'], ['text' => '🔙 رجوع', 'callback_data' => 'u_home']]
        ]];
        return ['text' => "🎮 <b>حساب إيشانسي وشحنه</b>\n\n👤 حسابك: <code>{$user['site_username']}</code>\n🌐 رصيد الموقع: {$siteBalDisplay}\n💰 رصيد البوت: <b>" . number_format((float)($user['balance'] ?? 0)) . "</b>", 'kb' => $kb];
    }
    $kb = ['inline_keyboard' => [
        [['text' => '🆕 إنشاء حساب إيشانسي', 'callback_data' => 'u_reg_site']],
        [['text' => '🔙 رجوع', 'callback_data' => 'u_home']]
    ]];
    return ['text' => "🎮 <b>حساب إيشانسي وشحنه</b>\n\n👤 غير مسجل\n💰 رصيد البوت: <b>" . number_format((float)($user['balance'] ?? 0)) . "</b>", 'kb' => $kb];
}

function buildAllPlayersText(&$db, &$bot, $pageNum = 0, $fetchLiveSiteBal = false) {
    $botId = $bot['id'];
    $list = [];
    foreach ($db['users'] as $u) if (($u['bot_id'] ?? 0) == $botId) $list[] = $u;
    $total = count($list);
    if ($total === 0) return ['text' => "🔍 <b>فحص كل اللاعبين</b>\n\nلا يوجد لاعبين مسجلين في البوت حالياً.", 'page' => 0, 'pages' => 1];
    $perPage = 12;
    $pages = max(1, (int)ceil($total / $perPage));
    $p = max(0, min($pages - 1, (int)$pageNum));
    $slice = array_slice($list, $p * $perPage, $perPage);
    $txt = "🔍 <b>فحص كل اللاعبين</b> — صفحة (" . ($p + 1) . "/{$pages}) • العدد: <b>{$total}</b>\n━━━━━━━━━━━━━━━━━━━━\n";
    $startIdx = ($p * $perPage) + 1;
    foreach ($slice as $i => $u) {
        $num = $startIdx + $i;
        $name = htmlspecialchars($u['full_name'] ?: ($u['username'] ?: 'مستخدم'));
        $tgId = htmlspecialchars((string)($u['tg_id'] ?? ''));
        $botBal = number_format((float)($u['balance'] ?? 0));
        $siteAcc = trim((string)($u['site_username'] ?? ''));
        $txt .= "{$num}. <b>{$name}</b> | <code>{$tgId}</code>\n   💰 رصيد البوت: <b>{$botBal}</b>";
        if ($siteAcc !== '') {
            $txt .= " | 🎮 الموقع: <code>" . htmlspecialchars($siteAcc) . "</code>";
            if ($fetchLiveSiteBal) $txt .= " (رصيد الموقع: <b>" . getPlayerSiteLiveBalance($bot, $u) . "</b>)";
        } else {
            $txt .= " | 🎮 الموقع: <i>غير مسجل</i>";
        }
        $txt .= "\n\n";
    }
    return ['text' => $txt, 'page' => $p, 'pages' => $pages];
}

function getAllPlayersKeyboard($pageNum, $pages, $fetchLiveSiteBal = false) {
    $kbRows = [];
    $navRow = [];
    if ($pageNum > 0) $navRow[] = ['text' => '◀️ السابق', 'callback_data' => "aplayers_p_" . ($pageNum - 1) . "_" . ($fetchLiveSiteBal ? '1' : '0')];
    if ($pageNum < ($pages - 1)) $navRow[] = ['text' => 'التالي ▶️', 'callback_data' => "aplayers_p_" . ($pageNum + 1) . "_" . ($fetchLiveSiteBal ? '1' : '0')];
    if (!empty($navRow)) $kbRows[] = $navRow;
    $kbRows[] = [['text' => '🔄 فحص أرصدة الموقع الحالية', 'callback_data' => "aplayers_p_{$pageNum}_1"]];
    $kbRows[] = [['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']];
    return ['inline_keyboard' => $kbRows];
}

function buildMoneyReportText(&$db, $bot, $periodKey = 'today', $customDays = 0) {
    $botId = $bot['id']; $now = time(); $cutoffTs = 0; $periodLabel = 'اليوم';
    if ($periodKey === 'today') { $cutoffTs = strtotime(date('Y-m-d 00:00:00')); $periodLabel = 'اليوم'; }
    elseif ($periodKey === '7d') { $cutoffTs = $now - (7 * 86400); $periodLabel = 'آخر 7 أيام'; }
    elseif ($periodKey === '30d') { $cutoffTs = $now - (30 * 86400); $periodLabel = 'آخر 30 يوم'; }
    elseif ($periodKey === 'custom_days' && $customDays > 0) { $cutoffTs = $now - ($customDays * 86400); $periodLabel = "آخر {$customDays} يوم"; }
    elseif ($periodKey === 'all') { $cutoffTs = 0; $periodLabel = 'الكل'; }

    $depApprovedAmt = 0; $depApprovedCnt = 0; $witApprovedAmt = 0; $witApprovedCnt = 0;
    $siteInAmt = 0; $siteInCnt = 0; $siteOutAmt = 0; $siteOutCnt = 0; $pendingCnt = 0;
    foreach ($db['transactions'] as $t) {
        if (($t['bot_id'] ?? 0) != $botId) continue;
        $txTs = strtotime((string)($t['date'] ?? ''));
        $inRange = ($cutoffTs === 0) || ($txTs !== false && $txTs >= $cutoffTs);
        if (($t['status'] ?? '') === 'pending' && $inRange) $pendingCnt++;
        if (!$inRange || ($t['status'] ?? '') !== 'approved') continue;
        $amt = (float)($t['amount'] ?? 0);
        if (($t['type'] ?? '') === 'deposit') { $depApprovedAmt += $amt; $depApprovedCnt++; }
        elseif (($t['type'] ?? '') === 'withdraw') { $witApprovedAmt += $amt; $witApprovedCnt++; }
        elseif (($t['type'] ?? '') === 'site_in') { $siteInAmt += $amt; $siteInCnt++; }
        elseif (($t['type'] ?? '') === 'site_out') { $siteOutAmt += $amt; $siteOutCnt++; }
    }
    $totalUsers = 0; $totalBalances = 0;
    foreach ($db['users'] as $u) {
        if (($u['bot_id'] ?? 0) != $botId) continue;
        $totalUsers++; $totalBalances += (float)($u['balance'] ?? 0);
    }
    return "📊 <b>حركة الأموال — {$periodLabel}</b>\n━━━━━━━━━━━━━━━━━━━━\n"
        . "📥 الإيداعات المقبولة: <b>" . number_format($depApprovedAmt) . "</b> — {$depApprovedCnt}\n"
        . "📤 السحوبات المقبولة: <b>" . number_format($witApprovedAmt) . "</b> — {$witApprovedCnt}\n"
        . "⬆️ تعبئة حسابات الموقع: <b>" . number_format($siteInAmt) . "</b> — {$siteInCnt}\n"
        . "⬇️ سحب من الموقع: <b>" . number_format($siteOutAmt) . "</b> — {$siteOutCnt}\n"
        . "👥 مستخدمين: <b>{$totalUsers}</b> • ⏳ معلقة: <b>{$pendingCnt}</b>\n"
        . "💰 مجموع أرصدة البوت الآن: <b>" . number_format($totalBalances) . "</b>";
}

function getMoneyStatsKeyboard($activePeriod = 'today', $customDays = 0) {
    return ['inline_keyboard' => [
        [['text' => ($activePeriod==='today'?'• ':'').'اليوم', 'callback_data' => 'amoney_p_today'], ['text' => ($activePeriod==='7d'?'• ':'').'آخر 7 أيام', 'callback_data' => 'amoney_p_7d']],
        [['text' => ($activePeriod==='30d'?'• ':'').'آخر 30 يوم', 'callback_data' => 'amoney_p_30d'], ['text' => ($activePeriod==='all'?'• ':'').'الكل', 'callback_data' => 'amoney_p_all']],
        [['text' => '📅 أيام ماضية', 'callback_data' => 'amoney_p_days'], ['text' => '🔍 فحص كل اللاعبين', 'callback_data' => 'a_all_players']],
        [['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']]
    ]];
}

function getButtonOrderSwapKeyboard($bot, $selectedIdx = -1) {
    $kbRows = [];
    $btns = $bot['user_buttons'] ?? [];
    $line = [];
    foreach ($btns as $idx => $ub) {
        $lbl = trim((string)($ub['label'] ?? 'زر'));
        $vis = empty($ub['enabled']) ? '🙈 ' : '';
        $sel = ($selectedIdx === $idx) ? '✅ ' : '';
        $line[] = ['text' => "{$sel}{$vis}{$lbl}", 'callback_data' => "ubtn_pick_{$idx}"];
        if (count($line) === 2) { $kbRows[] = $line; $line = []; }
    }
    if (!empty($line)) $kbRows[] = $line;
    if ($selectedIdx >= 0 && isset($btns[$selectedIdx])) {
        $visBtn = empty($btns[$selectedIdx]['enabled']) ? '👁️ إظهار المحدد' : '🙈 إخفاء المحدد';
        $kbRows[] = [['text' => $visBtn, 'callback_data' => "ubtn_tog_{$selectedIdx}"], ['text' => '❌ إلغاء التحديد', 'callback_data' => 'a_btn_order']];
    }
    $kbRows[] = [['text' => '♻️ الترتيب الافتراضي', 'callback_data' => 'ubtn_reset'], ['text' => '👀 معاينة القائمة', 'callback_data' => 'ubtn_preview']];
    $kbRows[] = [['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']];
    return ['inline_keyboard' => $kbRows];
}

function getBulkMenuKeyboard($step = 'menu', $actionKey = '') {
    if ($step === 'confirm1') return ['inline_keyboard' => [[['text' => '⚠️ تأكيد أول (1/2) — تنفيذ العملية', 'callback_data' => "abulk_c2_{$actionKey}"]], [['text' => '❌ إلغاء', 'callback_data' => 'a_bulk_menu']]]];
    if ($step === 'confirm2') return ['inline_keyboard' => [[['text' => '🚨 تأكيد نهائي (2/2) — نفّذ الآن', 'callback_data' => "abulk_run_{$actionKey}"]], [['text' => '❌ إلغاء', 'callback_data' => 'a_bulk_menu']]]];
    return ['inline_keyboard' => [
        [['text' => '🌐 سحب كل أرصدة الموقع', 'callback_data' => 'abulk_c1_site_out_all'], ['text' => '💰 سحب كل أرصدة البوت', 'callback_data' => 'abulk_c1_bot_bal_all']],
        [['text' => '🗑️ حذف كل حسابات الموقع', 'callback_data' => 'abulk_c1_clear_site_all'], ['text' => '🔍 فحص كامل', 'callback_data' => 'abulk_c1_full_check']],
        [['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']]
    ]];
}

function getAdminTextsKeyboard($bot) {
    return ['inline_keyboard' => [
        [['text' => '✏️ رسالة الترحيب', 'callback_data' => 'atxt_welcome_msg'], ['text' => '🔥 نص العروض', 'callback_data' => 'atxt_offers_text']],
        [['text' => '👥 نص الإحالات', 'callback_data' => 'atxt_referrals_text'], ['text' => '📜 الشروط', 'callback_data' => 'atxt_terms_text']],
        [['text' => '🛠️ رسالة الصيانة', 'callback_data' => 'atxt_maintenance_msg'], ['text' => '💬 معرف الدعم', 'callback_data' => 'atxt_support_username']],
        [['text' => '🌐 رابط الموقع', 'callback_data' => 'atxt_site_url'], ['text' => '✉️ دومين اللاعبين', 'callback_data' => 'atxt_player_email_domain']],
        [['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']]
    ]];
}

function getAdminSettingsKeyboard($bot) {
    return ['inline_keyboard' => [
        [['text' => '📥 حد الشحن: ' . fmtSettingVal($bot['min_deposit'] ?? 0), 'callback_data' => 'aset_f_min_deposit'], ['text' => '📤 حد السحب: ' . fmtSettingVal($bot['min_withdraw'] ?? 200), 'callback_data' => 'aset_f_min_withdraw']],
        [['text' => '⚡ حد شحن موقع: ' . fmtSettingVal($bot['min_site_deposit'] ?? 200), 'callback_data' => 'aset_f_min_site_deposit'], ['text' => '🔄 سعر الموقع: ' . fmtSettingVal($bot['site_transfer_rate'] ?? 1), 'callback_data' => 'aset_f_site_transfer_rate']],
        [['text' => '💳 حد الدين: ' . fmtSettingVal($bot['max_debt'] ?? 10000), 'callback_data' => 'aset_f_max_debt'], ['text' => '💸 كاش باك كل (يوم): ' . fmtSettingVal($bot['cashback_days'] ?? 1), 'callback_data' => 'aset_f_cashback_days']],
        [['text' => '🎁 بونص دايم %: ' . fmtSettingVal($bot['deposit_bonus_pct'] ?? 15), 'callback_data' => 'aset_f_deposit_bonus_pct'], ['text' => '💸 عمولة السحب %: ' . fmtSettingVal($bot['withdraw_fee_pct'] ?? 10), 'callback_data' => 'aset_f_withdraw_fee_pct']],
        [['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']]
    ]];
}

function executeBulkAction(&$db, &$bot, $actionKey) {
    $botId = $bot['id'];
    if ($actionKey === 'site_out_all') {
        $moved = 0; $totalMoved = 0;
        foreach ($db['users'] as &$u) {
            if (($u['bot_id'] ?? 0) != $botId || empty($u['site_username'])) continue;
            $pInfo = siteReadPlayerInfo($bot, $u, $db);
            $sBal = (float)($pInfo['balance'] ?? 0);
            if ($sBal > 0) {
                $wRes = siteBridgeAction($bot, 'move_verified', ['player_id' => (string)($u['site_player_id'] ?: $u['site_username']), 'amount' => -abs($sBal)], $db, 'سحب جماعي موقع', 30);
                if (!empty($wRes['ok'])) { $u['balance'] = round((float)($u['balance'] ?? 0) + $sBal, 2); $moved++; $totalMoved += $sBal; }
            }
        }
        unset($u);
        saveDB($db);
        return "🌐 <b>سحب كل أرصدة الموقع</b>\n✅ <b>{$moved}</b> حساب • 💵 <b>" . number_format($totalMoved) . "</b>";
    }
    if ($actionKey === 'bot_bal_all') {
        $cnt = 0; $sum = 0;
        foreach ($db['users'] as &$u) {
            if (($u['bot_id'] ?? 0) == $botId) { $bVal = (float)($u['balance'] ?? 0); if ($bVal > 0) { $sum += $bVal; $cnt++; $u['balance'] = 0; } }
        }
        unset($u);
        saveDB($db);
        return "💰 <b>سحب كل أرصدة البوت</b>\n✅ <b>{$cnt}</b> مستخدم • 💵 <b>" . number_format($sum) . "</b>";
    }
    if ($actionKey === 'clear_site_all') {
        $cnt = 0;
        foreach ($db['users'] as &$u) {
            if (($u['bot_id'] ?? 0) == $botId && !empty($u['site_username'])) { $u['site_username'] = ''; $u['site_password'] = ''; $u['site_player_id'] = ''; $cnt++; }
        }
        unset($u);
        saveDB($db);
        return "🗑️ <b>حذف كل حسابات الموقع</b>\n✅ تم حذف <b>{$cnt}</b> حساب.";
    }
    return "🔍 فحص مكتمل.";
}

function processTransactionDecision(&$db, &$bot, &$tx, $act) {
    $botId = $bot['id']; $token = $bot['token']; $txId = $tx['id'];
    $uKey = "{$botId}_{$tx['tg_id']}"; $prov = $tx['provider'] ?? 'shamcash';
    $notifyUser = !empty($bot['notify_user_decisions']);

    if ($act === 'approve') {
        $tx['status'] = 'approved';
        if ($tx['type'] === 'deposit') {
            if (isset($db['users'][$uKey])) { $db['users'][$uKey]['balance'] += $tx['net_amount']; $db['users'][$uKey]['deposits_count'] = ($db['users'][$uKey]['deposits_count'] ?? 0) + 1; }
            if ($notifyUser) sendMsg($token, $tx['tg_id'], "✅ تمت الموافقة على إيداعك رقم <b>#{$txId}</b> وإضافة <b>" . number_format($tx['net_amount']) . "</b> إلى رصيدك.");
            sendGroupAlert($db, $bot, $prov === 'usdt' ? 'group_usdt' : 'group_shamcash', "📊 <b>إيداع مقبول #{$txId}</b>\n👤 {$tx['user_name']} (<code>{$tx['tg_id']}</code>)\n💰 <b>" . number_format($tx['net_amount']) . "</b>");
            return ['ok' => true, 'msg' => "✅ تم قبول الإيداع #{$txId}"];
        } elseif ($tx['type'] === 'site_out') {
            if (isset($db['users'][$uKey])) $db['users'][$uKey]['balance'] = round((float)($db['users'][$uKey]['balance'] ?? 0) + (float)($tx['net_amount'] ?? $tx['amount']), 2);
            if ($notifyUser) sendMsg($token, $tx['tg_id'], "✅ تم قبول سحب الموقع رقم <b>#{$txId}</b> وإضافة <b>" . number_format($tx['net_amount'] ?? $tx['amount']) . "</b> لرصيدك.");
            return ['ok' => true, 'msg' => "✅ تم قبول سحب الموقع #{$txId}"];
        } else {
            if ($notifyUser) sendMsg($token, $tx['tg_id'], "✅ تم تنفيذ طلب السحب رقم <b>#{$txId}</b>.");
            sendGroupAlert($db, $bot, 'group_withdraws', "📊 <b>سحب مقبول #{$txId}</b>\n👤 {$tx['user_name']} (<code>{$tx['tg_id']}</code>)\n💰 <b>" . number_format($tx['net_amount']) . "</b>");
            return ['ok' => true, 'msg' => "✅ تم قبول السحب #{$txId}"];
        }
    } else {
        $tx['status'] = 'rejected';
        if ($tx['type'] === 'withdraw' && isset($db['users'][$uKey])) $db['users'][$uKey]['balance'] += $tx['amount'];
        if ($notifyUser) sendMsg($token, $tx['tg_id'], "❌ تم رفض طلبك رقم <b>#{$txId}</b>.");
        return ['ok' => true, 'msg' => "❌ تم رفض الطلب #{$txId}"];
    }
}

function getUserMainKeyboard($bot, $user = []) {
    $hasSiteAcc = !empty($user['site_username']);
    $singleLineByPos = [];
    $group2 = [];
    $group3 = [];

    foreach ($bot['user_buttons'] ?? [] as $posIdx => $ub) {
        if (empty($ub['enabled'])) continue;
        $key = $ub['key'] ?? '';
        if ($key === 'reg_site' && $hasSiteAcc) continue;
        if (in_array($key, ['site_in', 'site_out'], true) && !$hasSiteAcc) continue;

        $lbl = trim((string)($ub['label'] ?? 'زر'));
        if ($lbl === '') continue;

        $btnObj = null;
        if (!empty($ub['url_field'])) {
            $uVal = trim((string)($bot[$ub['url_field']] ?? ''));
            if ($uVal === '') continue;
            $btnObj = ['text' => $lbl, 'url' => $uVal];
        } elseif (!empty($ub['cb'])) {
            $btnObj = ['text' => $lbl, 'callback_data' => $ub['cb']];
        }
        if (!$btnObj) continue;

        $rowNum = (int)($ub['row'] ?? 2);
        if ($rowNum === 1) {
            $lPos = (int)($ub['line_pos'] ?? ($posIdx + 1));
            while (isset($singleLineByPos[$lPos])) $lPos++;
            $singleLineByPos[$lPos] = $btnObj;
        } elseif ($rowNum === 3) {
            $group3[] = $btnObj;
        } else {
            $group2[] = $btnObj;
        }
    }

    foreach ($bot['custom_buttons'] ?? [] as $cIdx => $cbBtn) {
        $cLbl = trim((string)($cbBtn['label'] ?? ''));
        if ($cLbl !== '') $group2[] = ['text' => $cLbl, 'callback_data' => "ucust_{$cIdx}"];
    }

    if (!empty($bot['dev_btn_enabled'])) {
        $devContact = trim((string)($bot['dev_contact'] ?? 'https://t.me/telegram'));
        if ($devContact !== '') {
            if (strpos($devContact, 'http') !== 0) {
                $devContact = (strpos($devContact, '+') === 0) ? "https://wa.me/" . ltrim($devContact, '+') : "https://t.me/" . ltrim($devContact, '@');
            }
            $group3[] = ['text' => ($bot['dev_btn_name'] ?: 'مبرمج بوتات'), 'url' => $devContact];
        }
    }

    $inlineKb = [];
    if (!empty($singleLineByPos)) {
        ksort($singleLineByPos);
        foreach ($singleLineByPos as $sBtn) $inlineKb[] = [$sBtn];
    }

    $line2 = [];
    foreach ($group2 as $btnItem) {
        $line2[] = $btnItem;
        if (count($line2) === 2) { $inlineKb[] = $line2; $line2 = []; }
    }
    if (!empty($line2)) $inlineKb[] = $line2;

    $line3 = [];
    foreach ($group3 as $btnItem) {
        $line3[] = $btnItem;
        if (count($line3) === 3) { $inlineKb[] = $line3; $line3 = []; }
    }
    if (!empty($line3)) $inlineKb[] = $line3;

    return ['inline_keyboard' => $inlineKb];
}

function getAdminMainKeyboard($bot) {
    $statusTxt = !empty($bot['is_active']) ? '🟢 البوت شغال (تبديل)' : '🔴 البوت متوقف (تبديل)';
    return ['inline_keyboard' => [
        [['text' => '⏳ الطلبات المعلقة', 'callback_data' => 'a_pending'], ['text' => '📊 حركة الأموال', 'callback_data' => 'a_money']],
        [['text' => '💰 أرباح الإحالات', 'callback_data' => 'a_refs'], ['text' => '🔍 فحص كل اللاعبين', 'callback_data' => 'a_all_players']],
        [['text' => '📢 إذاعة', 'callback_data' => 'a_broadcast'], ['text' => '👤 فحص مستخدم', 'callback_data' => 'a_check_user']],
        [['text' => '📌 عمليات جماعية', 'callback_data' => 'a_bulk_menu'], ['text' => '📝 النصوص والروابط', 'callback_data' => 'a_texts']],
        [['text' => '⚙️ الإعدادات والعمولات', 'callback_data' => 'a_settings'], ['text' => '🔌 فحص الكاشيرة', 'callback_data' => 'a_check_cashier']],
        [['text' => '✏️ أسماء الأزرار', 'callback_data' => 'a_btn_names'], ['text' => '🔢 ترتيب الأزرار', 'callback_data' => 'a_btn_order']],
        [['text' => '🎁 أكواد الهدايا', 'callback_data' => 'a_gifts'], ['text' => $statusTxt, 'callback_data' => 'a_toggle_bot']],
        [['text' => '🏠 القائمة الرئيسية', 'callback_data' => 'u_home']]
    ]];
}

// =========================================================================
// 4. مستقبل Webhook تلغرام
// =========================================================================
if (isset($_GET['webhook']) && isset($_GET['bot_id'])) {
    $botId = (int)$_GET['bot_id'];
    $bot = &getBotById($db, $botId);
    if (!$bot) exit('OK');

    $update = json_decode(file_get_contents('php://input'), true);
    if (!$update) exit('OK');
    $token = $bot['token'];

    $isAdmin = function($tgId) use ($bot) {
        return in_array((string)$tgId, array_map('strval', $bot['admins'] ?? []));
    };

    if (isset($update['callback_query'])) {
        $cb = $update['callback_query'];
        ackCb($token, $cb['id'] ?? '');
        $data = $cb['data'] ?? '';
        $chatId = $cb['message']['chat']['id'];
        $msgId = $cb['message']['message_id'];
        $tgId = $cb['from']['id'];
        $uKey = "{$botId}_{$tgId}";
        $dbDirty = false;

        if (!isset($db['users'][$uKey])) {
            $db['users'][$uKey] = [
                'bot_id' => $botId, 'tg_id' => $tgId, 'username' => $cb['from']['username'] ?? '',
                'full_name' => trim(($cb['from']['first_name'] ?? '') . ' ' . ($cb['from']['last_name'] ?? '')),
                'balance' => 0, 'debt' => 0, 'deposits_count' => 0, 'site_username' => '', 'site_password' => '',
                'site_player_id' => '', 'referred_by' => 0, 'joined_at' => date('Y/n/j')
            ];
            $dbDirty = true;
        }
        $user = &$db['users'][$uKey];

        if ($data === 'abc_confirm_yes' && $isAdmin($tgId)) {
            $st = getState($db, $botId, $tgId);
            $bcDraft = ($st['step'] === 'await_tg_bc_confirm') ? ($st['temp']['draft'] ?? null) : null;
            setState($db, $botId, $tgId, '', [], false);
            if (is_array($bcDraft)) {
                $sentCnt = executeBroadcastJob($db, $bot, $bcDraft);
                saveDB($db);
                editMsg($token, $chatId, $msgId, "✅ تم إرسال الإذاعة إلى <b>{$sentCnt}</b> مستخدم.", getAdminMainKeyboard($bot));
            } else {
                if ($dbDirty) saveDB($db);
                editMsg($token, $chatId, $msgId, "⚠️ انتهت المسودة.", getAdminMainKeyboard($bot));
            }
            exit('OK');
        } elseif ($data === 'abc_confirm_no' && $isAdmin($tgId)) {
            setState($db, $botId, $tgId, '', [], $dbDirty);
            editMsg($token, $chatId, $msgId, "❌ تم إلغاء الإذاعة.", getAdminMainKeyboard($bot));
            exit('OK');
        }

        if (preg_match('/^abulk_(c1|c2|run)_([a-z0-9_]+)$/', $data, $m) && $isAdmin($tgId)) {
            $stage = $m[1]; $actKey = $m[2];
            if ($stage === 'c1') editMsg($token, $chatId, $msgId, "⚠️ <b>تأكيد أول (1/2)</b>", getBulkMenuKeyboard('confirm1', $actKey));
            elseif ($stage === 'c2') editMsg($token, $chatId, $msgId, "🚨 <b>تأكيد نهائي (2/2)</b>", getBulkMenuKeyboard('confirm2', $actKey));
            else editMsg($token, $chatId, $msgId, executeBulkAction($db, $bot, $actKey), [['inline_keyboard' => [[['text' => '🔙 عمليات جماعية', 'callback_data' => 'a_bulk_menu']]]]['inline_keyboard']]);
            if ($dbDirty) saveDB($db);
            exit('OK');
        }

        if (preg_match('/^aplayers_p_(\d+)_(0|1)$/', $data, $m) && $isAdmin($tgId)) {
            $pNum = (int)$m[1]; $liveFlag = ($m[2] === '1');
            $resP = buildAllPlayersText($db, $bot, $pNum, $liveFlag);
            editMsg($token, $chatId, $msgId, $resP['text'], getAllPlayersKeyboard($resP['page'], $resP['pages'], $liveFlag));
            if ($liveFlag || $dbDirty) saveDB($db);
            exit('OK');
        }

        if (preg_match('/^amoney_p_(today|7d|30d|all|days)$/', $data, $m) && $isAdmin($tgId)) {
            $pMode = $m[1];
            if ($pMode === 'days') {
                setState($db, $botId, $tgId, 'await_admin_stats_days');
                sendMsg($token, $chatId, "📅 أرسل عدد الأيام:");
            } else {
                editMsg($token, $chatId, $msgId, buildMoneyReportText($db, $bot, $pMode), getMoneyStatsKeyboard($pMode));
                if ($dbDirty) saveDB($db);
            }
            exit('OK');
        }

        if (preg_match('/^ubtn_(pick|tog|reset|preview)(?:_(\d+))?$/', $data, $m) && $isAdmin($tgId)) {
            $act = $m[1]; $idx = isset($m[2]) ? (int)$m[2] : -1;
            $btns = &$bot['user_buttons']; $cnt = count($btns);
            $st = getState($db, $botId, $tgId);
            $pickedIdx = ($st['step'] === 'btn_swap_pick') ? (int)($st['temp']['idx'] ?? -1) : -1;
            if ($act === 'pick' && $idx >= 0 && $idx < $cnt) {
                if ($pickedIdx < 0) {
                    setState($db, $botId, $tgId, 'btn_swap_pick', ['idx' => $idx]);
                    editMsg($token, $chatId, $msgId, "🔢 حدد الزر الثاني للتبديل:", getButtonOrderSwapKeyboard($bot, $idx));
                } elseif ($pickedIdx === $idx) {
                    setState($db, $botId, $tgId, '');
                    editMsg($token, $chatId, $msgId, "🔢 <b>ترتيب الأزرار</b>", getButtonOrderSwapKeyboard($bot, -1));
                } else {
                    $tmp = $btns[$pickedIdx]; $btns[$pickedIdx] = $btns[$idx]; $btns[$idx] = $tmp;
                    setState($db, $botId, $tgId, ''); saveDB($db);
                    editMsg($token, $chatId, $msgId, "✅ تم التبديل.", getButtonOrderSwapKeyboard($bot, -1));
                }
            } elseif ($act === 'tog' && $idx >= 0 && $idx < $cnt) {
                $btns[$idx]['enabled'] = empty($btns[$idx]['enabled']) ? 1 : 0;
                setState($db, $botId, $tgId, ''); saveDB($db);
                editMsg($token, $chatId, $msgId, "🔢 <b>ترتيب الأزرار</b>", getButtonOrderSwapKeyboard($bot, -1));
            } elseif ($act === 'reset') {
                $bot['user_buttons'] = getDefaultUserButtonsConfig();
                setState($db, $botId, $tgId, ''); saveDB($db);
                editMsg($token, $chatId, $msgId, "♻️ تم الاستعادة.", getButtonOrderSwapKeyboard($bot, -1));
            } elseif ($act === 'preview') {
                if ($dbDirty) saveDB($db);
                sendMsg($token, $chatId, "👀 <b>المعاينة:</b>", getUserMainKeyboard($bot, $user));
            }
            exit('OK');
        }

        if (preg_match('/^lnk_(group_[a-z_]+)_(-?\d+)$/', $data, $m)) {
            $slotKey = $m[1]; $targetCid = $m[2]; $slots = getGroupSlots();
            if (isset($slots[$slotKey])) {
                $bot[$slots[$slotKey]['field']] = $targetCid;
                if ($slotKey === 'group_shamcash') $bot['group_deposits'] = $targetCid;
                saveDB($db);
                editMsg($token, $chatId, $msgId, formatGroupStatusText($bot, $targetCid), getLinkKeyboard($targetCid));
                if ($slotKey === 'group_site_ops') {
                    sendCashierBalanceReportToGroup($db, $bot, $targetCid, $db, 'ربط الكروب');
                }
            }
            exit('OK');
        } elseif (preg_match('/^lnk_unlink_(-?\d+)$/', $data, $m)) {
            $targetCid = $m[1];
            foreach (getGroupSlots() as $info) if ((string)($bot[$info['field']] ?? '') === (string)$targetCid) $bot[$info['field']] = '';
            if ((string)($bot['group_deposits'] ?? '') === (string)$targetCid) $bot['group_deposits'] = '';
            saveDB($db);
            editMsg($token, $chatId, $msgId, formatGroupStatusText($bot, $targetCid), getLinkKeyboard($targetCid));
            exit('OK');
        }

        if (preg_match('/^udep_pm_(\d+)$/', $data, $m)) {
            $pmIdx = (int)$m[1]; $pm = $bot['payment_methods'][$pmIdx] ?? null;
            if ($pm && !empty($pm['active'])) {
                $addr = trim((string)($pm['address'] ?? ''));
                $pmRate = ($pm['rate_pct'] !== null && $pm['rate_pct'] !== '') ? (float)$pm['rate_pct'] : (float)($bot['deposit_bonus_pct'] ?? 0);
                setState($db, $botId, $tgId, 'await_deposit_ref', [
                    'pm_name' => $pm['name'], 'pm_rate' => $pmRate,
                    'auto_verify' => !empty($pm['auto_verify']) ? 1 : 0,
                    'verify_mode' => $pm['verify_mode'] ?? 'manual',
                    'api_wallet' => trim((string)($pm['api_wallet'] ?? $addr)),
                    'pm_addr' => $addr, 'pm_min_amt' => (float)($pm['min_amt'] ?? ($bot['min_deposit'] ?? 0))
                ], true);
                $cap = "💳 <b>{$pm['name']}</b>" . ($addr !== '' ? "\n<code>" . htmlspecialchars($addr) . "</code>" : "") . "\nأرسل رقم العملية:";
                sendMethodCardToUser($token, $chatId, $pm, $cap);
            }
            exit('OK');
        }

        if ($data === 'u_site_in_all') {
            if (empty($user['site_username'])) { if ($dbDirty) saveDB($db); sendMsg($token, $chatId, "⚠️ أنشئ حساباً أولاً."); }
            elseif (($user['balance'] ?? 0) <= 0) { if ($dbDirty) saveDB($db); sendMsg($token, $chatId, "⚠️ رصيدك 0."); }
            else siteDepositFromBot($db, $bot, $user, $botId, $chatId, $tgId, $user['full_name'] ?: '', (float)$user['balance']);
            exit('OK');
        } elseif ($data === 'u_site_out_all') {
            if (empty($user['site_username'])) { if ($dbDirty) saveDB($db); sendMsg($token, $chatId, "⚠️ أنشئ حساباً أولاً."); }
            else {
                $pInfo = siteReadPlayerInfo($bot, $user, $db);
                $siteBal = (float)($pInfo['balance'] ?? 0);
                if (empty($pInfo['ok']) || $siteBal <= 0) { saveDB($db); sendMsg($token, $chatId, "⚠️ لا يوجد رصيد على الموقع."); }
                else siteWithdrawToBot($db, $bot, $user, $botId, $chatId, $tgId, $user['full_name'] ?: '', $siteBal);
            }
            exit('OK');
        }

        if ($data === 'u_home') {
            setState($db, $botId, $tgId, '', [], $dbDirty);
            $bal = number_format((float)($user['balance'] ?? 0));
            $wMsg = trim((string)($bot['welcome_msg'] ?? "منور البوت ياملك 👋"));
            editMsg($token, $chatId, $msgId, "{$wMsg}\n\n💰 رصيدك: <b>{$bal}</b>", getUserMainKeyboard($bot, $user));
        } elseif ($data === 'u_site_menu') {
            $mPayload = buildSiteMenuPayload($bot, $user, $db);
            if ($dbDirty) saveDB($db);
            editMsg($token, $chatId, $msgId, $mPayload['text'], $mPayload['kb']);
        } elseif ($data === 'u_reg_site') {
            if (!empty($user['site_username'])) { if ($dbDirty) saveDB($db); sendMainMenuAndCmd($token, $chatId, $bot, $user, "❌ لديك حساب: <code>{$user['site_username']}</code>"); }
            else { setState($db, $botId, $tgId, 'await_reg_user', [], true); sendMainMenuAndCmd($token, $chatId, $bot, $user, "📝 أرسل اسم المستخدم (إنجليزي):"); }
        } elseif ($data === 'u_site_in') {
            if (empty($user['site_username'])) { if ($dbDirty) saveDB($db); sendMainMenuAndCmd($token, $chatId, $bot, $user, "⚠️ أنشئ حساباً أولاً."); }
            else { setState($db, $botId, $tgId, 'await_site_in_amt', [], true); sendMainMenuAndCmd($token, $chatId, $bot, $user, "✍️ أرسل المبلغ:"); }
        } elseif ($data === 'u_site_out') {
            if (empty($user['site_username'])) { if ($dbDirty) saveDB($db); sendMainMenuAndCmd($token, $chatId, $bot, $user, "⚠️ أنشئ حساباً أولاً."); }
            else { setState($db, $botId, $tgId, 'await_site_out_amt', [], true); sendMainMenuAndCmd($token, $chatId, $bot, $user, "✍️ أرسل مبلغ السحب من الموقع:"); }
        } elseif ($data === 'u_deposit') {
            setState($db, $botId, $tgId, '', [], $dbDirty);
            $depMethods = [];
            foreach ($bot['payment_methods'] ?? [] as $idx => $pm) {
                if (!empty($pm['active']) && ($pm['type'] ?? 'both') !== 'withdraw') {
                    $depMethods[] = [['text' => (!empty($pm['auto_verify']) ? '⚡ ' : '✋ ') . $pm['name'], 'callback_data' => "udep_pm_{$idx}"]];
                }
            }
            if (!empty($depMethods)) {
                $depMethods[] = [['text' => '🔙 رجوع', 'callback_data' => 'u_home']];
                sendMainMenuAndCmd($token, $chatId, $bot, $user, "💰 اختر طريقة الشحن:", ['inline_keyboard' => $depMethods]);
            } else {
                setState($db, $botId, $tgId, 'await_deposit_ref', ['pm_name' => 'شحن عام', 'pm_rate' => (float)($bot['deposit_bonus_pct'] ?? 0), 'auto_verify' => 0, 'verify_mode' => 'manual', 'api_wallet' => '', 'pm_addr' => '', 'pm_min_amt' => 0], true);
                sendMainMenuAndCmd($token, $chatId, $bot, $user, "💰 أرسل رقم العملية:");
            }
        } elseif ($data === 'u_withdraw') {
            setState($db, $botId, $tgId, 'await_withdraw_amount', [], true);
            sendMainMenuAndCmd($token, $chatId, $bot, $user, "💸 أرسل مبلغ السحب:");
        } elseif ($data === 'u_transfer') {
            setState($db, $botId, $tgId, 'await_transfer_id', [], true);
            sendMainMenuAndCmd($token, $chatId, $bot, $user, "🎁 أرسل آيدي الصديق:");
        } elseif ($data === 'u_debt') {
            $curDebt = (float)($user['debt'] ?? 0);
            $maxDebt = (float)($bot['max_debt'] ?? 10000);
            if ($curDebt > 0) {
                if ($dbDirty) saveDB($db);
                sendMainMenuAndCmd($token, $chatId, $bot, $user, "💳 عليك دين حالي بقيمة: <b>" . fmtSettingVal($curDebt) . "</b>.");
            } else {
                $user['debt'] = $maxDebt;
                $user['balance'] = round((float)($user['balance'] ?? 0) + $maxDebt, 2);
                saveDB($db);
                sendMainMenuAndCmd($token, $chatId, $bot, $user, "✅ تم منحك دين بقيمة <b>" . fmtSettingVal($maxDebt) . "</b>!");
            }
        } elseif ($data === 'u_cashback') {
            if ($dbDirty) saveDB($db);
            $cbDays = max(1, (int)($bot['cashback_days'] ?? 1));
            sendMainMenuAndCmd($token, $botId, $bot, $user, "💸 <b>الكاش باك</b>\nالنسبة: <b>" . fmtSettingVal($bot['cashback_pct'] ?? 5) . "%</b>\nيتم التوزيع كل: <b>{$cbDays}</b> يوم.");
        } elseif ($data === 'u_gift') {
            setState($db, $botId, $tgId, 'await_gift_code', [], true);
            sendMainMenuAndCmd($token, $chatId, $bot, $user, "🎟️ أرسل كود الهدية:");
        } elseif ($data === 'u_support') {
            setState($db, $botId, $tgId, 'await_support', [], true);
            sendMainMenuAndCmd($token, $chatId, $bot, $user, "💬 أرسل رسالتك للدعم:");
        } elseif (strpos($data, 'a_') === 0 && $isAdmin($tgId)) {
            if ($dbDirty) saveDB($db);
            if ($data === 'a_home') editMsg($token, $chatId, $msgId, "🛠️ <b>إدارة البوت - {$bot['name']}</b>", getAdminMainKeyboard($bot));
            elseif ($data === 'a_all_players') { $resP = buildAllPlayersText($db, $bot, 0, false); editMsg($token, $chatId, $msgId, $resP['text'], getAllPlayersKeyboard($resP['page'], $resP['pages'], false)); }
            elseif ($data === 'a_bulk_menu') editMsg($token, $chatId, $msgId, "🧨 <b>عمليات جماعية</b>", getBulkMenuKeyboard('menu'));
            elseif ($data === 'a_money') editMsg($token, $chatId, $msgId, buildMoneyReportText($db, $bot, 'today'), getMoneyStatsKeyboard('today'));
            elseif ($data === 'a_btn_order') { setState($db, $botId, $tgId, '', [], false); editMsg($token, $chatId, $msgId, "🔢 <b>ترتيب الأزرار</b>", getButtonOrderSwapKeyboard($bot, -1)); }
            elseif ($data === 'a_texts') editMsg($token, $chatId, $msgId, "📝 <b>النصوص</b>", getAdminTextsKeyboard($bot));
            elseif ($data === 'a_settings') editMsg($token, $chatId, $msgId, "⚙️ <b>الإعدادات</b>", getAdminSettingsKeyboard($bot));
            elseif (preg_match('/^atxt_([a-z0-9_]+)$/', $data, $m)) { setState($db, $botId, $tgId, 'await_admin_edit_txt', ['field' => $m[1]]); sendMsg($token, $chatId, "✏️ أرسل النص الجديد:"); }
            elseif (preg_match('/^aset_f_([a-z0-9_]+)$/', $data, $m)) { setState($db, $botId, $tgId, 'await_admin_set_num', ['field' => $m[1]]); sendMsg($token, $chatId, "✏️ أرسل الرقم الجديد:"); }
            elseif ($data === 'a_check_cashier') {
                $chkInfo = testCashierConnectionDetailed($bot, $db); saveDB($db);
                $st = $chkInfo['ok'] ? "ناجح ✅ • الرصيد: <b>" . htmlspecialchars((string)($chkInfo['balance'] ?? 'متصل')) . "</b>" : "فاشل ❌ • <code>" . htmlspecialchars((string)($chkInfo['reason'] ?? '')) . "</code>";
                editMsg($token, $chatId, $msgId, "🔌 الكاشيرة: {$st}", ['inline_keyboard' => [[['text' => '🔙 رجوع', 'callback_data' => 'a_home']]]]);
            } elseif ($data === 'a_toggle_bot') { $bot['is_active'] = empty($bot['is_active']) ? 1 : 0; saveDB($db); editMsg($token, $chatId, $msgId, "🛠️ <b>إدارة البوت - {$bot['name']}</b>", getAdminMainKeyboard($bot)); }
            elseif ($data === 'a_broadcast') { setState($db, $botId, $tgId, 'await_tg_bc_input'); sendMsg($token, $chatId, "📢 أرسل نص أو صورة أو فيديو للإذاعة:"); }
            else editMsg($token, $chatId, $msgId, "🛠️ <b>إدارة البوت - {$bot['name']}</b>", getAdminMainKeyboard($bot));
        } elseif (preg_match('/^(approve|reject)_tx_(\d+)$/', $data, $m)) {
            $act = $m[1]; $txId = (int)$m[2];
            foreach ($db['transactions'] as &$tx) {
                if ($tx['id'] == $txId && $tx['status'] === 'pending') {
                    $dec = processTransactionDecision($db, $bot, $tx, $act);
                    editMsg($token, $chatId, $msgId, $cb['message']['text'] . "\n\n<b>" . ($dec['msg'] ?? '') . "</b>");
                    saveDB($db); break;
                }
            }
            unset($tx);
        }
        exit('OK');
    }

    $msg = $update['message'] ?? ($update['edited_message'] ?? ($update['channel_post'] ?? null));
    if (is_array($msg) && isset($msg['chat']['id'])) {
        $chatId = $msg['chat']['id'];
        $tgId = $msg['from']['id'] ?? 0;
        $text = trim($msg['text'] ?? ($msg['caption'] ?? ''));
        $isOtherBot = !empty($msg['from']['is_bot']);
        $fullName = trim(($msg['from']['first_name'] ?? '') . ' ' . ($msg['from']['last_name'] ?? ''));
        if ($fullName === '' && !empty($msg['from']['username'])) $fullName = '@' . $msg['from']['username'];
        if ($fullName === '' && !empty($msg['sender_chat']['title'])) $fullName = $msg['sender_chat']['title'];
        if ($fullName === '') $fullName = $isOtherBot ? 'بوت آخر' : 'مستخدم';

        $cmdClean = strtolower(trim(preg_replace('/@.+$/', '', $text)));
        if ($cmdClean === '/linnk' && $chatId < 0) {
            sendMsg($token, $chatId, formatGroupStatusText($bot, $chatId), getLinkKeyboard($chatId));
            exit('OK');
        }

        // أي رسالة تصل إلى الكروب المربوط (من مستخدم أو من بوت تاني) تقرأ رصيد الكاشيرة وتبعت التقرير
        $siteOpsGroup = getSiteOpsGroupId($bot);
        if ($chatId < 0 && $siteOpsGroup !== '' && (string)(int)$chatId === (string)(int)$siteOpsGroup) {
            sendCashierBalanceReportToGroup($db, $bot, $chatId, $db, $fullName);
            exit('OK');
        }

        if ($tgId > 0) {
            $uKey = "{$botId}_{$tgId}";
            if (!isset($db['users'][$uKey])) {
                $refBy = (strpos($text, '/start ') === 0) ? (int)str_replace('/start ', '', $text) : 0;
                if ($refBy === $tgId) $refBy = 0;
                $db['users'][$uKey] = [
                    'bot_id' => $botId, 'tg_id' => $tgId, 'username' => $msg['from']['username'] ?? '',
                    'full_name' => $fullName, 'balance' => (float)($bot['signup_bonus_amt'] ?? 0), 'debt' => 0,
                    'deposits_count' => 0, 'site_username' => '', 'site_password' => '', 'site_player_id' => '',
                    'referred_by' => $refBy, 'joined_at' => date('Y/n/j')
                ];
                saveDB($db);
                sendGroupAlert($db, $bot, 'group_new_users', "👤 مستخدم جديد: " . htmlspecialchars($fullName) . " (<code>{$tgId}</code>)");
            }
            $user = &$db['users'][$uKey];

            if ($text === '/admin' && $isAdmin($tgId)) { setState($db, $botId, $tgId, '', [], false); sendMsg($token, $chatId, "🛠️ <b>إدارة البوت - {$bot['name']}</b>", getAdminMainKeyboard($bot)); exit('OK'); }
            if (strpos($text, '/start') === 0) {
                setState($db, $botId, $tgId, '', [], false);
                $bal = number_format((float)($user['balance'] ?? 0));
                $wMsg = trim((string)($bot['welcome_msg'] ?? "منور البوت ياملك 👋"));
                sendMsg($token, $chatId, "{$wMsg}\n\n💰 رصيدك: <b>{$bal}</b>", getUserMainKeyboard($bot, $user));
                exit('OK');
            }

            $state = getState($db, $botId, $tgId);
            $step = $state['step'] ?? '';

            if ($step !== '') {
                if ($step === 'await_admin_stats_days' && $isAdmin($tgId)) {
                    $daysNum = (int)preg_replace('/[^\d]/', '', $text);
                    if ($daysNum <= 0) sendMsg($token, $chatId, "❌ أرسل رقماً أكبر من 0:");
                    else { setState($db, $botId, $tgId, '', [], false); sendMsg($token, $chatId, buildMoneyReportText($db, $bot, 'custom_days', $daysNum), getMoneyStatsKeyboard('custom_days', $daysNum)); }
                } elseif ($step === 'await_admin_edit_txt' && $isAdmin($tgId)) {
                    $bot[$state['temp']['field']] = $text; setState($db, $botId, $tgId, '', [], false); saveDB($db);
                    sendMsg($token, $chatId, "✅ تم الحفظ.", getAdminTextsKeyboard($bot));
                } elseif ($step === 'await_admin_set_num' && $isAdmin($tgId)) {
                    $numVal = parseUserAmount($text);
                    if ($numVal === null && $text !== '0') sendMsg($token, $chatId, "❌ أرسل رقماً صحيحاً:");
                    else { $bot[$state['temp']['field']] = ($text === '0') ? 0.0 : $numVal; setState($db, $botId, $tgId, '', [], false); saveDB($db); sendMsg($token, $chatId, "✅ تم الحفظ.", getAdminSettingsKeyboard($bot)); }
                } elseif ($step === 'await_tg_bc_input' && $isAdmin($tgId)) {
                    $mType = 'text'; $mVal = '';
                    if (!empty($msg['photo'])) { $mType = 'photo'; $lastP = end($msg['photo']); $mVal = (string)($lastP['file_id'] ?? ''); }
                    elseif (!empty($msg['video'])) { $mType = 'video'; $mVal = (string)($msg['video']['file_id'] ?? ''); }
                    $uTotal = count(array_filter($db['users'], fn($u) => ($u['bot_id'] ?? 0) == $botId));
                    setState($db, $botId, $tgId, 'await_tg_bc_confirm', ['draft' => ['type' => $mType, 'media' => $mVal, 'text' => $text]], true);
                    sendMsg($token, $chatId, "📢 <b>هل أنت متأكد من إرسال الإذاعة؟</b>\nالمستلمين: <b>{$uTotal}</b>", ['inline_keyboard' => [[['text' => '✅ تأكيد الإرسال', 'callback_data' => 'abc_confirm_yes'], ['text' => '❌ إلغاء', 'callback_data' => 'abc_confirm_no']]]]);
                } elseif ($step === 'await_reg_user') {
                    $cleanUser = preg_replace('/[^a-zA-Z0-9_]/', '', $text);
                    if (strlen($cleanUser) < 1 || strlen($cleanUser) > 20) sendMsg($token, $chatId, "❌ اسم المستخدم بالإنجليزية (1-20):");
                    else { setState($db, $botId, $tgId, 'await_reg_pass', ['username' => $cleanUser . ($bot['user_suffix'] ?? '')], true); sendMsg($token, $chatId, "🔐 أرسل كلمة المرور:"); }
                } elseif ($step === 'await_reg_pass') {
                    if (strlen($text) < 3) sendMsg($token, $chatId, "❌ كلمة المرور قصيرة:");
                    else {
                        $newUsername = $state['temp']['username']; $newPassword = $text;
                        $dom = trim((string)($bot['player_email_domain'] ?? 'player.local')) ?: 'player.local';
                        sendMsg($token, $chatId, "⏳ جاري إنشاء الحساب...");
                        $res = siteBridgeAction($bot, 'register_player', ['login' => $newUsername, 'password' => $newPassword, 'email_domain' => $dom], $db, 'إنشاء حساب موقع', 30);
                        setState($db, $botId, $tgId, '', [], false);
                        if (!empty($res['ok'])) {
                            $user['site_username'] = $newUsername; $user['site_password'] = $newPassword; $user['site_player_id'] = (string)($res['player_id'] ?? '');
                            saveDB($db);
                            sendMsg($token, $chatId, "✅ تم إنشاء الحساب: <code>{$newUsername}</code>", getUserMainKeyboard($bot, $user));
                        } else { saveDB($db); sendMsg($token, $chatId, "❌ تعذر الإنشاء: " . htmlspecialchars((string)($res['error'] ?? '')), getUserMainKeyboard($bot, $user)); }
                    }
                } elseif ($step === 'await_site_in_amt') {
                    $amt = parseUserAmount($text); $minSiteIn = (float)($bot['min_site_deposit'] ?? 0);
                    if ($amt === null || $amt < $minSiteIn) sendMsg($token, $chatId, "⚠️ أرسل مبلغاً صحيحاً (الحد: " . fmtSettingVal($minSiteIn) . ")");
                    else { setState($db, $botId, $tgId, '', [], false); siteDepositFromBot($db, $bot, $user, $botId, $chatId, $tgId, $fullName, $amt); }
                } elseif ($step === 'await_site_out_amt') {
                    $amt = parseUserAmount($text);
                    if ($amt === null) sendMsg($token, $chatId, "⚠️ أرسل مبلغاً صحيحاً");
                    else { setState($db, $botId, $tgId, '', [], false); siteWithdrawToBot($db, $bot, $user, $botId, $chatId, $tgId, $fullName, $amt); }
                } elseif ($step === 'await_transfer_id') {
                    $targetKey = "{$botId}_{$text}";
                    if ($text == $tgId || !isset($db['users'][$targetKey])) sendMsg($token, $chatId, "❌ المستخدم غير موجود.");
                    else { setState($db, $botId, $tgId, 'await_transfer_amt', ['target' => $text], true); sendMsg($token, $chatId, "💵 أرسل المبلغ:"); }
                } elseif ($step === 'await_transfer_amt') {
                    $amt = parseUserAmount($text); $targetId = $state['temp']['target']; $targetKey = "{$botId}_{$targetId}";
                    if ($amt === null || $amt > (float)($user['balance'] ?? 0)) sendMsg($token, $chatId, "❌ رصيدك غير كافٍ.");
                    else {
                        $feePct = (float)($bot['transfer_fee_pct'] ?? 0);
                        $netToTarget = round($amt - ($amt * ($feePct / 100)), 2);
                        $user['balance'] = round((float)($user['balance'] ?? 0) - $amt, 2);
                        $db['users'][$targetKey]['balance'] = round((float)($db['users'][$targetKey]['balance'] ?? 0) + $netToTarget, 2);
                        setState($db, $botId, $tgId, '', [], false); saveDB($db);
                        sendMsg($token, $chatId, "✅ تم إهداء <b>" . fmtSettingVal($netToTarget) . "</b> لـ <code>{$targetId}</code>", getUserMainKeyboard($bot, $user));
                    }
                } elseif ($step === 'await_deposit_ref') {
                    $refClean = trim($text);
                    $pmName = $state['temp']['pm_name'] ?? 'شحن'; $pmRate = $state['temp']['pm_rate'] ?? null;
                    $autoVerify = !empty($state['temp']['auto_verify']) ? 1 : 0; $verifyMode = $state['temp']['verify_mode'] ?? 'manual';
                    $apiWallet = $state['temp']['api_wallet'] ?? ''; $pmAddr = $state['temp']['pm_addr'] ?? ''; $pmMinAmt = (float)($state['temp']['pm_min_amt'] ?? ($bot['min_deposit'] ?? 0));
                    if (isDuplicateTxRef($db, $botId, $refClean)) sendMsg($token, $chatId, "❌ رقم العملية مكرر!");
                    elseif ($autoVerify && $verifyMode !== 'manual' && !empty($bot['auto_approve_syria']) && !empty($bot['api_syria_key'])) {
                        $chk = apiSyriaVerifyTransfer($bot, $refClean, $verifyMode, $apiWallet, $pmAddr);
                        if (!empty($chk['verified']) && (float)$chk['amount'] >= $pmMinAmt) {
                            $amt = (float)$chk['amount'];
                            $bonusPct = empty($user['deposits_count']) ? (float)($bot['first_deposit_bonus_pct'] ?? 0) : (($pmRate !== null && $pmRate !== '') ? (float)$pmRate : (float)($bot['deposit_bonus_pct'] ?? 0));
                            $net = round($amt + ($amt * ($bonusPct / 100)), 2);
                            $txId = $db['next_tx_id']++; $db['deposit_refs'][] = "{$botId}_" . strtolower($refClean);
                            $user['balance'] = round((float)($user['balance'] ?? 0) + $net, 2); $user['deposits_count'] = ($user['deposits_count'] ?? 0) + 1;
                            $db['transactions'][] = ['id' => $txId, 'bot_id' => $botId, 'tg_id' => $tgId, 'user_name' => $fullName, 'type' => 'deposit', 'method_name' => $pmName, 'amount' => $amt, 'net_amount' => $net, 'ref_number' => $refClean, 'status' => 'approved', 'date' => date('Y-m-d H:i')];
                            setState($db, $botId, $tgId, '', [], false); saveDB($db);
                            sendMsg($token, $chatId, "✅ تم قبول الحوالة (#{$txId}) • المضاف: <b>" . number_format($net) . "</b>", getUserMainKeyboard($bot, $user));
                        } else {
                            setState($db, $botId, $tgId, '', [], false);
                            sendMsg($token, $chatId, "❌ تعذر التحقق التلقائي.", getUserMainKeyboard($bot, $user));
                        }
                    } else {
                        setState($db, $botId, $tgId, 'await_deposit_amt', ['ref' => $refClean, 'pm_name' => $pmName, 'pm_rate' => $pmRate, 'pm_min_amt' => $pmMinAmt], true);
                        sendMsg($token, $chatId, "💵 أرسل المبلغ:");
                    }
                } elseif ($step === 'await_deposit_amt') {
                    $amt = parseUserAmount($text); $pmMinAmt = (float)($state['temp']['pm_min_amt'] ?? ($bot['min_deposit'] ?? 0));
                    if ($amt === null || $amt < $pmMinAmt) sendMsg($token, $chatId, "❌ المبلغ أقل من الحد الأدنى.");
                    else {
                        $ref = $state['temp']['ref']; $pmName = $state['temp']['pm_name'] ?? 'شحن'; $pmRate = $state['temp']['pm_rate'] ?? null;
                        $bonusPct = empty($user['deposits_count']) ? (float)($bot['first_deposit_bonus_pct'] ?? 0) : (($pmRate !== null && $pmRate !== '') ? (float)$pmRate : (float)($bot['deposit_bonus_pct'] ?? 0));
                        $net = round($amt + ($amt * ($bonusPct / 100)), 2); $txId = $db['next_tx_id']++;
                        $db['deposit_refs'][] = "{$botId}_" . strtolower($ref);
                        $db['transactions'][] = ['id' => $txId, 'bot_id' => $botId, 'tg_id' => $tgId, 'user_name' => $fullName, 'type' => 'deposit', 'method_name' => $pmName, 'amount' => $amt, 'net_amount' => $net, 'ref_number' => $ref, 'status' => 'pending', 'date' => date('Y-m-d H:i')];
                        setState($db, $botId, $tgId, '', [], false); saveDB($db);
                        sendMsg($token, $chatId, "⏳ تم تسجيل الإيداع <b>#{$txId}</b> للمراجعة.", getUserMainKeyboard($bot, $user));
                        sendGroupAlert($db, $bot, 'group_shamcash', "📥 إيداع #{$txId}\n👤 {$fullName} (<code>{$tgId}</code>)\n💰 <b>" . number_format($amt) . "</b>\n🧾 <code>{$ref}</code>", ['inline_keyboard' => [[['text' => '✅ قبول', 'callback_data' => "approve_tx_{$txId}"], ['text' => '❌ رفض', 'callback_data' => "reject_tx_{$txId}"]]]]);
                    }
                } elseif ($step === 'await_withdraw_amount') {
                    $amt = parseUserAmount($text); $minWit = (float)($bot['min_withdraw'] ?? 0);
                    if ($amt === null || $amt < $minWit || $amt > (float)($user['balance'] ?? 0)) sendMsg($token, $chatId, "❌ رصيدك غير كافٍ أو أقل من الحد الأدنى.");
                    else { setState($db, $botId, $tgId, 'await_withdraw_wallet', ['amt' => $amt], true); sendMsg($token, $chatId, "💳 أرسل رقم المحفظة:"); }
                } elseif ($step === 'await_withdraw_wallet') {
                    $amt = (float)$state['temp']['amt']; $feePct = (float)($bot['withdraw_fee_pct'] ?? 0);
                    $net = round($amt - ($amt * ($feePct / 100)), 2); $txId = $db['next_tx_id']++;
                    $user['balance'] = round((float)($user['balance'] ?? 0) - $amt, 2);
                    $db['transactions'][] = ['id' => $txId, 'bot_id' => $botId, 'tg_id' => $tgId, 'user_name' => $fullName, 'type' => 'withdraw', 'amount' => $amt, 'net_amount' => $net, 'wallet' => $text, 'status' => 'pending', 'date' => date('Y-m-d H:i')];
                    setState($db, $botId, $tgId, '', [], false); saveDB($db);
                    sendMsg($token, $chatId, "🧾 تم تسجيل السحب <b>#{$txId}</b> • الصافي: <b>" . number_format($net) . "</b>", getUserMainKeyboard($bot, $user));
                    sendGroupAlert($db, $bot, 'group_withdraws', "📤 سحب #{$txId}\n👤 {$fullName} (<code>{$tgId}</code>)\n💰 <b>" . number_format($net) . "</b>\n💳 <code>{$text}</code>", ['inline_keyboard' => [[['text' => '✅ تم التحويل', 'callback_data' => "approve_tx_{$txId}"], ['text' => '❌ رفض وإرجاع', 'callback_data' => "reject_tx_{$txId}"]]]]);
                } elseif ($step === 'await_gift_code') {
                    $ok = false;
                    foreach ($db['gift_codes'] as &$g) {
                        if ($g['bot_id'] == $botId && strcasecmp($g['code'], $text) === 0 && $g['used_count'] < $g['max_uses']) { $g['used_count']++; $user['balance'] += $g['amount']; $ok = $g['amount']; break; }
                    }
                    unset($g);
                    setState($db, $botId, $tgId, '', [], false); saveDB($db);
                    sendMsg($token, $chatId, $ok ? "🎉 تمت إضافة <b>" . number_format($ok) . "</b>!" : "❌ الكود غير صالح.", getUserMainKeyboard($bot, $user));
                } elseif ($step === 'await_support') {
                    setState($db, $botId, $tgId, '', [], false);
                    sendGroupAlert($db, $bot, 'group_support', "💬 دعم من {$fullName} (<code>{$tgId}</code>):\n{$text}");
                    sendMsg($token, $chatId, "✅ تم إرسال رسالتك.", getUserMainKeyboard($bot, $user));
                }
            }
        }
    }
    exit('OK');
}

// =========================================================================
// 5. مصادقة اللوحة الخارجية + النماذج الكاملة (POST)
// =========================================================================
$expectedToken = hash_hmac('sha256', ADMIN_EMAIL . '|' . ADMIN_PASS, AUTH_SECRET);
if (isset($_GET['logout'])) { setcookie('admin_auth', '', time() - 3600, '/', '', true, true); header("Location: " . BASE_URL); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    if ($_POST['email'] === ADMIN_EMAIL && $_POST['password'] === ADMIN_PASS) {
        setcookie('admin_auth', $expectedToken, time() + 86400 * 7, '/', '', true, true);
        header("Location: " . BASE_URL); exit;
    }
    $loginError = "بيانات الدخول غير صحيحة!";
}
$isMainLogged = isset($_COOKIE['admin_auth']) && hash_equals($expectedToken, $_COOKIE['admin_auth']);
$subBotId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$subTokenParam = trim((string)($_GET['sub_key'] ?? ''));
$isSubBotLogged = false;
if ($subBotId > 0 && $subTokenParam !== '') {
    $checkSubBot = getBotById($db, $subBotId);
    if ($checkSubBot && hash_equals((string)($checkSubBot['sub_panel_token'] ?? ''), $subTokenParam)) $isSubBotLogged = true;
}
$isLogged = $isMainLogged || $isSubBotLogged;

$flash = ''; $cashierCheckResult = null; $showAccountsQrModal = false; $syriaAccountsData = [];
$pendingBroadcastConfirm = null;

if ($isLogged && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($isMainLogged && isset($_POST['clear_error_logs'])) { $db['error_logs'] = []; saveDB($db); $flash = "🧹 تم مسح سجل الأخطاء"; }
    if ($isMainLogged && isset($_POST['create_bot'])) {
        $id = $db['next_bot_id']++; $tk = trim($_POST['token']); $bName = trim($_POST['name']);
        $copySourceId = (int)($_POST['copy_from_bot_id'] ?? 0);
        $me = tgReq($tk, 'getMe'); $bUser = $me['result']['username'] ?? '';
        $srcBot = $copySourceId > 0 ? getBotById($db, $copySourceId) : null;
        $db['bots'][] = $srcBot ? applyCopiedBotSettings($srcBot, $id, $bName, $tk, $bUser) : getDefaultBotConfig($id, $bName, $tk, $bUser);
        saveDB($db);
        tgReq($tk, 'setWebhook', ['url' => BASE_URL . "?webhook=1&bot_id={$id}"]);
        header("Location: ?page=bot&id={$id}"); exit;
    }
    if (isset($_POST['web_tx_action']) && isset($_POST['tx_id'])) {
        $txId = (int)$_POST['tx_id']; $act = $_POST['web_tx_action'];
        foreach ($db['transactions'] as &$tx) {
            if ($tx['id'] == $txId && $tx['status'] === 'pending') {
                if ($isSubBotLogged && (int)($tx['bot_id'] ?? 0) !== $subBotId) continue;
                $b = getBotById($db, $tx['bot_id']);
                if ($b) { $dec = processTransactionDecision($db, $b, $tx, $act); $flash = $dec['msg'] ?? ''; }
                saveDB($db); break;
            }
        }
        unset($tx);
    }
    if (isset($_POST['bot_id'])) {
        $targetBotId = (int)$_POST['bot_id'];
        if ($isSubBotLogged && $targetBotId !== $subBotId) $targetBotId = 0;
        $botIndex = null;
        foreach ($db['bots'] as $idxB => $itemB) {
            if ((int)($itemB['id'] ?? 0) === $targetBotId) { $botIndex = $idxB; normalizeBot($db['bots'][$idxB]); break; }
        }
        if ($botIndex !== null) {
            $b = &$db['bots'][$botIndex];

            if (isset($_POST['move_btn_up']) || isset($_POST['move_btn_down'])) {
                $mIdx = isset($_POST['move_btn_up']) ? (int)$_POST['move_btn_up'] : (int)$_POST['move_btn_down'];
                $dir = isset($_POST['move_btn_up']) ? -1 : 1;
                $tIdx = $mIdx + $dir;
                if (isset($b['user_buttons'][$mIdx]) && isset($b['user_buttons'][$tIdx])) {
                    $tmp = $b['user_buttons'][$mIdx];
                    $b['user_buttons'][$mIdx] = $b['user_buttons'][$tIdx];
                    $b['user_buttons'][$tIdx] = $tmp;
                    foreach ($b['user_buttons'] as $pI => &$ubP) $ubP['line_pos'] = $pI + 1;
                    unset($ubP);
                    saveDB($db);
                    $flash = "✅ تم تحريك الزر " . ($dir < 0 ? "للأعلى ⬆️" : "للأسفل ⬇️");
                }
            } elseif (isset($_POST['add_custom_btn_panel']) && $isMainLogged) {
                $cLbl = trim((string)($_POST['new_cust_label'] ?? ''));
                $cRep = trim((string)($_POST['new_cust_reply'] ?? ''));
                if ($cLbl !== '') {
                    $b['custom_buttons'][] = ['label' => $cLbl, 'reply' => $cRep];
                    saveDB($db);
                    $flash = "➕ تم إضافة الزر المخصص <b>" . htmlspecialchars($cLbl) . "</b>";
                }
            } elseif (isset($_POST['del_custom_btn_panel']) && $isMainLogged) {
                $dIdx = (int)$_POST['del_custom_btn_panel'];
                if (isset($b['custom_buttons'][$dIdx])) {
                    array_splice($b['custom_buttons'], $dIdx, 1);
                    saveDB($db);
                    $flash = "🗑️ تم حذف الزر المخصص";
                }
            } elseif ($isMainLogged && isset($_POST['check_cashier_status'])) {
                $cashierCheckResult = testCashierConnectionDetailed($b, $db); $cashierCheckResult['bot_name'] = $b['name']; saveDB($db);
            } elseif ($isMainLogged && isset($_POST['save_cashier'])) {
                $b['cashier_url'] = $_POST['cashier_url']; $b['cashier_user'] = $_POST['cashier_user'];
                if (!empty($_POST['cashier_pass'])) $b['cashier_pass'] = $_POST['cashier_pass'];
                $b['parent_id'] = $_POST['parent_id']; $b['currency'] = $_POST['currency'];
                $b['user_suffix'] = $_POST['user_suffix']; $b['proxy_url'] = $_POST['proxy_url'];
                saveDB($db); $flash = "✅ تم حفظ الكاشيرة";
            } elseif (isset($_POST['save_full_settings'])) {
                $b['notify_user_decisions'] = !empty($_POST['notify_user_decisions']) ? 1 : 0;
                $b['require_receipt_photo'] = !empty($_POST['require_receipt_photo']) ? 1 : 0;
                $b['auto_ref_payout'] = !empty($_POST['auto_ref_payout']) ? 1 : 0;
                $b['daily_report_enabled'] = !empty($_POST['daily_report_enabled']) ? 1 : 0;
                $b['dev_btn_enabled'] = !empty($_POST['dev_btn_enabled']) ? 1 : 0;
                $b['dev_btn_name'] = trim($_POST['dev_btn_name'] ?? 'مبرمج بوتات');
                $b['dev_contact'] = trim($_POST['dev_contact'] ?? '');
                $b['wheel_enabled'] = !empty($_POST['wheel_enabled']) ? 1 : 0;
                $b['wheel_min_deposit'] = (float)($_POST['wheel_min_deposit'] ?? 1000);
                $b['wheel_daily_limit'] = max(1, (int)($_POST['wheel_daily_limit'] ?? 1));
                $b['min_deposit'] = (float)($_POST['min_deposit'] ?? 0);
                $b['min_withdraw'] = (float)($_POST['min_withdraw'] ?? 200);
                $b['min_site_deposit'] = (float)($_POST['min_site_deposit'] ?? 200);
                $b['site_withdraw_wait_min'] = (float)($_POST['site_withdraw_wait_min'] ?? 30);
                $b['site_withdraw_fee_pct'] = (float)($_POST['site_withdraw_fee_pct'] ?? 0);
                $b['site_transfer_rate'] = (float)($_POST['site_transfer_rate'] ?? 1);
                $b['withdraw_fee_pct'] = (float)($_POST['withdraw_fee_pct'] ?? 10);
                $b['deposit_bonus_pct'] = (float)($_POST['deposit_bonus_pct'] ?? 15);
                $b['first_deposit_bonus_pct'] = (float)($_POST['first_deposit_bonus_pct'] ?? 25);
                $b['usd_rate'] = (float)($_POST['usd_rate'] ?? 150);
                $b['max_debt'] = max(0, (float)($_POST['max_debt'] ?? 10000));
                $b['debt_weekly_loss_min'] = max(0, (float)($_POST['debt_weekly_loss_min'] ?? 3000));
                $b['cashback_days'] = max(1, (int)($_POST['cashback_days'] ?? 1));
                $b['cashback_pct'] = (float)($_POST['cashback_pct'] ?? 5);
                $b['site_url'] = trim($_POST['site_url'] ?? 'https://www.ichancy300.com');
                $b['welcome_msg'] = trim($_POST['welcome_msg'] ?? '');
                $b['offers_text'] = trim($_POST['offers_text'] ?? '');
                $b['referrals_text'] = trim($_POST['referrals_text'] ?? '');
                $b['terms_text'] = trim($_POST['terms_text'] ?? '');
                $b['maintenance_msg'] = trim($_POST['maintenance_msg'] ?? '');

                $btnLabels = $_POST['ub_label'] ?? [];
                $btnRows = $_POST['ub_row'] ?? [];
                $btnLinePos = $_POST['ub_line_pos'] ?? [];
                $btnEnabled = $_POST['ub_enabled'] ?? [];
                foreach ($b['user_buttons'] as $uIdx => &$ubItem) {
                    if (isset($btnLabels[$uIdx])) $ubItem['label'] = trim((string)$btnLabels[$uIdx]);
                    if (isset($btnRows[$uIdx]) && in_array((int)$btnRows[$uIdx], [1, 2, 3], true)) $ubItem['row'] = (int)$btnRows[$uIdx];
                    if (isset($btnLinePos[$uIdx])) $ubItem['line_pos'] = max(1, (int)$btnLinePos[$uIdx]);
                    if ($isMainLogged) $ubItem['enabled'] = !empty($btnEnabled[$uIdx]) ? 1 : 0;
                }
                unset($ubItem);

                saveDB($db); $flash = "✅ تم حفظ الإعدادات بنجاح";
            } elseif ($isMainLogged && isset($_POST['save_api_key'])) {
                if (!empty($_POST['api_syria_key'])) $b['api_syria_key'] = trim($_POST['api_syria_key']);
                $b['auto_approve_syria'] = !empty($_POST['auto_approve_syria']) ? 1 : 0;
                saveDB($db); $flash = "✅ تم حفظ مفتاح API SYRIA";
            } elseif ($isMainLogged && isset($_POST['show_accounts_qr'])) {
                if (!empty($_POST['api_syria_key'])) $b['api_syria_key'] = trim($_POST['api_syria_key']);
                $accRes = apiSyriaRequest($b, 'GET', ['resource' => 'accounts', 'action' => 'list']);
                if (!empty($accRes['ok'])) { $syriaAccountsData = $accRes['data']; $showAccountsQrModal = true; saveDB($db); }
                else $flash = "❌ تعذر جلب الحسابات: " . htmlspecialchars($accRes['error'] ?? '');
            } elseif ($isMainLogged && isset($_POST['add_method_card'])) {
                $name = trim($_POST['pm_name'] ?? ''); $addr = trim($_POST['pm_address'] ?? '');
                if ($name !== '') {
                    $qrImg = trim($_POST['pm_qr_image'] ?? '') ?: ($addr !== '' ? buildQrImageUrl($addr) : '');
                    $b['payment_methods'][] = [
                        'name' => $name, 'address' => $addr, 'type' => $_POST['pm_type'] ?? 'deposit',
                        'rate_pct' => (isset($_POST['pm_rate']) && $_POST['pm_rate'] !== '') ? (float)$_POST['pm_rate'] : null,
                        'min_amt' => (float)($_POST['pm_min_amt'] ?? 0),
                        'auto_verify' => !empty($_POST['pm_auto_verify']) ? 1 : 0,
                        'verify_mode' => $_POST['pm_verify_mode'] ?? 'shamcash',
                        'api_wallet' => trim($_POST['pm_api_wallet'] ?? $addr),
                        'qr_image' => $qrImg,
                        'instructions' => trim($_POST['pm_instructions'] ?? 'ادخل رقم العملية فقط.'), 'active' => 1
                    ];
                    saveDB($db); $flash = "✅ تم إضافة الطريقة";
                }
            } elseif ($isMainLogged && isset($_POST['update_method_card']) && isset($_POST['pm_idx'])) {
                $idx = (int)$_POST['pm_idx'];
                if (isset($b['payment_methods'][$idx])) {
                    $curPm = &$b['payment_methods'][$idx];
                    $curPm['name'] = trim($_POST['pm_name'] ?? $curPm['name']);
                    $curPm['address'] = trim($_POST['pm_address'] ?? $curPm['address']);
                    $curPm['type'] = $_POST['pm_type'] ?? 'deposit';
                    $curPm['rate_pct'] = (isset($_POST['pm_rate']) && $_POST['pm_rate'] !== '') ? (float)$_POST['pm_rate'] : null;
                    $curPm['min_amt'] = (float)($_POST['pm_min_amt'] ?? 0);
                    $curPm['auto_verify'] = !empty($_POST['pm_auto_verify']) ? 1 : 0;
                    $curPm['verify_mode'] = $_POST['pm_verify_mode'] ?? 'shamcash';
                    $curPm['api_wallet'] = trim($_POST['pm_api_wallet'] ?? $curPm['address']);
                    $newQr = trim($_POST['pm_qr_image'] ?? '');
                    if ($newQr !== '') $curPm['qr_image'] = $newQr;
                    elseif (empty($curPm['qr_image']) && $curPm['address'] !== '') $curPm['qr_image'] = buildQrImageUrl($curPm['address']);
                    $curPm['instructions'] = trim($_POST['pm_instructions'] ?? '');
                    $curPm['active'] = !empty($_POST['pm_active']) ? 1 : 0;
                    unset($curPm);
                    saveDB($db); $flash = "✅ تم حفظ التعديلات";
                }
            } elseif ($isMainLogged && isset($_POST['delete_pm']) && isset($_POST['pm_idx'])) {
                $idx = (int)$_POST['pm_idx'];
                if (isset($b['payment_methods'][$idx])) { array_splice($b['payment_methods'], $idx, 1); saveDB($db); $flash = "🗑️ تم حذف الطريقة"; }
            } elseif (isset($_POST['clear_user_site']) && !empty($_POST['u_key'])) {
                $uk = $_POST['u_key'];
                if (isset($db['users'][$uk]) && (int)($db['users'][$uk]['bot_id'] ?? 0) == $b['id']) {
                    $db['users'][$uk]['site_username'] = ''; $db['users'][$uk]['site_password'] = ''; $db['users'][$uk]['site_player_id'] = '';
                    saveDB($db); $flash = "✅ تم حذف حساب الموقع";
                }
            } elseif (isset($_POST['save_groups'])) {
                foreach (getGroupSlots() as $info) $b[$info['field']] = trim($_POST[$info['field']] ?? '');
                $b['group_deposits'] = $b['group_shamcash'];
                saveDB($db); $flash = "✅ تم حفظ الكروبات";
            } elseif (isset($_POST['add_admin']) && !empty($_POST['admin_id'])) {
                $b['admins'][] = trim($_POST['admin_id']); $b['admins'] = array_values(array_unique($b['admins']));
                saveDB($db); $flash = "✅ تم إضافة المشرف";
            } elseif (isset($_POST['delete_admin']) && isset($_POST['admin_id'])) {
                $delId = trim((string)$_POST['admin_id']);
                $b['admins'] = array_values(array_filter($b['admins'] ?? [], fn($a) => (string)$a !== $delId));
                saveDB($db); $flash = "🗑️ تم حذف المشرف";
            } elseif (isset($_POST['update_user_bal']) && !empty($_POST['u_key'])) {
                $uk = $_POST['u_key'];
                if (isset($db['users'][$uk]) && (int)($db['users'][$uk]['bot_id'] ?? 0) == $b['id']) {
                    $db['users'][$uk]['balance'] = (float)$_POST['new_bal']; saveDB($db); $flash = "✅ تم تحديث الرصيد";
                }
            } elseif (isset($_POST['prepare_broadcast'])) {
                $bcType = in_array($_POST['bc_type'] ?? 'text', ['text', 'photo', 'video'], true) ? $_POST['bc_type'] : 'text';
                $bcText = trim((string)($_POST['bc_text'] ?? ''));
                $bcMedia = trim((string)($_POST['bc_media_url'] ?? ''));
                $tempPath = '';
                if (!empty($_FILES['bc_media_file']['tmp_name']) && is_uploaded_file($_FILES['bc_media_file']['tmp_name'])) {
                    $ext = strtolower(pathinfo($_FILES['bc_media_file']['name'] ?? 'file', PATHINFO_EXTENSION)) ?: ($bcType === 'video' ? 'mp4' : 'jpg');
                    $tempPath = sys_get_temp_dir() . "/bc_up_" . bin2hex(random_bytes(6)) . ".{$ext}";
                    move_uploaded_file($_FILES['bc_media_file']['tmp_name'], $tempPath);
                    $bcMedia = $tempPath;
                }
                $uTotal = count(array_filter($db['users'], fn($u) => ($u['bot_id'] ?? 0) == $b['id']));
                $pendingBroadcastConfirm = ['bot_id' => $b['id'], 'type' => $bcType, 'text' => $bcText, 'media' => $bcMedia, 'temp_file' => $tempPath, 'recipients' => $uTotal];
            } elseif (isset($_POST['confirm_send_broadcast'])) {
                $c = executeBroadcastJob($db, $b, ['type' => $_POST['bc_type'] ?? 'text', 'text' => $_POST['bc_text'] ?? '', 'media' => $_POST['bc_media'] ?? '', 'temp_file' => $_POST['bc_temp_file'] ?? '']);
                $flash = "📢 تم الإرسال إلى <b>{$c}</b> مستخدم";
            } elseif (isset($_POST['cancel_broadcast'])) {
                $tFile = trim((string)($_POST['bc_temp_file'] ?? ''));
                if ($tFile !== '' && file_exists($tFile)) @unlink($tFile);
                $flash = "❌ تم إلغاء الإذاعة";
            } elseif ($isMainLogged && isset($_POST['toggle_bot'])) {
                $b['is_active'] = empty($b['is_active']) ? 1 : 0; saveDB($db); $flash = "✅ تم تحديث الحالة";
            } elseif (isset($_POST['add_gift'])) {
                $db['gift_codes'][] = ['id' => $db['next_gift_id']++, 'bot_id' => $b['id'], 'code' => strtoupper(trim($_POST['code'])), 'amount' => (float)$_POST['amount'], 'max_uses' => (int)$_POST['max_uses'], 'used_count' => 0];
                saveDB($db); $flash = "🎁 تم إنشاء الكود";
            }
            unset($b);
        }
    }
}

$page = $_GET['page'] ?? ($isSubBotLogged ? 'bot' : 'bots');
if ($isSubBotLogged) { $page = 'bot'; $_GET['id'] = $subBotId; }
$botTab = $_GET['tab'] ?? 'overview';
$subQuerySuffix = ($isSubBotLogged && $subTokenParam !== '') ? "&sub_key=" . urlencode($subTokenParam) : '';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مركز البوتات</title>
    <style>
        :root { --bg:#090d16; --card:#111827; --border:#1f2937; --green:#10b981; --green-bg:rgba(16,185,129,0.12); --red:#ef4444; --text:#f3f4f6; --muted:#9ca3af; }
        * { box-sizing:border-box; font-family:'Segoe UI',Tahoma,sans-serif; }
        body { margin:0; background:var(--bg); color:var(--text); padding-bottom:36px; }
        .topbar { background:#0b111d; border-bottom:1px solid var(--border); padding:10px 14px; display:flex; align-items:center; justify-content:space-between; gap:10px; position:sticky; top:0; z-index:50; }
        .brand { display:flex; align-items:center; gap:8px; font-weight:800; font-size:15px; color:#fff; text-decoration:none; }
        .brand-icon { background:var(--green-bg); color:var(--green); padding:5px 8px; border-radius:9px; border:1px solid rgba(16,185,129,0.3); }
        .nav-links { display:flex; gap:5px; overflow-x:auto; }
        .nav-links a { color:var(--muted); text-decoration:none; font-size:12.5px; padding:6px 10px; border-radius:8px; white-space:nowrap; }
        .nav-links a.active, .nav-links a:hover { background:#1f2937; color:#fff; }
        .wrap { max-width:960px; margin:16px auto; padding:0 12px; }
        .card { background:var(--card); border:1px solid var(--border); border-radius:12px; padding:16px; margin-bottom:12px; }
        .badge { display:inline-flex; align-items:center; gap:4px; padding:3px 9px; border-radius:20px; font-size:12px; font-weight:600; }
        .badge-on { background:var(--green-bg); color:var(--green); border:1px solid rgba(16,185,129,0.25); }
        .badge-off { background:rgba(239,68,68,0.12); color:var(--red); border:1px solid rgba(239,68,68,0.25); }
        .tabs { display:flex; gap:6px; overflow-x:auto; border-bottom:1px solid var(--border); padding-bottom:8px; margin-bottom:14px; }
        .tabs a { color:var(--muted); text-decoration:none; font-size:12.5px; padding:6px 11px; border-radius:8px; white-space:nowrap; }
        .tabs a.active { color:var(--green); background:var(--green-bg); font-weight:700; }
        label { display:block; font-size:12.5px; color:var(--muted); margin-bottom:4px; }
        input, textarea, select { width:100%; background:#090d16; border:1px solid #374151; color:#fff; padding:9px 11px; border-radius:9px; margin-bottom:10px; font-size:13.5px; }
        input[type="checkbox"] { width:auto; margin:0 0 0 6px; }
        input[type="color"] { width:40px; height:34px; padding:2px; margin:0; border-radius:7px; }
        .btn { background:var(--green); color:#042f2e; border:none; padding:9px 16px; border-radius:9px; font-weight:700; cursor:pointer; font-size:13.5px; }
        .btn-sm { padding:5px 9px; font-size:12px; border-radius:7px; }
        .btn-dark { background:#1f2937; color:#e5e7eb; border:1px solid #374151; }
        .btn-red { background:rgba(239,68,68,0.15); color:var(--red); border:1px solid rgba(239,68,68,0.3); }
        .grid2 { display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:10px; }
        table { width:100%; border-collapse:collapse; font-size:12.5px; }
        th, td { padding:8px 6px; border-bottom:1px solid var(--border); text-align:right; }
        th { color:var(--muted); font-weight:600; }
        .alert { background:var(--green-bg); border:1px solid var(--green); color:var(--green); padding:10px 12px; border-radius:9px; margin-bottom:12px; font-size:13.5px; }
        .alert-err { background:rgba(239,68,68,0.12); border:1px solid var(--red); color:#fca5a5; padding:10px 12px; border-radius:9px; margin-bottom:12px; font-size:13.5px; }
        .stat-val { font-size:22px; font-weight:800; color:#fff; margin-top:4px; }
        .hint-box { background:#090d16; border:1px solid #1f2937; border-radius:9px; padding:10px 12px; font-size:12px; color:var(--muted); line-height:1.6; margin-bottom:12px; }
        .chk-row { display:flex; align-items:center; margin-bottom:8px; font-size:13px; color:#e5e7eb; }
        .sub-box { background:#090d16; border:1px solid #1f2937; border-radius:10px; padding:12px; margin-bottom:12px; }
        .method-card { background:#0b111d; border:1px solid #1f2937; border-radius:12px; padding:14px; margin-bottom:12px; }
        .qr-preview-box { display:flex; align-items:center; gap:10px; background:#090d16; border:1px solid #1f2937; border-radius:9px; padding:8px; margin-bottom:10px; }
        .qr-preview-box img { width:64px; height:64px; border-radius:7px; background:#fff; padding:3px; }
        .wheel-slot-row { display:flex; align-items:center; gap:6px; background:#0b111d; border:1px solid #1f2937; border-radius:9px; padding:7px; margin-bottom:7px; flex-wrap:wrap; }
        .btn-order-row { display:flex; align-items:center; justify-content:space-between; gap:6px; background:#090d16; border:1px solid #1f2937; border-radius:9px; padding:7px 9px; margin-bottom:7px; flex-wrap:wrap; }
        .sticky-save { position:sticky; bottom:10px; z-index:40; }
    </style>
    <script>
        function pickQrForFile(inputEl, targetInputId) {
            const file = inputEl.files && inputEl.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = function(e) {
                const inp = document.getElementById(targetInputId);
                if (inp) inp.value = e.target.result;
            };
            reader.readAsDataURL(file);
        }
    </script>
</head>
<body>

<?php if (!$isLogged): ?>
    <div style="max-width:360px; margin:80px auto; padding:0 14px;">
        <div class="card">
            <h2 style="text-align:center; margin-top:0;">🤖 مركز البوتات</h2>
            <?php if (!empty($loginError)) echo "<p style='color:var(--red); text-align:center;'>$loginError</p>"; ?>
            <form method="POST">
                <label>البريد الإلكتروني</label><input type="email" name="email" required placeholder="admin@example.com">
                <label>كلمة المرور</label><input type="password" name="password" required>
                <button name="login" class="btn" style="width:100%;">تسجيل الدخول</button>
            </form>
        </div>
    </div>
<?php else: ?>
    <div class="topbar">
        <a href="<?= $isSubBotLogged ? ("?page=bot&id={$subBotId}{$subQuerySuffix}") : "?page=bots" ?>" class="brand"><span class="brand-icon">🤖</span> <?= $isSubBotLogged ? "لوحة البوت" : "مركز البوتات" ?></a>
        <div class="nav-links">
            <?php if ($isMainLogged): ?>
                <a href="?page=bots" class="<?= $page=='bots'||$page=='bot'?'active':'' ?>">البوتات</a>
                <a href="?page=requests" class="<?= $page=='requests'?'active':'' ?>">الطلبات</a>
                <a href="?page=keys" class="<?= $page=='keys'?'active':'' ?>">المفاتيح</a>
                <a href="?page=speed" class="<?= $page=='speed'?'active':'' ?>">السرعة</a>
                <a href="?logout=1" style="color:var(--red);">خروج</a>
            <?php else: ?>
                <a href="?page=bot&id=<?= $subBotId ?><?= $subQuerySuffix ?>&tab=overview" class="active">إدارة البوت</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="wrap">
        <?php if ($flash) echo "<div class='alert'>{$flash}</div>"; ?>

        <?php if (is_array($cashierCheckResult)): ?>
            <div class="<?= !empty($cashierCheckResult['ok']) ? 'alert' : 'alert-err' ?>">
                <b>🔌 <?= htmlspecialchars((string)($cashierCheckResult['bot_name'] ?? '')) ?>:</b> <?= htmlspecialchars((string)($cashierCheckResult['status_label'] ?? '')) ?>
                <?= !empty($cashierCheckResult['ok']) ? (" • الرصيد: <code>" . htmlspecialchars((string)($cashierCheckResult['balance'] ?? '')) . "</code> (" . (int)($cashierCheckResult['ms'] ?? 0) . " ms)") : (" • <code>" . htmlspecialchars((string)($cashierCheckResult['reason'] ?? '')) . "</code>") ?>
            </div>
        <?php endif; ?>

        <?php if ($page === 'bots' && $isMainLogged): ?>
            <div class="card">
                <h3 style="margin-top:0;">➕ إضافة بوت جديد</h3>
                <form method="POST" class="grid2">
                    <div><label>اسم البوت</label><input name="name" required placeholder="بوت - إيشانسي"></div>
                    <div><label>توكن البوت</label><input name="token" required placeholder="123456:ABC..."></div>
                    <div>
                        <label>نسخ إعدادات بوت قديم</label>
                        <select name="copy_from_bot_id">
                            <option value="0">بدون نسخ</option>
                            <?php foreach ($db['bots'] as $srcB): ?><option value="<?= (int)$srcB['id'] ?>"><?= htmlspecialchars($srcB['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div style="align-self:end;"><button name="create_bot" class="btn" style="width:100%;">إضافة وربط</button></div>
                </form>
            </div>

            <?php foreach ($db['bots'] as $b):
                $uCount = count(array_filter($db['users'], fn($u) => $u['bot_id'] == $b['id']));
                $pCount = count(array_filter($db['transactions'], fn($t) => $t['bot_id'] == $b['id'] && $t['status'] == 'pending'));
            ?>
                <div class="card">
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
                        <a href="?page=bot&id=<?= $b['id'] ?>" style="text-decoration:none; color:inherit; flex:1;">
                            <div style="font-weight:700; font-size:15.5px;"><?= htmlspecialchars($b['name']) ?></div>
                            <div style="color:var(--muted); font-size:12.5px;">@<?= htmlspecialchars($b['username'] ?: 'bot') ?> • 👥 <?= $uCount ?> • ⏳ <?= $pCount ?></div>
                        </a>
                        <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                            <span class="badge <?= !empty($b['is_active']) ? 'badge-on' : 'badge-off' ?>"><?= !empty($b['is_active']) ? '● شغال' : '● متوقف' ?></span>
                            <form method="POST" style="margin:0;"><input type="hidden" name="bot_id" value="<?= $b['id'] ?>"><button name="check_cashier_status" value="1" class="btn btn-dark btn-sm">🔌 فحص</button></form>
                            <a href="?page=bot&id=<?= $b['id'] ?>" class="btn btn-sm">إدارة</a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>

        <?php elseif ($page === 'bot' && isset($_GET['id'])):
            $b = getBotById($db, (int)$_GET['id']);
            if (!$b) { echo "<div class='card'>البوت غير موجود</div>"; } else {
                $subPanelUrl = BASE_URL . "?page=bot&id=" . $b['id'] . "&sub_key=" . urlencode($b['sub_panel_token']);
        ?>
            <?php if ($isMainLogged): ?><div style="margin-bottom:8px;"><a href="?page=bots" style="color:var(--muted); text-decoration:none; font-size:12.5px;">→ كل البوتات</a></div><?php endif; ?>
            <div class="card">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                    <div>
                        <h2 style="margin:0; font-size:19px;"><?= htmlspecialchars($b['name']) ?> <span class="badge <?= $b['is_active']?'badge-on':'badge-off' ?>"><?= $b['is_active']?'● فعال':'● متوقف' ?></span></h2>
                        <div style="color:var(--muted); font-size:12.5px; margin-top:3px;">@<?= htmlspecialchars($b['username']) ?></div>
                    </div>
                    <?php if ($isMainLogged): ?>
                        <form method="POST" style="display:flex; gap:6px; flex-wrap:wrap;">
                            <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                            <button name="check_cashier_status" value="1" class="btn btn-dark btn-sm">🔌 فحص الكاشيرة</button>
                            <button name="toggle_bot" class="btn btn-dark btn-sm"><?= $b['is_active'] ? '⏸ إيقاف' : '▶ تشغيل' ?></button>
                        </form>
                    <?php endif; ?>
                </div>
                <?php if ($isMainLogged): ?><div class="hint-box" style="margin-top:10px; margin-bottom:0;">🔗 لوحة البوت: <code><?= htmlspecialchars($subPanelUrl) ?></code></div><?php endif; ?>
            </div>

            <div class="tabs">
                <?php
                $tabs = ['overview'=>'نظرة عامة', 'settings'=>'الإعدادات', 'requests'=>'الطلبات', 'users'=>'المستخدمين', 'gifts'=>'الهدايا', 'broadcast'=>'إذاعة', 'groups'=>'الكروبات', 'admins'=>'المشرفين'];
                if ($isMainLogged) { $tabs['cashier'] = 'الكاشيرة'; $tabs['payments'] = 'طرق الدفع'; }
                foreach ($tabs as $k=>$v): ?><a href="?page=bot&id=<?= $b['id'] ?>&tab=<?= $k ?><?= $subQuerySuffix ?>" class="<?= $botTab==$k?'active':'' ?>"><?= $v ?></a><?php endforeach; ?>
            </div>

            <?php if ($botTab === 'overview'): ?>
                <div class="grid2">
                    <div class="card"><div style="color:var(--muted); font-size:12.5px;">المستخدمين</div><div class="stat-val"><?= count(array_filter($db['users'], fn($u)=>$u['bot_id']==$b['id'])) ?></div></div>
                    <div class="card"><div style="color:var(--muted); font-size:12.5px;">العمليات</div><div class="stat-val"><?= count(array_filter($db['transactions'], fn($t)=>$t['bot_id']==$b['id'])) ?></div></div>
                </div>
            <?php elseif ($botTab === 'cashier' && $isMainLogged): ?>
                <div class="card">
                    <h3>ربط الكاشيرة</h3>
                    <form method="POST">
                        <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                        <label>رابط الكاشيرة</label><input name="cashier_url" value="<?= htmlspecialchars($b['cashier_url']) ?>">
                        <label>اسم المستخدم</label><input name="cashier_user" value="<?= htmlspecialchars($b['cashier_user']) ?>">
                        <label>كلمة السر</label><input name="cashier_pass" type="text" value="<?= htmlspecialchars($b['cashier_pass']) ?>">
                        <div class="grid2">
                            <div><label>Parent ID</label><input name="parent_id" value="<?= htmlspecialchars($b['parent_id']) ?>"></div>
                            <div><label>العملة</label><input name="currency" value="<?= htmlspecialchars($b['currency']) ?>"></div>
                        </div>
                        <label>لاحقة اسم المستخدم</label><input name="user_suffix" value="<?= htmlspecialchars($b['user_suffix']) ?>">
                        <label>بروكسي (اختياري)</label><input name="proxy_url" value="<?= htmlspecialchars($b['proxy_url']) ?>">
                        <button name="save_cashier" class="btn">💾 حفظ</button>
                    </form>
                </div>
            <?php elseif ($botTab === 'settings'): ?>
                <form method="POST">
                    <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                    <div class="card">
                        <h3 style="margin-top:0;">⚙️ التشغيل وزر المبرمج</h3>
                        <label class="chk-row"><input type="checkbox" name="notify_user_decisions" value="1" <?= !empty($b['notify_user_decisions']) ? 'checked' : '' ?>> إشعارات المستخدمين</label>
                        <label class="chk-row"><input type="checkbox" name="require_receipt_photo" value="1" <?= !empty($b['require_receipt_photo']) ? 'checked' : '' ?>> صورة الإشعار إجبارية</label>
                        <label class="chk-row"><input type="checkbox" name="auto_ref_payout" value="1" <?= !empty($b['auto_ref_payout']) ? 'checked' : '' ?>> توزيع الإحالات تلقائياً</label>
                        <label class="chk-row"><input type="checkbox" name="daily_report_enabled" value="1" <?= !empty($b['daily_report_enabled']) ? 'checked' : '' ?>> التقرير اليومي</label>
                        <hr style="border-color:var(--border); margin:10px 0;">
                        <label class="chk-row"><input type="checkbox" name="dev_btn_enabled" value="1" <?= !empty($b['dev_btn_enabled']) ? 'checked' : '' ?>> إظهار زر المبرمج للمستخدمين (إلغاء التحديد لإخفائه)</label>
                        <div class="grid2">
                            <div><label>اسم زر المبرمج</label><input name="dev_btn_name" value="<?= htmlspecialchars($b['dev_btn_name'] ?? 'مبرمج بوتات') ?>"></div>
                            <div><label>تواصل المبرمج (يوزر تلغرام أو واتساب)</label><input name="dev_contact" value="<?= htmlspecialchars($b['dev_contact'] ?? '') ?>" placeholder="@username أو +963..."></div>
                        </div>
                    </div>

                    <div class="card">
                        <h3 style="margin-top:0;">💳 الدين والكاش باك</h3>
                        <div class="grid2">
                            <div><label>الحد الأقصى للدين</label><input name="max_debt" type="number" step="0.01" value="<?= htmlspecialchars((string)($b['max_debt'] ?? 10000)) ?>"></div>
                            <div><label>أقل خسارة أسبوعية للدين</label><input name="debt_weekly_loss_min" type="number" step="0.01" value="<?= htmlspecialchars((string)($b['debt_weekly_loss_min'] ?? 3000)) ?>"></div>
                            <div><label>توزيع الكاش باك كل (يوم)</label><input name="cashback_days" type="number" min="1" step="1" value="<?= htmlspecialchars((string)($b['cashback_days'] ?? 1)) ?>"></div>
                            <div><label>نسبة الكاش باك %</label><input name="cashback_pct" type="number" step="0.1" value="<?= htmlspecialchars((string)($b['cashback_pct'] ?? 5)) ?>"></div>
                        </div>
                    </div>

                    <div class="card">
                        <h3 style="margin-top:0;">🎡 عجلة الحظ</h3>
                        <label class="chk-row"><input type="checkbox" name="wheel_enabled" value="1" <?= !empty($b['wheel_enabled']) ? 'checked' : '' ?>> تفعيل عجلة الحظ</label>
                        <div class="grid2">
                            <div><label>أقل شحنة للفّة</label><input name="wheel_min_deposit" type="number" step="0.01" value="<?= htmlspecialchars((string)($b['wheel_min_deposit'] ?? 1000)) ?>"></div>
                            <div><label>لفات اليوم</label><input name="wheel_daily_limit" type="number" step="1" value="<?= htmlspecialchars((string)($b['wheel_daily_limit'] ?? 1)) ?>"></div>
                        </div>
                        <?php foreach ($b['wheel_slots'] as $wIdx => $ws): ?>
                            <div class="wheel-slot-row">
                                <input type="color" name="w_color[]" value="<?= htmlspecialchars($ws['color'] ?? '#22c55e') ?>">
                                <input name="w_label[]" value="<?= htmlspecialchars($ws['label'] ?? 'حظ أوفر') ?>" style="width:130px; margin:0; padding:6px;">
                                <input name="w_amount[]" type="number" step="0.01" value="<?= htmlspecialchars((string)($ws['amount'] ?? 0)) ?>" style="width:85px; margin:0; padding:6px;">
                                <?php if ($isMainLogged): ?><button name="del_wheel_idx" value="<?= $wIdx ?>" class="btn btn-red btn-sm">🗑️</button><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <?php if ($isMainLogged): ?><button name="add_wheel_slot" value="1" class="btn btn-dark btn-sm">+ خانة</button><?php endif; ?>
                    </div>

                    <div class="card">
                        <h3 style="margin-top:0;">💰 المبالغ والنسب</h3>
                        <div class="grid2">
                            <div><label>أقل شحن</label><input name="min_deposit" type="number" step="0.01" value="<?= htmlspecialchars((string)($b['min_deposit'] ?? 0)) ?>"></div>
                            <div><label>أقل سحب</label><input name="min_withdraw" type="number" step="0.01" value="<?= htmlspecialchars((string)($b['min_withdraw'] ?? 200)) ?>"></div>
                            <div><label>أقل شحن موقع</label><input name="min_site_deposit" type="number" step="0.01" value="<?= htmlspecialchars((string)($b['min_site_deposit'] ?? 200)) ?>"></div>
                            <div><label>انتظار سحب الموقع (دقائق)</label><input name="site_withdraw_wait_min" type="number" step="1" value="<?= htmlspecialchars((string)($b['site_withdraw_wait_min'] ?? 30)) ?>"></div>
                            <div><label>عمولة سحب الموقع %</label><input name="site_withdraw_fee_pct" type="number" step="0.1" value="<?= htmlspecialchars((string)($b['site_withdraw_fee_pct'] ?? 0)) ?>"></div>
                            <div><label>سعر التحويل للموقع</label><input name="site_transfer_rate" type="number" step="0.01" value="<?= htmlspecialchars((string)($b['site_transfer_rate'] ?? 1)) ?>"></div>
                            <div><label>عمولة السحب %</label><input name="withdraw_fee_pct" type="number" step="0.1" value="<?= htmlspecialchars((string)($b['withdraw_fee_pct'] ?? 10)) ?>"></div>
                            <div><label>بونص دايم %</label><input name="deposit_bonus_pct" type="number" step="0.1" value="<?= htmlspecialchars((string)($b['deposit_bonus_pct'] ?? 15)) ?>"></div>
                            <div><label>بونص أول شحنة %</label><input name="first_deposit_bonus_pct" type="number" step="0.1" value="<?= htmlspecialchars((string)($b['first_deposit_bonus_pct'] ?? 25)) ?>"></div>
                            <div><label>سعر الدولار</label><input name="usd_rate" type="number" step="0.01" value="<?= htmlspecialchars((string)($b['usd_rate'] ?? 150)) ?>"></div>
                        </div>
                    </div>

                    <div class="card">
                        <h3 style="margin-top:0;">📝 النصوص والروابط</h3>
                        <label>رابط الموقع</label><input name="site_url" value="<?= htmlspecialchars($b['site_url'] ?? '') ?>">
                        <label>رسالة الترحيب</label><textarea name="welcome_msg" rows="2"><?= htmlspecialchars($b['welcome_msg'] ?? '') ?></textarea>
                        <label>نص العروض</label><textarea name="offers_text" rows="2"><?= htmlspecialchars($b['offers_text'] ?? '') ?></textarea>
                        <label>نص الإحالات</label><textarea name="referrals_text" rows="2"><?= htmlspecialchars($b['referrals_text'] ?? '') ?></textarea>
                        <label>الشروط</label><textarea name="terms_text" rows="2"><?= htmlspecialchars($b['terms_text'] ?? '') ?></textarea>
                        <label>رسالة الصيانة</label><textarea name="maintenance_msg" rows="2"><?= htmlspecialchars($b['maintenance_msg'] ?? '') ?></textarea>
                    </div>

                    <div class="card">
                        <h3 style="margin-top:0;">🔤 ترتيب وتحريك وتعديل الأزرار</h3>
                        <div class="hint-box">استخدم <b>⬆️</b> و<b>⬇️</b> لتحريك الزر لفوق أو لتحت، وعند اختيار <b>لحاله سطر</b> حدد <b>ترتيب السطر</b> لتحديد مكانه بالضبط.</div>
                        <?php $totalUb = count($b['user_buttons']); ?>
                        <?php foreach ($b['user_buttons'] as $uIdx => $ubItem): ?>
                            <div class="btn-order-row">
                                <div style="display:flex; gap:4px;">
                                    <?php if ($uIdx > 0): ?><button name="move_btn_up" value="<?= $uIdx ?>" class="btn btn-dark btn-sm">⬆️</button><?php endif; ?>
                                    <?php if ($uIdx < ($totalUb - 1)): ?><button name="move_btn_down" value="<?= $uIdx ?>" class="btn btn-dark btn-sm">⬇️</button><?php endif; ?>
                                </div>
                                <input name="ub_label[<?= $uIdx ?>]" value="<?= htmlspecialchars($ubItem['label'] ?? '') ?>" style="flex:1; min-width:140px; margin:0; padding:6px;">
                                <select name="ub_row[<?= $uIdx ?>]" style="width:125px; margin:0; padding:6px;">
                                    <option value="1" <?= ((int)($ubItem['row'] ?? 2))===1?'selected':'' ?>>لحاله سطر</option>
                                    <option value="2" <?= ((int)($ubItem['row'] ?? 2))===2?'selected':'' ?>>زرين جنب بعض</option>
                                    <option value="3" <?= ((int)($ubItem['row'] ?? 2))===3?'selected':'' ?>>ثلاثة جنب بعض</option>
                                </select>
                                <input name="ub_line_pos[<?= $uIdx ?>]" type="number" min="1" value="<?= (int)($ubItem['line_pos'] ?? ($uIdx + 1)) ?>" title="ترتيب السطر" style="width:65px; margin:0; padding:6px;">
                                <?php if ($isMainLogged): ?>
                                    <label class="chk-row" style="margin:0; font-size:12px;"><input type="checkbox" name="ub_enabled[<?= $uIdx ?>]" value="1" <?= !empty($ubItem['enabled']) ? 'checked' : '' ?>> مفعّل</label>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>

                        <?php if ($isMainLogged): ?>
                            <hr style="border-color:var(--border); margin:12px 0;">
                            <h4 style="margin:0 0 8px;">➕ إضافة زر مخصص جديد</h4>
                            <div class="grid2">
                                <div><label>اسم الزر</label><input name="new_cust_label" placeholder="مثال: قناة الأخبار"></div>
                                <div><label>الرد عند الضغط</label><input name="new_cust_reply" placeholder="مثال: أهلاً بك في قناة الأخبار"></div>
                            </div>
                            <button name="add_custom_btn_panel" value="1" class="btn btn-dark btn-sm">+ إضافة زر مخصص</button>

                            <?php if (!empty($b['custom_buttons'])): ?>
                                <div style="margin-top:10px;">
                                    <?php foreach ($b['custom_buttons'] as $cIdx => $cBtn): ?>
                                        <div class="btn-order-row">
                                            <span><b><?= htmlspecialchars($cBtn['label']) ?></b> — <small style="color:var(--muted);"><?= htmlspecialchars($cBtn['reply']) ?></small></span>
                                            <button name="del_custom_btn_panel" value="<?= $cIdx ?>" class="btn btn-red btn-sm">🗑️</button>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <div class="sticky-save">
                        <button name="save_full_settings" value="1" class="btn" style="width:100%;">💾 حفظ الإعدادات</button>
                    </div>
                </form>

            <?php elseif ($botTab === 'payments' && $isMainLogged): ?>
                <div class="card">
                    <h3 style="margin-top:0;">⚡ طرق الدفع و API SYRIA</h3>
                    <form method="POST" class="sub-box">
                        <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                        <label>مفتاح API SYRIA</label><input name="api_syria_key" value="<?= htmlspecialchars($b['api_syria_key']) ?>">
                        <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:8px;">
                            <button name="save_api_key" class="btn btn-sm">💾 حفظ المفتاح</button>
                            <button name="show_accounts_qr" class="btn btn-dark btn-sm">📷 الحسابات و QR</button>
                        </div>
                        <label class="chk-row" style="margin:0;"><input type="checkbox" name="auto_approve_syria" value="1" <?= !empty($b['auto_approve_syria']) ? 'checked' : '' ?>> تحقق تلقائي</label>
                    </form>

                    <?php if ($showAccountsQrModal && is_array($syriaAccountsData)): ?>
                        <div class="sub-box"><pre style="margin:0; font-size:11.5px; overflow:auto;"><?= htmlspecialchars(json_encode($syriaAccountsData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) ?></pre></div>
                    <?php endif; ?>

                    <form method="POST" class="method-card">
                        <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                        <div class="grid2">
                            <div><label>اسم الطريقة</label><input name="pm_name" required></div>
                            <div><label>عنوان الاستلام</label><input name="pm_address" required></div>
                        </div>
                        <div class="grid2">
                            <div><label>النوع</label><select name="pm_type"><option value="deposit">شحن فقط</option><option value="withdraw">سحب فقط</option><option value="both">شحن وسحب</option></select></div>
                            <div><label>التحقق</label><select name="pm_verify_mode"><option value="shamcash">شام كاش</option><option value="syriatel">سيريتيل</option><option value="usdt">USDT</option><option value="manual">يدوي</option></select></div>
                        </div>
                        <label class="chk-row"><input type="checkbox" name="pm_auto_verify" value="1" checked> تحقق تلقائي</label>
                        <input type="file" accept="image/*" onchange="pickQrForFile(this, 'new_pm_qr_input')" style="padding:5px;">
                        <input id="new_pm_qr_input" name="pm_qr_image" placeholder="صورة QR أو رابط">
                        <button name="add_method_card" class="btn btn-sm">➕ إضافة طريقة</button>
                    </form>

                    <?php foreach ($b['payment_methods'] as $idx => $pm):
                        $qrSrc = trim((string)($pm['qr_image'] ?? '')) ?: (!empty($pm['address']) ? buildQrImageUrl($pm['address']) : '');
                        $inputQrId = "edit_pm_qr_{$idx}";
                    ?>
                        <div class="method-card">
                            <form method="POST">
                                <input type="hidden" name="bot_id" value="<?= $b['id'] ?>"><input type="hidden" name="pm_idx" value="<?= $idx ?>">
                                <div class="grid2">
                                    <div><label>الاسم</label><input name="pm_name" value="<?= htmlspecialchars($pm['name']) ?>"></div>
                                    <div><label>العنوان</label><input name="pm_address" value="<?= htmlspecialchars($pm['address'] ?? '') ?>"></div>
                                </div>
                                <div class="grid2">
                                    <div><label>النوع</label><select name="pm_type"><option value="deposit" <?= ($pm['type'] ?? '')==='deposit'?'selected':'' ?>>شحن</option><option value="withdraw" <?= ($pm['type'] ?? '')==='withdraw'?'selected':'' ?>>سحب</option><option value="both" <?= ($pm['type'] ?? '')==='both'?'selected':'' ?>>كلاهما</option></select></div>
                                    <div><label>التحقق</label><select name="pm_verify_mode"><option value="shamcash" <?= ($pm['verify_mode'] ?? '')==='shamcash'?'selected':'' ?>>شام كاش</option><option value="syriatel" <?= ($pm['verify_mode'] ?? '')==='syriatel'?'selected':'' ?>>سيريتيل</option><option value="usdt" <?= ($pm['verify_mode'] ?? '')==='usdt'?'selected':'' ?>>USDT</option><option value="manual" <?= ($pm['verify_mode'] ?? '')==='manual'?'selected':'' ?>>يدوي</option></select></div>
                                </div>
                                <label class="chk-row"><input type="checkbox" name="pm_auto_verify" value="1" <?= !empty($pm['auto_verify']) ? 'checked' : '' ?>> تحقق تلقائي</label>
                                <?php if ($qrSrc !== ''): ?><div class="qr-preview-box"><img src="<?= htmlspecialchars($qrSrc) ?>" alt="QR"></div><?php endif; ?>
                                <input type="file" accept="image/*" onchange="pickQrForFile(this, '<?= $inputQrId ?>')" style="padding:5px;">
                                <input id="<?= $inputQrId ?>" name="pm_qr_image" value="<?= htmlspecialchars($pm['qr_image'] ?? '') ?>">
                                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                                    <label class="chk-row" style="margin:0;"><input type="checkbox" name="pm_active" value="1" <?= !empty($pm['active']) ? 'checked' : '' ?>> مفعّل</label>
                                    <div style="display:flex; gap:6px;"><button name="update_method_card" class="btn btn-sm">💾 حفظ</button><button name="delete_pm" class="btn btn-red btn-sm">🗑️</button></div>
                                </div>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>

            <?php elseif ($botTab === 'groups'): ?>
                <div class="card">
                    <h3>🔗 ربط الكروبات</h3>
                    <form method="POST">
                        <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                        <div class="grid2">
                            <?php foreach (getGroupSlots() as $info): ?><div><label><?= $info['label'] ?></label><input name="<?= $info['field'] ?>" value="<?= htmlspecialchars($b[$info['field']] ?? '') ?>" placeholder="-100..."></div><?php endforeach; ?>
                        </div>
                        <button name="save_groups" class="btn">💾 حفظ</button>
                    </form>
                </div>

            <?php elseif ($botTab === 'admins'): ?>
                <div class="card">
                    <h3>المشرفين</h3>
                    <form method="POST" style="display:flex; gap:8px;">
                        <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                        <input name="admin_id" placeholder="Telegram ID" style="margin:0;">
                        <button name="add_admin" class="btn">+ إضافة</button>
                    </form>
                    <div style="margin-top:12px; display:flex; gap:8px; flex-wrap:wrap;">
                        <?php foreach ($b['admins'] as $aid): ?>
                            <form method="POST" style="display:inline-flex; align-items:center; gap:6px; margin:0; background:#090d16; padding:5px 9px; border-radius:9px; border:1px solid var(--border);">
                                <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                                <input type="hidden" name="admin_id" value="<?= htmlspecialchars((string)$aid) ?>">
                                <span class="badge badge-on">🆔 <?= htmlspecialchars((string)$aid) ?></span>
                                <button name="delete_admin" value="1" class="btn btn-red btn-sm">🗑️ حذف</button>
                            </form>
                        <?php endforeach; ?>
                    </div>
                </div>

            <?php elseif ($botTab === 'broadcast'): ?>
                <div class="card">
                    <h3>📢 إذاعة</h3>
                    <?php if (is_array($pendingBroadcastConfirm) && (int)($pendingBroadcastConfirm['bot_id'] ?? 0) === (int)$b['id']): ?>
                        <div class="sub-box">
                            <h4 style="margin-top:0; color:var(--green);">⚠️ هل أنت متأكد من إرسال الإذاعة؟</h4>
                            <p style="font-size:13px; color:var(--muted);">المستلمين: <b><?= (int)$pendingBroadcastConfirm['recipients'] ?></b> • النوع: <b><?= htmlspecialchars($pendingBroadcastConfirm['type']) ?></b></p>
                            <form method="POST" style="display:flex; gap:8px; flex-wrap:wrap; margin:0;">
                                <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                                <input type="hidden" name="bc_type" value="<?= htmlspecialchars($pendingBroadcastConfirm['type']) ?>">
                                <input type="hidden" name="bc_text" value="<?= htmlspecialchars($pendingBroadcastConfirm['text']) ?>">
                                <input type="hidden" name="bc_media" value="<?= htmlspecialchars($pendingBroadcastConfirm['media']) ?>">
                                <input type="hidden" name="bc_temp_file" value="<?= htmlspecialchars($pendingBroadcastConfirm['temp_file']) ?>">
                                <button name="confirm_send_broadcast" value="1" class="btn">✅ تأكيد الإرسال</button>
                                <button name="cancel_broadcast" value="1" class="btn btn-red">❌ إلغاء</button>
                            </form>
                        </div>
                    <?php else: ?>
                        <form method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                            <label>النوع</label><select name="bc_type"><option value="text">كتابة</option><option value="photo">صورة</option><option value="video">فيديو</option></select>
                            <label>النص</label><textarea name="bc_text" rows="2"></textarea>
                            <label>ملف صورة/فيديو</label><input type="file" name="bc_media_file" accept="image/*,video/*" style="padding:5px;">
                            <label>أو رابط</label><input name="bc_media_url" placeholder="https://...">
                            <button name="prepare_broadcast" value="1" class="btn">🔍 تأكيد قبل الإرسال</button>
                        </form>
                    <?php endif; ?>
                </div>

            <?php elseif ($botTab === 'gifts'): ?>
                <div class="card"><h3>أكواد الهدايا</h3><form method="POST" class="grid2"><input type="hidden" name="bot_id" value="<?= $b['id'] ?>"><div><label>الكود</label><input name="code" required></div><div><label>المبلغ</label><input name="amount" type="number" required></div><div><label>العدد</label><input name="max_uses" type="number" value="1"></div><div style="align-self:end;"><button name="add_gift" class="btn">إنشاء</button></div></form></div>

            <?php elseif ($botTab === 'users'): ?>
                <div class="card">
                    <h3>المستخدمين</h3>
                    <table>
                        <tr><th>المستخدم</th><th>الموقع</th><th>الرصيد</th><th>تعديل</th><th>حذف الموقع</th></tr>
                        <?php foreach ($db['users'] as $uk => $u): if($u['bot_id']!=$b['id']) continue; ?>
                            <tr>
                                <td><?= htmlspecialchars($u['full_name']) ?><br><small style="color:var(--muted);"><?= $u['tg_id'] ?></small></td>
                                <td><code><?= htmlspecialchars($u['site_username'] ?: '-') ?></code></td>
                                <td><b><?= number_format((float)$u['balance']) ?></b></td>
                                <td><form method="POST" style="display:flex; gap:4px; margin:0;"><input type="hidden" name="bot_id" value="<?= $b['id'] ?>"><input type="hidden" name="u_key" value="<?= htmlspecialchars($uk) ?>"><input type="number" step="0.01" name="new_bal" value="<?= $u['balance'] ?>" style="width:80px; margin:0; padding:4px;"><button name="update_user_bal" class="btn btn-sm">حفظ</button></form></td>
                                <td><?php if (!empty($u['site_username'])): ?><form method="POST" style="margin:0;"><input type="hidden" name="bot_id" value="<?= $b['id'] ?>"><input type="hidden" name="u_key" value="<?= htmlspecialchars($uk) ?>"><button name="clear_user_site" class="btn btn-red btn-sm">حذف</button></form><?php else: ?>-<?php endif; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </div>

            <?php elseif ($botTab === 'requests'): ?>
                <div class="card">
                    <h3>⏳ الطلبات المعلقة</h3>
                    <table>
                        <tr><th>#</th><th>النوع</th><th>المستخدم</th><th>المبلغ</th><th>إجراء</th></tr>
                        <?php foreach (array_reverse($db['transactions']) as $t): if($t['bot_id']!=$b['id'] || $t['status']!='pending') continue; ?>
                            <tr>
                                <td>#<?= $t['id'] ?></td><td><?= htmlspecialchars($t['type']) ?></td><td><?= htmlspecialchars($t['user_name'] ?? $t['tg_id']) ?></td><td><b><?= number_format((float)$t['amount']) ?></b></td>
                                <td><form method="POST" style="display:flex; gap:4px; margin:0;"><input type="hidden" name="tx_id" value="<?= $t['id'] ?>"><button name="web_tx_action" value="approve" class="btn btn-sm">✅</button><button name="web_tx_action" value="reject" class="btn btn-red btn-sm">❌</button></form></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </div>
            <?php endif; ?>
        <?php } ?>

        <?php elseif ($page === 'requests' && $isMainLogged): ?>
            <div class="card">
                <h3>⏳ الطلبات المعلقة</h3>
                <table>
                    <tr><th>#</th><th>النوع</th><th>المستخدم</th><th>المبلغ</th><th>إجراء</th></tr>
                    <?php foreach (array_reverse($db['transactions']) as $t): if($t['status']!='pending') continue; ?>
                        <tr>
                            <td>#<?= $t['id'] ?></td><td><?= htmlspecialchars($t['type']) ?></td><td><?= htmlspecialchars($t['user_name'] ?? $t['tg_id']) ?></td><td><b><?= number_format((float)$t['amount']) ?></b></td>
                            <td><form method="POST" style="display:flex; gap:4px; margin:0;"><input type="hidden" name="tx_id" value="<?= $t['id'] ?>"><button name="web_tx_action" value="approve" class="btn btn-sm">✅</button><button name="web_tx_action" value="reject" class="btn btn-red btn-sm">❌</button></form></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>

        <?php elseif ($page === 'keys' && $isMainLogged): ?>
            <?php foreach ($db['bots'] as $b): ?>
                <div class="card"><b><?= htmlspecialchars($b['name']) ?></b> • <code><?= htmlspecialchars($b['cashier_user'] ?: 'غير مربوط') ?></code></div>
            <?php endforeach; ?>

        <?php elseif ($page === 'speed' && $isMainLogged): ?>
            <div class="card">
                <h3>⚡ مراقبة السرعة</h3>
                <table>
                    <tr><th>الوقت</th><th>العملية</th><th>الزمن</th><th>الحالة</th></tr>
                    <?php foreach (array_reverse($db['speed_logs'] ?? []) as $sl): ?>
                        <tr><td><code><?= htmlspecialchars((string)($sl['time'] ?? '')) ?></code></td><td><?= htmlspecialchars((string)($sl['op'] ?? '')) ?></td><td><b><?= (int)($sl['ms'] ?? 0) ?> ms</b></td><td><span class="badge badge-on"><?= htmlspecialchars((string)($sl['status'] ?? '')) ?></span></td></tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <div class="card">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                    <h3 style="margin:0;">🩺 مصحح الأخطاء</h3>
                    <form method="POST" style="margin:0;"><button name="clear_error_logs" value="1" class="btn btn-red btn-sm">🧹 مسح</button></form>
                </div>
                <table>
                    <tr><th>الوقت</th><th>الإجراء</th><th>اللاعب</th><th>السبب</th></tr>
                    <?php if (empty($db['error_logs'])): ?><tr><td colspan="4" style="color:var(--muted); text-align:center;">لا توجد أخطاء.</td></tr>
                    <?php else: foreach (array_reverse($db['error_logs']) as $el): ?>
                        <tr><td><code><?= htmlspecialchars((string)($el['time'] ?? '')) ?></code></td><td><code><?= htmlspecialchars((string)($el['endpoint'] ?? '')) ?></code></td><td><code><?= htmlspecialchars((string)($el['player'] ?? '-')) ?></code></td><td style="color:#fca5a5;"><?= htmlspecialchars((string)($el['error'] ?? '')) ?></td></tr>
                    <?php endforeach; endif; ?>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
</body>
</html>
