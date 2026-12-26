<?php
require_once 'config/db_connect.php';

$productId = (isset($_GET['id']) && ctype_digit((string)$_GET['id'])) ? (int)$_GET['id'] : 0;
$shoe = null;

if ($productId > 0) {
    $stmt = $pdo->prepare("
        SELECT p.*, c.name AS category_name
        FROM products p
        JOIN categories c ON p.category_id = c.category_id
        WHERE p.product_id = :id AND p.status = 'active'
        LIMIT 1
    ");
    $stmt->execute([':id' => $productId]);
    $shoe = $stmt->fetch() ?: null;
}

$pageTitle = $shoe
    ? $shoe['name'] . ' | Kicks & Co. 潮流鞋履'
    : '找不到商品 | Kicks & Co. 潮流鞋履';

require_once 'includes/header.php';
?>

<?php if (!$shoe): ?>
    <div class="card border-0 shadow-sm text-center py-5 my-4">
        <div class="card-body">
            <h1 class="h4 fw-bold mb-2">找不到這雙鞋款</h1>
            <p class="text-muted mb-4">商品可能已下架或連結有誤。</p>
            <a href="products.php" class="btn btn-dark">返回全部鞋款</a>
        </div>
    </div>
<?php else:
    $sizes = array_values(array_filter(array_map('trim', explode(',', (string)$shoe['available_sizes']))));
    $stock = (int)$shoe['stock'];
?>
    <nav aria-label="breadcrumb" class="mb-4">
        <ol class="breadcrumb small mb-0">
            <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none text-dark">首頁</a></li>
            <li class="breadcrumb-item"><a href="products.php" class="text-decoration-none text-dark">全部鞋款</a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= htmlspecialchars($shoe['name']) ?></li>
        </ol>
    </nav>

    <?php if (isset($_GET['added']) && $_GET['added'] === '1'): ?>
        <div class="alert alert-success d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <span>已將商品加入購物車！</span>
            <a href="cart.php" class="btn btn-success btn-sm">前往購物車</a>
        </div>
    <?php endif; ?>

    <div class="row g-4 g-lg-5 align-items-start">
        <div class="col-12 col-md-6">
            <div class="product-detail-img-box shadow-sm">
                <img src="images/<?= htmlspecialchars($shoe['main_image']) ?>"
                     alt="<?= htmlspecialchars($shoe['name']) ?>">
            </div>
        </div>

        <div class="col-12 col-md-6">
            <span class="badge bg-light text-secondary border mb-2">
                <?= htmlspecialchars($shoe['category_name']) ?>
            </span>
            <p class="text-muted small mb-1"><?= htmlspecialchars($shoe['brand'] ?? '') ?></p>
            <h1 class="h2 fw-bold mb-3"><?= htmlspecialchars($shoe['name']) ?></h1>

            <div class="d-flex align-items-center gap-3 mb-4">
                <span class="h3 fw-bold text-danger mb-0">NT$ <?= number_format((int)$shoe['price']) ?></span>
                <?php if ($stock > 0): ?>
                    <span class="badge bg-success-subtle text-success border border-success-subtle">
                        現貨庫存 <?= $stock ?> 雙
                    </span>
                <?php else: ?>
                    <span class="badge bg-secondary-subtle text-secondary border">已售完</span>
                <?php endif; ?>
            </div>

            <form action="cart_action.php" method="POST" class="card border-0 shadow-sm mb-4">
                <div class="card-body p-4">
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="product_id" value="<?= (int)$shoe['product_id'] ?>">

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">選擇尺寸</label>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach ($sizes as $idx => $size): ?>
                                <input type="radio" class="btn-check" name="size"
                                       id="size-<?= $idx ?>" value="<?= htmlspecialchars($size) ?>"
                                       <?= $idx === 0 ? 'checked' : '' ?> required>
                                <label class="btn btn-outline-dark btn-sm px-3" for="size-<?= $idx ?>">
                                    <?= htmlspecialchars($size) ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="mb-4" style="max-width: 160px;">
                        <label for="qty" class="form-label fw-semibold small">數量</label>
                        <input type="number" class="form-control" id="qty" name="qty"
                               min="1" max="<?= max(1, $stock) ?>" value="1"
                               <?= $stock <= 0 ? 'disabled' : '' ?> required>
                    </div>

                    <button type="submit" class="btn btn-dark btn-lg w-100 fw-semibold"
                            <?= $stock <= 0 ? 'disabled' : '' ?>>
                        <?= $stock > 0 ? '加入購物車' : '目前缺貨' ?>
                    </button>
                </div>
            </form>

            <h2 class="h6 fw-bold mb-2">商品特色說明</h2>
            <p class="text-secondary mb-4"><?= nl2br(htmlspecialchars($shoe['description'] ?? '暫無詳細介紹。')) ?></p>

            <h2 class="h6 fw-bold mb-2">規格與購物須知</h2>
            <ul class="list-group list-group-flush border rounded-3 small">
                <li class="list-group-item d-flex justify-content-between">
                    <span class="text-muted">品牌</span>
                    <span class="fw-semibold"><?= htmlspecialchars($shoe['brand'] ?? '-') ?></span>
                </li>
                <li class="list-group-item d-flex justify-content-between">
                    <span class="text-muted">商品分類</span>
                    <span class="fw-semibold"><?= htmlspecialchars($shoe['category_name']) ?></span>
                </li>
                <li class="list-group-item d-flex justify-content-between">
                    <span class="text-muted">提供尺寸</span>
                    <span class="fw-semibold"><?= htmlspecialchars(implode(' / ', $sizes)) ?></span>
                </li>
                <li class="list-group-item d-flex justify-content-between">
                    <span class="text-muted">配送方式</span>
                    <span class="fw-semibold">7-11／全家取貨、黑貓宅配</span>
                </li>
                <li class="list-group-item d-flex justify-content-between">
                    <span class="text-muted">退換貨政策</span>
                    <span class="fw-semibold">享 7 天鑑賞期（需保持未落地原包裝）</span>
                </li>
            </ul>
        </div>
    </div>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>