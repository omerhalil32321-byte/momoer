<?php
/**
 * لوحة إدارة بوتات تلغرام (الكاشيرة - Ichancy) - نسخة بدون قاعدة بيانات (JSON) لـ Vercel
 * PHP 8+ | JSON Storage | Telegram Webhook | Ichancy Cashier | API SYRIA
 */

date_default_timezone_set('Asia/Damascus');
header('Content-Type: text/html; charset=utf-8');

// =========================================================================
// 1. الإعدادات الأساسية
// =========================================================================
define('DB_FILE', sys_get_temp_dir() . '/bots_panel_data.json');
define('ADMIN_EMAIL', getenv('ADMIN_EMAIL') ?: 'admin@example.com');
define('ADMIN_PASS',  getenv('ADMIN_PASS')  ?: '123456');
define('AUTH_SECRET', getenv('AUTH_SECRET') ?: 'v_secret_key_change_me_2026');

$proto = (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) ? $_SERVER['HTTP_X_FORWARDED_PROTO'] : 'https';
$host  = $_SERVER['HTTP_HOST'] ?? 'localhost';
define('BASE_URL', $proto . "://" . $host . "/");

// =========================================================================
// 2. دوال التخزين المحلي (JSON بدلاً من MySQL)
// =========================================================================
function loadDB() {
    if (!file_exists(DB_FILE)) {
        $init = [
            'bots' => [],
            'users' => [],
            'transactions' => [],
            'deposit_refs' => [],
            'gift_codes' => [],
            'states' => [],
            'next_bot_id' => 1,
            'next_tx_id' => 1,
            'next_gift_id' => 1
        ];
        file_put_contents(DB_FILE, json_encode($init, JSON_UNESCAPED_UNICODE));
        return $init;
    }
    $data = json_decode(file_get_contents(DB_FILE), true);
    return is_array($data) ? $data : [];
}

function saveDB($db) {
    file_put_contents(DB_FILE, json_encode($db, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

$db = loadDB();

// =========================================================================
// 3. دوال مساعدة: تلغرام + الكاشيرة (Ichancy) + API SYRIA
// =========================================================================
function tgRequest($token, $method, $data = []) {
    $url = "https://api.telegram.org/bot{$token}/{$method}";
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => 15
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    return json_decode($res, true);
}

function sendMsg($token, $chat_id, $text, $reply_markup = null) {
    $data = ['chat_id' => $chat_id, 'text' => $text, 'parse_mode' => 'HTML'];
    if ($reply_markup) $data['reply_markup'] = $reply_markup;
    return tgRequest($token, 'sendMessage', $data);
}

function setState(&$db, $bot_id, $tg_id, $step, $temp = []) {
    $db['states']["{$bot_id}_{$tg_id}"] = ['step' => $step, 'temp' => $temp];
    saveDB($db);
}

function getState($db, $bot_id, $tg_id) {
    return $db['states']["{$bot_id}_{$tg_id}"] ?? ['step' => '', 'temp' => []];
}

function cashierRequest(array $bot, $endpoint, $payload = [], $retry = 2) {
    $url = rtrim($bot['cashier_url'], '/') . '/' . ltrim($endpoint, '/');
    $headers = [
        'Content-Type: application/json',
        'Accept: application/json',
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0.0.0 Safari/537.36'
    ];
    if (!empty($bot['cashier_token'])) {
        $headers[] = 'Authorization: Bearer ' . $bot['cashier_token'];
    }

    for ($i = 0; $i <= $retry; $i++) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => false
        ]);
        if (!empty($bot['proxy_url'])) {
            curl_setopt($ch, CURLOPT_PROXY, $bot['proxy_url']);
        }
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code >= 200 && $code < 300 && $res) {
            return ['ok' => true, 'data' => json_decode($res, true)];
        }
        if ($code === 401 || $code === 403) break;
        usleep(500000);
    }
    return ['ok' => false, 'error' => 'تعذر الاتصال بالكاشيرة'];
}

function cashierLogin(&$db, &$bot) {
    $res = cashierRequest($bot, 'User/signIn', [
        'username' => $bot['cashier_user'],
        'password' => $bot['cashier_pass']
    ], 1);
    if ($res['ok'] && !empty($res['data']['result']['token'])) {
        $token = $res['data']['result']['token'];
        $bot['cashier_token'] = $token;
        foreach ($db['bots'] as &$b) {
            if ($b['id'] == $bot['id']) $b['cashier_token'] = $token;
        }
        saveDB($db);
        return true;
    }
    return false;
}

