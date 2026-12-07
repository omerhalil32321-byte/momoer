<?php
/**
 * مركز البوتات - لوحة إدارة بوتات الكاشيرة (Ichancy)
 * النسخة الكاملة: TiDB Cloud + جسر Python (curl_cffi + moneyStatus: 5) + بحث تكراري ذكي لاستخراج رصيد اللاعب + مصحح أخطاء + مراقبة السرعة
 */

date_default_timezone_set('Asia/Damascus');
header('Content-Type: text/html; charset=utf-8');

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

function getDefaultUserButtonsConfig() {
    return [
        ['key' => 'reg_site',      'label' => 'إنشاء حساب',             'cb' => 'u_reg_site',      'url_field' => '',          'row' => 1, 'enabled' => 1],
        ['key' => 'site_menu',     'label' => 'حساب إيشانسي وشحنه',    'cb' => 'u_site_menu',     'url_field' => '',          'row' => 1, 'enabled' => 1],
        ['key' => 'deposit',       'label' => 'شحن رصيد البوت',         'cb' => 'u_deposit',       'url_field' => '',          'row' => 2, 'enabled' => 1],
        ['key' => 'withdraw',      'label' => 'سحب رصيد البوت',         'cb' => 'u_withdraw',      'url_field' => '',          'row' => 2, 'enabled' => 1],
        ['key' => 'site_in',       'label' => 'شحن حساب الموقع',        'cb' => 'u_site_in',       'url_field' => '',          'row' => 2, 'enabled' => 1],
        ['key' => 'site_out',      'label' => 'سحب من حساب الموقع',      'cb' => 'u_site_out',      'url_field' => '',          'row' => 2, 'enabled' => 1],
        ['key' => 'undo_withdraw', 'label' => 'استرجاع آخر طلب سحب',   'cb' => 'u_undo_withdraw', 'url_field' => '',          'row' => 2, 'enabled' => 1],
        ['key' => 'transfer',      'label' => 'إهداء لصديق',            'cb' => 'u_transfer',      'url_field' => '',          'row' => 2, 'enabled' => 1],
        ['key' => 'gift',          'label' => 'كود هدية',               'cb' => 'u_gift',          'url_field' => '',          'row' => 2, 'enabled' => 1],
        ['key' => 'referrals',     'label' => 'الإحالات',               'cb' => 'u_referrals',     'url_field' => '',          'row' => 2, 'enabled' => 1],
        ['key' => 'offers',        'label' => 'العروض',                 'cb' => 'u_offers',        'url_field' => '',          'row' => 2, 'enabled' => 1],
        ['key' => 'history',       'label' => 'سجل العمليات',           'cb' => 'u_history',       'url_field' => '',          'row' => 2, 'enabled' => 1],
        ['key' => 'support',       'label' => 'راسل الدعم',             'cb' => 'u_support',       'url_field' => '',          'row' => 2, 'enabled' => 1],
        ['key' => 'terms',         'label' => 'الشروط',                 'cb' => 'u_terms',         'url_field' => '',          'row' => 2, 'enabled' => 1],
        ['key' => 'open_site',     'label' => 'افتح إيشانسي',           'cb' => '',                'url_field' => 'site_url',  'row' => 2, 'enabled' => 1],
        ['key' => 'debt',          'label' => 'تعبئة بالدين',           'cb' => 'u_debt',          'url_field' => '',          'row' => 2, 'enabled' => 1],
        ['key' => 'cashback',      'label' => 'كاش باك',                'cb' => 'u_cashback',      'url_field' => '',          'row' => 2, 'enabled' => 1],
        ['key' => 'site_url_2',    'label' => 'الموقع 2',                'cb' => '',                'url_field' => 'site_url_2','row' => 2, 'enabled' => 0],
        ['key' => 'wheel',         'label' => 'عجلة الحظ',              'cb' => 'u_wheel',         'url_field' => '',          'row' => 2, 'enabled' => 1],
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
        'cashier_url' => 'https://agents.ichancy200.com',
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
        'player_email_domain' => 'player.nsp',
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
        foreach ($bot['user_buttons'] as &$ub) {
            $k = $ub['key'] ?? '';
            if (isset($defMap[$k])) {
                $ub['cb'] = $defMap[$k]['cb'];
                $ub['url_field'] = $defMap[$k]['url_field'];
            }
            if (!isset($ub['row']) || !in_array((int)$ub['row'], [1, 2, 3], true)) {
                $ub['row'] = 2;
            }
            $ub['enabled'] = !empty($ub['enabled']) ? 1 : 0;
        }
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
    foreach ($db['bots'] as &$b) {
        if ($b['id'] == $id) {
            normalizeBot($b);
            return $b;
        }
    }
    $null = null;
    return $null;
}

function tgReq($token, $method, $data = []) {
    $ch = curl_init("https://api.telegram.org/bot{$token}/{$method}");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => 10
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    return json_decode($res, true);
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
                CURLOPT_POSTFIELDS => [
                    'chat_id' => $chatId,
                    'photo' => new CURLFile($tmpFile),
                    'caption' => $caption,
                    'parse_mode' => 'HTML'
                ],
                CURLOPT_TIMEOUT => 12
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

function isUserSubscribedToChannel($token, $channelInput, $tgId) {
    $chVal = trim((string)$channelInput);
    if ($chVal === '') return true;
    $chatTarget = $chVal;
    if (preg_match('/t\.me\/([a-zA-Z0-9_]+)/', $chVal, $m)) {
        $chatTarget = '@' . $m[1];
    } elseif (strpos($chatTarget, '@') !== 0 && !preg_match('/^-?\d+$/', $chatTarget)) {
        $chatTarget = '@' . $chatTarget;
    }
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
    if (in_array("{$botId}_{$normRef}", $db['deposit_refs'] ?? [], true)) {
        return true;
    }
    foreach ($db['transactions'] as $tx) {
        if (($tx['bot_id'] ?? 0) == $botId && strtolower(trim((string)($tx['ref_number'] ?? ''))) === $normRef) {
            if (($tx['status'] ?? '') !== 'rejected' && ($tx['status'] ?? '') !== 'cancelled') {
                return true;
            }
        }
    }
    return false;
}

function convertUsdToBotCurrency($bot, $amount, $currency = '') {
    $rate = (float)($bot['usd_rate'] ?? 150);
    if ($rate <= 0) $rate = 150;
    $currUpper = strtoupper(trim((string)$currency));
    if (in_array($currUpper, ['USD', 'USDT', 'USDC'], true)) {
        return round((float)$amount * $rate, 2);
    }
    return (float)$amount;
}

function convertBotCurrencyToUsd($bot, $amount) {
    $rate = (float)($bot['usd_rate'] ?? 150);
    if ($rate <= 0) $rate = 150;
    return round((float)$amount / $rate, 2);
}

function apiSyriaRequest($bot, $method, $queryParams = [], $postFields = [], $isJsonBody = false, $idempotencyKey = '') {
    $apiKey = trim((string)($bot['api_syria_key'] ?? ''));
    if ($apiKey === '') {
        return ['ok' => false, 'http' => 0, 'error' => 'مفتاح API SYRIA غير مضبوط'];
    }
    $baseUrl = rtrim(trim((string)($bot['api_syria_url'] ?? '')) ?: APISYRIA_BASE_URL, '/');
    $url = $baseUrl . (!empty($queryParams) ? ('?' . http_build_query($queryParams)) : '');

    $headers = [
        'X-Api-Key: ' . $apiKey,
        'Accept: application/json'
    ];
    if ($idempotencyKey !== '') {
        $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
    }

    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 14,
        CURLOPT_SSL_VERIFYPEER => false
    ];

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

    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    $json = json_decode($res, true);
    if ($code >= 200 && $code < 300 && is_array($json) && !empty($json['success'])) {
        return ['ok' => true, 'http' => $code, 'data' => $json['data'] ?? [], 'raw' => $json];
    }

    $errMsg = is_array($json) && !empty($json['error']) ? $json['error'] : ($err ?: "HTTP {$code}");
    return ['ok' => false, 'http' => $code, 'error' => $errMsg, 'raw' => $json];
}

function getApiSyriaAccounts($bot) {
    $res = apiSyriaRequest($bot, 'GET', ['resource' => 'accounts', 'action' => 'list']);
    if (!empty($res['ok']) && is_array($res['data'] ?? null)) {
        return $res['data'];
    }
    return [];
}

function buildQrImageUrl($textPayload) {
    $p = trim((string)$textPayload);
    if ($p === '') return '';
    return "https://api.qrserver.com/v1/create-qr-code/?size=300x300&data=" . urlencode($p);
}

function isTxWithinAgeLimit($bot, $dtStr) {
    $maxAgeMin = (float)($bot['ref_check_age_min'] ?? 0);
    if ($maxAgeMin <= 0 || empty($dtStr)) return true;
    $ts = strtotime((string)$dtStr);
    if ($ts === false) return true;
    $ageMinutes = (time() - $ts) / 60;
    return $ageMinutes <= $maxAgeMin;
}

function apiSyriaVerifyTransfer($bot, $refNumber, $verifyMode = 'shamcash', $apiWallet = '', $recipientAddr = '') {
    $refClean = trim((string)$refNumber);
    if ($refClean === '') {
        return ['verified' => false, 'reason' => 'رقم العملية فارغ'];
    }

    $accList = getApiSyriaAccounts($bot);
    $mode = strtolower(trim($verifyMode));
    $walletTarget = trim($apiWallet !== '' ? $apiWallet : $recipientAddr);

    if ($mode === 'usdt') {
        $net = (strpos($walletTarget, '0x') === 0) ? 'bep20' : 'trc20';
        $addr = $walletTarget;
        if ($addr === '') {
            $wList = $accList['usdt-' . $net] ?? ($accList['usdt-bep20'][0]['address'] ?? '');
            $addr = is_array($wList) ? ($wList[0]['address'] ?? '') : $wList;
        }
        if ($addr === '') {
            return ['verified' => false, 'reason' => 'عنوان محفظة USDT غير محدد'];
        }
        $r = apiSyriaRequest($bot, 'GET', [
            'resource' => 'usdt',
            'action'   => 'find_tx',
            'network'  => $net,
            'address'  => $addr,
            'tx'       => $refClean
        ]);
        if (!empty($r['ok']) && !empty($r['data']['transactions'][0])) {
            $txObj = $r['data']['transactions'][0];
            if (!isTxWithinAgeLimit($bot, $txObj['datetime'] ?? '')) {
                return ['verified' => false, 'reason' => 'العملية أقدم من المدة المسموحة'];
            }
            $rawAmt = (float)($txObj['amount'] ?? 0);
            return [
                'verified'     => true,
                'provider'     => 'usdt',
                'raw_amount'   => $rawAmt,
                'raw_currency' => 'USDT',
                'amount'       => convertUsdToBotCurrency($bot, $rawAmt, 'USDT')
            ];
        }
        return ['verified' => false, 'reason' => 'العملية غير واصلة إلى عنوان المحفظة'];
    }

    if ($mode === 'syriatel') {
        $gsm = $walletTarget;
        if ($gsm === '' && !empty($accList['syriatel'][0])) {
            $gsm = $accList['syriatel'][0]['cash_code'] ?: ($accList['syriatel'][0]['gsm'] ?? '');
        }
        if ($gsm === '') {
            return ['verified' => false, 'reason' => 'رقم أو كود سيريتيل كاش غير محدد'];
        }
        $r = apiSyriaRequest($bot, 'GET', [
            'resource' => 'syriatel',
            'action'   => 'find_tx',
            'gsm'      => $gsm,
            'tx'       => $refClean
        ]);
        if (!empty($r['ok']) && !empty($r['data']['found']) && !empty($r['data']['transaction'])) {
            $txObj = $r['data']['transaction'];
            if (!isTxWithinAgeLimit($bot, $txObj['date'] ?? '')) {
                return ['verified' => false, 'reason' => 'الحوالة أقدم من العمر المسموح'];
            }
            $rawAmt = (float)($txObj['amount'] ?? 0);
            return [
                'verified'     => true,
                'provider'     => 'syriatel',
                'raw_amount'   => $rawAmt,
                'raw_currency' => 'SYP',
                'amount'       => $rawAmt
            ];
        }
        return ['verified' => false, 'reason' => 'الحوالة غير واصلة إلى حساب سيريتيل كاش'];
    }

    $addr = $walletTarget;
    if ($addr === '' && !empty($accList['shamcash'][0]['account_address'])) {
        $addr = $accList['shamcash'][0]['account_address'];
    }
    if ($addr === '') {
        return ['verified' => false, 'reason' => 'عنوان محفظة شام كاش غير محدد'];
    }
    $r = apiSyriaRequest($bot, 'GET', [
        'resource'        => 'shamcash',
        'action'          => 'find_tx',
        'account_address' => $addr,
        'tx'              => $refClean
    ]);
    if (!empty($r['ok']) && !empty($r['data']['found']) && !empty($r['data']['transaction'])) {
        $txObj = $r['data']['transaction'];
        if (!isTxWithinAgeLimit($bot, $txObj['datetime'] ?? '')) {
            return ['verified' => false, 'reason' => 'الحوالة أقدم من العمر المسموح'];
        }
        $rawAmt = (float)($txObj['amount'] ?? 0);
        $curr   = strtoupper((string)($txObj['currency'] ?? 'SYP'));
        return [
            'verified'     => true,
            'provider'     => 'shamcash',
            'raw_amount'   => $rawAmt,
            'raw_currency' => $curr,
            'amount'       => convertUsdToBotCurrency($bot, $rawAmt, $curr)
        ];
    }

    return ['verified' => false, 'reason' => 'الحوالة غير واصلة إلى عنوان شام كاش'];
}

function apiSyriaAutoPayout($bot, $walletAddress, $botNetAmount, $methodName = '', $providerHint = '', $existingIdempotencyKey = '') {
    $idemKey = $existingIdempotencyKey ?: generateUuidV4();
    $accList = getApiSyriaAccounts($bot);
    $prov = strtolower(trim($providerHint));
    if ($prov === '') {
        $comb = strtolower($methodName . ' ' . $walletAddress);
        if (strpos($comb, 'syriatel') !== false || strpos($comb, 'سيريتيل') !== false) $prov = 'syriatel';
        else $prov = 'shamcash';
    }

    if ($prov === 'shamcash' && !empty($accList['shamcash'][0]['account_address'])) {
        $srcAddr = $accList['shamcash'][0]['account_address'];
        $useUsd  = (strpos(strtolower($methodName), 'usd') !== false || strpos(strtolower($methodName), 'دولار') !== false);
        $sendAmt = $useUsd ? convertBotCurrencyToUsd($bot, $botNetAmount) : (float)$botNetAmount;
        $curr    = $useUsd ? 'USD' : 'SYP';

        $postData = [
            'idempotency_key' => $idemKey,
            'account_address' => $srcAddr,
            'receive_key'     => trim($walletAddress),
            'amount'          => (string)$sendAmt,
            'currency'        => $curr
        ];
        if (!empty($bot['shamcash_confirm_code'])) {
            $postData['confirm_code'] = (string)$bot['shamcash_confirm_code'];
        }

        $res = apiSyriaRequest($bot, 'POST', ['resource' => 'shamcash', 'action' => 'transfer'], $postData, false, $idemKey);
        if (!empty($res['ok'])) {
            return ['ok' => true, 'idempotency_key' => $idemKey, 'sent_amount' => $sendAmt, 'currency' => $curr];
        }
        return ['ok' => false, 'uncertain' => true, 'idempotency_key' => $idemKey, 'error' => $res['error'] ?? 'تعذر تأكيد تحويل شام كاش'];
    }

    if ($prov === 'syriatel' && !empty($accList['syriatel'][0]['gsm']) && !empty($bot['syriatel_pin'])) {
        $srcGsm  = !empty($accList['syriatel'][0]['cash_code']) ? $accList['syriatel'][0]['cash_code'] : $accList['syriatel'][0]['gsm'];
        $sendAmt = (float)$botNetAmount;

        $postData = [
            'idempotency_key' => $idemKey,
            'gsm'             => $srcGsm,
            'to_gsm'          => trim($walletAddress),
            'amount'          => (string)$sendAmt,
            'pin_code'        => (string)$bot['syriatel_pin']
        ];

        $res = apiSyriaRequest($bot, 'POST', ['resource' => 'syriatel', 'action' => 'transfer_cash'], $postData, false, $idemKey);
        if (!empty($res['ok'])) {
            return ['ok' => true, 'idempotency_key' => $idemKey, 'sent_amount' => $sendAmt, 'currency' => 'SYP'];
        }
        return ['ok' => false, 'uncertain' => true, 'idempotency_key' => $idemKey, 'error' => $res['error'] ?? 'تعذر تأكيد تحويل سيريتيل كاش'];
    }

    return ['ok' => false, 'uncertain' => false, 'idempotency_key' => $idemKey, 'error' => 'تحقق من ربط الحساب أو PIN في API SYRIA'];
}

function fmtSettingVal($val) {
    $num = (float)$val;
    if (floor($num) == $num) {
        return number_format((int)$num);
    }
    return rtrim(rtrim(number_format($num, 2, '.', ','), '0'), '.');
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
    if ($targetChatId !== '') {
        $txt .= "🆔 آيدي الكروب الحالي: <code>{$targetChatId}</code>\n";
    }
    $txt .= "\n";

    foreach ($slots as $key => $info) {
        $val = trim((string)($bot[$info['field']] ?? ''));
        if ($val === '' && $key === 'group_shamcash') {
            $val = trim((string)($bot['group_deposits'] ?? ''));
        }
        $txt .= "📌 <b>{$info['label']}</b>\n";
        if ($val !== '') {
            $txt .= "✅ <code>{$val}</code>\n\n";
        } else {
            $txt .= "❌ غير مربوط\n\n";
        }
    }

    $txt .= "ℹ️ للربط: ارفع البوت مشرف بالكروب، واكتب جوّاه <code>/link</code> واختار دوره.\n";
    $txt .= "الكروب اللي مو مربوط بتوصل رسايله لخاص الأدمن الأساسي.";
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

function sendGroupAlert(&$db, $bot, $slotKey, $text, $kb = null) {
    $slots = getGroupSlots();
    $field = $slots[$slotKey]['field'] ?? $slotKey;
    $target = trim((string)($bot[$field] ?? ''));

    if ($target === '' && $slotKey === 'group_shamcash') {
        $target = trim((string)($bot['group_deposits'] ?? ''));
    }
    if ($target === '' && in_array($slotKey, ['group_shamcash', 'group_usdt'])) {
        $target = trim((string)($bot['group_deposits'] ?? ''));
    }

    if ($target !== '') {
        return sendMsg($bot['token'], $target, $text, $kb);
    }

    $admins = $bot['admins'] ?? [];
    if (!empty($admins)) {
        return sendMsg($bot['token'], $admins[0], "⚠️ <i>(كروب غير مربوط — وصلت لخاص الأدمن)</i>\n\n" . $text, $kb);
    }
    return null;
}

function setState(&$db, $botId, $tgId, $step, $temp = []) {
    $db['states']["{$botId}_{$tgId}"] = ['step' => $step, 'temp' => $temp];
    saveDB($db);
}

function getState($db, $botId, $tgId) {
    return $db['states']["{$botId}_{$tgId}"] ?? ['step' => '', 'temp' => []];
}

function recordSpeedLog(&$db, $botId, $opLabel, $elapsedMs, $statusLabel) {
    if (!is_array($db['speed_logs'] ?? null)) {
        $db['speed_logs'] = [];
    }
    $db['speed_logs'][] = [
        'bot_id' => $botId,
        'op' => $opLabel,
        'ms' => (int)$elapsedMs,
        'status' => $statusLabel,
        'time' => date('H:i:s')
    ];
    if (count($db['speed_logs']) > 40) {
        $db['speed_logs'] = array_slice($db['speed_logs'], -40);
    }
}

function recordErrorLog(&$db, $botId, $endpoint, $playerId, $errMsg) {
    if (!is_array($db['error_logs'] ?? null)) {
        $db['error_logs'] = [];
    }
    $db['error_logs'][] = [
        'bot_id'   => (int)$botId,
        'endpoint' => (string)$endpoint,
        'player'   => (string)$playerId,
        'error'    => mb_substr((string)$errMsg, 0, 180),
        'time'     => date('H:i:s')
    ];
    if (count($db['error_logs']) > 40) {
        $db['error_logs'] = array_slice($db['error_logs'], -40);
    }
}

function searchBalanceRecursive($node, &$foundCurr) {
    if (!is_array($node)) return null;
    if ($foundCurr === '' && isset($node['currencyCode']) && is_string($node['currencyCode']) && $node['currencyCode'] !== '') {
        $foundCurr = $node['currencyCode'];
    } elseif ($foundCurr === '' && isset($node['currency']) && is_string($node['currency']) && $node['currency'] !== '') {
        $foundCurr = $node['currency'];
    }

    $balKeys = ['balance', 'availablebalance', 'currentbalance', 'playerbalance', 'amount', 'money', 'funds'];
    foreach ($node as $k => $v) {
        if (is_string($k) && in_array(strtolower($k), $balKeys, true) && (is_int($v) || is_float($v) || (is_string($v) && is_numeric($v)))) {
            return (float)$v;
        }
    }

    foreach ($node as $v) {
        if (is_array($v)) {
            $sub = searchBalanceRecursive($v, $foundCurr);
            if ($sub !== null) return $sub;
        }
    }
    return null;
}

function extractBalanceFromPayload($data) {
    if (!is_array($data)) return [null, ''];
    $curr = '';
    $bal = searchBalanceRecursive($data, $curr);
    return [$bal, $curr];
}

function resolveAlertTargetChat($bot) {
    $t = trim((string)($bot['group_alerts'] ?? ''));
    if ($t !== '') return $t;
    $admins = $bot['admins'] ?? [];
    return !empty($admins) ? (string)$admins[0] : '';
}

function siteBridgeCall(&$bot, $endpoint, $payload = [], &$dbRef = null, $opLabel = '') {
    if (empty($bot['cashier_user']) || empty($bot['cashier_pass'])) {
        return ['ok' => false, 'network_lost' => false, 'error' => 'بيانات الكاشيرة غير مضبوطة'];
    }
    $bridgeUrl = rtrim(BASE_URL, '/') . '/api/cashier';
    $reqBody = [
        'cashier_url'   => $bot['cashier_url'] ?: 'https://agents.ichancy200.com',
        'cashier_user'  => $bot['cashier_user'],
        'cashier_pass'  => $bot['cashier_pass'],
        'endpoint'      => $endpoint,
        'payload'       => $payload,
        'proxy_url'     => $bot['proxy_url'] ?? '',
        'bot_token'     => $bot['token'] ?? '',
        'alert_chat_id' => resolveAlertTargetChat($bot)
    ];

    $t0 = microtime(true);
    $ch = curl_init($bridgeUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($reqBody),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => 25,
        CURLOPT_SSL_VERIFYPEER => false
    ]);
    $raw = curl_exec($ch);
    $curlErr = curl_error($ch);
    curl_close($ch);

    $parsed = json_decode($raw, true);
    $ms = isset($parsed['elapsed_ms']) && is_numeric($parsed['elapsed_ms'])
        ? (int)$parsed['elapsed_ms']
        : (int)((microtime(true) - $t0) * 1000);

    if (is_array($parsed)) {
        $isOk = !empty($parsed['ok']);
        if ($dbRef !== null && $opLabel !== '') {
            recordSpeedLog($dbRef, $bot['id'], $opLabel, $ms, $isOk ? 'ناجح' : (!empty($parsed['network_lost']) ? 'انقطاع' : 'مرفوض'));
        }
        if (!$isOk && $dbRef !== null) {
            recordErrorLog($dbRef, $bot['id'], $endpoint, (string)($payload['playerId'] ?? ''), (string)($parsed['error'] ?? 'خطأ غير معروف'));
        }
        $parsed['elapsed_ms'] = $ms;
        return $parsed;
    }

    $errStr = $curlErr ?: 'انقطع الاتصال بجسر الكاشيرة';
    if ($dbRef !== null && $opLabel !== '') {
        recordSpeedLog($dbRef, $bot['id'], $opLabel, $ms, 'انقطاع');
        recordErrorLog($dbRef, $bot['id'], $endpoint, (string)($payload['playerId'] ?? ''), $errStr);
    }
    return ['ok' => false, 'network_lost' => true, 'elapsed_ms' => $ms, 'error' => $errStr];
}

function siteReadAgentWallet(&$bot, &$dbRef = null) {
    $r = siteBridgeCall($bot, 'Agent/getAgentWallet', [], $dbRef, 'رصيد الكاشيرة');
    if (!empty($r['ok']) && is_array($r['data'] ?? null)) {
        [$bal] = extractBalanceFromPayload($r['data']);
        if ($bal !== null) {
            return $bal;
        }
    }
    return null;
}

function siteReadPlayerInfo(&$bot, $u, &$dbRef = null) {
    $idsToTry = [];
    if (!empty($u['site_player_id'])) $idsToTry[] = (string)$u['site_player_id'];
    if (!empty($u['site_username']) && !in_array((string)$u['site_username'], $idsToTry, true)) {
        $idsToTry[] = (string)$u['site_username'];
    }

    $lastErr = 'معرف اللاعب غير متوفر';
    foreach ($idsToTry as $pid) {
        $r = siteBridgeCall($bot, 'Player/getPlayerBalanceById', ['playerId' => $pid], $dbRef, 'رصيد اللاعب');
        if (!empty($r['ok']) && is_array($r['data'] ?? null)) {
            [$bal, $curr] = extractBalanceFromPayload($r['data']);
            if ($bal !== null) {
                return [
                    'ok'       => true,
                    'balance'  => $bal,
                    'currency' => $curr !== '' ? $curr : ($bot['currency'] ?: 'NPS'),
                    'error'    => ''
                ];
            }
            $lastErr = 'لم يُعثر على حقل الرصيد في رد الكاشيرة';
        } else {
            $lastErr = (string)($r['error'] ?? 'تعذر قراءة رصيد اللاعب');
        }
        if ($dbRef !== null) {
            recordErrorLog($dbRef, $bot['id'], 'Player/getPlayerBalanceById', $pid, $lastErr);
        }
    }

    return [
        'ok'       => false,
        'balance'  => null,
        'currency' => ($bot['currency'] ?: 'NPS'),
        'error'    => $lastErr
    ];
}

function getPlayerSiteLiveBalance(&$bot, $u) {
    if (empty($u['site_username']) && empty($u['site_player_id'])) {
        return null;
    }
    $info = siteReadPlayerInfo($bot, $u);
    if (!empty($info['ok']) && $info['balance'] !== null) {
        return fmtSettingVal($info['balance']);
    }
    return '—';
}

function testCashierConnectionDetailed(&$bot, &$dbRef = null) {
    if (empty($bot['cashier_user']) || empty($bot['cashier_pass'])) {
        return [
            'ok' => false,
            'status_label' => 'فاشل ❌',
            'reason' => 'بيانات الكاشيرة غير مكتملة'
        ];
    }
    $r = siteBridgeCall($bot, 'Agent/getAgentWallet', [], $dbRef, 'فحص الكاشيرة');
    if (!empty($r['ok'])) {
        [$bal] = extractBalanceFromPayload($r['data'] ?? []);
        return [
            'ok' => true,
            'status_label' => 'ناجح ✅',
            'balance' => $bal !== null ? fmtSettingVal($bal) : 'متصل',
            'ms' => $r['elapsed_ms'] ?? 0,
            'reason' => 'الاتصال بالكاشيرة شغال بنجاح'
        ];
    }
    return [
        'ok' => false,
        'status_label' => 'فاشل ❌',
        'ms' => $r['elapsed_ms'] ?? 0,
        'reason' => (string)($r['error'] ?? 'تعذر الاتصال بالكاشيرة')
    ];
}

function siteDepositFromBot(&$db, &$bot, &$user, $botId, $chatId, $tgId, $fullName, $botAmt) {
    $token = $bot['token'];
    $curBal = (float)($user['balance'] ?? 0);
    if ($botAmt <= 0 || $curBal < $botAmt) {
        sendMsg($token, $chatId, "❌ رصيدك في البوت غير كافٍ.");
        return;
    }

    $user['balance'] = $curBal - $botAmt;
    saveDB($db);

    sendMsg($token, $chatId, "⏳ جاري…");
    $beforeCashier = siteReadAgentWallet($bot, $db);

    $rate = (float)($bot['site_transfer_rate'] ?? 1);
    if ($rate <= 0) $rate = 1;
    $siteAmt = round($botAmt * $rate, 2);

    $pInfo = siteReadPlayerInfo($bot, $user, $db);
    $beforePlayerBal = $pInfo['balance'];
    $currency = !empty($pInfo['currency']) ? $pInfo['currency'] : ($bot['currency'] ?: 'NPS');
    $playerId = $user['site_player_id'] ?: $user['site_username'];

    $depRes = siteBridgeCall($bot, 'Player/depositToPlayer', [
        'amount'       => $siteAmt,
        'playerId'     => $playerId,
        'currencyCode' => $currency,
        'currency'     => $currency,
        'moneyStatus'  => 5
    ], $db, 'شحن موقع');

    if (!empty($depRes['ok'])) {
        $db['transactions'][] = [
            'id' => $db['next_tx_id']++, 'bot_id' => $botId, 'tg_id' => $tgId, 'user_name' => $fullName,
            'type' => 'site_in', 'amount' => $siteAmt, 'net_amount' => $siteAmt, 'status' => 'approved', 'date' => date('Y-m-d H:i')
        ];
        saveDB($db);

        sendMsg($token, $chatId, "✅ تم الشحن", getUserMainKeyboard($bot, $user));

        $afterCashier = siteReadAgentWallet($bot, $db);
        $xStr = ($beforeCashier !== null) ? fmtSettingVal($beforeCashier) : '—';
        $yStr = ($afterCashier !== null) ? fmtSettingVal($afterCashier) : '—';
        sendGroupAlert($db, $bot, 'group_site_ops', "⚡ <b>شحن حساب الموقع</b>\n👤 {$fullName} (<code>{$tgId}</code>)\n🎮 الحساب: <code>{$user['site_username']}</code>\n💵 المبلغ: <b>" . fmtSettingVal($siteAmt) . "</b>\n🏦 رصيد الكاشيرة: قبل <code>{$xStr}</code> ← بعد <code>{$yStr}</code>");
        return;
    }

    if (empty($depRes['network_lost'])) {
        $user['balance'] = (float)($user['balance'] ?? 0) + $botAmt;
        saveDB($db);
        sendMsg($token, $chatId, "❌ رفض الموقع الشحن وتم إرجاع المبلغ إلى رصيدك: " . htmlspecialchars((string)($depRes['error'] ?? '')), getUserMainKeyboard($bot, $user));
        return;
    }

    $isConfirmed = false;
    if ($beforePlayerBal !== null && !empty($depRes['poll_balances']) && is_array($depRes['poll_balances'])) {
        foreach ($depRes['poll_balances'] as $pBal) {
            if (abs(((float)$pBal - $beforePlayerBal) - $siteAmt) <= 0.05) {
                $isConfirmed = true;
                break;
            }
        }
    }

    if ($isConfirmed) {
        $db['transactions'][] = [
            'id' => $db['next_tx_id']++, 'bot_id' => $botId, 'tg_id' => $tgId, 'user_name' => $fullName,
            'type' => 'site_in', 'amount' => $siteAmt, 'net_amount' => $siteAmt, 'status' => 'approved', 'date' => date('Y-m-d H:i')
        ];
        saveDB($db);
        sendMsg($token, $chatId, "✅ تم الشحن", getUserMainKeyboard($bot, $user));
        $afterCashier = siteReadAgentWallet($bot, $db);
        $xStr = ($beforeCashier !== null) ? fmtSettingVal($beforeCashier) : '—';
        $yStr = ($afterCashier !== null) ? fmtSettingVal($afterCashier) : '—';
        sendGroupAlert($db, $bot, 'group_site_ops', "⚡ <b>شحن حساب الموقع</b>\n👤 {$fullName} (<code>{$tgId}</code>)\n🎮 الحساب: <code>{$user['site_username']}</code>\n💵 المبلغ: <b>" . fmtSettingVal($siteAmt) . "</b>\n🏦 رصيد الكاشيرة: قبل <code>{$xStr}</code> ← بعد <code>{$yStr}</code>");
        return;
    }

    $user['balance'] = (float)($user['balance'] ?? 0) + $botAmt;
    saveDB($db);
    sendMsg($token, $chatId, "❌ تعذر تأكيد عملية الشحن بسبب انقطاع الاتصال وتم إرجاع المبلغ إلى رصيدك.", getUserMainKeyboard($bot, $user));
    sendGroupAlert($db, $bot, 'group_alerts', "⚠️ <b>إخفاق تأكيد شحن موقع</b>\nتم إرجاع المبلغ للزبون، يرجى فحص حساب اللاعب على الموقع.\n👤 {$fullName} (<code>{$tgId}</code>)\n🎮 الحساب: <code>{$user['site_username']}</code>\n💵 المبلغ: <b>" . fmtSettingVal($siteAmt) . "</b>");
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
        sendMsg($token, $chatId, "❌ أدخل مبلغاً صحيحاً.");
        return;
    }

    $rate = (float)($bot['site_transfer_rate'] ?? 1);
    if ($rate <= 0) $rate = 1;
    $converted = $siteAmt / $rate;
    $feePct = (float)($bot['site_withdraw_fee_pct'] ?? 0);
    $netToBot = round($converted - ($converted * ($feePct / 100)), 2);

    sendMsg($token, $chatId, "⏳ جاري…");

    $beforeCashier = siteReadAgentWallet($bot, $db);
    $pInfo = siteReadPlayerInfo($bot, $user, $db);
    $beforePlayerBal = $pInfo['balance'];
    $currency = !empty($pInfo['currency']) ? $pInfo['currency'] : ($bot['currency'] ?: 'NPS');

    if ($beforePlayerBal !== null && $beforePlayerBal < $siteAmt) {
        sendMsg($token, $chatId, "❌ رصيدك على الموقع (" . fmtSettingVal($beforePlayerBal) . ") أقل من المبلغ المطلوب سحبه (" . fmtSettingVal($siteAmt) . ").", getUserMainKeyboard($bot, $user));
        return;
    }

    $playerId = $user['site_player_id'] ?: $user['site_username'];
    $witRes = siteBridgeCall($bot, 'Player/withdrawFromPlayer', [
        'amount'       => -abs((float)$siteAmt),
        'playerId'     => $playerId,
        'currencyCode' => $currency,
        'currency'     => $currency,
        'moneyStatus'  => 5
    ], $db, 'سحب موقع');

    if (!empty($witRes['ok'])) {
        $user['balance'] = (float)($user['balance'] ?? 0) + $netToBot;
        $user['last_site_out_ts'] = time();
        $db['transactions'][] = [
            'id' => $db['next_tx_id']++, 'bot_id' => $botId, 'tg_id' => $tgId, 'user_name' => $fullName,
            'type' => 'site_out', 'amount' => $siteAmt, 'net_amount' => $netToBot, 'status' => 'approved', 'date' => date('Y-m-d H:i')
        ];
        saveDB($db);

        sendMsg($token, $chatId, "✅ تم السحب وإضافة <b>" . fmtSettingVal($netToBot) . "</b> إلى رصيدك في البوت.", getUserMainKeyboard($bot, $user));

        $afterCashier = siteReadAgentWallet($bot, $db);
        $xStr = ($beforeCashier !== null) ? fmtSettingVal($beforeCashier) : '—';
        $yStr = ($afterCashier !== null) ? fmtSettingVal($afterCashier) : '—';
        sendGroupAlert($db, $bot, 'group_site_ops', "💸 <b>سحب من حساب الموقع</b>\n👤 {$fullName} (<code>{$tgId}</code>)\n🎮 الحساب: <code>{$user['site_username']}</code>\n💵 المبلغ: <b>" . fmtSettingVal($siteAmt) . "</b>\n🏦 رصيد الكاشيرة: قبل <code>{$xStr}</code> ← بعد <code>{$yStr}</code>");
        return;
    }

    if (empty($witRes['network_lost'])) {
        sendMsg($token, $chatId, "❌ رفض الموقع طلب السحب ولم تتم إضافة أي رصيد للبوت: " . htmlspecialchars((string)($witRes['error'] ?? '')), getUserMainKeyboard($bot, $user));
        return;
    }

    $isConfirmed = false;
    if ($beforePlayerBal !== null && !empty($witRes['poll_balances']) && is_array($witRes['poll_balances'])) {
        foreach ($witRes['poll_balances'] as $pBal) {
            if (abs(($beforePlayerBal - (float)$pBal) - $siteAmt) <= 0.05) {
                $isConfirmed = true;
                break;
            }
        }
    }

    if ($isConfirmed) {
        $user['balance'] = (float)($user['balance'] ?? 0) + $netToBot;
        $user['last_site_out_ts'] = time();
        $db['transactions'][] = [
            'id' => $db['next_tx_id']++, 'bot_id' => $botId, 'tg_id' => $tgId, 'user_name' => $fullName,
            'type' => 'site_out', 'amount' => $siteAmt, 'net_amount' => $netToBot, 'status' => 'approved', 'date' => date('Y-m-d H:i')
        ];
        saveDB($db);
        sendMsg($token, $chatId, "✅ تم السحب وإضافة <b>" . fmtSettingVal($netToBot) . "</b> إلى رصيدك في البوت.", getUserMainKeyboard($bot, $user));
        $afterCashier = siteReadAgentWallet($bot, $db);
        $xStr = ($beforeCashier !== null) ? fmtSettingVal($beforeCashier) : '—';
        $yStr = ($afterCashier !== null) ? fmtSettingVal($afterCashier) : '—';
        sendGroupAlert($db, $bot, 'group_site_ops', "💸 <b>سحب من حساب الموقع</b>\n👤 {$fullName} (<code>{$tgId}</code>)\n🎮 الحساب: <code>{$user['site_username']}</code>\n💵 المبلغ: <b>" . fmtSettingVal($siteAmt) . "</b>\n🏦 رصيد الكاشيرة: قبل <code>{$xStr}</code> ← بعد <code>{$yStr}</code>");
        return;
    }

    $txId = $db['next_tx_id']++;
    $db['transactions'][] = [
        'id' => $txId, 'bot_id' => $botId, 'tg_id' => $tgId, 'user_name' => $fullName,
        'type' => 'site_out', 'amount' => $siteAmt, 'net_amount' => $netToBot,
        'status' => 'pending', 'needs_site_check' => 1, 'date' => date('Y-m-d H:i')
    ];
    saveDB($db);
    sendMsg($token, $chatId, "⏳ تم تحويل طلب السحب رقم <b>#{$txId}</b> إلى المراجعة المعلقة بسبب انقطاع الاتصال.", getUserMainKeyboard($bot, $user));
    sendGroupAlert($db, $bot, 'group_alerts', "⚠️ تأكد من الموقع قبل القبول\nطلب سحب معلق <b>#{$txId}</b>\n👤 {$fullName} (<code>{$tgId}</code>)\n🎮 الحساب: <code>{$user['site_username']}</code>\n💵 المبلغ: <b>" . fmtSettingVal($siteAmt) . "</b>");
}

