<?php
require_once __DIR__ . '/includes/auth.php';
wajib_login();

if (!function_exists('e')) {
    function e($teks) {
        return htmlspecialchars((string) $teks, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('current_user_id')) {
    function current_user_id() {
        return (int) ($_SESSION['user']['id'] ?? $_SESSION['user_id'] ?? 0);
    }
}

function tgl_panjang($timestamp) {
    $bulan = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
    ];
    return date('j', $timestamp) . ' ' . $bulan[(int) date('n', $timestamp)] . ' ' . date('Y', $timestamp);
}

function nama_hari($timestamp) {
    $hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    return $hari[(int) date('w', $timestamp)];
}

function buat_inisial($nama) {
    $kata = preg_split('/\s+/', trim((string) $nama));
    if (count($kata) > 1) {
        return strtoupper(substr($kata[0], 0, 1) . substr(end($kata), 0, 1));
    }
    return strtoupper(substr($kata[0] ?? 'U', 0, 2));
}

function resolve_foto_barang($rawFoto) {
    $rawFoto = trim((string) $rawFoto);
    if ($rawFoto !== '' && preg_match('#^https?://#i', $rawFoto)) {
        return $rawFoto;
    }
    if ($rawFoto !== '' && file_exists(__DIR__ . '/' . ltrim($rawFoto, '/'))) {
        return ltrim($rawFoto, '/');
    }
    if ($rawFoto !== '' && file_exists(__DIR__ . '/uploads/' . basename($rawFoto))) {
        return 'uploads/' . basename($rawFoto);
    }
    if ($rawFoto !== '' && file_exists(__DIR__ . '/assets/uploads/' . basename($rawFoto))) {
        return 'assets/uploads/' . basename($rawFoto);
    }
    return 'assets/roti-gandum.png';
}

$userId   = current_user_id();
$username = $_SESSION['user']['nama'] ?? $_SESSION['nama'] ?? 'Pengguna';
$initials = buat_inisial($username);

$itemId        = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$tampil_sukses = isset($_GET['berhasil']) && $_GET['berhasil'] === '1';

// Tentukan halaman kembali (beranda.php jika berasal dari beranda, selain itu jelajahi.php)
$referer     = (string) ($_SERVER['HTTP_REFERER'] ?? '');
$kembaliUrl  = (strpos($referer, 'beranda.php') !== false) ? 'beranda.php' : 'jelajahi.php';
$kembaliText = ($kembaliUrl === 'beranda.php') ? 'Kembali ke Beranda' : 'Kembali ke Jelajahi';

/* ---------- Pilihan tanggal (7 hari ke depan) & waktu ---------- */
$opsi_tanggal = [];
for ($i = 0; $i < 7; $i++) {
    $ts = strtotime("+$i day");
    if ($i === 0) {
        $label = 'Hari ini, ' . tgl_panjang($ts);
    } elseif ($i === 1) {
        $label = 'Besok, ' . tgl_panjang($ts);
    } else {
        $label = nama_hari($ts) . ', ' . tgl_panjang($ts);
    }
    $opsi_tanggal[date('Y-m-d', $ts)] = $label;
}

$opsi_waktu = ['09.00–12.00', '13.00–16.00', '16.00–18.00', '18.00–20.00'];

/* ---------- Helper cek tabel & kolom database ---------- */
$tableExists = function ($table) use (&$db, &$conn) {
    if (isset($db) && $db instanceof PDO) {
        $stmt = $db->prepare("SHOW TABLES LIKE :tbl");
        $stmt->execute([':tbl' => $table]);
        return (bool) $stmt->fetchColumn();
    }
    if (isset($conn) && $conn instanceof mysqli) {
        $esc = mysqli_real_escape_string($conn, $table);
        $res = mysqli_query($conn, "SHOW TABLES LIKE '{$esc}'");
        $ok  = $res && mysqli_num_rows($res) > 0;
        if ($res) mysqli_free_result($res);
        return $ok;
    }
    return false;
};

$getColumnsInfo = function ($table) use (&$db, &$conn) {
    $info = [];
    if (isset($db) && $db instanceof PDO) {
        $stmt = $db->query("SHOW COLUMNS FROM `{$table}`");
        if ($stmt) {
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $info[$r['Field']] = $r;
            }
        }
    } elseif (isset($conn) && $conn instanceof mysqli) {
        $res = mysqli_query($conn, "SHOW COLUMNS FROM `{$table}`");
        if ($res) {
            while ($r = mysqli_fetch_assoc($res)) {
                $info[$r['Field']] = $r;
            }
            mysqli_free_result($res);
        }
    }
    return $info;
};

/* ---------- Ambil data pemohon (user login) & data barang ---------- */
$pemohon = [
    'nama'  => $username,
    'no_hp' => (string) ($_SESSION['user']['no_hp'] ?? $_SESSION['user']['telepon'] ?? ''),
];

