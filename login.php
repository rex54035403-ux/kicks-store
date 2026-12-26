<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$allowedNext = ['index.php', 'cart.php', 'checkout.php', 'orders.php'];
$rawNext = (string)($_POST['next'] ?? $_GET['next'] ?? 'index.php');
$next = in_array($rawNext, $allowedNext, true) ? $rawNext : 'index.php';

// 已登入就直接跳轉
if (!empty($_SESSION['user_id'])) {
    header('Location: ' . $next);
    exit;
}

require_once 'config/db_connect.php';

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = '請輸入 Email 與密碼。';
    } else {
        $stmt = $pdo->prepare('
            SELECT user_id, name, email, password_hash
            FROM users
            WHERE email = :email
            LIMIT 1
        ');
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['user_id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_email'] = $user['email'];

            header('Location: ' . $next);
            exit;
        }

        $error = 'Email 或密碼不正確，請重新輸入。';
    }
}

$pageTitle = '會員登入 | Kicks & Co. 潮流鞋履';
require_once 'includes/header.php';
?>

<div class="row justify-content-center my-4">
    <div class="col-12 col-sm-10 col-md-7 col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4 p-md-5">
                <h1 class="h4 fw-bold mb-1">會員登入</h1>
                <p class="text-muted small mb-4">歡迎回到 Kicks &amp; Co.</p>

                <?php if (isset($_GET['registered']) && $_GET['registered'] === '1'): ?>
                    <div class="alert alert-success small">註冊成功！請輸入剛剛設定的帳號與密碼登入。</div>
                <?php endif; ?>

                <?php if (isset($_GET['logout']) && $_GET['logout'] === '1'): ?>
                    <div class="alert alert-info small">您已成功登出。</div>
                <?php endif; ?>

                <?php if ($next === 'checkout.php' && $error === ''): ?>
                    <div class="alert alert-warning small">請先登入會員，再繼續完成結帳。</div>
                <?php endif; ?>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger small"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>

                <form method="POST" action="login.php" novalidate>
                    <input type="hidden" name="next" value="<?= htmlspecialchars($next) ?>">

                    <div class="mb-3">
                        <label for="email" class="form-label small fw-semibold">Email 信箱</label>
                        <input type="email" class="form-control" id="email" name="email"
                               value="<?= htmlspecialchars($email) ?>"
                               placeholder="name@example.com" required>
                    </div>

                    <div class="mb-4">
                        <label for="password" class="form-label small fw-semibold">密碼</label>
                        <input type="password" class="form-control" id="password" name="password" required>
                    </div>

                    <button type="submit" class="btn btn-dark w-100 fw-semibold">登入</button>
                </form>

                <hr class="my-4">
                <p class="text-center small text-muted mb-0">
                    還沒有帳號？<a href="register.php" class="text-dark fw-semibold text-decoration-none">免費註冊</a>
                </p>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>