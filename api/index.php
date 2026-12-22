<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "PHP BERJALAN<br>";

$host = getenv('DB_HOST');
$port = (int) (getenv('DB_PORT') ?: 4000);
$user = getenv('DB_USER');
$pass = getenv('DB_PASSWORD');
$db   = getenv('DB_NAME');

var_dump($host, $port, $user, $db);
echo "<br>";

// Matikan exception otomatis agar error koneksi bisa terbaca jelas
mysqli_report(MYSQLI_REPORT_OFF);

$conn = mysqli_init();

$ca_path = '/etc/ssl/certs/ca-certificates.crt';
if (file_exists($ca_path)) {
    mysqli_ssl_set($conn, NULL, NULL, $ca_path, NULL, NULL);
    $flags = MYSQLI_CLIENT_SSL;
} else {
    mysqli_ssl_set($conn, NULL, NULL, NULL, NULL, NULL);
    $flags = MYSQLI_CLIENT_SSL | MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT;
}

if (!mysqli_real_connect($conn, $host, $user, $pass, $db, $port, NULL, $flags)) {
    die("GAGAL KONEK DB: (" . mysqli_connect_errno() . ") " . mysqli_connect_error());
}

echo "KONEKSI TIDB BERHASIL!<br>";
