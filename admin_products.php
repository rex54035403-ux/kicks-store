<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config/db_connect.php';

// 讀取 Railway 環境變數中的後台密碼（請勿寫死在公開的程式碼裡）
$rawAdminPassword = getenv('ADMIN_PASSWORD');
$isPasswordConfigured = ($rawAdminPassword !== false && trim($rawAdminPassword) !== '');
$adminPassword = $isPasswordConfigured ? $rawAdminPassword : '';

// 初始化 CSRF Token
if (empty($_SESSION['admin_csrf']) || !is_string($_SESSION['admin_csrf'])) {
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(16));
}

$isAdmin = !empty($_SESSION['is_admin']);

$setFlash = static function (string $type, string $msg): void {
    $_SESSION['admin_flash'] = ['type' => $type, 'msg' => $msg];
};

$strLen = static function (string $value): int {
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
};

// 整理尺寸字串（去除逗號前後空白並相容全形逗號，確保 products.php 的 FIND_IN_SET 篩選正常）
$normalizeSizes = static function (string $raw): string {
    $raw = str_replace('，', ',', $raw);
    $parts = explode(',', $raw);
    $clean = [];
    foreach ($parts as $part) {
        $size = trim(preg_replace('/\s+/', ' ', $part) ?? '');
        if ($size !== '' && !in_array($size, $clean, true)) {
            $clean[] = $size;
        }
    }
    return implode(',', $clean);
};

// 掃描 images/ 資料夾內可用的鞋圖
$imagesDir = __DIR__ . '/images';
$imageFiles = [];
if (is_dir($imagesDir)) {
    $scanned = scandir($imagesDir);
    if (is_array($scanned)) {
        foreach ($scanned as $file) {
            $fullPath = $imagesDir . '/' . $file;
            if ($file !== '.' && $file !== '..' && is_file($fullPath) && preg_match('/\.(jpe?g|png|webp)$/i', $file)) {
                $imageFiles[] = $file;
            }
        }
        natcasesort($imageFiles);
        $imageFiles = array_values($imageFiles);
    }
}

// 取得分類清單
$categories = $pdo->query("SELECT category_id, name FROM categories ORDER BY category_id ASC")->fetchAll();
$categoryMap = [];
foreach ($categories as $cat) {
    $categoryMap[(int)$cat['category_id']] = $cat['name'];
}

