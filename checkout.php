<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 未登入先導去登入頁，登入後會自動導回這裡
if (empty($_SESSION['user_id'])) {
    header('Location: login.php?next=checkout.php');
    exit;
}

if (empty($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart_warning'] = '購物車目前是空的，請先挑選商品。';
    header('Location: cart.php');
    exit;
}

require_once 'config/db_connect.php';

$userId = (int)$_SESSION['user_id'];

$shippingOptions = [
    '7-11 取貨' => [
        'fee'              => 60,
        'label'            => '7-11 超商取貨',
        'addr_label'       => '7-11 門市名稱 / 店號',
        'addr_placeholder' => '例如：7-11 台北旗艦門市（店號 123456）',
    ],
    '全家取貨' => [
        'fee'              => 60,
        'label'            => '全家超商取貨',
        'addr_label'       => '全家門市名稱 / 店號',
        'addr_placeholder' => '例如：全家 桃園復興店',
    ],
    '黑貓宅急便' => [
        'fee'              => 100,
        'label'            => '黑貓宅急便（宅配到府）',
        'addr_label'       => '完整收件地址',
        'addr_placeholder' => '例如：台北市信義區松壽路 10 號 5 樓',
    ],
];

$paymentOptions = [
    '信用卡一次付清（模擬）',
    'LINE Pay（模擬）',
    'Apple Pay（模擬）',
    '超商代碼繳費（模擬）',
    '貨到付款',
];

$strLen = static function (string $value): int {
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
};

// 表單預設值
$errors = [];
$recipientName   = (string)($_SESSION['user_name'] ?? '');
$phone           = '';
$selectedShipping = '7-11 取貨';
$shippingAddress = '';
$selectedPayment = '信用卡一次付清（模擬）';

// 產生防重複送出 Token
if (empty($_SESSION['checkout_token']) || !is_string($_SESSION['checkout_token'])) {
    $_SESSION['checkout_token'] = bin2hex(random_bytes(16));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken  = is_string($_POST['checkout_token'] ?? null) ? $_POST['checkout_token'] : '';
    $sessionToken = $_SESSION['checkout_token'];

    $recipientName    = trim((string)($_POST['recipient_name'] ?? ''));
    $phone            = trim((string)($_POST['phone'] ?? ''));
    $selectedShipping = trim((string)($_POST['shipping_method'] ?? ''));
    $shippingAddress  = trim((string)($_POST['shipping_address'] ?? ''));
    $selectedPayment  = trim((string)($_POST['payment_method'] ?? ''));

    if (!hash_equals($sessionToken, $postedToken)) {
        $errors[] = '表單已過期或重複送出，請重新確認資料後再試一次。';
    }

    if ($recipientName === '' || $strLen($recipientName) > 50) {
        $errors[] = '請填寫收件人姓名（50 字以內）。';
    }

    if ($phone === '' || !preg_match('/^[0-9\-+\s]{8,20}$/', $phone)) {
        $errors[] = '請填寫有效的聯絡電話（例如 0912-345-678）。';
    }

    if (!array_key_exists($selectedShipping, $shippingOptions)) {
        $errors[] = '請選擇有效的配送方式。';
        $selectedShipping = '7-11 取貨';
    }

    if ($shippingAddress === '' || $strLen($shippingAddress) > 255) {
        $errors[] = '請填寫完整的取貨門市或收件地址（255 字以內）。';
    }

    if (!in_array($selectedPayment, $paymentOptions, true)) {
        $errors[] = '請選擇有效的付款方式。';
        $selectedPayment = '信用卡一次付清（模擬）';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $rawCart = $_SESSION['cart'];
            $productIds = [];
            foreach ($rawCart as $item) {
                $pid = (int)($item['product_id'] ?? 0);
                if ($pid > 0) {
                    $productIds[$pid] = $pid;
                }
            }

            if (empty($productIds)) {
                throw new RuntimeException('購物車目前沒有可結帳的商品。');
            }

            // 依 ID 排序後鎖定資料列，避免併發下超賣或死結
            $productIds = array_values($productIds);
            sort($productIds);
            $placeholders = implode(',', array_fill(0, count($productIds), '?'));
            $stmtLock = $pdo->prepare("
                SELECT product_id, name, price, available_sizes, stock, status
                FROM products
                WHERE product_id IN ($placeholders)
                FOR UPDATE
            ");
            $stmtLock->execute($productIds);

            $lockedProducts = [];
            foreach ($stmtLock->fetchAll() as $row) {
                $lockedProducts[(int)$row['product_id']] = $row;
            }

            $orderLines = [];
            $qtyByProduct = [];
            $dbSubtotal = 0;

            foreach ($rawCart as $item) {
                $pid  = (int)($item['product_id'] ?? 0);
                $size = trim((string)($item['size'] ?? ''));
                $qty  = (int)($item['qty'] ?? 0);

                if ($pid <= 0 || $qty <= 0 || !isset($lockedProducts[$pid]) || $lockedProducts[$pid]['status'] !== 'active') {
                    throw new RuntimeException('購物車內有已下架或失效的商品，請返回購物車確認後再結帳。');
                }

                $prod = $lockedProducts[$pid];
                $validSizes = array_values(array_filter(array_map('trim', explode(',', (string)$prod['available_sizes']))));
                if (!in_array($size, $validSizes, true)) {
                    throw new RuntimeException('「' . $prod['name'] . '」的所選尺寸已變更，請返回購物車重新選擇。');
                }

                $unitPrice = (int)$prod['price'];
                $orderLines[] = [
                    'product_id' => $pid,
                    'size'       => $size,
                    'quantity'   => $qty,
                    'unit_price' => $unitPrice,
                ];

                $qtyByProduct[$pid] = ($qtyByProduct[$pid] ?? 0) + $qty;
                $dbSubtotal += $unitPrice * $qty;
            }

            if (empty($orderLines)) {
                throw new RuntimeException('購物車目前沒有可結帳的商品。');
            }

            // 檢查同一商品所有尺寸合計是否超過庫存
            foreach ($qtyByProduct as $pid => $neededQty) {
                $prod = $lockedProducts[$pid];
                if ($neededQty > (int)$prod['stock']) {
                    throw new RuntimeException('「' . $prod['name'] . '」庫存不足（目前僅剩 ' . (int)$prod['stock'] . ' 雙），請返回購物車調整數量。');
                }
            }

            $shippingFee = (int)$shippingOptions[$selectedShipping]['fee'];
            $totalAmount = $dbSubtotal + $shippingFee;
            $orderStatus = ($selectedPayment === '貨到付款') ? '待出貨（貨到付款）' : '已付款（模擬）';

            // 寫入訂單主檔
            $stmtOrder = $pdo->prepare('
                INSERT INTO orders
                (user_id, total_amount, recipient_name, phone, shipping_method, shipping_address, payment_method, status)
                VALUES
                (:user_id, :total_amount, :recipient_name, :phone, :shipping_method, :shipping_address, :payment_method, :status)
            ');
            $stmtOrder->execute([
                ':user_id'          => $userId,
                ':total_amount'     => $totalAmount,
                ':recipient_name'   => $recipientName,
                ':phone'            => $phone,
                ':shipping_method'  => $selectedShipping,
                ':shipping_address' => $shippingAddress,
                ':payment_method'   => $selectedPayment,
                ':status'           => $orderStatus,
            ]);
            $orderId = (int)$pdo->lastInsertId();

            // 寫入訂單明細
            $stmtDetail = $pdo->prepare('
                INSERT INTO order_details (order_id, product_id, size, quantity, unit_price)
                VALUES (:order_id, :product_id, :size, :quantity, :unit_price)
            ');
            foreach ($orderLines as $line) {
                $stmtDetail->execute([
                    ':order_id'   => $orderId,
                    ':product_id' => $line['product_id'],
                    ':size'       => $line['size'],
                    ':quantity'   => $line['quantity'],
                    ':unit_price' => $line['unit_price'],
                ]);
            }

            // 扣除商品庫存
            $stmtStock = $pdo->prepare('
                UPDATE products
                SET stock = stock - :qty
                WHERE product_id = :product_id AND stock >= :qty_check
            ');
            foreach ($qtyByProduct as $pid => $neededQty) {
                $stmtStock->execute([
                    ':qty'        => $neededQty,
                    ':product_id' => $pid,
                    ':qty_check'  => $neededQty,
                ]);
                if ($stmtStock->rowCount() !== 1) {
                    throw new RuntimeException('商品庫存異動中，請返回購物車確認後再試。');
                }
            }

            $pdo->commit();

            // 清空購物車與結帳 Token
            $_SESSION['cart'] = [];
            unset($_SESSION['checkout_token']);

            header('Location: orders.php?created=' . $orderId);
            exit;
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $e->getMessage();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = '訂單建立失敗，請稍後再試。';
        }
    }
}

// 讀取最新購物車商品資訊用於右側摘要
$rawCart = $_SESSION['cart'];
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
        SELECT product_id, name, price, main_image, stock, status
        FROM products
        WHERE product_id IN ($placeholders)
    ");
    $stmt->execute(array_values($productIds));
    foreach ($stmt->fetchAll() as $row) {
        $productsById[(int)$row['product_id']] = $row;
    }
}

$cartItems = [];
$productQtyTotals = [];
$subtotal = 0;
$totalQty = 0;

foreach ($rawCart as $cartKey => $item) {
    $pid  = (int)($item['product_id'] ?? 0);
    $size = (string)($item['size'] ?? '');
    $qty  = max(0, (int)($item['qty'] ?? 0));

    if ($pid <= 0 || $qty <= 0 || !isset($productsById[$pid]) || $productsById[$pid]['status'] !== 'active') {
        unset($_SESSION['cart'][$cartKey]);
        continue;
    }

    $product = $productsById[$pid];
    $unitPrice = (int)$product['price'];
    $lineTotal = $unitPrice * $qty;

    $cartItems[] = [
        'name'       => $product['name'],
        'main_image' => $product['main_image'],
        'size'       => $size,
        'qty'        => $qty,
        'line_total' => $lineTotal,
    ];

    $productQtyTotals[$pid] = ($productQtyTotals[$pid] ?? 0) + $qty;
    $subtotal += $lineTotal;
    $totalQty += $qty;
}

if (empty($cartItems)) {
    $_SESSION['cart_warning'] = '購物車內商品已失效或清空，請重新選購。';
    header('Location: cart.php');
    exit;
}

foreach ($productQtyTotals as $pid => $neededQty) {
    if ($neededQty > (int)$productsById[$pid]['stock']) {
        $_SESSION['cart_warning'] = '部分商品庫存不足，請先在購物車調整數量。';
        header('Location: cart.php');
        exit;
    }
}

$shippingFee = (int)$shippingOptions[$selectedShipping]['fee'];
$estimatedTotal = $subtotal + $shippingFee;
$currentAddrMeta = $shippingOptions[$selectedShipping];

$pageTitle = '結帳 | Kicks & Co. 潮流鞋履';
require_once 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">填寫結帳資料</h1>
        <p class="text-muted small mb-0">此為期末專案模擬結帳流程，不會實際扣款。</p>
    </div>
    <a href="cart.php" class="btn btn-outline-dark btn-sm">返回購物車</a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger small">
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $error): ?>
                <li><?= htmlspecialchars($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="POST" action="checkout.php" id="checkout-form">
    <input type="hidden" name="checkout_token" value="<?= htmlspecialchars($_SESSION['checkout_token']) ?>">

    <div class="row g-4 align-items-start">
        <!-- 左側結帳表單 -->
        <div class="col-12 col-lg-7">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold mb-3">1. 收件人資訊</h2>
                    <div class="row g-3">
                        <div class="col-12 col-sm-6">
                            <label for="recipient_name" class="form-label small fw-semibold">收件人姓名</label>
                            <input type="text" class="form-control" id="recipient_name" name="recipient_name"
                                   maxlength="50" value="<?= htmlspecialchars($recipientName) ?>"
                                   placeholder="請輸入真實姓名" required>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="phone" class="form-label small fw-semibold">聯絡電話</label>
                            <input type="tel" class="form-control" id="phone" name="phone"
                                   maxlength="20" value="<?= htmlspecialchars($phone) ?>"
                                   placeholder="例如：0912-345-678" required>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold mb-3">2. 配送方式</h2>
                    <div class="list-group mb-3">
                        <?php foreach ($shippingOptions as $value => $opt): ?>
                            <label class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2 py-3">
                                <span class="d-flex align-items-center gap-2">
                                    <input class="form-check-input mt-0 shipping-radio" type="radio"
                                           name="shipping_method"
                                           value="<?= htmlspecialchars($value) ?>"
                                           data-fee="<?= (int)$opt['fee'] ?>"
                                           data-addr-label="<?= htmlspecialchars($opt['addr_label']) ?>"
                                           data-addr-placeholder="<?= htmlspecialchars($opt['addr_placeholder']) ?>"
                                           <?= $selectedShipping === $value ? 'checked' : '' ?> required>
                                    <span class="fw-semibold"><?= htmlspecialchars($opt['label']) ?></span>
                                </span>
                                <span class="text-muted small fw-semibold">NT$ <?= (int)$opt['fee'] ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div>
                        <label for="shipping_address" class="form-label small fw-semibold" id="addr-label">
                            <?= htmlspecialchars($currentAddrMeta['addr_label']) ?>
                        </label>
                        <input type="text" class="form-control" id="shipping_address" name="shipping_address"
                               maxlength="255" value="<?= htmlspecialchars($shippingAddress) ?>"
                               placeholder="<?= htmlspecialchars($currentAddrMeta['addr_placeholder']) ?>" required>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold mb-1">3. 付款方式</h2>
                    <p class="text-muted small mb-3">選擇後直接點擊「確認下單」即會模擬完成付款程序，無須輸入卡號。</p>
                    <div class="list-group">
                        <?php foreach ($paymentOptions as $payMethod): ?>
                            <label class="list-group-item list-group-item-action d-flex align-items-center gap-2 py-3">
                                <input class="form-check-input mt-0" type="radio"
                                       name="payment_method"
                                       value="<?= htmlspecialchars($payMethod) ?>"
                                       <?= $selectedPayment === $payMethod ? 'checked' : '' ?> required>
                                <span class="fw-semibold"><?= htmlspecialchars($payMethod) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- 右側訂單摘要 -->
        <div class="col-12 col-lg-5">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold mb-3">訂單明細（<?= $totalQty ?> 雙）</h2>

                    <div class="vstack gap-3 mb-3">
                        <?php foreach ($cartItems as $item): ?>
                            <div class="d-flex align-items-center gap-3">
                                <div class="bg-white border rounded-3 p-1 flex-shrink-0" style="width: 68px; aspect-ratio: 4 / 3;">
                                    <img src="images/<?= htmlspecialchars($item['main_image']) ?>"
                                         alt="<?= htmlspecialchars($item['name']) ?>"
                                         style="width: 100%; height: 100%; object-fit: contain;">
                                </div>
                                <div class="flex-grow-1 min-w-0">
                                    <div class="small fw-bold text-truncate"><?= htmlspecialchars($item['name']) ?></div>
                                    <div class="small text-muted">尺寸：<?= htmlspecialchars($item['size']) ?> &times; <?= $item['qty'] ?></div>
                                </div>
                                <div class="small fw-semibold text-nowrap">
                                    NT$ <?= number_format($item['line_total']) ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <hr>

                    <div class="d-flex justify-content-between small mb-2">
                        <span class="text-muted">商品小計</span>
                        <span class="fw-semibold">NT$ <?= number_format($subtotal) ?></span>
                    </div>
                    <div class="d-flex justify-content-between small mb-3">
                        <span class="text-muted">運費</span>
                        <span class="fw-semibold" id="summary-shipping">NT$ <?= number_format($shippingFee) ?></span>
                    </div>

                    <hr>

                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <span class="fw-bold">應付總金額</span>
                        <span class="h4 fw-bold text-danger mb-0" id="summary-total" data-subtotal="<?= $subtotal ?>">
                            NT$ <?= number_format($estimatedTotal) ?>
                        </span>
                    </div>

                    <button type="submit" class="btn btn-dark btn-lg w-100 fw-semibold" id="submit-order-btn">
                        確認下單（模擬付款）
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
(() => {
    const radios = document.querySelectorAll('.shipping-radio');
    const addrLabel = document.getElementById('addr-label');
    const addrInput = document.getElementById('shipping_address');
    const shippingEl = document.getElementById('summary-shipping');
    const totalEl = document.getElementById('summary-total');
    const form = document.getElementById('checkout-form');
    const submitBtn = document.getElementById('submit-order-btn');

    const subtotal = Number(totalEl?.dataset.subtotal || 0);

    function updateShippingUI(radio) {
        if (!radio) return;
        const fee = Number(radio.dataset.fee || 0);
        if (addrLabel && radio.dataset.addrLabel) {
            addrLabel.textContent = radio.dataset.addrLabel;
        }
        if (addrInput && radio.dataset.addrPlaceholder) {
            addrInput.placeholder = radio.dataset.addrPlaceholder;
        }
        if (shippingEl) {
            shippingEl.textContent = 'NT$ ' + fee.toLocaleString('en-US');
        }
        if (totalEl) {
            totalEl.textContent = 'NT$ ' + (subtotal + fee).toLocaleString('en-US');
        }
    }

    radios.forEach((radio) => {
        radio.addEventListener('change', () => updateShippingUI(radio));
    });

    if (form && submitBtn) {
        form.addEventListener('submit', () => {
            submitBtn.disabled = true;
            submitBtn.textContent = '訂單建立中...';
        });
    }
})();
</script>

<?php require_once 'includes/footer.php'; ?>