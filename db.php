
<?php
$host = getenv("DB_HOST") ?: "pg-29ec383d-grumpyspacep-d551.i.aivencloud.com";
$dbname = getenv("DB_NAME") ?: "defaultdb";
$username = getenv("DB_USER") ?: "avnadmin";
$password = getenv("DB_PASSWORD") ?: "";

$port = getenv("DB_PORT") ?: "21750";

try {
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ];

    $dsn = "pgsql:host=$host;port=$port;dbname=$dbname;sslmode=require";

    $pdo = new PDO($dsn, $username, $password, $options);

} catch (PDOException $e) {
    error_log($e->getMessage());
    exit("Database connection failed.");
}