function getSiteBalance(array $bot, $playerId) {
    if (!$playerId) return 0;
    $res = cashierRequest($bot, 'Player/getPlayerBalanceById', ['playerId' => $playerId], 1);
    return $res['ok'] ? (float)($res['data']['result']['balance'] ?? 0) : 0;
}

function verifyApiSyriaDeposit($apiKey, $refNumber) {
    if (empty($apiKey)) return ['ok' => false, 'manual' => true];
    $ch = curl_init("https://apisyria.com/api/v1/verify-transfer");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['api_key' => $apiKey, 'ref' => $refNumber]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => 15
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    $json = json_decode($res, true);
    if (!empty($json['status']) && $json['status'] === 'success' && !empty($json['amount'])) {
        return ['ok' => true, 'amount' => (float)$json['amount']];
    }
    return ['ok' => false, 'manual' => false];
}

// =========================================================================
// 4. مستقبل Webhook للبوتات
// =========================================================================
if (isset($_GET['webhook']) && isset($_GET['bot_id'])) {
    $botId = (int)$_GET['bot_id'];
    $bot = null;
    foreach ($db['bots'] as $b) {
        if ($b['id'] == $botId && !empty($b['is_active'])) {
            $bot = $b;
            break;
        }
    }
    if (!$bot) exit('OK');

    $update = json_decode(file_get_contents('php://input'), true);
    if (!$update) exit('OK');

    $token = $bot['token'];

    // --- أ) أزرار القبول والرفض ---
    if (isset($update['callback_query'])) {
        $cb = $update['callback_query'];
        $cbData = $cb['data'] ?? '';
        $cbChatId = $cb['message']['chat']['id'];
        $cbMsgId = $cb['message']['message_id'];

        if (preg_match('/^(approve|reject)_tx_(\d+)$/', $cbData, $m)) {
            $action = $m[1];
            $txId = (int)$m[2];

            foreach ($db['transactions'] as &$tx) {
                if ($tx['id'] == $txId && $tx['bot_id'] == $botId && $tx['status'] === 'pending') {
                    $uKey = "{$botId}_{$tx['tg_id']}";
                    if ($action === 'approve') {
                        $tx['status'] = 'approved';
                        if ($tx['type'] === 'deposit' && isset($db['users'][$uKey])) {
                            $db['users'][$uKey]['balance'] += $tx['net_amount'];
                            sendMsg($token, $tx['tg_id'], "✅ تمت الموافقة على إيداعك بمبلغ <b>" . number_format($tx['net_amount']) . "</b> وإضافته لرصيدك.");
                        } elseif ($tx['type'] === 'withdraw') {
                            sendMsg($token, $tx['tg_id'], "✅ تم تنفيذ طلب السحب رقم <b>#{$txId}</b> بمبلغ صافي <b>" . number_format($tx['net_amount']) . "</b>.");
                        }
                        tgRequest($token, 'editMessageText', [
                            'chat_id' => $cbChatId,
                            'message_id' => $cbMsgId,
                            'text' => $cb['message']['text'] . "\n\n✅ <b>تم القبول</b>",
                            'parse_mode' => 'HTML'
                        ]);
                    } else {
                        $tx['status'] = 'rejected';
                        if ($tx['type'] === 'withdraw' && isset($db['users'][$uKey])) {
                            $db['users'][$uKey]['balance'] += $tx['amount'];
                        }
                        sendMsg($token, $tx['tg_id'], "❌ تم رفض طلبك رقم <b>#{$txId}</b>.");
                        tgRequest($token, 'editMessageText', [
                            'chat_id' => $cbChatId,
                            'message_id' => $cbMsgId,
                            'text' => $cb['message']['text'] . "\n\n❌ <b>تم الرفض</b>",
                            'parse_mode' => 'HTML'
                        ]);
                    }
                    saveDB($db);
                    break;
                }
            }
        }
        tgRequest($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id']]);
        exit('OK');
    }

    // --- ب) رسائل المستخدمين ---
    if (isset($update['message'])) {
        $msg = $update['message'];
        $chatId = $msg['chat']['id'];
        $tgId = $msg['from']['id'];
        $text = trim($msg['text'] ?? '');
        $username = $msg['from']['username'] ?? '';
        $fullName = trim(($msg['from']['first_name'] ?? '') . ' ' . ($msg['from']['last_name'] ?? ''));

        $uKey = "{$botId}_{$tgId}";
        if (!isset($db['users'][$uKey])) {
            $refBy = 0;
            if (strpos($text, '/start ') === 0) {
                $refBy = (int)str_replace('/start ', '', $text);
                if ($refBy === $tgId) $refBy = 0;
            }
            $db['users'][$uKey] = [
                'bot_id' => $botId,
                'tg_id' => $tgId,
                'username' => $username,
                'full_name' => $fullName,
                'balance' => 0,
                'debt' => 0,
                'site_player_id' => '',
                'site_username' => '',
                'site_password' => '',
                'referred_by' => $refBy,
                'is_banned' => 0
            ];
            saveDB($db);
        }
        $user = &$db['users'][$uKey];

        if (!empty($user['is_banned'])) {
            sendMsg($token, $chatId, "🚫 حسابك محظور من استخدام البوت.");
            exit('OK');
        }

        $mainMenu = [
            'keyboard' => [
                [['text' => '👤 حسابي'], ['text' => '🆕 إنشاء حساب موقع']],
                [['text' => '📥 شحن البوت'], ['text' => '📤 سحب من البوت']],
                [['text' => '⚡ تعبئة الموقع'], ['text' => '🎁 كود هدية']],
                [['text' => '👥 الإحالات'], ['text' => '📞 الدعم']]
            ],
            'resize_keyboard' => true
        ];

        if (strpos($text, '/start') === 0 || $text === '🔙 رجوع') {
            setState($db, $botId, $tgId, '');
            sendMsg($token, $chatId, "أهلاً بك <b>" . htmlspecialchars($fullName) . "</b> في <b>{$bot['name']}</b> 👋\nاختر من القائمة بالأسفل:", $mainMenu);
            exit('OK');
        }

        if ($text === '/admin' && $tgId == $bot['admin_tg_id']) {
            $uCount = count(array_filter($db['users'], fn($u) => $u['bot_id'] == $botId));
            $pCount = count(array_filter($db['transactions'], fn($t) => $t['bot_id'] == $botId && $t['status'] === 'pending'));
            sendMsg($token, $chatId, "🛠️ <b>لوحة الأدمن السريعة</b>\n\n👥 عدد المستخدمين: {$uCount}\n⏳ طلبات معلقة: {$pCount}\n\nلوحة الويب:\n" . BASE_URL);
            exit('OK');
        }

        $state = getState($db, $botId, $tgId);
        if (!empty($state['step'])) {
            switch ($state['step']) {
                case 'await_reg_user':
                    if (strlen($text) < 1 || strlen($text) > 20) {
                        sendMsg($token, $chatId, "❌ يجب أن يكون الاسم بين 1 و 20 حرفاً.");
                        exit('OK');
                    }
                    setState($db, $botId, $tgId, 'await_reg_pass', ['site_user' => $text]);
                    sendMsg($token, $chatId, "🔐 أرسل كلمة السر (3 أحرف أو أكثر):");
                    exit('OK');

                case 'await_reg_pass':
                    if (strlen($text) < 3) {
                        sendMsg($token, $chatId, "❌ كلمة السر يجب أن تكون 3 أحرف على الأقل.");
                        exit('OK');
                    }
                    $siteUser = $state['temp']['site_user'];
                    $res = cashierRequest($bot, 'Player/registerPlayer', ['username' => $siteUser, 'password' => $text]);
                    if (!$res['ok']) {
                        cashierLogin($db, $bot);
                        $res = cashierRequest($bot, 'Player/registerPlayer', ['username' => $siteUser, 'password' => $text]);
                    }
                    setState($db, $botId, $tgId, '');
                    if ($res['ok'] && !empty($res['data']['result']['playerId'])) {
                        $user['site_player_id'] = $res['data']['result']['playerId'];
                        $user['site_username'] = $siteUser;
                        $user['site_password'] = $text;
                        saveDB($db);
                        sendMsg($token, $chatId, "✅ تم إنشاء حسابك بنجاح!\n👤 المستخدم: <code>{$siteUser}</code>\n🔐 كلمة السر: <code>{$text}</code>", $mainMenu);
                    } else {
                        sendMsg($token, $chatId, "❌ تعذر إنشاء الحساب في الموقع (تأكد من بيانات الكاشيرة).", $mainMenu);
                    }
                    exit('OK');

                case 'await_deposit_ref':
                    $refKey = "{$botId}_{$text}";
                    if (in_array($refKey, $db['deposit_refs'])) {
                        sendMsg($token, $chatId, "❌ رقم الحوالة هذا مستخدم مسبقاً!", $mainMenu);
                        setState($db, $botId, $tgId, '');
                        exit('OK');
                    }
                    $verify = verifyApiSyriaDeposit($bot['api_syria_key'], $text);
                    if ($verify['ok']) {
                        $amt = $verify['amount'];
                        $bonus = $amt * ($bot['deposit_bonus_pct'] / 100);
                        $net = $amt + $bonus;
                        $db['deposit_refs'][] = $refKey;
                        $user['balance'] += $net;
                        $db['transactions'][] = [
                            'id' => $db['next_tx_id']++, 'bot_id' => $botId, 'tg_id' => $tgId,
                            'type' => 'deposit', 'amount' => $amt, 'net_amount' => $net,
                            'ref_number' => $text, 'wallet_address' => '', 'status' => 'approved'
                        ];
                        setState($db, $botId, $tgId, '');
                        sendMsg($token, $chatId, "✅ تم تأكيد الحوالة تلقائياً!\n💰 المبلغ المضاف: <b>" . number_format($net) . "</b>", $mainMenu);
                    } else {
                        setState($db, $botId, $tgId, 'await_deposit_amount', ['ref' => $text]);
                        sendMsg($token, $chatId, "💵 أرسل المبلغ الذي قمت بتحويله (للمراجعة اليدوية):");
                    }
                    exit('OK');

                case 'await_deposit_amount':
                    $amt = (float)$text;
                    if ($amt <= 0) {
                        sendMsg($token, $chatId, "❌ أرسل مبلغاً صحيحاً.");
                        exit('OK');
                    }
                    $ref = $state['temp']['ref'];
                    $bonus = $amt * ($bot['deposit_bonus_pct'] / 100);
                    $net = $amt + $bonus;
                    $txId = $db['next_tx_id']++;
                    $db['deposit_refs'][] = "{$botId}_{$ref}";
                    $db['transactions'][] = [
                        'id' => $txId, 'bot_id' => $botId, 'tg_id' => $tgId,
                        'type' => 'deposit', 'amount' => $amt, 'net_amount' => $net,
                        'ref_number' => $ref, 'wallet_address' => '', 'status' => 'pending'
                    ];
                    setState($db, $botId, $tgId, '');
                    sendMsg($token, $chatId, "⏳ تم إرسال طلب الإيداع رقم <b>#{$txId}</b> للمراجعة.", $mainMenu);

                    if (!empty($bot['group_deposits'])) {
                        $kb = ['inline_keyboard' => [[
                            ['text' => '✅ قبول', 'callback_data' => "approve_tx_{$txId}"],
                            ['text' => '❌ رفض', 'callback_data' => "reject_tx_{$txId}"]
                        ]]];
                        sendMsg($token, $bot['group_deposits'], "📥 <b>طلب إيداع جديد #{$txId}</b>\n👤 الزبون: {$fullName} (<code>{$tgId}</code>)\n💰 المبلغ: " . number_format($amt) . "\n🎁 الصافي: " . number_format($net) . "\n🧾 الحوالة: <code>{$ref}</code>", $kb);
                    }
                    exit('OK');

                case 'await_withdraw_amount':
                    $amt = (float)$text;
                    if ($amt <= 0 || $amt > $user['balance']) {
                        sendMsg($token, $chatId, "❌ المبلغ غير صالح أو أكبر من رصيدك (" . number_format($user['balance']) . ").");
                        exit('OK');
                    }
                    setState($db, $botId, $tgId, 'await_withdraw_wallet', ['amount' => $amt]);
                    sendMsg($token, $chatId, "💳 أرسل رقم المحفظة / الحساب لاستلام السحب:");
                    exit('OK');

                case 'await_withdraw_wallet':
                    $amt = (float)$state['temp']['amount'];
                    $fee = $amt * ($bot['withdraw_fee_pct'] / 100);
                    $net = $amt - $fee;
                    $txId = $db['next_tx_id']++;
                    $user['balance'] -= $amt;
                    $db['transactions'][] = [
                        'id' => $txId, 'bot_id' => $botId, 'tg_id' => $tgId,
                        'type' => 'withdraw', 'amount' => $amt, 'net_amount' => $net,
                        'ref_number' => '', 'wallet_address' => $text, 'status' => 'pending'
                    ];
                    setState($db, $botId, $tgId, '');
                    sendMsg($token, $chatId, "🧾 <b>إيصال طلب سحب #{$txId}</b>\n💰 المبلغ: " . number_format($amt) . "\n📉 العمولة: " . number_format($fee) . "\n✅ الصافي: <b>" . number_format($net) . "</b>\n💳 المحفظة: <code>{$text}</code>\n⏳ الحالة: قيد المراجعة", $mainMenu);

                    if (!empty($bot['group_withdraws'])) {
                        $kb = ['inline_keyboard' => [[
                            ['text' => '✅ تم التحويل', 'callback_data' => "approve_tx_{$txId}"],
                            ['text' => '❌ رفض وإرجاع', 'callback_data' => "reject_tx_{$txId}"]
                        ]]];
                        sendMsg($token, $bot['group_withdraws'], "📤 <b>طلب سحب #{$txId}</b>\n👤 الزبون: {$fullName} (<code>{$tgId}</code>)\n💰 الصافي: <b>" . number_format($net) . "</b>\n💳 المحفظة: <code>{$text}</code>", $kb);
                    }
                    exit('OK');

                case 'await_site_in':
                    $amt = (float)$text;
                    if ($amt <= 0 || $amt > $user['balance']) {
                        sendMsg($token, $chatId, "❌ رصيدك غير كافٍ.");
                        exit('OK');
                    }
                    $user['balance'] -= $amt;
                    saveDB($db);
                    $res = cashierRequest($bot, 'Player/depositToPlayer', ['playerId' => $user['site_player_id'], 'amount' => $amt], 0);
                    setState($db, $botId, $tgId, '');
                    if ($res['ok']) {
                        sendMsg($token, $chatId, "✅ تم شحن حسابك في الموقع بمبلغ <b>" . number_format($amt) . "</b> فوراً.", $mainMenu);
                    } else {
                        $user['balance'] += $amt;
                        saveDB($db);
                        sendMsg($token, $chatId, "⚠️ لم تتأكد عملية الشحن، تم إرجاع المبلغ لرصيدك تلقائياً.", $mainMenu);
                    }
                    exit('OK');

                case 'await_gift_code':
                    $found = false;
                    foreach ($db['gift_codes'] as &$g) {
                        if ($g['bot_id'] == $botId && strcasecmp($g['code'], $text) === 0 && $g['used_count'] < $g['max_uses']) {
                            $g['used_count']++;
                            $user['balance'] += $g['amount'];
                            $found = $g['amount'];
                            break;
                        }
                    }
                    setState($db, $botId, $tgId, '');
                    if ($found !== false) {
                        sendMsg($token, $chatId, "🎉 مبروك! تم تفعيل كود الهدية وإضافة <b>" . number_format($found) . "</b> لرصيدك.", $mainMenu);
                    } else {
                        sendMsg($token, $chatId, "❌ الكود غير صالح أو منتهي الصلاحية.", $mainMenu);
                    }
                    exit('OK');
            }
        }

        switch ($text) {
            case '👤 حسابي':
                $siteBal = getSiteBalance($bot, $user['site_player_id']);
                $info = "👤 <b>معلومات حسابك</b>\n\n"
                      . "💰 رصيد البوت: <b>" . number_format($user['balance']) . "</b>\n"
                      . "🎮 حساب الموقع: " . ($user['site_username'] ? "<code>{$user['site_username']}</code>" : "غير مسجل") . "\n"
                      . "🎰 رصيد الموقع: <b>" . number_format($siteBal) . "</b>";
                sendMsg($token, $chatId, $info, $mainMenu);
                break;

            case '🆕 إنشاء حساب موقع':
                if (!empty($user['site_player_id'])) {
                    sendMsg($token, $chatId, "لديك حساب بالفعل: <code>{$user['site_username']}</code>", $mainMenu);
                } else {
                    setState($db, $botId, $tgId, 'await_reg_user');
                    sendMsg($token, $chatId, "📝 أرسل اسم المستخدم المطلوب (من 1 إلى 20 حرفاً):");
                }
                break;

            case '📥 شحن البوت':
                setState($db, $botId, $tgId, 'await_deposit_ref');
                $methods = $bot['payment_methods'] ?: "شام كاش / سيريتيل كاش / USDT";
                sendMsg($token, $chatId, "📥 <b>طرق الدفع المتاحة:</b>\n{$methods}\n\nبعد التحويل، أرسل <b>رقم الحوالة</b> فقط:");
                break;

            case '📤 سحب من البوت':
                setState($db, $botId, $tgId, 'await_withdraw_amount');
                sendMsg($token, $chatId, "📤 رصيدك الحالي: <b>" . number_format($user['balance']) . "</b>\nأرسل المبلغ المطلوب سحبه:");
                break;

            case '⚡ تعبئة الموقع':
                if (empty($user['site_player_id'])) {
                    sendMsg($token, $chatId, "❌ يرجى إنشاء حساب موقع أولاً.", $mainMenu);
                } else {
                    setState($db, $botId, $tgId, 'await_site_in');
                    sendMsg($token, $chatId, "⚡ أرسل المبلغ المطلوب نقله من البوت إلى حسابك في الموقع:");
                }
                break;

            case '🎁 كود هدية':
                setState($db, $botId, $tgId, 'await_gift_code');
                sendMsg($token, $chatId, "🎁 أرسل كود الهدية الآن:");
                break;

            case '👥 الإحالات':
                $refCount = count(array_filter($db['users'], fn($u) => $u['bot_id'] == $botId && $u['referred_by'] == $tgId));
                $me = tgRequest($token, 'getMe');
                $botUser = $me['result']['username'] ?? 'bot';
                sendMsg($token, $chatId, "👥 <b>نظام الإحالات</b>\n\nعدد إحالاتك: <b>{$refCount}</b>\nرابط الإحالة:\n<code>https://t.me/{$botUser}?start={$tgId}</code>", $mainMenu);
                break;

            case '📞 الدعم':
                sendMsg($token, $chatId, "📞 للتواصل مع الدعم الفني، أرسل رسالتك هنا أو تواصل مع الإدارة.", $mainMenu);
                break;
        }
    }
    exit('OK');
}

// =========================================================================
// 5. لوحة التحكم (تسجيل الدخول عبر Cookie)
// =========================================================================
$expectedToken = hash_hmac('sha256', ADMIN_EMAIL . '|' . ADMIN_PASS, AUTH_SECRET);

if (isset($_GET['logout'])) {
    setcookie('admin_auth', '', time() - 3600, '/', '', true, true);
    header("Location: " . BASE_URL);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    if ($_POST['email'] === ADMIN_EMAIL && $_POST['password'] === ADMIN_PASS) {
        setcookie('admin_auth', $expectedToken, time() + 86400 * 7, '/', '', true, true);
        header("Location: " . BASE_URL);
        exit;
    } else {
        $loginError = "بيانات الدخول غير صحيحة!";
    }
}

$isLogged = isset($_COOKIE['admin_auth']) && hash_equals($expectedToken, $_COOKIE['admin_auth']);
$flashMsg = '';

if ($isLogged && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_bot'])) {
        $newId = $db['next_bot_id']++;
        $db['bots'][] = [
            'id' => $newId,
            'name' => $_POST['name'],
            'token' => trim($_POST['token']),
            'cashier_url' => 'https://agents.ichancy.com/global/api',
            'cashier_user' => $_POST['cashier_user'],
            'cashier_pass' => $_POST['cashier_pass'],
            'cashier_token' => '',
            'proxy_url' => $_POST['proxy_url'],
            'api_syria_key' => $_POST['api_syria_key'],
            'admin_tg_id' => (int)$_POST['admin_tg_id'],
            'group_deposits' => (int)$_POST['group_deposits'],
            'group_withdraws' => (int)$_POST['group_withdraws'],
            'deposit_bonus_pct' => (float)$_POST['deposit_bonus_pct'],
            'withdraw_fee_pct' => (float)$_POST['withdraw_fee_pct'],
            'payment_methods' => $_POST['payment_methods'],
            'is_active' => 1
        ];
        saveDB($db);
        $whUrl = BASE_URL . "?webhook=1&bot_id=" . $newId;
        tgRequest(trim($_POST['token']), 'setWebhook', ['url' => $whUrl]);
        $flashMsg = "✅ تم إضافة البوت وربط الـ Webhook تلقائياً!";
    }

    if (isset($_POST['add_gift'])) {
        $db['gift_codes'][] = [
            'id' => $db['next_gift_id']++,
            'bot_id' => (int)$_POST['bot_id'],
            'code' => strtoupper(trim($_POST['code'])),
            'amount' => (float)$_POST['amount'],
            'max_uses' => (int)$_POST['max_uses'],
            'used_count' => 0
        ];
        saveDB($db);
        $flashMsg = "🎁 تم إنشاء كود الهدية بنجاح!";
    }

    if (isset($_POST['tx_action'], $_POST['tx_id'])) {
        $txId = (int)$_POST['tx_id'];
        foreach ($db['transactions'] as &$tx) {
            if ($tx['id'] == $txId && $tx['status'] === 'pending') {
                $botToken = '';
                foreach ($db['bots'] as $b) if ($b['id'] == $tx['bot_id']) $botToken = $b['token'];
                $uKey = "{$tx['bot_id']}_{$tx['tg_id']}";
                if ($_POST['tx_action'] === 'approve') {
                    $tx['status'] = 'approved';
                    if ($tx['type'] === 'deposit' && isset($db['users'][$uKey])) {
                        $db['users'][$uKey]['balance'] += $tx['net_amount'];
                        sendMsg($botToken, $tx['tg_id'], "✅ تمت الموافقة على إيداعك بمبلغ " . number_format($tx['net_amount']));
                    } else {
                        sendMsg($botToken, $tx['tg_id'], "✅ تم تنفيذ طلب السحب #{$txId} بنجاح.");
                    }
                    $flashMsg = "✅ تم قبول الطلب #{$txId}";
                } else {
                    $tx['status'] = 'rejected';
                    if ($tx['type'] === 'withdraw' && isset($db['users'][$uKey])) {
                        $db['users'][$uKey]['balance'] += $tx['amount'];
                    }
                    sendMsg($botToken, $tx['tg_id'], "❌ تم رفض الطلب #{$txId}.");
                    $flashMsg = "❌ تم رفض الطلب #{$txId}";
                }
                saveDB($db);
                break;
            }
        }
    }
}