$barang      = null;
$sudahAjukan = false;
$dbError     = null;

try {
    // 1. Ambil profil pemohon terbaru dari tabel users
    if ($userId > 0 && $tableExists('users')) {
        $userCols = array_keys($getColumnsInfo('users'));
        $hpCol    = in_array('no_hp', $userCols, true) ? 'no_hp' : (in_array('telepon', $userCols, true) ? 'telepon' : null);
        $selUser  = $hpCol ? "nama, {$hpCol} AS hp" : "nama";

        if (isset($db) && $db instanceof PDO) {
            $stU = $db->prepare("SELECT {$selUser} FROM users WHERE id = :id LIMIT 1");
            $stU->execute([':id' => $userId]);
            if ($rowU = $stU->fetch(PDO::FETCH_ASSOC)) {
                $pemohon['nama'] = $rowU['nama'] ?: $pemohon['nama'];
                if ($hpCol && !empty($rowU['hp'])) {
                    $pemohon['no_hp'] = (string) $rowU['hp'];
                }
            }
        } elseif (isset($conn) && $conn instanceof mysqli) {
            $stU = mysqli_prepare($conn, "SELECT {$selUser} FROM users WHERE id = ? LIMIT 1");
            mysqli_stmt_bind_param($stU, "i", $userId);
            mysqli_stmt_execute($stU);
            $resU = mysqli_stmt_get_result($stU);
            if ($rowU = mysqli_fetch_assoc($resU)) {
                $pemohon['nama'] = $rowU['nama'] ?: $pemohon['nama'];
                if ($hpCol && !empty($rowU['hp'])) {
                    $pemohon['no_hp'] = (string) $rowU['hp'];
                }
            }
            mysqli_stmt_close($stU);
        }
    }

    // 2. Ambil detail barang dari tabel items (atau fallback donations)
    if ($itemId > 0) {
        $targetItemTable = $tableExists('items') ? 'items' : ($tableExists('donations') ? 'donations' : null);

        if ($targetItemTable !== null) {
            $sqlBarang = "
                SELECT b.id, b.user_id, b.nama_barang, b.kategori, b.jumlah, b.lokasi,
                       b.kondisi, b.deskripsi, b.foto, b.status, u.nama AS nama_pemberi
                FROM `{$targetItemTable}` b
                LEFT JOIN users u ON u.id = b.user_id
                WHERE b.id = :id
                LIMIT 1
            ";

            if (isset($db) && $db instanceof PDO) {
                $stB = $db->prepare($sqlBarang);
                $stB->execute([':id' => $itemId]);
                $barang = $stB->fetch(PDO::FETCH_ASSOC) ?: null;
            } elseif (isset($conn) && $conn instanceof mysqli) {
                $sqlMysqli = str_replace(':id', '?', $sqlBarang);
                $stB = mysqli_prepare($conn, $sqlMysqli);
                mysqli_stmt_bind_param($stB, "i", $itemId);
                mysqli_stmt_execute($stB);
                $resB = mysqli_stmt_get_result($stB);
                $barang = mysqli_fetch_assoc($resB) ?: null;
                mysqli_stmt_close($stB);
            }
        }

        // 3. Cek apakah user sudah pernah mengajukan permintaan untuk barang ini
        if ($barang && $userId > 0) {
            if ($tableExists('permintaan')) {
                $pCols  = array_keys($getColumnsInfo('permintaan'));
                $fkItem = in_array('id_barang', $pCols, true) ? 'id_barang' : (in_array('id_item', $pCols, true) ? 'id_item' : null);
                $fkUser = in_array('id_penerima', $pCols, true) ? 'id_penerima' : (in_array('user_id', $pCols, true) ? 'user_id' : null);

                if ($fkItem && $fkUser) {
                    if (isset($db) && $db instanceof PDO) {
                        $stCek = $db->prepare("SELECT COUNT(*) FROM permintaan WHERE `{$fkItem}` = :bid AND `{$fkUser}` = :uid");
                        $stCek->execute([':bid' => $itemId, ':uid' => $userId]);
                        $sudahAjukan = ((int) $stCek->fetchColumn()) > 0;
                    } elseif (isset($conn) && $conn instanceof mysqli) {
                        $stCek = mysqli_prepare($conn, "SELECT COUNT(*) AS n FROM permintaan WHERE `{$fkItem}` = ? AND `{$fkUser}` = ?");
                        mysqli_stmt_bind_param($stCek, "ii", $itemId, $userId);
                        mysqli_stmt_execute($stCek);
                        $resCek = mysqli_stmt_get_result($stCek);
                        $rowCek = mysqli_fetch_assoc($resCek);
                        $sudahAjukan = ((int) ($rowCek['n'] ?? 0)) > 0;
                        mysqli_stmt_close($stCek);
                    }
                }
            } elseif ($tableExists('requests')) {
                if (isset($db) && $db instanceof PDO) {
                    $stCek = $db->prepare("SELECT COUNT(*) FROM requests WHERE donation_id = :bid AND requester_id = :uid");
                    $stCek->execute([':bid' => $itemId, ':uid' => $userId]);
                    $sudahAjukan = ((int) $stCek->fetchColumn()) > 0;
                } elseif (isset($conn) && $conn instanceof mysqli) {
                    $stCek = mysqli_prepare($conn, "SELECT COUNT(*) AS n FROM requests WHERE donation_id = ? AND requester_id = ?");
                    mysqli_stmt_bind_param($stCek, "ii", $itemId, $userId);
                    mysqli_stmt_execute($stCek);
                    $resCek = mysqli_stmt_get_result($stCek);
                    $rowCek = mysqli_fetch_assoc($resCek);
                    $sudahAjukan = ((int) ($rowCek['n'] ?? 0)) > 0;
                    mysqli_stmt_close($stCek);
                }
            }
        }
    }
} catch (Throwable $ex) {
    $dbError = $ex->getMessage();
}

