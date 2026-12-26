<?php
$pageTitle = '全部鞋款 | Kicks & Co. 潮流鞋履';
require_once 'config/db_connect.php';
require_once 'includes/header.php';

// 取得分類清單供下拉選單使用
$categories = $pdo->query("SELECT category_id, name FROM categories ORDER BY category_id ASC")->fetchAll();
$sizeOptions = ['US 6', 'US 7', 'US 8', 'US 9', 'US 10', 'US 11'];

// 接收並驗證 GET 篩選參數
$keyword = trim((string)($_GET['q'] ?? ''));

$rawCategory = trim((string)($_GET['category'] ?? ''));
$categoryId = ($rawCategory !== '' && ctype_digit($rawCategory) && (int)$rawCategory > 0)
    ? (int)$rawCategory
    : null;

$rawMaxPrice = trim((string)($_GET['max_price'] ?? ''));
$maxPrice = ($rawMaxPrice !== '' && ctype_digit($rawMaxPrice) && (int)$rawMaxPrice > 0)
    ? (int)$rawMaxPrice
    : null;

$selectedSize = (string)($_GET['size'] ?? '');
if (!in_array($selectedSize, $sizeOptions, true)) {
    $selectedSize = '';
}

$sortMap = [
    'newest'     => 'p.created_at DESC, p.product_id DESC',
    'price_asc'  => 'p.price ASC, p.product_id ASC',
    'price_desc' => 'p.price DESC, p.product_id ASC',
];
$sort = (string)($_GET['sort'] ?? 'newest');
if (!isset($sortMap[$sort])) {
    $sort = 'newest';
}

// 動態組合 SQL 查詢
$sql = "
    SELECT p.product_id, p.category_id, p.name, p.brand, p.price, p.main_image, p.available_sizes, c.name AS category_name
    FROM products p
    JOIN categories c ON p.category_id = c.category_id
    WHERE p.status = 'active'
";
$params = [];

if ($keyword !== '') {
    $sql .= " AND (p.name LIKE :kw1 OR p.brand LIKE :kw2)";
    $params[':kw1'] = '%' . $keyword . '%';
    $params[':kw2'] = '%' . $keyword . '%';
}

if ($categoryId !== null) {
    $sql .= " AND p.category_id = :category_id";
    $params[':category_id'] = $categoryId;
}

if ($maxPrice !== null) {
    $sql .= " AND p.price <= :max_price";
    $params[':max_price'] = $maxPrice;
}

if ($selectedSize !== '') {
    $sql .= " AND FIND_IN_SET(:size, p.available_sizes) > 0";
    $params[':size'] = $selectedSize;
}

$sql .= ' ORDER BY ' . $sortMap[$sort];

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 fw-bold mb-1">全部鞋款</h1>
        <p class="text-muted small mb-0">共找到 <?= count($products) ?> 雙符合條件的鞋款</p>
    </div>
</div>

<!-- 篩選與排序列 -->
<form method="GET" action="products.php" class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <div class="row g-2 g-md-3 align-items-end">
            <div class="col-12 col-md-3">
                <label for="q" class="form-label small fw-semibold mb-1">關鍵字</label>
                <input type="text" class="form-control form-control-sm" id="q" name="q"
                       placeholder="搜尋鞋名或品牌" value="<?= htmlspecialchars($keyword) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label for="category" class="form-label small fw-semibold mb-1">分類</label>
                <select class="form-select form-select-sm" id="category" name="category" onchange="this.form.submit()">
                    <option value="">全部分類</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int)$cat['category_id'] ?>"
                            <?= $categoryId === (int)$cat['category_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="size" class="form-label small fw-semibold mb-1">尺寸</label>
                <select class="form-select form-select-sm" id="size" name="size" onchange="this.form.submit()">
                    <option value="">不限尺寸</option>
                    <?php foreach ($sizeOptions as $sizeOpt): ?>
                        <option value="<?= htmlspecialchars($sizeOpt) ?>"
                            <?= $selectedSize === $sizeOpt ? 'selected' : '' ?>>
                            <?= htmlspecialchars($sizeOpt) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="max_price" class="form-label small fw-semibold mb-1">最高價格</label>
                <input type="number" class="form-control form-control-sm" id="max_price" name="max_price"
                       min="0" step="100" placeholder="例如：3000"
                       value="<?= $maxPrice !== null ? (int)$maxPrice : '' ?>">
            </div>
            <div class="col-6 col-md-3">
                <label for="sort" class="form-label small fw-semibold mb-1">排序</label>
                <select class="form-select form-select-sm" id="sort" name="sort" onchange="this.form.submit()">
                    <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>最新上架</option>
                    <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>價格：由低到高</option>
                    <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>價格：由高到低</option>
                </select>
            </div>
            <div class="col-12 d-flex gap-2 justify-content-end pt-1">
                <a href="products.php" class="btn btn-outline-secondary btn-sm">清除條件</a>
                <button type="submit" class="btn btn-dark btn-sm px-4">套用篩選</button>
            </div>
        </div>
    </div>
</form>

<!-- 商品網格 -->
<?php if (empty($products)): ?>
    <div class="card border-0 shadow-sm text-center py-5">
        <div class="card-body">
            <h2 class="h5 fw-bold mb-2">找不到符合條件的鞋款</h2>
            <p class="text-muted small mb-3">試著放寬價格上限或清除篩選條件重新瀏覽。</p>
            <a href="products.php" class="btn btn-dark btn-sm">顯示全部鞋款</a>
        </div>
    </div>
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
                        <a href="products.php?category=<?= (int)$shoe['category_id'] ?>"
                           class="badge bg-light text-secondary border text-decoration-none align-self-start mb-2">
                            <?= htmlspecialchars($shoe['category_name']) ?>
                        </a>
                        <h2 class="h6 fw-bold mb-1"><?= htmlspecialchars($shoe['name']) ?></h2>
                        <p class="text-muted small mb-2"><?= htmlspecialchars($shoe['brand'] ?? '') ?></p>
                        <p class="fw-bold text-danger mt-auto mb-3">NT$ <?= number_format((int)$shoe['price']) ?></p>
                        <a href="product_detail.php?id=<?= (int)$shoe['product_id'] ?>" class="btn btn-dark btn-sm w-100">查看詳情</a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>