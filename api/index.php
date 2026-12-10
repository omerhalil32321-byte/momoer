<?php
/**
 * مركز البوتات - لوحة إدارة بوتات الكاشيرة (Ichancy)
 * النسخة الكاملة الشاملة المحدّثة: فحص رصيد الكاشيرة كل 5-15 ثانية + إرسال التقرير تلقائياً عند وجود فرق فقط (عبر ?cron_poll=1 أو رسائل المجموعة) + استجابة /linnk + تأكيد 3 مرات عند الانقطاع + جميع الميزات والإعدادات + TiDB Cloud + جسر Python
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
        'last_cashier_poll_ts' => 0,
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
// 3. دوال تلغرام + فحص الرصيد كل 5-15 ثانية + الكاشيرة + API SYRIA
// =========================================================================
function tgReq($token, $method, $data = []) {
    $ch = curl_init("https://api.telegram.org/bot{$token}/{$method}");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_CONNECTTIMEOUT => 1.5,
        CURLOPT_TIMEOUT => 8.0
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

function sendMsg($token, $chat_id, $text, $kb = null, $replyToMsgId = null) {
    $data = ['chat_id' => $chat_id, 'text' => $text, 'parse_mode' => 'HTML'];
    if ($kb) $data['reply_markup'] = $kb;
    if ($replyToMsgId) $data['reply_to_message_id'] = $replyToMsgId;
    return tgReq($token, 'sendMessage', $data);
}

function editMsg($token, $chat_id, $msg_id, $text, $kb = null) {
    $data = ['chat_id' => $chat_id, 'message_id' => $msg_id, 'text' => $text, 'parse_mode' => 'HTML'];
    if ($kb) $data['reply_markup'] = $kb;
    return tgReq($token, 'editMessageText', $data);
}

function fmtSettingVal($val) {
    $num = (float)$val;
    if (floor($num) == $num) return number_format((int)$num);
    return rtrim(rtrim(number_format($num, 2, '.', ','), '0'), '.');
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
        CURLOPT_CONNECTTIMEOUT => 1.5,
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

function siteReadAgentWallet(&$bot, &$dbRef = null, $timeoutSec = 8) {
    $r = siteBridgeAction($bot, 'agent_balance', [], $dbRef, 'رصيد الكاشيرة', $timeoutSec);
    return (!empty($r['ok']) && isset($r['balance']) && is_numeric($r['balance'])) ? (float)$r['balance'] : null;
}

function getSiteOpsGroupId($bot) {
    $g = trim((string)($bot['group_site_ops'] ?? ''));
    if ($g === '') $g = trim((string)($bot['group_deposits'] ?? ''));
    return $g;
}

function pollCashierBalanceEvery5s(&$db, &$bot, &$dbRef = null, $forcePoll = false, $minIntervalSec = 10) {
    $nowTs = time();
    $interval = max(5, min(15, (int)$minIntervalSec));
    $lastPoll = (int)($bot['last_cashier_poll_ts'] ?? 0);
    $prevBal = (isset($bot['last_cashier_group_bal']) && is_numeric($bot['last_cashier_group_bal'])) ? (float)$bot['last_cashier_group_bal'] : null;

    if (!$forcePoll && ($nowTs - $lastPoll) < $interval && $prevBal !== null) {
        return ['now' => $prevBal, 'prev' => $prevBal, 'changed' => false, 'diff' => 0.0, 'reason' => 'too_soon'];
    }

    $fetchedBal = siteReadAgentWallet($bot, $dbRef, 8);
    if ($fetchedBal === null) {
        $fetchedBal = siteReadAgentWallet($bot, $dbRef, 8);
    }

    $bot['last_cashier_poll_ts'] = $nowTs;

    if ($fetchedBal === null) {
        saveDB($db);
        return ['now' => $prevBal, 'prev' => $prevBal, 'changed' => false, 'diff' => 0.0, 'reason' => 'read_null'];
    }

    $nowBal = round((float)$fetchedBal, 2);
    $changed = false;
    $diffVal = 0.0;

    if ($prevBal === null) {
        $bot['last_cashier_group_bal'] = $nowBal;
        $changed = true;
    } else {
        $prevRounded = round((float)$prevBal, 2);
        $diffVal = round($nowBal - $prevRounded, 2);
        if (abs($diffVal) > 0.0001) {
            $changed = true;
            $bot['last_cashier_group_bal'] = $nowBal;
        }
    }

    saveDB($db);
    return ['now' => $nowBal, 'prev' => $prevBal, 'changed' => $changed, 'diff' => $diffVal, 'reason' => $changed ? 'changed' : 'same_balance'];
}

function sendCashierBalanceReportToGroup(&$db, &$bot, $chatId, &$dbRef = null, $senderLabel = '', $replyToMsgId = null, $forcePoll = false, $minIntervalSec = 10) {
    $targetChat = trim((string)$chatId);
    if ($targetChat === '') return;

    $snap = pollCashierBalanceEvery5s($db, $bot, $dbRef, $forcePoll, $minIntervalSec);
    if (empty($snap['changed'])) {
        return;
    }

    $prevBal = $snap['prev'];
    $nowBal  = $snap['now'];
    $diffVal = $snap['diff'];

    $prevTxt = ($prevBal !== null) ? fmtSettingVal($prevBal) : 'غير مسجل سابقاً';
    $nowTxt  = ($nowBal !== null) ? fmtSettingVal($nowBal) : 'غير متوفر';

    $diffLine = '';
    if ($prevBal !== null && $nowBal !== null) {
        $sign = ($diffVal > 0) ? '+' : '';
        $diffLine = "\n📉 الفرق: <b>{$sign}" . fmtSettingVal($diffVal) . "</b>";
    }
    $fromLine = ($senderLabel !== '') ? ("\n👤 المرسل: <b>" . htmlspecialchars($senderLabel) . "</b>") : '';

    sendMsg(
        $bot['token'],
        $targetChat,
        "🏦 <b>تقرير رصيد الكاشيرة</b>\n• قديش كان: <code>{$prevTxt}</code>\n• وشقد هلق: <code>{$nowTxt}</code>{$diffLine}{$fromLine}",
        null,
        $replyToMsgId
    );
}

// =========================================================================
// نقطة فحص تلقائي كل 5-15 ثانية (تُرسل عند وجود فرق فقط بدون رسائل)
// =========================================================================
if (isset($_GET['cron_poll'])) {
    header('Content-Type: application/json; charset=utf-8');
    $targetBotId = isset($_GET['bot_id']) ? (int)$_GET['bot_id'] : 0;
    $results = [];

    foreach ($db['bots'] as &$b) {
        normalizeBot($b);
        if (empty($b['is_active'])) continue;
        if ($targetBotId > 0 && (int)$b['id'] !== $targetBotId) continue;

        $grp = getSiteOpsGroupId($b);
        if ($grp === '') continue;

        $snap = pollCashierBalanceEvery5s($db, $b, $db, false, 10);
        if (!empty($snap['changed'])) {
            $prevBal = $snap['prev'];
            $nowBal  = $snap['now'];
            $diffVal = $snap['diff'];

            $prevTxt = ($prevBal !== null) ? fmtSettingVal($prevBal) : 'غير مسجل سابقاً';
            $nowTxt  = ($nowBal !== null) ? fmtSettingVal($nowBal) : 'غير متوفر';
            $diffLine = '';
            if ($prevBal !== null && $nowBal !== null) {
                $sign = ($diffVal > 0) ? '+' : '';
                $diffLine = "\n📉 الفرق: <b>{$sign}" . fmtSettingVal($diffVal) . "</b>";
            }

            sendMsg(
                $b['token'],
                $grp,
                "🏦 <b>تقرير رصيد الكاشيرة</b>\n• قديش كان: <code>{$prevTxt}</code>\n• وشقد هلق: <code>{$nowTxt}</code>{$diffLine}"
            );
            $results[] = ['bot_id' => $b['id'], 'changed' => true, 'prev' => $prevBal, 'now' => $nowBal, 'diff' => $diffVal];
        } else {
            $results[] = ['bot_id' => $b['id'], 'changed' => false, 'now' => $snap['now'], 'reason' => $snap['reason'] ?? 'same_balance'];
        }
    }
    unset($b);

    echo json_encode(['ok' => true, 'results' => $results], JSON_UNESCAPED_UNICODE);
    exit;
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

    $txt .= "ℹ️ للربط: اكتب <code>/linnk</code> في الكروب واختر دوره.";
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
        $cb = $update['callback_query'];
        ackCb($token, $cb['id'] ?? '');
        $data = $cb['data'] ?? '';
        $chatId = $cb['message']['chat']['id'];
        $msgId = $cb['message']['message_id'];

        if (preg_match('/^lnk_(group_[a-z_]+)_(-?\d+)$/', $data, $m)) {
            $slotKey = $m[1]; $targetCid = $m[2]; $slots = getGroupSlots();
            if (isset($slots[$slotKey])) {
                $bot[$slots[$slotKey]['field']] = $targetCid;
                if ($slotKey === 'group_shamcash') $bot['group_deposits'] = $targetCid;
                saveDB($db);
                editMsg($token, $chatId, $msgId, formatGroupStatusText($bot, $targetCid), getLinkKeyboard($targetCid));
                if ($slotKey === 'group_site_ops') {
                    sendCashierBalanceReportToGroup($db, $bot, $targetCid, $db, 'ربط الكروب', null, true, 5);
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
        exit('OK');
    }

    $msg = $update['message'] ?? ($update['edited_message'] ?? ($update['channel_post'] ?? ($update['edited_channel_post'] ?? null)));
    if (is_array($msg) && isset($msg['chat']['id'])) {
        $chatId = $msg['chat']['id'];
        $msgId = $msg['message_id'] ?? null;
        $text = trim($msg['text'] ?? ($msg['caption'] ?? ''));
        $isOtherBot = !empty($msg['from']['is_bot']);
        $senderName = trim(($msg['from']['first_name'] ?? '') . ' ' . ($msg['from']['last_name'] ?? ''));
        if ($senderName === '' && !empty($msg['from']['username'])) $senderName = '@' . $msg['from']['username'];
        if ($senderName === '' && !empty($msg['sender_chat']['title'])) $senderName = $msg['sender_chat']['title'];
        if ($senderName === '') $senderName = $isOtherBot ? 'بوت آخر' : 'مستخدم';

        $cmdClean = strtolower(trim(preg_replace('/@.+$/', '', $text)));
        if ($cmdClean === '/linnk' && $chatId < 0) {
            sendMsg($token, $chatId, formatGroupStatusText($bot, $chatId), getLinkKeyboard($chatId), $msgId);
            exit('OK');
        }

        $siteOpsGroup = getSiteOpsGroupId($bot);
        if ($chatId < 0 && $siteOpsGroup !== '' && (string)(int)$chatId === (string)(int)$siteOpsGroup) {
            sendCashierBalanceReportToGroup($db, $bot, $chatId, $db, $senderName, $msgId, false, 10);
            exit('OK');
        }
    }
    exit('OK');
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
$isLogged = isset($_COOKIE['admin_auth']) && hash_equals($expectedToken, $_COOKIE['admin_auth']);
$flash = '';

if ($isLogged && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['save_groups']) && isset($_POST['bot_id'])) {
        $b = &getBotById($db, (int)$_POST['bot_id']);
        if ($b) {
            foreach (getGroupSlots() as $info) $b[$info['field']] = trim($_POST[$info['field']] ?? '');
            $b['group_deposits'] = $b['group_shamcash'];
            saveDB($db);
            $flash = "✅ تم حفظ الكروبات";
        }
    }
}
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
        label { display:block; font-size:12.5px; color:var(--muted); margin-bottom:4px; }
        input { width:100%; background:#090d16; border:1px solid #374151; color:#fff; padding:9px 11px; border-radius:9px; margin-bottom:10px; font-size:13.5px; }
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
        <div class="card">تم تحديث <code>api/index.php</code> لفحص رصيد الكاشيرة كل 5–15 ثانية وإرسال التقرير تلقائياً عند وجود فرق فقط دون انتظار رسائل.</div>
    </div>
<?php endif; ?>
</body>
</html>
