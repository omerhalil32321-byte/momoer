<?php
// قراءة بيانات الاتصال من متغيرات البيئة في Vercel (مع قيم افتراضية للاختبار المباشر)
$host = getenv('DB_HOST') ?: 'gateway01.eu-central-1.prod.aws.tidbcloud.com';
$port = getenv('DB_PORT') ?: '4000';
$user = getenv('DB_USER') ?: '2X5SDg78nn7MFHg.root';
$pass = getenv('DB_PASS') ?: 'nydzYXONG5ohkttu';
$db   = getenv('DB_NAME') ?: 'test';

$pdo = null;
$error_msg = '';
$success_msg = '';

try {
    $dsn = "mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        // تفعيل SSL الإلزامي لـ TiDB Cloud
        PDO::MYSQL_ATTR_SSL_CA       => '/etc/ssl/certs/ca-certificates.crt',
        PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => false,
    ];

    $pdo = new PDO($dsn, $user, $pass, $options);

    // إنشاء جدول تجريبي تلقائياً إذا لم يكن موجوداً
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS test_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

    // معالجة إضافة عنصر جديد
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        if ($_POST['action'] === 'add' && !empty(trim($_POST['title']))) {
            $stmt = $pdo->prepare("INSERT INTO test_items (title) VALUES (:title)");
            $stmt->execute([':title' => trim($_POST['title'])]);
            $success_msg = 'تمت الإضافة إلى قاعدة البيانات بنجاح.';
        } elseif ($_POST['action'] === 'delete' && !empty($_POST['id'])) {
            $stmt = $pdo->prepare("DELETE FROM test_items WHERE id = :id");
            $stmt->execute([':id' => (int)$_POST['id']]);
            $success_msg = 'تم حذف السجل بنجاح.';
        }
    }

    // جلب جميع السجلات
    $items = $pdo->query("SELECT * FROM test_items ORDER BY id DESC")->fetchAll();

} catch (PDOException $e) {
    $error_msg = 'فشل الاتصال بقاعدة البيانات: ' . $e->getMessage();
    $items = [];
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>اختبار اتصال TiDB Cloud + Vercel</title>
    <style>
        * { box-sizing: border-box; font-family: system-ui, -apple-system, sans-serif; }
        body { background: #0f172a; color: #f8fafc; margin: 0; padding: 20px; display: flex; justify-content: center; }
        .container { width: 100%; max-width: 600px; background: #1e293b; padding: 24px; border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.3); }
        h1 { margin-top: 0; font-size: 1.4rem; color: #38bdf8; }
        .status { padding: 12px; border-radius: 8px; margin-bottom: 16px; font-size: 0.95rem; }
        .status.ok { background: #064e3b; color: #6ee7b7; border: 1px solid #059669; }
        .status.err { background: #7f1d1d; color: #fca5a5; border: 1px solid #dc2626; }
        form.add-form { display: flex; gap: 8px; margin-bottom: 20px; }
        input[type="text"] { flex: 1; padding: 10px 14px; border-radius: 8px; border: 1px solid #334155; background: #0f172a; color: #fff; font-size: 1rem; }
        button { padding: 10px 18px; border: none; border-radius: 8px; cursor: pointer; font-weight: bold; }
        .btn-add { background: #38bdf8; color: #0f172a; }
        .btn-add:hover { background: #0ea5e9; }
        .btn-del { background: #ef4444; color: #fff; padding: 6px 12px; font-size: 0.85rem; }
        ul { list-style: none; padding: 0; margin: 0; }
        li { display: flex; justify-content: space-between; align-items: center; background: #0f172a; padding: 12px 14px; border-radius: 8px; margin-bottom: 8px; border: 1px solid #334155; }
        .meta { font-size: 0.75rem; color: #94a3b8; display: block; margin-top: 4px; }
    </style>
</head>
<body>
    <div class="container">
        <h1>اتصال TiDB Cloud مع Vercel</h1>

        <?php if ($error_msg): ?>
            <div class="status err"><?= htmlspecialchars($error_msg) ?></div>
        <?php else: ?>
            <div class="status ok">متصل بنجاح بقاعدة البيانات: <strong><?= htmlspecialchars($db) ?></strong></div>
        <?php endif; ?>

        <?php if ($success_msg): ?>
            <div class="status ok"><?= htmlspecialchars($success_msg) ?></div>
        <?php endif; ?>

        <?php if ($pdo): ?>
            <form method="POST" class="add-form">
                <input type="hidden" name="action" value="add">
                <input type="text" name="title" placeholder="اكتب نصاً لتجربة الحفظ في القاعدة..." required>
                <button type="submit" class="btn-add">إضافة</button>
            </form>

            <ul>
                <?php if (empty($items)): ?>
                    <li style="justify-content: center; color: #94a3b8;">لا توجد سجلات بعد. أضف أول سجل للاختبار.</li>
                <?php else: ?>
                    <?php foreach ($items as $item): ?>
                        <li>
                            <div>
                                <span><?= htmlspecialchars($item['title']) ?></span>
                                <span class="meta">#<?= $item['id'] ?> • <?= $item['created_at'] ?></span>
                            </div>
                            <form method="POST" style="margin:0;">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $item['id'] ?>">
                                <button type="submit" class="btn-del">حذف</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
        <?php endif; ?>
    </div>
</body>
</html>
