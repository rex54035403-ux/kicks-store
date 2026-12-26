<?php
require_once 'config/db_connect.php';

$messages = [];

try {
    // 讀取現有分類名稱對應的 category_id
    $catMap = $pdo->query("SELECT name, category_id FROM categories")->fetchAll(PDO::FETCH_KEY_PAIR);

    // 對應 shoes5.jpg ~ shoes8.jpg（可自行修改名稱、品牌、價格、庫存）
    $newShoes = [
        [
            'category'        => '休閒復古',
            'name'            => 'Speed 復古麂皮紅',
            'brand'           => 'Puma',
            'price'           => 3280,
            'main_image'      => 'shoes5.jpg',
            'description'     => '低筒賽車風格輪廓搭配鮮明紅白麂皮鞋面，輕盈貼腳，街頭穿搭辨識度高。',
            'available_sizes' => 'US 6,US 7,US 8,US 9,US 10',
            'stock'           => 14,
        ],
        [
            'category'        => '慢跑訓練',
            'name'            => 'Classic 530 銀白跑鞋',
            'brand'           => 'New Balance',
            'price'           => 2980,
            'main_image'      => 'shoes6.jpg',
            'description'     => '大面積透氣網布搭配金屬感銀白線條，復古跑鞋造型兼顧日常久走舒適度。',
            'available_sizes' => 'US 6,US 7,US 8,US 9,US 10,US 11',
            'stock'           => 18,
        ],
        [
            'category'        => '慢跑訓練',
            'name'            => 'Cloud 黑白緩震跑鞋',
            'brand'           => 'On',
            'price'           => 5280,
            'main_image'      => 'shoes7.jpg',
            'description'     => '標誌性中空緩震大底搭配輕量黑白鞋面，回彈腳感明顯，適合慢跑與長時間步行。',
            'available_sizes' => 'US 7,US 8,US 9,US 10,US 11',
            'stock'           => 10,
        ],
        [
            'category'        => '休閒拖鞋',
            'name'            => 'Pure Wave 純白套腳拖鞋',
            'brand'           => 'Nike',
            'price'           => 2180,
            'main_image'      => 'shoes8.jpg',
            'description'     => '一體成型波浪紋理發泡鞋身，透氣孔洞設計好穿脫，居家與日常外出皆適合。',
            'available_sizes' => 'US 6,US 7,US 8,US 9,US 10',
            'stock'           => 20,
        ],
    ];

    $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM products WHERE main_image = ?");
    $stmtInsert = $pdo->prepare("
        INSERT INTO products
        (category_id, name, brand, price, main_image, description, available_sizes, stock)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");

    foreach ($newShoes as $shoe) {
        $stmtCheck->execute([$shoe['main_image']]);
        if ((int)$stmtCheck->fetchColumn() > 0) {
            $messages[] = "已存在，略過：{$shoe['name']}（{$shoe['main_image']}）";
            continue;
        }

        if (!isset($catMap[$shoe['category']])) {
            $messages[] = "找不到分類「{$shoe['category']}」，略過：{$shoe['name']}";
            continue;
        }

        $stmtInsert->execute([
            (int)$catMap[$shoe['category']],
            $shoe['name'],
            $shoe['brand'],
            (int)$shoe['price'],
            $shoe['main_image'],
            $shoe['description'],
            $shoe['available_sizes'],
            (int)$shoe['stock'],
        ]);
        $messages[] = "新增成功：{$shoe['name']}（{$shoe['category']}）";
    }

    $totalCount = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE status = 'active'")->fetchColumn();
} catch (PDOException $e) {
    die('新增商品失敗：' . htmlspecialchars($e->getMessage()));
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>新增示範鞋款 - Kicks &amp; Co.</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container py-5" style="max-width: 640px;">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 fw-bold mb-3">示範鞋款更新結果</h1>
                <ul class="mb-3">
                    <?php foreach ($messages as $msg): ?>
                        <li><?= htmlspecialchars($msg) ?></li>
                    <?php endforeach; ?>
                </ul>
                <p class="fw-semibold mb-3">目前上架中總共有 <?= $totalCount ?> 雙鞋款。</p>
                <p class="text-muted small mb-4">確認前台顯示正常後，記得在交作業前把 <code>add_shoes.php</code>（以及還沒刪的 <code>init_db.php</code>）刪除。</p>
                <a href="products.php" class="btn btn-dark">前往全部鞋款</a>
            </div>
        </div>
    </div>
</body>
</html>