$tab = $_GET['tab'] ?? 'bots';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>لوحة إدارة بوتات الكاشيرة</title>
    <style>
        * { box-sizing: border-box; font-family: 'Segoe UI', Tahoma, sans-serif; }
        body { margin: 0; background: #0f172a; color: #e2e8f0; }
        .nav { background: #1e293b; padding: 14px 20px; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #334155; flex-wrap: wrap; gap: 10px; }
        .nav a { color: #cbd5e1; text-decoration: none; padding: 8px 14px; border-radius: 8px; font-size: 14px; }
        .nav a.active, .nav a:hover { background: #3b82f6; color: #fff; }
        .container { max-width: 1200px; margin: 20px auto; padding: 0 15px; }
        .card { background: #1e293b; border: 1px solid #334155; border-radius: 12px; padding: 20px; margin-bottom: 20px; }
        h2, h3 { margin-top: 0; color: #f8fafc; }
        input, textarea, select { width: 100%; padding: 10px; margin: 6px 0 12px; border-radius: 8px; border: 1px solid #475569; background: #0f172a; color: #fff; }
        .btn { padding: 10px 18px; border: none; border-radius: 8px; cursor: pointer; font-weight: bold; color: #fff; background: #3b82f6; }
        .btn-green { background: #10b981; }
        .btn-red { background: #ef4444; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 15px; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { padding: 10px; border-bottom: 1px solid #334155; text-align: right; }
        th { background: #0f172a; color: #94a3b8; }
        .badge { padding: 4px 8px; border-radius: 6px; font-size: 12px; font-weight: bold; background: #10b981; color: #fff; }
        .alert { padding: 12px; background: #065f46; color: #d1fae5; border-radius: 8px; margin-bottom: 15px; }
    </style>
</head>
<body>

<?php if (!$isLogged): ?>
    <div style="max-width:400px; margin:80px auto;" class="card">
        <h2 style="text-align:center;">🔐 تسجيل الدخول للوحة</h2>
        <?php if (!empty($loginError)) echo "<p style='color:#f87171;'>$loginError</p>"; ?>
        <form method="POST">
            <label>البريد الإلكتروني</label>
            <input type="email" name="email" required placeholder="admin@example.com">
            <label>كلمة المرور</label>
            <input type="password" name="password" required>
            <button type="submit" name="login" class="btn" style="width:100%;">دخول</button>
        </form>
    </div>
<?php else: ?>
    <div class="nav">
        <div style="font-weight:bold; font-size:18px;">🤖 لوحة إدارة بوتات الكاشيرة (بدون DB)</div>
        <div>
            <a href="?tab=bots" class="<?= $tab=='bots'?'active':'' ?>">البوتات</a>
            <a href="?tab=requests" class="<?= $tab=='requests'?'active':'' ?>">الطلبات المعلقة</a>
            <a href="?tab=users" class="<?= $tab=='users'?'active':'' ?>">المستخدمون</a>
            <a href="?tab=gifts" class="<?= $tab=='gifts'?'active':'' ?>">أكواد الهدايا</a>
            <a href="?logout=1" style="background:#ef4444; color:#fff;">خروج</a>
        </div>
    </div>

    <div class="container">
        <?php if ($flashMsg) echo "<div class='alert'>{$flashMsg}</div>"; ?>

        <?php if ($tab === 'bots'): ?>
            <div class="card">
                <h3>➕ إضافة بوت جديد</h3>
                <form method="POST">
                    <div class="grid">
                        <div><label>اسم البوت</label><input name="name" required placeholder="مثال: رواق بوت"></div>
                        <div><label>توكن البوت (BotFather)</label><input name="token" required></div>
                        <div><label>مستخدم الكاشيرة</label><input name="cashier_user"></div>
                        <div><label>كلمة سر الكاشيرة</label><input name="cashier_pass" type="password"></div>
                        <div><label>بروكسي (اختياري)</label><input name="proxy_url" placeholder="http://user:pass@ip:port"></div>
                        <div><label>مفتاح API SYRIA</label><input name="api_syria_key"></div>
                        <div><label>آيدي الأدمن بتلغرام</label><input name="admin_tg_id" type="number"></div>
                        <div><label>آيدي كروب الإيداعات</label><input name="group_deposits" type="number"></div>
                        <div><label>آيدي كروب السحوبات</label><input name="group_withdraws" type="number"></div>
                        <div><label>نسبة بونص الإيداع %</label><input name="deposit_bonus_pct" type="number" step="0.1" value="0"></div>
                        <div><label>نسبة عمولة السحب %</label><input name="withdraw_fee_pct" type="number" step="0.1" value="0"></div>
                    </div>
                    <label>طرق الدفع (تظهر للزبون عند الشحن)</label>
                    <textarea name="payment_methods" rows="2" placeholder="شام كاش: ... | سيريتيل كاش: ..."></textarea>
                    <button type="submit" name="add_bot" class="btn">حفظ وربط الـ Webhook</button>
                </form>
            </div>

            <div class="card">
                <h3>📋 البوتات المسجلة</h3>
                <table>
                    <tr><th>#</th><th>الاسم</th><th>رابط الـ Webhook</th><th>بونص / عمولة</th><th>الحالة</th></tr>
                    <?php foreach (array_reverse($db['bots']) as $b): ?>
                        <tr>
                            <td><?= $b['id'] ?></td>
                            <td><b><?= htmlspecialchars($b['name']) ?></b></td>
                            <td><code><?= BASE_URL . "?webhook=1&bot_id=" . $b['id'] ?></code></td>
                            <td><?= $b['deposit_bonus_pct'] ?>% / <?= $b['withdraw_fee_pct'] ?>%</td>
                            <td><span class="badge">نشط</span></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>

        <?php elseif ($tab === 'requests'): ?>
            <div class="card">
                <h3>⏳ الطلبات المعلقة</h3>
                <table>
                    <tr><th>#</th><th>النوع</th><th>الزبون</th><th>المبلغ / الصافي</th><th>الحوالة / المحفظة</th><th>إجراء</th></tr>
                    <?php foreach (array_reverse($db['transactions']) as $t): if ($t['status'] !== 'pending') continue; ?>
                        <tr>
                            <td>#<?= $t['id'] ?></td>
                            <td><?= $t['type'] === 'deposit' ? '📥 إيداع' : '📤 سحب' ?></td>
                            <td><code><?= $t['tg_id'] ?></code></td>
                            <td><?= number_format($t['amount']) ?> / <b><?= number_format($t['net_amount']) ?></b></td>
                            <td><code><?= htmlspecialchars($t['ref_number'] ?: $t['wallet_address']) ?></code></td>
                            <td>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="tx_id" value="<?= $t['id'] ?>">
                                    <button name="tx_action" value="approve" class="btn btn-green">قبول</button>
                                    <button name="tx_action" value="reject" class="btn btn-red">رفض</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>

        <?php elseif ($tab === 'users'): ?>
            <div class="card">
                <h3>👥 المستخدمون والأرصدة</h3>
                <table>
                    <tr><th>TG ID</th><th>الاسم</th><th>حساب الموقع</th><th>رصيد البوت</th></tr>
                    <?php foreach ($db['users'] as $u): ?>
                        <tr>
                            <td><code><?= $u['tg_id'] ?></code></td>
                            <td><?= htmlspecialchars($u['full_name']) ?></td>
                            <td><code><?= htmlspecialchars($u['site_username'] ?: '-') ?></code></td>
                            <td><b><?= number_format($u['balance']) ?></b></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>

        <?php elseif ($tab === 'gifts'): ?>
            <div class="card">
                <h3>🎁 إنشاء كود هدية</h3>
                <form method="POST" class="grid">
                    <div>
                        <label>البوت</label>
                        <select name="bot_id" required>
                            <?php foreach ($db['bots'] as $b) echo "<option value='{$b['id']}'>{$b['name']}</option>"; ?>
                        </select>
                    </div>
                    <div><label>الكود</label><input name="code" required placeholder="GIFT2026"></div>
                    <div><label>المبلغ</label><input name="amount" type="number" required></div>
                    <div><label>عدد الاستخدامات</label><input name="max_uses" type="number" value="1"></div>
                    <div style="align-self:end;"><button type="submit" name="add_gift" class="btn">إنشاء الكود</button></div>
                </form>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
</body>
</html>