$isOwner = $barang && ((int) ($barang['user_id'] ?? 0) === $userId);

/* ---------- Proses Form Submit ke Database ---------- */
$errors = [];
$input  = [
    'nama'    => $pemohon['nama'],
    'no_hp'   => $pemohon['no_hp'],
    'tanggal' => array_key_first($opsi_tanggal),
    'waktu'   => $opsi_waktu[1],
    'pesan'   => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajukan'])) {
    $input['nama']    = trim((string) ($_POST['nama'] ?? ''));
    $input['no_hp']   = trim((string) ($_POST['no_hp'] ?? ''));
    $input['tanggal'] = (string) ($_POST['tanggal'] ?? '');
    $input['waktu']   = (string) ($_POST['waktu'] ?? '');
    $input['pesan']   = trim((string) ($_POST['pesan'] ?? ''));

    if (!$barang) {
        $errors[] = 'Data barang tidak ditemukan.';
    } elseif ($isOwner) {
        $errors[] = 'Kamu tidak dapat mengajukan permintaan pada barang milikmu sendiri.';
    } elseif ($sudahAjukan) {
        $errors[] = 'Kamu sudah mengajukan permintaan untuk barang ini sebelumnya.';
    }

    if ($input['nama'] === '') {
        $errors[] = 'Nama lengkap wajib diisi.';
    }
    if (!preg_match('/^\+?[0-9\s\-]{9,20}$/', $input['no_hp'])) {
        $errors[] = 'Nomor WhatsApp tidak valid (minimal 9 digit angka).';
    }
    if (!isset($opsi_tanggal[$input['tanggal']])) {
        $errors[] = 'Tanggal pengambilan tidak valid.';
    }
    if (!in_array($input['waktu'], $opsi_waktu, true)) {
        $errors[] = 'Pilih waktu pengambilan.';
    }
    if (empty($_POST['setuju'])) {
        $errors[] = 'Kamu perlu menyetujui pernyataan kehadiran.';
    }

    if (empty($errors)) {
        try {
            $labelJadwal    = $opsi_tanggal[$input['tanggal']] . ' (' . $input['waktu'] . ')';
            $catatanLengkap = "Jadwal ambil: {$labelJadwal} | WA: {$input['no_hp']}";
            if ($input['pesan'] !== '') {
                $catatanLengkap .= " | Pesan: {$input['pesan']}";
            }

            // Buat tabel permintaan otomatis jika belum ada sama sekali
            if (!$tableExists('permintaan') && !$tableExists('requests')) {
                $ddl = "
                    CREATE TABLE IF NOT EXISTS permintaan (
                        id_permintaan INT AUTO_INCREMENT PRIMARY KEY,
                        id_barang INT NOT NULL,
                        id_penerima INT NOT NULL,
                        status_verifikasi ENUM('Pending','Disetujui','Ditolak') NOT NULL DEFAULT 'Pending',
                        tanggal_pengajuan DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        catatan TEXT NULL
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                ";
                if (isset($db) && $db instanceof PDO) {
                    $db->exec($ddl);
                } elseif (isset($conn) && $conn instanceof mysqli) {
                    mysqli_query($conn, $ddl);
                }
            }

            // Simpan ke tabel permintaan (utama) atau requests (cadangan)
            if ($tableExists('permintaan')) {
                $pInfo  = $getColumnsInfo('permintaan');
                $pCols  = array_keys($pInfo);
                $fkItem = in_array('id_barang', $pCols, true) ? 'id_barang' : 'id_item';
                $fkUser = in_array('id_penerima', $pCols, true) ? 'id_penerima' : 'user_id';
                $stCol  = in_array('status_verifikasi', $pCols, true) ? 'status_verifikasi' : 'status';
                $dtCol  = in_array('tanggal_pengajuan', $pCols, true) ? 'tanggal_pengajuan' : 'created_at';
                $msgCol = in_array('catatan', $pCols, true) ? 'catatan' : (in_array('pesan', $pCols, true) ? 'pesan' : null);

                // Tentukan nilai status awal yang valid sesuai tipe ENUM / Default di database
                $statusAwal = 'Pending';
                $colMeta    = $pInfo[$stCol] ?? [];
                if (!empty($colMeta['Default'])) {
                    $statusAwal = $colMeta['Default'];
                } elseif (!empty($colMeta['Type']) && preg_match("/^enum\((.*)\)$/i", $colMeta['Type'], $m)) {
                    $enumOpts = array_map(function ($v) {
                        return trim($v, " '\"");
                    }, explode(',', $m[1]));
                    if (in_array('Pending', $enumOpts, true)) {
                        $statusAwal = 'Pending';
                    } elseif (in_array('Menunggu', $enumOpts, true)) {
                        $statusAwal = 'Menunggu';
                    } elseif (!empty($enumOpts[0])) {
                        $statusAwal = $enumOpts[0];
                    }
                }

                $insCols   = [$fkItem, $fkUser, $stCol, $dtCol];
                $insVals   = [$itemId, $userId, $statusAwal];
                $insTypes  = 'iis';
                $placeHold = ['?', '?', '?', 'NOW()'];

                if ($msgCol !== null) {
                    $insCols[]   = $msgCol;
                    $insVals[]   = $catatanLengkap;
                    $insTypes   .= 's';
                    $placeHold[] = '?';
                }
                if (in_array('no_hp', $pCols, true)) {
                    $insCols[]   = 'no_hp';
                    $insVals[]   = $input['no_hp'];
                    $insTypes   .= 's';
                    $placeHold[] = '?';
                }
                if (in_array('tanggal_pengambilan', $pCols, true)) {
                    $insCols[]   = 'tanggal_pengambilan';
                    $insVals[]   = $input['tanggal'];
                    $insTypes   .= 's';
                    $placeHold[] = '?';
                }
                if (in_array('waktu_pengambilan', $pCols, true)) {
                    $insCols[]   = 'waktu_pengambilan';
                    $insVals[]   = $input['waktu'];
                    $insTypes   .= 's';
                    $placeHold[] = '?';
                }

                $sqlIns = "INSERT INTO permintaan (`" . implode('`, `', $insCols) . "`) VALUES (" . implode(', ', $placeHold) . ")";

                if (isset($db) && $db instanceof PDO) {
                    $stIns = $db->prepare($sqlIns);
                    $stIns->execute($insVals);
                } elseif (isset($conn) && $conn instanceof mysqli) {
                    $stIns = mysqli_prepare($conn, $sqlIns);
                    mysqli_stmt_bind_param($stIns, $insTypes, ...$insVals);
                    mysqli_stmt_execute($stIns);
                    mysqli_stmt_close($stIns);
                }
            } elseif ($tableExists('requests')) {
                $sqlReq = "INSERT INTO requests (donation_id, requester_id, pesan, status, created_at) VALUES (?, ?, ?, 'menunggu', NOW())";
                if (isset($db) && $db instanceof PDO) {
                    $stIns = $db->prepare($sqlReq);
                    $stIns->execute([$itemId, $userId, $catatanLengkap]);
                } elseif (isset($conn) && $conn instanceof mysqli) {
                    $stIns = mysqli_prepare($conn, $sqlReq);
                    mysqli_stmt_bind_param($stIns, "iis", $itemId, $userId, $catatanLengkap);
                    mysqli_stmt_execute($stIns);
                    mysqli_stmt_close($stIns);
                }
            }

            // Simpan nomor WhatsApp ke profil users jika belum terisi
            if ($tableExists('users')) {
                $userCols = array_keys($getColumnsInfo('users'));
                $hpCol    = in_array('no_hp', $userCols, true) ? 'no_hp' : (in_array('telepon', $userCols, true) ? 'telepon' : null);
                if ($hpCol !== null && $input['no_hp'] !== '') {
                    $sqlUpdHp = "UPDATE users SET `{$hpCol}` = ? WHERE id = ? AND (`{$hpCol}` IS NULL OR `{$hpCol}` = '')";
                    if (isset($db) && $db instanceof PDO) {
                        $db->prepare($sqlUpdHp)->execute([$input['no_hp'], $userId]);
                    } elseif (isset($conn) && $conn instanceof mysqli) {
                        $stHp = mysqli_prepare($conn, $sqlUpdHp);
                        mysqli_stmt_bind_param($stHp, "si", $input['no_hp'], $userId);
                        mysqli_stmt_execute($stHp);
                        mysqli_stmt_close($stHp);
                    }
                    $_SESSION['user'][$hpCol] = $input['no_hp'];
                }
            }

            // Kirim notifikasi ke pemberi barang jika tabel notifications tersedia
            if ($tableExists('notifications') && !empty($barang['user_id'])) {
                $ownerId    = (int) $barang['user_id'];
                $judulNotif = 'Permintaan baru untuk ' . $barang['nama_barang'];
                $deskNotif  = $input['nama'] . ' mengajukan pengambilan pada ' . $labelJadwal;
                $sqlNotif   = "INSERT INTO notifications (user_id, judul, deskripsi, link, dibaca, created_at) VALUES (?, ?, ?, 'status-donasi.php?tab=donasi', 0, NOW())";

                if (isset($db) && $db instanceof PDO) {
                    $db->prepare($sqlNotif)->execute([$ownerId, $judulNotif, $deskNotif]);
                } elseif (isset($conn) && $conn instanceof mysqli) {
                    $stN = mysqli_prepare($conn, $sqlNotif);
                    mysqli_stmt_bind_param($stN, "iss", $ownerId, $judulNotif, $deskNotif);
                    mysqli_stmt_execute($stN);
                    mysqli_stmt_close($stN);
                }
            }

            header("Location: ajukan-permintaan.php?id=" . $itemId . "&berhasil=1");
            exit;
        } catch (Throwable $ex) {
            $errors[] = 'Gagal menyimpan permintaan ke database: ' . $ex->getMessage();
        }
    }
}

$fotoBarang  = $barang ? resolve_foto_barang($barang['foto'] ?? '') : 'assets/roti-gandum.png';
$namaPemberi = trim((string) ($barang['nama_pemberi'] ?? ''));
if ($namaPemberi === '') {
    $namaPemberi = 'Pengguna ShareSpace';
}
$inisialPemberi = buat_inisial($namaPemberi);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajukan Permintaan - ShareSpace</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f8fafc;
        }
    </style>
