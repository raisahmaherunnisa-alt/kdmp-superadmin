<?php
echo "PHP BERJALAN - ";
var_dump(getenv('DB_HOST'), getenv('DB_NAME'));
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
$host = getenv('DB_HOST');
$port = (int) (getenv('DB_PORT') ?: 4000);
$user = getenv('DB_USER');
$pass = getenv('DB_PASSWORD');
$db   = getenv('DB_NAME');

$conn = mysqli_init();

// Gunakan path sertifikat CA bawaan Linux di Vercel
$ca_path = '/etc/ssl/certs/ca-certificates.crt';
if (file_exists($ca_path)) {
    mysqli_ssl_set($conn, NULL, NULL, $ca_path, NULL, NULL);
    $flags = MYSQLI_CLIENT_SSL;
} else {
    mysqli_ssl_set($conn, NULL, NULL, NULL, NULL, NULL);
    $flags = MYSQLI_CLIENT_SSL | MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT;
}

if (!mysqli_real_connect($conn, $host, $user, $pass, $db, $port, NULL, $flags)) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}
