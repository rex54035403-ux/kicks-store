<?php
$pageTitle = 'Kicks & Co. 潮流鞋履 | 首頁';
require_once 'config/db_connect.php';
require_once 'includes/header.php';

$dbReady = true;
$products = [];

try {
    $stmt = $pdo->query("
        SELECT p.product_id, p.name, p.brand, p.price, p.main_image, c.name AS category_name
        FROM products p
        JOIN categories c ON p.category_id = c.category_id
        WHERE p.status = 'active'
        ORDER BY p.product_id ASC
    ");
    $products = $stmt->fetchAll();
} catch (PDOException $e) {
    $dbReady = false;
}
?>

<section class="hero-section p-4 p-md-5 mb-5">
    <div class="col-lg-8">
        <p class="text-uppercase small text-white-50 mb-2">New Season Collection</p>
        <h1 class="display-5 fw-bold mb-3">簡單、俐落，找到屬於你的那一雙。</h1>
        <p class="lead text-white-50 mb-4">精選慢跑訓練、復古休閒與輕量拖鞋，支援行動裝置快速瀏覽與一鍵結帳。</p>
        <a href="#featured" class="btn btn-light btn-lg fw-semibold">逛精選鞋款</a>
    </div>
</section>

<section id="featured">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h4 fw-bold mb-0">精選鞋款</h2>
        <a href="products.php" class="text-dark text-decoration-none small fw-semibold">查看全部 &rarr;</a>
    </div>

    <?php if (!$dbReady): ?>
        <div class="alert alert-warning">
            <h3 class="h6 fw-bold mb-2">資料庫尚未初始化</h3>
            <p class="mb-3">已連上 MySQL，但還沒有建立 <code>products</code> 資料表。</p>
            <a href="init_db.php" class="btn btn-dark btn-sm">點此一鍵建立資料表與示範鞋款</a>
        </div>
    <?php elseif (empty($products)): ?>
        <div class="alert alert-info">目前尚未上架任何鞋款。</div>
    <?php else: ?>
        <div class="row row-cols-2 row-cols-md-4 g-3 g-md-4">
            <?php foreach ($products as $shoe): ?>
                <div class="col">
                    <div class="card product-card h-100">
                        <div class="product-img-box">
                            <img src="images/<?= htmlspecialchars($shoe['main_image']) ?>"
                                 alt="<?= htmlspecialchars($shoe['name']) ?>">
                        </div>
                        <div class="card-body d-flex flex-column">
                            <span class="badge bg-light text-secondary border align-self-start mb-2">
                                <?= htmlspecialchars($shoe['category_name']) ?>
                            </span>
                            <h3 class="h6 fw-bold mb-1"><?= htmlspecialchars($shoe['name']) ?></h3>
                            <p class="text-muted small mb-2"><?= htmlspecialchars($shoe['brand'] ?? '') ?></p>
                            <p class="fw-bold text-danger mt-auto mb-3">NT$ <?= number_format((int)$shoe['price']) ?></p>
                            <a href="product_detail.php?id=<?= (int)$shoe['product_id'] ?>" class="btn btn-dark btn-sm w-100">查看詳情</a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require_once 'includes/footer.php'; ?>