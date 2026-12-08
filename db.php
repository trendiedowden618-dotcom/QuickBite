
<?php
$host = getenv("DB_HOST") ?: "localhost";
$dbname = getenv("DB_NAME") ?: "quickbite_db";
$username = getenv("DB_USER") ?: "root";
$password = getenv("DB_PASSWORD") ?: "";

try {
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ];

    // Enable SSL when connecting to the hosted Aiven database.
    if ($host !== "localhost") {
        $options[PDO::MYSQL_ATTR_SSL_CA] = __DIR__ . "/ca.pem";
    }

    $pdo = new PDO(
        "mysql:host=$host;port=" . (getenv("DB_PORT") ?: "3306") . ";dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        $options
    );

} catch (PDOException $e) {
    error_log($e->getMessage());
    exit("Database connection failed.");
}
?>
