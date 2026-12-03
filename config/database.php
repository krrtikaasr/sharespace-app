
<?php

// ==========================================
// KONFIGURASI DATABASE SHARESPACE
// ==========================================

$host    = "localhost";
$user    = "root";
$pass    = "pejuangDatabase1!"; // Sesuaikan dengan password MySQL/Laragon/XAMPP kalian (biasanya "" atau "password")
$db_name = "sharespace_db";

// ==========================================
// KONEKSI MYSQLI
// ==========================================

$conn = mysqli_connect($host, $user, $pass, $db_name);

if (!$conn) {
    die("Koneksi MySQLi gagal: " . mysqli_connect_error());
}

mysqli_set_charset($conn, "utf8mb4");

// ==========================================
// KONEKSI PDO
// ==========================================

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$db_name;charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    // Alias agar kompatibel dengan kode yang menggunakan $db
    $db = $pdo;

} catch (PDOException $e) {
    die("Koneksi PDO gagal: " . $e->getMessage());
}
