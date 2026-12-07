<?php
// Connects to MySQL. Inside Docker the host is the service name "db", not localhost.
$conn = mysqli_connect(getenv("DB_HOST"), getenv("DB_USER"), getenv("DB_PASS"), getenv("DB_NAME"));
if (!$conn) {
    die("Database connection failed. Is the database container running?");
}
mysqli_set_charset($conn, "utf8mb4");
// The hotel runs on Philippine time (PHP dates and MySQL NOW()/timestamps)
date_default_timezone_set("Asia/Manila");
mysqli_query($conn, "SET time_zone = '+08:00'");
require_once __DIR__ . "/schema.php";
ensure_schema($conn);