</head>
<body class="min-h-screen text-slate-800">

    <!-- Top Navigation Bar (Desktop & Mobile) -->
    <header class="sticky top-0 z-30 bg-white border-b border-slate-200/80">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
            <div class="flex items-center gap-3 min-w-0">
                <a href="<?= e($kembaliUrl) ?>" class="md:hidden w-9 h-9 rounded-xl border border-slate-200 bg-white flex items-center justify-center text-slate-700 hover:bg-slate-50 shrink-0" aria-label="Kembali">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5m7 7-7-7 7-7"/>
                    </svg>
                </a>

                <a href="beranda.php" class="flex items-center gap-2.5 shrink-0">
                    <div class="w-9 h-9 rounded-xl bg-[#2554E8] flex items-center justify-center shadow-xs">
                        <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">
                            <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z" transform="translate(3.5, -1) scale(0.65)" />
                            <path d="M2 14.5l3.5 3.5" />
                            <path d="M4.5 17l3.5-3.5a2 2 0 0 1 2.8 0l1.2 1.2a2 2 0 0 0 2.8 0l3.7-3.7a1.8 1.8 0 0 1 2.5 2.5l-5.3 5.3a4 4 0 0 1-2.8 1.2H7.5" />
                            <path d="M9.5 15.5h3" />
                        </svg>
                    </div>
                    <span class="text-[19px] font-bold text-slate-900 tracking-tight">ShareSpace</span>
                </a>
            </div>

            <nav class="hidden md:flex items-center gap-1" aria-label="Navigasi utama">
                <a href="beranda.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Beranda</a>
                <a href="jelajahi.php" class="px-3.5 py-2 rounded-xl text-sm font-semibold bg-[#EEF2FF] text-[#2554E8]">Jelajahi</a>
                <a href="bagikan.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Bagikan</a>
                <a href="status-donasi.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Aktivitas</a>
                <a href="profil.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Profil</a>
            </nav>

            <div class="flex items-center gap-2.5 shrink-0">
                <a href="status-donasi.php" class="relative w-10 h-10 rounded-full border border-slate-200 bg-white flex items-center justify-center text-slate-700 hover:bg-slate-50 transition-colors" aria-label="Notifikasi">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                    </svg>
                    <span class="absolute top-2 right-2.5 w-2 h-2 rounded-full bg-[#2554E8] ring-2 ring-white"></span>
                </a>

                <a href="profil.php" class="w-10 h-10 rounded-full bg-[#EEF2FF] text-[#2554E8] text-xs font-bold flex items-center justify-center hover:bg-blue-100 transition-colors">
                    <?= e($initials) ?>
                </a>

                <a href="keluar.php" class="hidden sm:inline-flex px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-rose-600 hover:bg-rose-50 transition-colors">
                    Keluar
                </a>
            </div>
        </div>
    </header>

