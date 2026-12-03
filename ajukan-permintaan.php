<?php
date_default_timezone_set('Asia/Makassar');
require_once __DIR__ . '/includes/auth.php';
wajib_login();

if (!function_exists('e')) {
    function e($teks) {
        return htmlspecialchars((string) $teks, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('current_user_id')) {
    function current_user_id() {
        return (int) ($_SESSION['user']['id'] ?? $_SESSION['user_id'] ?? $_SESSION['id_user'] ?? 0);
    }
}

$userId   = current_user_id();
$username = $_SESSION['user']['nama'] ?? $_SESSION['nama'] ?? 'Pengguna';
$userWa   = $_SESSION['user']['no_hp'] ?? $_SESSION['user']['telepon'] ?? '';

$kata     = preg_split('/\s+/', trim($username));
$initials = count($kata) > 1
    ? strtoupper(substr($kata[0], 0, 1) . substr(end($kata), 0, 1))
    : strtoupper(substr($kata[0] ?? 'U', 0, 2));

$itemId = (int) ($_GET['id'] ?? $_POST['item_id'] ?? 0);
if ($itemId <= 0) {
    header('Location: jelajahi.php');
    exit;
}

// Helper: cek apakah tabel ada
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

// Helper: ambil daftar kolom tabel
$getColumns = function ($table) use (&$db, &$conn) {
    $cols = [];
    if (isset($db) && $db instanceof PDO) {
        $stmt = $db->query("SHOW COLUMNS FROM `{$table}`");
        if ($stmt) {
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $cols[] = $r['Field'];
            }
        }
    } elseif (isset($conn) && $conn instanceof mysqli) {
        $res = mysqli_query($conn, "SHOW COLUMNS FROM `{$table}`");
        if ($res) {
            while ($r = mysqli_fetch_assoc($res)) {
                $cols[] = $r['Field'];
            }
            mysqli_free_result($res);
        }
    }
    return $cols;
};

// Helper: pilih nilai status yang valid sesuai ENUM kolom
$resolveEnumValue = function ($table, $column, array $candidates, $fallbackDefault) use (&$db, &$conn) {
    $colInfo = null;
    if (isset($db) && $db instanceof PDO) {
        $stmt = $db->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
        $colInfo = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
    } elseif (isset($conn) && $conn instanceof mysqli) {
        $res = mysqli_query($conn, "SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
        $colInfo = $res ? mysqli_fetch_assoc($res) : null;
        if ($res) mysqli_free_result($res);
    }

    if (!$colInfo || empty($colInfo['Type'])) {
        return $fallbackDefault;
    }

    $type = (string) $colInfo['Type'];
    if (stripos($type, 'enum(') !== 0) {
        return $candidates[0] ?? $fallbackDefault;
    }

    preg_match_all("/'([^']+)'/", $type, $matches);
    $allowed = $matches[1] ?? [];
    if (empty($allowed)) {
        return $fallbackDefault;
    }

    foreach ($candidates as $cand) {
        foreach ($allowed as $opt) {
            if (strcasecmp($cand, $opt) === 0) {
                return $opt;
            }
        }
    }

    return $colInfo['Default'] ?? $allowed[0];
};

// Ambil data barang + pemilik
$item        = null;
$unreadNotif = 0;
$errors      = [];

try {
    if (isset($db) && $db instanceof PDO) {
        $stN = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND dibaca = 0");
        $stN->execute([$userId]);
        $unreadNotif = (int) $stN->fetchColumn();

        if ($userWa === '') {
            $stU = $db->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
            $stU->execute([$userId]);
            if ($rowU = $stU->fetch(PDO::FETCH_ASSOC)) {
                $userWa = (string) ($rowU['no_hp'] ?? $rowU['telepon'] ?? '');
            }
        }

        $stmt = $db->prepare("
            SELECT i.*, u.nama AS nama_pemilik
            FROM items i
            LEFT JOIN users u ON i.user_id = u.id
            WHERE i.id = ?
            LIMIT 1
        ");
        $stmt->execute([$itemId]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);

    } elseif (isset($conn) && $conn instanceof mysqli) {
        $stN = $conn->prepare("SELECT COUNT(*) AS cnt FROM notifications WHERE user_id = ? AND dibaca = 0");
        if ($stN) {
            $stN->bind_param("i", $userId);
            $stN->execute();
            $unreadNotif = (int) ($stN->get_result()->fetch_assoc()['cnt'] ?? 0);
            $stN->close();
        }

        if ($userWa === '') {
            $stU = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
            $stU->bind_param("i", $userId);
            $stU->execute();
            if ($rowU = $stU->get_result()->fetch_assoc()) {
                $userWa = (string) ($rowU['no_hp'] ?? $rowU['telepon'] ?? '');
            }
            $stU->close();
        }

        $stmt = $conn->prepare("
            SELECT i.*, u.nama AS nama_pemilik
            FROM items i
            LEFT JOIN users u ON i.user_id = u.id
            WHERE i.id = ?
            LIMIT 1
        ");
        $stmt->bind_param("i", $itemId);
        $stmt->execute();
        $item = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
} catch (Throwable $ex) {
    $errors[] = 'Gagal memuat detail barang: ' . $ex->getMessage();
}

if (!$item) {
    header('Location: jelajahi.php');
    exit;
}

$isOwner = ((int) ($item['user_id'] ?? 0) === $userId);

// Proses form pengajuan permintaan
$tanggalInput = $_POST['tanggal_ambil'] ?? date('Y-m-d');
$jamInput     = $_POST['jam_ambil'] ?? '19:30';
$waInput      = $_POST['no_wa'] ?? $userWa;
$pesanInput   = $_POST['pesan'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tanggalInput = trim((string) ($_POST['tanggal_ambil'] ?? ''));
    $jamInput     = trim((string) ($_POST['jam_ambil'] ?? ''));
    $waInput      = trim((string) ($_POST['no_wa'] ?? ''));
    $pesanInput   = trim((string) ($_POST['pesan'] ?? ''));

    if ($isOwner) {
        $errors[] = 'Kamu tidak dapat mengajukan permintaan untuk barang milikmu sendiri.';
    }
    if ($waInput === '') {
        $errors[] = 'Nomor WhatsApp wajib diisi.';
    }
    if ($tanggalInput === '') {
        $errors[] = 'Tanggal pengambilan wajib dipilih.';
    }
    if ($jamInput === '') {
        $errors[] = 'Jam pengambilan wajib diisi.';
    }

    if (empty($errors)) {
        try {
            $bulanId = [
                1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
                5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
                9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
            ];
            $tsTgl   = strtotime($tanggalInput);
            $tglTeks = $tsTgl
                ? date('j', $tsTgl) . ' ' . ($bulanId[(int) date('n', $tsTgl)] ?? date('M', $tsTgl)) . ' ' . date('Y', $tsTgl)
                : $tanggalInput;

            $catatanLengkap = "Jadwal ambil: {$tglTeks} pukul {$jamInput} WITA | WA: {$waInput}";
            if ($pesanInput !== '') {
                $catatanLengkap .= " | Pesan: {$pesanInput}";
            }

            $statusPermintaanVal = $resolveEnumValue('permintaan', 'status_verifikasi', ['Pending', 'Menunggu', 'pending', 'menunggu'], 'Pending');
            $statusItemVal       = $resolveEnumValue('items', 'status', ['dipesan', 'menunggu', 'pending', 'tersedia'], 'tersedia');

            if (isset($db) && $db instanceof PDO) {
                $db->beginTransaction();

                // 1. Simpan ke tabel permintaan
                $insP = $db->prepare("
                    INSERT INTO permintaan (id_barang, id_penerima, status_verifikasi, tanggal_pengajuan, catatan)
                    VALUES (?, ?, ?, NOW(), ?)
                ");
                $insP->execute([$itemId, $userId, $statusPermintaanVal, $catatanLengkap]);

                // 2. Pastikan baris induk di tabel donations ada sebelum insert ke requests (hindari Foreign Key Error 1452)
                if ($tableExists('donations') && $tableExists('requests')) {
                    $chkD = $db->prepare("SELECT id FROM donations WHERE id = ? LIMIT 1");
                    $chkD->execute([$itemId]);
                    if (!$chkD->fetchColumn()) {
                        $donCols      = $getColumns('donations');
                        $donStatusVal = $resolveEnumValue('donations', 'status', ['tersedia', 'menunggu', 'atur_jadwal'], 'tersedia');

                        $insertCols = ['id'];
                        $insertVals = [$itemId];
                        $mapData    = [
                            'user_id'     => (int) ($item['user_id'] ?? $userId),
                            'nama_barang' => (string) ($item['nama_barang'] ?? 'Barang'),
                            'kategori'    => (string) ($item['kategori'] ?? 'Lainnya'),
                            'jumlah'      => (int) ($item['jumlah'] ?? 1),
                            'kondisi'     => (string) ($item['kondisi'] ?? 'Bagus'),
                            'deskripsi'   => (string) ($item['deskripsi'] ?? ''),
                            'lokasi'      => (string) ($item['lokasi'] ?? ''),
                            'foto'        => (string) ($item['foto'] ?? ''),
                            'status'      => $donStatusVal,
                        ];

                        foreach ($mapData as $col => $val) {
                            if (in_array($col, $donCols, true)) {
                                $insertCols[] = $col;
                                $insertVals[] = $val;
                            }
                        }

                        $placeholders = implode(', ', array_fill(0, count($insertCols), '?'));
                        $sqlDon = "INSERT INTO donations (" . implode(', ', $insertCols) . ") VALUES ({$placeholders})";
                        $db->prepare($sqlDon)->execute($insertVals);
                    }

                    $statusReqVal = $resolveEnumValue('requests', 'status', ['menunggu', 'pending'], 'menunggu');
                    $insR = $db->prepare("
                        INSERT INTO requests (donation_id, requester_id, pesan, status, created_at)
                        VALUES (?, ?, ?, ?, NOW())
                    ");
                    $insR->execute([$itemId, $userId, $catatanLengkap, $statusReqVal]);
                }

                // 3. Perbarui status items
                $db->prepare("UPDATE items SET status = ? WHERE id = ?")->execute([$statusItemVal, $itemId]);

                // 4. Kirim notifikasi ke pemilik barang
                $ownerId = (int) ($item['user_id'] ?? 0);
                if ($ownerId > 0 && $tableExists('notifications')) {
                    $judulN = 'Permintaan baru untuk ' . $item['nama_barang'];
                    $deskN  = $username . ' mengajukan permintaan pengambilan barangmu.';
                    $linkN  = 'status-verifikasi.php?id=' . $itemId;
                    $db->prepare("INSERT INTO notifications (user_id, judul, deskripsi, link, dibaca, created_at) VALUES (?, ?, ?, ?, 0, NOW())")
                       ->execute([$ownerId, $judulN, $deskN, $linkN]);
                }

                $db->commit();

            } elseif (isset($conn) && $conn instanceof mysqli) {
                mysqli_begin_transaction($conn);

                $insP = mysqli_prepare($conn, "
                    INSERT INTO permintaan (id_barang, id_penerima, status_verifikasi, tanggal_pengajuan, catatan)
                    VALUES (?, ?, ?, NOW(), ?)
                ");
                mysqli_stmt_bind_param($insP, "iiss", $itemId, $userId, $statusPermintaanVal, $catatanLengkap);
                mysqli_stmt_execute($insP);
                mysqli_stmt_close($insP);

                if ($tableExists('donations') && $tableExists('requests')) {
                    $chkD = mysqli_prepare($conn, "SELECT id FROM donations WHERE id = ? LIMIT 1");
                    mysqli_stmt_bind_param($chkD, "i", $itemId);
                    mysqli_stmt_execute($chkD);
                    $existsDon = (bool) mysqli_stmt_get_result($chkD)->fetch_assoc();
                    mysqli_stmt_close($chkD);

                    if (!$existsDon) {
                        $donCols      = $getColumns('donations');
                        $donStatusVal = $resolveEnumValue('donations', 'status', ['tersedia', 'menunggu', 'atur_jadwal'], 'tersedia');

                        $insertCols = ['id'];
                        $insertVals = [$itemId];
                        $types      = 'i';
                        $mapData    = [
                            'user_id'     => [(int) ($item['user_id'] ?? $userId), 'i'],
                            'nama_barang' => [(string) ($item['nama_barang'] ?? 'Barang'), 's'],
                            'kategori'    => [(string) ($item['kategori'] ?? 'Lainnya'), 's'],
                            'jumlah'      => [(int) ($item['jumlah'] ?? 1), 'i'],
                            'kondisi'     => [(string) ($item['kondisi'] ?? 'Bagus'), 's'],
                            'deskripsi'   => [(string) ($item['deskripsi'] ?? ''), 's'],
                            'lokasi'      => [(string) ($item['lokasi'] ?? ''), 's'],
                            'foto'        => [(string) ($item['foto'] ?? ''), 's'],
                            'status'      => [$donStatusVal, 's'],
                        ];

                        foreach ($mapData as $col => [$val, $t]) {
                            if (in_array($col, $donCols, true)) {
                                $insertCols[] = $col;
                                $insertVals[] = $val;
                                $types       .= $t;
                            }
                        }

                        $placeholders = implode(', ', array_fill(0, count($insertCols), '?'));
                        $sqlDon = "INSERT INTO donations (" . implode(', ', $insertCols) . ") VALUES ({$placeholders})";
                        $stDon  = mysqli_prepare($conn, $sqlDon);
                        mysqli_stmt_bind_param($stDon, $types, ...$insertVals);
                        mysqli_stmt_execute($stDon);
                        mysqli_stmt_close($stDon);
                    }

                    $statusReqVal = $resolveEnumValue('requests', 'status', ['menunggu', 'pending'], 'menunggu');
                    $insR = mysqli_prepare($conn, "
                        INSERT INTO requests (donation_id, requester_id, pesan, status, created_at)
                        VALUES (?, ?, ?, ?, NOW())
                    ");
                    mysqli_stmt_bind_param($insR, "iiss", $itemId, $userId, $catatanLengkap, $statusReqVal);
                    mysqli_stmt_execute($insR);
                    mysqli_stmt_close($insR);
                }

                $updI = mysqli_prepare($conn, "UPDATE items SET status = ? WHERE id = ?");
                mysqli_stmt_bind_param($updI, "si", $statusItemVal, $itemId);
                mysqli_stmt_execute($updI);
                mysqli_stmt_close($updI);

                $ownerId = (int) ($item['user_id'] ?? 0);
                if ($ownerId > 0 && $tableExists('notifications')) {
                    $judulN = 'Permintaan baru untuk ' . $item['nama_barang'];
                    $deskN  = $username . ' mengajukan permintaan pengambilan barangmu.';
                    $linkN  = 'status-verifikasi.php?id=' . $itemId;
                    $insN   = mysqli_prepare($conn, "INSERT INTO notifications (user_id, judul, deskripsi, link, dibaca, created_at) VALUES (?, ?, ?, ?, 0, NOW())");
                    mysqli_stmt_bind_param($insN, "isss", $ownerId, $judulN, $deskN, $linkN);
                    mysqli_stmt_execute($insN);
                    mysqli_stmt_close($insN);
                }

                mysqli_commit($conn);
            }

            header('Location: status-donasi.php?tab=permintaan');
            exit;

        } catch (Throwable $ex) {
            if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            } elseif (isset($conn) && $conn instanceof mysqli) {
                mysqli_rollback($conn);
            }
            $errors[] = 'Gagal menyimpan permintaan ke database: ' . $ex->getMessage();
        }
    }
}

$pemilikNama = $item['nama_pemilik'] ?? 'Pengguna';
$pemilikKata = preg_split('/\s+/', trim($pemilikNama));
$pemilikInit = count($pemilikKata) > 1
    ? strtoupper(substr($pemilikKata[0], 0, 1) . substr(end($pemilikKata), 0, 1))
    : strtoupper(substr($pemilikKata[0] ?? 'U', 0, 2));

$fotoPath = trim((string) ($item['foto'] ?? ''));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajukan Permintaan Barang - ShareSpace</title>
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

    <!-- Top Navigation Bar -->
    <header class="sticky top-0 z-30 bg-white border-b border-slate-200/80">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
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

            <nav class="hidden md:flex items-center gap-1" aria-label="Navigasi utama">
                <a href="beranda.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Beranda</a>
                <a href="jelajahi.php" class="px-3.5 py-2 rounded-xl text-sm font-semibold bg-[#EEF2FF] text-[#2554E8]">Jelajahi</a>
                <a href="bagikan.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Bagikan</a>
                <a href="status-donasi.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Aktivitas</a>
                <a href="profil.php" class="px-3.5 py-2 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">Profil</a>
            </nav>

            <div class="flex items-center gap-2.5 shrink-0">
                <a href="notifikasi.php" class="relative w-10 h-10 rounded-full border border-slate-200 bg-white flex items-center justify-center text-slate-700 hover:bg-slate-50 transition-colors" aria-label="Notifikasi">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                    </svg>
                    <?php if ($unreadNotif > 0): ?>
                        <span class="absolute top-2 right-2.5 w-2 h-2 rounded-full bg-[#2554E8] ring-2 ring-white"></span>
                    <?php endif; ?>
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

    <!-- Main Content -->
    <main class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 pb-24 md:pb-14">

        <div class="mb-6">
            <a href="jelajahi.php" class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 hover:text-[#2554E8] mb-2">
                &larr; Kembali ke Jelajahi
            </a>
            <h1 class="text-2xl lg:text-3xl font-bold text-slate-900 tracking-tight">
                Ajukan Permintaan Barang
            </h1>
            <p class="text-xs lg:text-sm text-slate-500 mt-1">
                Lengkapi data kontak dan jadwal pengambilan langsung dengan pemberi barang.
            </p>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

            <!-- KOLOM KIRI: Ringkasan Barang -->
            <div class="lg:col-span-5">
                <section class="bg-white rounded-3xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
                    <div class="w-full h-60 rounded-2xl bg-slate-100 overflow-hidden flex items-center justify-center">
                        <?php if ($fotoPath !== '' && file_exists(__DIR__ . '/' . ltrim($fotoPath, '/'))): ?>
                            <img src="<?= e($fotoPath) ?>" alt="<?= e($item['nama_barang']) ?>" class="w-full h-full object-cover">
                        <?php else: ?>
                            <span class="text-sm font-semibold text-slate-400">Foto Barang</span>
                        <?php endif; ?>
                    </div>

                    <div class="flex items-center justify-between gap-2">
                        <span class="inline-flex items-center px-3 py-1 rounded-full bg-[#EEF2FF] text-[#2554E8] text-xs font-semibold">
                            Gratis &bull; <?= (int) ($item['jumlah'] ?? 1) ?> unit
                        </span>
                        <span class="text-xs font-medium text-slate-500">
                            <?= e($item['kategori'] ?? 'Lainnya') ?>
                        </span>
                    </div>

                    <div>
                        <h2 class="text-lg font-bold text-slate-900"><?= e($item['nama_barang']) ?></h2>
                        <?php if (!empty($item['kondisi'])): ?>
                            <p class="text-xs text-slate-500 mt-1">Kondisi: <strong class="text-slate-700"><?= e($item['kondisi']) ?></strong></p>
                        <?php endif; ?>
                        <?php if (!empty($item['deskripsi'])): ?>
                            <p class="text-xs text-slate-600 mt-2 leading-relaxed"><?= e($item['deskripsi']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-full bg-amber-100 text-amber-800 text-xs font-bold flex items-center justify-center">
                                <?= e($pemilikInit) ?>
                            </div>
                            <div>
                                <p class="text-[11px] text-slate-400">Pemberi barang</p>
                                <p class="text-xs font-bold text-slate-900"><?= e($pemilikNama) ?></p>
                            </div>
                        </div>
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-semibold">
                            Terverifikasi
                        </span>
                    </div>
                </section>
            </div>

            <!-- KOLOM KANAN: Form Permintaan -->
            <div class="lg:col-span-7">
                <section class="bg-white rounded-3xl border border-slate-200/80 p-6 lg:p-7 shadow-2xs">
                    <?php if (!empty($errors)): ?>
                        <div class="mb-5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-700 space-y-1">
                            <?php foreach ($errors as $err): ?>
                                <p>&bull; <?= e($err) ?></p>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" class="space-y-6">
                        <input type="hidden" name="item_id" value="<?= $itemId ?>">

                        <div>
                            <div class="flex items-center justify-between mb-3">
                                <h3 class="text-sm font-bold text-slate-900">Informasi Pemohon</h3>
                                <span class="text-[11px] text-slate-400">Otomatis dari profilmu</span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Nama lengkap</label>
                                    <input type="text" value="<?= e($username) ?>" disabled class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs text-slate-600">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Nomor WhatsApp</label>
                                    <input type="text" name="no_wa" value="<?= e($waInput) ?>" placeholder="0812xxxxxxxx" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs text-slate-800 focus:outline-none focus:border-[#2554E8]">
                                </div>
                            </div>
                            <p class="text-[11px] text-slate-400 mt-2">
                                Nomor WhatsApp hanya dibagikan ke pemberi setelah permintaan disetujui.
                            </p>
                        </div>

                        <div class="pt-4 border-t border-slate-100">
                            <h3 class="text-sm font-bold text-slate-900 mb-3">Rencana Pengambilan</h3>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Tanggal pengambilan</label>
                                    <input type="date" id="tanggal_ambil" name="tanggal_ambil" value="<?= e($tanggalInput) ?>" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs text-slate-800 focus:outline-none focus:border-[#2554E8]">
                                    <div class="flex items-center gap-2 mt-2">
                                        <button type="button" onclick="setTanggal(0)" class="px-2.5 py-1 rounded-lg border border-slate-200 text-[11px] font-medium text-slate-600 hover:bg-slate-50 cursor-pointer">Hari ini</button>
                                        <button type="button" onclick="setTanggal(1)" class="px-2.5 py-1 rounded-lg border border-slate-200 text-[11px] font-medium text-slate-600 hover:bg-slate-50 cursor-pointer">Besok</button>
                                    </div>
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Jam pengambilan (Jam : Menit)</label>
                                    <input type="time" id="jam_ambil" name="jam_ambil" value="<?= e($jamInput) ?>" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs text-slate-800 focus:outline-none focus:border-[#2554E8]">
                                    <div class="flex flex-wrap items-center gap-1.5 mt-2">
                                        <?php foreach (['09:00', '13:00', '16:30', '19:00'] as $jamOpt): ?>
                                            <button type="button" onclick="document.getElementById('jam_ambil').value='<?= $jamOpt ?>'" class="px-2.5 py-1 rounded-lg border border-slate-200 text-[11px] font-medium text-slate-600 hover:bg-slate-50 cursor-pointer">
                                                <?= $jamOpt ?>
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>

                            <div class="mt-4">
                                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Pesan untuk pemberi (opsional)</label>
                                <textarea name="pesan" rows="3" placeholder="Sampaikan alasan singkat kebutuhanmu atau konfirmasi waktu kedatangan..." class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs text-slate-800 focus:outline-none focus:border-[#2554E8]"><?= e($pesanInput) ?></textarea>
                            </div>
                        </div>

                        <div class="pt-2">
                            <?php if ($isOwner): ?>
                                <div class="w-full py-3 px-4 rounded-xl bg-slate-100 text-slate-500 text-xs font-semibold text-center">
                                    Ini adalah barang yang kamu bagikan sendiri
                                </div>
                            <?php else: ?>
                                <button type="submit" class="w-full py-3.5 px-5 rounded-xl bg-[#2554E8] hover:bg-blue-700 active:scale-[0.99] text-white text-xs sm:text-sm font-semibold transition-all cursor-pointer">
                                    Kirim Permintaan Barang
                                </button>
                            <?php endif; ?>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </main>

    <script>
        function setTanggal(offsetHari) {
            const d = new Date();
            d.setDate(d.getDate() + offsetHari);
            const yyyy = d.getFullYear();
            const mm = String(d.getMonth() + 1).padStart(2, '0');
            const dd = String(d.getDate()).padStart(2, '0');
            document.getElementById('tanggal_ambil').value = `${yyyy}-${mm}-${dd}`;
        }
    </script>
</body>
</html>