<?php
/**
 * لوحة إدارة بوتات تلغرام (الكاشيرة - Ichancy) - نسخة جاهزة لـ Vercel
 * PHP 8+ | MySQL (PDO) | Telegram Webhook | Ichancy Cashier | API SYRIA
 */

date_default_timezone_set('Asia/Damascus');
header('Content-Type: text/html; charset=utf-8');

// =========================================================================
// 1. الإعدادات الأساسية (تقرأ من Environment Variables في Vercel تلقائياً)
// =========================================================================
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'bots_panel');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_SSL',  getenv('DB_SSL')  ?: '0'); // اجعلها 1 إذا كانت قاعدة البيانات تتطلب SSL (مثل TiDB أو Aiven)

define('ADMIN_EMAIL', getenv('ADMIN_EMAIL') ?: 'admin@example.com');
define('ADMIN_PASS',  getenv('ADMIN_PASS')  ?: '123456');
define('AUTH_SECRET', getenv('AUTH_SECRET') ?: 'v_secret_key_change_me_2026');
define('CRON_SECRET', getenv('CRON_SECRET') ?: 'my_secret_cron_key_2026');

$proto = (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) ? $_SERVER['HTTP_X_FORWARDED_PROTO'] : 'https';
$host  = $_SERVER['HTTP_HOST'] ?? 'localhost';
define('BASE_URL', $proto . "://" . $host . "/");

// =========================================================================
// 2. الاتصال بقاعدة البيانات وإنشاء الجداول تلقائياً
// =========================================================================
try {
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ];
    if (DB_SSL === '1') {
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
    }
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        $options
    );
} catch (PDOException $e) {
    die("<div style='font-family:tahoma;direction:rtl;padding:20px;color:#ef4444;background:#0f172a;'>خطأ في الاتصال بقاعدة البيانات: " . htmlspecialchars($e->getMessage()) . "<br><small>تأكد من إضافة متغيرات DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS في إعدادات Vercel.</small></div>");
}