function buildSiteMenuPayload(&$bot, &$user, &$dbRef = null) {
    $hasAcc = !empty($user['site_username']);
    if ($hasAcc) {
        $pInfo = siteReadPlayerInfo($bot, $user, $dbRef);
        if (!empty($pInfo['ok']) && $pInfo['balance'] !== null) {
            $siteBalDisplay = "<b>" . fmtSettingVal($pInfo['balance']) . "</b>";
        } else {
            $errDetail = htmlspecialchars((string)($pInfo['error'] ?? 'غير متوفر'));
            $siteBalDisplay = "<i>غير متوفر ({$errDetail})</i>";
        }
        $kb = ['inline_keyboard' => [
            [['text' => '⚡ شحن حساب الموقع', 'callback_data' => 'u_site_in'], ['text' => '⚡ شحن كل الرصيد', 'callback_data' => 'u_site_in_all']],
            [['text' => '💸 سحب من الموقع', 'callback_data' => 'u_site_out'], ['text' => '💸 سحب كل الرصيد', 'callback_data' => 'u_site_out_all']],
            [['text' => '🔄 تحديث رصيد الموقع', 'callback_data' => 'u_site_menu'], ['text' => '🔙 رجوع', 'callback_data' => 'u_home']]
        ]];
        $text = "🎮 <b>حساب إيشانسي وشحنه</b>\n\n👤 حسابك: <code>{$user['site_username']}</code>\n🌐 رصيدك الحالي على الموقع: {$siteBalDisplay}\n💰 رصيد البوت: <b>" . number_format((float)($user['balance'] ?? 0)) . "</b>";
        return ['text' => $text, 'kb' => $kb];
    }

    $kb = ['inline_keyboard' => [
        [['text' => '🆕 إنشاء حساب إيشانسي', 'callback_data' => 'u_reg_site']],
        [['text' => '🔙 رجوع', 'callback_data' => 'u_home']]
    ]];
    $text = "🎮 <b>حساب إيشانسي وشحنه</b>\n\n👤 حسابك: غير مسجل\n💰 رصيد البوت: <b>" . number_format((float)($user['balance'] ?? 0)) . "</b>";
    return ['text' => $text, 'kb' => $kb];
}

