<?php
require_once 'config/db_connect.php';

$messages = [];

// 對應 shoes1.jpg ~ shoes4.jpg（可自行修改名稱、品牌、介紹）
$updates = [
    [
        'main_image'  => 'shoes1.jpg',
        'name'        => 'Shox 銀黑緩震跑鞋',
        'brand'       => 'Nike',
        'description' => '銀黑流線鞋身搭配經典緩震後跟結構，日常通勤與街頭機能穿搭都適合。',
    ],
    [
        'main_image'  => 'shoes2.jpg',
        'name'        => 'Air Force 純白低筒',
        'brand'       => 'Nike',
        'description' => '極簡純白皮革低筒設計，鞋型俐落百搭，適合各種日常穿搭風格。',
    ],
    [
        'main_image'  => 'shoes3.jpg',
        'name'        => 'Samba 復古黑白',
        'brand'       => 'Adidas',
        'description' => '經典黑白三線條復古輪廓搭配低筒橡膠底，輕盈好走。',
    ],
    [
        'main_image'  => 'shoes4.jpg',
        'name'        => 'Adilette 米灰拖鞋',
        'brand'       => 'Adidas',
        'description' => '一體成型輕量柔軟材質，立體壓紋鞋面，居家與外出皆舒適。',
    ],
];

try {
    $stmtFind = $pdo->prepare("
        SELECT product_id, name, brand, description
        FROM products
        WHERE main_image = :main_image
        LIMIT 1
    ");

    $stmtUpdate = $pdo->prepare("
        UPDATE products
        SET name = :name, brand = :brand, description = :description
        WHERE main_image = :main_image
    ");

    foreach ($updates as $item) {
        $stmtFind->execute([':main_image' => $item['main_image']]);
        $existing = $stmtFind->fetch();

        if (!$existing) {
            $messages[] = "找不到圖片 {$item['main_image']} 對應的資料，已略過。";
            continue;
        }

        if (
            $existing['name'] === $item['name'] &&
            $existing['brand'] === $item['brand'] &&
            $existing['description'] === $item['description']
        ) {
            $messages[] = "已是最新，無需變更：{$item['brand']} - {$item['name']}（{$item['main_image']}）";
            continue;
        }

        $stmtUpdate->execute([
            ':name'        => $item['name'],
            ':brand'       => $item['brand'],
            ':description' => $item['description'],
            ':main_image'  => $item['main_image'],
        ]);

        $messages[] = "更新成功（{$item['main_image']}）：{$existing['brand']}「{$existing['name']}」→ {$item['brand']}「{$item['name']}」";
    }

    // 撈出目前全部商品方便直接確認 8 雙結果
    $allProducts = $pdo->query("
        SELECT p.product_id, p.brand, p.name, c.name AS category_name, p.price, p.stock, p.main_image
        FROM products p
        JOIN categories c ON p.category_id = c.category_id
        ORDER BY p.product_id ASC
    ")->fetchAll();
} catch (PDOException $e) {
    die('更新商品失敗：' . htmlspecialchars($e->getMessage()));
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>更新示範鞋款 - Kicks &amp; Co.</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container py-5" style="max-width: 860px;">
        <div class="card shadow-sm mb-4">
            <div class="card-body p-4">
                <h1 class="h4 fw-bold mb-3">前 4 雙鞋款更新結果</h1>
                <ul class="mb-4">
                    <?php foreach ($messages as $msg): ?>
                        <li><?= htmlspecialchars($msg) ?></li>
                    <?php endforeach; ?>
                </ul>

                <h2 class="h6 fw-bold mb-2">目前資料庫完整商品清單（共 <?= count($allProducts) ?> 雙）</h2>
                <div class="table-responsive mb-4">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>ID</th>
                                <th>圖片</th>
                                <th>品牌</th>
                                <th>名稱</th>
                                <th>分類</th>
                                <th>價格</th>
                                <th>庫存</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allProducts as $row): ?>
                                <tr>
                                    <td><?= (int)$row['product_id'] ?></td>
                                    <td><code><?= htmlspecialchars($row['main_image']) ?></code></td>
                                    <td><?= htmlspecialchars($row['brand'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($row['name']) ?></td>
                                    <td><?= htmlspecialchars($row['category_name']) ?></td>
                                    <td>NT$ <?= number_format((int)$row['price']) ?></td>
                                    <td><?= (int)$row['stock'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <p class="text-muted small mb-4">確認前台顯示正常後，交作業前記得把 <code>init_db.php</code>、<code>add_shoes.php</code>、<code>update_shoes.php</code> 一起刪除。</p>
                <a href="products.php" class="btn btn-dark">前往全部鞋款</a>
            </div>
        </div>
    </div>
</body>
</html>