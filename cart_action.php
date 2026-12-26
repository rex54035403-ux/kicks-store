<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: cart.php');
    exit;
}

require_once 'config/db_connect.php';

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$action = (string)($_POST['action'] ?? '');

/**
 * 計算購物車內同一商品（排除指定 key）已佔用的總數量
 */
function getOtherSizesQty(array $cart, int $productId, string $excludeKey): int
{
    $total = 0;
    foreach ($cart as $key => $item) {
        if ($key !== $excludeKey && (int)($item['product_id'] ?? 0) === $productId) {
            $total += max(0, (int)($item['qty'] ?? 0));
        }
    }
    return $total;
}

switch ($action) {
    case 'add':
        $rawProductId = $_POST['product_id'] ?? '';
        $rawSize = $_POST['size'] ?? '';
        $rawQty = $_POST['qty'] ?? '';

        if (!is_string($rawProductId) || !ctype_digit($rawProductId) || (int)$rawProductId <= 0) {
            $_SESSION['cart_error'] = '商品參數錯誤，請重新操作。';
            header('Location: products.php');
            exit;
        }

        $productId = (int)$rawProductId;
        $size = is_string($rawSize) ? trim($rawSize) : '';
        $qty = (is_string($rawQty) && ctype_digit($rawQty)) ? (int)$rawQty : 0;

        if ($qty <= 0) {
            $_SESSION['cart_error'] = '加入數量必須為正整數。';
            header('Location: cart.php');
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT product_id, name, available_sizes, stock
            FROM products
            WHERE product_id = :id AND status = 'active'
            LIMIT 1
        ");
        $stmt->execute([':id' => $productId]);
        $product = $stmt->fetch();

        if (!$product) {
            $_SESSION['cart_error'] = '找不到此商品，可能已下架。';
            header('Location: products.php');
            exit;
        }

        $stock = (int)$product['stock'];
        if ($stock <= 0) {
            $_SESSION['cart_error'] = '「' . $product['name'] . '」目前已售完。';
            header('Location: cart.php');
            exit;
        }

        $validSizes = array_values(array_filter(array_map('trim', explode(',', (string)$product['available_sizes']))));
        if (!in_array($size, $validSizes, true)) {
            $_SESSION['cart_error'] = '請選擇有效的鞋子尺寸。';
            header('Location: cart.php');
            exit;
        }

        $cartKey = $productId . '|' . $size;
        $existingQty = isset($_SESSION['cart'][$cartKey]) ? max(0, (int)($_SESSION['cart'][$cartKey]['qty'] ?? 0)) : 0;
        $otherSizesQty = getOtherSizesQty($_SESSION['cart'], $productId, $cartKey);
        $maxForThisKey = max(0, $stock - $otherSizesQty);

        if ($maxForThisKey <= 0) {
            $_SESSION['cart_warning'] = '「' . $product['name'] . '」所有尺寸合計已達目前庫存上限（' . $stock . ' 雙）。';
            header('Location: cart.php');
            exit;
        }

        $newQty = $existingQty + $qty;
        if ($newQty > $maxForThisKey) {
            $_SESSION['cart'][$cartKey] = [
                'product_id' => $productId,
                'size'       => $size,
                'qty'        => $maxForThisKey,
            ];
            $_SESSION['cart_warning'] = '「' . $product['name'] . '」已達目前庫存上限（總庫存 ' . $stock . ' 雙），已自動調整為最大可購數量。';
            header('Location: cart.php');
            exit;
        }

        $_SESSION['cart'][$cartKey] = [
            'product_id' => $productId,
            'size'       => $size,
            'qty'        => $newQty,
        ];

        header('Location: product_detail.php?id=' . $productId . '&added=1');
        exit;

    case 'update':
        $cartKey = is_string($_POST['cart_key'] ?? null) ? $_POST['cart_key'] : '';
        $qty = filter_input(INPUT_POST, 'qty', FILTER_VALIDATE_INT);

        if ($cartKey === '' || !isset($_SESSION['cart'][$cartKey])) {
            $_SESSION['cart_error'] = '購物車內找不到該筆商品。';
            header('Location: cart.php');
            exit;
        }

        if ($qty === false || $qty === null) {
            $_SESSION['cart_error'] = '請輸入有效的數量。';
            header('Location: cart.php');
            exit;
        }

        if ($qty <= 0) {
            unset($_SESSION['cart'][$cartKey]);
            $_SESSION['cart_success'] = '已移除該筆商品。';
            header('Location: cart.php');
            exit;
        }

        $productId = (int)($_SESSION['cart'][$cartKey]['product_id'] ?? 0);
        $stmt = $pdo->prepare("
            SELECT name, stock
            FROM products
            WHERE product_id = :id AND status = 'active'
            LIMIT 1
        ");
        $stmt->execute([':id' => $productId]);
        $product = $stmt->fetch();

        if (!$product || (int)$product['stock'] <= 0) {
            unset($_SESSION['cart'][$cartKey]);
            $_SESSION['cart_warning'] = '該商品已下架或售完，已自動從購物車移除。';
            header('Location: cart.php');
            exit;
        }

        $stock = (int)$product['stock'];
        $otherSizesQty = getOtherSizesQty($_SESSION['cart'], $productId, $cartKey);
        $maxForThisKey = max(0, $stock - $otherSizesQty);

        if ($maxForThisKey <= 0) {
            unset($_SESSION['cart'][$cartKey]);
            $_SESSION['cart_warning'] = '「' . $product['name'] . '」其他尺寸已佔滿庫存上限，已自動移除此項目。';
        } elseif ($qty > $maxForThisKey) {
            $_SESSION['cart'][$cartKey]['qty'] = $maxForThisKey;
            $_SESSION['cart_warning'] = '「' . $product['name'] . '」超過目前庫存上限（總庫存 ' . $stock . ' 雙），已自動調整為 ' . $maxForThisKey . ' 雙。';
        } else {
            $_SESSION['cart'][$cartKey]['qty'] = $qty;
            $_SESSION['cart_success'] = '已更新商品數量。';
        }

        header('Location: cart.php');
        exit;

    case 'remove':
        $cartKey = is_string($_POST['cart_key'] ?? null) ? $_POST['cart_key'] : '';
        if ($cartKey !== '' && isset($_SESSION['cart'][$cartKey])) {
            unset($_SESSION['cart'][$cartKey]);
            $_SESSION['cart_success'] = '已從購物車移除商品。';
        }
        header('Location: cart.php');
        exit;

    case 'clear':
        $_SESSION['cart'] = [];
        $_SESSION['cart_success'] = '已清空購物車。';
        header('Location: cart.php');
        exit;

    default:
        header('Location: cart.php');
        exit;
}