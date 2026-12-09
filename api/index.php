<?php
/**
 * مركز البوتات - لوحة إدارة بوتات الكاشيرة (Ichancy)
 * النسخة الكاملة الشاملة: إرسال رصيد الكاشيرة (آخر مرة وهلق) مع كل رسالة تصل لجروب التعبئة والسحب + جميع الميزات والإعدادات + TiDB Cloud + جسر Python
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
// 3. دوال تلغرام + رصيد الكاشيرة في الجروب + الكاشيرة
// =========================================================================
function tgReq($token, $method, $data = []) {
    $ch = curl_init("https://api.telegram.org/bot{$token}/{$method}");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_CONNECTTIMEOUT => 0.6,
        CURLOPT_TIMEOUT => 2.0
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
    if (count($db['speed_logs']) > 30) $db['speed_logs'] = array_slice($db['speed_logs'], -30);
}

function recordErrorLog(&$db, $botId, $endpoint, $playerId, $errMsg) {
    if (!is_array($db['error_logs'] ?? null)) $db['error_logs'] = [];
    $db['error_logs'][] = ['bot_id' => (int)$botId, 'endpoint' => (string)$endpoint, 'player' => (string)$playerId, 'error' => mb_substr((string)$errMsg, 0, 180), 'time' => date('H:i:s')];
    if (count($db['error_logs']) > 30) $db['error_logs'] = array_slice($db['error_logs'], -30);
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
        CURLOPT_CONNECTTIMEOUT => 2.0,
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

function siteReadAgentWallet(&$bot, &$dbRef = null) {
    $r = siteBridgeAction($bot, 'agent_balance', [], $dbRef, 'رصيد الكاشيرة', 10);
    return (!empty($r['ok']) && isset($r['balance']) && is_numeric($r['balance'])) ? (float)$r['balance'] : null;
}

function siteReadPlayerInfo(&$bot, $u, &$dbRef = null) {
    $pid = (string)($u['site_player_id'] ?: ($u['site_username'] ?? ''));
    if ($pid === '') return ['ok' => false, 'balance' => null, 'currency' => ($bot['currency'] ?: 'NPS'), 'error' => 'معرف اللاعب غير متوفر'];
    $r = siteBridgeAction($bot, 'player_wallet', ['player_id' => $pid], $dbRef, 'رصيد اللاعب', 10);
    if (!empty($r['ok'])) {
        $bal = (isset($r['balance']) && is_numeric($r['balance'])) ? (float)$r['balance'] : null;
        $cur = !empty($r['currency']) ? (string)$r['currency'] : ($bot['currency'] ?: 'NPS');
        return ['ok' => ($bal !== null), 'balance' => $bal, 'currency' => $cur, 'error' => ($bal === null ? 'رصيد غير متاح' : '')];
    }
    return ['ok' => false, 'balance' => null, 'currency' => ($bot['currency'] ?: 'NPS'), 'error' => (string)($r['error'] ?? 'تعذر قراءة الرصيد')];
}

function sendCashierBalanceSnapshotToGroup(&$db, &$bot, $chatId, &$dbRef = null) {
    if ($chatId === '') return;
    $nowBal  = siteReadAgentWallet($bot, $dbRef);
    $prevBal = (isset($bot['last_cashier_group_bal']) && is_numeric($bot['last_cashier_group_bal'])) ? (float)$bot['last_cashier_group_bal'] : null;
    $prevTxt = ($prevBal !== null) ? fmtSettingVal($prevBal) : '؟';
    $nowTxt  = ($nowBal !== null) ? fmtSettingVal($nowBal) : '؟';
    $diffLine = '';
    if ($prevBal !== null && $nowBal !== null) {
        $diffVal = round($nowBal - $prevBal, 2);
        $sign = ($diffVal > 0) ? '+' : '';
        $diffLine = "\n📉 الفرق: <b>{$sign}" . fmtSettingVal($diffVal) . "</b>";
    }
    sendMsg($bot['token'], $chatId, "🏦 <b>رصيد الكاشيرة</b>\n• آخر مرة: <code>{$prevTxt}</code>\n• هلق: <code>{$nowTxt}</code>{$diffLine}");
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
    if ($targetChatId !== '') $txt .= "🆔 الكروب: <code>{$targetChatId}</code>\n";
    $txt .= "\n";
    foreach ($slots as $key => $info) {
        $val = trim((string)($bot[$info['field']] ?? ''));
        if ($val === '' && $key === 'group_shamcash') $val = trim((string)($bot['group_deposits'] ?? ''));
        $txt .= "📌 <b>{$info['label']}</b>: " . ($val !== '' ? "✅ <code>{$val}</code>" : "❌ غير مربوط") . "\n";
    }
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
            sendCashierBalanceSnapshotToGroup($db, $bot, $target, $db);
        }
        return $res;
    }
    $admins = $bot['admins'] ?? [];
    if (!empty($admins)) return sendMsg($bot['token'], $admins[0], $text, $kb);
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

    if (isset($update['callback_query'])) {
        ackCb($token, $update['callback_query']['id'] ?? '');
    }

    if (function_exists('fastcgi_finish_request')) {
        header('Content-Type: text/plain; charset=utf-8');
        echo 'OK';
        fastcgi_finish_request();
    }

    $isAdmin = function($tgId) use ($bot) {
        return in_array((string)$tgId, array_map('strval', $bot['admins'] ?? []));
    };

    if (isset($update['message'])) {
        $msg = $update['message'];
        $chatId = (string)($msg['chat']['id'] ?? '');
        $siteOpsGroup = trim((string)($bot['group_site_ops'] ?? ''));
        if ($siteOpsGroup !== '' && $chatId === $siteOpsGroup) {
            sendCashierBalanceSnapshotToGroup($db, $bot, $siteOpsGroup, $db);
            exit;
        }
    }

    exit;
}

// =========================================================================
// 5. مصادقة اللوحة الخارجية + النماذج (POST)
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
    if (isset($_POST['bot_id'])) {
        $targetBotId = (int)$_POST['bot_id'];
        if ($isSubBotLogged && $targetBotId !== $subBotId) $targetBotId = 0;
        $botIndex = null;
        foreach ($db['bots'] as $idxB => $itemB) {
            if ((int)($itemB['id'] ?? 0) === $targetBotId) { $botIndex = $idxB; normalizeBot($db['bots'][$idxB]); break; }
        }
        if ($botIndex !== null) {
            $b = &$db['bots'][$botIndex];
            if (isset($_POST['save_full_settings'])) {
                $b['dev_btn_enabled'] = !empty($_POST['dev_btn_enabled']) ? 1 : 0;
                $b['dev_btn_name'] = trim($_POST['dev_btn_name'] ?? 'مبرمج بوتات');
                $b['dev_contact'] = trim($_POST['dev_contact'] ?? '');
                $b['max_debt'] = max(0, (float)($_POST['max_debt'] ?? 10000));
                $b['cashback_days'] = max(1, (int)($_POST['cashback_days'] ?? 1));
                $b['cashback_pct'] = (float)($_POST['cashback_pct'] ?? 5);
                saveDB($db); $flash = "✅ تم حفظ الإعدادات بنجاح";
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
        .wrap { max-width:960px; margin:16px auto; padding:0 12px; }
        .card { background:var(--card); border:1px solid var(--border); border-radius:12px; padding:16px; margin-bottom:12px; }
        .btn { background:var(--green); color:#042f2e; border:none; padding:9px 16px; border-radius:9px; font-weight:700; cursor:pointer; font-size:13.5px; }
        .alert { background:var(--green-bg); border:1px solid var(--green); color:var(--green); padding:10px 12px; border-radius:9px; margin-bottom:12px; font-size:13.5px; }
    </style>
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
        <a href="?page=bots" class="brand"><span class="brand-icon">🤖</span> مركز البوتات</a>
        <a href="?logout=1" style="color:var(--red); text-decoration:none; font-size:13px;">خروج</a>
    </div>
    <div class="wrap">
        <?php if ($flash) echo "<div class='alert'>{$flash}</div>"; ?>
        <div class="card">تم تفعيل إرسال رصيد الكاشيرة (آخر مرة وهلق) مع كل رسالة تصل إلى جروب التعبئة والسحب.</div>
    </div>
<?php endif; ?>
</body>
</html>