// 處理所有 POST 動作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['admin_csrf'], $postedCsrf)) {
        $setFlash('danger', '驗證已逾期或請求無效，請重新操作。');
        header('Location: admin_products.php');
        exit;
    }

    $action = (string)($_POST['action'] ?? '');

    // 1. 後台登入
    if ($action === 'admin_login') {
        if (!$isPasswordConfigured) {
            $setFlash('danger', '尚未設定 ADMIN_PASSWORD 環境變數，請先到 Railway 的 Variables 新增。');
            header('Location: admin_products.php');
            exit;
        }

        $inputPassword = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if (hash_equals($adminPassword, $inputPassword)) {
            session_regenerate_id(true);
            $_SESSION['is_admin'] = true;
            $_SESSION['admin_csrf'] = bin2hex(random_bytes(16));
            $setFlash('success', '已成功登入商品管理後台。');
        } else {
            $setFlash('danger', '後台密碼不正確，請再試一次。');
        }
        header('Location: admin_products.php');
        exit;
    }

    // 2. 後台登出（不影響前台會員登入狀態）
    if ($action === 'admin_logout') {
        unset($_SESSION['is_admin']);
        $_SESSION['admin_csrf'] = bin2hex(random_bytes(16));
        $setFlash('info', '已登出商品管理後台。');
        header('Location: admin_products.php');
        exit;
    }

    // 以下操作皆需先通過後台登入
    if (!$isAdmin) {
        $setFlash('danger', '請先登入後台再進行操作。');
        header('Location: admin_products.php');
        exit;
    }

    // 3. 新增商品 / 修改商品
    if ($action === 'create' || $action === 'update') {
        $rawProductId = trim((string)($_POST['product_id'] ?? ''));
        $rawCatId     = trim((string)($_POST['category_id'] ?? ''));
        $name         = trim((string)($_POST['name'] ?? ''));
        $brand        = trim((string)($_POST['brand'] ?? ''));
        $rawPrice     = trim((string)($_POST['price'] ?? ''));
        $rawStock     = trim((string)($_POST['stock'] ?? ''));
        $mainImage    = trim((string)($_POST['main_image'] ?? ''));
        $sizes        = $normalizeSizes((string)($_POST['available_sizes'] ?? ''));
        $description  = trim((string)($_POST['description'] ?? ''));
        $status       = (string)($_POST['status'] ?? 'active');

        $errors = [];

        $productId = 0;
        $existingProduct = null;
        if ($action === 'update') {
            if (!ctype_digit($rawProductId) || (int)$rawProductId <= 0) {
                $errors[] = '商品編號格式錯誤。';
            } else {
                $productId = (int)$rawProductId;
                $stmtFind = $pdo->prepare("SELECT product_id, main_image FROM products WHERE product_id = :id LIMIT 1");
                $stmtFind->execute([':id' => $productId]);
                $existingProduct = $stmtFind->fetch();
                if (!$existingProduct) {
                    $errors[] = '找不到要修改的商品。';
                }
            }
        }

        $categoryId = ctype_digit($rawCatId) ? (int)$rawCatId : 0;
        if (!isset($categoryMap[$categoryId])) {
            $errors[] = '請選擇有效的商品分類。';
        }

        if ($name === '' || $strLen($name) > 150) {
            $errors[] = '請填寫商品名稱（150 字以內）。';
        }

        if ($strLen($brand) > 50) {
            $errors[] = '品牌名稱不可超過 50 個字。';
        }

        if ($rawPrice === '' || !ctype_digit($rawPrice) || (int)$rawPrice > 1000000) {
            $errors[] = '價格請填寫 0～1,000,000 的整數。';
        }

        if ($rawStock === '' || !ctype_digit($rawStock) || (int)$rawStock > 100000) {
            $errors[] = '庫存請填寫 0～100,000 的整數。';
        }

        if ($sizes === '' || $strLen($sizes) > 100) {
            $errors[] = '請填寫提供尺寸（100 字以內，例如：US 7,US 8,US 9）。';
        }

        if (!in_array($status, ['active', 'inactive'], true)) {
            $errors[] = '上下架狀態錯誤。';
        }

        $imageValid = in_array($mainImage, $imageFiles, true)
            || ($action === 'update' && $existingProduct && $mainImage === $existingProduct['main_image']);
        if ($mainImage === '' || !$imageValid) {
            $errors[] = '請選擇 images/ 資料夾內存在的圖片檔名。';
        }

        if (!empty($errors)) {
            $setFlash('danger', implode(' ', $errors));
            header('Location: admin_products.php');
            exit;
        }

        $price = (int)$rawPrice;
        $stock = (int)$rawStock;

        try {
            if ($action === 'create') {
                $stmtInsert = $pdo->prepare("
                    INSERT INTO products
                    (category_id, name, brand, price, main_image, description, available_sizes, stock, status)
                    VALUES
                    (:category_id, :name, :brand, :price, :main_image, :description, :available_sizes, :stock, :status)
                ");
                $stmtInsert->execute([
                    ':category_id'     => $categoryId,
                    ':name'            => $name,
                    ':brand'           => $brand,
                    ':price'           => $price,
                    ':main_image'      => $mainImage,
                    ':description'     => $description,
                    ':available_sizes' => $sizes,
                    ':stock'           => $stock,
                    ':status'          => $status,
                ]);
                $newId = (int)$pdo->lastInsertId();
                $setFlash('success', "已新增鞋款 #{$newId}：{$brand}「{$name}」。");
            } else {
                $stmtUpdate = $pdo->prepare("
                    UPDATE products
                    SET category_id = :category_id,
                        name = :name,
                        brand = :brand,
                        price = :price,
                        main_image = :main_image,
                        description = :description,
                        available_sizes = :available_sizes,
                        stock = :stock,
                        status = :status
                    WHERE product_id = :product_id
                ");
                $stmtUpdate->execute([
                    ':category_id'     => $categoryId,
                    ':name'            => $name,
                    ':brand'           => $brand,
                    ':price'           => $price,
                    ':main_image'      => $mainImage,
                    ':description'     => $description,
                    ':available_sizes' => $sizes,
                    ':stock'           => $stock,
                    ':status'          => $status,
                    ':product_id'      => $productId,
                ]);
                $setFlash('success', "已更新鞋款 #{$productId}：{$brand}「{$name}」。");
            }
        } catch (PDOException $e) {
            $setFlash('danger', '資料庫寫入失敗，請稍後再試。');
        }

        header('Location: admin_products.php');
        exit;
    }

    // 4. 快速切換上下架狀態
    if ($action === 'toggle_status') {
        $rawProductId = trim((string)($_POST['product_id'] ?? ''));
        if (!ctype_digit($rawProductId) || (int)$rawProductId <= 0) {
            $setFlash('danger', '商品編號格式錯誤。');
            header('Location: admin_products.php');
            exit;
        }

        $productId = (int)$rawProductId;
        $stmtFind = $pdo->prepare("SELECT name, status FROM products WHERE product_id = :id LIMIT 1");
        $stmtFind->execute([':id' => $productId]);
        $prod = $stmtFind->fetch();

        if (!$prod) {
            $setFlash('danger', '找不到該商品。');
        } else {
            $nextStatus = ($prod['status'] === 'active') ? 'inactive' : 'active';
            $stmtToggle = $pdo->prepare("UPDATE products SET status = :status WHERE product_id = :id");
            $stmtToggle->execute([':status' => $nextStatus, ':id' => $productId]);
            $label = ($nextStatus === 'active') ? '重新上架' : '下架';
            $setFlash('success', "已將「{$prod['name']}」設為{$label}。");
        }

        header('Location: admin_products.php');
        exit;
    }

    header('Location: admin_products.php');
    exit;
}

// 讀取一次性提示訊息
$flash = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

// 登入後才讀取全部商品資料
$products = [];
$activeCount = 0;
$lowStockCount = 0;

if ($isAdmin) {
    $products = $pdo->query("
        SELECT p.*, c.name AS category_name
        FROM products p
        JOIN categories c ON p.category_id = c.category_id
        ORDER BY p.product_id ASC
    ")->fetchAll();

    foreach ($products as $row) {
        if ($row['status'] === 'active') {
            $activeCount++;
        }
        if ((int)$row['stock'] <= 5) {
            $lowStockCount++;
        }
    }
}

$pageTitle = '商品管理後台 | Kicks & Co. 潮流鞋履';
require_once 'includes/header.php';
?>

<?php if ($flash): ?>
    <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> small alert-dismissible fade show" role="alert">
        <?= htmlspecialchars($flash['msg']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="關閉"></button>
    </div>
<?php endif; ?>

<?php if (!$isAdmin): ?>
    <!-- 後台登入畫面 -->
    <div class="row justify-content-center my-4">
        <div class="col-12 col-sm-10 col-md-7 col-lg-5">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4 p-md-5">
                    <h1 class="h4 fw-bold mb-1">商品管理後台</h1>
                    <p class="text-muted small mb-4">請輸入後台管理密碼以新增或修改鞋款資料。</p>

                    <?php if (!$isPasswordConfigured): ?>
                        <div class="alert alert-warning small mb-0">
                            <div class="fw-bold mb-1">尚未設定後台密碼</div>
                            請先前往 Railway → <code>kicks-store</code> 服務 → <strong>Variables</strong>，
                            新增變數 <code>ADMIN_PASSWORD</code> 並填入自訂密碼，等待重新部署後再重新整理此頁面。
                        </div>
                    <?php else: ?>
                        <form method="POST" action="admin_products.php">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['admin_csrf']) ?>">
                            <input type="hidden" name="action" value="admin_login">

                            <div class="mb-4">
                                <label for="admin_password" class="form-label small fw-semibold">管理密碼</label>
                                <input type="password" class="form-control" id="admin_password" name="password"
                                       placeholder="輸入 ADMIN_PASSWORD" required autofocus>
                            </div>

                            <button type="submit" class="btn btn-dark w-100 fw-semibold">登入後台</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php else: ?>
    <!-- 後台主畫面 -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">商品管理後台</h1>
            <p class="text-muted small mb-0">
                共 <?= count($products) ?> 雙（上架中 <?= $activeCount ?> 雙，低庫存 &le; 5 雙：<?= $lowStockCount ?> 雙）
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="products.php" class="btn btn-outline-secondary btn-sm">前往前台列表</a>
            <button type="button" class="btn btn-dark btn-sm fw-semibold"
                    data-bs-toggle="modal" data-bs-target="#addProductModal"
                    <?= empty($imageFiles) ? 'disabled' : '' ?>>
                + 新增鞋款
            </button>
            <form method="POST" action="admin_products.php" class="d-inline">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['admin_csrf']) ?>">
                <input type="hidden" name="action" value="admin_logout">
                <button type="submit" class="btn btn-outline-dark btn-sm">登出後台</button>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th class="ps-3">ID</th>
                        <th>縮圖</th>
                        <th>鞋款 / 品牌</th>
                        <th>分類</th>
                        <th class="text-end">價格</th>
                        <th class="text-center">庫存</th>
                        <th class="text-center">狀態</th>
                        <th class="text-end pe-3">操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($products)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-5">目前還沒有任何鞋款，點右上角「+ 新增鞋款」開始建立。</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($products as $p):
                            $stock = (int)$p['stock'];
                            $isActive = ($p['status'] === 'active');
                        ?>
                            <tr class="<?= $isActive ? '' : 'table-light text-muted' ?>">
                                <td class="ps-3 small text-muted">#<?= (int)$p['product_id'] ?></td>
                                <td>
                                    <div class="bg-white border rounded-2 p-1" style="width: 64px; aspect-ratio: 4 / 3;">
                                        <img src="images/<?= htmlspecialchars($p['main_image']) ?>"
                                             alt="<?= htmlspecialchars($p['name']) ?>"
                                             style="width: 100%; height: 100%; object-fit: contain;">
                                    </div>
                                </td>
                                <td>
                                    <div class="fw-bold small"><?= htmlspecialchars($p['name']) ?></div>
                                    <div class="small text-muted">
                                        <?= htmlspecialchars($p['brand'] ?? '') ?>
                                        · <code><?= htmlspecialchars($p['main_image']) ?></code>
                                    </div>
                                </td>
                                <td class="text-nowrap">
                                    <span class="badge bg-light text-secondary border"><?= htmlspecialchars($p['category_name']) ?></span>
                                </td>
                                <td class="text-end fw-semibold text-nowrap">
                                    NT$ <?= number_format((int)$p['price']) ?>
                                </td>
                                <td class="text-center text-nowrap">
                                    <?php if ($stock === 0): ?>
                                        <span class="badge bg-danger">已售完</span>
                                    <?php elseif ($stock <= 5): ?>
                                        <span class="badge bg-warning text-dark"><?= $stock ?> 雙</span>
                                    <?php else: ?>
                                        <span class="small fw-semibold"><?= $stock ?> 雙</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center text-nowrap">
                                    <?php if ($isActive): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">上架中</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-subtle text-secondary border">已下架</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-3 text-nowrap">
                                    <div class="d-inline-flex gap-1">
                                        <button type="button"
                                                class="btn btn-outline-dark btn-sm"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editProductModal"
                                                data-product-id="<?= (int)$p['product_id'] ?>"
                                                data-category-id="<?= (int)$p['category_id'] ?>"
                                                data-name="<?= htmlspecialchars($p['name'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-brand="<?= htmlspecialchars($p['brand'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-price="<?= (int)$p['price'] ?>"
                                                data-stock="<?= $stock ?>"
                                                data-image="<?= htmlspecialchars($p['main_image'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-sizes="<?= htmlspecialchars($p['available_sizes'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-description="<?= htmlspecialchars($p['description'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-status="<?= htmlspecialchars($p['status'], ENT_QUOTES, 'UTF-8') ?>">
                                            編輯
                                        </button>
                                        <form method="POST" action="admin_products.php" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['admin_csrf']) ?>">
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="product_id" value="<?= (int)$p['product_id'] ?>">
                                            <button type="submit"
                                                    class="btn btn-sm <?= $isActive ? 'btn-outline-secondary' : 'btn-outline-success' ?>">
                                                <?= $isActive ? '下架' : '上架' ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <p class="text-muted small mt-3 mb-0">
        小提醒：新鞋圖片請先放入專案的 <code>images/</code> 資料夾並 push 上 GitHub，重新整理本頁後「圖片檔名」下拉選單就會自動出現。
    </p>

    <!-- 新增鞋款 Modal -->
    <div class="modal fade" id="addProductModal" tabindex="-1" aria-labelledby="addProductModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <form method="POST" action="admin_products.php" class="modal-content">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['admin_csrf']) ?>">
                <input type="hidden" name="action" value="create">

                <div class="modal-header">
                    <h2 class="modal-title h5 fw-bold" id="addProductModalLabel">新增鞋款</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label for="add_name" class="form-label small fw-semibold">鞋款名稱</label>
                            <input type="text" class="form-control" id="add_name" name="name" maxlength="150"
                                   placeholder="例如：Dunk Low 熊貓" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label for="add_brand" class="form-label small fw-semibold">品牌</label>
                            <input type="text" class="form-control" id="add_brand" name="brand" maxlength="50"
                                   placeholder="例如：Nike">
                        </div>
                        <div class="col-6 col-md-3">
                            <label for="add_category_id" class="form-label small fw-semibold">分類</label>
                            <select class="form-select" id="add_category_id" name="category_id" required>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= (int)$cat['category_id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-6 col-md-3">
                            <label for="add_price" class="form-label small fw-semibold">價格（NT$）</label>
                            <input type="number" class="form-control" id="add_price" name="price"
                                   min="0" max="1000000" step="1" placeholder="3280" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label for="add_stock" class="form-label small fw-semibold">庫存（雙）</label>
                            <input type="number" class="form-control" id="add_stock" name="stock"
                                   min="0" max="100000" step="1" value="10" required>
                        </div>
                        <div class="col-12 col-md-3">
                            <label for="add_status" class="form-label small fw-semibold">狀態</label>
                            <select class="form-select" id="add_status" name="status">
                                <option value="active">上架中</option>
                                <option value="inactive">先下架（隱藏）</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-3">
                            <label for="add_main_image" class="form-label small fw-semibold">圖片檔名</label>
                            <select class="form-select image-select-preview" id="add_main_image" name="main_image"
                                    data-preview="add_img_preview" required>
                                <?php foreach ($imageFiles as $file): ?>
                                    <option value="<?= htmlspecialchars($file) ?>"><?= htmlspecialchars($file) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 col-md-9">
                            <label for="add_sizes" class="form-label small fw-semibold">提供尺寸（以逗號分隔）</label>
                            <input type="text" class="form-control" id="add_sizes" name="available_sizes" maxlength="100"
                                   value="US 6,US 7,US 8,US 9,US 10,US 11" required>
                            <div class="form-text">建議填寫 <code>US 6</code>～<code>US 11</code>，才會對應前台尺寸篩選選單。</div>
                        </div>
                        <div class="col-12 col-md-3 d-flex align-items-center">
                            <div class="bg-white border rounded-2 p-1 w-100 text-center" style="height: 68px;">
                                <img id="add_img_preview"
                                     src="<?= !empty($imageFiles) ? 'images/' . htmlspecialchars($imageFiles[0]) : '' ?>"
                                     alt="預覽"
                                     style="width: 100%; height: 100%; object-fit: contain;">
                            </div>
                        </div>

                        <div class="col-12">
                            <label for="add_description" class="form-label small fw-semibold">商品說明</label>
                            <textarea class="form-control" id="add_description" name="description" rows="3"
                                      placeholder="介紹鞋款材質、版型與穿搭特色"></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">取消</button>
                    <button type="submit" class="btn btn-dark fw-semibold">新增鞋款</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 編輯鞋款 Modal -->
    <div class="modal fade" id="editProductModal" tabindex="-1" aria-labelledby="editProductModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <form method="POST" action="admin_products.php" class="modal-content">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['admin_csrf']) ?>">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="product_id" id="edit_product_id" value="">

                <div class="modal-header">
                    <h2 class="modal-title h5 fw-bold" id="editProductModalLabel">編輯鞋款</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label for="edit_name" class="form-label small fw-semibold">鞋款名稱</label>
                            <input type="text" class="form-control" id="edit_name" name="name" maxlength="150" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label for="edit_brand" class="form-label small fw-semibold">品牌</label>
                            <input type="text" class="form-control" id="edit_brand" name="brand" maxlength="50">
                        </div>
                        <div class="col-6 col-md-3">
                            <label for="edit_category_id" class="form-label small fw-semibold">分類</label>
                            <select class="form-select" id="edit_category_id" name="category_id" required>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= (int)$cat['category_id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-6 col-md-3">
                            <label for="edit_price" class="form-label small fw-semibold">價格（NT$）</label>
                            <input type="number" class="form-control" id="edit_price" name="price"
                                   min="0" max="1000000" step="1" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label for="edit_stock" class="form-label small fw-semibold">庫存（雙）</label>
                            <input type="number" class="form-control" id="edit_stock" name="stock"
                                   min="0" max="100000" step="1" required>
                        </div>
                        <div class="col-12 col-md-3">
                            <label for="edit_status" class="form-label small fw-semibold">狀態</label>
                            <select class="form-select" id="edit_status" name="status">
                                <option value="active">上架中</option>
                                <option value="inactive">下架（隱藏）</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-3">
                            <label for="edit_main_image" class="form-label small fw-semibold">圖片檔名</label>
                            <select class="form-select image-select-preview" id="edit_main_image" name="main_image"
                                    data-preview="edit_img_preview" required>
                                <?php foreach ($imageFiles as $file): ?>
                                    <option value="<?= htmlspecialchars($file) ?>"><?= htmlspecialchars($file) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 col-md-9">
                            <label for="edit_sizes" class="form-label small fw-semibold">提供尺寸（以逗號分隔）</label>
                            <input type="text" class="form-control" id="edit_sizes" name="available_sizes" maxlength="100" required>
                            <div class="form-text">建議填寫 <code>US 6</code>～<code>US 11</code>，才會對應前台尺寸篩選選單。</div>
                        </div>
                        <div class="col-12 col-md-3 d-flex align-items-center">
                            <div class="bg-white border rounded-2 p-1 w-100 text-center" style="height: 68px;">
                                <img id="edit_img_preview" src="" alt="預覽"
                                     style="width: 100%; height: 100%; object-fit: contain;">
                            </div>
                        </div>

                        <div class="col-12">
                            <label for="edit_description" class="form-label small fw-semibold">商品說明</label>
                            <textarea class="form-control" id="edit_description" name="description" rows="3"></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">取消</button>
                    <button type="submit" class="btn btn-dark fw-semibold">儲存修改</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    (() => {
        function updatePreview(selectEl) {
            const targetId = selectEl.dataset.preview;
            const imgEl = targetId ? document.getElementById(targetId) : null;
            if (imgEl && selectEl.value) {
                imgEl.src = 'images/' + encodeURIComponent(selectEl.value);
            }
        }

        document.querySelectorAll('.image-select-preview').forEach((selectEl) => {
            selectEl.addEventListener('change', () => updatePreview(selectEl));
        });

        const editModal = document.getElementById('editProductModal');
        if (editModal) {
            editModal.addEventListener('show.bs.modal', (event) => {
                const btn = event.relatedTarget;
                if (!btn) return;

                document.getElementById('edit_product_id').value = btn.dataset.productId || '';
                document.getElementById('edit_category_id').value = btn.dataset.categoryId || '';
                document.getElementById('edit_name').value = btn.dataset.name || '';
                document.getElementById('edit_brand').value = btn.dataset.brand || '';
                document.getElementById('edit_price').value = btn.dataset.price || '0';
                document.getElementById('edit_stock').value = btn.dataset.stock || '0';
                document.getElementById('edit_sizes').value = btn.dataset.sizes || '';
                document.getElementById('edit_description').value = btn.dataset.description || '';
                document.getElementById('edit_status').value = btn.dataset.status || 'active';

                const imageSelect = document.getElementById('edit_main_image');
                const currentImg = btn.dataset.image || '';
                if (imageSelect && currentImg) {
                    const oldTemp = imageSelect.querySelector('option[data-temp="1"]');
                    if (oldTemp) oldTemp.remove();

                    const exists = Array.from(imageSelect.options).some((opt) => opt.value === currentImg);
                    if (!exists) {
                        const tempOpt = document.createElement('option');
                        tempOpt.value = currentImg;
                        tempOpt.textContent = currentImg + '（目前圖片）';
                        tempOpt.dataset.temp = '1';
                        imageSelect.prepend(tempOpt);
                    }
                    imageSelect.value = currentImg;
                    updatePreview(imageSelect);
                }

                const titleEl = document.getElementById('editProductModalLabel');
                if (titleEl) {
                    titleEl.textContent = '編輯鞋款 #' + (btn.dataset.productId || '');
                }
            });
        }
    })();
    </script>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>