function initDatabase(PDO $pdo) {
    $queries = [
        "CREATE TABLE IF NOT EXISTS bots (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            token VARCHAR(255) NOT NULL UNIQUE,
            owner_email VARCHAR(150) DEFAULT '',
            sub_admin_slug VARCHAR(100) DEFAULT '',
            cashier_url VARCHAR(255) DEFAULT 'https://agents.ichancy.com/global/api',
            cashier_user VARCHAR(100) DEFAULT '',
            cashier_pass VARCHAR(255) DEFAULT '',
            cashier_token TEXT,
            proxy_url VARCHAR(255) DEFAULT '',
            api_syria_key VARCHAR(255) DEFAULT '',
            admin_tg_id BIGINT DEFAULT 0,
            group_deposits BIGINT DEFAULT 0,
            group_withdraws BIGINT DEFAULT 0,
            group_alerts BIGINT DEFAULT 0,
            deposit_bonus_pct DECIMAL(5,2) DEFAULT 0,
            withdraw_fee_pct DECIMAL(5,2) DEFAULT 0,
            min_deposit DECIMAL(12,2) DEFAULT 10000,
            min_withdraw DECIMAL(12,2) DEFAULT 25000,
            payment_methods TEXT,
            is_active TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

        "CREATE TABLE IF NOT EXISTS tg_users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            bot_id INT NOT NULL,
            tg_id BIGINT NOT NULL,
            username VARCHAR(100) DEFAULT '',
            full_name VARCHAR(150) DEFAULT '',
            balance DECIMAL(14,2) DEFAULT 0,
            debt DECIMAL(14,2) DEFAULT 0,
            site_player_id VARCHAR(100) DEFAULT '',
            site_username VARCHAR(100) DEFAULT '',
            site_password VARCHAR(100) DEFAULT '',
            referred_by BIGINT DEFAULT 0,
            is_banned TINYINT(1) DEFAULT 0,
            last_spin_date DATE DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY bot_user (bot_id, tg_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

        "CREATE TABLE IF NOT EXISTS transactions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            bot_id INT NOT NULL,
            tg_id BIGINT NOT NULL,
            type ENUM('deposit','withdraw','site_in','site_out','gift','referral','cashback','debt') NOT NULL,
            amount DECIMAL(14,2) NOT NULL,
            fee DECIMAL(14,2) DEFAULT 0,
            net_amount DECIMAL(14,2) DEFAULT 0,
            method VARCHAR(100) DEFAULT '',
            ref_number VARCHAR(150) DEFAULT '',
            wallet_address VARCHAR(255) DEFAULT '',
            status ENUM('pending','approved','rejected','review') DEFAULT 'pending',
            note TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

        "CREATE TABLE IF NOT EXISTS deposit_refs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            bot_id INT NOT NULL,
            ref_number VARCHAR(150) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_ref (bot_id, ref_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

        "CREATE TABLE IF NOT EXISTS gift_codes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            bot_id INT NOT NULL,
            code VARCHAR(50) NOT NULL UNIQUE,
            amount DECIMAL(14,2) NOT NULL,
            max_uses INT DEFAULT 1,
            used_count INT DEFAULT 0,
            is_active TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

        "CREATE TABLE IF NOT EXISTS tg_states (
            bot_id INT NOT NULL,
            tg_id BIGINT NOT NULL,
            step VARCHAR(100) DEFAULT '',
            temp_data TEXT,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (bot_id, tg_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;"
    ];

    foreach ($queries as $q) {
        $pdo->exec($q);
    }
}
initDatabase($pdo);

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

function setState(PDO $pdo, $bot_id, $tg_id, $step, $temp = []) {
    $stmt = $pdo->prepare("REPLACE INTO tg_states (bot_id, tg_id, step, temp_data) VALUES (?, ?, ?, ?)");
    $stmt->execute([$bot_id, $tg_id, $step, json_encode($temp, JSON_UNESCAPED_UNICODE)]);
}

function getState(PDO $pdo, $bot_id, $tg_id) {
    $stmt = $pdo->prepare("SELECT * FROM tg_states WHERE bot_id = ? AND tg_id = ?");
    $stmt->execute([$bot_id, $tg_id]);
    $row = $stmt->fetch();
    if (!$row) return ['step' => '', 'temp' => []];
    return ['step' => $row['step'], 'temp' => json_decode($row['temp_data'] ?: '[]', true)];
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

function cashierLogin(PDO $pdo, array &$bot) {
    $res = cashierRequest($bot, 'User/signIn', [
        'username' => $bot['cashier_user'],
        'password' => $bot['cashier_pass']
    ], 1);
    if ($res['ok'] && !empty($res['data']['result']['token'])) {
        $token = $res['data']['result']['token'];
        $pdo->prepare("UPDATE bots SET cashier_token = ? WHERE id = ?")->execute([$token, $bot['id']]);
        $bot['cashier_token'] = $token;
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
// 4. المهام المجدولة (Cron Jobs) - بتوقيت دمشق
// =========================================================================
if (isset($_GET['cron'])) {
    if (($_GET['secret'] ?? '') !== CRON_SECRET) {
        http_response_code(403);
        die('Forbidden');
    }
    $hour = date('H');
    $report = "Cron executed at " . date('Y-m-d H:i:s') . " (Damascus)\n";

    if ($hour == '23') {
        $bots = $pdo->query("SELECT * FROM bots WHERE is_active = 1 AND group_alerts != 0")->fetchAll();
        foreach ($bots as $b) {
            $today = date('Y-m-d');
            $dep = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE bot_id=? AND type='deposit' AND status='approved' AND DATE(created_at)=?");
            $dep->execute([$b['id'], $today]);
            $wit = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE bot_id=? AND type='withdraw' AND status='approved' AND DATE(created_at)=?");
            $wit->execute([$b['id'], $today]);
            $msg = "📊 <b>التقرير اليومي ({$today})</b>\n"
                 . "📥 إجمالي الإيداعات: " . number_format($dep->fetchColumn()) . "\n"
                 . "📤 إجمالي السحوبات: " . number_format($wit->fetchColumn());
            sendMsg($b['token'], $b['group_alerts'], $msg);
        }
        $report .= "Daily reports sent.\n";
    }
    echo nl2br($report);
    exit;
}

// =========================================================================
// 5. مستقبل Webhook للبوتات
// =========================================================================
if (isset($_GET['webhook']) && isset($_GET['bot_id'])) {
    $botId = (int)$_GET['bot_id'];
    $stmt = $pdo->prepare("SELECT * FROM bots WHERE id = ? AND is_active = 1");
    $stmt->execute([$botId]);
    $bot = $stmt->fetch();
    if (!$bot) exit('OK');

    $update = json_decode(file_get_contents('php://input'), true);
    if (!$update) exit('OK');

    $token = $bot['token'];

    if (isset($update['callback_query'])) {
        $cb = $update['callback_query'];
        $cbData = $cb['data'] ?? '';
        $cbChatId = $cb['message']['chat']['id'];
        $cbMsgId = $cb['message']['message_id'];

        if (preg_match('/^(approve|reject)_tx_(\d+)$/', $cbData, $m)) {
            $action = $m[1];
            $txId = (int)$m[2];
            $txStmt = $pdo->prepare("SELECT * FROM transactions WHERE id = ? AND bot_id = ? AND status = 'pending'");
            $txStmt->execute([$txId, $botId]);
            $tx = $txStmt->fetch();

            if ($tx) {
                if ($action === 'approve') {
                    $pdo->prepare("UPDATE transactions SET status = 'approved' WHERE id = ?")->execute([$txId]);
                    if ($tx['type'] === 'deposit') {
                        $pdo->prepare("UPDATE tg_users SET balance = balance + ? WHERE bot_id = ? AND tg_id = ?")
                            ->execute([$tx['net_amount'], $botId, $tx['tg_id']]);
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
                    $pdo->prepare("UPDATE transactions SET status = 'rejected' WHERE id = ?")->execute([$txId]);
                    if ($tx['type'] === 'withdraw') {
                        $pdo->prepare("UPDATE tg_users SET balance = balance + ? WHERE bot_id = ? AND tg_id = ?")
                            ->execute([$tx['amount'], $botId, $tx['tg_id']]);
                    }
                    sendMsg($token, $tx['tg_id'], "❌ تم رفض طلبك رقم <b>#{$txId}</b>.");
                    tgRequest($token, 'editMessageText', [
                        'chat_id' => $cbChatId,
                        'message_id' => $cbMsgId,
                        'text' => $cb['message']['text'] . "\n\n❌ <b>تم الرفض</b>",
                        'parse_mode' => 'HTML'
                    ]);
                }
            }
        }
        tgRequest($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id']]);
        exit('OK');
    }

    if (isset($update['message'])) {
        $msg = $update['message'];
        $chatId = $msg['chat']['id'];
        $tgId = $msg['from']['id'];
        $text = trim($msg['text'] ?? '');
        $username = $msg['from']['username'] ?? '';
        $fullName = trim(($msg['from']['first_name'] ?? '') . ' ' . ($msg['from']['last_name'] ?? ''));

        $uStmt = $pdo->prepare("SELECT * FROM tg_users WHERE bot_id = ? AND tg_id = ?");
        $uStmt->execute([$botId, $tgId]);
        $user = $uStmt->fetch();

        if (!$user) {
            $refBy = 0;
            if (strpos($text, '/start ') === 0) {
                $refBy = (int)str_replace('/start ', '', $text);
                if ($refBy === $tgId) $refBy = 0;
            }
            $pdo->prepare("INSERT INTO tg_users (bot_id, tg_id, username, full_name, referred_by) VALUES (?, ?, ?, ?, ?)")
                ->execute([$botId, $tgId, $username, $fullName, $refBy]);
            $uStmt->execute([$botId, $tgId]);
            $user = $uStmt->fetch();
        }

        if ($user['is_banned']) {
            sendMsg($token, $chatId, "🚫 حسابك محظور من استخدام البوت.");
            exit('OK');
        }

        $mainMenu = [
            'keyboard' => [
                [['text' => '👤 حسابي'], ['text' => '🆕 إنشاء حساب موقع']],
                [['text' => '📥 شحن البوت'], ['text' => '📤 سحب من البوت']],
                [['text' => '⚡ تعبئة الموقع'], ['text' => '💸 سحب من الموقع']],
                [['text' => '🎁 كود هدية'], ['text' => '👥 الإحالات']],
                [['text' => '📞 الدعم']]
            ],
            'resize_keyboard' => true
        ];

        if (strpos($text, '/start') === 0 || $text === '🔙 رجوع') {
            setState($pdo, $botId, $tgId, '');
            sendMsg($token, $chatId, "أهلاً بك <b>" . htmlspecialchars($fullName) . "</b> في <b>{$bot['name']}</b> 👋\nاختر من القائمة بالأسفل:", $mainMenu);
            exit('OK');
        }

        if ($text === '/admin' && $tgId == $bot['admin_tg_id']) {
            $usersCount = $pdo->prepare("SELECT COUNT(*) FROM tg_users WHERE bot_id=?");
            $usersCount->execute([$botId]);
            $pendingCount = $pdo->prepare("SELECT COUNT(*) FROM transactions WHERE bot_id=? AND status='pending'");
            $pendingCount->execute([$botId]);
            sendMsg($token, $chatId, "🛠️ <b>لوحة الأدمن السريعة</b>\n\n👥 عدد المستخدمين: " . $usersCount->fetchColumn() . "\n⏳ طلبات معلقة: " . $pendingCount->fetchColumn() . "\n\nلإدارة البوت بالكامل افتح لوحة الويب:\n" . BASE_URL);
            exit('OK');
        }

        $state = getState($pdo, $botId, $tgId);
        if (!empty($state['step'])) {
            switch ($state['step']) {
                case 'await_reg_user':
                    if (strlen($text) < 1 || strlen($text) > 20) {
                        sendMsg($token, $chatId, "❌ يجب أن يكون الاسم بين 1 و 20 حرفاً.");
                        exit('OK');
                    }
                    setState($pdo, $botId, $tgId, 'await_reg_pass', ['site_user' => $text]);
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
                        cashierLogin($pdo, $bot);
                        $res = cashierRequest($bot, 'Player/registerPlayer', ['username' => $siteUser, 'password' => $text]);
                    }
                    setState($pdo, $botId, $tgId, '');
                    if ($res['ok'] && !empty($res['data']['result']['playerId'])) {
                        $pid = $res['data']['result']['playerId'];
                        $pdo->prepare("UPDATE tg_users SET site_player_id=?, site_username=?, site_password=? WHERE id=?")
                            ->execute([$pid, $siteUser, $text, $user['id']]);
                        sendMsg($token, $chatId, "✅ تم إنشاء حسابك بنجاح!\n👤 المستخدم: <code>{$siteUser}</code>\n🔐 كلمة السر: <code>{$text}</code>", $mainMenu);
                    } else {
                        sendMsg($token, $chatId, "❌ تعذر إنشاء الحساب في الموقع (ربما الاسم مستخدم أو الكاشيرة متوقفة).", $mainMenu);
                    }
                    exit('OK');

                case 'await_deposit_ref':
                    $chk = $pdo->prepare("SELECT id FROM deposit_refs WHERE bot_id=? AND ref_number=?");
                    $chk->execute([$botId, $text]);
                    if ($chk->fetch()) {
                        sendMsg($token, $chatId, "❌ رقم الحوالة هذا مستخدم مسبقاً!", $mainMenu);
                        setState($pdo, $botId, $tgId, '');
                        exit('OK');
                    }
                    $verify = verifyApiSyriaDeposit($bot['api_syria_key'], $text);
                    if ($verify['ok']) {
                        $amt = $verify['amount'];
                        $bonus = $amt * ($bot['deposit_bonus_pct'] / 100);
                        $net = $amt + $bonus;
                        $pdo->prepare("INSERT INTO deposit_refs (bot_id, ref_number) VALUES (?, ?)")->execute([$botId, $text]);
                        $pdo->prepare("INSERT INTO transactions (bot_id, tg_id, type, amount, net_amount, method, ref_number, status) VALUES (?, ?, 'deposit', ?, ?, 'API SYRIA', ?, 'approved')")
                            ->execute([$botId, $tgId, $amt, $net, $text]);
                        $pdo->prepare("UPDATE tg_users SET balance = balance + ? WHERE id = ?")->execute([$net, $user['id']]);
                        setState($pdo, $botId, $tgId, '');
                        sendMsg($token, $chatId, "✅ تم تأكيد الحوالة تلقائياً!\n💰 المبلغ المضاف: <b>" . number_format($net) . "</b>", $mainMenu);
                    } else {
                        setState($pdo, $botId, $tgId, 'await_deposit_amount', ['ref' => $text]);
                        sendMsg($token, $chatId, "💵 أرسل المبلغ الذي قمت بتحويله (للمراجعة اليدوية):");
                    }
                    exit('OK');

                case 'await_deposit_amount':
                    $amt = (float)$text;
                    if ($amt < $bot['min_deposit']) {
                        sendMsg($token, $chatId, "❌ الحد الأدنى للإيداع هو " . number_format($bot['min_deposit']));
                        exit('OK');
                    }
                    $ref = $state['temp']['ref'];
                    $bonus = $amt * ($bot['deposit_bonus_pct'] / 100);
                    $net = $amt + $bonus;
                    $pdo->prepare("INSERT INTO deposit_refs (bot_id, ref_number) VALUES (?, ?)")->execute([$botId, $ref]);
                    $pdo->prepare("INSERT INTO transactions (bot_id, tg_id, type, amount, net_amount, method, ref_number, status) VALUES (?, ?, 'deposit', ?, ?, 'يدوي', ?, 'pending')")
                        ->execute([$botId, $tgId, $amt, $net, $ref]);
                    $txId = $pdo->lastInsertId();
                    setState($pdo, $botId, $tgId, '');
                    sendMsg($token, $chatId, "⏳ تم إرسال طلب الإيداع رقم <b>#{$txId}</b> للمراجعة.", $mainMenu);

                    if ($bot['group_deposits']) {
                        $kb = ['inline_keyboard' => [[
                            ['text' => '✅ قبول', 'callback_data' => "approve_tx_{$txId}"],
                            ['text' => '❌ رفض', 'callback_data' => "reject_tx_{$txId}"]
                        ]]];
                        sendMsg($token, $bot['group_deposits'], "📥 <b>طلب إيداع جديد #{$txId}</b>\n👤 الزبون: {$fullName} (<code>{$tgId}</code>)\n💰 المبلغ: " . number_format($amt) . "\n🎁 الصافي مع البونص: " . number_format($net) . "\n🧾 رقم الحوالة: <code>{$ref}</code>", $kb);
                    }
                    exit('OK');

                case 'await_withdraw_amount':
                    $amt = (float)$text;
                    if ($amt < $bot['min_withdraw'] || $amt > $user['balance']) {
                        sendMsg($token, $chatId, "❌ المبلغ غير صالح أو أكبر من رصيدك (" . number_format($user['balance']) . ").");
                        exit('OK');
                    }
                    setState($pdo, $botId, $tgId, 'await_withdraw_wallet', ['amount' => $amt]);
                    sendMsg($token, $chatId, "💳 أرسل رقم المحفظة / الحساب لاستلام السحب:");
                    exit('OK');

                case 'await_withdraw_wallet':
                    $amt = (float)$state['temp']['amount'];
                    $fee = $amt * ($bot['withdraw_fee_pct'] / 100);
                    $net = $amt - $fee;
                    $pdo->prepare("UPDATE tg_users SET balance = balance - ? WHERE id = ?")->execute([$amt, $user['id']]);
                    $pdo->prepare("INSERT INTO transactions (bot_id, tg_id, type, amount, fee, net_amount, wallet_address, status) VALUES (?, ?, 'withdraw', ?, ?, ?, ?, 'pending')")
                        ->execute([$botId, $tgId, $amt, $fee, $net, $text]);
                    $txId = $pdo->lastInsertId();
                    setState($pdo, $botId, $tgId, '');
                    sendMsg($token, $chatId, "🧾 <b>إيصال طلب سحب #{$txId}</b>\n💰 المبلغ: " . number_format($amt) . "\n📉 العمولة: " . number_format($fee) . "\n✅ الصافي: <b>" . number_format($net) . "</b>\n💳 المحفظة: <code>{$text}</code>\n⏳ الحالة: قيد المراجعة", $mainMenu);

                    if ($bot['group_withdraws']) {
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
                    $pdo->prepare("UPDATE tg_users SET balance = balance - ? WHERE id = ?")->execute([$amt, $user['id']]);
                    $res = cashierRequest($bot, 'Player/depositToPlayer', ['playerId' => $user['site_player_id'], 'amount' => $amt], 0);
                    setState($pdo, $botId, $tgId, '');
                    if ($res['ok']) {
                        $pdo->prepare("INSERT INTO transactions (bot_id, tg_id, type, amount, net_amount, status) VALUES (?, ?, 'site_in', ?, ?, 'approved')")
                            ->execute([$botId, $tgId, $amt, $amt]);
                        sendMsg($token, $chatId, "✅ تم شحن حسابك في الموقع بمبلغ <b>" . number_format($amt) . "</b> فوراً.", $mainMenu);
                    } else {
                        $pdo->prepare("UPDATE tg_users SET balance = balance + ? WHERE id = ?")->execute([$amt, $user['id']]);
                        sendMsg($token, $chatId, "⚠️ لم تتأكد عملية الشحن، تم إرجاع المبلغ لرصيدك تلقائياً.", $mainMenu);
                    }
                    exit('OK');

                case 'await_gift_code':
                    $gStmt = $pdo->prepare("SELECT * FROM gift_codes WHERE bot_id=? AND code=? AND is_active=1 AND used_count < max_uses");
                    $gStmt->execute([$botId, $text]);
                    $gift = $gStmt->fetch();
                    setState($pdo, $botId, $tgId, '');
                    if ($gift) {
                        $pdo->prepare("UPDATE gift_codes SET used_count = used_count + 1 WHERE id = ?")->execute([$gift['id']]);
                        $pdo->prepare("UPDATE tg_users SET balance = balance + ? WHERE id = ?")->execute([$gift['amount'], $user['id']]);
                        $pdo->prepare("INSERT INTO transactions (bot_id, tg_id, type, amount, net_amount, status, note) VALUES (?, ?, 'gift', ?, ?, 'approved', ?)")
                            ->execute([$botId, $tgId, $gift['amount'], $gift['amount'], $text]);
                        sendMsg($token, $chatId, "🎉 مبروك! تم تفعيل كود الهدية وإضافة <b>" . number_format($gift['amount']) . "</b> لرصيدك.", $mainMenu);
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
                      . "🎰 رصيد الموقع: <b>" . number_format($siteBal) . "</b>\n"
                      . "💳 الدين الحالي: " . number_format($user['debt']);
                sendMsg($token, $chatId, $info, $mainMenu);
                break;

            case '🆕 إنشاء حساب موقع':
                if ($user['site_player_id']) {
                    sendMsg($token, $chatId, "لديك حساب بالفعل: <code>{$user['site_username']}</code>", $mainMenu);
                } else {
                    setState($pdo, $botId, $tgId, 'await_reg_user');
                    sendMsg($token, $chatId, "📝 أرسل اسم المستخدم المطلوب (من 1 إلى 20 حرفاً):");
                }
                break;

            case '📥 شحن البوت':
                setState($pdo, $botId, $tgId, 'await_deposit_ref');
                $methods = $bot['payment_methods'] ?: "شام كاش / سيريتيل كاش / USDT";
                sendMsg($token, $chatId, "📥 <b>طرق الدفع المتاحة:</b>\n{$methods}\n\nبعد التحويل، أرسل <b>رقم الحوالة</b> فقط:");
                break;

            case '📤 سحب من البوت':
                setState($pdo, $botId, $tgId, 'await_withdraw_amount');
                sendMsg($token, $chatId, "📤 رصيدك الحالي: <b>" . number_format($user['balance']) . "</b>\nأرسل المبلغ المطلوب سحبه:");
                break;

            case '⚡ تعبئة الموقع':
                if (!$user['site_player_id']) {
                    sendMsg($token, $chatId, "❌ يرجى إنشاء حساب موقع أولاً.", $mainMenu);
                } else {
                    setState($pdo, $botId, $tgId, 'await_site_in');
                    sendMsg($token, $chatId, "⚡ أرسل المبلغ المطلوب نقله من البوت إلى حسابك في الموقع:");
                }
                break;

            case '🎁 كود هدية':
                setState($pdo, $botId, $tgId, 'await_gift_code');
                sendMsg($token, $chatId, "🎁 أرسل كود الهدية الآن:");
                break;

            case '👥 الإحالات':
                $refCount = $pdo->prepare("SELECT COUNT(*) FROM tg_users WHERE bot_id=? AND referred_by=?");
                $refCount->execute([$botId, $tgId]);
                $me = tgRequest($token, 'getMe');
                $botUser = $me['result']['username'] ?? 'bot';
                sendMsg($token, $chatId, "👥 <b>نظام الإحالات</b>\n\nعدد إحالاتك: <b>" . $refCount->fetchColumn() . "</b>\nرابط الإحالة الخاص بك:\n<code>https://t.me/{$botUser}?start={$tgId}</code>", $mainMenu);
                break;

            case '📞 الدعم':
                sendMsg($token, $chatId, "📞 للتواصل مع الدعم الفني، أرسل رسالتك هنا أو تواصل مع الإدارة.", $mainMenu);
                break;
        }
    }
    exit('OK');
}

// =========================================================================
// 6. منطق لوحة التحكم (تسجيل الدخول عبر Cookie مشفّر متوافق مع Vercel)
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
        $stmt = $pdo->prepare("INSERT INTO bots (name, token, cashier_user, cashier_pass, proxy_url, api_syria_key, admin_tg_id, group_deposits, group_withdraws, deposit_bonus_pct, withdraw_fee_pct, payment_methods) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
        $stmt->execute([
            $_POST['name'], $_POST['token'], $_POST['cashier_user'], $_POST['cashier_pass'],
            $_POST['proxy_url'], $_POST['api_syria_key'], (int)$_POST['admin_tg_id'],
            (int)$_POST['group_deposits'], (int)$_POST['group_withdraws'],
            (float)$_POST['deposit_bonus_pct'], (float)$_POST['withdraw_fee_pct'], $_POST['payment_methods']
        ]);
        $newId = $pdo->lastInsertId();
        $whUrl = BASE_URL . "?webhook=1&bot_id=" . $newId;
        tgRequest($_POST['token'], 'setWebhook', ['url' => $whUrl]);
        $flashMsg = "✅ تم إضافة البوت وربط الـ Webhook تلقائياً!";
    }

    if (isset($_POST['add_gift'])) {
        $pdo->prepare("INSERT INTO gift_codes (bot_id, code, amount, max_uses) VALUES (?, ?, ?, ?)")
            ->execute([(int)$_POST['bot_id'], strtoupper(trim($_POST['code'])), (float)$_POST['amount'], (int)$_POST['max_uses']]);
        $flashMsg = "🎁 تم إنشاء كود الهدية بنجاح!";
    }

    if (isset($_POST['tx_action'], $_POST['tx_id'])) {
        $txId = (int)$_POST['tx_id'];
        $tx = $pdo->query("SELECT t.*, b.token FROM transactions t JOIN bots b ON b.id = t.bot_id WHERE t.id = {$txId} AND t.status = 'pending'")->fetch();
        if ($tx) {
            if ($_POST['tx_action'] === 'approve') {
                $pdo->prepare("UPDATE transactions SET status='approved' WHERE id=?")->execute([$txId]);
                if ($tx['type'] === 'deposit') {
                    $pdo->prepare("UPDATE tg_users SET balance = balance + ? WHERE bot_id=? AND tg_id=?")->execute([$tx['net_amount'], $tx['bot_id'], $tx['tg_id']]);
                    sendMsg($tx['token'], $tx['tg_id'], "✅ تمت الموافقة على إيداعك بمبلغ " . number_format($tx['net_amount']));
                } else {
                    sendMsg($tx['token'], $tx['tg_id'], "✅ تم تنفيذ طلب السحب #{$txId} بنجاح.");
                }
                $flashMsg = "✅ تم قبول الطلب #{$txId}";
            } else {
                $pdo->prepare("UPDATE transactions SET status='rejected' WHERE id=?")->execute([$txId]);
                if ($tx['type'] === 'withdraw') {
                    $pdo->prepare("UPDATE tg_users SET balance = balance + ? WHERE bot_id=? AND tg_id=?")->execute([$tx['amount'], $tx['bot_id'], $tx['tg_id']]);
                }
                sendMsg($tx['token'], $tx['tg_id'], "❌ تم رفض الطلب #{$txId}.");
                $flashMsg = "❌ تم رفض الطلب #{$txId}";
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
        .badge { padding: 4px 8px; border-radius: 6px; font-size: 12px; font-weight: bold; }
        .b-approved { background: #10b981; color: #fff; }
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
        <div style="font-weight:bold; font-size:18px;">🤖 لوحة إدارة بوتات الكاشيرة</div>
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
                    <?php foreach ($pdo->query("SELECT * FROM bots ORDER BY id DESC") as $b): ?>
                        <tr>
                            <td><?= $b['id'] ?></td>
                            <td><b><?= htmlspecialchars($b['name']) ?></b></td>
                            <td><code><?= BASE_URL . "?webhook=1&bot_id=" . $b['id'] ?></code></td>
                            <td><?= $b['deposit_bonus_pct'] ?>% / <?= $b['withdraw_fee_pct'] ?>%</td>
                            <td><span class="badge b-approved">نشط</span></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>

        <?php elseif ($tab === 'requests'): ?>
            <div class="card">
                <h3>⏳ الطلبات المعلقة (إيداع / سحب)</h3>
                <table>
                    <tr><th>#</th><th>البوت</th><th>النوع</th><th>الزبون</th><th>المبلغ / الصافي</th><th>الحوالة / المحفظة</th><th>إجراء</th></tr>
                    <?php
                    $txs = $pdo->query("SELECT t.*, b.name as bot_name FROM transactions t JOIN bots b ON b.id=t.bot_id WHERE t.status='pending' ORDER BY t.id DESC")->fetchAll();
                    foreach ($txs as $t): ?>
                        <tr>
                            <td>#<?= $t['id'] ?></td>
                            <td><?= htmlspecialchars($t['bot_name']) ?></td>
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
                <h3>👥 أحدث المستخدمين والأرصدة</h3>
                <table>
                    <tr><th>البوت</th><th>TG ID</th><th>الاسم</th><th>حساب الموقع</th><th>رصيد البوت</th></tr>
                    <?php foreach ($pdo->query("SELECT u.*, b.name as bot_name FROM tg_users u JOIN bots b ON b.id=u.bot_id ORDER BY u.id DESC LIMIT 100") as $u): ?>
                        <tr>
                            <td><?= htmlspecialchars($u['bot_name']) ?></td>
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
                            <?php foreach ($pdo->query("SELECT id, name FROM bots") as $b) echo "<option value='{$b['id']}'>{$b['name']}</option>"; ?>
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
