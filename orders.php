<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user_id'])) {
    header('Location: login.php?next=orders.php');
    exit;
}

require_once 'config/db_connect.php';

$userId = (int)$_SESSION['user_id'];
$userName = (string)($_SESSION['user_name'] ?? '會員');

// 撈取目前會員的訂單主檔
$stmtOrders = $pdo->prepare('
    SELECT
        order_id,
        total_amount,
        recipient_name,
        phone,
        shipping_method,
        shipping_address,
        payment_method,
        status,
        UNIX_TIMESTAMP(created_at) AS created_ts
    FROM orders
    WHERE user_id = :user_id
    ORDER BY created_at DESC, order_id DESC
');
$stmtOrders->execute([':user_id' => $userId]);
$orders = $stmtOrders->fetchAll();

// 一次撈取所有相關訂單明細
$detailsByOrder = [];
if (!empty($orders)) {
    $orderIds = array_map(static fn($row): int => (int)$row['order_id'], $orders);
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $stmtDetails = $pdo->prepare("
        SELECT
            d.order_id,
            d.product_id,
            d.size,
            d.quantity,
            d.unit_price,
            p.name AS product_name,
            p.main_image,
            p.status AS product_status
        FROM order_details d
        LEFT JOIN products p ON d.product_id = p.product_id
        WHERE d.order_id IN ($placeholders)
        ORDER BY d.detail_id ASC
    ");
    $stmtDetails->execute($orderIds);

    foreach ($stmtDetails->fetchAll() as $detail) {
        $detailsByOrder[(int)$detail['order_id']][] = $detail;
    }
}

$createdOrderId = (isset($_GET['created']) && ctype_digit((string)$_GET['created']))
    ? (int)$_GET['created']
    : 0;
$hasMatchingCreatedOrder = false;
foreach ($orders as $order) {
    if ((int)$order['order_id'] === $createdOrderId) {
        $hasMatchingCreatedOrder = true;
        break;
    }
}

$taipeiTz = new DateTimeZone('Asia/Taipei');

$pageTitle = '我的訂單 | Kicks & Co. 潮流鞋履';
require_once 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">我的訂單</h1>
        <p class="text-muted small mb-0"><?= htmlspecialchars($userName) ?>，共 <?= count($orders) ?> 筆訂單紀錄。</p>
    </div>
    <a href="products.php" class="btn btn-outline-dark btn-sm">繼續逛鞋款</a>
</div>

<?php if ($hasMatchingCreatedOrder): ?>
    <div class="alert alert-success">
        <strong>訂單 <?= sprintf('#%05d', $createdOrderId) ?> 建立成功！</strong>
        我們已收到您的結帳資料並完成模擬付款流程，下方可查看完整明細。
    </div>
<?php endif; ?>

<?php if (empty($orders)): ?>
    <div class="card border-0 shadow-sm text-center py-5">
        <div class="card-body">
            <h2 class="h5 fw-bold mb-2">目前還沒有任何訂單</h2>
            <p class="text-muted small mb-4">挑選喜歡的鞋款加入購物車並完成結帳後，紀錄就會顯示在這裡。</p>
            <a href="products.php" class="btn btn-dark px-4">前往全部鞋款</a>
        </div>
    </div>
<?php else: ?>
    <div class="vstack gap-4">
        <?php foreach ($orders as $order):
            $oid = (int)$order['order_id'];
            $items = $detailsByOrder[$oid] ?? [];
            $itemsSubtotal = 0;
            foreach ($items as $it) {
                $itemsSubtotal += (int)$it['unit_price'] * (int)$it['quantity'];
            }
            $shippingFee = max(0, (int)$order['total_amount'] - $itemsSubtotal);
            $orderDate = !empty($order['created_ts'])
                ? (new DateTimeImmutable('@' . (int)$order['created_ts']))->setTimezone($taipeiTz)->format('Y-m-d H:i')
                : '-';
            $statusText = (string)$order['status'];
            $badgeClass = str_contains($statusText, '已付款')
                ? 'bg-success-subtle text-success border border-success-subtle'
                : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
            $isNew = ($hasMatchingCreatedOrder && $oid === $createdOrderId);
        ?>
            <div class="card shadow-sm <?= $isNew ? 'border-success' : 'border-0' ?>">
                <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3">
                        <span class="fw-bold">訂單 <?= sprintf('#%05d', $oid) ?></span>
                        <span class="text-muted small">下單時間：<?= htmlspecialchars($orderDate) ?></span>
                    </div>
                    <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($statusText) ?></span>
                </div>

                <div class="card-body p-3 p-md-4">
                    <div class="vstack gap-3 mb-3">
                        <?php foreach ($items as $item):
                            $lineTotal = (int)$item['unit_price'] * (int)$item['quantity'];
                            $prodName = $item['product_name'] ?? '已移除商品';
                            $canLink = ($item['product_status'] === 'active');
                        ?>
                            <div class="d-flex align-items-center gap-3">
                                <div class="bg-white border rounded-3 p-1 flex-shrink-0" style="width: 68px; aspect-ratio: 4 / 3;">
                                    <?php if (!empty($item['main_image'])): ?>
                                        <img src="images/<?= htmlspecialchars($item['main_image']) ?>"
                                             alt="<?= htmlspecialchars($prodName) ?>"
                                             style="width: 100%; height: 100%; object-fit: contain;">
                                    <?php endif; ?>
                                </div>
                                <div class="flex-grow-1 min-w-0">
                                    <?php if ($canLink): ?>
                                        <a href="product_detail.php?id=<?= (int)$item['product_id'] ?>"
                                           class="fw-bold text-dark text-decoration-none d-block text-truncate">
                                            <?= htmlspecialchars($prodName) ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="fw-bold d-block text-truncate"><?= htmlspecialchars($prodName) ?></span>
                                    <?php endif; ?>
                                    <div class="small text-muted">
                                        尺寸：<?= htmlspecialchars($item['size']) ?> · 數量：<?= (int)$item['quantity'] ?> · 單價 NT$ <?= number_format((int)$item['unit_price']) ?>
                                    </div>
                                </div>
                                <div class="fw-semibold text-nowrap">
                                    NT$ <?= number_format($lineTotal) ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <hr>

                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-md-8 small text-secondary">
                            <div class="mb-1">
                                <strong class="text-dark">收件資訊：</strong>
                                <?= htmlspecialchars($order['recipient_name']) ?>（<?= htmlspecialchars($order['phone']) ?>）
                            </div>
                            <div class="mb-1">
                                <strong class="text-dark">配送方式：</strong>
                                <?= htmlspecialchars($order['shipping_method']) ?> — <?= htmlspecialchars($order['shipping_address']) ?>
                            </div>
                            <div>
                                <strong class="text-dark">付款方式：</strong>
                                <?= htmlspecialchars($order['payment_method']) ?>
                            </div>
                        </div>

                        <div class="col-12 col-md-4 text-md-end small">
                            <div class="text-muted mb-1">
                                商品小計 NT$ <?= number_format($itemsSubtotal) ?> · 運費 NT$ <?= number_format($shippingFee) ?>
                            </div>
                            <div class="h5 fw-bold text-danger mb-0">
                                總金額 NT$ <?= number_format((int)$order['total_amount']) ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>