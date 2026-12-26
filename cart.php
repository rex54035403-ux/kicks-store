<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config/db_connect.php';

// 讀取並清除一次性提示訊息
$flashSuccess = $_SESSION['cart_success'] ?? '';
$flashWarning = $_SESSION['cart_warning'] ?? '';
$flashError   = $_SESSION['cart_error'] ?? '';
unset($_SESSION['cart_success'], $_SESSION['cart_warning'], $_SESSION['cart_error']);

$rawCart = (!empty($_SESSION['cart']) && is_array($_SESSION['cart'])) ? $_SESSION['cart'] : [];
$productIds = [];

foreach ($rawCart as $item) {
    $pid = (int)($item['product_id'] ?? 0);
    if ($pid > 0) {
        $productIds[$pid] = $pid;
    }
}

$productsById = [];
if (!empty($productIds)) {
    $placeholders = implode(',', array_fill(0, count($productIds), '?'));
    $stmt = $pdo->prepare("
        SELECT product_id, name, brand, price, main_image, stock, status
        FROM products
        WHERE product_id IN ($placeholders)
    ");
    $stmt->execute(array_values($productIds));
    foreach ($stmt->fetchAll() as $row) {
        $productsById[(int)$row['product_id']] = $row;
    }
}

$cartItems = [];
$removedCount = 0;
$productQtyTotals = [];
$subtotal = 0;
$totalQty = 0;

foreach ($rawCart as $cartKey => $item) {
    $pid = (int)($item['product_id'] ?? 0);
    $size = (string)($item['size'] ?? '');
    $qty = max(0, (int)($item['qty'] ?? 0));

    if ($pid <= 0 || $qty <= 0 || !isset($productsById[$pid]) || $productsById[$pid]['status'] !== 'active') {
        unset($_SESSION['cart'][$cartKey]);
        $removedCount++;
        continue;
    }

    $product = $productsById[$pid];
    $unitPrice = (int)$product['price'];
    $lineTotal = $unitPrice * $qty;

    $cartItems[] = [
        'cart_key'   => $cartKey,
        'product_id' => $pid,
        'name'       => $product['name'],
        'brand'      => $product['brand'] ?? '',
        'main_image' => $product['main_image'],
        'size'       => $size,
        'qty'        => $qty,
        'unit_price' => $unitPrice,
        'line_total' => $lineTotal,
        'stock'      => (int)$product['stock'],
    ];

    $productQtyTotals[$pid] = ($productQtyTotals[$pid] ?? 0) + $qty;
    $subtotal += $lineTotal;
    $totalQty += $qty;
}

if ($removedCount > 0 && $flashWarning === '') {
    $flashWarning = '部分已下架或失效的商品已自動從購物車移除。';
}

// 檢查是否有任一商品合計數量超過最新庫存
$hasStockIssue = false;
foreach ($cartItems as &$ci) {
    $ci['over_stock'] = ($ci['stock'] <= 0 || $productQtyTotals[$ci['product_id']] > $ci['stock']);
    if ($ci['over_stock']) {
        $hasStockIssue = true;
    }
}
unset($ci);

$pageTitle = '購物車 | Kicks & Co. 潮流鞋履';
require_once 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">購物車</h1>
        <p class="text-muted small mb-0">目前共有 <?= $totalQty ?> 雙商品</p>
    </div>
    <a href="products.php" class="btn btn-outline-dark btn-sm">繼續逛鞋款</a>
</div>

<?php if ($flashSuccess !== ''): ?>
    <div class="alert alert-success small"><?= htmlspecialchars($flashSuccess) ?></div>
<?php endif; ?>
<?php if ($flashWarning !== ''): ?>
    <div class="alert alert-warning small"><?= htmlspecialchars($flashWarning) ?></div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
    <div class="alert alert-danger small"><?= htmlspecialchars($flashError) ?></div>
<?php endif; ?>

<?php if (empty($cartItems)): ?>
    <div class="card border-0 shadow-sm text-center py-5">
        <div class="card-body">
            <h2 class="h5 fw-bold mb-2">你的購物車目前是空的</h2>
            <p class="text-muted small mb-4">去逛逛精選鞋款，挑一雙喜歡的加入吧。</p>
            <a href="products.php" class="btn btn-dark px-4">前往全部鞋款</a>
        </div>
    </div>
<?php else: ?>
    <div class="row g-4 align-items-start">
        <!-- 左側商品清單 -->
        <div class="col-12 col-lg-8">
            <div class="card border-0 shadow-sm">
                <div class="list-group list-group-flush">
                    <?php foreach ($cartItems as $item): ?>
                        <div class="list-group-item p-3 p-md-4">
                            <div class="row g-3 align-items-center">
                                <!-- 商品縮圖 -->
                                <div class="col-4 col-sm-3 col-md-2">
                                    <a href="product_detail.php?id=<?= $item['product_id'] ?>" class="d-block bg-white border rounded-3 p-2" style="aspect-ratio: 4 / 3;">
                                        <img src="images/<?= htmlspecialchars($item['main_image']) ?>"
                                             alt="<?= htmlspecialchars($item['name']) ?>"
                                             style="width: 100%; height: 100%; object-fit: contain;">
                                    </a>
                                </div>

                                <!-- 商品資訊 -->
                                <div class="col-8 col-sm-9 col-md-5">
                                    <a href="product_detail.php?id=<?= $item['product_id'] ?>"
                                       class="fw-bold text-dark text-decoration-none d-block mb-1">
                                        <?= htmlspecialchars($item['name']) ?>
                                    </a>
                                    <div class="small text-muted mb-1">
                                        <?= htmlspecialchars($item['brand']) ?>
                                    </div>
                                    <div class="d-flex flex-wrap align-items-center gap-2 small">
                                        <span class="badge bg-light text-dark border">尺寸：<?= htmlspecialchars($item['size']) ?></span>
                                        <span class="text-muted">單價 NT$ <?= number_format($item['unit_price']) ?></span>
                                    </div>
                                    <?php if ($item['over_stock']): ?>
                                        <div class="text-danger small fw-semibold mt-1">
                                            庫存不足（目前總庫存 <?= $item['stock'] ?> 雙），請調整數量或移除。
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <!-- 數量調整 -->
                                <div class="col-7 col-md-3">
                                    <form action="cart_action.php" method="POST" class="d-flex align-items-center gap-2">
                                        <input type="hidden" name="action" value="update">
                                        <input type="hidden" name="cart_key" value="<?= htmlspecialchars($item['cart_key']) ?>">
                                        <input type="number" name="qty" class="form-control form-control-sm text-center"
                                               style="max-width: 72px;"
                                               min="1" max="<?= max(1, $item['stock']) ?>"
                                               value="<?= $item['qty'] ?>" aria-label="數量" required>
                                        <button type="submit" class="btn btn-outline-dark btn-sm text-nowrap">更新</button>
                                    </form>
                                </div>

                                <!-- 小計與移除 -->
                                <div class="col-5 col-md-2 text-end">
                                    <div class="fw-bold text-danger mb-2">
                                        NT$ <?= number_format($item['line_total']) ?>
                                    </div>
                                    <form action="cart_action.php" method="POST">
                                        <input type="hidden" name="action" value="remove">
                                        <input type="hidden" name="cart_key" value="<?= htmlspecialchars($item['cart_key']) ?>">
                                        <button type="submit" class="btn btn-link btn-sm text-muted text-decoration-none p-0">移除</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="d-flex justify-content-end mt-3">
                <form action="cart_action.php" method="POST" onsubmit="return confirm('確定要清空整個購物車嗎？');">
                    <input type="hidden" name="action" value="clear">
                    <button type="submit" class="btn btn-outline-danger btn-sm">清空購物車</button>
                </form>
            </div>
        </div>

        <!-- 右側金額摘要 -->
        <div class="col-12 col-lg-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold mb-3">訂單摘要</h2>

                    <div class="d-flex justify-content-between small mb-2">
                        <span class="text-muted">商品數量</span>
                        <span class="fw-semibold"><?= $totalQty ?> 雙</span>
                    </div>
                    <div class="d-flex justify-content-between small mb-2">
                        <span class="text-muted">商品小計</span>
                        <span class="fw-semibold">NT$ <?= number_format($subtotal) ?></span>
                    </div>
                    <div class="d-flex justify-content-between small mb-3">
                        <span class="text-muted">運費</span>
                        <span class="text-muted">結帳時依配送方式計算</span>
                    </div>

                    <hr>

                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <span class="fw-bold">預估金額</span>
                        <span class="h4 fw-bold text-danger mb-0">NT$ <?= number_format($subtotal) ?></span>
                    </div>

                    <?php if ($hasStockIssue): ?>
                        <button type="button" class="btn btn-secondary w-100 fw-semibold" disabled>
                            請先調整超額庫存商品
                        </button>
                    <?php elseif (!empty($_SESSION['user_id'])): ?>
                        <a href="checkout.php" class="btn btn-dark btn-lg w-100 fw-semibold">前往結帳</a>
                    <?php else: ?>
                        <a href="login.php?next=cart.php" class="btn btn-dark btn-lg w-100 fw-semibold">登入後前往結帳</a>
                        <p class="text-muted small text-center mt-2 mb-0">登入後購物車商品會完整保留。</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>