<?php
// 優先讀取 Railway 環境變數（沒設定時預設回本機）
$host     = getenv('MYSQLHOST') ?: 'localhost';
$port     = getenv('MYSQLPORT') ?: '3306';
$dbname   = getenv('MYSQLDATABASE') ?: 'kicks_store';
$username = getenv('MYSQLUSER') ?: 'root';
$password = getenv('MYSQLPASSWORD') ?: '';

// 若只有設定 MYSQL_URL，自動解析連線資訊
$mysqlUrl = getenv('MYSQL_URL');
if ($mysqlUrl && !getenv('MYSQLHOST')) {
    $parts = parse_url($mysqlUrl);
    if (is_array($parts)) {
        $host     = $parts['host'] ?? $host;
        $port     = $parts['port'] ?? $port;
        $username = $parts['user'] ?? $username;
        $password = $parts['pass'] ?? $password;
        $dbname   = ltrim($parts['path'] ?? ('/' . $dbname), '/');
    }
}

try {
    $dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("資料庫連線失敗：" . htmlspecialchars($e->getMessage()));
}