<?php if ($tampil_sukses): ?>
    <!-- ================= LAYAR SUKSES (RESPONSIVE) ================= -->
    <main class="max-w-lg mx-auto px-4 sm:px-6 py-16 sm:py-24">
        <div class="bg-white rounded-3xl border border-slate-200/80 shadow-2xs p-8 sm:p-10 text-center">
            <div class="w-20 h-20 rounded-full bg-[#2554E8] mx-auto flex items-center justify-center shadow-sm">
                <svg class="w-10 h-10 text-white" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                </svg>
            </div>
            <h1 class="mt-6 text-xl sm:text-2xl font-bold text-slate-900">Permintaan Berhasil Diajukan!</h1>
            <p class="mt-2 text-xs sm:text-sm text-slate-500 leading-relaxed">
                Pengajuanmu telah tersimpan dan diteruskan ke pemberi barang. Pantau status konfirmasinya di halaman Aktivitas.
            </p>
            <div class="mt-7 flex flex-col sm:flex-row items-center justify-center gap-3">
                <a href="status-donasi.php?tab=permintaan" class="w-full sm:w-auto px-5 py-3 rounded-xl bg-[#2554E8] text-white text-xs sm:text-sm font-semibold hover:bg-blue-700 transition-colors">
                    Lihat Permintaan Saya
                </a>
                <a href="jelajahi.php" class="w-full sm:w-auto px-5 py-3 rounded-xl border border-slate-200 text-slate-700 text-xs sm:text-sm font-semibold hover:bg-slate-50 transition-colors">
                    Jelajahi Barang Lain
                </a>
            </div>
        </div>
    </main>

