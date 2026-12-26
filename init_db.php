<?php
require_once 'config/db_connect.php';

$messages = [];

try {
    // 1. 分類表
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS categories (
            category_id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // 2. 商品表
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS products (
            product_id INT AUTO_INCREMENT PRIMARY KEY,
            category_id INT NOT NULL,
            name VARCHAR(150) NOT NULL,
            brand VARCHAR(50),
            price INT NOT NULL,
            main_image VARCHAR(255) NOT NULL,
            description TEXT,
            available_sizes VARCHAR(100) DEFAULT 'US 7,US 8,US 9,US 10,US 11',
            stock INT DEFAULT 10,
            status ENUM('active', 'inactive') DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (category_id) REFERENCES categories(category_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // 3. 會員表
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            user_id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL,
            email VARCHAR(100) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // 4. 訂單主檔
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS orders (
            order_id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            total_amount INT NOT NULL,
            recipient_name VARCHAR(50) NOT NULL,
            phone VARCHAR(20) NOT NULL,
            shipping_method VARCHAR(50) NOT NULL,
            shipping_address VARCHAR(255) NOT NULL,
            payment_method VARCHAR(50) NOT NULL,
            status VARCHAR(30) DEFAULT '已付款（模擬）',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // 5. 訂單明細
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS order_details (
            detail_id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            product_id INT NOT NULL,
            size VARCHAR(20) NOT NULL,
            quantity INT NOT NULL,
            unit_price INT NOT NULL,
            FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE,
            FOREIGN KEY (product_id) REFERENCES products(product_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    $messages[] = '5 張資料表已確認建立完成。';

    // 若分類表是空的，寫入測試分類
    if ((int)$pdo->query("SELECT COUNT(*) FROM categories")->fetchColumn() === 0) {
        $stmtCat = $pdo->prepare("INSERT INTO categories (name) VALUES (?)");
        foreach (['慢跑訓練', '休閒復古', '休閒拖鞋'] as $catName) {
            $stmtCat->execute([$catName]);
        }
        $messages[] = '已寫入 3 筆商品分類。';
    }

    // 取得分類名稱對應的 category_id
    $catMap = $pdo->query("SELECT name, category_id FROM categories")->fetchAll(PDO::FETCH_KEY_PAIR);

    // 若商品表是空的，寫入對應 shoes1.jpg ~ shoes4.jpg 的 4 筆商品
    if ((int)$pdo->query("SELECT COUNT(*) FROM products")->fetchColumn() === 0) {
        $sampleShoes = [
            [
                $catMap['慢跑訓練'],
                'Silver Pulse 銀黑跑鞋',
                'Kicks Studio',
                3480,
                'shoes1.jpg',
                '銀黑流線鞋身搭配緩震後跟結構，日常通勤與街頭機能穿搭都適合。',
                'US 7,US 8,US 9,US 10,US 11',
                12
            ],
            [
                $catMap['休閒復古'],
                'Pure Air Low 純白經典',
                'MonoWear',
                2880,
                'shoes2.jpg',
                '極簡純白皮革低筒設計，鞋型俐落百搭，適合各種日常風格。',
                'US 6,US 7,US 8,US 9,US 10,US 11',
                20
            ],
            [
                $catMap['休閒復古'],
                'Retro Court 復古黑白',
                'Kicks Studio',
                3180,
                'shoes3.jpg',
                '經典黑白三線條復古輪廓搭配低筒焦糖底感，輕盈好走。',
                'US 6,US 7,US 8,US 9,US 10,US 11',
                15
            ],
            [
                $catMap['休閒拖鞋'],
                'Cloud Slide 米灰拖鞋',
                'Aerostep',
                1280,
                'shoes4.jpg',
                '一體成型輕量柔軟材質，立體壓紋鞋面，居家與外出皆舒適。',
                'US 6,US 7,US 8,US 9,US 10',
                25
            ],
        ];

        $stmtProd = $pdo->prepare("
            INSERT INTO products
            (category_id, name, brand, price, main_image, description, available_sizes, stock)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($sampleShoes as $shoe) {
            $stmtProd->execute($shoe);
        }
        $messages[] = '已寫入 4 雙示範鞋款（shoes1.jpg ~ shoes4.jpg）。';
    } else {
        $messages[] = '商品表已有資料，略過重複寫入。';
    }
} catch (PDOException $e) {
    die('初始化失敗：' . htmlspecialchars($e->getMessage()));
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>資料庫初始化 - Kicks &amp; Co.</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container py-5" style="max-width: 600px;">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 fw-bold mb-3">Kicks &amp; Co. 資料庫初始化完成</h1>
                <ul class="mb-4">
                    <?php foreach ($messages as $msg): ?>
                        <li><?= htmlspecialchars($msg) ?></li>
                    <?php endforeach; ?>
                </ul>
                <p class="text-muted small mb-4">確認首頁正常顯示後，記得在期末繳交前刪除 <code>init_db.php</code>。</p>
                <a href="index.php" class="btn btn-dark">前往網站首頁</a>
            </div>
        </div>
    </div>
</body>
</html>