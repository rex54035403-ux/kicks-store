<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 已登入就直接回首頁
if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

require_once 'config/db_connect.php';

$errors = [];
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string)($_POST['name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $passwordConfirm = (string)($_POST['password_confirm'] ?? '');

    $nameLen = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);

    if ($name === '') {
        $errors[] = '請輸入姓名或暱稱。';
    } elseif ($nameLen > 50) {
        $errors[] = '姓名長度不可超過 50 個字。';
    }

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        $errors[] = '請輸入有效的 Email 信箱。';
    }

    if (strlen($password) < 6) {
        $errors[] = '密碼長度至少需要 6 個字元。';
    } elseif ($password !== $passwordConfirm) {
        $errors[] = '兩次輸入的密碼不一致。';
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare('SELECT user_id FROM users WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $email]);

        if ($stmt->fetch()) {
            $errors[] = '此 Email 已經註冊過，請直接登入。';
        } else {
            try {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $insert = $pdo->prepare('
                    INSERT INTO users (name, email, password_hash)
                    VALUES (:name, :email, :password_hash)
                ');
                $insert->execute([
                    ':name'          => $name,
                    ':email'         => $email,
                    ':password_hash' => $passwordHash,
                ]);

                header('Location: login.php?registered=1');
                exit;
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $errors[] = '此 Email 已經註冊過，請直接登入。';
                } else {
                    $errors[] = '註冊失敗，請稍後再試。';
                }
            }
        }
    }
}

$pageTitle = '會員註冊 | Kicks & Co. 潮流鞋履';
require_once 'includes/header.php';
?>

<div class="row justify-content-center my-4">
    <div class="col-12 col-sm-10 col-md-7 col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4 p-md-5">
                <h1 class="h4 fw-bold mb-1">建立會員帳號</h1>
                <p class="text-muted small mb-4">註冊後即可快速結帳並查詢歷史訂單。</p>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger small">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $error): ?>
                                <li><?= htmlspecialchars($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="register.php" novalidate>
                    <div class="mb-3">
                        <label for="name" class="form-label small fw-semibold">姓名 / 暱稱</label>
                        <input type="text" class="form-control" id="name" name="name"
                               maxlength="50" value="<?= htmlspecialchars($name) ?>"
                               placeholder="例如：王小明" required>
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label small fw-semibold">Email 信箱</label>
                        <input type="email" class="form-control" id="email" name="email"
                               maxlength="100" value="<?= htmlspecialchars($email) ?>"
                               placeholder="name@example.com" required>
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label small fw-semibold">密碼（至少 6 碼）</label>
                        <input type="password" class="form-control" id="password" name="password"
                               minlength="6" required>
                    </div>

                    <div class="mb-4">
                        <label for="password_confirm" class="form-label small fw-semibold">確認密碼</label>
                        <input type="password" class="form-control" id="password_confirm" name="password_confirm"
                               minlength="6" required>
                    </div>

                    <button type="submit" class="btn btn-dark w-100 fw-semibold">立即註冊</button>
                </form>

                <hr class="my-4">
                <p class="text-center small text-muted mb-0">
                    已經有帳號了？<a href="login.php" class="text-dark fw-semibold text-decoration-none">前往登入</a>
                </p>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>