<?php else: ?>
    <!-- ================= FORM AJUKAN PERMINTAAN (DESKTOP & MOBILE) ================= -->
    <main class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 pb-36 md:pb-14">

        <!-- Tombol Kembali Desktop -->
        <div class="mb-5 flex items-center justify-between gap-4">
            <a href="<?= e($kembaliUrl) ?>" class="inline-flex items-center gap-2 text-xs sm:text-sm font-semibold text-slate-600 hover:text-[#2554E8] transition-colors">
                <span class="w-8 h-8 rounded-full bg-white border border-slate-200 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5m7 7-7-7 7-7"/>
                    </svg>
                </span>
                <?= e($kembaliText) ?>
            </a>
        </div>

        <div class="mb-6">
            <h1 class="text-2xl sm:text-[28px] font-bold text-slate-900 tracking-tight">Ajukan Permintaan Barang</h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">Lengkapi data kontak dan jadwal pengambilan langsung dengan pemberi barang.</p>
        </div>

        <?php if ($dbError !== null): ?>
            <div class="mb-5 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">
                Info database: <?= e($dbError) ?>
            </div>
        <?php endif; ?>

        <?php if (!$barang): ?>
            <div class="bg-white rounded-3xl border border-slate-200 p-10 text-center">
                <p class="text-base font-bold text-slate-800">Barang tidak ditemukan.</p>
                <p class="text-xs text-slate-500 mt-1">Barang yang kamu pilih mungkin sudah tidak tersedia.</p>
                <a href="jelajahi.php" class="inline-block mt-5 px-5 py-2.5 rounded-xl bg-[#2554E8] text-white text-xs font-semibold hover:bg-blue-700 transition-colors">
                    Kembali ke Jelajahi
                </a>
            </div>
        <?php else: ?>
            <form method="POST" id="formPermintaan" class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

                <!-- KOLOM KIRI (DESKTOP): RINGKASAN BARANG -->
                <aside class="lg:col-span-5 lg:sticky lg:top-24 space-y-4">
                    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-2xs overflow-hidden">
                        <div class="aspect-[16/10] lg:aspect-[4/3] bg-slate-100 overflow-hidden">
                            <img src="<?= e($fotoBarang) ?>" alt="<?= e($barang['nama_barang']) ?>" class="w-full h-full object-cover">
                        </div>

                        <div class="p-5">
                            <div class="flex items-center justify-between gap-2 mb-2.5">
                                <span class="text-xs font-semibold text-[#2554E8] bg-[#EEF2FF] px-3 py-1 rounded-full">
                                    Gratis · <?= max(1, (int) ($barang['jumlah'] ?? 1)) ?> unit
                                </span>
                                <span class="text-xs font-medium text-slate-500">
                                    <?= e($barang['kategori'] ?: 'Lainnya') ?>
                                </span>
                            </div>

                            <h2 class="text-lg font-bold text-slate-900 leading-snug">
                                <?= e($barang['nama_barang']) ?>
                            </h2>
                            <p class="text-xs text-slate-500 mt-1">
                                Kondisi: <span class="font-medium text-slate-700"><?= e($barang['kondisi'] ?: 'Baik') ?></span>
                            </p>

                            <?php if (!empty($barang['deskripsi'])): ?>
                                <p class="text-xs text-slate-600 mt-2.5 leading-relaxed">
                                    <?= e($barang['deskripsi']) ?>
                                </p>
                            <?php endif; ?>

                            <!-- Info Pemberi -->
                            <div class="mt-4 pt-4 border-t border-slate-100 flex items-center justify-between gap-3">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span class="w-9 h-9 rounded-full bg-amber-100 text-amber-700 text-xs font-bold flex items-center justify-center shrink-0">
                                        <?= e($inisialPemberi) ?>
                                    </span>
                                    <div class="min-w-0">
                                        <p class="text-[11px] text-slate-400">Pemberi barang</p>
                                        <p class="text-xs font-semibold text-slate-800 truncate"><?= e($namaPemberi) ?></p>
                                    </div>
                                </div>
                                <span class="inline-flex items-center gap-1 text-[11px] font-medium text-emerald-600 bg-emerald-50 px-2.5 py-1 rounded-full shrink-0">
                                    Terverifikasi
                                </span>
                            </div>

                            <!-- Lokasi Pengambilan -->
                            <div class="mt-4 rounded-2xl bg-slate-50 border border-slate-100 p-3.5 flex items-start gap-2.5">
                                <svg class="w-4 h-4 text-[#2554E8] mt-0.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 22s7-7 7-12a7 7 0 00-14 0c0 5 7 12 7 12z"/>
                                    <circle cx="12" cy="10" r="2.5"/>
                                </svg>
                                <div>
                                    <p class="text-xs font-semibold text-slate-800"><?= e($barang['lokasi'] ?: 'Denpasar') ?></p>
                                    <p class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">
                                        Alamat lengkap tersedia setelah permintaan disetujui. Ambil langsung tanpa ongkir.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Banner Info -->
                    <div class="bg-[#EEF2FF] border border-blue-100 rounded-2xl px-4 py-3.5 flex items-start gap-3">
                        <svg class="w-4 h-4 text-[#2554E8] mt-0.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <rect x="3" y="8" width="18" height="4" rx="1"/>
                            <path d="M12 8v13M19 12v7a2 2 0 01-2 2H7a2 2 0 01-2-2v-7M7.5 8a2.5 2.5 0 010-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 010 5"/>
                        </svg>
                        <div>
                            <p class="text-xs font-semibold text-[#2554E8]">Berbagi, bukan berbelanja.</p>
                            <p class="text-[11px] text-blue-700/80 mt-0.5">Barang ini 100% gratis. Tidak ada biaya atau pembayaran apa pun.</p>
                        </div>
                    </div>
                </aside>

                <!-- KOLOM KANAN (DESKTOP): FORM PENGAJUAN -->
                <div class="lg:col-span-7 bg-white rounded-3xl border border-slate-200/80 shadow-2xs p-5 sm:p-7 space-y-6">

                    <?php if (!empty($errors)): ?>
                        <div class="rounded-2xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs text-rose-700 space-y-1">
                            <?php foreach ($errors as $err): ?>
                                <p>• <?= e($err) ?></p>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($isOwner): ?>
                        <div class="rounded-2xl bg-amber-50 border border-amber-200 p-4 text-xs text-amber-800">
                            <p class="font-semibold">Ini adalah barang yang kamu bagikan sendiri.</p>
                            <p class="mt-1">Kamu dapat memantau siapa saja yang meminta barang ini di halaman Aktivitas.</p>
                            <a href="status-donasi.php?tab=donasi" class="inline-block mt-3 px-4 py-2 rounded-xl bg-amber-600 text-white font-semibold hover:bg-amber-700 transition-colors">
                                Kelola Donasi Saya
                            </a>
                        </div>
                    <?php elseif ($sudahAjukan): ?>
                        <div class="rounded-2xl bg-blue-50 border border-blue-200 p-4 text-xs text-blue-800">
                            <p class="font-semibold">Kamu sudah mengajukan permintaan untuk barang ini.</p>
                            <p class="mt-1">Silakan tunggu konfirmasi dari pemberi barang atau cek status terbarunya di halaman Aktivitas.</p>
                            <a href="status-donasi.php?tab=permintaan" class="inline-block mt-3 px-4 py-2 rounded-xl bg-[#2554E8] text-white font-semibold hover:bg-blue-700 transition-colors">
                                Lihat Status Permintaan
                            </a>
                        </div>
                    <?php else: ?>
                        <!-- Informasi Pemohon -->
                        <section>
                            <div class="flex items-center justify-between mb-3.5">
                                <h2 class="text-base font-bold text-slate-900">Informasi Pemohon</h2>
                                <span class="text-[11px] font-medium text-slate-400">Otomatis dari profilmu</span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Nama lengkap</label>
                                    <input
                                        type="text"
                                        name="nama"
                                        value="<?= e($input['nama']) ?>"
                                        required
                                        placeholder="Masukkan nama lengkap"
                                        class="w-full bg-white border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs sm:text-sm text-slate-800 focus:outline-none focus:border-[#2554E8] transition-colors"
                                    >
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Nomor WhatsApp</label>
                                    <input
                                        type="tel"
                                        name="no_hp"
                                        value="<?= e($input['no_hp']) ?>"
                                        required
                                        placeholder="Contoh: 081234567890"
                                        class="w-full bg-white border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs sm:text-sm text-slate-800 focus:outline-none focus:border-[#2554E8] transition-colors"
                                    >
                                </div>
                            </div>
                            <p class="text-[11px] text-slate-400 mt-2">
                                Nomor WhatsApp hanya dibagikan ke pemberi setelah permintaan disetujui.
                            </p>
                        </section>

                        <hr class="border-slate-100">

                        <!-- Rencana Pengambilan -->
                        <section class="space-y-4">
                            <h2 class="text-base font-bold text-slate-900">Rencana Pengambilan</h2>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Tanggal pengambilan</label>
                                <div class="relative">
                                    <svg class="w-4 h-4 text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <rect x="3" y="4" width="18" height="18" rx="2"/>
                                        <path d="M16 2v4M8 2v4M3 10h18"/>
                                    </svg>
                                    <select name="tanggal" class="w-full appearance-none bg-white border border-slate-200 rounded-xl pl-10 pr-10 py-2.5 text-xs sm:text-sm text-slate-800 focus:outline-none focus:border-[#2554E8] transition-colors">
                                        <?php foreach ($opsi_tanggal as $nilai => $label): ?>
                                            <option value="<?= e($nilai) ?>" <?= $input['tanggal'] === $nilai ? 'selected' : '' ?>>
                                                <?= e($label) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <svg class="w-4 h-4 text-slate-400 absolute right-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/>
                                    </svg>
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Pilih rentang waktu</label>
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                                    <?php foreach ($opsi_waktu as $w): ?>
                                        <label class="cursor-pointer">
                                            <input type="radio" name="waktu" value="<?= e($w) ?>" class="peer sr-only" <?= $input['waktu'] === $w ? 'checked' : '' ?>>
                                            <span class="block text-center text-xs py-2.5 px-2 rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 peer-checked:border-[#2554E8] peer-checked:bg-[#EEF2FF] peer-checked:text-[#2554E8] peer-checked:font-semibold transition-all">
                                                <?= e($w) ?>
                                            </span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Pesan untuk pemberi (opsional)</label>
                                <textarea
                                    name="pesan"
                                    rows="3"
                                    maxlength="300"
                                    placeholder="Sampaikan alasan singkat kebutuhanmu atau konfirmasi waktu kedatangan..."
                                    class="w-full bg-white border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs sm:text-sm text-slate-800 focus:outline-none focus:border-[#2554E8] transition-colors"
                                ><?= e($input['pesan']) ?></textarea>
                            </div>

                            <label class="flex items-start gap-2.5 pt-1 cursor-pointer select-none">
                                <input
                                    type="checkbox"
                                    name="setuju"
                                    value="1"
                                    required
                                    class="mt-0.5 w-4 h-4 rounded accent-[#2554E8]"
                                    <?= !empty($_POST['setuju']) ? 'checked' : '' ?>
                                >
                                <span class="text-xs text-slate-600 leading-relaxed">
                                    Saya berkomitmen hadir sesuai jadwal pengambilan yang dipilih dan segera mengabari pemberi jika ada perubahan.
                                </span>
                            </label>
                        </section>

                        <!-- Tombol Submit Desktop -->
                        <div class="hidden md:flex items-center justify-between gap-4 pt-4 border-t border-slate-100">
                            <p class="text-xs text-slate-400">Pemberi akan meninjau dan mengonfirmasi permintaanmu.</p>
                            <button type="submit" name="ajukan" class="px-6 py-3 rounded-xl bg-[#2554E8] hover:bg-blue-700 active:scale-[0.99] text-white text-sm font-semibold inline-flex items-center gap-2 shadow-sm transition-all shrink-0">
                                <span>Ajukan Permintaan</span>
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-7-7 7 7-7 7"/>
                                </svg>
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </form>
        <?php endif; ?>
    </main>

    <!-- Tombol Submit Fixed (Mobile Only) -->
    <?php if ($barang && !$isOwner && !$sudahAjukan): ?>
        <div class="md:hidden fixed bottom-0 inset-x-0 z-30 bg-white border-t border-slate-200 px-4 pt-3 pb-4">
            <button type="submit" form="formPermintaan" name="ajukan" class="w-full flex items-center justify-center gap-2 py-3.5 rounded-xl bg-[#2554E8] active:bg-blue-700 text-white text-sm font-semibold shadow-sm">
                <span>Ajukan Permintaan</span>
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-7-7 7 7-7 7"/>
                </svg>
            </button>
            <p class="text-center text-[10px] text-slate-400 mt-1.5">Pemberi akan mengonfirmasi melalui ShareSpace.</p>
        </div>
    <?php endif; ?>
<?php endif; ?>

</body>
</html>