function buildAllPlayersText(&$db, &$bot, $pageNum = 0, $fetchLiveSiteBal = false) {
    $botId = $bot['id'];
    $list = [];
    foreach ($db['users'] as $u) {
        if (($u['bot_id'] ?? 0) == $botId) {
            $list[] = $u;
        }
    }
    $total = count($list);
    if ($total === 0) {
        return [
            'text' => "🔍 <b>فحص كل اللاعبين</b>\n\nلا يوجد لاعبين مسجلين في البوت حالياً.",
            'page' => 0,
            'pages' => 1
        ];
    }

    $perPage = 12;
    $pages = max(1, (int)ceil($total / $perPage));
    $p = max(0, min($pages - 1, (int)$pageNum));
    $slice = array_slice($list, $p * $perPage, $perPage);

    $modeTag = $fetchLiveSiteBal ? " (مع رصيد الموقع الحالي)" : "";
    $txt = "🔍 <b>فحص كل اللاعبين{$modeTag}</b> — صفحة (" . ($p + 1) . "/{$pages}) • العدد: <b>{$total}</b>\n";
    $txt .= "━━━━━━━━━━━━━━━━━━━━\n";

    $startIdx = ($p * $perPage) + 1;
    foreach ($slice as $i => $u) {
        $num = $startIdx + $i;
        $name = htmlspecialchars($u['full_name'] ?: ($u['username'] ?: 'مستخدم'));
        $tgId = htmlspecialchars((string)($u['tg_id'] ?? ''));
        $botBal = number_format((float)($u['balance'] ?? 0));
        $siteAcc = trim((string)($u['site_username'] ?? ''));

        $txt .= "{$num}. <b>{$name}</b> | <code>{$tgId}</code>\n";
        $txt .= "   💰 رصيد البوت: <b>{$botBal}</b>";
        if ($siteAcc !== '') {
            $txt .= " | 🎮 الموقع: <code>" . htmlspecialchars($siteAcc) . "</code>";
            if ($fetchLiveSiteBal) {
                $liveSiteBal = getPlayerSiteLiveBalance($bot, $u);
                $txt .= " (رصيد الموقع: <b>{$liveSiteBal}</b>)";
            }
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
    if ($pageNum > 0) {
        $liveFlag = $fetchLiveSiteBal ? '1' : '0';
        $navRow[] = ['text' => '◀️ السابق', 'callback_data' => "aplayers_p_" . ($pageNum - 1) . "_{$liveFlag}"];
    }
    if ($pageNum < ($pages - 1)) {
        $liveFlag = $fetchLiveSiteBal ? '1' : '0';
        $navRow[] = ['text' => 'التالي ▶️', 'callback_data' => "aplayers_p_" . ($pageNum + 1) . "_{$liveFlag}"];
    }
    if (!empty($navRow)) {
        $kbRows[] = $navRow;
    }

    $kbRows[] = [
        ['text' => '🔄 فحص أرصدة الموقع الحالية', 'callback_data' => "aplayers_p_{$pageNum}_1"]
    ];
    $kbRows[] = [['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']];
    return ['inline_keyboard' => $kbRows];
}

function buildMoneyReportText(&$db, $bot, $periodKey = 'today', $customDays = 0) {
    $botId = $bot['id'];
    $now = time();
    $cutoffTs = 0;
    $periodLabel = 'اليوم';

    if ($periodKey === 'today') {
        $cutoffTs = strtotime(date('Y-m-d 00:00:00'));
        $periodLabel = 'اليوم';
    } elseif ($periodKey === '7d') {
        $cutoffTs = $now - (7 * 86400);
        $periodLabel = 'آخر 7 أيام';
    } elseif ($periodKey === '30d') {
        $cutoffTs = $now - (30 * 86400);
        $periodLabel = 'آخر 30 يوم';
    } elseif ($periodKey === 'custom_days' && $customDays > 0) {
        $cutoffTs = $now - ($customDays * 86400);
        $periodLabel = "آخر {$customDays} يوم";
    } elseif ($periodKey === 'all') {
        $cutoffTs = 0;
        $periodLabel = 'الكل';
    }

    $depApprovedAmt = 0; $depApprovedCnt = 0;
    $depRejectedAmt = 0; $depRejectedCnt = 0;
    $witApprovedAmt = 0; $witApprovedCnt = 0;
    $witNetSentAmt  = 0;
    $witFeesAmt     = 0;
    $siteInAmt      = 0; $siteInCnt = 0;
    $siteOutAmt     = 0; $siteOutCnt = 0;
    $siteOutFeesAmt = 0;
    $bonusesAmt     = 0; $bonusesCnt = 0;
    $pendingCnt     = 0;

    foreach ($db['transactions'] as $t) {
        if (($t['bot_id'] ?? 0) != $botId) continue;
        $txTs = strtotime((string)($t['date'] ?? ''));
        $inRange = ($cutoffTs === 0) || ($txTs !== false && $txTs >= $cutoffTs);

        if (($t['status'] ?? '') === 'pending' && $inRange) {
            $pendingCnt++;
        }

        if (!$inRange) continue;

        $type = $t['type'] ?? '';
        $st   = $t['status'] ?? '';
        $amt  = (float)($t['amount'] ?? 0);
        $net  = (float)($t['net_amount'] ?? $amt);

        if ($type === 'deposit') {
            if ($st === 'approved') {
                $depApprovedAmt += $amt;
                $depApprovedCnt++;
                $bVal = max(0, $net - $amt);
                if ($bVal > 0) {
                    $bonusesAmt += $bVal;
                    $bonusesCnt++;
                }
            } elseif ($st === 'rejected') {
                $depRejectedAmt += $amt;
                $depRejectedCnt++;
            }
        } elseif ($type === 'withdraw') {
            if ($st === 'approved') {
                $witApprovedAmt += $amt;
                $witNetSentAmt  += $net;
                $witFeesAmt     += max(0, $amt - $net);
                $witApprovedCnt++;
            }
        } elseif ($type === 'site_in') {
            if ($st === 'approved') {
                $siteInAmt += $amt;
                $siteInCnt++;
            }
        } elseif ($type === 'site_out') {
            if ($st === 'approved') {
                $siteOutAmt += $amt;
                $siteOutFeesAmt += max(0, $amt - $net);
                $siteOutCnt++;
            }
        }
    }

    $totalUsers = 0;
    $newUsers = 0;
    $totalBalances = 0;
    foreach ($db['users'] as $u) {
        if (($u['bot_id'] ?? 0) != $botId) continue;
        $totalUsers++;
        $totalBalances += (float)($u['balance'] ?? 0);
        $jTs = strtotime((string)($u['joined_at'] ?? ''));
        if ($cutoffTs === 0 || ($jTs !== false && $jTs >= $cutoffTs)) {
            $newUsers++;
        }
    }

    $netCash = $depApprovedAmt - $witApprovedAmt;
    $siteNet = $siteInAmt - $siteOutAmt;
    $totalBotIn = $depApprovedAmt + $bonusesAmt;

    return "📊 <b>حركة الأموال — {$periodLabel}</b>\n"
        . "━━━━━━━━━━━━━━━━━━━━\n"
        . "📥 الإيداعات المقبولة: <b>" . number_format($depApprovedAmt) . "</b> — {$depApprovedCnt}\n"
        . "❌ إيداعات مرفوضة: <b>" . number_format($depRejectedAmt) . "</b> — {$depRejectedCnt}\n"
        . "📤 السحوبات المقبولة: <b>" . number_format($witApprovedAmt) . "</b> — {$witApprovedCnt}\n"
        . "💸 عمولات السحب: <b>" . number_format($witFeesAmt) . "</b>\n"
        . "📈 الصافي (إيداع - سحب): <b>" . number_format($netCash) . "</b>\n\n"
        . "⬆️ تعبئة حسابات الموقع: <b>" . number_format($siteInAmt) . "</b> — {$siteInCnt}\n"
        . "⬇️ سحب من الموقع: <b>" . number_format($siteOutAmt) . "</b> — {$siteOutCnt}\n"
        . "⚖️ صافي الموقع (تعبئة - سحب): <b>" . number_format($siteNet) . "</b>\n"
        . "💸 عمولات سحب الموقع: <b>" . number_format($siteOutFeesAmt) . "</b>\n\n"
        . "🎁 بونصات: <b>" . number_format($bonusesAmt) . "</b> — {$bonusesCnt}\n"
        . "👥 أرباح إحالة موزعة: <b>0</b> — 0\n"
        . "↩️ أرباح إحالة مخصومة/ممسوحة: <b>0</b> — 0\n"
        . "🎟️ أكواد هدايا: <b>0</b> — 0\n"
        . "🔄 إهداءات بين المستخدمين: <b>0</b> — 0\n"
        . "🛠️ تعديلات الإدارة بالبوت: +<b>0</b> / -<b>0</b>\n"
        . "🛠️ خصم الإدارة من الموقع: <b>0</b> — 0\n\n"
        . "📥 إجمالي دخول أرصدة البوت (إيداعات + بونصات): <b>" . number_format($totalBotIn) . "</b>\n"
        . "📤 إجمالي السحب مع العمولة: <b>" . number_format($witApprovedAmt) . "</b>\n"
        . "📤 إجمالي السحب بدون عمولة (الواصل للزبائن): <b>" . number_format($witNetSentAmt) . "</b>\n\n"
        . "👤 مستخدمين جدد: <b>{$newUsers}</b> (الكل: <b>{$totalUsers}</b>)\n"
        . "⏳ طلبات معلقة بالفترة: <b>{$pendingCnt}</b>\n"
        . "💰 مجموع أرصدة البوت الآن: <b>" . number_format($totalBalances) . "</b>\n"
        . "🎯 أرباح إحالة معلقة الآن: <b>0</b>";
}

function getMoneyStatsKeyboard($activePeriod = 'today', $customDays = 0) {
    $tLbl = ($activePeriod === 'today') ? '• اليوم' : 'اليوم';
    $wLbl = ($activePeriod === '7d') ? '• آخر 7 أيام' : 'آخر 7 أيام';
    $mLbl = ($activePeriod === '30d') ? '• آخر 30 يوم' : 'آخر 30 يوم';
    $aLbl = ($activePeriod === 'all') ? '• الكل' : 'الكل';
    $dLbl = ($activePeriod === 'custom_days' && $customDays > 0) ? "• آخر {$customDays} يوم" : '📅 أيام ماضية';

    return ['inline_keyboard' => [
        [['text' => $tLbl, 'callback_data' => 'amoney_p_today'], ['text' => $wLbl, 'callback_data' => 'amoney_p_7d']],
        [['text' => $mLbl, 'callback_data' => 'amoney_p_30d'], ['text' => $aLbl, 'callback_data' => 'amoney_p_all']],
        [['text' => $dLbl, 'callback_data' => 'amoney_p_days']],
        [['text' => '🔍 فحص كل اللاعبين', 'callback_data' => 'a_all_players']],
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
        if (count($line) === 2) {
            $kbRows[] = $line;
            $line = [];
        }
    }
    if (!empty($line)) {
        $kbRows[] = $line;
    }

    if ($selectedIdx >= 0 && isset($btns[$selectedIdx])) {
        $visBtn = empty($btns[$selectedIdx]['enabled']) ? '👁️ إظهار المحدد' : '🙈 إخفاء المحدد';
        $kbRows[] = [
            ['text' => $visBtn, 'callback_data' => "ubtn_tog_{$selectedIdx}"],
            ['text' => '❌ إلغاء التحديد', 'callback_data' => 'a_btn_order']
        ];
    }

    $kbRows[] = [
        ['text' => '♻️ الترتيب الافتراضي', 'callback_data' => 'ubtn_reset'],
        ['text' => '👀 معاينة القائمة', 'callback_data' => 'ubtn_preview']
    ];
    $kbRows[] = [['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']];
    return ['inline_keyboard' => $kbRows];
}

function getBulkMenuKeyboard($step = 'menu', $actionKey = '') {
    if ($step === 'confirm1') {
        return ['inline_keyboard' => [
            [['text' => '⚠️ تأكيد أول (1/2) — تنفيذ العملية', 'callback_data' => "abulk_c2_{$actionKey}"]],
            [['text' => '❌ إلغاء', 'callback_data' => 'a_bulk_menu']]
        ]];
    }
    if ($step === 'confirm2') {
        return ['inline_keyboard' => [
            [['text' => '🚨 تأكيد نهائي (2/2) — نفّذ الآن', 'callback_data' => "abulk_run_{$actionKey}"]],
            [['text' => '❌ إلغاء', 'callback_data' => 'a_bulk_menu']]
        ]];
    }
    return ['inline_keyboard' => [
        [['text' => 'أرصدة كل لاعبين الكاشيرة (حتى يلي مش عالبوت)', 'callback_data' => 'abulk_c1_cashier_all']],
        [['text' => '🌐 سحب كل أرصدة الموقع (حسابات البوت)', 'callback_data' => 'abulk_c1_site_out_all']],
        [['text' => '💰 سحب كل أرصدة البوت', 'callback_data' => 'abulk_c1_bot_bal_all']],
        [['text' => '🗑️ حذف كل حسابات الموقع', 'callback_data' => 'abulk_c1_clear_site_all']],
        [['text' => '🔍 فحص كامل بقائمتين', 'callback_data' => 'abulk_c1_full_check']],
        [['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']]
    ]];
}

function executeBulkAction(&$db, &$bot, $actionKey) {
    $botId = $bot['id'];
    if ($actionKey === 'cashier_all') {
        $res = siteBridgeCall($bot, 'Player/getPlayers', ['page' => 1, 'pageSize' => 50], $db, 'قائمة لاعبي الكاشيرة');
        $items = $res['data']['result']['items'] ?? ($res['data']['items'] ?? []);
        if (empty($items)) {
            $txt = "📋 <b>أرصدة لاعبين الكاشيرة</b>\n\n";
            $c = 0;
            foreach ($db['users'] as $u) {
                if (($u['bot_id'] ?? 0) == $botId && !empty($u['site_username'])) {
                    $c++;
                    $txt .= "{$c}. <code>" . htmlspecialchars($u['site_username']) . "</code> (ID: <code>{$u['tg_id']}</code>)\n";
                }
            }
            return $c > 0 ? $txt : "ℹ️ لم يتم العثور على لاعبين في الكاشيرة حالياً.";
        }
        $txt = "📋 <b>أرصدة كل لاعبين الكاشيرة</b>\n\n";
        foreach ($items as $i => $pl) {
            $n = $i + 1;
            $lg = htmlspecialchars((string)($pl['login'] ?? ($pl['username'] ?? '-')));
            $bl = htmlspecialchars((string)($pl['balance'] ?? '0'));
            $txt .= "{$n}. <code>{$lg}</code> — الرصيد: <b>{$bl}</b>\n";
        }
        return $txt;
    }

    if ($actionKey === 'site_out_all') {
        $moved = 0; $totalMoved = 0;
        $beforeBal = siteReadAgentWallet($bot, $db);
        foreach ($db['users'] as &$u) {
            if (($u['bot_id'] ?? 0) != $botId || empty($u['site_username'])) continue;
            $pInfo = siteReadPlayerInfo($bot, $u, $db);
            $sBal = (float)($pInfo['balance'] ?? 0);
            if ($sBal > 0) {
                $wRes = siteBridgeCall($bot, 'Player/withdrawFromPlayer', [
                    'amount'       => -abs($sBal),
                    'playerId'     => $u['site_player_id'] ?: $u['site_username'],
                    'currencyCode' => $pInfo['currency'] ?: ($bot['currency'] ?: 'NPS'),
                    'currency'     => $pInfo['currency'] ?: ($bot['currency'] ?: 'NPS'),
                    'moneyStatus'  => 5
                ], $db, 'سحب جماعي موقع');
                if (!empty($wRes['ok'])) {
                    $u['balance'] = (float)($u['balance'] ?? 0) + $sBal;
                    $moved++;
                    $totalMoved += $sBal;
                }
            }
        }
        $afterBal = siteReadAgentWallet($bot, $db);
        saveDB($db);
        $xStr = ($beforeBal !== null) ? fmtSettingVal($beforeBal) : '—';
        $yStr = ($afterBal !== null) ? fmtSettingVal($afterBal) : '—';
        return "🌐 <b>سحب كل أرصدة الموقع (حسابات البوت)</b>\n\n✅ تم السحب من <b>{$moved}</b> حساب\n💵 المبلغ: <b>" . number_format($totalMoved) . "</b>\n🏦 رصيد الكاشيرة: قبل <code>{$xStr}</code> ← بعد <code>{$yStr}</code>";
    }

    if ($actionKey === 'bot_bal_all') {
        $cnt = 0; $sum = 0;
        foreach ($db['users'] as &$u) {
            if (($u['bot_id'] ?? 0) == $botId) {
                $bVal = (float)($u['balance'] ?? 0);
                if ($bVal > 0) {
                    $sum += $bVal;
                    $cnt++;
                    $u['balance'] = 0;
                }
            }
        }
        saveDB($db);
        return "💰 <b>سحب كل أرصدة البوت</b>\n\n✅ تم تصفير رصيد <b>{$cnt}</b> مستخدم\n💵 المبلغ: <b>" . number_format($sum) . "</b>";
    }

    if ($actionKey === 'clear_site_all') {
        $cnt = 0;
        foreach ($db['users'] as &$u) {
            if (($u['bot_id'] ?? 0) == $botId && !empty($u['site_username'])) {
                $u['site_username'] = '';
                $u['site_password'] = '';
                $u['site_player_id'] = '';
                $cnt++;
            }
        }
        saveDB($db);
        return "🗑️ <b>حذف كل حسابات الموقع</b>\n\n✅ تم فك وحذف ربط الموقع عن <b>{$cnt}</b> مستخدم.";
    }

    if ($actionKey === 'full_check') {
        $withSite = []; $withoutSite = [];
        foreach ($db['users'] as $u) {
            if (($u['bot_id'] ?? 0) != $botId) continue;
            $line = "• <b>" . htmlspecialchars($u['full_name'] ?: $u['tg_id']) . "</b> (<code>{$u['tg_id']}</code>) | رصيد: <b>" . number_format((float)($u['balance'] ?? 0)) . "</b>";
            if (!empty($u['site_username'])) {
                $withSite[] = $line . " | <code>" . htmlspecialchars($u['site_username']) . "</code>";
            } else {
                $withoutSite[] = $line;
            }
        }
        $t1 = "🔍 <b>القائمة 1 — أصحاب حسابات الموقع (" . count($withSite) . ")</b>\n\n" . (empty($withSite) ? "لا يوجد" : implode("\n", array_slice($withSite, 0, 25)));
        $t2 = "🔍 <b>القائمة 2 — بدون حساب موقع (" . count($withoutSite) . ")</b>\n\n" . (empty($withoutSite) ? "لا يوجد" : implode("\n", array_slice($withoutSite, 0, 25)));
        return $t1 . "\n\n━━━━━━━━━━━━━━━━━━━━\n\n" . $t2;
    }

    return "تم التنفيذ.";
}

function processTransactionDecision(&$db, &$bot, &$tx, $act) {
    $botId = $bot['id'];
    $token = $bot['token'];
    $txId  = $tx['id'];
    $uKey  = "{$botId}_{$tx['tg_id']}";
    $prov  = $tx['provider'] ?? 'shamcash';
    $notifyUser = !empty($bot['notify_user_decisions']);

    if ($act === 'approve') {
        $tx['status'] = 'approved';
        if ($tx['type'] === 'deposit') {
            if (isset($db['users'][$uKey])) {
                $db['users'][$uKey]['balance'] += $tx['net_amount'];
                $db['users'][$uKey]['deposits_count'] = ($db['users'][$uKey]['deposits_count'] ?? 0) + 1;
            }
            if ($notifyUser) {
                sendMsg($token, $tx['tg_id'], "✅ تمت الموافقة على إيداعك رقم <b>#{$txId}</b> وإضافة <b>" . number_format($tx['net_amount']) . "</b> إلى رصيدك.");
            }
            sendGroupAlert($db, $bot, $prov === 'usdt' ? 'group_usdt' : 'group_shamcash', "📊 <b>تقرير إيداع مقبول #{$txId}</b>\n💳 الطريقة: <b>" . htmlspecialchars($tx['method_name'] ?? '') . "</b>\n👤 {$tx['user_name']} (<code>{$tx['tg_id']}</code>)\n💰 المبلغ: <b>" . number_format($tx['amount']) . "</b>\n🎁 الصافي المضاف: <b>" . number_format($tx['net_amount']) . "</b>\n🧾 رقم العملية: <code>" . htmlspecialchars($tx['ref_number'] ?? '') . "</code>");
            return ['ok' => true, 'msg' => "✅ تم قبول الإيداع #{$txId}"];
        } elseif ($tx['type'] === 'site_in') {
            if ($notifyUser) {
                sendMsg($token, $tx['tg_id'], "✅ تم تأكيد وقبول طلب شحن الموقع رقم <b>#{$txId}</b>.");
            }
            return ['ok' => true, 'msg' => "✅ تم قبول شحن الموقع #{$txId}"];
        } elseif ($tx['type'] === 'site_out') {
            if (isset($db['users'][$uKey])) {
                $db['users'][$uKey]['balance'] = (float)($db['users'][$uKey]['balance'] ?? 0) + (float)($tx['net_amount'] ?? $tx['amount']);
            }
            if ($notifyUser) {
                sendMsg($token, $tx['tg_id'], "✅ تم تأكيد وقبول طلب سحب الموقع رقم <b>#{$txId}</b> وإضافة <b>" . number_format($tx['net_amount'] ?? $tx['amount']) . "</b> لرصيدك.");
            }
            return ['ok' => true, 'msg' => "✅ تم قبول سحب الموقع #{$txId}"];
        } else {
            if (!empty($tx['auto_verify']) && !empty($bot['auto_payout_syria']) && !empty($tx['wallet'])) {
                if (($tx['payout_status'] ?? '') === 'sent_auto') {
                    return ['ok' => true, 'msg' => "✅ تم صرف السحب #{$txId} مسبقاً"];
                }
                $idem = $tx['idempotency_key'] ?? generateUuidV4();
                $tx['idempotency_key'] = $idem;

                $payRes = apiSyriaAutoPayout($bot, $tx['wallet'], $tx['net_amount'], $tx['method_name'] ?? '', $prov, $idem);
                if (!empty($payRes['ok'])) {
                    $tx['payout_status'] = 'sent_auto';
                    $sentInfo = isset($payRes['sent_amount']) ? fmtSettingVal($payRes['sent_amount']) . " " . ($payRes['currency'] ?? '') : fmtSettingVal($tx['net_amount']);
                    if ($notifyUser) {
                        sendMsg($token, $tx['tg_id'], "✅ تمت الموافقة وتحويل مبلغ السحب الصافي <b>{$sentInfo}</b> إلى محفظتك (<code>" . htmlspecialchars($tx['wallet']) . "</code>) تلقائياً.");
                    }
                    sendGroupAlert($db, $bot, 'group_withdraws', "📊 <b>تقرير سحب تلقائي #{$txId}</b>\n💳 الطريقة: <b>" . htmlspecialchars($tx['method_name'] ?? '') . "</b>\n👤 {$tx['user_name']} (<code>{$tx['tg_id']}</code>)\n💸 المحوّل: <b>{$sentInfo}</b>\n💳 المحفظة: <code>" . htmlspecialchars($tx['wallet']) . "</code>");
                    return ['ok' => true, 'msg' => "✅ تم قبول وصرف السحب #{$txId} تلقائياً"];
                } else {
                    $tx['payout_status'] = 'uncertain_manual';
                    if ($notifyUser) {
                        sendMsg($token, $tx['tg_id'], "✅ تمت الموافقة على طلب السحب رقم <b>#{$txId}</b> وسيتم تأكيد التحويل إلى محفظتك.");
                    }
                    sendGroupAlert($db, $bot, 'group_alerts', "⚠️ <b>تقرير سحب غير مؤكد #{$txId} (بدون تكرار)</b>\n💳 الطريقة: <b>" . htmlspecialchars($tx['method_name'] ?? '') . "</b>\n👤 {$tx['user_name']} (<code>{$tx['tg_id']}</code>)\nالسبب: " . htmlspecialchars($payRes['error'] ?? '') . "\n💳 المحفظة: <code>" . htmlspecialchars($tx['wallet']) . "</code>");
                    return ['ok' => true, 'msg' => "✅ تم قبول السحب #{$txId} (النتيجة غير مؤكدة — بانتظار المراجعة اليدوية)"];
                }
            }
            if ($notifyUser) {
                sendMsg($token, $tx['tg_id'], "✅ تم تنفيذ طلب السحب رقم <b>#{$txId}</b>.");
            }
            sendGroupAlert($db, $bot, 'group_withdraws', "📊 <b>تقرير سحب مقبول #{$txId}</b>\n💳 الطريقة: <b>" . htmlspecialchars($tx['method_name'] ?? '') . "</b>\n👤 {$tx['user_name']} (<code>{$tx['tg_id']}</code>)\n💰 الصافي: <b>" . number_format($tx['net_amount']) . "</b>\n💳 المحفظة: <code>" . htmlspecialchars($tx['wallet'] ?? '') . "</code>");
            return ['ok' => true, 'msg' => "✅ تم قبول السحب #{$txId}"];
        }
    } else {
        $tx['status'] = 'rejected';
        if ($tx['type'] === 'withdraw' && isset($db['users'][$uKey])) {
            $db['users'][$uKey]['balance'] += $tx['amount'];
        } elseif ($tx['type'] === 'site_in' && isset($db['users'][$uKey])) {
            $rate = (float)($bot['site_transfer_rate'] ?? 1);
            if ($rate <= 0) $rate = 1;
            $db['users'][$uKey]['balance'] += ((float)($tx['amount'] ?? 0) / $rate);
        }
        if ($notifyUser) {
            sendMsg($token, $tx['tg_id'], "❌ تم رفض طلبك رقم <b>#{$txId}</b>.");
        }
        sendGroupAlert($db, $bot, 'group_alerts', "❌ <b>تقرير طلب مرفوض #{$txId}</b>\nالنوع: " . htmlspecialchars($tx['type'] ?? '') . "\n👤 {$tx['user_name']} (<code>{$tx['tg_id']}</code>)\n💰 المبلغ: <b>" . number_format($tx['amount']) . "</b>");
        return ['ok' => true, 'msg' => "❌ تم رفض الطلب #{$txId}"];
    }
}

function getUserMainKeyboard($bot, $user = []) {
    $hasSiteAcc = !empty($user['site_username']);
    $rowsMap = [1 => [], 2 => [], 3 => []];

    foreach ($bot['user_buttons'] ?? [] as $ub) {
        if (empty($ub['enabled'])) continue;
        $key = $ub['key'] ?? '';
        if ($key === 'reg_site' && $hasSiteAcc) continue;
        if (in_array($key, ['site_in', 'site_out'], true) && !$hasSiteAcc) continue;

        $rowNum = (int)($ub['row'] ?? 2);
        if (!isset($rowsMap[$rowNum])) $rowNum = 2;

        $lbl = trim((string)($ub['label'] ?? 'زر'));
        if ($lbl === '') continue;

        if (!empty($ub['url_field'])) {
            $uVal = trim((string)($bot[$ub['url_field']] ?? ''));
            if ($uVal === '') continue;
            $rowsMap[$rowNum][] = ['text' => $lbl, 'url' => $uVal];
        } elseif (!empty($ub['cb'])) {
            $rowsMap[$rowNum][] = ['text' => $lbl, 'callback_data' => $ub['cb']];
        }
    }

    foreach ($bot['custom_buttons'] ?? [] as $cIdx => $cbBtn) {
        $cLbl = trim((string)($cbBtn['label'] ?? ''));
        if ($cLbl !== '') {
            $rowsMap[2][] = ['text' => $cLbl, 'callback_data' => "ucust_{$cIdx}"];
        }
    }

    if (!empty($bot['dev_btn_enabled'])) {
        $devContact = trim((string)($bot['dev_contact'] ?? 'https://t.me/telegram'));
        if ($devContact !== '') {
            if (strpos($devContact, 'http') !== 0) {
                $devContact = (strpos($devContact, '+') === 0) ? "https://wa.me/" . ltrim($devContact, '+') : "https://t.me/" . ltrim($devContact, '@');
            }
            $rowsMap[3][] = ['text' => ($bot['dev_btn_name'] ?: 'مبرمج بوتات'), 'url' => $devContact];
        }
    }

    $inlineKb = [];
    foreach ([1, 2, 3] as $rNum) {
        $line = [];
        foreach ($rowsMap[$rNum] as $btnItem) {
            $line[] = $btnItem;
            if (count($line) === 2) {
                $inlineKb[] = $line;
                $line = [];
            }
        }
        if (!empty($line)) {
            $inlineKb[] = $line;
        }
    }

    return ['inline_keyboard' => $inlineKb];
}

function getAdminMainKeyboard($bot) {
    $statusTxt = !empty($bot['is_active']) ? '🟢 البوت شغال (تبديل)' : '🔴 البوت متوقف (تبديل)';
    return ['inline_keyboard' => [
        [['text' => '⏳ الطلبات المعلقة', 'callback_data' => 'a_pending'], ['text' => '📊 حركة الأموال', 'callback_data' => 'a_money']],
        [['text' => '💰 أرباح الإحالات', 'callback_data' => 'a_refs'], ['text' => '🔍 فحص كل اللاعبين', 'callback_data' => 'a_all_players']],
        [['text' => '📢 إذاعة', 'callback_data' => 'a_broadcast'], ['text' => '👤 فحص مستخدم', 'callback_data' => 'a_check_user']],
        [['text' => '📌 عمليات جماعية على كل الزباين', 'callback_data' => 'a_bulk_menu']],
        [['text' => '📝 النصوص والروابط', 'callback_data' => 'a_texts'], ['text' => '⚙️ الإعدادات والعمولات', 'callback_data' => 'a_settings']],
        [['text' => '📤 طرق السحب', 'callback_data' => 'a_withdraw_methods'], ['text' => '💳 حسابات الإيداع', 'callback_data' => 'a_deposit_methods']],
        [['text' => '👥 الكروبات', 'callback_data' => 'a_groups'], ['text' => '🔌 فحص الكاشيرة', 'callback_data' => 'a_check_cashier']],
        [['text' => '✏️ أسماء الأزرار', 'callback_data' => 'a_btn_names'], ['text' => '🔢 ترتيب الأزرار', 'callback_data' => 'a_btn_order']],
        [['text' => '🎁 أكواد الهدايا', 'callback_data' => 'a_gifts']],
        [['text' => $statusTxt, 'callback_data' => 'a_toggle_bot']],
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
        $data = $cb['data'] ?? '';
        $chatId = $cb['message']['chat']['id'];
        $msgId = $cb['message']['message_id'];
        $tgId = $cb['from']['id'];
        $uKey = "{$botId}_{$tgId}";
        if (!isset($db['users'][$uKey])) {
            $db['users'][$uKey] = [
                'bot_id' => $botId, 'tg_id' => $tgId, 'username' => $cb['from']['username'] ?? '',
                'full_name' => trim(($cb['from']['first_name'] ?? '') . ' ' . ($cb['from']['last_name'] ?? '')),
                'balance' => 0, 'debt' => 0, 'deposits_count' => 0, 'site_username' => '', 'site_password' => '',
                'site_player_id' => '', 'referred_by' => 0, 'joined_at' => date('Y/n/j')
            ];
        }
        $user = &$db['users'][$uKey];

        if (!empty($bot['force_channel_check']) && !empty($bot['force_channel']) && !$isAdmin($tgId)) {
            if (!isUserSubscribedToChannel($token, $bot['force_channel'], $tgId)) {
                $chUrl = trim((string)($bot['force_channel_url'] ?? ''));
                if ($chUrl === '' && strpos(trim($bot['force_channel']), '@') === 0) {
                    $chUrl = 'https://t.me/' . ltrim(trim($bot['force_channel']), '@');
                }
                $kbSub = $chUrl !== '' ? ['inline_keyboard' => [[['text' => '📢 اشترك في القناة', 'url' => $chUrl]]]] : null;
                sendMsg($token, $chatId, "⚠️ يرجى الاشتراك في القناة أولاً حتى تتمكن من استخدام البوت:\n<code>" . htmlspecialchars($bot['force_channel']) . "</code>", $kbSub);
                tgReq($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id']]);
                exit('OK');
            }
        }

        if (preg_match('/^abulk_(c1|c2|run)_([a-z0-9_]+)$/', $data, $m) && $isAdmin($tgId)) {
            $stage = $m[1];
            $actKey = $m[2];
            if ($stage === 'c1') {
                editMsg($token, $chatId, $msgId, "⚠️ <b>تأكيد أول (1/2)</b>\nهل أنت متأكد من تنفيذ العملية الجماعية على كل زبائن البوت؟\nℹ️ لا يصل للزبائن أي إشعار.", getBulkMenuKeyboard('confirm1', $actKey));
            } elseif ($stage === 'c2') {
                editMsg($token, $chatId, $msgId, "🚨 <b>تأكيد نهائي (2/2)</b>\nاضغط على الزر أدناه لتنفيذ العملية الآن على كل زبائن البوت دفعة واحدة.", getBulkMenuKeyboard('confirm2', $actKey));
            } else {
                $outTxt = executeBulkAction($db, $bot, $actKey);
                editMsg($token, $chatId, $msgId, $outTxt, [['inline_keyboard' => [[['text' => '🔙 عمليات جماعية', 'callback_data' => 'a_bulk_menu']]]]['inline_keyboard']]);
            }
            tgReq($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id']]);
            exit('OK');
        }

        if (preg_match('/^aplayers_p_(\d+)_(0|1)$/', $data, $m) && $isAdmin($tgId)) {
            $pNum = (int)$m[1];
            $liveFlag = ($m[2] === '1');
            $resP = buildAllPlayersText($db, $bot, $pNum, $liveFlag);
            editMsg($token, $chatId, $msgId, $resP['text'], getAllPlayersKeyboard($resP['page'], $resP['pages'], $liveFlag));
            tgReq($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id']]);
            exit('OK');
        }

        if (preg_match('/^amoney_p_(today|7d|30d|all|days)$/', $data, $m) && $isAdmin($tgId)) {
            $pMode = $m[1];
            if ($pMode === 'days') {
                setState($db, $botId, $tgId, 'await_admin_stats_days');
                sendMsg($token, $chatId, "📅 أرسل عدد الأيام الماضية المطلوب عرض الإحصائيات لها (مثال: <code>14</code> أو <code>45</code>):");
            } else {
                editMsg($token, $chatId, $msgId, buildMoneyReportText($db, $bot, $pMode), getMoneyStatsKeyboard($pMode));
            }
            tgReq($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id']]);
            exit('OK');
        }

        if (preg_match('/^ubtn_(pick|tog|reset|preview)(?:_(\d+))?$/', $data, $m) && $isAdmin($tgId)) {
            $act = $m[1];
            $idx = isset($m[2]) ? (int)$m[2] : -1;
            $btns = &$bot['user_buttons'];
            $cnt = count($btns);
            $st = getState($db, $botId, $tgId);
            $pickedIdx = ($st['step'] === 'btn_swap_pick') ? (int)($st['temp']['idx'] ?? -1) : -1;

            if ($act === 'pick' && $idx >= 0 && $idx < $cnt) {
                if ($pickedIdx < 0) {
                    setState($db, $botId, $tgId, 'btn_swap_pick', ['idx' => $idx]);
                    editMsg($token, $chatId, $msgId, "🔢 تم تحديد الزر: <b>" . htmlspecialchars($btns[$idx]['label'] ?? '') . "</b>\nالآن اضغط على الزر الآخر لنقله مكانه وتبديلهما تلقائياً:", getButtonOrderSwapKeyboard($bot, $idx));
                } elseif ($pickedIdx === $idx) {
                    setState($db, $botId, $tgId, '');
                    editMsg($token, $chatId, $msgId, "🔢 <b>ترتيب الأزرار</b>\nاضغط على زر لتحديده ثم اضغط على الزر الذي تريد تبديل مكانه معه:", getButtonOrderSwapKeyboard($bot, -1));
                } else {
                    $tmp = $btns[$pickedIdx];
                    $btns[$pickedIdx] = $btns[$idx];
                    $btns[$idx] = $tmp;
                    setState($db, $botId, $tgId, '');
                    saveDB($db);
                    editMsg($token, $chatId, $msgId, "✅ تم تبديل مكان الزرين تلقائياً!", getButtonOrderSwapKeyboard($bot, -1));
                }
            } elseif ($act === 'tog' && $idx >= 0 && $idx < $cnt) {
                $btns[$idx]['enabled'] = empty($btns[$idx]['enabled']) ? 1 : 0;
                setState($db, $botId, $tgId, '');
                saveDB($db);
                editMsg($token, $chatId, $msgId, "🔢 <b>ترتيب الأزرار</b>\nاضغط على زر لتحديده ثم اضغط على الزر الآخر لتبديل مكانهما تلقائياً:", getButtonOrderSwapKeyboard($bot, -1));
            } elseif ($act === 'reset') {
                $bot['user_buttons'] = getDefaultUserButtonsConfig();
                setState($db, $botId, $tgId, '');
                saveDB($db);
                editMsg($token, $chatId, $msgId, "♻️ تم استعادة الترتيب الافتراضي للأزرار.", getButtonOrderSwapKeyboard($bot, -1));
            } elseif ($act === 'preview') {
                sendMsg($token, $chatId, "👀 <b>معاينة قائمة المستخدم الحالية:</b>", getUserMainKeyboard($bot, $user));
            }
            tgReq($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id']]);
            exit('OK');
        }

        if (preg_match('/^ucust_(\d+)$/', $data, $m)) {
            $cIdx = (int)$m[1];
            $cBtn = $bot['custom_buttons'][$cIdx] ?? null;
            if ($cBtn) {
                $rep = trim((string)($cBtn['reply'] ?? ''));
                sendMsg($token, $chatId, $rep !== '' ? $rep : "تم اختيار: <b>" . htmlspecialchars($cBtn['label'] ?? '') . "</b>");
            }
            tgReq($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id']]);
            exit('OK');
        }

        if (preg_match('/^lnk_(group_[a-z_]+)_(-?\d+)$/', $data, $m)) {
            if (!$isAdmin($tgId)) {
                tgReq($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id'], 'text' => 'هذا الأمر للمشرفين فقط.', 'show_alert' => true]);
                exit('OK');
            }
            $slotKey = $m[1];
            $targetCid = $m[2];
            $slots = getGroupSlots();
            if (isset($slots[$slotKey])) {
                $field = $slots[$slotKey]['field'];
                $bot[$field] = $targetCid;
                if ($slotKey === 'group_shamcash') {
                    $bot['group_deposits'] = $targetCid;
                }
                saveDB($db);
                editMsg($token, $chatId, $msgId, formatGroupStatusText($bot, $targetCid), getLinkKeyboard($targetCid));
                tgReq($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id'], 'text' => '✅ تم ربط الكروب بـ: ' . $slots[$slotKey]['label']]);
            }
            exit('OK');
        }
        elseif (preg_match('/^lnk_unlink_(-?\d+)$/', $data, $m)) {
            if (!$isAdmin($tgId)) {
                tgReq($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id'], 'text' => 'هذا الأمر للمشرفين فقط.', 'show_alert' => true]);
                exit('OK');
            }
            $targetCid = $m[1];
            foreach (getGroupSlots() as $info) {
                $f = $info['field'];
                if ((string)($bot[$f] ?? '') === (string)$targetCid) {
                    $bot[$f] = '';
                }
            }
            if ((string)($bot['group_deposits'] ?? '') === (string)$targetCid) {
                $bot['group_deposits'] = '';
            }
            saveDB($db);
            editMsg($token, $chatId, $msgId, formatGroupStatusText($bot, $targetCid), getLinkKeyboard($targetCid));
            tgReq($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id'], 'text' => '🗑️ تم إلغاء ربط هذا الكروب']);
            exit('OK');
        }

        if (preg_match('/^adel_site_(\d+)$/', $data, $m) && $isAdmin($tgId)) {
            $targetUid = $m[1];
            $tKey = "{$botId}_{$targetUid}";
            if (isset($db['users'][$tKey])) {
                $oldAcc = $db['users'][$tKey]['site_username'] ?? '';
                $db['users'][$tKey]['site_username'] = '';
                $db['users'][$tKey]['site_password'] = '';
                $db['users'][$tKey]['site_player_id'] = '';
                saveDB($db);
                editMsg($token, $chatId, $msgId, "✅ تم حذف حساب الموقع (<code>" . htmlspecialchars($oldAcc) . "</code>) للمستخدم <code>{$targetUid}</code>. يمكنه الآن إنشاء حساب جديد.", ['inline_keyboard' => [[['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']]]]);
                sendMsg($token, $targetUid, "ℹ️ قام الأدمن بحذف حساب إيشانسي المرتبط بحسابك، يمكنك الآن إنشاء حساب جديد من البوت.");
            }
            tgReq($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id']]);
            exit('OK');
        }

        if (preg_match('/^udep_pm_(\d+)$/', $data, $m)) {
            $pmIdx = (int)$m[1];
            $pm = $bot['payment_methods'][$pmIdx] ?? null;
            if ($pm && !empty($pm['active'])) {
                $addr = trim((string)($pm['address'] ?? ''));
                $pmRate = ($pm['rate_pct'] !== null && $pm['rate_pct'] !== '') ? (float)$pm['rate_pct'] : (float)($bot['deposit_bonus_pct'] ?? 0);
                $autoVerify = !empty($pm['auto_verify']) ? 1 : 0;
                $verifyMode = $pm['verify_mode'] ?? 'manual';
                $apiWallet  = trim((string)($pm['api_wallet'] ?? $addr));
                $pmMinAmt   = (float)($pm['min_amt'] ?? ($bot['min_deposit'] ?? 0));
                $instr      = trim((string)($pm['instructions'] ?? ''));

                setState($db, $botId, $tgId, 'await_deposit_ref', [
                    'pm_name'     => $pm['name'],
                    'pm_rate'     => $pmRate,
                    'auto_verify' => $autoVerify,
                    'verify_mode' => $verifyMode,
                    'api_wallet'  => $apiWallet,
                    'pm_addr'     => $addr,
                    'pm_min_amt'  => $pmMinAmt
                ]);

                $cap = "💳 <b>{$pm['name']}</b>";
                if ($addr !== '') $cap .= "\n📥 رقم / عنوان الاستلام:\n<code>" . htmlspecialchars($addr) . "</code>";
                $cap .= "\n🎁 البونص: <b>{$pmRate}%</b> • 💵 سعر الدولار: <b>" . fmtSettingVal($bot['usd_rate'] ?? 150) . "</b>";
                if ($instr !== '') {
                    $cap .= "\n📌 " . htmlspecialchars($instr);
                } else {
                    $cap .= "\nأرسل الآن <b>رقم العملية</b>:";
                }

                sendMethodCardToUser($token, $chatId, $pm, $cap);
            }
            tgReq($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id']]);
            exit('OK');
        }
        elseif (preg_match('/^uwit_pm_(\d+)$/', $data, $m)) {
            $pmIdx = (int)$m[1];
            $pm = $bot['payment_methods'][$pmIdx] ?? null;
            if ($pm && !empty($pm['active'])) {
                $st = getState($db, $botId, $tgId);
                $amt = (float)($st['temp']['amt'] ?? 0);
                $pmFee = ($pm['rate_pct'] !== null && $pm['rate_pct'] !== '') ? (float)$pm['rate_pct'] : (float)($bot['withdraw_fee_pct'] ?? 0);
                $autoVerify = !empty($pm['auto_verify']) ? 1 : 0;
                $verifyMode = $pm['verify_mode'] ?? 'manual';
                $instr      = trim((string)($pm['instructions'] ?? ''));

                setState($db, $botId, $tgId, 'await_withdraw_wallet', [
                    'amt'         => $amt,
                    'pm_name'     => $pm['name'],
                    'pm_fee'      => $pmFee,
                    'auto_verify' => $autoVerify,
                    'verify_mode' => $verifyMode
                ]);
                $txtW = "📤 <b>سحب عبر {$pm['name']}</b>\n💸 العمولة: <b>{$pmFee}%</b>";
                if ($instr !== '') $txtW .= "\n📌 " . htmlspecialchars($instr);
                $txtW .= "\n\nأرسل الآن رقم المحفظة / الحساب لاستلام السحب:";
                sendMsg($token, $chatId, $txtW);
            }
            tgReq($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id']]);
            exit('OK');
        }

        if ($data === 'u_site_in_all') {
            if (empty($user['site_username'])) {
                sendMsg($token, $chatId, "❌ ليس لديك حساب إيشانسي مسجل بعد.");
            } elseif (($user['balance'] ?? 0) <= 0) {
                sendMsg($token, $chatId, "❌ رصيدك في البوت 0.");
            } else {
                $amt = (float)$user['balance'];
                $minSiteIn = (float)($bot['min_site_deposit'] ?? 0);
                if ($amt < $minSiteIn) {
                    sendMsg($token, $chatId, "❌ رصيدك أقل من الحد الأدنى لشحن الموقع (" . fmtSettingVal($minSiteIn) . ").");
                } else {
                    siteDepositFromBot($db, $bot, $user, $botId, $chatId, $tgId, $user['full_name'] ?: '', $amt);
                }
            }
            tgReq($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id']]);
            exit('OK');
        }
        elseif ($data === 'u_site_out_all') {
            if (empty($user['site_username'])) {
                sendMsg($token, $chatId, "❌ ليس لديك حساب إيشانسي مسجل بعد.");
            } else {
                $pInfo = siteReadPlayerInfo($bot, $user, $db);
                $siteBal = (float)($pInfo['balance'] ?? 0);
                if (empty($pInfo['ok']) || $siteBal <= 0) {
                    sendMsg($token, $chatId, "❌ لا يوجد رصيد متاح للسحب في حسابك بالموقع.");
                } else {
                    siteWithdrawToBot($db, $bot, $user, $botId, $chatId, $tgId, $user['full_name'] ?: '', $siteBal);
                }
            }
            tgReq($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id']]);
            exit('OK');
        }

        if ($data === 'u_home') {
            setState($db, $botId, $tgId, '');
            $bal = number_format($user['balance'] ?? 0);
            $wMsg = trim((string)($bot['welcome_msg'] ?? "منور البوت ياملك 👋\nاضغط على الأزرار لتنفيذ طلبك"));
            editMsg($token, $chatId, $msgId, "{$wMsg}\n\n💰 رصيدك: <b>{$bal}</b>\n🆔 ID: <code>{$tgId}</code>", getUserMainKeyboard($bot, $user));
        }
        elseif ($data === 'u_site_menu') {
            $mPayload = buildSiteMenuPayload($bot, $user, $db);
            saveDB($db);
            editMsg($token, $chatId, $msgId, $mPayload['text'], $mPayload['kb']);
        }
        elseif ($data === 'u_reg_site') {
            if (!empty($user['site_username'])) {
                sendMsg($token, $chatId, "❌ لديك حساب إيشانسي مسجل مسبقاً (<code>{$user['site_username']}</code>) ولا يمكن إنشاء أكثر من حساب.");
            } else {
                setState($db, $botId, $tgId, 'await_reg_user');
                sendMsg($token, $chatId, "📝 أرسل اسم المستخدم المطلوب (بالإنجليزية من 1 إلى 20 حرفاً):");
            }
        }
        elseif ($data === 'u_site_in') {
            if (empty($user['site_username'])) {
                sendMsg($token, $chatId, "❌ ليس لديك حساب إيشانسي مسجل بعد.");
            } else {
                setState($db, $botId, $tgId, 'await_site_in_amt');
                sendMsg($token, $chatId, "⚡ رصيدك في البوت: <b>" . number_format($user['balance'] ?? 0) . "</b>\nأقل مبلغ شحن موقع: <b>" . fmtSettingVal($bot['min_site_deposit'] ?? 200) . "</b>\nأرسل المبلغ الذي تريد نقله إلى حسابك بالموقع (<code>{$user['site_username']}</code>):");
            }
        }
        elseif ($data === 'u_site_out') {
            if (empty($user['site_username'])) {
                sendMsg($token, $chatId, "❌ ليس لديك حساب إيشانسي مسجل بعد.");
            } else {
                $waitMin = (int)($bot['site_withdraw_wait_min'] ?? 0);
                $lastSiteOut = (int)($user['last_site_out_ts'] ?? 0);
                if ($waitMin > 0 && $lastSiteOut > 0 && (time() - $lastSiteOut) < ($waitMin * 60)) {
                    $remMin = ceil((($waitMin * 60) - (time() - $lastSiteOut)) / 60);
                    sendMsg($token, $chatId, "⏳ يرجى الانتظار <b>{$remMin}</b> دقيقة قبل تنفيذ سحب جديد من الموقع.");
                } else {
                    setState($db, $botId, $tgId, 'await_site_out_amt');
                    sendMsg($token, $chatId, "💸 أرسل المبلغ الذي تريد سحبه من حسابك بالموقع (<code>{$user['site_username']}</code>) إلى رصيد البوت:");
                }
            }
        }
        elseif ($data === 'u_deposit') {
            $depMethods = [];
            foreach ($bot['payment_methods'] ?? [] as $idx => $pm) {
                if (!empty($pm['active']) && ($pm['type'] ?? 'both') !== 'withdraw') {
                    $modeBadge = !empty($pm['auto_verify']) ? '⚡' : '✋';
                    $depMethods[] = [['text' => "{$modeBadge} " . $pm['name'], 'callback_data' => "udep_pm_{$idx}"]];
                }
            }
            if (!empty($depMethods)) {
                $depMethods[] = [['text' => '🔙 رجوع', 'callback_data' => 'u_home']];
                editMsg($token, $chatId, $msgId, "💰 <b>شحن رصيد البوت</b>\n💱 سعر الدولار: <b>" . fmtSettingVal($bot['usd_rate'] ?? 150) . "</b>\n\nاختر طريقة الشحن لعرض QR الحساب المستلم:", ['inline_keyboard' => $depMethods]);
            } else {
                setState($db, $botId, $tgId, 'await_deposit_ref', ['pm_name' => 'شحن عام', 'pm_rate' => (float)($bot['deposit_bonus_pct'] ?? 0), 'auto_verify' => 0, 'verify_mode' => 'manual', 'api_wallet' => '', 'pm_addr' => '', 'pm_min_amt' => 0]);
                sendMsg($token, $chatId, "💰 <b>شحن رصيد البوت</b>\n\nأرسل الآن <b>رقم العملية</b>:");
            }
        }
        elseif ($data === 'u_withdraw') {
            $intervalMin = (int)($bot['bot_withdraw_interval_min'] ?? 0);
            $lastBotWit = (int)($user['last_bot_withdraw_ts'] ?? 0);
            if ($intervalMin > 0 && $lastBotWit > 0 && (time() - $lastBotWit) < ($intervalMin * 60)) {
                $remMin = ceil((($intervalMin * 60) - (time() - $lastBotWit)) / 60);
                sendMsg($token, $chatId, "⏳ يمكنك طلب سحب جديد من البوت بعد <b>{$remMin}</b> دقيقة.");
            } else {
                setState($db, $botId, $tgId, 'await_withdraw_amount');
                sendMsg($token, $chatId, "💸 رصيدك الحالي: <b>" . number_format($user['balance'] ?? 0) . "</b>\nأقل مبلغ سحب: <b>" . fmtSettingVal($bot['min_withdraw'] ?? 200) . "</b>\nأرسل المبلغ المطلوب سحبه:");
            }
        }
        elseif ($data === 'u_transfer') {
            setState($db, $botId, $tgId, 'await_transfer_id');
            sendMsg($token, $chatId, "🎁 <b>إهداء رصيد لصديق</b>\nرصيدك الحالي: <b>" . number_format($user['balance'] ?? 0) . "</b>\nعمولة الإهداء: <b>" . fmtSettingVal($bot['transfer_fee_pct'] ?? 0) . "%</b>\n\nأرسل <b>آيدي (ID)</b> صديقك في البوت:");
        }
        elseif ($data === 'u_undo_withdraw') {
            $refunded = false;
            for ($i = count($db['transactions']) - 1; $i >= 0; $i--) {
                $t = &$db['transactions'][$i];
                if ($t['bot_id'] == $botId && $t['tg_id'] == $tgId && $t['type'] === 'withdraw' && $t['status'] === 'pending') {
                    $t['status'] = 'cancelled';
                    $user['balance'] += $t['amount'];
                    saveDB($db);
                    $refunded = $t['amount'];
                    break;
                }
            }
            $msgTxt = $refunded ? "✅ تم إلغاء آخر طلب سحب معلق وإرجاع <b>" . number_format($refunded) . "</b> إلى رصيدك." : "ℹ️ لا يوجد لديك أي طلب سحب معلق حالياً لاسترجاعه.";
            editMsg($token, $chatId, $msgId, $msgTxt, ['inline_keyboard' => [[['text' => '🔙 رجوع', 'callback_data' => 'u_home']]]]);
        }
        elseif ($data === 'u_debt') {
            $curDebt = $user['debt'] ?? 0;
            $maxDebt = $bot['max_debt'] ?? 10000;
            if ($curDebt > 0) {
                editMsg($token, $chatId, $msgId, "💳 <b>تعبئة بالدين</b>\n\nعليك دين حالي بقيمة: <b>" . number_format($curDebt) . "</b>.\nيرجى تسديده قبل طلب دين جديد.", ['inline_keyboard' => [[['text' => '🔙 رجوع', 'callback_data' => 'u_home']]]]);
            } else {
                $user['debt'] = $maxDebt;
                $user['balance'] += $maxDebt;
                saveDB($db);
                editMsg($token, $chatId, $msgId, "✅ تم منحك دين بقيمة <b>" . number_format($maxDebt) . "</b> وإضافته لرصيدك! (يتم التذكير بالتسديد أسبوعياً).", ['inline_keyboard' => [[['text' => '🔙 رجوع', 'callback_data' => 'u_home']]]]);
            }
        }
        elseif ($data === 'u_history') {
            $myTxs = array_slice(array_reverse(array_filter($db['transactions'], fn($t) => $t['bot_id']==$botId && $t['tg_id']==$tgId)), 0, 10);
            $txt = "📜 <b>آخر 10 عمليات لك:</b>\n\n";
            if (empty($myTxs)) $txt .= "لا توجد عمليات مسجلة بعد.";
            foreach ($myTxs as $t) {
                $tp = $t['type'] === 'deposit' ? '📥 إيداع' : ($t['type'] === 'withdraw' ? '📤 سحب' : '🔄 تحويل');
                $txt .= "• #{$t['id']} {$tp}: <b>" . number_format($t['amount']) . "</b> ({$t['status']})\n";
            }
            editMsg($token, $chatId, $msgId, $txt, ['inline_keyboard' => [[['text' => '🔙 رجوع', 'callback_data' => 'u_home']]]]);
        }
        elseif ($data === 'u_offers') {
            editMsg($token, $chatId, $msgId, "🔥 <b>العروض الحالية</b>\n\n" . ($bot['offers_text'] ?: "🎁 بونص أول شحنة: {$bot['first_deposit_bonus_pct']}%!\n🎁 بونص دائم: {$bot['deposit_bonus_pct']}%!\n💸 كاش باك يومي {$bot['cashback_pct']}%."), ['inline_keyboard' => [[['text' => '🔙 رجوع', 'callback_data' => 'u_home']]]]);
        }
        elseif ($data === 'u_gift') {
            setState($db, $botId, $tgId, 'await_gift_code');
            sendMsg($token, $chatId, "🎟️ أرسل كود الهدية الآن:");
        }
        elseif ($data === 'u_referrals') {
            $refCount = count(array_filter($db['users'], fn($u) => $u['bot_id'] == $botId && $u['referred_by'] == $tgId));
            $bUser = $bot['username'] ?: 'bot';
            editMsg($token, $chatId, $msgId, "👥 <b>نظام الإحالات</b>\n\nعدد إحالاتك: <b>{$refCount}</b>\nالحد الأدنى للاستحقاق: <b>{$bot['min_active_refs']}</b> إحالات نشطة\nعمولة الإحالة: <b>{$bot['ref_pct']}%</b>\n\nرابط الإحالة الخاص بك:\n<code>https://t.me/{$bUser}?start={$tgId}</code>", ['inline_keyboard' => [[['text' => '🔙 رجوع', 'callback_data' => 'u_home']]]]);
        }
        elseif ($data === 'u_terms') {
            editMsg($token, $chatId, $msgId, "📋 <b>الشروط والأحكام</b>\n\n" . ($bot['terms_text'] ?: "يرجى الالتزام بقواعد الاستخدام وعدم إنشاء حسابات متعددة."), ['inline_keyboard' => [[['text' => '🔙 رجوع', 'callback_data' => 'u_home']]]]);
        }
        elseif ($data === 'u_cashback') {
            editMsg($token, $chatId, $msgId, "💸 <b>كاش باك يومي</b>\n\nنسبة الكاش باك: <b>{$bot['cashback_pct']}%</b> من خسارة الأمس، يضاف تلقائياً الساعة 12:15 بعد منتصف الليل بتوقيت دمشق.", ['inline_keyboard' => [[['text' => '🔙 رجوع', 'callback_data' => 'u_home']]]]);
        }
        elseif ($data === 'u_wheel') {
            if (empty($bot['wheel_enabled'])) {
                editMsg($token, $chatId, $msgId, "🎡 عجلة الحظ متوقفة حالياً.", ['inline_keyboard' => [[['text' => '🔙 رجوع', 'callback_data' => 'u_home']]]]);
            } else {
                $todayStr = date('Y-m-d');
                $spinsToday = ($user['wheel_date'] ?? '') === $todayStr ? (int)($user['wheel_spins'] ?? 0) : 0;
                $maxSpins = max(1, (int)($bot['wheel_daily_limit'] ?? 1));
                if ($spinsToday >= $maxSpins) {
                    editMsg($token, $chatId, $msgId, "🎡 لقد استنفدت حد لفات عجلة الحظ لليوم ({$maxSpins}).", ['inline_keyboard' => [[['text' => '🔙 رجوع', 'callback_data' => 'u_home']]]]);
                } else {
                    $slots = $bot['wheel_slots'] ?? [];
                    if (!empty($slots)) {
                        $pick = $slots[array_rand($slots)];
                        $winAmt = (float)($pick['amount'] ?? 0);
                        $user['wheel_date'] = $todayStr;
                        $user['wheel_spins'] = $spinsToday + 1;
                        if ($winAmt > 0) {
                            $user['balance'] += $winAmt;
                        }
                        saveDB($db);
                        $resTxt = $winAmt > 0 ? "🎉 مبروك! ربحت <b>" . fmtSettingVal($winAmt) . "</b> في عجلة الحظ!" : "🎡 حظ أوفر في المرة القادمة!";
                        editMsg($token, $chatId, $msgId, $resTxt, ['inline_keyboard' => [[['text' => '🔙 رجوع', 'callback_data' => 'u_home']]]]);
                    }
                }
            }
        }
        elseif ($data === 'u_support') {
            setState($db, $botId, $tgId, 'await_support');
            $supUser = trim((string)($bot['support_username'] ?? ''));
            $supNote = $supUser !== '' ? "\nالدعم المباشر: @" . ltrim($supUser, '@') : "";
            sendMsg($token, $chatId, "💬 اكتب رسالتك للدعم الفني وسيتم الرد عليك فوراً:{$supNote}");
        }
        elseif (strpos($data, 'a_') === 0 && $isAdmin($tgId)) {
            if ($data === 'a_home') {
                editMsg($token, $chatId, $msgId, "🛠️ <b>لوحة إدارة بوت - {$bot['name']}</b>\nاختر القسم:", getAdminMainKeyboard($bot));
            }
            elseif ($data === 'a_all_players') {
                $resP = buildAllPlayersText($db, $bot, 0, false);
                editMsg($token, $chatId, $msgId, $resP['text'], getAllPlayersKeyboard($resP['page'], $resP['pages'], false));
            }
            elseif ($data === 'a_bulk_menu') {
                editMsg($token, $chatId, $msgId, "🧨 <b>عمليات جماعية على كل الزباين</b>\n\n⚠️ هالعمليات بتنطبق على كل زباين البوت دفعة وحدة، وكل وحدة بتطلب تأكيدين.\nℹ️ ما بيوصل للزبائن أي إشعار.", getBulkMenuKeyboard('menu'));
            }
            elseif ($data === 'a_pending') {
                $pList = array_slice(array_reverse(array_filter($db['transactions'], fn($t) => ($t['bot_id'] ?? 0) == $botId && ($t['status'] ?? '') === 'pending')), 0, 8);
                if (empty($pList)) {
                    editMsg($token, $chatId, $msgId, "⏳ <b>الطلبات المعلقة</b>\n\nلا توجد طلبات معلقة حالياً.", ['inline_keyboard' => [[['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']]]]);
                } else {
                    foreach ($pList as $ptx) {
                        $tp = ($ptx['type'] ?? '') === 'deposit' ? '📥 إيداع' : '📤 سحب';
                        $kbP = ['inline_keyboard' => [[['text' => '✅ قبول', 'callback_data' => "approve_tx_{$ptx['id']}"], ['text' => '❌ رفض', 'callback_data' => "reject_tx_{$ptx['id']}"]]]];
                        sendMsg($token, $chatId, "{$tp} <b>#{$ptx['id']}</b>\n👤 {$ptx['user_name']} (<code>{$ptx['tg_id']}</code>)\n💰 المبلغ: <b>" . number_format((float)($ptx['amount'] ?? 0)) . "</b>\n🧾 التفاصيل: <code>" . htmlspecialchars($ptx['ref_number'] ?? ($ptx['wallet'] ?? '-')) . "</code>", $kbP);
                    }
                    tgReq($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id'], 'text' => 'تم عرض الطلبات المعلقة']);
                }
            }
            elseif ($data === 'a_refs') {
                $totalRefs = count(array_filter($db['users'], fn($u) => ($u['bot_id'] ?? 0) == $botId && !empty($u['referred_by'])));
                editMsg($token, $chatId, $msgId, "💰 <b>أرباح الإحالات</b>\n\n👥 عدد المحالين: <b>{$totalRefs}</b>\n📊 نسبة العمولة: <b>" . fmtSettingVal($bot['ref_pct'] ?? 5) . "%</b>\n🎯 أقل إحالات نشطة: <b>" . (int)($bot['min_active_refs'] ?? 3) . "</b>\n📅 دورة التوزيع: كل <b>" . (int)($bot['ref_payout_days'] ?? 10) . "</b> يوم", ['inline_keyboard' => [[['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']]]]);
            }
            elseif ($data === 'a_texts') {
                $kbT = ['inline_keyboard' => [
                    [['text' => '✏️ رسالة الترحيب', 'callback_data' => 'atxt_welcome_msg'], ['text' => '🔥 نص العروض', 'callback_data' => 'atxt_offers_text']],
                    [['text' => '📋 نص الشروط', 'callback_data' => 'atxt_terms_text'], ['text' => '🛠️ رسالة الصيانة', 'callback_data' => 'atxt_maintenance_msg']],
                    [['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']]
                ]];
                editMsg($token, $chatId, $msgId, "📝 <b>النصوص والروابط</b>\nاختر النص لتعديله مباشرة من البوت:", $kbT);
            }
            elseif ($data === 'a_btn_names') {
                $kbN = ['inline_keyboard' => []];
                foreach ($bot['user_buttons'] as $uIdx => $ubItem) {
                    $kbN['inline_keyboard'][] = [['text' => "✏️ " . ($ubItem['label'] ?? 'زر'), 'callback_data' => "abtn_rename_{$uIdx}"]];
                }
                $kbN['inline_keyboard'][] = [['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']];
                editMsg($token, $chatId, $msgId, "✏️ <b>أسماء الأزرار</b>\nاضغط على أي زر لتغيير اسمه:", $kbN);
            }
            elseif ($data === 'a_gifts') {
                $gList = array_slice(array_reverse(array_filter($db['gift_codes'], fn($g) => ($g['bot_id'] ?? 0) == $botId)), 0, 10);
                $gTxt = "🎁 <b>أكواد الهدايا</b>\n\n";
                if (empty($gList)) {
                    $gTxt .= "لا توجد أكواد هدايا حالياً.\n";
                } else {
                    foreach ($gList as $g) {
                        $gTxt .= "• <code>" . htmlspecialchars($g['code']) . "</code> — <b>" . number_format((float)$g['amount']) . "</b> ({$g['used_count']}/{$g['max_uses']})\n";
                    }
                }
                editMsg($token, $chatId, $msgId, $gTxt, ['inline_keyboard' => [
                    [['text' => '➕ إنشاء كود هدية', 'callback_data' => 'agift_create']],
                    [['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']]
                ]]);
            }
            elseif ($data === 'agift_create') {
                setState($db, $botId, $tgId, 'await_admin_new_gift');
                sendMsg($token, $chatId, "🎁 أرسل بيانات الكود بالصيغة:\n<code>الكود المبلغ عدد_الاستخدامات</code>\nمثال: <code>VIP2026 500 10</code>");
            }
            elseif (preg_match('/^atxt_(welcome_msg|offers_text|terms_text|maintenance_msg)$/', $data, $m)) {
                $fName = $m[1];
                setState($db, $botId, $tgId, 'await_admin_edit_txt', ['field' => $fName]);
                sendMsg($token, $chatId, "✏️ أرسل النص الجديد الآن:\n\nالنص الحالي:\n" . htmlspecialchars((string)($bot[$fName] ?? '')));
            }
            elseif (preg_match('/^abtn_rename_(\d+)$/', $data, $m)) {
                $bIdx = (int)$m[1];
                setState($db, $botId, $tgId, 'await_admin_rename_btn', ['idx' => $bIdx]);
                sendMsg($token, $chatId, "✏️ أرسل الاسم الجديد للزر (<b>" . htmlspecialchars($bot['user_buttons'][$bIdx]['label'] ?? '') . "</b>):");
            }
            elseif ($data === 'a_money') {
                editMsg($token, $chatId, $msgId, buildMoneyReportText($db, $bot, 'today'), getMoneyStatsKeyboard('today'));
            }
            elseif ($data === 'a_btn_order') {
                setState($db, $botId, $tgId, '');
                editMsg($token, $chatId, $msgId, "🔢 <b>ترتيب الأزرار</b>\nاضغط على زر لتحديده ثم اضغط على الزر الآخر لتبديل مكانهما تلقائياً:", getButtonOrderSwapKeyboard($bot, -1));
            }
            elseif ($data === 'a_settings') {
                $kbS = ['inline_keyboard' => [
                    [['text' => '📥 حد الشحن: ' . fmtSettingVal($bot['min_deposit'] ?? 0), 'callback_data' => 'aset_f_min_deposit'], ['text' => '📤 حد السحب: ' . fmtSettingVal($bot['min_withdraw'] ?? 200), 'callback_data' => 'aset_f_min_withdraw']],
                    [['text' => '🎁 بونص الشحن %: ' . fmtSettingVal($bot['deposit_bonus_pct'] ?? 15), 'callback_data' => 'aset_f_deposit_bonus_pct'], ['text' => '💸 عمولة السحب %: ' . fmtSettingVal($bot['withdraw_fee_pct'] ?? 10), 'callback_data' => 'aset_f_withdraw_fee_pct']],
                    [['text' => '💵 سعر الدولار: ' . fmtSettingVal($bot['usd_rate'] ?? 150), 'callback_data' => 'aset_f_usd_rate'], ['text' => '👥 عمولة الإحالة %: ' . fmtSettingVal($bot['ref_pct'] ?? 5), 'callback_data' => 'aset_f_ref_pct']],
                    [['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']]
                ]];
                editMsg($token, $chatId, $msgId, "⚙️ <b>الإعدادات والعمولات</b>\nاضغط على أي قيمة لتعديلها من البوت:", $kbS);
            }
            elseif (preg_match('/^aset_f_([a-z0-9_]+)$/', $data, $m)) {
                setState($db, $botId, $tgId, 'await_admin_set_num', ['field' => $m[1]]);
                sendMsg($token, $chatId, "✏️ أرسل الرقم الجديد الآن:");
            }
            elseif ($data === 'a_check_user') {
                setState($db, $botId, $tgId, 'await_admin_check_user');
                sendMsg($token, $chatId, "👤 أرسل آيدي المستخدم (Telegram ID) لفحص حسابه وكلمة السر وحذف حساب إيشانسي إذا لزم الأمر:");
            }
            elseif ($data === 'a_deposit_methods' || $data === 'a_withdraw_methods') {
                $isDep = ($data === 'a_deposit_methods');
                $title = $isDep ? "💳 <b>حسابات الإيداع</b>" : "📤 <b>طرق السحب</b>";
                $txt = "{$title}\n\n";
                foreach ($bot['payment_methods'] as $pm) {
                    $st = !empty($pm['active']) ? '🟢' : '🔴';
                    $vm = strtoupper($pm['verify_mode'] ?? 'manual');
                    $av = !empty($pm['auto_verify']) ? "تلقائي ({$vm})" : "يدوي";
                    $txt .= "{$st} <b>{$pm['name']}</b> [{$av}] • <code>{$pm['address']}</code>\n";
                }
                $kb = ['inline_keyboard' => [
                    [['text' => '➕ إضافة طريقة جديدة', 'callback_data' => 'a_add_pm_' . ($isDep ? 'deposit' : 'withdraw')]],
                    [['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']]
                ]];
                editMsg($token, $chatId, $msgId, $txt, $kb);
            }
            elseif ($data === 'a_add_pm_deposit' || $data === 'a_add_pm_withdraw') {
                $pmType = ($data === 'a_add_pm_deposit') ? 'deposit' : 'withdraw';
                setState($db, $botId, $tgId, 'await_admin_pm_name', ['type' => $pmType]);
                sendMsg($token, $chatId, "✏️ أرسل اسم الطريقة (مثال: شام كاش سوري أو سيريتيل كاش):");
            }
            elseif ($data === 'a_toggle_bot') {
                $bot['is_active'] = empty($bot['is_active']) ? 1 : 0;
                saveDB($db);
                editMsg($token, $chatId, $msgId, "🛠️ <b>لوحة إدارة بوت - {$bot['name']}</b>\nاختر القسم:", getAdminMainKeyboard($bot));
            }
            elseif ($data === 'a_groups') {
                editMsg($token, $chatId, $msgId, formatGroupStatusText($bot), ['inline_keyboard' => [[['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']]]]);
            }
            elseif ($data === 'a_broadcast') {
                setState($db, $botId, $tgId, 'await_admin_broadcast');
                sendMsg($token, $chatId, "📢 أرسل الرسالة التي تريد إذاعتها لكل مستخدمي البوت:");
            }
            elseif ($data === 'a_check_cashier') {
                $chkInfo = testCashierConnectionDetailed($bot, $db);
                saveDB($db);
                $st = $chkInfo['ok']
                    ? "الاتصال: <b>ناجح ✅</b>\nالرصيد الحالي: <b>" . htmlspecialchars((string)($chkInfo['balance'] ?? 'متصل')) . "</b>\nالزمن: <code>" . (int)($chkInfo['ms'] ?? 0) . " ms</code>"
                    : "الاتصال: <b>فاشل ❌</b>\nالسبب: <code>" . htmlspecialchars((string)($chkInfo['reason'] ?? '')) . "</code>";
                editMsg($token, $chatId, $msgId, "🔌 <b>فحص حالة الكاشيرة</b>\n\n{$st}", ['inline_keyboard' => [[['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']]]]);
            }
        }
        elseif (preg_match('/^(approve|reject)_tx_(\d+)$/', $data, $m)) {
            $act = $m[1]; $txId = (int)$m[2];
            foreach ($db['transactions'] as &$tx) {
                if ($tx['id'] == $txId && $tx['status'] === 'pending') {
                    $dec = processTransactionDecision($db, $bot, $tx, $act);
                    editMsg($token, $chatId, $msgId, $cb['message']['text'] . "\n\n<b>" . ($dec['msg'] ?? '') . "</b>");
                    saveDB($db);
                    break;
                }
            }
        }
        tgReq($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id']]);
        exit('OK');
    }

    if (isset($update['message'])) {
        $msg = $update['message'];
        $chatId = $msg['chat']['id'];
        $tgId = $msg['from']['id'];
        $text = trim($msg['text'] ?? '');
        $fullName = trim(($msg['from']['first_name'] ?? '') . ' ' . ($msg['from']['last_name'] ?? ''));

        $cmdClean = strtolower(preg_replace('/@.+$/', '', $text));
        if ($cmdClean === '/link' && $chatId < 0) {
            if (!$isAdmin($tgId)) {
                sendMsg($token, $chatId, "❌ هذا الأمر مخصص لمشرفي البوت فقط.");
                exit('OK');
            }
            sendMsg($token, $chatId, formatGroupStatusText($bot, $chatId), getLinkKeyboard($chatId));
            exit('OK');
        }

        $uKey = "{$botId}_{$tgId}";
        $isNewUser = !isset($db['users'][$uKey]);
        if ($isNewUser) {
            $refBy = (strpos($text, '/start ') === 0) ? (int)str_replace('/start ', '', $text) : 0;
            if ($refBy === $tgId) $refBy = 0;
            $signupBonus = (float)($bot['signup_bonus_amt'] ?? 0);
            $db['users'][$uKey] = [
                'bot_id' => $botId, 'tg_id' => $tgId, 'username' => $msg['from']['username'] ?? '',
                'full_name' => $fullName, 'balance' => $signupBonus, 'debt' => 0, 'deposits_count' => 0,
                'site_username' => '', 'site_password' => '', 'site_player_id' => '',
                'referred_by' => $refBy, 'joined_at' => date('Y/n/j')
            ];
            saveDB($db);
            $bonusNote = $signupBonus > 0 ? "\n🎁 بونص تسجيل: <b>" . number_format($signupBonus) . "</b>" : "";
            sendGroupAlert($db, $bot, 'group_new_users', "👤 <b>مستخدم جديد انضم للبوت</b>\nالاسم: " . htmlspecialchars($fullName) . "\n🆔 ID: <code>{$tgId}</code>{$bonusNote}");
        }
        $user = &$db['users'][$uKey];

        if ($text === '/admin' && $isAdmin($tgId)) {
            setState($db, $botId, $tgId, '');
            sendMsg($token, $chatId, "🛠️ <b>لوحة إدارة بوت - {$bot['name']}</b>\nاختر القسم:", getAdminMainKeyboard($bot));
            exit('OK');
        }

        if (strpos($text, '/start') === 0) {
            setState($db, $botId, $tgId, '');
            if (empty($bot['is_active']) && !$isAdmin($tgId)) {
                sendMsg($token, $chatId, $bot['maintenance_msg'] ?: "البوت متوقف حالياً للصيانة، حاول لاحقاً 🙏");
                exit('OK');
            }
            if (!empty($bot['force_channel_check']) && !empty($bot['force_channel']) && !$isAdmin($tgId)) {
                if (!isUserSubscribedToChannel($token, $bot['force_channel'], $tgId)) {
                    $chUrl = trim((string)($bot['force_channel_url'] ?? ''));
                    if ($chUrl === '' && strpos(trim($bot['force_channel']), '@') === 0) {
                        $chUrl = 'https://t.me/' . ltrim(trim($bot['force_channel']), '@');
                    }
                    $kbSub = $chUrl !== '' ? ['inline_keyboard' => [[['text' => '📢 اشترك في القناة', 'url' => $chUrl]]]] : null;
                    sendMsg($token, $chatId, "⚠️ يرجى الاشتراك في القناة أولاً حتى تتمكن من استخدام البوت:\n<code>" . htmlspecialchars($bot['force_channel']) . "</code>", $kbSub);
                    exit('OK');
                }
            }
            $bal = number_format($user['balance']);
            $wMsg = trim((string)($bot['welcome_msg'] ?? "منور البوت ياملك 👋\nاضغط على الأزرار لتنفيذ طلبك"));
            sendMsg($token, $chatId, "{$wMsg}\n\n💰 رصيدك: <b>{$bal}</b>\n🆔 ID: <code>{$tgId}</code>", getUserMainKeyboard($bot, $user));
            exit('OK');
        }

        $state = getState($db, $botId, $tgId);
        if (!empty($state['step'])) {
            if ($state['step'] === 'await_admin_stats_days' && $isAdmin($tgId)) {
                $daysNum = (int)preg_replace('/[^\d]/', '', $text);
                if ($daysNum <= 0) {
                    sendMsg($token, $chatId, "❌ يرجى إرسال عدد أيام صحيح أكبر من 0 (مثال: <code>15</code>):");
                } else {
                    setState($db, $botId, $tgId, '');
                    sendMsg($token, $chatId, buildMoneyReportText($db, $bot, 'custom_days', $daysNum), getMoneyStatsKeyboard('custom_days', $daysNum));
                }
            }
            elseif ($state['step'] === 'await_admin_edit_txt' && $isAdmin($tgId)) {
                $fName = $state['temp']['field'];
                $bot[$fName] = $text;
                setState($db, $botId, $tgId, '');
                saveDB($db);
                sendMsg($token, $chatId, "✅ تم تحديث النص بنجاح.", getAdminMainKeyboard($bot));
            }
            elseif ($state['step'] === 'await_admin_rename_btn' && $isAdmin($tgId)) {
                $bIdx = (int)$state['temp']['idx'];
                if (isset($bot['user_buttons'][$bIdx])) {
                    $bot['user_buttons'][$bIdx]['label'] = $text;
                    saveDB($db);
                }
                setState($db, $botId, $tgId, '');
                sendMsg($token, $chatId, "✅ تم تغيير اسم الزر إلى: <b>" . htmlspecialchars($text) . "</b>", getAdminMainKeyboard($bot));
            }
            elseif ($state['step'] === 'await_admin_set_num' && $isAdmin($tgId)) {
                if (!is_numeric($text)) {
                    sendMsg($token, $chatId, "❌ يرجى إرسال رقم صحيح:");
                } else {
                    $fName = $state['temp']['field'];
                    $bot[$fName] = (float)$text;
                    setState($db, $botId, $tgId, '');
                    saveDB($db);
                    sendMsg($token, $chatId, "✅ تم تحديث القيمة إلى: <code>" . fmtSettingVal($bot[$fName]) . "</code>", getAdminMainKeyboard($bot));
                }
            }
            elseif ($state['step'] === 'await_admin_new_gift' && $isAdmin($tgId)) {
                $parts = preg_split('/\s+/', $text);
                if (count($parts) >= 2 && !empty($parts[0]) && is_numeric($parts[1])) {
                    $db['gift_codes'][] = [
                        'id' => $db['next_gift_id']++,
                        'bot_id' => $botId,
                        'code' => strtoupper(trim($parts[0])),
                        'amount' => (float)$parts[1],
                        'max_uses' => isset($parts[2]) && is_numeric($parts[2]) ? max(1, (int)$parts[2]) : 1,
                        'used_count' => 0
                    ];
                    setState($db, $botId, $tgId, '');
                    saveDB($db);
                    sendMsg($token, $chatId, "✅ تم إنشاء كود الهدية <code>" . htmlspecialchars(strtoupper(trim($parts[0]))) . "</code> بنجاح.", getAdminMainKeyboard($bot));
                } else {
                    sendMsg($token, $chatId, "❌ الصيغة غير صحيحة. مثال: <code>GIFT100 500 5</code>");
                }
            }
            elseif ($state['step'] === 'await_admin_check_user' && $isAdmin($tgId)) {
                setState($db, $botId, $tgId, '');
                $tKey = "{$botId}_{$text}";
                if (!isset($db['users'][$tKey])) {
                    sendMsg($token, $chatId, "❌ لم يتم العثور على مستخدم بالآيدي <code>" . htmlspecialchars($text) . "</code>.");
                } else {
                    $tu = $db['users'][$tKey];
                    $accTxt = !empty($tu['site_username']) ? "<code>{$tu['site_username']}</code>" : "غير مسجل";
                    $passTxt = !empty($tu['site_password']) ? "<code>" . htmlspecialchars($tu['site_password']) . "</code>" : "غير محفوظة";
                    $liveSite = !empty($tu['site_username']) ? getPlayerSiteLiveBalance($bot, $tu) : '—';
                    $kb = ['inline_keyboard' => []];
                    if (!empty($tu['site_username'])) {
                        $kb['inline_keyboard'][] = [['text' => '🗑️ حذف حساب إيشانسي للمستخدم', 'callback_data' => "adel_site_{$tu['tg_id']}"]];
                    }
                    $kb['inline_keyboard'][] = [['text' => '🔙 لوحة الإدارة', 'callback_data' => 'a_home']];
                    sendMsg($token, $chatId, "👤 <b>فحص مستخدم</b>\n\nالاسم: " . htmlspecialchars($tu['full_name']) . "\n🆔 ID: <code>{$tu['tg_id']}</code>\n💰 رصيد البوت: <b>" . number_format($tu['balance']) . "</b>\n🎮 حساب إيشانسي: {$accTxt}\n💰 رصيد الموقع: <b>{$liveSite}</b>\n🔐 كلمة السر: {$passTxt}", $kb);
                }
            }
            elseif ($state['step'] === 'await_admin_pm_name' && $isAdmin($tgId)) {
                setState($db, $botId, $tgId, 'await_admin_pm_addr', ['type' => $state['temp']['type'], 'name' => $text]);
                sendMsg($token, $chatId, "📥 أرسل رقم / عنوان الاستلام للزبون:");
            }
            elseif ($state['step'] === 'await_admin_pm_addr' && $isAdmin($tgId)) {
                setState($db, $botId, $tgId, 'await_admin_pm_wallet', [
                    'type' => $state['temp']['type'],
                    'name' => $state['temp']['name'],
                    'address' => $text
                ]);
                sendMsg($token, $chatId, "🏦 أرسل عنوان المحفظة أو رقم/كود الحساب المربوط في API SYRIA (أو أرسل <code>0</code> لنسخ العنوان السابق):");
            }
            elseif ($state['step'] === 'await_admin_pm_wallet' && $isAdmin($tgId)) {
                $w = ($text === '0') ? $state['temp']['address'] : $text;
                $bot['payment_methods'][] = [
                    'name' => $state['temp']['name'],
                    'address' => $state['temp']['address'],
                    'type' => $state['temp']['type'],
                    'rate_pct' => null,
                    'min_amt' => 0,
                    'auto_verify' => 1,
                    'verify_mode' => (strpos(strtolower($state['temp']['name']), 'سيريتيل') !== false || strpos(strtolower($state['temp']['name']), 'syriatel') !== false) ? 'syriatel' : 'shamcash',
                    'api_wallet' => $w,
                    'qr_image' => buildQrImageUrl($state['temp']['address']),
                    'instructions' => 'ادخل رقم العملية فقط.',
                    'active' => 1
                ];
                setState($db, $botId, $tgId, '');
                saveDB($db);
                sendMsg($token, $chatId, "✅ تم إضافة الطريقة (<b>" . htmlspecialchars($state['temp']['name']) . "</b>) وتوليد QR الحساب المستلم.", getAdminMainKeyboard($bot));
            }
            elseif ($state['step'] === 'await_admin_broadcast' && $isAdmin($tgId)) {
                setState($db, $botId, $tgId, '');
                $sent = 0;
                foreach ($db['users'] as $u) {
                    if ($u['bot_id'] == $botId) { sendMsg($token, $u['tg_id'], $text); $sent++; }
                }
                sendMsg($token, $chatId, "✅ تم إرسال الإذاعة إلى <b>{$sent}</b> مستخدم.");
            }
            elseif ($state['step'] === 'await_reg_user') {
                if (!empty($user['site_username'])) {
                    setState($db, $botId, $tgId, '');
                    sendMsg($token, $chatId, "❌ لديك حساب إيشانسي مسجل مسبقاً (<code>{$user['site_username']}</code>).");
                } else {
                    $cleanUser = preg_replace('/[^a-zA-Z0-9_]/', '', $text);
                    if (strlen($cleanUser) < 1 || strlen($cleanUser) > 20) {
                        sendMsg($token, $chatId, "❌ اسم المستخدم يجب أن يكون بالإنجليزية فقط (من 1 إلى 20 حرفاً). أرسله مجدداً:");
                    } else {
                        $finalUser = $cleanUser . ($bot['user_suffix'] ?? '');
                        setState($db, $botId, $tgId, 'await_reg_pass', ['username' => $finalUser]);
                        sendMsg($token, $chatId, "🔐 أرسل كلمة المرور المطلوبة للحساب (3 أحرف أو أرقام على الأقل):");
                    }
                }
            }
            elseif ($state['step'] === 'await_reg_pass') {
                if (strlen($text) < 3) {
                    sendMsg($token, $chatId, "❌ كلمة المرور قصيرة جداً (3 أحرف على الأقل). أرسلها مجدداً:");
                } else {
                    $newUsername = $state['temp']['username'];
                    $newPassword = $text;
                    $dom = trim((string)($bot['player_email_domain'] ?? 'player.nsp'));
                    if ($dom === '') $dom = 'player.nsp';
                    sendMsg($token, $chatId, "⏳ جاري إنشاء الحساب على الكاشيرة...");
                    $res = siteBridgeCall($bot, 'Player/registerPlayer', [
                        'player' => [
                            'login'    => $newUsername,
                            'password' => $newPassword,
                            'email'    => $newUsername . '@' . $dom,
                            'parentId' => $bot['parent_id'] ?? ''
                        ]
                    ], $db, 'إنشاء حساب موقع');
                    setState($db, $botId, $tgId, '');
                    if (!empty($res['ok'])) {
                        $user['site_username'] = $newUsername;
                        $user['site_password'] = $newPassword;
                        $user['site_player_id'] = $res['data']['result']['playerId'] ?? '';
                        saveDB($db);
                        sendMsg($token, $chatId, "✅ <b>تم إنشاء حسابك بنجاح!</b>\n\n👤 اسم المستخدم: <code>{$newUsername}</code>\n🔐 كلمة المرور: <code>" . htmlspecialchars($newPassword) . "</code>\n🌐 الرابط: " . ($bot['site_url'] ?: 'https://www.ichancy300.com'), getUserMainKeyboard($bot, $user));
                        sendGroupAlert($db, $bot, 'group_new_accounts', "🎮 <b>حساب إيشانسي جديد</b>\n👤 {$fullName} (<code>{$tgId}</code>)\n🔑 الحساب: <code>{$newUsername}</code>\n🔐 كلمة السر: <code>" . htmlspecialchars($newPassword) . "</code>");
                    } else {
                        sendMsg($token, $chatId, "❌ <b>تعذر إنشاء الحساب على الكاشيرة:</b>\n" . htmlspecialchars($res['error'] ?? 'تأكد من بيانات الكاشيرة أو البروكسي'), getUserMainKeyboard($bot, $user));
                        sendGroupAlert($db, $bot, 'group_alerts', "🚫 <b>فشل إنشاء حساب إيشانسي</b>\n👤 {$fullName} (<code>{$tgId}</code>)\nالسبب: " . htmlspecialchars($res['error'] ?? ''));
                    }
                }
            }
            elseif ($state['step'] === 'await_site_in_amt') {
                $amt = (float)$text;
                $minSiteIn = (float)($bot['min_site_deposit'] ?? 0);
                if ($amt <= 0 || $amt < $minSiteIn || $amt > $user['balance']) {
                    sendMsg($token, $chatId, "❌ المبلغ غير صالح أو أقل من الحد الأدنى (" . fmtSettingVal($minSiteIn) . ") أو رصيدك في البوت غير كافٍ.");
                } else {
                    setState($db, $botId, $tgId, '');
                    siteDepositFromBot($db, $bot, $user, $botId, $chatId, $tgId, $fullName, $amt);
                }
            }
            elseif ($state['step'] === 'await_site_out_amt') {
                $amt = (float)$text;
                if ($amt <= 0) {
                    sendMsg($token, $chatId, "❌ أدخل مبلغاً صحيحاً.");
                } else {
                    setState($db, $botId, $tgId, '');
                    siteWithdrawToBot($db, $bot, $user, $botId, $chatId, $tgId, $fullName, $amt);
                }
            }
            elseif ($state['step'] === 'await_transfer_id') {
                $targetKey = "{$botId}_{$text}";
                if ($text == $tgId || !isset($db['users'][$targetKey])) {
                    sendMsg($token, $chatId, "❌ لم يتم العثور على مستخدم بهذا الآيدي في البوت.");
                } else {
                    setState($db, $botId, $tgId, 'await_transfer_amt', ['target' => $text]);
                    sendMsg($token, $chatId, "💵 أرسل المبلغ الذي تريد إهداءه للمستخدم <code>{$text}</code>:");
                }
            }
            elseif ($state['step'] === 'await_transfer_amt') {
                $amt = (float)$text;
                $targetId = $state['temp']['target'];
                $targetKey = "{$botId}_{$targetId}";
                if ($amt <= 0 || $amt > $user['balance']) {
                    sendMsg($token, $chatId, "❌ رصيدك غير كافٍ.");
                } else {
                    $feePct = (float)($bot['transfer_fee_pct'] ?? 0);
                    $netToTarget = $amt - ($amt * ($feePct / 100));
                    $user['balance'] -= $amt;
                    $db['users'][$targetKey]['balance'] += $netToTarget;
                    setState($db, $botId, $tgId, '');
                    sendMsg($token, $chatId, "✅ تم إهداء <b>" . fmtSettingVal($netToTarget) . "</b> إلى <code>{$targetId}</code> بنجاح!", getUserMainKeyboard($bot, $user));
                    sendMsg($token, $targetId, "🎁 وصلك إهداء بقيمة <b>" . fmtSettingVal($netToTarget) . "</b> من المستخدم <code>{$tgId}</code>!");
                }
            }
            elseif ($state['step'] === 'await_deposit_ref') {
                $refClean   = trim($text);
                $pmName     = $state['temp']['pm_name'] ?? 'شحن';
                $pmRate     = $state['temp']['pm_rate'] ?? null;
                $autoVerify = !empty($state['temp']['auto_verify']) ? 1 : 0;
                $verifyMode = $state['temp']['verify_mode'] ?? 'manual';
                $apiWallet  = $state['temp']['api_wallet'] ?? '';
                $pmAddr     = $state['temp']['pm_addr'] ?? '';
                $pmMinAmt   = (float)($state['temp']['pm_min_amt'] ?? ($bot['min_deposit'] ?? 0));

                if (isDuplicateTxRef($db, $botId, $refClean)) {
                    if ($autoVerify && $verifyMode !== 'manual' && !empty($bot['auto_approve_syria']) && !empty($bot['api_syria_key'])) {
                        $txId = $db['next_tx_id']++;
                        $db['transactions'][] = [
                            'id' => $txId, 'bot_id' => $botId, 'tg_id' => $tgId, 'user_name' => $fullName,
                            'type' => 'deposit', 'method_name' => $pmName, 'provider' => $verifyMode,
                            'auto_verify' => 1, 'amount' => 0, 'net_amount' => 0, 'bonus_pct' => 0,
                            'ref_number' => $refClean, 'status' => 'rejected', 'reason' => 'duplicate', 'date' => date('Y-m-d H:i')
                        ];
                        setState($db, $botId, $tgId, '');
                        saveDB($db);
                        sendMsg($token, $chatId, "❌ تم رفض الطلب تلقائياً (#{$txId}): رقم العملية <code>" . htmlspecialchars($refClean) . "</code> مكرر ومستخدم مسبقاً.", getUserMainKeyboard($bot, $user));
                        sendGroupAlert($db, $bot, 'group_alerts', "🚫 <b>رفض تلقائي فوري #{$txId} (رقم مكرر)</b>\n💳 الطريقة: <b>" . htmlspecialchars($pmName) . "</b>\n👤 {$fullName} (<code>{$tgId}</code>)\n🧾 رقم العملية: <code>" . htmlspecialchars($refClean) . "</code>");
                    } else {
                        sendMsg($token, $chatId, "❌ رقم العملية هذا مستخدم مسبقاً! أرسل رقم عملية جديد:");
                    }
                } elseif ($autoVerify && $verifyMode !== 'manual' && !empty($bot['auto_approve_syria']) && !empty($bot['api_syria_key'])) {
                    $chk = apiSyriaVerifyTransfer($bot, $refClean, $verifyMode, $apiWallet, $pmAddr);
                    if (!empty($chk['verified'])) {
                        $amt = (float)$chk['amount'];
                        if ($amt < $pmMinAmt) {
                            $txId = $db['next_tx_id']++;
                            $db['deposit_refs'][] = "{$botId}_" . strtolower($refClean);
                            $db['transactions'][] = [
                                'id' => $txId, 'bot_id' => $botId, 'tg_id' => $tgId, 'user_name' => $fullName,
                                'type' => 'deposit', 'method_name' => $pmName, 'provider' => $verifyMode,
                                'auto_verify' => 1, 'amount' => $amt, 'net_amount' => 0, 'bonus_pct' => 0,
                                'ref_number' => $refClean, 'status' => 'rejected', 'reason' => 'below_min', 'date' => date('Y-m-d H:i')
                            ];
                            setState($db, $botId, $tgId, '');
                            saveDB($db);
                            sendMsg($token, $chatId, "❌ تم رفض الطلب تلقائياً (#{$txId}): المبلغ (" . fmtSettingVal($amt) . ") أقل من الحد الأدنى (" . fmtSettingVal($pmMinAmt) . ").", getUserMainKeyboard($bot, $user));
                            sendGroupAlert($db, $bot, 'group_alerts', "🚫 <b>رفض تلقائي فوري #{$txId} (أقل من الحد الأدنى)</b>\n💳 الطريقة: <b>" . htmlspecialchars($pmName) . "</b>\n👤 {$fullName} (<code>{$tgId}</code>)\n💰 المبلغ: " . fmtSettingVal($amt) . "\n🧾 رقم العملية: <code>" . htmlspecialchars($refClean) . "</code>");
                            exit('OK');
                        }

                        $isFirstDep = empty($user['deposits_count']);
                        if ($isFirstDep) {
                            $bonusPct = (float)($bot['first_deposit_bonus_pct'] ?? 0);
                        } elseif ($pmRate !== null && $pmRate !== '') {
                            $bonusPct = (float)$pmRate;
                        } else {
                            $bonusPct = (float)($bot['deposit_bonus_pct'] ?? 0);
                        }
                        $net = $amt + ($amt * ($bonusPct / 100));
                        $txId = $db['next_tx_id']++;
                        $db['deposit_refs'][] = "{$botId}_" . strtolower($refClean);
                        $user['balance'] += $net;
                        $user['deposits_count'] = ($user['deposits_count'] ?? 0) + 1;
                        $db['transactions'][] = [
                            'id' => $txId, 'bot_id' => $botId, 'tg_id' => $tgId, 'user_name' => $fullName,
                            'type' => 'deposit', 'method_name' => $pmName, 'provider' => $verifyMode,
                            'auto_verify' => 1, 'amount' => $amt, 'net_amount' => $net, 'bonus_pct' => $bonusPct,
                            'ref_number' => $refClean, 'status' => 'approved', 'auto' => 1, 'date' => date('Y-m-d H:i')
                        ];
                        setState($db, $botId, $tgId, '');
                        saveDB($db);
                        $convNote = !empty($chk['raw_currency']) ? "\n💱 التحويل: <code>" . fmtSettingVal($chk['raw_amount']) . " " . htmlspecialchars($chk['raw_currency']) . " → " . fmtSettingVal($amt) . "</code>" : "";
                        sendMsg($token, $chatId, "✅ تم التحقق وقبول الحوالة تلقائياً (#{$txId})!{$convNote}\n💵 المبلغ: <b>" . number_format($amt) . "</b>\n🎁 البونص: <b>{$bonusPct}%</b>\n💰 المضاف لرصيدك: <b>" . number_format($net) . "</b>", getUserMainKeyboard($bot, $user));
                        sendGroupAlert($db, $bot, $verifyMode === 'usdt' ? 'group_usdt' : 'group_shamcash', "📊 <b>تقرير إيداع تلقائي مقبول #{$txId}</b>\n💳 الطريقة: <b>" . htmlspecialchars($pmName) . "</b>\n👤 {$fullName} (<code>{$tgId}</code>)\n💰 المبلغ: <b>" . number_format($amt) . "</b>\n🎁 الصافي المضاف: <b>" . number_format($net) . "</b>\n🧾 رقم العملية: <code>" . htmlspecialchars($refClean) . "</code>");
                        exit('OK');
                    } else {
                        $txId = $db['next_tx_id']++;
                        $reasonTxt = $chk['reason'] ?? 'العملية غير واصلة';
                        $db['transactions'][] = [
                            'id' => $txId, 'bot_id' => $botId, 'tg_id' => $tgId, 'user_name' => $fullName,
                            'type' => 'deposit', 'method_name' => $pmName, 'provider' => $verifyMode,
                            'auto_verify' => 1, 'amount' => 0, 'net_amount' => 0, 'bonus_pct' => 0,
                            'ref_number' => $refClean, 'status' => 'rejected', 'reason' => $reasonTxt, 'date' => date('Y-m-d H:i')
                        ];
                        setState($db, $botId, $tgId, '');
                        saveDB($db);
                        sendMsg($token, $chatId, "❌ تم رفض طلب الشحن تلقائياً (#{$txId}): العملية <code>" . htmlspecialchars($refClean) . "</code> غير واصلة إلى حساب الاستلام.", getUserMainKeyboard($bot, $user));
                        sendGroupAlert($db, $bot, 'group_alerts', "🚫 <b>رفض تلقائي فوري #{$txId} (العملية غير واصلة)</b>\n💳 الطريقة: <b>" . htmlspecialchars($pmName) . "</b>\n👤 {$fullName} (<code>{$tgId}</code>)\n🧾 رقم العملية: <code>" . htmlspecialchars($refClean) . "</code>\nالسبب: " . htmlspecialchars($reasonTxt));
                        exit('OK');
                    }
                } else {
                    setState($db, $botId, $tgId, 'await_deposit_amt', [
                        'ref'         => $refClean,
                        'pm_name'     => $pmName,
                        'pm_rate'     => $pmRate,
                        'auto_verify' => $autoVerify,
                        'verify_mode' => $verifyMode,
                        'pm_min_amt'  => $pmMinAmt
                    ]);
                    sendMsg($token, $chatId, "💵 أرسل المبلغ الذي قمت بتحويله:");
                }
            }
            elseif ($state['step'] === 'await_deposit_amt') {
                $amt = (float)$text;
                $pmMinAmt = (float)($state['temp']['pm_min_amt'] ?? ($bot['min_deposit'] ?? 0));
                if ($amt <= 0 || $amt < $pmMinAmt) {
                    sendMsg($token, $chatId, "❌ المبلغ أقل من الحد الأدنى (" . fmtSettingVal($pmMinAmt) . "). أرسل مبلغاً صحيحاً:");
                } else {
                    $ref = $state['temp']['ref'];
                    if (isDuplicateTxRef($db, $botId, $ref)) {
                        setState($db, $botId, $tgId, '');
                        sendMsg($token, $chatId, "❌ رقم العملية هذا مستخدم مسبقاً!", getUserMainKeyboard($bot, $user));
                        exit('OK');
                    }
                    $pmName     = $state['temp']['pm_name'] ?? 'شحن';
                    $pmRate     = $state['temp']['pm_rate'] ?? null;
                    $autoVerify = !empty($state['temp']['auto_verify']) ? 1 : 0;
                    $verifyMode = $state['temp']['verify_mode'] ?? 'manual';
                    $isFirstDep = empty($user['deposits_count']);
                    if ($isFirstDep) {
                        $bonusPct = (float)($bot['first_deposit_bonus_pct'] ?? 0);
                    } elseif ($pmRate !== null && $pmRate !== '') {
                        $bonusPct = (float)$pmRate;
                    } else {
                        $bonusPct = (float)($bot['deposit_bonus_pct'] ?? 0);
                    }
                    $net = $amt + ($amt * ($bonusPct / 100));
                    $txId = $db['next_tx_id']++;
                    $db['deposit_refs'][] = "{$botId}_" . strtolower($ref);
                    $db['transactions'][] = [
                        'id' => $txId, 'bot_id' => $botId, 'tg_id' => $tgId, 'user_name' => $fullName,
                        'type' => 'deposit', 'method_name' => $pmName, 'provider' => $verifyMode,
                        'auto_verify' => $autoVerify, 'amount' => $amt, 'net_amount' => $net, 'bonus_pct' => $bonusPct,
                        'ref_number' => $ref, 'status' => 'pending', 'date' => date('Y-m-d H:i')
                    ];
                    setState($db, $botId, $tgId, '');
                    sendMsg($token, $chatId, "⏳ تم إرسال طلب الإيداع رقم <b>#{$txId}</b> للمراجعة (البونص المطبق: <b>{$bonusPct}%</b>).", getUserMainKeyboard($bot, $user));

                    $kb = ['inline_keyboard' => [[['text' => '✅ قبول', 'callback_data' => "approve_tx_{$txId}"], ['text' => '❌ رفض', 'callback_data' => "reject_tx_{$txId}"]]]];
                    $alertBody = "📥 <b>طلب إيداع #{$txId}</b>\n💳 الطريقة: <b>" . htmlspecialchars($pmName) . "</b>\n👤 {$fullName} (<code>{$tgId}</code>)\n💰 المبلغ: <b>" . number_format($amt) . "</b>\n🎁 البونص: {$bonusPct}%\n🧾 رقم العملية: <code>{$ref}</code>";
                    sendGroupAlert($db, $bot, $verifyMode === 'usdt' ? 'group_usdt' : 'group_shamcash', $alertBody, $kb);
                }
            }
            elseif ($state['step'] === 'await_withdraw_amount') {
                $amt = (float)$text;
                $minWit = (float)($bot['min_withdraw'] ?? 0);
                if ($amt <= 0 || $amt < $minWit || $amt > $user['balance']) {
                    sendMsg($token, $chatId, "❌ رصيدك غير كافٍ أو المبلغ أقل من الحد الأدنى للسحب (" . fmtSettingVal($minWit) . ").");
                } else {
                    $witMethods = [];
                    foreach ($bot['payment_methods'] ?? [] as $idx => $pm) {
                        if (!empty($pm['active']) && ($pm['type'] ?? 'both') !== 'deposit') {
                            $modeBadge = !empty($pm['auto_verify']) ? '⚡' : '✋';
                            $witMethods[] = [['text' => "{$modeBadge} " . $pm['name'], 'callback_data' => "uwit_pm_{$idx}"]];
                        }
                    }
                    if (!empty($witMethods)) {
                        setState($db, $botId, $tgId, 'await_withdraw_select_pm', ['amt' => $amt]);
                        sendMsg($token, $chatId, "💸 مبلغ السحب: <b>" . fmtSettingVal($amt) . "</b>\nاختر طريقة السحب أولاً:", ['inline_keyboard' => $witMethods]);
                    } else {
                        setState($db, $botId, $tgId, 'await_withdraw_wallet', [
                            'amt'         => $amt,
                            'pm_name'     => 'سحب عام',
                            'pm_fee'      => (float)($bot['withdraw_fee_pct'] ?? 0),
                            'auto_verify' => 0,
                            'verify_mode' => 'manual'
                        ]);
                        sendMsg($token, $chatId, "💳 أرسل رقم المحفظة / الحساب لاستلام السحب:");
                    }
                }
            }
            elseif ($state['step'] === 'await_withdraw_wallet') {
                $amt = (float)$state['temp']['amt'];
                $pmName = $state['temp']['pm_name'] ?? 'سحب';
                $autoVerify = !empty($state['temp']['auto_verify']) ? 1 : 0;
                $verifyMode = $state['temp']['verify_mode'] ?? 'manual';
                $feePct = isset($state['temp']['pm_fee']) ? (float)$state['temp']['pm_fee'] : (float)($bot['withdraw_fee_pct'] ?? 0);
                $net = $amt - ($amt * ($feePct / 100));
                $txId = $db['next_tx_id']++;
                $idemKey = generateUuidV4();
                $user['balance'] -= $amt;
                $user['last_bot_withdraw_ts'] = time();
                $db['transactions'][] = [
                    'id' => $txId, 'bot_id' => $botId, 'tg_id' => $tgId, 'user_name' => $fullName,
                    'type' => 'withdraw', 'method_name' => $pmName, 'provider' => $verifyMode,
                    'auto_verify' => $autoVerify, 'amount' => $amt, 'net_amount' => $net, 'wallet' => $text,
                    'idempotency_key' => $idemKey, 'status' => 'pending', 'date' => date('Y-m-d H:i')
                ];
                setState($db, $botId, $tgId, '');
                sendMsg($token, $chatId, "🧾 تم تسجيل طلب السحب <b>#{$txId}</b> عبر <b>" . htmlspecialchars($pmName) . "</b> بمبلغ صافي <b>" . number_format($net) . "</b>.", getUserMainKeyboard($bot, $user));

                $kb = ['inline_keyboard' => [[['text' => '✅ تم التحويل', 'callback_data' => "approve_tx_{$txId}"], ['text' => '❌ رفض وإرجاع', 'callback_data' => "reject_tx_{$txId}"]]]];
                sendGroupAlert($db, $bot, 'group_withdraws', "📤 <b>طلب سحب #{$txId}</b>\n💳 الطريقة: <b>" . htmlspecialchars($pmName) . "</b>\n👤 {$fullName} (<code>{$tgId}</code>)\n💰 الصافي: <b>" . number_format($net) . "</b>\n💳 المحفظة: <code>{$text}</code>", $kb);
            }
            elseif ($state['step'] === 'await_gift_code') {
                $ok = false;
                foreach ($db['gift_codes'] as &$g) {
                    if ($g['bot_id'] == $botId && strcasecmp($g['code'], $text) === 0 && $g['used_count'] < $g['max_uses']) {
                        $g['used_count']++; $user['balance'] += $g['amount']; $ok = $g['amount']; break;
                    }
                }
                setState($db, $botId, $tgId, '');
                sendMsg($token, $chatId, $ok ? "🎉 تم تفعيل الكود وإضافة <b>" . number_format($ok) . "</b> لرصيدك!" : "❌ الكود غير صالح أو منتهي.", getUserMainKeyboard($bot, $user));
            }
            elseif ($state['step'] === 'await_support') {
                setState($db, $botId, $tgId, '');
                sendGroupAlert($db, $bot, 'group_support', "💬 <b>رسالة دعم جديدة</b>\n👤 {$fullName} (<code>{$tgId}</code>)\n\n{$text}");
                sendMsg($token, $chatId, "✅ تم إرسال رسالتك للدعم الفني.", getUserMainKeyboard($bot, $user));
            }
        }
    }
    exit('OK');
}

// =========================================================================
// 5. مصادقة اللوحة الخارجية + النماذج (POST)
// =========================================================================
$expectedToken = hash_hmac('sha256', ADMIN_EMAIL . '|' . ADMIN_PASS, AUTH_SECRET);
if (isset($_GET['logout'])) {
    setcookie('admin_auth', '', time() - 3600, '/', '', true, true);
    header("Location: " . BASE_URL); exit;
}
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
    if ($checkSubBot && hash_equals((string)($checkSubBot['sub_panel_token'] ?? ''), $subTokenParam)) {
        $isSubBotLogged = true;
    }
}
$isLogged = $isMainLogged || $isSubBotLogged;

$flash = '';
$cashierCheckResult = null;
$showAccountsQrModal = false;
$syriaAccountsData = [];

if ($isLogged && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($isMainLogged && isset($_POST['clear_error_logs'])) {
        $db['error_logs'] = [];
        saveDB($db);
        $flash = "🧹 تم مسح سجل مصحح الأخطاء";
    }

    if ($isMainLogged && isset($_POST['create_bot'])) {
        $id = $db['next_bot_id']++;
        $tk = trim($_POST['token']);
        $bName = trim($_POST['name']);
        $copySourceId = (int)($_POST['copy_from_bot_id'] ?? 0);
        $me = tgReq($tk, 'getMe');
        $bUser = $me['result']['username'] ?? '';

        if ($copySourceId > 0) {
            $srcBot = getBotById($db, $copySourceId);
            if ($srcBot) {
                $db['bots'][] = applyCopiedBotSettings($srcBot, $id, $bName, $tk, $bUser);
            } else {
                $db['bots'][] = getDefaultBotConfig($id, $bName, $tk, $bUser);
            }
        } else {
            $db['bots'][] = getDefaultBotConfig($id, $bName, $tk, $bUser);
        }

        saveDB($db);
        tgReq($tk, 'setWebhook', ['url' => BASE_URL . "?webhook=1&bot_id={$id}"]);
        header("Location: ?page=bot&id={$id}"); exit;
    }

    if (isset($_POST['web_tx_action']) && isset($_POST['tx_id'])) {
        $txId = (int)$_POST['tx_id'];
        $act  = $_POST['web_tx_action'];
        foreach ($db['transactions'] as &$tx) {
            if ($tx['id'] == $txId && $tx['status'] === 'pending') {
                if ($isSubBotLogged && (int)($tx['bot_id'] ?? 0) !== $subBotId) continue;
                $b = getBotById($db, $tx['bot_id']);
                if ($b) {
                    $dec = processTransactionDecision($db, $b, $tx, $act);
                    $flash = $dec['msg'] ?? '';
                }
                saveDB($db);
                break;
            }
        }
    }

    if (isset($_POST['bot_id'])) {
        $targetBotId = (int)$_POST['bot_id'];
        if ($isSubBotLogged && $targetBotId !== $subBotId) {
            $targetBotId = 0;
        }
        $b = $targetBotId > 0 ? getBotById($db, $targetBotId) : null;
        if ($b) {
            if ($isMainLogged && isset($_POST['check_cashier_status'])) {
                $cashierCheckResult = testCashierConnectionDetailed($b, $db);
                $cashierCheckResult['bot_name'] = $b['name'];
                saveDB($db);
            }
            if ($isMainLogged && isset($_POST['save_cashier'])) {
                $b['cashier_url'] = $_POST['cashier_url']; $b['cashier_user'] = $_POST['cashier_user'];
                if (!empty($_POST['cashier_pass'])) $b['cashier_pass'] = $_POST['cashier_pass'];
                $b['parent_id'] = $_POST['parent_id']; $b['currency'] = $_POST['currency'];
                $b['user_suffix'] = $_POST['user_suffix']; $b['proxy_url'] = $_POST['proxy_url'];
                saveDB($db); $flash = "✅ تم حفظ إعدادات الكاشيرة بنجاح";
            }
            if (isset($_POST['save_full_settings'])) {
                $b['notify_user_decisions'] = !empty($_POST['notify_user_decisions']) ? 1 : 0;
                $b['require_receipt_photo'] = !empty($_POST['require_receipt_photo']) ? 1 : 0;
                $b['auto_ref_payout']       = !empty($_POST['auto_ref_payout']) ? 1 : 0;
                $b['daily_report_enabled']  = !empty($_POST['daily_report_enabled']) ? 1 : 0;
                $b['loss_calc_mode']         = in_array($_POST['loss_calc_mode'] ?? 'site_ops', ['site_ops', 'bot_ops'], true) ? $_POST['loss_calc_mode'] : 'site_ops';
                $b['syp_cashback_enabled']   = !empty($_POST['syp_cashback_enabled']) ? 1 : 0;
                $b['syp_cashback_pct']       = (float)($_POST['syp_cashback_pct'] ?? 5);
                $b['syp_cashback_min_loss']  = (float)($_POST['syp_cashback_min_loss'] ?? 3000);
                $b['daily_cashback_enabled'] = !empty($_POST['daily_cashback_enabled']) ? 1 : 0;
                $b['daily_cashback_pct']     = (float)($_POST['daily_cashback_pct'] ?? 5);
                if ($isMainLogged) {
                    $b['dev_btn_enabled'] = !empty($_POST['dev_btn_enabled']) ? 1 : 0;
                }
                $b['dev_btn_name'] = trim($_POST['dev_btn_name'] ?? 'مبرمج بوتات');
                $b['dev_contact']  = trim($_POST['dev_contact'] ?? '');
                $b['wheel_enabled']     = !empty($_POST['wheel_enabled']) ? 1 : 0;
                $b['wheel_min_deposit'] = (float)($_POST['wheel_min_deposit'] ?? 1000);
                $b['wheel_daily_limit'] = max(1, (int)($_POST['wheel_daily_limit'] ?? 1));

                $newSlots = [];
                $sColors = $_POST['w_color'] ?? [];
                $sLabels = $_POST['w_label'] ?? [];
                $sAmts   = $_POST['w_amount'] ?? [];
                $sCash   = $_POST['w_from_cashier'] ?? [];
                for ($i = 0; $i < count($sColors); $i++) {
                    if (!empty($_POST['del_wheel_idx']) && (int)$_POST['del_wheel_idx'] === $i) continue;
                    $newSlots[] = [
                        'color'        => trim((string)($sColors[$i] ?? '#22c55e')),
                        'label'        => trim((string)($sLabels[$i] ?? 'حظ أوفر')),
                        'amount'       => (float)($sAmts[$i] ?? 0),
                        'from_cashier' => !empty($sCash[$i]) ? 1 : 0
                    ];
                }
                if (!empty($_POST['add_wheel_slot'])) {
                    $newSlots[] = ['color' => '#3b82f6', 'label' => 'جائزة جديدة', 'amount' => 10, 'from_cashier' => 0];
                }
                $b['wheel_slots'] = $newSlots;

                if ($isMainLogged) {
                    $custList = [];
                    $cLbls = $_POST['cust_label'] ?? [];
                    $cReps = $_POST['cust_reply'] ?? [];
                    for ($i = 0; $i < count($cLbls); $i++) {
                        if (!empty($_POST['del_cust_idx']) && (int)$_POST['del_cust_idx'] === $i) continue;
                        $cl = trim((string)($cLbls[$i] ?? ''));
                        if ($cl !== '') {
                            $custList[] = [
                                'label' => $cl,
                                'reply' => trim((string)($cReps[$i] ?? ''))
                            ];
                        }
                    }
                    if (!empty($_POST['add_cust_btn'])) {
                        $custList[] = ['label' => 'زر جديد', 'reply' => 'مرحباً بك'];
                    }
                    $b['custom_buttons'] = $custList;
                }

                $b['force_channel']       = trim($_POST['force_channel'] ?? '');
                $b['force_channel_url']   = trim($_POST['force_channel_url'] ?? '');
                $b['force_channel_check'] = !empty($_POST['force_channel_check']) ? 1 : 0;
                $b['site_url']            = trim($_POST['site_url'] ?? 'https://www.ichancy300.com');
                $b['site_url_2']          = trim($_POST['site_url_2'] ?? '');
                $b['support_username']    = trim($_POST['support_username'] ?? '');
                $b['player_email_domain'] = trim($_POST['player_email_domain'] ?? 'player.nsp');
                $b['min_deposit']               = (float)($_POST['min_deposit'] ?? 0);
                $b['min_withdraw']              = (float)($_POST['min_withdraw'] ?? 200);
                $b['min_site_deposit']          = (float)($_POST['min_site_deposit'] ?? 200);
                $b['site_withdraw_wait_min']    = (float)($_POST['site_withdraw_wait_min'] ?? 30);
                $b['site_withdraw_fee_pct']     = (float)($_POST['site_withdraw_fee_pct'] ?? 0);
                $b['bot_withdraw_interval_min'] = (float)($_POST['bot_withdraw_interval_min'] ?? 0);
                $b['site_transfer_rate']        = (float)($_POST['site_transfer_rate'] ?? 1);
                $b['ref_check_age_min']         = (float)($_POST['ref_check_age_min'] ?? 15);
                $b['withdraw_fee_pct']          = (float)($_POST['withdraw_fee_pct'] ?? 10);
                $b['transfer_fee_pct']          = (float)($_POST['transfer_fee_pct'] ?? 0);
                $b['signup_bonus_amt']          = (float)($_POST['signup_bonus_amt'] ?? 0);
                $b['first_deposit_bonus_pct']   = (float)($_POST['first_deposit_bonus_pct'] ?? 25);
                $b['deposit_bonus_pct']         = (float)($_POST['deposit_bonus_pct'] ?? 15);
                $b['usd_rate']                  = (float)($_POST['usd_rate'] ?? 150);
                $b['ref_pct']                   = (float)($_POST['ref_pct'] ?? 5);
                $b['min_active_refs']           = (int)($_POST['min_active_refs'] ?? 3);
                $b['ref_payout_days']           = (int)($_POST['ref_payout_days'] ?? 10);
                $b['cashback_pct']              = (float)($_POST['cashback_pct'] ?? 5);
                $b['debt_weekly_loss_min']      = (float)($_POST['debt_weekly_loss_min'] ?? 3000);
                $b['welcome_msg']     = trim($_POST['welcome_msg'] ?? '');
                $b['offers_text']     = trim($_POST['offers_text'] ?? '');
                $b['terms_text']      = trim($_POST['terms_text'] ?? '');
                $b['maintenance_msg'] = trim($_POST['maintenance_msg'] ?? '');

                $btnLabels  = $_POST['ub_label'] ?? [];
                $btnRows    = $_POST['ub_row'] ?? [];
                $btnEnabled = $_POST['ub_enabled'] ?? [];
                foreach ($b['user_buttons'] as $uIdx => &$ubItem) {
                    if (isset($btnLabels[$uIdx])) {
                        $ubItem['label'] = trim((string)$btnLabels[$uIdx]);
                    }
                    if (isset($btnRows[$uIdx]) && in_array((int)$btnRows[$uIdx], [1, 2, 3], true)) {
                        $ubItem['row'] = (int)$btnRows[$uIdx];
                    }
                    if ($isMainLogged) {
                        $ubItem['enabled'] = !empty($btnEnabled[$uIdx]) ? 1 : 0;
                    }
                }

                saveDB($db);
                $flash = "✅ تم حفظ الإعدادات بنجاح";
            }
            if ($isMainLogged && isset($_POST['save_api_key'])) {
                if (!empty($_POST['api_syria_key'])) $b['api_syria_key'] = trim($_POST['api_syria_key']);
                if (isset($_POST['api_syria_url'])) $b['api_syria_url'] = trim($_POST['api_syria_url']);
                if (isset($_POST['syriatel_pin'])) $b['syriatel_pin'] = trim($_POST['syriatel_pin']);
                if (isset($_POST['shamcash_confirm_code'])) $b['shamcash_confirm_code'] = trim($_POST['shamcash_confirm_code']);
                $b['auto_approve_syria'] = !empty($_POST['auto_approve_syria']) ? 1 : 0;
                $b['auto_payout_syria']  = !empty($_POST['auto_payout_syria']) ? 1 : 0;
                saveDB($db);
                $flash = "✅ تم حفظ مفتاح API SYRIA والإعدادات بنجاح";
            }
            if ($isMainLogged && isset($_POST['show_accounts_qr'])) {
                if (!empty($_POST['api_syria_key'])) $b['api_syria_key'] = trim($_POST['api_syria_key']);
                $accRes = apiSyriaRequest($b, 'GET', ['resource' => 'accounts', 'action' => 'list']);
                if (!empty($accRes['ok'])) {
                    $syriaAccountsData = $accRes['data'];
                    $showAccountsQrModal = true;
                    saveDB($db);
                } else {
                    $flash = "❌ تعذر جلب الحسابات و QR: " . htmlspecialchars($accRes['error'] ?? 'تأكد من مفتاح API');
                }
            }
            if ($isMainLogged && isset($_POST['add_method_card'])) {
                $name = trim($_POST['pm_name'] ?? '');
                $addr = trim($_POST['pm_address'] ?? '');
                $type = in_array($_POST['pm_type'] ?? 'deposit', ['both', 'deposit', 'withdraw'], true) ? $_POST['pm_type'] : 'deposit';
                $rate = (isset($_POST['pm_rate']) && $_POST['pm_rate'] !== '') ? (float)$_POST['pm_rate'] : null;
                $minA = (isset($_POST['pm_min_amt']) && $_POST['pm_min_amt'] !== '') ? (float)$_POST['pm_min_amt'] : 0;
                $autoV = !empty($_POST['pm_auto_verify']) ? 1 : 0;
                $vMode = in_array($_POST['pm_verify_mode'] ?? 'shamcash', ['manual', 'shamcash', 'syriatel', 'usdt'], true) ? $_POST['pm_verify_mode'] : 'shamcash';
                $apiW  = trim($_POST['pm_api_wallet'] ?? $addr);
                $qrImg = trim($_POST['pm_qr_image'] ?? '');
                if ($qrImg === '' && $addr !== '') $qrImg = buildQrImageUrl($addr);
                $instr = trim($_POST['pm_instructions'] ?? '');

                if ($name !== '') {
                    $b['payment_methods'][] = [
                        'name' => $name, 'address' => $addr, 'type' => $type, 'rate_pct' => $rate,
                        'min_amt' => $minA, 'auto_verify' => $autoV, 'verify_mode' => $vMode,
                        'api_wallet' => $apiW, 'qr_image' => $qrImg, 'instructions' => $instr, 'active' => 1
                    ];
                    saveDB($db);
                    $flash = "✅ تم إضافة طريقة الدفع وحفظ QR الحساب المستلم بنجاح";
                }
            }
            if ($isMainLogged && isset($_POST['update_method_card']) && isset($_POST['pm_idx'])) {
                $idx = (int)$_POST['pm_idx'];
                if (isset($b['payment_methods'][$idx])) {
                    $curPm = &$b['payment_methods'][$idx];
                    $curPm['name'] = trim($_POST['pm_name'] ?? $curPm['name']);
                    $curPm['address'] = trim($_POST['pm_address'] ?? $curPm['address']);
                    $curPm['type'] = in_array($_POST['pm_type'] ?? 'deposit', ['both', 'deposit', 'withdraw'], true) ? $_POST['pm_type'] : 'deposit';
                    $curPm['rate_pct'] = (isset($_POST['pm_rate']) && $_POST['pm_rate'] !== '') ? (float)$_POST['pm_rate'] : null;
                    $curPm['min_amt'] = (isset($_POST['pm_min_amt']) && $_POST['pm_min_amt'] !== '') ? (float)$_POST['pm_min_amt'] : 0;
                    $curPm['auto_verify'] = !empty($_POST['pm_auto_verify']) ? 1 : 0;
                    $curPm['verify_mode'] = in_array($_POST['pm_verify_mode'] ?? 'shamcash', ['manual', 'shamcash', 'syriatel', 'usdt'], true) ? $_POST['pm_verify_mode'] : 'shamcash';
                    $curPm['api_wallet'] = trim($_POST['pm_api_wallet'] ?? $curPm['address']);
                    $newQr = trim($_POST['pm_qr_image'] ?? '');
                    if ($newQr !== '') $curPm['qr_image'] = $newQr;
                    elseif (empty($curPm['qr_image']) && $curPm['address'] !== '') $curPm['qr_image'] = buildQrImageUrl($curPm['address']);
                    $curPm['instructions'] = trim($_POST['pm_instructions'] ?? '');
                    $curPm['active'] = !empty($_POST['pm_active']) ? 1 : 0;
                    saveDB($db);
                    $flash = "✅ تم حفظ تعديلات الطريقة <b>" . htmlspecialchars($curPm['name']) . "</b>";
                }
            }
            if ($isMainLogged && isset($_POST['delete_pm']) && isset($_POST['pm_idx'])) {
                $idx = (int)$_POST['pm_idx'];
                if (isset($b['payment_methods'][$idx])) {
                    array_splice($b['payment_methods'], $idx, 1);
                    saveDB($db); $flash = "🗑️ تم حذف الطريقة";
                }
            }
            if (isset($_POST['clear_user_site']) && !empty($_POST['u_key'])) {
                $uk = $_POST['u_key'];
                if (isset($db['users'][$uk]) && (int)($db['users'][$uk]['bot_id'] ?? 0) == $b['id']) {
                    $db['users'][$uk]['site_username'] = '';
                    $db['users'][$uk]['site_password'] = '';
                    $db['users'][$uk]['site_player_id'] = '';
                    saveDB($db); $flash = "✅ تم حذف حساب الموقع للمستخدم ليتمكن من إنشاء حساب جديد";
                }
            }
            if (isset($_POST['save_groups'])) {
                $b['group_new_users']    = trim($_POST['group_new_users'] ?? '');
                $b['group_new_accounts'] = trim($_POST['group_new_accounts'] ?? '');
                $b['group_shamcash']     = trim($_POST['group_shamcash'] ?? '');
                $b['group_usdt']         = trim($_POST['group_usdt'] ?? '');
                $b['group_withdraws']    = trim($_POST['group_withdraws'] ?? '');
                $b['group_site_ops']     = trim($_POST['group_site_ops'] ?? '');
                $b['group_alerts']       = trim($_POST['group_alerts'] ?? '');
                $b['group_support']      = trim($_POST['group_support'] ?? '');
                $b['group_deposits']     = $b['group_shamcash'];
                saveDB($db); $flash = "✅ تم حفظ ربط الكروبات بنجاح";
            }
            if (isset($_POST['add_admin']) && !empty($_POST['admin_id'])) {
                $b['admins'][] = trim($_POST['admin_id']);
                $b['admins'] = array_values(array_unique($b['admins']));
                saveDB($db); $flash = "✅ تم إضافة المشرف";
            }
            if (isset($_POST['update_user_bal']) && !empty($_POST['u_key'])) {
                $uk = $_POST['u_key'];
                if (isset($db['users'][$uk]) && (int)($db['users'][$uk]['bot_id'] ?? 0) == $b['id']) {
                    $db['users'][$uk]['balance'] = (float)$_POST['new_bal'];
                    saveDB($db); $flash = "✅ تم تحديث رصيد المستخدم";
                }
            }
            if (isset($_POST['send_broadcast']) && !empty($_POST['bc_text'])) {
                $c = 0;
                foreach ($db['users'] as $u) if ($u['bot_id'] == $b['id']) { sendMsg($b['token'], $u['tg_id'], $_POST['bc_text']); $c++; }
                $flash = "📢 تم إرسال الإذاعة إلى {$c} مستخدم";
            }
            if ($isMainLogged && isset($_POST['toggle_bot'])) {
                $b['is_active'] = empty($b['is_active']) ? 1 : 0;
                saveDB($db); $flash = "✅ تم تحديث حالة البوت";
            }
            if (isset($_POST['add_gift'])) {
                $db['gift_codes'][] = ['id' => $db['next_gift_id']++, 'bot_id' => $b['id'], 'code' => strtoupper(trim($_POST['code'])), 'amount' => (float)$_POST['amount'], 'max_uses' => (int)$_POST['max_uses'], 'used_count' => 0];
                saveDB($db); $flash = "🎁 تم إنشاء كود الهدية";
            }
        }
    }
}

$page = $_GET['page'] ?? ($isSubBotLogged ? 'bot' : 'bots');
if ($isSubBotLogged) {
    $page = 'bot';
    $_GET['id'] = $subBotId;
}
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
        :root { --bg:#090d16; --card:#111827; --card2:#0f1623; --border:#1f2937; --green:#10b981; --green-bg:rgba(16,185,129,0.12); --red:#ef4444; --text:#f3f4f6; --muted:#9ca3af; }
        * { box-sizing:border-box; font-family:'Segoe UI',Tahoma,sans-serif; }
        body { margin:0; background:var(--bg); color:var(--text); padding-bottom:40px; }
        .topbar { background:#0b111d; border-bottom:1px solid var(--border); padding:12px 16px; display:flex; align-items:center; justify-content:space-between; gap:12px; position:sticky; top:0; z-index:50; }
        .brand { display:flex; align-items:center; gap:8px; font-weight:800; font-size:16px; color:#fff; text-decoration:none; }
        .brand-icon { background:var(--green-bg); color:var(--green); padding:6px 9px; border-radius:10px; border:1px solid rgba(16,185,129,0.3); }
        .nav-links { display:flex; gap:6px; overflow-x:auto; }
        .nav-links a { color:var(--muted); text-decoration:none; font-size:13px; padding:7px 12px; border-radius:8px; white-space:nowrap; }
        .nav-links a.active, .nav-links a:hover { background:#1f2937; color:#fff; }
        .wrap { max-width:960px; margin:18px auto; padding:0 14px; }
        .card { background:var(--card); border:1px solid var(--border); border-radius:14px; padding:18px; margin-bottom:14px; }
        .badge { display:inline-flex; align-items:center; gap:5px; padding:4px 10px; border-radius:20px; font-size:12px; font-weight:600; }
        .badge-on { background:var(--green-bg); color:var(--green); border:1px solid rgba(16,185,129,0.25); }
        .badge-off { background:rgba(239,68,68,0.12); color:var(--red); border:1px solid rgba(239,68,68,0.25); }
        .tabs { display:flex; gap:8px; overflow-x:auto; border-bottom:1px solid var(--border); padding-bottom:10px; margin-bottom:16px; }
        .tabs a { color:var(--muted); text-decoration:none; font-size:13px; padding:6px 12px; border-radius:8px; white-space:nowrap; }
        .tabs a.active { color:var(--green); background:var(--green-bg); font-weight:700; }
        label { display:block; font-size:13px; color:var(--muted); margin-bottom:5px; }
        input, textarea, select { width:100%; background:#090d16; border:1px solid #374151; color:#fff; padding:11px 12px; border-radius:10px; margin-bottom:12px; font-size:14px; }
        input[type="checkbox"] { width:auto; margin:0 0 0 6px; }
        input[type="color"] { width:44px; height:38px; padding:2px; margin:0; border-radius:8px; }
        input:focus, textarea:focus { outline:none; border-color:var(--green); }
        .btn { background:var(--green); color:#042f2e; border:none; padding:10px 18px; border-radius:10px; font-weight:700; cursor:pointer; font-size:14px; }
        .btn-sm { padding:6px 10px; font-size:12px; border-radius:8px; }
        .btn-dark { background:#1f2937; color:#e5e7eb; border:1px solid #374151; }
        .btn-red { background:rgba(239,68,68,0.15); color:var(--red); border:1px solid rgba(239,68,68,0.3); }
        .grid2 { display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:12px; }
        table { width:100%; border-collapse:collapse; font-size:13px; }
        th, td { padding:10px 8px; border-bottom:1px solid var(--border); text-align:right; }
        th { color:var(--muted); font-weight:600; }
        .alert { background:var(--green-bg); border:1px solid var(--green); color:var(--green); padding:12px; border-radius:10px; margin-bottom:14px; font-size:14px; }
        .alert-err { background:rgba(239,68,68,0.12); border:1px solid var(--red); color:#fca5a5; padding:12px; border-radius:10px; margin-bottom:14px; font-size:14px; }
        .stat-val { font-size:24px; font-weight:800; color:#fff; margin-top:4px; }
        .hint-box { background:#090d16; border:1px solid #1f2937; border-radius:10px; padding:12px; font-size:12.5px; color:var(--muted); line-height:1.7; margin-bottom:14px; }
        .chk-row { display:flex; align-items:center; margin-bottom:10px; font-size:13.5px; color:#e5e7eb; }
        .acc-qr-card { background:#090d16; border:1px solid #1f2937; border-radius:12px; padding:12px; display:flex; justify-content:space-between; align-items:center; gap:12px; margin-bottom:10px; }
        .acc-qr-card img { width:105px; height:105px; border-radius:8px; background:#fff; padding:4px; flex-shrink:0; }
        .method-card { background:#0b111d; border:1px solid #1f2937; border-radius:14px; padding:16px; margin-bottom:14px; }
        .qr-preview-box { display:flex; align-items:center; gap:12px; background:#090d16; border:1px solid #1f2937; border-radius:10px; padding:10px; margin-bottom:12px; }
        .qr-preview-box img { width:72px; height:72px; border-radius:8px; background:#fff; padding:4px; }
        .sub-box { background:#090d16; border:1px solid #1f2937; border-radius:12px; padding:14px; margin-bottom:14px; }
        .wheel-slot-row { display:flex; align-items:center; gap:8px; background:#0b111d; border:1px solid #1f2937; border-radius:10px; padding:8px; margin-bottom:8px; flex-wrap:wrap; }
        .btn-order-row { display:flex; align-items:center; justify-content:space-between; gap:8px; background:#090d16; border:1px solid #1f2937; border-radius:10px; padding:8px 10px; margin-bottom:8px; flex-wrap:wrap; }
        .sticky-save { position:sticky; bottom:12px; z-index:40; }
    </style>
    <script>
        function copyAddr(val) {
            if (!val) return;
            if (navigator.clipboard) navigator.clipboard.writeText(val);
            alert('تم نسخ العنوان / الرقم: ' + val);
        }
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
    <div style="max-width:380px; margin:90px auto; padding:0 15px;">
        <div class="card">
            <h2 style="text-align:center; margin-top:0;">🤖 مركز البوتات</h2>
            <?php if (!empty($loginError)) echo "<p style='color:var(--red); text-align:center;'>$loginError</p>"; ?>
            <form method="POST">
                <label>البريد الإلكتروني</label>
                <input type="email" name="email" required placeholder="admin@example.com">
                <label>كلمة المرور</label>
                <input type="password" name="password" required>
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
                <a href="?page=requests" class="<?= $page=='requests'?'active':'' ?>">الطلبات المعلقة</a>
                <a href="?page=keys" class="<?= $page=='keys'?'active':'' ?>">مفاتيح الربط</a>
                <a href="?page=speed" class="<?= $page=='speed'?'active':'' ?>">مراقبة السرعة</a>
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
                <b>🔌 فحص الكاشيرة — <?= htmlspecialchars((string)($cashierCheckResult['bot_name'] ?? '')) ?></b><br>
                حالة الاتصال: <b><?= htmlspecialchars((string)($cashierCheckResult['status_label'] ?? '')) ?></b><br>
                <?php if (!empty($cashierCheckResult['ok'])): ?>
                    رصيد الكاشيرة: <code><?= htmlspecialchars((string)($cashierCheckResult['balance'] ?? '')) ?></code> • الزمن: <code><?= (int)($cashierCheckResult['ms'] ?? 0) ?> ms</code>
                <?php else: ?>
                    السبب: <code><?= htmlspecialchars((string)($cashierCheckResult['reason'] ?? '')) ?></code>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($page === 'bots' && $isMainLogged): ?>
            <div class="card">
                <h3 style="margin-top:0;">➕ إضافة بوت جديد</h3>
                <form method="POST" class="grid2">
                    <div><label>اسم البوت</label><input name="name" required placeholder="بوت - إيشانسي - ملاك"></div>
                    <div><label>توكن البوت (من BotFather)</label><input name="token" required placeholder="9099632286:AAH..."></div>
                    <div>
                        <label>نسخ إعدادات بوت قديم (ما عدا الكاشيرة وحسابات الإيداع والسحب)</label>
                        <select name="copy_from_bot_id">
                            <option value="0">بدون نسخ (إعدادات افتراضية)</option>
                            <?php foreach ($db['bots'] as $srcB): ?>
                                <option value="<?= (int)$srcB['id'] ?>">نسخ من: <?= htmlspecialchars($srcB['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div style="align-self:end;"><button name="create_bot" class="btn" style="width:100%;">إضافة وربط تلقائي</button></div>
                </form>
            </div>

            <?php foreach ($db['bots'] as $b):
                $uCount = count(array_filter($db['users'], fn($u) => $u['bot_id'] == $b['id']));
                $pCount = count(array_filter($db['transactions'], fn($t) => $t['bot_id'] == $b['id'] && $t['status'] == 'pending'));
            ?>
                <div class="card">
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
                        <a href="?page=bot&id=<?= $b['id'] ?>" style="text-decoration:none; color:inherit; flex:1;">
                            <div style="font-weight:700; font-size:16px;"><?= htmlspecialchars($b['name']) ?></div>
                            <div style="color:var(--muted); font-size:13px; margin:3px 0;">@<?= htmlspecialchars($b['username'] ?: 'bot') ?></div>
                            <div style="font-size:12px; color:var(--green); margin-top:6px;">● الكاشيرة <?= !empty($b['cashier_user']) ? 'مربوطة' : 'غير مربوطة' ?></div>
                        </a>
                        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                            <span class="badge <?= !empty($b['is_active']) ? 'badge-on' : 'badge-off' ?>"><?= !empty($b['is_active']) ? '● شغال' : '● متوقف' ?></span>
                            <form method="POST" style="margin:0;">
                                <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                                <button name="check_cashier_status" value="1" class="btn btn-dark btn-sm">🔌 فحص الكاشيرة</button>
                            </form>
                            <a href="?page=bot&id=<?= $b['id'] ?>" class="btn btn-sm">إدارة</a>
                        </div>
                    </div>
                    <div style="color:var(--muted); font-size:12.5px; margin-top:8px;">👥 <?= $uCount ?> &nbsp; ⏳ <?= $pCount ?></div>
                </div>
            <?php endforeach; ?>

        <?php elseif ($page === 'bot' && isset($_GET['id'])):
            $b = getBotById($db, (int)$_GET['id']);
            if (!$b) { echo "<div class='card'>البوت غير موجود</div>"; } else {
                $subPanelUrl = BASE_URL . "?page=bot&id=" . $b['id'] . "&sub_key=" . urlencode($b['sub_panel_token']);
        ?>
            <?php if ($isMainLogged): ?>
                <div style="margin-bottom:10px;"><a href="?page=bots" style="color:var(--muted); text-decoration:none; font-size:13px;">→ كل البوتات</a></div>
            <?php endif; ?>
            <div class="card">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                    <div>
                        <h2 style="margin:0; font-size:20px;"><?= htmlspecialchars($b['name']) ?> <span class="badge <?= $b['is_active']?'badge-on':'badge-off' ?>"><?= $b['is_active']?'● فعال':'● متوقف' ?></span></h2>
                        <div style="color:var(--muted); font-size:13px; margin-top:4px;">@<?= htmlspecialchars($b['username']) ?> • <code style="font-size:11px;"><?= substr($b['token'], 0, 18) ?>...</code></div>
                    </div>
                    <?php if ($isMainLogged): ?>
                        <form method="POST" style="display:flex; gap:8px; flex-wrap:wrap;">
                            <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                            <button name="check_cashier_status" value="1" class="btn btn-dark">🔌 فحص الكاشيرة</button>
                            <button name="toggle_bot" class="btn btn-dark"><?= $b['is_active'] ? '⏸ إيقاف' : '▶ تشغيل' ?></button>
                        </form>
                    <?php endif; ?>
                </div>
                <?php if ($isMainLogged): ?>
                    <div class="hint-box" style="margin-top:12px; margin-bottom:0;">
                        🔗 <b>رابط اللوحة الخارجية الخاصة بهذا البوت فقط:</b><br>
                        <code><?= htmlspecialchars($subPanelUrl) ?></code>
                    </div>
                <?php endif; ?>
            </div>

            <div class="tabs">
                <?php
                $tabs = [
                    'overview'=>'نظرة عامة',
                    'settings'=>'الإعدادات',
                    'requests'=>'الطلبات',
                    'users'=>'المستخدمين',
                    'gifts'=>'أكواد الهدايا',
                    'broadcast'=>'إذاعة',
                    'groups'=>'الكروبات',
                    'admins'=>'المشرفين'
                ];
                if ($isMainLogged) {
                    $tabs['cashier'] = 'الكاشيرة';
                    $tabs['payments'] = 'طرق الدفع';
                }
                foreach ($tabs as $k=>$v): ?>
                    <a href="?page=bot&id=<?= $b['id'] ?>&tab=<?= $k ?><?= $subQuerySuffix ?>" class="<?= $botTab==$k?'active':'' ?>"><?= $v ?></a>
                <?php endforeach; ?>
            </div>

            <?php if ($botTab === 'overview'): ?>
                <div class="grid2" style="margin-bottom:14px;">
                    <div class="card"><div style="color:var(--muted); font-size:13px;">عدد المستخدمين</div><div class="stat-val"><?= count(array_filter($db['users'], fn($u)=>$u['bot_id']==$b['id'])) ?></div></div>
                    <div class="card"><div style="color:var(--muted); font-size:13px;">إجمالي العمليات</div><div class="stat-val"><?= count(array_filter($db['transactions'], fn($t)=>$t['bot_id']==$b['id'])) ?></div></div>
                </div>
                <div class="card">
                    <h3>آخر العمليات</h3>
                    <table>
                        <tr><th>النوع</th><th>المستخدم</th><th>المبلغ</th><th>الحالة</th></tr>
                        <?php foreach (array_slice(array_reverse($db['transactions']), 0, 15) as $t): if($t['bot_id']!=$b['id']) continue; ?>
                            <tr>
                                <td><?= $t['type']=='deposit'?'شحن رصيد':'سحب رصيد' ?></td>
                                <td><?= htmlspecialchars($t['user_name'] ?? $t['tg_id']) ?></td>
                                <td><b><?= number_format($t['amount']) ?></b></td>
                                <td><span class="badge badge-on"><?= $t['status'] ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </div>

            <?php elseif ($botTab === 'cashier' && $isMainLogged): ?>
                <div class="card">
                    <h3>ربط حساب الكاشيرة</h3>
                    <form method="POST">
                        <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                        <label>رابط الكاشيرة</label><input name="cashier_url" value="<?= htmlspecialchars($b['cashier_url']) ?>">
                        <label>الإيميل / اسم المستخدم</label><input name="cashier_user" value="<?= htmlspecialchars($b['cashier_user']) ?>">
                        <label>كلمة السر</label><input name="cashier_pass" type="text" value="<?= htmlspecialchars($b['cashier_pass']) ?>">
                        <div class="grid2">
                            <div><label>Parent ID</label><input name="parent_id" value="<?= htmlspecialchars($b['parent_id']) ?>"></div>
                            <div><label>رمز العملة</label><input name="currency" value="<?= htmlspecialchars($b['currency']) ?>"></div>
                        </div>
                        <label>نص بجانب كل اسم مستخدم (اختياري)</label><input name="user_suffix" value="<?= htmlspecialchars($b['user_suffix']) ?>" placeholder="_malaak_bot">
                        <label>بروكسي (اختياري لتجاوز Cloudflare)</label><input name="proxy_url" value="<?= htmlspecialchars($b['proxy_url']) ?>" placeholder="http://user:pass@ip:port">
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            <button name="save_cashier" class="btn">💾 حفظ الكاشيرة</button>
                            <button name="check_cashier_status" value="1" class="btn btn-dark">🔌 فحص حالة الكاشيرة</button>
                        </div>
                    </form>
                </div>

            <?php elseif ($botTab === 'settings'): ?>
                <form method="POST">
                    <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">

                    <div class="card">
                        <h3 style="margin-top:0;">⚙️ التشغيل</h3>
                        <label class="chk-row"><input type="checkbox" name="notify_user_decisions" value="1" <?= !empty($b['notify_user_decisions']) ? 'checked' : '' ?>> إرسال الإشعارات للمستخدمين</label>
                        <label class="chk-row"><input type="checkbox" name="require_receipt_photo" value="1" <?= !empty($b['require_receipt_photo']) ? 'checked' : '' ?>> صورة الإشعار إجبارية مع طلب الشحن</label>
                        <label class="chk-row"><input type="checkbox" name="auto_ref_payout" value="1" <?= !empty($b['auto_ref_payout']) ? 'checked' : '' ?>> توزيع أرباح الإحالات تلقائياً</label>
                        <label class="chk-row"><input type="checkbox" name="daily_report_enabled" value="1" <?= !empty($b['daily_report_enabled']) ? 'checked' : '' ?>> إرسال تقرير يومي الساعة 11 بالليل</label>
                    </div>

                    <div class="card">
                        <h3 style="margin-top:0;">🎛️ أزرار إضافية لهذا البوت</h3>
                        <label>طريقة حساب الخسارة</label>
                        <select name="loss_calc_mode">
                            <option value="site_ops" <?= ($b['loss_calc_mode'] ?? 'site_ops')==='site_ops'?'selected':'' ?>>شحن الموقع - السحب منه - رصيده الحالي على الموقع</option>
                            <option value="bot_ops" <?= ($b['loss_calc_mode'] ?? '')==='bot_ops'?'selected':'' ?>>إيداعات البوت - سحوبات البوت</option>
                        </select>

                        <div class="sub-box">
                            <label class="chk-row"><input type="checkbox" name="syp_cashback_enabled" value="1" <?= !empty($b['syp_cashback_enabled']) ? 'checked' : '' ?>> «كاش باك بالليرة»</label>
                            <div class="grid2">
                                <div><label>النسبة % من خسارة الأسبوع</label><input name="syp_cashback_pct" type="number" step="0.1" value="<?= htmlspecialchars((string)($b['syp_cashback_pct'] ?? 5)) ?>"></div>
                                <div><label>أقل خسارة أسبوعية (0 = أي خسارة)</label><input name="syp_cashback_min_loss" type="number" step="0.01" value="<?= htmlspecialchars((string)($b['syp_cashback_min_loss'] ?? 3000)) ?>"></div>
                            </div>
                        </div>

                        <div class="sub-box">
                            <label class="chk-row"><input type="checkbox" name="daily_cashback_enabled" value="1" <?= !empty($b['daily_cashback_enabled']) ? 'checked' : '' ?>> «كاش باك يومي»</label>
                            <label>النسبة % من خسارة مبارح</label>
                            <input name="daily_cashback_pct" type="number" step="0.1" value="<?= htmlspecialchars((string)($b['daily_cashback_pct'] ?? 5)) ?>">
                        </div>

                        <div class="sub-box">
                            <?php if ($isMainLogged): ?>
                                <label class="chk-row"><input type="checkbox" name="dev_btn_enabled" value="1" <?= !empty($b['dev_btn_enabled']) ? 'checked' : '' ?>> زر المبرمج</label>
                            <?php endif; ?>
                            <div class="grid2">
                                <div><label>اسم الزر</label><input name="dev_btn_name" value="<?= htmlspecialchars($b['dev_btn_name'] ?? 'مبرمج بوتات') ?>"></div>
                                <div><label>يوزر تلغرام أو رقم واتساب</label><input name="dev_contact" value="<?= htmlspecialchars($b['dev_contact'] ?? '') ?>" placeholder="+963..."></div>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <h3 style="margin-top:0;">🎡 عجلة الحظ</h3>
                        <label class="chk-row"><input type="checkbox" name="wheel_enabled" value="1" <?= !empty($b['wheel_enabled']) ? 'checked' : '' ?>> تفعيل عجلة الحظ</label>
                        <div class="grid2">
                            <div><label>مبلغ الشحنة ليعطي لفة واحدة</label><input name="wheel_min_deposit" type="number" step="0.01" value="<?= htmlspecialchars((string)($b['wheel_min_deposit'] ?? 1000)) ?>"></div>
                            <div><label>كم مرة يقدر الزبون يلف العجلة باليوم</label><input name="wheel_daily_limit" type="number" step="1" value="<?= htmlspecialchars((string)($b['wheel_daily_limit'] ?? 1)) ?>"></div>
                        </div>

                        <?php foreach ($b['wheel_slots'] as $wIdx => $ws): ?>
                            <div class="wheel-slot-row">
                                <input type="color" name="w_color[]" value="<?= htmlspecialchars($ws['color'] ?? '#22c55e') ?>">
                                <input name="w_label[]" value="<?= htmlspecialchars($ws['label'] ?? 'حظ أوفر') ?>" style="width:140px; margin:0; padding:7px;">
                                <input name="w_amount[]" type="number" step="0.01" value="<?= htmlspecialchars((string)($ws['amount'] ?? 0)) ?>" style="width:90px; margin:0; padding:7px;">
                                <label class="chk-row" style="margin:0; font-size:12px;"><input type="checkbox" name="w_from_cashier[<?= $wIdx ?>]" value="1" <?= !empty($ws['from_cashier']) ? 'checked' : '' ?>> من الكاشيرة</label>
                                <?php if ($isMainLogged): ?>
                                    <button name="del_wheel_idx" value="<?= $wIdx ?>" class="btn btn-red btn-sm">🗑️</button>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>

                        <?php if ($isMainLogged): ?>
                            <button name="add_wheel_slot" value="1" class="btn btn-dark btn-sm">+ زيد خانة</button>
                        <?php endif; ?>
                    </div>

                    <?php if ($isMainLogged): ?>
                        <div class="card">
                            <h3 style="margin-top:0;">🧩 أزرار مخصصة</h3>
                            <?php foreach ($b['custom_buttons'] as $cIdx => $cbBtn): ?>
                                <div class="wheel-slot-row">
                                    <input name="cust_label[]" value="<?= htmlspecialchars($cbBtn['label'] ?? '') ?>" placeholder="اسم الزر" style="width:160px; margin:0; padding:7px;">
                                    <input name="cust_reply[]" value="<?= htmlspecialchars($cbBtn['reply'] ?? '') ?>" placeholder="الرد عند الضغط" style="flex:1; min-width:160px; margin:0; padding:7px;">
                                    <button name="del_cust_idx" value="<?= $cIdx ?>" class="btn btn-red btn-sm">🗑️</button>
                                </div>
                            <?php endforeach; ?>
                            <button name="add_cust_btn" value="1" class="btn btn-dark btn-sm">+ زيد زر</button>
                        </div>
                    <?php endif; ?>

                    <div class="card">
                        <h3 style="margin-top:0;">📢 الاشتراك الإجباري بالقناة</h3>
                        <label>معرف القناة</label><input name="force_channel" value="<?= htmlspecialchars($b['force_channel'] ?? '') ?>" placeholder="@channel أو -100...">
                        <label>رابط القناة (زر الاشتراك)</label><input name="force_channel_url" value="<?= htmlspecialchars($b['force_channel_url'] ?? '') ?>" placeholder="https://t.me/...">
                        <label class="chk-row"><input type="checkbox" name="force_channel_check" value="1" <?= !empty($b['force_channel_check']) ? 'checked' : '' ?>> فحص القناة (بعد الحفظ)</label>
                    </div>

                    <div class="card">
                        <h3 style="margin-top:0;">🔗 الروابط والدعم</h3>
                        <label>رابط الموقع (زر الدخول)</label><input name="site_url" value="<?= htmlspecialchars($b['site_url'] ?? '') ?>">
                        <label>رابط موقع 2 (اختياري)</label><input name="site_url_2" value="<?= htmlspecialchars($b['site_url_2'] ?? '') ?>">
                        <label>معرف حساب الدعم</label><input name="support_username" value="<?= htmlspecialchars($b['support_username'] ?? '') ?>" placeholder="بدون @">
                        <label>دومين إيميل اللاعبين</label><input name="player_email_domain" value="<?= htmlspecialchars($b['player_email_domain'] ?? 'player.nsp') ?>">
                    </div>

                    <div class="card">
                        <h3 style="margin-top:0;">💰 المبالغ والنسب</h3>
                        <div class="grid2">
                            <div><label>الحد الأدنى للشحن</label><input name="min_deposit" type="number" step="0.01" value="<?= htmlspecialchars((string)($b['min_deposit'] ?? 0)) ?>"></div>
                            <div><label>الحد الأدنى للسحب</label><input name="min_withdraw" type="number" step="0.01" value="<?= htmlspecialchars((string)($b['min_withdraw'] ?? 200)) ?>"></div>
                            <div><label>الحد الأدنى لشحن الموقع</label><input name="min_site_deposit" type="number" step="0.01" value="<?= htmlspecialchars((string)($b['min_site_deposit'] ?? 200)) ?>"></div>
                            <div><label>دقائق الانتظار بين سحوبات الموقع</label><input name="site_withdraw_wait_min" type="number" step="1" value="<?= htmlspecialchars((string)($b['site_withdraw_wait_min'] ?? 30)) ?>"></div>
                            <div><label>عمولة سحب الموقع %</label><input name="site_withdraw_fee_pct" type="number" step="0.1" value="<?= htmlspecialchars((string)($b['site_withdraw_fee_pct'] ?? 0)) ?>"></div>
                            <div><label>دقائق الانتظار بين سحوبات البوت</label><input name="bot_withdraw_interval_min" type="number" step="1" value="<?= htmlspecialchars((string)($b['bot_withdraw_interval_min'] ?? 0)) ?>"></div>
                            <div><label>سعر التحويل للموقع</label><input name="site_transfer_rate" type="number" step="0.01" value="<?= htmlspecialchars((string)($b['site_transfer_rate'] ?? 1)) ?>"></div>
                            <div><label>أقصى عمر للحوالة بالدقائق</label><input name="ref_check_age_min" type="number" step="1" value="<?= htmlspecialchars((string)($b['ref_check_age_min'] ?? 15)) ?>"></div>
                            <div><label>عمولة السحب %</label><input name="withdraw_fee_pct" type="number" step="0.1" value="<?= htmlspecialchars((string)($b['withdraw_fee_pct'] ?? 10)) ?>"></div>
                            <div><label>عمولة الإهداء %</label><input name="transfer_fee_pct" type="number" step="0.1" value="<?= htmlspecialchars((string)($b['transfer_fee_pct'] ?? 0)) ?>"></div>
                            <div><label>بونص تسجيل مستخدم جديد</label><input name="signup_bonus_amt" type="number" step="0.01" value="<?= htmlspecialchars((string)($b['signup_bonus_amt'] ?? 0)) ?>"></div>
                            <div><label>بونص مرة واحدة %</label><input name="first_deposit_bonus_pct" type="number" step="0.1" value="<?= htmlspecialchars((string)($b['first_deposit_bonus_pct'] ?? 25)) ?>"></div>
                            <div><label>بونص دايم على كل شحنة %</label><input name="deposit_bonus_pct" type="number" step="0.1" value="<?= htmlspecialchars((string)($b['deposit_bonus_pct'] ?? 15)) ?>"></div>
                            <div><label>سعر الدولار بالسوري</label><input name="usd_rate" type="number" step="0.01" value="<?= htmlspecialchars((string)($b['usd_rate'] ?? 150)) ?>"></div>
                            <div><label>عمولة الإحالة %</label><input name="ref_pct" type="number" step="0.1" value="<?= htmlspecialchars((string)($b['ref_pct'] ?? 5)) ?>"></div>
                            <div><label>أقل عدد إحالات نشطة للأرباح</label><input name="min_active_refs" type="number" step="1" value="<?= htmlspecialchars((string)($b['min_active_refs'] ?? 3)) ?>"></div>
                            <div><label>توزيع الإحالات كل (يوم)</label><input name="ref_payout_days" type="number" step="1" value="<?= htmlspecialchars((string)($b['ref_payout_days'] ?? 10)) ?>"></div>
                        </div>
                    </div>

                    <div class="card">
                        <h3 style="margin-top:0;">📝 النصوص</h3>
                        <label>رسالة الترحيب</label><textarea name="welcome_msg" rows="3"><?= htmlspecialchars($b['welcome_msg'] ?? '') ?></textarea>
                        <label>نص العروض</label><textarea name="offers_text" rows="2"><?= htmlspecialchars($b['offers_text'] ?? '') ?></textarea>
                        <label>الشروط</label><textarea name="terms_text" rows="2"><?= htmlspecialchars($b['terms_text'] ?? '') ?></textarea>
                        <label>رسالة الإيقاف/الصيانة</label><textarea name="maintenance_msg" rows="2"><?= htmlspecialchars($b['maintenance_msg'] ?? '') ?></textarea>
                    </div>

                    <div class="card">
                        <h3 style="margin-top:0;">🔤 أسماء الأزرار وترتيبها بالسطر</h3>
                        <?php foreach ($b['user_buttons'] as $uIdx => $ubItem): ?>
                            <div class="btn-order-row">
                                <input name="ub_label[<?= $uIdx ?>]" value="<?= htmlspecialchars($ubItem['label'] ?? '') ?>" style="flex:1; min-width:160px; margin:0; padding:7px;">
                                <select name="ub_row[<?= $uIdx ?>]" style="width:120px; margin:0; padding:7px;">
                                    <option value="1" <?= ((int)($ubItem['row'] ?? 2))===1?'selected':'' ?>>لحاله سطر</option>
                                    <option value="2" <?= ((int)($ubItem['row'] ?? 2))===2?'selected':'' ?>>زرين جنب بعض</option>
                                    <option value="3" <?= ((int)($ubItem['row'] ?? 2))===3?'selected':'' ?>>ثلاثة جنب بعض</option>
                                </select>
                                <?php if ($isMainLogged): ?>
                                    <label class="chk-row" style="margin:0; font-size:12px;"><input type="checkbox" name="ub_enabled[<?= $uIdx ?>]" value="1" <?= !empty($ubItem['enabled']) ? 'checked' : '' ?>> مفعّل</label>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="sticky-save">
                        <button name="save_full_settings" value="1" class="btn" style="width:100%;">💾 حفظ الإعدادات</button>
                    </div>
                </form>

            <?php elseif ($botTab === 'payments' && $isMainLogged): ?>
                <div class="card">
                    <div class="hint-box">
                        لكل بوت مفتاح API خاص فيه من <code>apisyria.com</code>. البوت يفحص الحوالة برقم العملية ويأكدها من المصنع (سوري أو دولار) ويزيد الرصيد تلقائياً.
                    </div>
                    <form method="POST">
                        <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                        <label>مفتاح الـ API</label>
                        <input name="api_syria_key" value="<?= htmlspecialchars($b['api_syria_key']) ?>" placeholder="أدخل مفتاح API SYRIA">

                        <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:12px;">
                            <button name="save_api_key" class="btn">💾 حفظ</button>
                            <button name="show_accounts_qr" class="btn btn-dark">📷 عرض الحسابات و QR</button>
                        </div>

                        <label class="chk-row">
                            <input type="checkbox" name="auto_approve_syria" value="1" <?= !empty($b['auto_approve_syria']) ? 'checked' : '' ?>>
                            متفعل لهذا البوت • <?= fmtSettingVal($b['usd_rate'] ?? 150) ?> • سعر الدولار <?= fmtSettingVal($b['usd_rate'] ?? 150) ?>
                        </label>
                    </form>

                    <?php if ($showAccountsQrModal && is_array($syriaAccountsData)): ?>
                        <hr style="border-color:var(--border); margin:16px 0;">
                        <h4>📷 الحسابات و QR المرتبطة في API SYRIA</h4>
                        <?php foreach ($syriaAccountsData['shamcash'] ?? [] as $sc):
                            $scAddr = trim((string)($sc['account_address'] ?? ''));
                            $scQr = buildQrImageUrl($scAddr);
                        ?>
                            <div class="acc-qr-card">
                                <div>
                                    <div style="font-weight:700; color:var(--green);">شام كاش</div>
                                    <div style="font-size:12.5px; word-break:break-all; margin:6px 0;"><code><?= htmlspecialchars($scAddr) ?></code></div>
                                    <button type="button" class="btn btn-dark btn-sm" onclick="copyAddr('<?= htmlspecialchars($scAddr, ENT_QUOTES) ?>')">نسخ العنوان</button>
                                </div>
                                <?php if ($scQr !== ''): ?>
                                    <img src="<?= htmlspecialchars($scQr) ?>" alt="ShamCash QR">
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>

                        <?php foreach ($syriaAccountsData['syriatel'] ?? [] as $st):
                            $gsm = trim((string)($st['gsm'] ?? ''));
                            $cc  = trim((string)($st['cash_code'] ?? ''));
                            $copyVal = $cc !== '' ? $cc : $gsm;
                        ?>
                            <div class="acc-qr-card">
                                <div>
                                    <div style="font-weight:700; color:#38bdf8;">سيريتيل كاش — كود <?= htmlspecialchars($cc ?: '-') ?></div>
                                    <div style="font-size:13px; margin:6px 0;"><code><?= htmlspecialchars($gsm) ?></code></div>
                                    <button type="button" class="btn btn-dark btn-sm" onclick="copyAddr('<?= htmlspecialchars($copyVal, ENT_QUOTES) ?>')">نسخ العنوان</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <hr style="border-color:var(--border); margin:18px 0;">
                    <h4>➕ إضافة طريقة دفع / حساب جديد</h4>
                    <form method="POST" class="method-card">
                        <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                        <label>اسم الطريقة</label>
                        <input name="pm_name" required placeholder="مثال: شام كاش سوري أو سيريتيل كاش">

                        <label>رقم / عنوان الاستلام</label>
                        <input name="pm_address" placeholder="عنوان شام كاش أو رقم/كود سيريتيل">

                        <label>النوع</label>
                        <select name="pm_type">
                            <option value="both">شحن وسحب</option>
                            <option value="deposit" selected>شحن فقط</option>
                            <option value="withdraw">سحب فقط</option>
                        </select>

                        <div class="grid2">
                            <div><label>بونص أو عمولة الحساب % (فارغ = الأساسي)</label><input name="pm_rate" type="number" step="0.1" placeholder="% الأساسي"></div>
                            <div><label>حد أدنى (0 = الافتراضي)</label><input name="pm_min_amt" type="number" step="0.01" value="0"></div>
                        </div>

                        <label class="chk-row"><input type="checkbox" name="pm_auto_verify" value="1" checked> تحقق تلقائي</label>
                        <div class="grid2">
                            <div>
                                <label>نوع التحقق التلقائي</label>
                                <select name="pm_verify_mode">
                                    <option value="manual">يدوي</option>
                                    <option value="shamcash" selected>شام كاش</option>
                                    <option value="syriatel">سيريتيل</option>
                                    <option value="usdt">USDT</option>
                                </select>
                            </div>
                            <div>
                                <label>عنوان المحفظة بـ API</label>
                                <input name="pm_api_wallet" placeholder="عنوان شام كاش (32 حرف) أو رقم/كود الحساب">
                            </div>
                        </div>

                        <label>صورة الحساب (لتظهر للزبون) — رابط أو Base64</label>
                        <input type="file" accept="image/*" onchange="pickQrForFile(this, 'new_pm_qr_input')" style="padding:6px;">
                        <input id="new_pm_qr_input" name="pm_qr_image" placeholder="رابط صورة أو Base64 (يُتولد QR تلقائياً من العنوان إن تُرك فارغاً)">

                        <label>تعليمات إضافية (اختياري)</label>
                        <input name="pm_instructions" value="ادخل رقم العملية فقط." placeholder="ادخل رقم العملية فقط.">

                        <button name="add_method_card" class="btn">💾 حفظ وإضافة الطريقة</button>
                    </form>

                    <hr style="border-color:var(--border); margin:18px 0;">
                    <h4>الطرق المضافة (<?= count($b['payment_methods']) ?>)</h4>

                    <?php foreach ($b['payment_methods'] as $idx => $pm):
                        $qrSrc = trim((string)($pm['qr_image'] ?? ''));
                        if ($qrSrc === '' && !empty($pm['address'])) {
                            $qrSrc = buildQrImageUrl($pm['address']);
                        }
                        $inputQrId = "edit_pm_qr_{$idx}";
                    ?>
                        <div class="method-card">
                            <form method="POST">
                                <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                                <input type="hidden" name="pm_idx" value="<?= $idx ?>">

                                <label>اسم الطريقة</label>
                                <input name="pm_name" value="<?= htmlspecialchars($pm['name']) ?>">

                                <label>رقم / عنوان الاستلام</label>
                                <input name="pm_address" value="<?= htmlspecialchars($pm['address'] ?? '') ?>">

                                <label>النوع</label>
                                <select name="pm_type">
                                    <option value="both" <?= ($pm['type'] ?? '')==='both'?'selected':'' ?>>شحن وسحب</option>
                                    <option value="deposit" <?= ($pm['type'] ?? '')==='deposit'?'selected':'' ?>>شحن فقط</option>
                                    <option value="withdraw" <?= ($pm['type'] ?? '')==='withdraw'?'selected':'' ?>>سحب فقط</option>
                                </select>

                                <div class="grid2">
                                    <div><label>بونص أو عمولة الحساب % (فارغ = الأساسي)</label><input name="pm_rate" type="number" step="0.1" value="<?= htmlspecialchars($pm['rate_pct'] !== null ? (string)$pm['rate_pct'] : '') ?>" placeholder="% الأساسي"></div>
                                    <div><label>حد أدنى (0 = الافتراضي)</label><input name="pm_min_amt" type="number" step="0.01" value="<?= htmlspecialchars((string)($pm['min_amt'] ?? 0)) ?>"></div>
                                </div>

                                <label class="chk-row"><input type="checkbox" name="pm_auto_verify" value="1" <?= !empty($pm['auto_verify']) ? 'checked' : '' ?>> تحقق تلقائي</label>
                                <div class="grid2">
                                    <div>
                                        <label>نوع التحقق التلقائي</label>
                                        <select name="pm_verify_mode">
                                            <option value="manual" <?= ($pm['verify_mode'] ?? '')==='manual'?'selected':'' ?>>يدوي</option>
                                            <option value="shamcash" <?= ($pm['verify_mode'] ?? '')==='shamcash'?'selected':'' ?>>شام كاش</option>
                                            <option value="syriatel" <?= ($pm['verify_mode'] ?? '')==='syriatel'?'selected':'' ?>>سيريتيل</option>
                                            <option value="usdt" <?= ($pm['verify_mode'] ?? '')==='usdt'?'selected':'' ?>>USDT</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label>عنوان المحفظة بـ API</label>
                                        <input name="pm_api_wallet" value="<?= htmlspecialchars($pm['api_wallet'] ?? ($pm['address'] ?? '')) ?>" placeholder="عنوان شام كاش أو رقم الحساب">
                                    </div>
                                </div>

                                <label>صورة الحساب (لتظهر للزبون)</label>
                                <?php if ($qrSrc !== ''): ?>
                                    <div class="qr-preview-box">
                                        <img src="<?= htmlspecialchars($qrSrc) ?>" alt="QR">
                                        <div style="font-size:12px; color:var(--muted);">QR الحساب المستلم جاهز للعرض للزبون</div>
                                    </div>
                                <?php endif; ?>
                                <input type="file" accept="image/*" onchange="pickQrForFile(this, '<?= $inputQrId ?>')" style="padding:6px;">
                                <input id="<?= $inputQrId ?>" name="pm_qr_image" value="<?= htmlspecialchars($pm['qr_image'] ?? '') ?>" placeholder="رابط صورة أو Base64">

                                <label>تعليمات إضافية (اختياري)</label>
                                <input name="pm_instructions" value="<?= htmlspecialchars($pm['instructions'] ?? '') ?>" placeholder="ادخل رقم العملية فقط.">

                                <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
                                    <label class="chk-row" style="margin:0;"><input type="checkbox" name="pm_active" value="1" <?= !empty($pm['active']) ? 'checked' : '' ?>> مفعّلة</label>
                                    <div style="display:flex; gap:8px;">
                                        <button name="update_method_card" class="btn btn-sm">💾 حفظ</button>
                                        <button name="delete_pm" class="btn btn-red btn-sm">🗑️ حذف</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>

            <?php elseif ($botTab === 'groups'): ?>
                <div class="card">
                    <h3>🔗 ربط الكروبات</h3>
                    <div class="hint-box">
                        ℹ️ للربط: ارفع البوت مشرف بالكروب، واكتب جوّاه <code>/link</code> واختار دوره.<br>
                        الكروب اللي مو مربوط بتوصل رسايله لخاص الأدمن الأساسي.
                    </div>
                    <form method="POST">
                        <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                        <div class="grid2">
                            <div>
                                <label>👤 مستخدمين جدد</label>
                                <input name="group_new_users" value="<?= htmlspecialchars($b['group_new_users'] ?? '') ?>" placeholder="-100... أو غير مربوط">
                            </div>
                            <div>
                                <label>🎮 حسابات إيشانسي الجديدة</label>
                                <input name="group_new_accounts" value="<?= htmlspecialchars($b['group_new_accounts'] ?? '') ?>" placeholder="-100... أو غير مربوط">
                            </div>
                            <div>
                                <label>🏦 إيداعات شام كاش</label>
                                <input name="group_shamcash" value="<?= htmlspecialchars($b['group_shamcash'] ?? ($b['group_deposits'] ?? '')) ?>" placeholder="-100... أو غير مربوط">
                            </div>
                            <div>
                                <label>💎 إيداعات USDT</label>
                                <input name="group_usdt" value="<?= htmlspecialchars($b['group_usdt'] ?? '') ?>" placeholder="-100... أو غير مربوط">
                            </div>
                            <div>
                                <label>📤 طلبات السحب</label>
                                <input name="group_withdraws" value="<?= htmlspecialchars($b['group_withdraws'] ?? '') ?>" placeholder="-100... أو غير مربوط">
                            </div>
                            <div>
                                <label>🔄 تعبئة وسحب الموقع</label>
                                <input name="group_site_ops" value="<?= htmlspecialchars($b['group_site_ops'] ?? '') ?>" placeholder="-100... أو غير مربوط">
                            </div>
                            <div>
                                <label>🚫 الإيداعات المرفوضة والأعطال</label>
                                <input name="group_alerts" value="<?= htmlspecialchars($b['group_alerts'] ?? '') ?>" placeholder="-100... أو غير مربوط">
                            </div>
                            <div>
                                <label>💬 رسائل الدعم</label>
                                <input name="group_support" value="<?= htmlspecialchars($b['group_support'] ?? '') ?>" placeholder="-100... أو غير مربوط">
                            </div>
                        </div>
                        <button name="save_groups" class="btn">💾 حفظ ربط الكروبات</button>
                    </form>
                </div>

            <?php elseif ($botTab === 'admins'): ?>
                <div class="card">
                    <h3>المشرفين على تلغرام</h3>
                    <p style="color:var(--muted); font-size:13px;">المشرف يقدر يفتح <code>/admin</code> بالبوت ويدير الطلبات ويربط الكروبات بأمر <code>/link</code>.</p>
                    <form method="POST" style="display:flex; gap:8px;">
                        <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                        <input name="admin_id" placeholder="123456789" style="margin:0;">
                        <button name="add_admin" class="btn">+ إضافة</button>
                    </form>
                    <div style="margin-top:12px; display:flex; gap:8px; flex-wrap:wrap;">
                        <?php foreach ($b['admins'] as $aid) echo "<span class='badge badge-on'>🆔 {$aid}</span>"; ?>
                    </div>
                </div>

            <?php elseif ($botTab === 'broadcast'): ?>
                <div class="card">
                    <h3>إذاعة لكل المستخدمين</h3>
                    <form method="POST">
                        <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                        <textarea name="bc_text" rows="4" placeholder="اكتب الرسالة..."></textarea>
                        <button name="send_broadcast" class="btn">✈️ إرسال</button>
                    </form>
                </div>

            <?php elseif ($botTab === 'gifts'): ?>
                <div class="card">
                    <h3>أكواد الهدايا</h3>
                    <form method="POST" class="grid2">
                        <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                        <div><label>الكود</label><input name="code" required placeholder="GIFT2026"></div>
                        <div><label>المبلغ</label><input name="amount" type="number" required></div>
                        <div><label>عدد الاستخدامات</label><input name="max_uses" type="number" value="1"></div>
                        <div style="align-self:end;"><button name="add_gift" class="btn">إنشاء كود</button></div>
                    </form>
                </div>

            <?php elseif ($botTab === 'users' || $botTab === 'balances'): ?>
                <div class="card">
                    <h3>مستخدمين البوت والأرصدة</h3>
                    <table>
                        <tr><th>المستخدم</th><th>حساب الموقع / كلمة السر</th><th>الرصيد</th><th>تعديل الرصيد</th><th>حساب الموقع</th></tr>
                        <?php foreach ($db['users'] as $uk => $u): if($u['bot_id']!=$b['id']) continue; ?>
                            <tr>
                                <td><?= htmlspecialchars($u['full_name']) ?><br><small style="color:var(--muted);"><?= $u['tg_id'] ?></small></td>
                                <td>
                                    <code><?= htmlspecialchars($u['site_username'] ?: '-') ?></code>
                                    <?php if (!empty($u['site_password'])): ?>
                                        <br><small style="color:var(--muted);">🔐 <code><?= htmlspecialchars($u['site_password']) ?></code></small>
                                    <?php endif; ?>
                                </td>
                                <td><b><?= number_format($u['balance']) ?></b></td>
                                <td>
                                    <form method="POST" style="display:flex; gap:4px; margin:0;">
                                        <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                                        <input type="hidden" name="u_key" value="<?= htmlspecialchars($uk) ?>">
                                        <input type="number" name="new_bal" value="<?= $u['balance'] ?>" style="width:90px; margin:0; padding:5px;">
                                        <button name="update_user_bal" class="btn btn-sm">حفظ</button>
                                    </form>
                                </td>
                                <td>
                                    <?php if (!empty($u['site_username'])): ?>
                                        <form method="POST" style="margin:0;">
                                            <input type="hidden" name="bot_id" value="<?= $b['id'] ?>">
                                            <input type="hidden" name="u_key" value="<?= htmlspecialchars($uk) ?>">
                                            <button name="clear_user_site" class="btn btn-red btn-sm">حذف الحساب</button>
                                        </form>
                                    <?php else: ?>
                                        <span style="color:var(--muted); font-size:12px;">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </div>

            <?php elseif ($botTab === 'requests'): ?>
                <div class="card">
                    <h3>⏳ الطلبات المعلقة للبوت</h3>
                    <table>
                        <tr><th>#</th><th>النوع</th><th>المستخدم</th><th>المبلغ</th><th>التفاصيل</th><th>إجراء</th></tr>
                        <?php foreach (array_reverse($db['transactions']) as $t): if($t['bot_id']!=$b['id'] || $t['status']!='pending') continue; ?>
                            <tr>
                                <td>#<?= $t['id'] ?></td>
                                <td><?= $t['type']=='deposit'?'📥 إيداع':($t['type']=='site_in'?'⚡ شحن موقع':($t['type']=='site_out'?'💸 سحب موقع':'📤 سحب')) ?></td>
                                <td><?= htmlspecialchars($t['user_name'] ?? $t['tg_id']) ?></td>
                                <td><b><?= number_format($t['amount']) ?></b></td>
                                <td><code><?= htmlspecialchars($t['ref_number'] ?? ($t['wallet'] ?? (!empty($t['needs_site_check']) ? '⚠️ تأكد من الموقع قبل القبول' : '-'))) ?></code></td>
                                <td>
                                    <form method="POST" style="display:flex; gap:4px; margin:0;">
                                        <input type="hidden" name="tx_id" value="<?= $t['id'] ?>">
                                        <button name="web_tx_action" value="approve" class="btn btn-sm">✅ قبول</button>
                                        <button name="web_tx_action" value="reject" class="btn btn-red btn-sm">❌ رفض</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </div>

            <?php else: ?>
                <div class="card" style="text-align:center; color:var(--muted); padding:30px;">لا توجد بيانات حالياً في هذا القسم.</div>
            <?php endif; ?>
        <?php } ?>

        <?php elseif ($page === 'requests' && $isMainLogged): ?>
            <div class="card">
                <h3>⏳ كل الطلبات المعلقة</h3>
                <table>
                    <tr><th>#</th><th>النوع</th><th>المستخدم</th><th>المبلغ</th><th>الحوالة / المحفظة</th><th>إجراء</th></tr>
                    <?php foreach (array_reverse($db['transactions']) as $t): if($t['status']!='pending') continue; ?>
                        <tr>
                            <td>#<?= $t['id'] ?></td>
                            <td><?= $t['type']=='deposit'?'📥 إيداع':($t['type']=='site_in'?'⚡ شحن موقع':($t['type']=='site_out'?'💸 سحب موقع':'📤 سحب')) ?></td>
                            <td><?= htmlspecialchars($t['user_name'] ?? $t['tg_id']) ?></td>
                            <td><b><?= number_format($t['amount']) ?></b></td>
                            <td><code><?= htmlspecialchars($t['ref_number'] ?? ($t['wallet'] ?? (!empty($t['needs_site_check']) ? '⚠️ تأكد من الموقع قبل القبول' : '-'))) ?></code></td>
                            <td>
                                <form method="POST" style="display:flex; gap:4px; margin:0;">
                                    <input type="hidden" name="tx_id" value="<?= $t['id'] ?>">
                                    <button name="web_tx_action" value="approve" class="btn btn-sm">✅ قبول</button>
                                    <button name="web_tx_action" value="reject" class="btn btn-red btn-sm">❌ رفض</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>

        <?php elseif ($page === 'keys' && $isMainLogged): ?>
            <?php foreach ($db['bots'] as $b): ?>
                <div class="card">
                    <div style="display:flex; justify-content:space-between; margin-bottom:10px;">
                        <b><?= htmlspecialchars($b['name']) ?></b>
                        <span class="badge badge-on">● شغال</span>
                    </div>
                    <div style="font-size:13px; color:var(--muted); line-height:1.8;">
                        🔑 توكن تلغرام: <code><?= substr($b['token'], 0, 22) ?>...</code><br>
                        💳 مفتاح API SYRIA: <code><?= $b['api_syria_key'] ?: 'غير مربوط' ?></code><br>
                        🎰 حساب الكاشيرة: <code><?= $b['cashier_user'] ?: 'غير مربوط' ?></code><br>
                        🔗 لوحة خاصة للبوت: <code><?= htmlspecialchars(BASE_URL . "?page=bot&id=" . $b['id'] . "&sub_key=" . $b['sub_panel_token']) ?></code>
                    </div>
                </div>
            <?php endforeach; ?>

        <?php elseif ($page === 'speed' && $isMainLogged): ?>
            <div class="card">
                <h3>⚡ مراقبة السرعة</h3>
                <p style="color:var(--muted); font-size:13px;">خادم Vercel متصل بقاعدة TiDB Cloud وجسر Python (curl_cffi) يبقي الجلسات مفتوحة.</p>
                <table>
                    <tr><th>الوقت</th><th>العملية</th><th>الزمن</th><th>الحالة</th></tr>
                    <?php foreach (array_reverse($db['speed_logs'] ?? []) as $sl): ?>
                        <tr>
                            <td><code><?= htmlspecialchars((string)($sl['time'] ?? '')) ?></code></td>
                            <td><?= htmlspecialchars((string)($sl['op'] ?? '')) ?></td>
                            <td><b><?= (int)($sl['ms'] ?? 0) ?> ms</b></td>
                            <td><span class="badge badge-on"><?= htmlspecialchars((string)($sl['status'] ?? '')) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>

            <div class="card">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:10px;">
                    <h3 style="margin:0;">🩺 مصحح الأخطاء</h3>
                    <form method="POST" style="margin:0;">
                        <button name="clear_error_logs" value="1" class="btn btn-red btn-sm">🧹 مسح سجل الأخطاء</button>
                    </form>
                </div>
                <table>
                    <tr><th>الوقت</th><th>الطلب</th><th>اللاعب</th><th>السبب</th></tr>
                    <?php if (empty($db['error_logs'])): ?>
                        <tr><td colspan="4" style="color:var(--muted); text-align:center;">لا توجد أخطاء مسجلة حالياً.</td></tr>
                    <?php else: ?>
                        <?php foreach (array_reverse($db['error_logs']) as $el): ?>
                            <tr>
                                <td><code><?= htmlspecialchars((string)($el['time'] ?? '')) ?></code></td>
                                <td><code><?= htmlspecialchars((string)($el['endpoint'] ?? '')) ?></code></td>
                                <td><code><?= htmlspecialchars((string)($el['player'] ?? '-')) ?></code></td>
                                <td style="color:#fca5a5;"><?= htmlspecialchars((string)($el['error'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
</body>
</html>
